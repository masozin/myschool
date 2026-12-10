<?php

namespace App\Support;

/**
 * Pembersih teks target capaian menjadi frasa bahan deskripsi
 * (perintah pemilik 2026-12-10). Deskripsi rapor menyisipkan
 * teks target ke templat "Menunjukkan penguasaan yang baik
 * dalam ___" / "Perlu penguatan dalam ___", jadi teksnya
 * harus berupa frasa kelanjutan kalimat — bukan kalimat utuh
 * bersubjek. Guru kerap menulis "Peserta didik memahami ..."
 * atau "Siswa mampu ..." (padahal panduan resmi memerintahkan
 * TP ditulis huruf kecil, langsung kompetensi + konten, tanpa
 * awalan itu); pembersih ini membuang awalan subjek + kata
 * bantu kemampuannya dan menurunkan huruf pertama kata biasa,
 * supaya bank yang terlanjur tertulis kalimat utuh tetap
 * menghasilkan deskripsi yang enak dibaca. Teks tersimpan
 * TIDAK diubah — pembersihan hanya pada hasil bacaan lewat
 * accessor ringkasan.
 */
class TeksCapaian
{
  /** Subjek lazim di awal kalimat TP (huruf kecil semua). */
  private const SUBJEK = ['peserta didik', 'anak didik', 'siswa', 'murid', 'pelajar', 'anak'];

  /** Kata bantu kemampuan yang lazim mengikuti subjek. */
  private const BANTU = ['dapat', 'mampu', 'bisa', 'sanggup'];

  public static function ringkas(?string $teks): string
  {
    $s = rtrim(trim((string) $teks), '.');
    if ($s === '') {
      return '';
    }
    // Buang awalan subjek (+ kata bantu sesudahnya). Diulang
    // sekali lagi untuk berjaga-jaga terhadap awalan ganda.
    for ($i = 0; $i < 2; $i++) {
      $baru = self::buangSubjek($s);
      if ($baru === $s) {
        break;
      }
      $s = $baru;
    }
    // Kata bantu tunggal di awal tanpa subjek ("Dapat
    // memahami ...") ikut dibuang.
    $s = self::buangBantu($s);
    // Turunkan huruf pertama bila kata biasa (huruf keduanya
    // kecil); singkatan seperti "IPA" / "KD" dibiarkan.
    if (mb_strlen($s) >= 2) {
      $pertama = mb_substr($s, 0, 1);
      $kedua = mb_substr($s, 1, 1);
      if (preg_match('/\p{L}/u', $pertama)
        && mb_strtoupper($pertama) === $pertama
        && mb_strtolower($kedua) === $kedua) {
        $s = mb_strtolower($pertama) . mb_substr($s, 1);
      }
    }

    return $s;
  }

  /** Buang subjek di awal teks; kata bantu sesudahnya ikut. */
  private static function buangSubjek(string $s): string
  {
    $rendah = mb_strtolower($s);
    foreach (self::SUBJEK as $subjek) {
      if (str_starts_with($rendah, $subjek . ' ')) {
        return self::buangBantu(trim(mb_substr($s, mb_strlen($subjek))));
      }
    }

    return $s;
  }

  /** Buang kata bantu kemampuan di awal teks. */
  private static function buangBantu(string $s): string
  {
    $rendah = mb_strtolower($s);
    foreach (self::BANTU as $bantu) {
      if (str_starts_with($rendah, $bantu . ' ')) {
        return trim(mb_substr($s, mb_strlen($bantu)));
      }
    }

    return $s;
  }
}
