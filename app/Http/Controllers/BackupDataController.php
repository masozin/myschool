<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Backup data dari dalam aplikasi (Admin): mengunduh salinan
 * database — dan pada backup lengkap, berkas-berkas unggahan —
 * dalam berkas terkompres. Menutup celah lama: menu Pembaruan
 * Aplikasi hanya membackup FILE program, sedangkan database
 * selama ini hanya bisa diekspor manual lewat phpMyAdmin.
 *
 * Dump SQL ditulis dengan PHP murni (tanpa mysqldump) supaya
 * jalan di hosting bersama, dan dialirkan per potong ke berkas
 * .sql.gz agar hemat ingatan. Berkas hasil dibuat sebentar di
 * storage/app/backup-data, diunduh, lalu dihapus dari server
 * (deleteFileAfterSend) — server tidak menumpuk salinan.
 *
 * Pemulihan (restore) disediakan di halaman yang sama dengan
 * pengaman berlapis: pemeriksaan berkas, snapshot otomatis
 * keadaan saat ini, konfirmasi ketik PULIHKAN, dan laporan
 * pernyataan yang gagal. Berkas .sql.gz juga tetap bisa
 * diimpor lewat phpMyAdmin/HeidiSQL seperti ekspor biasa.
 */
class BackupDataController extends Controller
{
  private function folderKerja(): string
  {
    return storage_path('app/backup-data');
  }

  /** Folder di storage/app yang tidak ikut backup lengkap. */
  private function dikecualikan(): array
  {
    return ['backup-data', 'pembaruan', 'temp'];
  }

  private function dikecualikanRel(string $rel): bool
  {
    foreach ($this->dikecualikan() as $folder) {
      if ($rel === $folder || str_starts_with($rel, $folder . '/')) {
        return true;
      }
    }
    return false;
  }

  /** Jelajahi storage/app (minus pengecualian): [jumlah, ukuran]. */
  private function telusurBerkas(): array
  {
    $jumlah = 0;
    $ukuran = 0;
    $akar = storage_path('app');
    if (!File::isDirectory($akar)) {
      return [$jumlah, $ukuran];
    }
    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $berkas) {
      if (!$berkas->isFile()) {
        continue;
      }
      $rel = str_replace('\\', '/', substr($berkas->getPathname(), strlen($akar) + 1));
      if ($this->dikecualikanRel($rel) || $berkas->getFilename() === '.gitignore') {
        continue;
      }
      $jumlah++;
      $ukuran += $berkas->getSize();
    }
    return [$jumlah, $ukuran];
  }

  public function index()
  {
    File::ensureDirectoryExists($this->folderKerja());

    $db = DB::selectOne(
      'SELECT COUNT(*) AS jumlah_tabel, COALESCE(SUM(data_length + index_length), 0) AS ukuran
       FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
      [DB::connection()->getDatabaseName()]
    );
    [$jumlahBerkas, $ukuranBerkas] = $this->telusurBerkas();

    $infoDb = [
      'nama' => DB::connection()->getDatabaseName(),
      'jumlah_tabel' => (int) ($db->jumlah_tabel ?? 0),
      'ukuran_teks' => $this->formatUkuran((int) ($db->ukuran ?? 0)),
    ];
    $infoBerkas = [
      'jumlah' => $jumlahBerkas,
      'ukuran_teks' => $this->formatUkuran($ukuranBerkas),
    ];
    $riwayat = $this->bacaRiwayat();
    $snapshot = $this->daftarSnapshot();
    $laporanRestore = $this->laporanRestoreTerakhir();

    return view('content.backup.index', compact('infoDb', 'infoBerkas', 'riwayat', 'snapshot', 'laporanRestore'));
  }

  /** Unduh backup database saja: satu berkas .sql.gz. */
  public function database()
  {
    @set_time_limit(300);
    File::ensureDirectoryExists($this->folderKerja());
    $nama = 'myschool-db-' . now()->format('Ymd-His') . '.sql.gz';
    $path = $this->folderKerja() . '/' . $nama;
    $this->tulisDumpSql($path);
    $this->catatRiwayat('Database saja', $nama, (int) File::size($path));

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Unduh backup lengkap: database.sql.gz + berkas unggahan dalam satu .zip. */
  public function lengkap()
  {
    @set_time_limit(600);
    File::ensureDirectoryExists($this->folderKerja());
    $stempel = now()->format('Ymd-His');
    $namaZip = "myschool-lengkap-{$stempel}.zip";
    $pathZip = $this->folderKerja() . '/' . $namaZip;
    $pathSql = $this->folderKerja() . "/.sementara-{$stempel}.sql.gz";
    $this->tulisDumpSql($pathSql);

    $zip = new ZipArchive();
    if ($zip->open($pathZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
      File::delete($pathSql);
      return back()->with('error', 'Gagal membuat berkas ZIP di server. Periksa izin tulis folder storage.');
    }
    $zip->addFile($pathSql, 'database.sql.gz');

    $akar = storage_path('app');
    $termuat = 0;
    if (File::isDirectory($akar)) {
      $it = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS)
      );
      foreach ($it as $berkas) {
        if (!$berkas->isFile()) {
          continue;
        }
        $rel = str_replace('\\', '/', substr($berkas->getPathname(), strlen($akar) + 1));
        if ($this->dikecualikanRel($rel) || $berkas->getFilename() === '.gitignore') {
          continue;
        }
        $zip->addFile($berkas->getPathname(), 'berkas/' . $rel);
        $termuat++;
      }
    }
    $zip->close();
    File::delete($pathSql);
    $this->catatRiwayat("Lengkap (database + {$termuat} berkas)", $namaZip, (int) File::size($pathZip));

    return response()->download($pathZip, $namaZip)->deleteFileAfterSend(true);
  }

  /**
   * Tulis dump SQL seluruh database ke berkas gzip, dialirkan
   * per potong agar hemat ingatan. Baris ditulis berkelompok
   * (100 baris per INSERT). Kolom biner ditulis sebagai heks
   * agar aman dari kerusakan encoding.
   */
  private function tulisDumpSql(string $pathGz): void
  {
    $gz = gzopen($pathGz, 'wb9');
    if ($gz === false) {
      abort(500, 'Gagal membuat berkas backup di server.');
    }
    $pdo = DB::connection()->getPdo();
    $namaDb = DB::connection()->getDatabaseName();
    $tulis = fn (string $teks) => gzwrite($gz, $teks);

    $tulis("-- MySchool — Backup Database\n");
    $tulis('-- Dibuat: ' . now()->format('d M Y H:i:s') . "\n");
    $tulis("-- Database: {$namaDb}\n");
    $tulis("-- Impor berkas ini lewat phpMyAdmin/HeidiSQL ke database kosong.\n\n");
    $tulis("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

    $daftar = DB::select('SHOW FULL TABLES');
    $kunciNama = 'Tables_in_' . $namaDb;
    $views = [];
    foreach ($daftar as $baris) {
      $obj = get_object_vars($baris);
      $nama = $obj[$kunciNama] ?? null;
      if (!$nama) {
        continue;
      }
      if (($obj['Table_type'] ?? 'BASE TABLE') === 'VIEW') {
        $views[] = $nama;
        continue;
      }

      $buat = DB::selectOne("SHOW CREATE TABLE `{$nama}`");
      $sqlBuat = get_object_vars($buat)['Create Table'] ?? '';
      $tulis("DROP TABLE IF EXISTS `{$nama}`;\n{$sqlBuat};\n\n");

      $tipe = [];
      foreach (DB::select("SHOW COLUMNS FROM `{$nama}`") as $k) {
        $tipe[$k->Field] = strtolower((string) $k->Type);
      }
      $namaKolom = array_keys($tipe);
      $daftarKolom = implode(', ', array_map(fn ($c) => "`{$c}`", $namaKolom));

      $tampungan = [];
      $flush = function () use (&$tampungan, $tulis, $nama, $daftarKolom) {
        if ($tampungan === []) {
          return;
        }
        $tulis("INSERT INTO `{$nama}` ({$daftarKolom}) VALUES\n" . implode(",\n", $tampungan) . ";\n");
        $tampungan = [];
      };
      foreach (DB::table($nama)->cursor() as $row) {
        $nilai = [];
        foreach ($namaKolom as $kolom) {
          $v = $row->{$kolom} ?? null;
          if ($v === null) {
            $nilai[] = 'NULL';
          } elseif (str_contains($tipe[$kolom], 'blob') || str_contains($tipe[$kolom], 'binary')) {
            $nilai[] = '0x' . bin2hex((string) $v);
          } elseif (preg_match('/(int|decimal|float|double|real|bit|year)/', $tipe[$kolom]) && is_numeric($v)) {
            $nilai[] = (string) $v;
          } else {
            $nilai[] = $pdo->quote((string) $v);
          }
        }
        $tampungan[] = '(' . implode(', ', $nilai) . ')';
        if (count($tampungan) >= 100) {
          $flush();
        }
      }
      $flush();
      $tulis("\n");
    }

    foreach ($views as $nama) {
      $buat = DB::selectOne("SHOW CREATE VIEW `{$nama}`");
      $sqlBuat = get_object_vars($buat)['Create View'] ?? '';
      if ($sqlBuat !== '') {
        $tulis("DROP VIEW IF EXISTS `{$nama}`;\n{$sqlBuat};\n\n");
      }
    }

    $tulis("SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);
  }


  // ── Restore (keputusan pemilik 2026-12-12; rancangan
  //    2026-12-09 yang dulu ditunda) ─────────────────────────
  // Urutan pengaman: (1) berkas diperiksa utuh dulu tanpa
  // menyentuh database, (2) keadaan database saat ini
  // di-snapshot otomatis ke folder kerja, (3) pernyataan SQL
  // dieksekusi satu demi satu dan kegagalan dilaporkan,
  // bukan berhenti diam-diam. Restore MENGGANTI seluruh isi
  // database (dump berisi DROP + CREATE + INSERT per tabel).

  public function restore(\Illuminate\Http\Request $request)
  {
    @set_time_limit(600);
    File::ensureDirectoryExists($this->folderKerja());

    $request->validate([
      'berkas' => 'required|file|max:1048576',
      'konfirmasi' => 'required|in:PULIHKAN',
    ], [
      'konfirmasi.in' => 'Ketik PULIHKAN persis untuk melanjutkan restore.',
      'berkas.max' => 'Berkas terlalu besar (maksimal 1 GB, dan dibatasi juga pengaturan unggah server).',
    ]);

    $berkas = $request->file('berkas');
    $namaAsli = $berkas->getClientOriginalName();
    $namaKecil = strtolower($namaAsli);
    $terkompres = str_ends_with($namaKecil, '.sql.gz') || str_ends_with($namaKecil, '.gz');
    if (!$terkompres && !str_ends_with($namaKecil, '.sql')) {
      return back()->with('error', 'Berkas harus berupa backup database .sql atau .sql.gz.');
    }

    // Simpan salinan unggahan di folder kerja selama proses.
    $pathUnggah = $this->folderKerja() . '/.restore-unggah-' . now()->format('Ymd-His') . ($terkompres ? '.sql.gz' : '.sql');
    $berkas->move(dirname($pathUnggah), basename($pathUnggah));

    try {
      // (1) Pemeriksaan berkas: terbaca utuh sampai akhir,
      // tampak seperti dump SQL, ada tabel yang dibuat.
      $periksa = $this->periksaBerkasDump($pathUnggah, $terkompres);
      if ($periksa['galat'] !== null) {
        return back()->with('error', 'Restore dibatalkan, database tidak disentuh. ' . $periksa['galat']);
      }

      // (2) Snapshot otomatis keadaan saat ini.
      $namaSnapshot = 'snapshot-sebelum-restore-' . now()->format('Ymd-His') . '.sql.gz';
      $pathSnapshot = $this->folderKerja() . '/' . $namaSnapshot;
      $this->tulisDumpSql($pathSnapshot);
      $this->catatRiwayat('Snapshot otomatis sebelum restore', $namaSnapshot, (int) File::size($pathSnapshot));
      $this->pangkasSnapshot();

      // (3) Eksekusi pernyataan demi pernyataan.
      $mulai = microtime(true);
      $berhasil = 0;
      $gagal = [];
      foreach ($this->bacaPernyataan($pathUnggah, $terkompres) as $pernyataan) {
        try {
          DB::unprepared($pernyataan);
          $berhasil++;
        } catch (\Throwable $e) {
          if (count($gagal) < 20) {
            $gagal[] = [
              'pernyataan' => mb_substr(trim(preg_replace('/\s+/', ' ', $pernyataan)), 0, 160),
              'pesan' => mb_substr($e->getMessage(), 0, 300),
            ];
          }
        }
      }
      $gagalTotal = $periksa['pernyataan'] - $berhasil;
      if ($gagalTotal < 0) {
        $gagalTotal = count($gagal);
      }

      // Cache izin/peran mengikuti database hasil restore.
      foreach (['cache:clear', 'view:clear', 'permission:cache-reset'] as $perintah) {
        try {
          \Illuminate\Support\Facades\Artisan::call($perintah);
        } catch (\Throwable $e) {
          // abaikan: bukan alasan menggagalkan laporan restore
        }
      }

      $laporan = [
        'waktu' => now()->format('d M Y H:i'),
        'berkas' => $namaAsli,
        'sumber' => $periksa['sumber'],
        'tabel' => $periksa['tabel'],
        'pernyataan' => $periksa['pernyataan'],
        'berhasil' => $berhasil,
        'gagal' => max(0, $gagalTotal),
        'rincian_gagal' => $gagal,
        'snapshot' => $namaSnapshot,
        'durasi_detik' => (int) round(microtime(true) - $mulai),
      ];
      // Laporan disimpan ke berkas: sesi login ikut terganti
      // oleh restore (sesi tersimpan di database), jadi laporan
      // harus tetap terbaca sesudah Admin masuk kembali.
      File::put($this->folderKerja() . '/restore-terakhir.json', json_encode($laporan, JSON_PRETTY_PRINT));
      $this->catatRiwayat('Restore dari ' . $namaAsli, $namaAsli, (int) File::size($pathUnggah));

      return redirect()->route('backup-data.index')
        ->with('success', 'Restore selesai. Laporan lengkapnya ada di halaman ini; bila Anda terkeluar (logout), masuk kembali lalu buka Backup Data.');
    } finally {
      File::delete($pathUnggah);
    }
  }

  /**
   * Periksa berkas dump tanpa menyentuh database: aliran
   * terbaca utuh (gzip tidak rusak), isinya teks SQL yang
   * memuat CREATE TABLE, dan hitung perkiraan pernyataan.
   * Mengembalikan [galat, sumber, tabel, pernyataan].
   */
  private function periksaBerkasDump(string $path, bool $terkompres): array
  {
    $hasil = ['galat' => null, 'sumber' => 'dump SQL', 'tabel' => 0, 'pernyataan' => 0];
    $aliran = $terkompres ? @gzopen($path, 'rb') : @fopen($path, 'rb');
    if ($aliran === false) {
      $hasil['galat'] = 'Berkas tidak bisa dibuka.';
      return $hasil;
    }

    $kepala = '';
    $sisa = '';
    $totalByte = 0;
    while (true) {
      $potong = $terkompres ? gzread($aliran, 1048576) : fread($aliran, 1048576);
      if ($potong === false) {
        $hasil['galat'] = 'Berkas rusak di tengah (gzip tidak utuh). Unduh/unggah ulang berkas backup-nya.';
        break;
      }
      if ($potong === '') {
        break;
      }
      $totalByte += strlen($potong);
      if (strlen($kepala) < 65536) {
        $kepala .= substr($potong, 0, 65536 - strlen($kepala));
      }
      // Hitung penanda pada potongan + sisa ekor agar penanda
      // yang terpotong di batas potongan tetap terhitung.
      $teks = $sisa . $potong;
      $hasil['tabel'] += substr_count(strtoupper($teks), 'CREATE TABLE');
      $hasil['pernyataan'] += substr_count($teks, ";\n");
      $sisa = substr($teks, -16);
    }
    $terkompres ? gzclose($aliran) : fclose($aliran);

    if ($hasil['galat'] !== null) {
      return $hasil;
    }
    if ($totalByte === 0) {
      $hasil['galat'] = 'Berkas kosong.';
      return $hasil;
    }
    if (str_contains($kepala, "\0")) {
      $hasil['galat'] = 'Isi berkas bukan teks SQL (tampak seperti berkas biner). Pastikan yang diunggah berkas .sql/.sql.gz hasil Backup Database.';
      return $hasil;
    }
    if ($hasil['tabel'] === 0) {
      $hasil['galat'] = 'Tidak ditemukan CREATE TABLE di dalam berkas — ini tampaknya bukan backup database.';
      return $hasil;
    }
    if (str_contains($kepala, 'MySchool — Backup Database')) {
      $hasil['sumber'] = 'backup MySchool';
    } elseif (str_contains($kepala, 'phpMyAdmin')) {
      $hasil['sumber'] = 'ekspor phpMyAdmin';
    }
    if ($hasil['pernyataan'] === 0) {
      $hasil['pernyataan'] = $hasil['tabel'];
    }
    return $hasil;
  }

  /**
   * Hasilkan pernyataan SQL satu demi satu dari berkas dump,
   * dialirkan per potong. Pemisah titik koma dihormati hanya
   * di luar string ('...', "..."), nama berbacktick, dan
   * komentar (-- ... dan blok). Cukup untuk dump hasil
   * Backup Database dan ekspor phpMyAdmin biasa; rutin
   * ber-DELIMITER tidak didukung dan akan terlaporkan gagal.
   */
  private function bacaPernyataan(string $path, bool $terkompres): \Generator
  {
    $aliran = $terkompres ? gzopen($path, 'rb') : fopen($path, 'rb');
    $buf = '';
    $awal = 0;   // awal pernyataan berjalan di $buf
    $posisi = 0; // indeks berikutnya yang belum dipindai
    $keadaan = 'normal'; // normal|tunggal|ganda|backtick|komentar-baris|komentar-blok
    $selesai = false;

    while (!$selesai) {
      $potong = $terkompres ? gzread($aliran, 262144) : fread($aliran, 262144);
      if ($potong === false || $potong === '') {
        $selesai = true;
      } else {
        $buf .= $potong;
      }
      $n = strlen($buf);
      // Sisakan 1 karakter terakhir belum dipindai selama masih
      // ada potongan berikutnya: pasangan dua karakter (mis.
      // --, /*, kutip ganda) bisa terpotong di batas potongan.
      $batas = $selesai ? $n : max($posisi, $n - 1);
      while ($posisi < $batas) {
        $c = $buf[$posisi];
        $berikut = $posisi + 1 < $n ? $buf[$posisi + 1] : '';
        if ($keadaan === 'normal') {
          if ($c === "'") {
            $keadaan = 'tunggal';
          } elseif ($c === '"') {
            $keadaan = 'ganda';
          } elseif ($c === '`') {
            $keadaan = 'backtick';
          } elseif ($c === '-' && $berikut === '-') {
            $keadaan = 'komentar-baris';
            $posisi++;
          } elseif ($c === '/' && $berikut === '*') {
            $keadaan = 'komentar-blok';
            $posisi++;
          } elseif ($c === ';') {
            $pernyataan = trim(substr($buf, $awal, $posisi - $awal));
            if ($pernyataan !== '') {
              yield $pernyataan;
            }
            $awal = $posisi + 1;
          }
        } elseif ($keadaan === 'tunggal' || $keadaan === 'ganda') {
          $kutip = $keadaan === 'tunggal' ? "'" : '"';
          if ($c === '\\') {
            $posisi++; // lewati karakter ter-escape
          } elseif ($c === $kutip) {
            if ($berikut === $kutip) {
              $posisi++; // kutip ganda di dalam string
            } else {
              $keadaan = 'normal';
            }
          }
        } elseif ($keadaan === 'backtick') {
          if ($c === '`') {
            $keadaan = 'normal';
          }
        } elseif ($keadaan === 'komentar-baris') {
          if ($c === "\n") {
            $keadaan = 'normal';
          }
        } elseif ($keadaan === 'komentar-blok') {
          if ($c === '*' && $berikut === '/') {
            $keadaan = 'normal';
            $posisi++;
          }
        }
        $posisi++;
      }
      // Buang pernyataan yang sudah dikeluarkan dari buffer.
      if ($awal > 0) {
        $buf = substr($buf, $awal);
        $posisi -= $awal;
        $awal = 0;
      }
    }

    $pernyataan = trim($buf);
    if ($pernyataan !== '') {
      yield $pernyataan;
    }
    $terkompres ? gzclose($aliran) : fclose($aliran);
  }

  /** Daftar snapshot pra-restore yang tersimpan di server. */
  public function daftarSnapshot(): array
  {
    $daftar = [];
    foreach (glob($this->folderKerja() . '/snapshot-sebelum-restore-*.sql.gz') ?: [] as $path) {
      $daftar[] = [
        'nama' => basename($path),
        'waktu' => date('d M Y H:i', (int) filemtime($path)),
        'ukuran' => $this->formatUkuran((int) File::size($path)),
        'mtime' => (int) filemtime($path),
      ];
    }
    usort($daftar, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $daftar;
  }

  /** Simpan paling banyak 5 snapshot terbaru. */
  private function pangkasSnapshot(): void
  {
    foreach (array_slice($this->daftarSnapshot(), 5) as $lama) {
      File::delete($this->folderKerja() . '/' . $lama['nama']);
    }
  }

  private function pathSnapshotAman(string $nama): ?string
  {
    if (!preg_match('/^snapshot-sebelum-restore-\d{8}-\d{6}\.sql\.gz$/', $nama)) {
      return null;
    }
    $path = $this->folderKerja() . '/' . $nama;
    return File::exists($path) ? $path : null;
  }

  public function unduhSnapshot(string $nama)
  {
    $path = $this->pathSnapshotAman($nama);
    abort_if($path === null, 404);
    return response()->download($path, $nama);
  }

  public function hapusSnapshot(string $nama)
  {
    $path = $this->pathSnapshotAman($nama);
    abort_if($path === null, 404);
    File::delete($path);
    return back()->with('success', 'Snapshot ' . $nama . ' dihapus dari server.');
  }

  /** Laporan restore terakhir (dari berkas, tahan logout). */
  public function laporanRestoreTerakhir(): ?array
  {
    $path = $this->folderKerja() . '/restore-terakhir.json';
    if (!File::exists($path)) {
      return null;
    }
    $data = json_decode((string) File::get($path), true);
    return is_array($data) ? $data : null;
  }

  // ── Riwayat backup (JSON kecil di folder kerja) ────────────

  private function berkasRiwayat(): string
  {
    return $this->folderKerja() . '/riwayat.json';
  }

  private function bacaRiwayat(): array
  {
    $path = $this->berkasRiwayat();
    if (!File::exists($path)) {
      return [];
    }
    $data = json_decode((string) File::get($path), true);
    return is_array($data) ? $data : [];
  }

  private function catatRiwayat(string $jenis, string $nama, int $ukuran): void
  {
    $riwayat = $this->bacaRiwayat();
    array_unshift($riwayat, [
      'waktu' => now()->format('d M Y H:i'),
      'jenis' => $jenis,
      'nama' => $nama,
      'ukuran' => $this->formatUkuran($ukuran),
    ]);
    $riwayat = array_slice($riwayat, 0, 20);
    File::put($this->berkasRiwayat(), json_encode($riwayat, JSON_PRETTY_PRINT));
  }

  private function formatUkuran(int $byte): string
  {
    if ($byte >= 1073741824) {
      return number_format($byte / 1073741824, 2, ',', '.') . ' GB';
    }
    if ($byte >= 1048576) {
      return number_format($byte / 1048576, 2, ',', '.') . ' MB';
    }
    if ($byte >= 1024) {
      return number_format($byte / 1024, 1, ',', '.') . ' KB';
    }
    return $byte . ' B';
  }
}
