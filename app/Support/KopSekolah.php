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
        $detail?->village ? 'Desa ' . self::judulNamaPublik($detail->village->name) : null,
        $detail?->district ? 'Kec. ' . self::judulNamaPublik($detail->district->name) : null,
        $namaKab ? self::judulNamaPublik($namaKab) : null,
        // Kode pos isian sekolah didahulukan; meta
        // desa Laravolt hanya cadangan.
        $detail?->kode_pos
          ? 'Kode Pos ' . $detail->kode_pos
          : (is_array($metaDesa) && !empty($metaDesa['pos']) ? 'Kode Pos ' . $metaDesa['pos'] : null),
      ]))),
      'email' => $detail?->email,
    ];
  }

  /**
   * Nama wilayah di basis data Laravolt tersimpan
   * HURUF BESAR semua (mis. 'BELITANG II'); untuk
   * baris alamat tampilkan sebagai huruf judul
   * ('Belitang II') — angka Romawi di akhir nama
   * kecamatan dikembalikan ke huruf besar.
   */
  public static function judulNamaPublik(?string $nama): string
  {
    $judul = ucwords(strtolower(trim((string) $nama)));

    return preg_replace_callback(
      '/\b(Ii|Iii|Iv|Vi|Vii|Viii|Ix|Xi|Xii)\b/',
      fn($m) => strtoupper($m[1]),
      $judul
    );
  }
}
