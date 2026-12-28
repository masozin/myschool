<?php

namespace App\Support;

/**
 * Daftar nama bank untuk pilihan dropdown isian bank:
 * rekening BOS sekolah, bank penerima SPJ, data induk
 * penerima, dan rekening PTK. Satu daftar bersama agar
 * nama yang tersimpan seragam dan perbandingan biaya
 * admin BI-FAST (bank penerima melawan bank BOS)
 * selalu tepat.
 *
 * Nama di daftar ini adalah nama baku yang tersimpan.
 * Bank yang tidak ada di daftar tetap bisa diketik
 * bebas lewat pilihan "Bank lain", jadi sekolah mana
 * pun tidak terkunci daftar ini.
 */
class DaftarBank
{
  /** @return array<string, list<string>> */
  public static function kelompok(): array
  {
    return [
      'Bank Pembangunan Daerah' => [
        'Bank Aceh Syariah',
        'Bank Sumut',
        'Bank Nagari',
        'Bank Riau Kepri Syariah',
        'Bank Jambi',
        'Bank Sumsel Babel',
        'Bank Bengkulu',
        'Bank Lampung',
        'Bank DKI',
        'Bank BJB',
        'Bank Jateng',
        'BPD DIY',
        'Bank Jatim',
        'Bank Banten',
        'Bank Kalbar',
        'Bank Kalteng',
        'Bank Kalsel',
        'Bank Kaltimtara',
        'Bank SulutGo',
        'Bank Sulteng',
        'Bank Sulselbar',
        'Bank Sultra',
        'Bank NTB Syariah',
        'Bank NTT',
        'Bank Maluku Malut',
        'Bank Papua',
        'BPD Bali',
      ],
      'Bank BUMN dan Syariah' => [
        'BRI',
        'BNI',
        'Bank Mandiri',
        'BTN',
        'BSI',
        'Bank Muamalat',
      ],
      'Bank Umum' => [
        'BCA',
        'CIMB Niaga',
        'Danamon',
        'Permata',
        'OCBC',
        'Panin',
        'Maybank',
        'Bank Mega',
        'Bank Sinarmas',
        'KB Bank',
        'SMBC Indonesia',
        'UOB',
        'HSBC',
        'Bank Commonwealth',
        'Bank Artha Graha',
        'Bank Bumi Arta',
        'Bank Capital',
        'Bank Ganesha',
        'Bank Ina',
        'Bank Index Selindo',
        'Bank JTrust',
        'Bank Maspion',
        'Bank Mayapada',
        'Bank Mestika',
        'Bank Multiarta Sentosa',
        'Bank Nationalnobu',
        'Bank Oke Indonesia',
        'Bank QNB Indonesia',
        'Bank Resona Perdania',
        'Bank SBI Indonesia',
        'Bank Shinhan Indonesia',
        'Bank Victoria',
        'Bank Woori Saudara',
      ],
      'Bank Digital' => [
        'Bank Jago',
        'SeaBank',
        'Allo Bank',
        'Bank Neo Commerce',
        'blu by BCA Digital',
        'LINE Bank',
        'Krom Bank',
        'Bank Aladin Syariah',
        'Bank BCA Syariah',
        'Bank BJB Syariah',
        'Bank Mega Syariah',
        'Bank Panin Dubai Syariah',
        'Bank Victoria Syariah',
      ],
    ];
  }

  /** @return list<string> */
  public static function semua(): array
  {
    $semua = [];
    foreach (self::kelompok() as $daftar) {
      $semua = array_merge($semua, $daftar);
    }

    return $semua;
  }
}
