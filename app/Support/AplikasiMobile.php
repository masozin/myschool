<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Rilis terbaru aplikasi MySchool Mobile (GitHub Releases
 * masozin/myschool-mobile) untuk kartu unduhan di halaman
 * login dan dashboard. Hasil diambil dari API GitHub lalu
 * di-cache; gagal ambil (offline, belum ada rilis, batas
 * API) mengembalikan null dan halaman tetap tampil dengan
 * tautan tetap ke halaman rilis.
 */
class AplikasiMobile
{
  /** Halaman rilis terbaru — alamat tetap, tidak bergantung nama berkas. */
  public const URL_RILIS = 'https://github.com/masozin/myschool-mobile/releases/latest';

  private const URL_API = 'https://api.github.com/repos/masozin/myschool-mobile/releases/latest';

  /**
   * @return array{versi: string, url_unduh: string, ukuran_mb: ?float}|null
   *         null bila rilis belum ada / tidak terbaca.
   */
  public static function rilisTerbaru(): ?array
  {
    $tersimpan = Cache::get('aplikasi_mobile_rilis');
    if (is_array($tersimpan)) {
      return $tersimpan['data'] ?? null;
    }

    $data = null;
    try {
      $respons = Http::timeout(3)
        ->acceptJson()
        ->withHeaders(['User-Agent' => 'MySchool-Web'])
        ->get(self::URL_API);

      if ($respons->successful()) {
        $rilis = $respons->json();
        $asetApk = collect($rilis['assets'] ?? [])
          ->first(fn ($aset) => str_ends_with(strtolower($aset['name'] ?? ''), '.apk'));

        if ($asetApk && !empty($asetApk['browser_download_url'])) {
          $data = [
            'versi' => ltrim((string) ($rilis['tag_name'] ?? ''), 'vV'),
            'url_unduh' => $asetApk['browser_download_url'],
            'ukuran_mb' => isset($asetApk['size'])
              ? round($asetApk['size'] / 1048576, 1)
              : null,
          ];
        }
      }
    } catch (Throwable) {
      $data = null;
    }

    // Berhasil: cache 6 jam. Gagal: 10 menit saja agar rilis
    // pertama yang baru diterbitkan cepat muncul.
    Cache::put(
      'aplikasi_mobile_rilis',
      ['data' => $data],
      $data ? now()->addHours(6) : now()->addMinutes(10)
    );

    return $data;
  }

  /**
   * Kode QR (data URI PNG) menuju URL unduhan yang sama
   * dengan tombol, untuk dipindai HP dari layar PC lewat
   * modal yang dibuka klik Unduh. Dibuat di server dengan
   * pustaka yang sudah terpasang, tanpa layanan QR pihak
   * ketiga. null bila gagal dibuat — klik Unduh di PC tetap
   * mengunduh langsung seperti di HP.
   */
  public static function qrUnduh(string $url): ?string
  {
    try {
      return Cache::remember(
        'aplikasi_mobile_qr_besar_' . md5($url),
        now()->addHours(6),
        function () use ($url) {
          $opsi = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'imageTransparent' => false,
            'imageBase64' => true,
          ]);

          return (new QRCode($opsi))->render($url);
        }
      );
    } catch (Throwable) {
      return null;
    }
  }
}
