<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Simpan foto unggahan dalam keadaan terkompresi (GD, tanpa paket baru).
 *
 * Latar: foto kamera HP umumnya 4–10 MB sehingga menabrak batas validasi
 * unggah (galeri web sekolah menolak dengan "The foto.0 field must not be
 * greater than 4096 kilobytes"). Sekarang batas terima dinaikkan dan
 * berkasnya dikecilkan di server: sisi terpanjang dibatasi, orientasi
 * EXIF diperbaiki, hasil disimpan sebagai JPEG kualitas 82 — atau
 * WebP untuk foto yang hanya tampil di web (berita/galeri/hero/banner;
 * keputusan pemilik 2026-12-12). Foto siswa/PTK tetap JPEG karena
 * ikut tercetak di PDF yang tidak bisa membaca WebP. Bila GD server
 * tidak mendukung WebP, otomatis jatuh kembali ke JPEG.
 *
 * Bila berkas tidak bisa diproses GD (format tak didukung / GD tidak
 * tersedia), berkas asli disimpan apa adanya — unggahan tidak boleh
 * gagal hanya karena kompresornya menyerah.
 */
class KompresGambar
{
  /** Simpan dengan nama acak. Mengembalikan path relatif di disk public. */
  public static function simpan(UploadedFile $file, string $folder, int $maksSisi = 1600, int $kualitas = 82, string $format = 'jpg'): string
  {
    $hasil = static::proses($file, $maksSisi, $kualitas, $format);

    if ($hasil === null) {
      return $file->store($folder, 'public');
    }

    $path = trim($folder, '/') . '/' . Str::random(24) . '.' . $hasil[1];
    Storage::disk('public')->put($path, $hasil[0]);

    return $path;
  }

  /**
   * Simpan sebagai PNG dengan latar transparan dipertahankan
   * (logo/stempel/tanda tangan), diperkecil bertingkat sampai
   * hasilnya maks $maksBita. Mengembalikan path, atau null
   * bila tidak bisa diproses / hasil terkecil pun masih di
   * atas batas — pemanggil yang menolak dengan pesan jelas.
   */
  public static function simpanPng(UploadedFile $file, string $folder, int $maksSisi = 1754, int $maksBita = 2097152): ?string
  {
    if (!extension_loaded('gd')) {
      return null;
    }
    $pathAsli = $file->getRealPath();
    $info = $pathAsli ? @getimagesize($pathAsli) : false;
    if (!$pathAsli || $info === false) {
      return null;
    }
    $sumber = match ($info[2]) {
      IMAGETYPE_JPEG => @imagecreatefromjpeg($pathAsli),
      IMAGETYPE_PNG => @imagecreatefrompng($pathAsli),
      IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pathAsli) : false,
      default => false,
    };
    if (!$sumber) {
      return null;
    }
    $lebar = imagesx($sumber);
    $tinggi = imagesy($sumber);
    $terkecil = null;
    foreach ([$maksSisi, 1400, 1100, 900, 700, 512] as $sisi) {
      if ($sisi > $maksSisi) {
        continue;
      }
      $skala = min(1.0, $sisi / max($lebar, $tinggi));
      $kanvas = imagecreatetruecolor(max(1, (int) round($lebar * $skala)), max(1, (int) round($tinggi * $skala)));
      imagealphablending($kanvas, false);
      imagesavealpha($kanvas, true);
      $transparan = imagecolorallocatealpha($kanvas, 0, 0, 0, 127);
      imagefill($kanvas, 0, 0, $transparan);
      imagecopyresampled($kanvas, $sumber, 0, 0, 0, 0, imagesx($kanvas), imagesy($kanvas), $lebar, $tinggi);
      ob_start();
      imagepng($kanvas, null, 9);
      $hasil = ob_get_clean();
      imagedestroy($kanvas);
      if ($hasil === false || $hasil === '') {
        continue;
      }
      if ($terkecil === null || strlen($hasil) < strlen($terkecil)) {
        $terkecil = $hasil;
      }
      if (strlen($hasil) <= $maksBita) {
        break;
      }
    }
    imagedestroy($sumber);
    if ($terkecil === null || strlen($terkecil) > $maksBita) {
      return null;
    }
    $path = trim($folder, '/') . '/' . Str::random(24) . '.png';
    Storage::disk('public')->put($path, $terkecil);

    return $path;
  }

  /** Simpan dengan nama tetap (tanpa ekstensi) — pola foto siswa NISN.jpg. */
  public static function simpanDenganNama(UploadedFile $file, string $folder, string $nama, int $maksSisi = 1200, int $kualitas = 82): string
  {
    $hasil = static::proses($file, $maksSisi, $kualitas, 'jpg');

    if ($hasil === null) {
      return $file->storeAs($folder, $nama . '.' . $file->getClientOriginalExtension(), 'public');
    }

    $path = trim($folder, '/') . '/' . $nama . '.jpg';
    Storage::disk('public')->put($path, $hasil[0]);

    return $path;
  }

  /**
   * Kompres ulang berkas gambar yang sudah tersimpan di server
   * (menu Kelola Penyimpanan). Mengembalikan [isi, ekstensi], atau
   * null bila tidak bisa diproses. Pemanggil yang memutuskan
   * menulis hasilnya hanya bila lebih kecil dari berkas asal.
   */
  public static function kompresBerkas(string $path, int $maksSisi = 1600, int $kualitas = 82, string $format = 'jpg'): ?array
  {
    if (!is_file($path)) {
      return null;
    }
    return static::prosesPath($path, (int) filesize($path), $maksSisi, $kualitas, true, $format);
  }

  /** [isi, ekstensi] terkompresi, atau null bila tidak bisa / tidak perlu diproses. */
  private static function proses(UploadedFile $file, int $maksSisi, int $kualitas, string $format): ?array
  {
    $pathAsli = $file->getRealPath();
    if (!$pathAsli) {
      return null;
    }
    return static::prosesPath($pathAsli, (int) $file->getSize(), $maksSisi, $kualitas, false, $format);
  }

  private static function prosesPath(string $pathAsli, int $ukuranAsli, int $maksSisi, int $kualitas, bool $paksa, string $format): ?array
  {
    if (!extension_loaded('gd')) {
      return null;
    }

    $info = @getimagesize($pathAsli);
    if ($info === false) {
      return null;
    }

    $sumber = match ($info[2]) {
      IMAGETYPE_JPEG => @imagecreatefromjpeg($pathAsli),
      IMAGETYPE_PNG => @imagecreatefrompng($pathAsli),
      IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($pathAsli) : false,
      IMAGETYPE_GIF => @imagecreatefromgif($pathAsli),
      default => false,
    };
    if (!$sumber) {
      return null;
    }

    // Perbaiki orientasi dari EXIF (foto HP sering tersimpan miring).
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
      $exif = @exif_read_data($pathAsli);
      $orientasi = (int) ($exif['Orientation'] ?? 1);
      $sumber = match ($orientasi) {
        3 => imagerotate($sumber, 180, 0),
        6 => imagerotate($sumber, -90, 0),
        8 => imagerotate($sumber, 90, 0),
        2 => static::balik($sumber, IMG_FLIP_HORIZONTAL),
        4 => static::balik($sumber, IMG_FLIP_VERTICAL),
        5 => static::balik(imagerotate($sumber, -90, 0), IMG_FLIP_HORIZONTAL),
        7 => static::balik(imagerotate($sumber, 90, 0), IMG_FLIP_HORIZONTAL),
        default => $sumber,
      };
      if (!$sumber) {
        return null;
      }
    }

    $lebar = imagesx($sumber);
    $tinggi = imagesy($sumber);
    $skala = min(1.0, $maksSisi / max($lebar, $tinggi));

    // Berkas yang dimensinya sudah pas dan ukurannya kecil tidak
    // perlu di-encode ulang — hasilnya hanya akan lebih buruk /
    // lebih besar, dan di shared hosting ini menghemat CPU server
    // (kasus umum: foto yang sudah dikompresi browser lebih dulu).
    if (!$paksa && $skala >= 1.0 && $ukuranAsli <= 1_500_000) {
      imagedestroy($sumber);
      return null;
    }

    $lebarBaru = max(1, (int) round($lebar * $skala));
    $tinggiBaru = max(1, (int) round($tinggi * $skala));

    $keWebp = $format === 'webp' && function_exists('imagewebp');
    $kanvas = imagecreatetruecolor($lebarBaru, $tinggiBaru);
    if ($keWebp) {
      // WebP punya alpha: pertahankan transparansi apa adanya.
      imagealphablending($kanvas, false);
      imagesavealpha($kanvas, true);
      $transparan = imagecolorallocatealpha($kanvas, 0, 0, 0, 127);
      imagefill($kanvas, 0, 0, $transparan);
    } else {
      // Ratakan transparansi PNG/WebP ke putih (JPEG tidak punya alpha).
      $putih = imagecolorallocate($kanvas, 255, 255, 255);
      imagefill($kanvas, 0, 0, $putih);
    }
    imagecopyresampled($kanvas, $sumber, 0, 0, 0, 0, $lebarBaru, $tinggiBaru, $lebar, $tinggi);
    imagedestroy($sumber);

    ob_start();
    if ($keWebp) {
      imagewebp($kanvas, null, $kualitas);
    } else {
      imagejpeg($kanvas, null, $kualitas);
    }
    $hasil = ob_get_clean();
    imagedestroy($kanvas);

    return $hasil !== '' && $hasil !== false ? [$hasil, $keWebp ? 'webp' : 'jpg'] : null;
  }

  private static function balik($gambar, int $mode)
  {
    imageflip($gambar, $mode);
    return $gambar;
  }
}
