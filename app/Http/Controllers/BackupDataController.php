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
 * Pemulihan TIDAK disediakan di aplikasi: berkas .sql.gz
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

    return view('content.backup.index', compact('infoDb', 'infoBerkas', 'riwayat'));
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
