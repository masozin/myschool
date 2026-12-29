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

  /**
   * Samakan nama bank untuk mencocokkan nilai lama
   * dengan daftar: huruf kecil, awalan PT/Bank/BPD
   * dibuang, nama panjang yang umum dipetakan ke
   * singkatannya. Cermin samakan() di partial
   * pilihan-bank agar tampilan server dan JavaScript
   * memilih opsi yang sama.
   */
  public static function samakan(?string $nama): string
  {
    $s = mb_strtolower((string) $nama);
    $s = preg_replace('/[^a-z0-9 ]/', ' ', $s);
    $s = trim(preg_replace('/\s+/', ' ', $s));
    $s = preg_replace('/^pt /', '', $s);
    $s = preg_replace('/^bank /', '', $s);
    $s = preg_replace('/^bpd /', '', $s);
    $peta = [
      'rakyat indonesia' => 'bri',
      'negara indonesia' => 'bni',
      'central asia' => 'bca',
      'tabungan negara' => 'btn',
      'syariah indonesia' => 'bsi',
      'sumsel babel' => 'sumselbabel',
      'sumatera selatan dan bangka belitung' => 'sumselbabel',
      'sumsel dan babel' => 'sumselbabel',
      'pembangunan daerah jawa barat dan banten' => 'bjb',
      'jawa barat dan banten' => 'bjb',
      'pembangunan daerah jawa tengah' => 'jateng',
      'pembangunan daerah jawa timur' => 'jatim',
      'pembangunan daerah di yogyakarta' => 'diy',
      'daerah istimewa yogyakarta' => 'diy',
      'pembangunan daerah bali' => 'bali',
      'sumatera utara' => 'sumut',
      'sumatera barat' => 'nagari',
      'riau kepulauan riau' => 'riaukeprisyariah',
      'riau kepri' => 'riaukeprisyariah',
      'kalimantan barat' => 'kalbar',
      'kalimantan tengah' => 'kalteng',
      'kalimantan selatan' => 'kalsel',
      'kalimantan timur dan utara' => 'kaltimtara',
      'sulawesi utara dan gorontalo' => 'sulutgo',
      'sulawesi tengah' => 'sulteng',
      'sulawesi selatan dan barat' => 'sulselbar',
      'sulawesi tenggara' => 'sultra',
      'nusa tenggara barat' => 'ntbsyariah',
      'nusa tenggara timur' => 'ntt',
      'maluku dan maluku utara' => 'malukumalut',
    ];

    return $peta[$s] ?? str_replace(' ', '', $s);
  }

  /**
   * Nama baku di daftar yang cocok dengan nilai
   * tersimpan, atau null bila nilai kosong / bank
   * lain ketik sendiri. Dipakai partial pilihan-bank
   * untuk merender opsi terpilih dari server, agar
   * nilai tersimpan tampil walau JavaScript belum
   * atau gagal berjalan.
   */
  public static function cocok(?string $nilai): ?string
  {
    $kunci = self::samakan($nilai);
    if ($kunci === '') {
      return null;
    }
    foreach (self::semua() as $nama) {
      if (self::samakan($nama) === $kunci) {
        return $nama;
      }
    }

    return null;
  }
}
