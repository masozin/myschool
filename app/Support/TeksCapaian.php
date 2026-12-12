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
 * accessor ringkasan. Di bawahnya, bersihkan() menyapu
 * kotoran tempelan (ganti baris, markdown, peluru daftar,
 * karakter tak terlihat) dan dipakai juga jalur simpan
 * target supaya teks tersimpan ikut rapi.
 */
class TeksCapaian
{
  /** Subjek lazim di awal kalimat TP (huruf kecil semua). */
  private const SUBJEK = ['peserta didik', 'anak didik', 'siswa', 'murid', 'pelajar', 'anak'];

  /** Kata bantu kemampuan yang lazim mengikuti subjek. */
  private const BANTU = ['dapat', 'mampu', 'bisa', 'sanggup'];

  /**
   * Sanitasi tempelan guru (perintah pemilik 2026-12-10): teks
   * target lazimnya disalin dari PDF / internet / AI, jadi
   * bawaannya ikut terbawa — ganti baris & tab di tengah
   * kalimat, spasi ganda dan spasi tak-putus (NBSP), karakter
   * lebar-nol tak terlihat, penanda markdown (**tebal**),
   * peluru/penomoran daftar ("1. ", "• ", "TP 2:"), kutip
   * lengkung, tanda pisah panjang, ligatur hasil salin PDF
   * (ﬁ), dan tanda baca akhir. Semuanya dibersihkan di sini;
   * dipakai ringkas() (bacaan — menjangkau data lama) dan
   * jalur simpan target (teks tersimpan ikut rapi). Isi kata
   * dan huruf besar/kecil tidak diubah — itu urusan ringkas().
   *
   * Dua rasa: bersihkan() untuk FRASA yang disisipkan di
   * tengah kalimat (target capaian — tanda baca akhir
   * dibuang), bersihkanKalimat() untuk KALIMAT utuh yang
   * tercetak apa adanya (deskripsi manual, narasi
   * kokurikuler, keterangan ekskul, catatan wali — titik
   * akhir dipertahankan, titik ganda dirapikan).
   */
  public static function bersihkan(?string $teks): string
  {
    return self::sapu($teks, true);
  }

  public static function bersihkanKalimat(?string $teks): string
  {
    return self::sapu($teks, false);
  }

  private static function sapu(?string $teks, bool $frasa): string
  {
    $s = (string) $teks;
    // Karakter tak terlihat & kendali (selain whitespace).
    $s = preg_replace('/[\x{200B}\x{200C}\x{200D}\x{FEFF}\x{00AD}\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $s) ?? $s;
    // Ligatur salinan PDF.
    $s = strtr($s, ['ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl']);
    // Kutip lengkung & tanda pisah panjang dinormalkan.
    $s = strtr($s, ['“' => '"', '”' => '"', '„' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-']);
    // Penanda markdown tempelan AI: **tebal**, __tebal__, `kode`.
    $s = str_replace(['**', '__', '`', '*'], '', $s);
    // Semua whitespace (ganti baris, tab, NBSP, spasi unicode
    // lain) menjadi satu spasi biasa.
    $s = preg_replace('/[\s\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]+/u', ' ', $s) ?? $s;
    $s = trim($s);
    // Peluru / penomoran daftar di awal ("1. ", "a) ", "• ",
    // "- ", "TP 2:") dibuang berulang sampai bersih.
    do {
      $baru = preg_replace('/^(?:TP\s*\d+\s*[:.\-]|[•·▪◦●○\-+>]|\d{1,2}[.)]|[a-zA-Z][.)])\s+/iu', '', $s) ?? $s;
      $berubah = $baru !== $s;
      $s = trim($baru);
    } while ($berubah && $s !== '');
    // Kutip yang membungkus seluruh teks dibuang.
    if (mb_strlen($s) >= 2 && str_starts_with($s, '"') && str_ends_with($s, '"')) {
      $s = trim(mb_substr($s, 1, -1));
    }
    if ($frasa) {
      // Tanda baca akhir tidak dipakai: frasa ini disisipkan
      // di tengah kalimat deskripsi yang titiknya ditambah
      // templat.
      $s = rtrim($s, '.,;:');
    } else {
      // Kalimat utuh: tanda akhir dipertahankan; titik ganda
      // bekas tempelan dirapikan menjadi satu.
      $s = preg_replace('/\.{2,}$/', '.', $s) ?? $s;
    }

    return trim($s);
  }

  public static function ringkas(?string $teks): string
  {
    $s = self::bersihkan($teks);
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
    // Hanya kalimat pertama yang masuk deskripsi (keputusan
    // pemilik 2026-12-12): target yang terlanjur berisi
    // gabungan banyak TP tidak membuat deskripsi rapor
    // sepanjang satu halaman. Teks tersimpan tidak diubah.
    $s = self::kalimatPertama($s);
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

  /**
   * Rapikan deskripsi yang SUDAH tersimpan (galat 2026-12-12):
   * deskripsi lama tersusun sebelum pembersih subjek ada,
   * sehingga tercetak "Menunjukkan penguasaan yang baik dalam
   * Murid mampu mengidentifikasi ... dan Murid mampu
   * menyampaikan ...". Subjek + kata bantu sesudah "dalam" /
   * "dan" di tengah kalimat dibuang; awal kalimat tidak
   * disentuh (deskripsi manual guru bisa sah diawali subjek).
   * Dipakai saat cetak; teks tersimpan tidak diubah.
   */
  public static function rapikanSubjekGanda(?string $teks): string
  {
    $s = (string) $teks;
    $subjek = implode('|', self::SUBJEK);
    $bantu = implode('|', self::BANTU);

    $s = preg_replace('/\b(dalam|dan)\s+(?:' . $subjek . ')\s+(?:' . $bantu . ')\s+/iu', '$1 ', $s) ?? $s;
    // Deskripsi lama dari target gabungan banyak TP dipotong
    // per bagian: kalimat pertama capaian tertinggi dan
    // kalimat pertama perlu penguatan (keputusan pemilik
    // 2026-12-12).
    $posisi = mb_stripos($s, 'Perlu penguatan dalam');
    if ($posisi !== false && $posisi > 0) {
      $tinggi = self::kalimatPertama(mb_substr($s, 0, $posisi));
      $rendah = self::kalimatPertama(mb_substr($s, $posisi));

      return $tinggi . '. ' . $rendah . '.';
    }

    return $s;
  }

  /** Teks sampai titik pertama yang mengawali kalimat baru. */
  public static function kalimatPertama(string $s): string
  {
    $bagian = preg_split('/(?<=[.!?])\s+(?=\p{Lu})/u', trim($s), 2);

    return rtrim(trim($bagian[0] ?? $s), '.,;:');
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
