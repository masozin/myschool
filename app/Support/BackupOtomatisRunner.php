<?php

namespace App\Support;

use App\Models\BackupOtomatis;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Menjalankan backup otomatis ke Google Drive: membuat berkas
 * (database saja atau lengkap, opsional terenkripsi kata
 * sandi), mengunggahnya, menerapkan retensi, dan mencatat
 * hasilnya di pengaturan + riwayat backup.
 */
class BackupOtomatisRunner
{
  /**
   * Apakah jadwal sudah jatuh tempo dan belum dijalankan pada
   * slot ini. Slot = hari ini sesudah jam jadwal (dan hari
   * yang cocok untuk mingguan); satu percobaan per slot,
   * berhasil atau gagal, supaya cron per menit tidak
   * mengulang unggahan gagal terus-menerus.
   */
  public static function jatuhTempo(BackupOtomatis $p): bool
  {
    if (!$p->aktif || !$p->terhubungDrive()) {
      return false;
    }
    $sekarang = now();
    if ($p->frekuensi === 'mingguan' && $p->hari !== null && (int) $sekarang->dayOfWeek !== (int) $p->hari) {
      return false;
    }
    if ($sekarang->format('H:i') < $p->jam) {
      return false;
    }
    // Slot hari ini dianggap terpakai hanya bila jalan terakhir
    // terjadi pada/sesudah jam jadwal; jalan manual pagi hari
    // tidak membatalkan jadwal malamnya.
    return !$p->terakhir_jalan_at
      || !$p->terakhir_jalan_at->isToday()
      || $p->terakhir_jalan_at->format('H:i') < $p->jam;
  }

  /**
   * Jalankan satu backup otomatis. Mengembalikan
   * [sukses, pesan]. Kegagalan dicatat, tidak dilempar.
   * Jalan manual (tombol Jalankan Sekarang) tidak menghabiskan
   * slot jadwal hari itu: hanya jalan terjadwal yang mengisi
   * terakhir_jalan_at, penanda slot pada jatuhTempo().
   */
  public static function jalankan(BackupOtomatis $p, bool $terjadwal = false): array
  {
    @set_time_limit(900);
    $pembuat = new PembuatBackup();
    $path = null;
    $pathKirim = null;
    try {
      if (!$p->terhubungDrive()) {
        throw new \RuntimeException('Google Drive belum terhubung.');
      }

      if ($p->jenis === 'lengkap') {
        $hasil = $pembuat->buatLengkap();
        if ($hasil === null) {
          throw new \RuntimeException('Gagal membuat berkas ZIP backup lengkap di server.');
        }
        [$path, $nama] = $hasil;
      } else {
        [$path, $nama] = $pembuat->buatDatabase();
      }

      $pathKirim = $path;
      $namaKirim = $nama;
      if (!empty($p->kata_sandi)) {
        [$pathKirim, $namaKirim] = self::enkripsi($path, $nama, $p->kata_sandi, $pembuat->folderKerja());
      }

      $drive = new GoogleDriveBackup($p);
      $drive->unggah($pathKirim, $namaKirim);
      $dihapus = $drive->terapkanRetensi((int) $p->retensi);

      $pesan = 'Terunggah ke Google Drive sebagai ' . $namaKirim
        . ($dihapus > 0 ? "; {$dihapus} backup lama dihapus (retensi {$p->retensi})." : '.');
      $p->update(array_filter([
        'terakhir_jalan_at' => $terjadwal ? now() : null,
        'terakhir_sukses_at' => now(),
        'terakhir_status' => 'sukses',
        'terakhir_pesan' => $pesan,
      ], fn ($v) => $v !== null));
      $pembuat->catatRiwayat('Otomatis ke Drive (' . $p->jenis . ')', $namaKirim, (int) File::size($pathKirim));
      return [true, $pesan];
    } catch (\Throwable $e) {
      $pesan = $e->getMessage();
      $p->update(array_filter([
        'terakhir_jalan_at' => $terjadwal ? now() : null,
        'terakhir_status' => 'gagal',
        'terakhir_pesan' => $pesan,
      ], fn ($v) => $v !== null));
      $pembuat->catatRiwayat('Otomatis ke Drive GAGAL', '-', 0);
      return [false, $pesan];
    } finally {
      if ($path && File::exists($path)) {
        File::delete($path);
      }
      if ($pathKirim && $pathKirim !== $path && File::exists($pathKirim)) {
        File::delete($pathKirim);
      }
    }
  }

  /**
   * Bungkus berkas backup dalam ZIP terenkripsi AES-256.
   * Mengembalikan [path, nama]. Bila server tidak mendukung
   * enkripsi ZIP, gagal terang-terangan — tidak pernah
   * mengunggah tanpa enkripsi diam-diam.
   */
  private static function enkripsi(string $path, string $nama, string $kataSandi, string $folder): array
  {
    if (!method_exists(ZipArchive::class, 'setEncryptionName') || !defined('ZipArchive::EM_AES_256')) {
      throw new \RuntimeException('Server tidak mendukung enkripsi ZIP AES-256; backup tidak diunggah tanpa enkripsi.');
    }
    $namaZip = preg_replace('/\.(sql\.gz|zip)$/', '', $nama) . '-terenkripsi.zip';
    $pathZip = $folder . '/' . $namaZip;
    $zip = new ZipArchive();
    if ($zip->open($pathZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
      throw new \RuntimeException('Gagal membuat ZIP terenkripsi di server.');
    }
    $zip->setPassword($kataSandi);
    $zip->addFile($path, $nama);
    $zip->setEncryptionName($nama, ZipArchive::EM_AES_256);
    $zip->close();
    return [$pathZip, $namaZip];
  }
}
