<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
 * KEAMANAN (celah 3, 2026-12-21): berkas asli TIDAK PERNAH disimpan
 * apa adanya ke disk public. Semua unggahan selalu di-encode ulang
 * server (termasuk foto kecil yang sudah dikompresi browser), nama
 * berkas acak, dan ekstensi berasal dari hasil encode server —
 * bukan dari nama kiriman. Bila berkas tidak bisa diproses GD
 * (bukan gambar / format tak didukung / GD tidak tersedia),
 * unggahan DITOLAK dengan ValidationException; menyimpan asli
 * akan membuka jalan berkas berkedok gambar (mis. .php) masuk
 * folder publik.
 */
class KompresGambar
{
  /**
   * Simpan dengan nama acak sesudah di-encode ulang server.
   * Mengembalikan path relatif di disk public.
   *
   * @throws ValidationException bila gambar tidak bisa diproses —
   *         berkas asli tidak pernah disimpan apa adanya.
   *         $field = nama field formulir untuk pesan penolakan.
   */
  public static function simpan(UploadedFile $file, string $folder, int $maksSisi = 1600, int $kualitas = 82, string $format = 'jpg', string $field = 'foto'): string
  {
    $hasil = static::proses($file, $maksSisi, $kualitas, $format);

    if ($hasil === null) {
      throw ValidationException::withMessages([
        $field => extension_loaded('gd')
          ? 'Gambar tidak dapat dibaca atau diproses server. Gunakan foto JPG, PNG, atau WebP yang utuh, lalu unggah lagi.'
          : 'Server tidak dapat memproses gambar (ekstensi GD tidak tersedia), jadi unggahan ditolak demi keamanan. Hubungi Admin.',
      ]);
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
    return static::prosesPath($path, $maksSisi, $kualitas, $format);
  }

  /** [isi, ekstensi] hasil encode ulang, atau null bila tidak bisa diproses. */
  private static function proses(UploadedFile $file, int $maksSisi, int $kualitas, string $format): ?array
  {
    $pathAsli = $file->getRealPath();
    if (!$pathAsli) {
      return null;
    }
    return static::prosesPath($pathAsli, $maksSisi, $kualitas, $format);
  }

  private static function prosesPath(string $pathAsli, int $maksSisi, int $kualitas, string $format): ?array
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

    // Tidak ada jalan pintas "sudah kecil, simpan apa adanya":
    // encode ulang inilah yang membuang isi berkedok di dalam
    // berkas gambar dan menjamin ekstensi tersimpan berasal
    // dari server. Foto kecil pun melewati encode ini.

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
