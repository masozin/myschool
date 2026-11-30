<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Pembaca file "Daftar Peserta Didik" hasil unduhan Dapodik
 * (menu Peserta Didik -> Unduh -> Daftar Peserta Didik).
 *
 * Bentuk file (terverifikasi dari file asli sekolah, Nov 2026):
 *  - 1 sheet "Daftar Peserta Didik" (bila namanya beda, sheet pertama dipakai)
 *  - baris 1-4 judul (nama berkas, nama sekolah, kecamatan, tanggal unduh)
 *  - baris 5-6 header dua tingkat (grup Data Ayah / Data Ibu / Data Wali)
 *  - baris 7+ data siswa, 66 kolom
 *  - file TIDAK membawa peserta_didik_id (GUID) sama sekali
 *
 * Kelas ini murni membaca + menormalkan; pencocokan ke database
 * dan penulisan ada di SiswaDapodikController.
 */
class DapodikExcelSiswa
{
  /** Peta kolom (nomor kolom Excel 1-based) untuk grup orang tua. */
  private const GRUP_ORTU = [
    'ayah' => ['nama' => 25, 'tahun' => 26, 'pekerjaan' => 28, 'nik' => 30],
    'ibu'  => ['nama' => 31, 'tahun' => 32, 'pekerjaan' => 34, 'nik' => 36],
    'wali' => ['nama' => 37, 'tahun' => 38, 'pekerjaan' => 40, 'nik' => 42],
  ];

  /**
   * Baca file Excel menjadi daftar rekaman ternormalkan.
   *
   * @return array<int, array<string, mixed>>
   * @throws \InvalidArgumentException bila bentuk file tidak dikenal.
   */
  public static function baca(string $path): array
  {
    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getSheetByName('Daftar Peserta Didik')
      ?? $spreadsheet->getSheet(0);

    // ── Validasi bentuk file lewat header baris 5 ──────────────────
    $cek = [
      2  => 'Nama',
      5  => 'NISN',
      8  => 'NIK',
      43 => 'Rombel Saat Ini',
    ];
    foreach ($cek as $kolom => $harap) {
      $isi = trim((string) $sheet->getCellByColumnAndRow($kolom, 5)->getValue());
      if (strcasecmp($isi, $harap) !== 0) {
        throw new \InvalidArgumentException(
          "Kolom {$harap} tidak ditemukan di tempat yang diharapkan. " .
          'Pastikan file yang diunggah adalah unduhan "Daftar Peserta Didik" dari Dapodik.'
        );
      }
    }

    $barisTerakhir = $sheet->getHighestRow();
    $hasil = [];

    for ($baris = 7; $baris <= $barisTerakhir; $baris++) {
      $nama = self::teks($sheet, 2, $baris);
      if ($nama === null) {
        continue; // baris kosong / sisa format
      }

      $rekaman = [
        'baris'        => $baris,
        'nama_siswa'   => $nama,
        'nipd'         => self::identitas($sheet, 3, $baris),
        'jenis_kelamin' => self::teks($sheet, 4, $baris),
        'nisn'         => self::identitas($sheet, 5, $baris),
        'tempat_lahir' => self::teks($sheet, 6, $baris),
        'tgl_lahir'    => self::tanggal($sheet, 7, $baris),
        'nik'          => self::identitas($sheet, 8, $baris),
        'agama'        => self::agama(self::teks($sheet, 9, $baris)),
        'alamat_jalan' => self::teks($sheet, 10, $baris),
        'rt'           => self::teks($sheet, 11, $baris),
        'rw'           => self::teks($sheet, 12, $baris),
        'dusun'        => self::teks($sheet, 13, $baris),
        'kelurahan'    => self::teks($sheet, 14, $baris),
        'kecamatan'    => self::teks($sheet, 15, $baris),
        'kode_pos'     => self::teks($sheet, 16, $baris),
        'telepon'      => self::teks($sheet, 19, $baris),
        'hp'           => self::teks($sheet, 20, $baris),
        'rombel_nama'  => self::teks($sheet, 43, $baris),
        'disabilitas'  => self::kebutuhanKhusus(self::teks($sheet, 56, $baris)),
        'sekolah_asal' => self::teks($sheet, 57, $baris),
      ];

      foreach (self::GRUP_ORTU as $grup => $kolom) {
        $rekaman[$grup] = [
          'nama'      => self::teks($sheet, $kolom['nama'], $baris),
          'tahun'     => self::tahun(self::teks($sheet, $kolom['tahun'], $baris)),
          'pekerjaan' => self::teks($sheet, $kolom['pekerjaan'], $baris),
          'nik'       => self::identitas($sheet, $kolom['nik'], $baris),
        ];
      }

      // Alamat tampil: rantai teks lengkap seperti di file Dapodik.
      $rekaman['alamat'] = self::rantaiAlamat($rekaman);
      // Nomor HP utama dari kolom HP, cadangan dari Telepon.
      $rekaman['no_hp'] = $rekaman['hp'] ?? $rekaman['telepon'];

      $hasil[] = $rekaman;
    }

    if (empty($hasil)) {
      throw new \InvalidArgumentException('Tidak ada baris data siswa yang terbaca dari file ini.');
    }

    return $hasil;
  }

  /** Nilai teks bersih; sampah khas ekspor dianggap kosong. */
  private static function teks($sheet, int $kolom, int $baris): ?string
  {
    $nilai = $sheet->getCellByColumnAndRow($kolom, $baris)->getValue();
    if ($nilai === null) {
      return null;
    }
    $teks = trim((string) $nilai);
    if ($teks === '') {
      return null;
    }
    $sampah = ['#N/A', '#VALUE!', '#REF!', '#NAME?', '#DIV/0!', 'N/A', '?', '-'];
    if (in_array(strtoupper($teks), $sampah, true)) {
      return null;
    }
    return $teks;
  }

  /**
   * Kolom identitas (NISN/NIK/NIPD): pakai nilai terformat supaya
   * angka panjang tidak berubah jadi notasi ilmiah / kehilangan
   * angka nol di depan.
   */
  private static function identitas($sheet, int $kolom, int $baris): ?string
  {
    $nilai = $sheet->getCellByColumnAndRow($kolom, $baris)->getFormattedValue();
    $teks = trim((string) ($nilai ?? ''));
    $teks = preg_replace('/\s+/', '', $teks);
    return $teks === '' ? null : $teks;
  }

  /** Tanggal lahir: bisa serial Excel, objek tanggal, atau teks. */
  private static function tanggal($sheet, int $kolom, int $baris): ?string
  {
    $nilai = $sheet->getCellByColumnAndRow($kolom, $baris)->getValue();
    if ($nilai === null || $nilai === '') {
      return null;
    }
    if ($nilai instanceof \DateTimeInterface) {
      return $nilai->format('Y-m-d');
    }
    if (is_numeric($nilai)) {
      try {
        return ExcelDate::excelToDateTimeObject((float) $nilai)->format('Y-m-d');
      } catch (\Exception $e) {
        return null;
      }
    }
    $teks = trim((string) $nilai);
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $format) {
      $d = \DateTime::createFromFormat($format, $teks);
      if ($d && $d->format($format) === $teks) {
        return $d->format('Y-m-d');
      }
    }
    $ts = strtotime($teks);
    return $ts ? date('Y-m-d', $ts) : null;
  }

  /** Tahun lahir orang tua: ambil 4 digit tahunnya saja. */
  private static function tahun(?string $teks): ?int
  {
    if ($teks === null) {
      return null;
    }
    if (preg_match('/(19|20)\d{2}/', $teks, $m)) {
      return (int) $m[0];
    }
    return null;
  }

  /** Agama: samakan ejaan Dapodik ke ejaan MySchool ("Katholik" -> "Katolik"). */
  private static function agama(?string $teks): ?string
  {
    if ($teks === null) {
      return null;
    }
    $peta = [
      'katholik' => 'Katolik',
      'katolik'  => 'Katolik',
      'islam'    => 'Islam',
      'kristen'  => 'Kristen',
      'protestan' => 'Kristen',
      'hindu'    => 'Hindu',
      'buddha'   => 'Buddha',
      'budha'    => 'Buddha',
      'khonghucu' => 'Khonghucu',
      'konghucu' => 'Khonghucu',
    ];
    return $peta[strtolower($teks)] ?? ucfirst(strtolower($teks));
  }

  /**
   * Kebutuhan Khusus di Dapodik berbentuk "K - Kesulitan Belajar":
   * buang awalan kode hurufnya, simpan labelnya. "Tidak ada" apa adanya.
   */
  private static function kebutuhanKhusus(?string $teks): ?string
  {
    if ($teks === null) {
      return null;
    }
    if (preg_match('/^[A-Z]\s*-\s*(.+)$/', $teks, $m)) {
      return trim($m[1]);
    }
    return $teks;
  }

  /** Rantai alamat teks: jalan + RT/RW + dusun + kelurahan + kecamatan + kode pos. */
  private static function rantaiAlamat(array $r): ?string
  {
    $bagian = [];
    if ($r['alamat_jalan']) {
      $bagian[] = $r['alamat_jalan'];
    }
    $rtRw = collect([
      $r['rt'] ? 'RT ' . $r['rt'] : null,
      $r['rw'] ? 'RW ' . $r['rw'] : null,
    ])->filter()->implode(' ');
    if ($rtRw !== '') {
      $bagian[] = $rtRw;
    }
    if ($r['dusun']) {
      $bagian[] = 'Dusun ' . $r['dusun'];
    }
    if ($r['kelurahan']) {
      $bagian[] = $r['kelurahan'];
    }
    if ($r['kecamatan']) {
      $bagian[] = 'Kec. ' . $r['kecamatan'];
    }
    if ($r['kode_pos']) {
      $bagian[] = $r['kode_pos'];
    }
    return empty($bagian) ? null : implode(', ', $bagian);
  }
}
