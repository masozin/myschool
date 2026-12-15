<?php

namespace App\Support;

/**
 * Pembersih teks untuk cetak PDF rapor (laporan pemilik
 * 2026-12-15): pada pelajaran agama ada karakter yang
 * tercetak sebagai tanda tanya. Font inti dompdf
 * (Helvetica/Times) hanya mengenal himpunan karakter
 * terbatas, sedangkan nama mapel, deskripsi, dan catatan
 * berasal dari ketikan/tempelan guru, impor, atau AI yang
 * kerap membawa apostrof lengkung (Al-Qur’an), kutip
 * lengkung, tanda pisah panjang, elipsis, spasi tak-putus,
 * dan karakter tak terlihat. Karakter di luar himpunan
 * font itu diganti dompdf menjadi tanda tanya.
 *
 * Di sini karakter bermasalah diubah menjadi padanan aman
 * yang pasti ada di font inti, HANYA untuk hasil cetak —
 * teks tersimpan di database tidak diubah. Diterapkan
 * rekursif ke seluruh data cetak rapor (nama mapel,
 * deskripsi, nama siswa/sekolah, narasi kokurikuler,
 * ekskul, catatan wali, tanda tangan, sampul, identitas,
 * P5) supaya penyakit yang sama tidak muncul di tempat
 * lain.
 */
class TeksCetak
{
  /** Padanan aman karakter tipografi yang lazim terbawa tempelan. */
  private const PADANAN = [
    // Apostrof & kutip tunggal lengkung / miring.
    '‘' => "'", '’' => "'", '‚' => "'", '‛' => "'",
    '′' => "'", 'ʼ' => "'", 'ʿ' => "'", 'ʾ' => "'",
    '´' => "'", '`' => "'",
    // Kutip ganda lengkung.
    '“' => '"', '”' => '"', '„' => '"', '‟' => '"', '″' => '"',
    '«' => '"', '»' => '"', '‹' => '<', '›' => '>',
    // Tanda pisah & minus.
    '–' => '-', '—' => '-', '―' => '-', '−' => '-',
    // Elipsis & peluru.
    '…' => '...', '•' => '-', '·' => '.', '▪' => '-', '◦' => '-',
    // Ligatur salinan PDF.
    'ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl',
    // Simbol yang tidak ada di font inti.
    '≤' => '<=', '≥' => '>=', '≠' => '!=', '→' => '->',
    '✓' => 'v', '✔' => 'v',
    // Transliterasi Arab pada teks agama (contoh laporan
    // 2026-12-15: al-ʿAdl, al-Ḥamīd, aṣ-Ṣabūr tercetak
    // bertanda tanya): ayn/hamzah menjadi apostrof biasa,
    // huruf bertitik bawah dan berdiakritik lain menjadi
    // huruf dasarnya, makron dilepas. Ditulis dengan escape
    // unicode agar berkas aman dari kerusakan encoding.
    "\u{02BB}" => "'", "\u{02BD}" => "'", "\u{02C8}" => "'",
    "\u{02BC}" => "'",
    // Bertitik bawah / bertitik atas (ḥ ṣ ṭ ḍ ẓ dan kawan).
    "\u{1E25}" => 'h', "\u{1E24}" => 'H',
    "\u{1E63}" => 's', "\u{1E62}" => 'S',
    "\u{1E6D}" => 't', "\u{1E6C}" => 'T',
    "\u{1E0D}" => 'd', "\u{1E0C}" => 'D',
    "\u{1E93}" => 'z', "\u{1E92}" => 'Z',
    "\u{1E47}" => 'n', "\u{1E46}" => 'N',
    "\u{1E43}" => 'm', "\u{1E42}" => 'M',
    "\u{1E5B}" => 'r', "\u{1E5A}" => 'R',
    "\u{1E37}" => 'l', "\u{1E36}" => 'L',
    "\u{1E2B}" => 'h', "\u{1E2A}" => 'H',
    "\u{1E6F}" => 't', "\u{1E6E}" => 'T',
    "\u{1E13}" => 'd', "\u{1E12}" => 'D',
    "\u{1E96}" => 'h', "\u{1E97}" => 't', "\u{1E98}" => 'w',
    "\u{1E99}" => 'y', "\u{1E9A}" => 'a',
    // Makron & vokal panjang (ā ī ū ē ō ȳ).
    "\u{0101}" => 'a', "\u{0100}" => 'A',
    "\u{012B}" => 'i', "\u{012A}" => 'I',
    "\u{016B}" => 'u', "\u{016A}" => 'U',
    "\u{0113}" => 'e', "\u{0112}" => 'E',
    "\u{014D}" => 'o', "\u{014C}" => 'O',
    "\u{0233}" => 'y', "\u{0232}" => 'Y',
    // Diakritik Latin lain yang lazim dari tempelan teks
    // agama/asing (š ž č ğ ş ı ŋ dan sejenisnya).
    "\u{0161}" => 's', "\u{0160}" => 'S',
    "\u{017E}" => 'z', "\u{017D}" => 'Z',
    "\u{010D}" => 'c', "\u{010C}" => 'C',
    "\u{011F}" => 'g', "\u{011E}" => 'G',
    "\u{015F}" => 's', "\u{015E}" => 'S',
    "\u{0131}" => 'i', "\u{0130}" => 'I',
    "\u{014B}" => 'ng', "\u{014A}" => 'Ng',
    "\u{1E21}" => 'g', "\u{1E20}" => 'G',
    "\u{0107}" => 'c', "\u{0106}" => 'C',
    "\u{0142}" => 'l', "\u{0141}" => 'L',
    "\u{0111}" => 'd', "\u{0110}" => 'D',
    "\u{00F0}" => 'd', "\u{00D0}" => 'D',
    "\u{00FE}" => 'th', "\u{00DE}" => 'Th',
  ];

  /** Bersihkan satu teks; null tetap null. */
  public static function bersih(?string $teks): ?string
  {
    if ($teks === null) {
      return null;
    }
    $s = strtr($teks, self::PADANAN);
    // Diakritik gabungan (combining) dari tempelan, mis.
    // h + titik bawah gabungan atau a + makron gabungan:
    // tandanya dilepas, huruf dasarnya tetap.
    $s = preg_replace('/[\x{0300}-\x{036F}]/u', '', $s) ?? $s;
    // Karakter tak terlihat: lebar-nol, BOM, soft hyphen,
    // penanda arah teks, dan karakter kendali selain
    // whitespace biasa.
    $s = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}\x{00AD}\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $s) ?? $s;
    // Spasi tak-putus dan spasi unicode lain menjadi spasi
    // biasa (tanpa meruntuhkan ganti baris yang sah).
    $s = preg_replace('/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', ' ', $s) ?? $s;

    return $s;
  }

  /**
   * Bersihkan semua string di dalam struktur data cetak
   * (array bersarang); nilai bukan string (angka, boolean,
   * null) dibiarkan apa adanya.
   */
  public static function rekursif(mixed $data): mixed
  {
    if (is_string($data)) {
      return self::bersih($data);
    }
    if (is_array($data)) {
      foreach ($data as $kunci => $nilai) {
        $data[$kunci] = self::rekursif($nilai);
      }
    }

    return $data;
  }
}
