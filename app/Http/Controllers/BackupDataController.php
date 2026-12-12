<?php

namespace App\Http\Controllers;

use App\Support\PembuatBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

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
  private ?PembuatBackup $pembuatCache = null;

  private function pembuat(): PembuatBackup
  {
    return $this->pembuatCache ??= new PembuatBackup();
  }

  private function folderKerja(): string
  {
    return $this->pembuat()->folderKerja();
  }

  private function telusurBerkas(): array
  {
    return $this->pembuat()->telusurBerkas();
  }

  private function tulisDumpSql(string $pathGz): void
  {
    $this->pembuat()->tulisDumpSql($pathGz);
  }

  private function bacaRiwayat(): array
  {
    return $this->pembuat()->bacaRiwayat();
  }

  private function catatRiwayat(string $jenis, string $nama, int $ukuran): void
  {
    $this->pembuat()->catatRiwayat($jenis, $nama, $ukuran);
  }

  private function formatUkuran(int $byte): string
  {
    return $this->pembuat()->formatUkuran($byte);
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
    $otomatis = \App\Models\BackupOtomatis::ambil();

    // Berkas backup yang masih ada di Drive (nama => id), agar
    // riwayat bisa membedakan yang masih bisa diunduh/dihapus
    // dari yang sudah dihapus manual di Drive. Null = keadaan
    // tidak diketahui (Drive belum terhubung / gagal dibaca),
    // tombol tetap ditampilkan dan galatnya muncul saat diklik.
    $driveBerkas = null;
    if ($otomatis->terhubungDrive()) {
      try {
        $driveBerkas = (new \App\Support\GoogleDriveBackup($otomatis))->daftarBackup();
      } catch (\Throwable $e) {
        $driveBerkas = null;
      }
    }

    return view('content.backup.index', compact('infoDb', 'infoBerkas', 'riwayat', 'snapshot', 'laporanRestore', 'otomatis', 'driveBerkas'));
  }

  /** Unduh backup database saja: satu berkas .sql.gz. */
  public function database()
  {
    @set_time_limit(300);
    [$path, $nama] = $this->pembuat()->buatDatabase();
    $this->catatRiwayat('Database saja', $nama, (int) File::size($path));

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Unduh backup lengkap: database.sql.gz + berkas unggahan dalam satu .zip. */
  public function lengkap()
  {
    @set_time_limit(600);
    $hasil = $this->pembuat()->buatLengkap();
    if ($hasil === null) {
      return back()->with('error', 'Gagal membuat berkas ZIP di server. Periksa izin tulis folder storage.');
    }
    [$pathZip, $namaZip, $termuat] = $hasil;
    $this->catatRiwayat("Lengkap (database + {$termuat} berkas)", $namaZip, (int) File::size($pathZip));

    return response()->download($pathZip, $namaZip)->deleteFileAfterSend(true);
  }


  // ── Backup otomatis ke Google Drive ───────────────────────

  public function simpanPengaturanOtomatis(\Illuminate\Http\Request $request)
  {
    $validated = $request->validate([
      'aktif' => 'nullable|boolean',
      'frekuensi' => 'required|in:harian,mingguan',
      'hari' => 'nullable|integer|min:0|max:6',
      'jam' => 'required|date_format:H:i',
      'jenis' => 'required|in:database,lengkap',
      'retensi' => 'required|integer|min:1|max:100',
      'kata_sandi' => 'nullable|string|min:8|max:100',
      'hapus_kata_sandi' => 'nullable|boolean',
      'google_client_id' => 'nullable|string|max:255',
      'google_client_secret' => 'nullable|string|max:255',
    ], [
      'kata_sandi.min' => 'Kata sandi enkripsi minimal 8 karakter.',
    ]);

    $pengaturan = \App\Models\BackupOtomatis::ambil();
    $data = [
      'aktif' => $request->boolean('aktif'),
      'frekuensi' => $validated['frekuensi'],
      'hari' => $validated['frekuensi'] === 'mingguan' ? ($validated['hari'] ?? 1) : null,
      'jam' => $validated['jam'],
      'jenis' => $validated['jenis'],
      'retensi' => $validated['retensi'],
      'google_client_id' => $validated['google_client_id'] ?? null,
    ];
    // Rahasia hanya diganti bila diisi; kosong berarti pertahankan.
    if (!empty($validated['google_client_secret'])) {
      $data['google_client_secret'] = $validated['google_client_secret'];
    }
    if ($request->boolean('hapus_kata_sandi')) {
      $data['kata_sandi'] = null;
    } elseif (!empty($validated['kata_sandi'])) {
      $data['kata_sandi'] = $validated['kata_sandi'];
    }
    $pengaturan->update($data);

    return back()->with('success', 'Pengaturan backup otomatis disimpan.');
  }

  public function hubungkanDrive(\Illuminate\Http\Request $request)
  {
    $pengaturan = \App\Models\BackupOtomatis::ambil();
    if (empty($pengaturan->google_client_id) || empty($pengaturan->google_client_secret)) {
      return back()->with('error', 'Isi dan simpan dulu Client ID dan Client Secret Google, baru hubungkan.');
    }
    $state = \Illuminate\Support\Str::random(40);
    $request->session()->put('drive_oauth_state', $state);
    $drive = new \App\Support\GoogleDriveBackup($pengaturan);
    return redirect()->away($drive->urlHubungkan(route('backup-data.otomatis.drive.callback'), $state));
  }

  public function callbackDrive(\Illuminate\Http\Request $request)
  {
    if ($request->filled('error')) {
      return redirect()->route('backup-data.index')
        ->with('error', 'Persetujuan Google dibatalkan/ditolak: ' . $request->input('error'));
    }
    if (!$request->filled('code')
      || $request->input('state') !== $request->session()->pull('drive_oauth_state')) {
      return redirect()->route('backup-data.index')
        ->with('error', 'Callback Google tidak sah (state tidak cocok). Coba hubungkan lagi.');
    }
    $pengaturan = \App\Models\BackupOtomatis::ambil();
    try {
      $drive = new \App\Support\GoogleDriveBackup($pengaturan);
      [$refreshToken, $email] = $drive->tukarKode(
        $request->input('code'),
        route('backup-data.otomatis.drive.callback')
      );
    } catch (\Throwable $e) {
      return redirect()->route('backup-data.index')->with('error', $e->getMessage());
    }
    $pengaturan->update([
      'google_refresh_token' => $refreshToken,
      'google_email' => $email,
      'google_folder_id' => null,
    ]);
    return redirect()->route('backup-data.index')
      ->with('success', 'Google Drive terhubung' . ($email ? ' sebagai ' . $email : '') . '.');
  }

  public function putuskanDrive()
  {
    \App\Models\BackupOtomatis::ambil()->update([
      'google_refresh_token' => null,
      'google_email' => null,
      'google_folder_id' => null,
      'aktif' => false,
    ]);
    return back()->with('success', 'Google Drive diputuskan; backup otomatis dimatikan. Berkas yang sudah ada di Drive tidak dihapus.');
  }

  public function jalankanOtomatisSekarang()
  {
    $pengaturan = \App\Models\BackupOtomatis::ambil();
    if (!$pengaturan->terhubungDrive()) {
      return back()->with('error', 'Google Drive belum terhubung.');
    }
    [$sukses, $pesan] = \App\Support\BackupOtomatisRunner::jalankan($pengaturan);
    return back()->with($sukses ? 'success' : 'error', $pesan);
  }

  /** Nama berkas backup Drive yang sah untuk diunduh/dihapus. */
  private function namaBackupDriveAman(string $nama): ?string
  {
    $nama = basename($nama);
    return preg_match('/^myschool-[A-Za-z0-9._-]+$/', $nama) ? $nama : null;
  }

  /** Unduh satu berkas backup dari Google Drive. */
  public function unduhDrive(string $nama)
  {
    $nama = $this->namaBackupDriveAman($nama);
    $pengaturan = \App\Models\BackupOtomatis::ambil();
    if (!$nama || !$pengaturan->terhubungDrive()) {
      return back()->with('error', 'Berkas tidak sah atau Google Drive belum terhubung.');
    }
    File::ensureDirectoryExists($this->folderKerja());
    $path = $this->folderKerja() . '/unduh-drive-' . $nama;
    try {
      $ada = (new \App\Support\GoogleDriveBackup($pengaturan))->unduhKeBerkas($nama, $path);
    } catch (\Throwable $e) {
      return back()->with('error', $e->getMessage());
    }
    if (!$ada) {
      return back()->with('error', 'Berkas ' . $nama . ' sudah tidak ada di Drive (mungkin dihapus manual atau oleh retensi).');
    }
    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Hapus satu berkas backup dari Google Drive. */
  public function hapusDrive(string $nama)
  {
    $nama = $this->namaBackupDriveAman($nama);
    $pengaturan = \App\Models\BackupOtomatis::ambil();
    if (!$nama || !$pengaturan->terhubungDrive()) {
      return back()->with('error', 'Berkas tidak sah atau Google Drive belum terhubung.');
    }
    try {
      $ada = (new \App\Support\GoogleDriveBackup($pengaturan))->hapusBerkas($nama);
    } catch (\Throwable $e) {
      return back()->with('error', $e->getMessage());
    }
    return back()->with('success', $ada
      ? 'Berkas ' . $nama . ' dihapus dari Drive.'
      : 'Berkas ' . $nama . ' memang sudah tidak ada di Drive.');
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

}
