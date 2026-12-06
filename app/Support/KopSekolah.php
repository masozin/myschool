<?php

namespace App\Support;

use App\Models\Sekolah;
use App\Models\SekolahLogo;

/**
 * Susunan kop surat sekolah — satu sumber untuk semua
 * dokumen cetak & Word: gambar kop (bila sekolah
 * mengunggah kop jadi) atau kop teks pemerintah
 * sebagai cadangan, lengkap dengan logo Pemda
 * (kabupaten) untuk sisi kiri kop teks.
 *
 * Format kop teks (keputusan pemilik 2026-12-06,
 * semua rata tengah, logo Pemda di kiri):
 *   PEMERINTAH KABUPATEN/KOTA ...   (11pt tebal)
 *   DINAS PENDIDIKAN DAN KEBUDAYAAN (12pt tebal)
 *   NAMA SEKOLAH                    (14pt tebal)
 *   NPSN: ...    TERAKREDITASI ...  (10pt tebal)
 *   Alamat: ...                     (9pt)
 *
 * Akreditasi dibaca dari detail sekolah
 * (tabel_sekolah_detail.akreditasi); kosong =
 * bagian TERAKREDITASI tidak ditampilkan.
 */
class KopSekolah
{
  /**
   * @return array{
   *   kop: ?string, logo_pemda: ?string, kop_pemerintah: string,
   *   nama_sekolah: string, npsn: ?string, akreditasi: ?string,
   *   alamat_kop: string, email: ?string
   * }
   */
  public static function data(Sekolah $sekolah, string $tipeKop = SekolahLogo::TIPE_KOP_LANDSCAPE): array
  {
    $detail = $sekolah->detailTerbaru;

    $kop = SekolahLogo::where('sekolah_id', $sekolah->id)
      ->where('tipe', $tipeKop)
      ->first();
    $logoPemda = SekolahLogo::where('sekolah_id', $sekolah->id)
      ->where('tipe', SekolahLogo::TIPE_LOGO_KABUPATEN)
      ->first();

    $namaKab = $detail?->regency?->name;
    $metaDesa = $detail?->village?->meta;
    $akreditasi = $detail?->akreditasi;

    return [
      'kop' => $kop?->absolute_path,
      'logo_pemda' => $logoPemda?->absolute_path,
      // Nama kabupaten/kota dari basis data sudah
      // membawa keterangan Kabupaten/Kota — jangan
      // ditambah awalan lagi (keputusan pemilik).
      'kop_pemerintah' => $namaKab
        ? 'PEMERINTAH ' . strtoupper($namaKab)
        : 'PEMERINTAH',
      'nama_sekolah' => $detail?->nama_sekolah ?? 'Sekolah #' . $sekolah->id,
      'npsn' => $sekolah->npsn,
      'akreditasi' => $akreditasi ? strtoupper(trim((string) $akreditasi)) : null,
      'alamat_kop' => trim(implode(' ', array_filter([
        $detail?->alamat_sekolah,
        $detail?->village ? 'Desa ' . $detail->village->name : null,
        $detail?->district ? 'Kec. ' . $detail->district->name : null,
        $namaKab ?: null,
        is_array($metaDesa) && !empty($metaDesa['pos']) ? 'Kode Pos ' . $metaDesa['pos'] : null,
      ]))),
      'email' => $detail?->email,
    ];
  }
}
