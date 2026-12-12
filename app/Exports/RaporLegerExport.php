<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ekspor Excel leger rapor satu rombel, banyak sheet
 * (keputusan pemilik 2026-12-12): Leger Rapor, Kehadiran,
 * Ekskul, Kokurikuler, lalu rincian sumatif per mata
 * pelajaran. RaporLegerController menyusun spesifikasi tiap
 * sheet; kelas ini yang menggambar tampilannya seragam:
 * kepala judul, kepala kolom berwarna, baris belang, kolom
 * membeku, saringan, dan siap cetak A4 mendatar.
 *
 * Spesifikasi sheet:
 *  nama        judul sheet (maks 31 aksara)
 *  judul       baris-baris kepala di atas tabel
 *  headings    kepala kolom
 *  rows        baris data (tanpa headings)
 *  widths      lebar per kolom
 *  tengah      indeks kolom (0-based) rata tengah
 *  desimal     indeks kolom format 0,00
 *  bungkus     indeks kolom teks membungkus
 *  statusKolom indeks kolom status (diwarnai per isi) atau null
 *  selWarna    peta "barisData:kolom" => warna isi sel
 *  footer      baris data terakhir adalah baris ringkasan
 *  pisahKolom  indeks kolom pemisah dua tabel (tanpa garis/warna)
 *  saringanBaris jumlah baris data yang ikut saringan
 *  kakiMulai   indeks baris data awal keterangan di bawah tabel
 *  kepalaGrup  [label, kolomAwal, kolomAkhir] kepala grup di atas
 *              kepala kolom (rincian: Sumatif di atas S1..Sn)
 *  orientasi   'portrait' untuk cetak potret (bawaan mendatar)
 */
class RaporLegerExport implements WithMultipleSheets
{
  public function __construct(private array $sheets)
  {
  }

  public function sheets(): array
  {
    return array_map(fn ($s) => new RaporLegerSheet($s), $this->sheets);
  }
}

class RaporLegerSheet implements FromArray, WithTitle, WithColumnWidths, WithStyles, WithEvents
{
  private int $barisKepala;
  private int $jumlahKolom;

  public function __construct(private array $s)
  {
    $this->barisKepala = count($s['judul']) + 2
      + (!empty($s['kepalaGrup']) ? 1 : 0); // judul + kosong (+ grup)
    $this->jumlahKolom = count($s['headings']);
  }

  public function title(): string
  {
    return substr($this->s['nama'], 0, 31);
  }

  public function array(): array
  {
    $baris = array_map(fn ($j) => [$j], $this->s['judul']);
    // Baris kosong pemisah WAJIB berisi string kosong: baris
    // array kosong dilewati penulis Excel sehingga kepala
    // kolom naik satu baris dan seluruh gaya (warna kepala,
    // tombol saringan, format desimal) jatuh ke baris siswa
    // pertama (galat 2026-12-12).
    $baris[] = [''];
    if (!empty($this->s['kepalaGrup'])) {
      [$labelGrup, $awalGrup] = $this->s['kepalaGrup'];
      $grup = array_fill(0, $this->jumlahKolom, '');
      $grup[0] = $this->s['headings'][0];
      $grup[1] = $this->s['headings'][1];
      $grup[$awalGrup] = $labelGrup;
      $grup[$this->jumlahKolom - 2] = $this->s['headings'][$this->jumlahKolom - 2];
      $grup[$this->jumlahKolom - 1] = $this->s['headings'][$this->jumlahKolom - 1];
      $baris[] = $grup;
      $kepalaBawah = array_fill(0, $this->jumlahKolom, '');
      for ($c = $awalGrup; $c <= $this->jumlahKolom - 3; $c++) {
        $kepalaBawah[$c] = $this->s['headings'][$c];
      }
      $baris[] = $kepalaBawah;
    } else {
      $baris[] = $this->s['headings'];
    }
    return array_merge($baris, $this->s['rows']);
  }

  public function columnWidths(): array
  {
    $hasil = [];
    foreach ($this->s['widths'] as $i => $lebar) {
      $hasil[$this->huruf($i)] = $lebar;
    }
    return $hasil;
  }

  private function huruf(int $i): string
  {
    $huruf = '';
    $i++;
    while ($i > 0) {
      $sisa = ($i - 1) % 26;
      $huruf = chr(65 + $sisa) . $huruf;
      $i = intdiv($i - 1, 26);
    }
    return $huruf;
  }

  public function styles(Worksheet $sheet)
  {
    $kolomAkhir = $this->huruf($this->jumlahKolom - 1);
    $barisAkhir = $this->barisKepala + count($this->s['rows']);

    foreach ($this->s['judul'] as $i => $judul) {
      $r = $i + 1;
      $sheet->mergeCells("A{$r}:{$kolomAkhir}{$r}");
      $sheet->getStyle("A{$r}")->getFont()
        ->setBold($i === 0)
        ->setSize($i === 0 ? 14 : 11);
      $sheet->getStyle("A{$r}")->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    $barisKepalaAwal = $this->barisKepala - (!empty($this->s['kepalaGrup']) ? 1 : 0);
    $kepala = "A{$barisKepalaAwal}:{$kolomAkhir}{$this->barisKepala}";
    $sheet->getStyle($kepala)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sheet->getStyle($kepala)->getFill()
      ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
    $sheet->getStyle($kepala)->getAlignment()
      ->setHorizontal(Alignment::HORIZONTAL_CENTER)
      ->setVertical(Alignment::VERTICAL_CENTER)
      ->setWrapText(true);
    $sheet->getRowDimension($this->barisKepala)->setRowHeight(42);
    if (!empty($this->s['kepalaGrup'])) {
      [, $awalGrup, $akhirGrup] = $this->s['kepalaGrup'];
      // Satu sumatif saja: rentangnya satu sel, tidak perlu
      // (dan tidak boleh) digabung.
      if ($akhirGrup > $awalGrup) {
        $sheet->mergeCells($this->huruf($awalGrup) . $barisKepalaAwal
          . ':' . $this->huruf($akhirGrup) . $barisKepalaAwal);
      }
      foreach ([0, 1, $this->jumlahKolom - 2, $this->jumlahKolom - 1] as $c) {
        $h = $this->huruf($c);
        $sheet->mergeCells("{$h}{$barisKepalaAwal}:{$h}{$this->barisKepala}");
      }
      $sheet->getRowDimension($barisKepalaAwal)->setRowHeight(30);
      $sheet->getRowDimension($this->barisKepala)->setRowHeight(22);
    }

    if (count($this->s['rows']) > 0) {
      $badan = "A" . ($this->barisKepala + 1) . ":{$kolomAkhir}{$barisAkhir}";
      $sheet->getStyle($badan)->getBorders()->getAllBorders()
        ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('B4C6E7');
      $sheet->getStyle($badan)->getAlignment()
        ->setVertical(Alignment::VERTICAL_CENTER);

      foreach ($this->s['rows'] as $i => $row) {
        $r = $this->barisKepala + 1 + $i;
        $adalahFooter = !empty($this->s['footer']) && $i === count($this->s['rows']) - 1;
        if ($adalahFooter) {
          $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFont()->setBold(true);
          $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E2F3');
        } elseif ($i % 2 === 1) {
          $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F2F7FB');
        }
      }

      foreach ($this->s['tengah'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$barisAkhir}")
          ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }
      foreach ($this->s['bungkus'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$barisAkhir}")
          ->getAlignment()->setWrapText(true);
      }
      foreach ($this->s['desimal'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$barisAkhir}")
          ->getNumberFormat()->setFormatCode('0.00');
      }

      if (($this->s['statusKolom'] ?? null) !== null) {
        $warna = [
          'FINAL' => 'C6EFCE',
          'Dikirim' => 'DDEBF7',
          'Draf' => 'FFEB9C',
          'Belum ada nilai' => 'E7E6E6',
        ];
        $h = $this->huruf($this->s['statusKolom']);
        foreach ($this->s['rows'] as $i => $row) {
          $isi = $row[$this->s['statusKolom']] ?? '';
          if (isset($warna[$isi])) {
            $r = $this->barisKepala + 1 + $i;
            $sheet->getStyle("{$h}{$r}")->getFill()
              ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($warna[$isi]);
          }
        }
      }

      // Kolom pemisah dua tabel: garis, warna belang, dan
      // warna kepala dibersihkan agar tabel nilai dan tabel
      // keterangan tampak terpisah.
      if (($this->s['pisahKolom'] ?? null) !== null) {
        $h = $this->huruf($this->s['pisahKolom']);
        $sheet->getStyle("{$h}{$this->barisKepala}:{$h}{$barisAkhir}")
          ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_NONE);
        $sheet->getStyle("{$h}{$this->barisKepala}:{$h}{$barisAkhir}")
          ->getFill()->setFillType(Fill::FILL_NONE);
      }

      // Keterangan di bawah tabel (rincian sumatif): baris
      // kosong, judul tebal rata kiri, kepala keterangan
      // berwarna, lalu baris kode — kolom A kode, target
      // capaian digabung B:E, Batas di F, Bobot di G
      // (perintah pemilik 2026-12-12).
      if (($this->s['kakiMulai'] ?? null) !== null) {
        $mulai = $this->barisKepala + 1 + $this->s['kakiMulai'];
        // Bersihkan sampai kolom terakhir tabel nilai, bukan
        // hanya G: mapel dengan sumatif lebih dari tiga punya
        // kolom H dan seterusnya yang kalau tidak dibersihkan
        // menyisakan kotak bergaris kosong di kanan keterangan.
        $kolomKakiAkhir = $this->jumlahKolom > 7 ? $kolomAkhir : 'G';
        $sheet->getStyle("A{$mulai}:{$kolomKakiAkhir}{$barisAkhir}")
          ->getFill()->setFillType(Fill::FILL_NONE);
        $sheet->getStyle("A{$mulai}:{$kolomKakiAkhir}{$barisAkhir}")
          ->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_NONE);
        $judulKaki = $mulai + 1;
        $sheet->getStyle("A{$judulKaki}")->getFont()->setBold(true)->setSize(11);
        $sheet->getStyle("A{$judulKaki}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $kepalaKaki = $mulai + 2;
        $barisKodeAkhir = $barisAkhir - 2; // kosong + catatan sel berwarna
        $sheet->getStyle("A{$kepalaKaki}:G{$kepalaKaki}")->getFont()
          ->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A{$kepalaKaki}:G{$kepalaKaki}")->getFill()
          ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $sheet->getStyle("A{$kepalaKaki}:G{$barisKodeAkhir}")
          ->getBorders()->getAllBorders()
          ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('B4C6E7');
        $sheet->getStyle("A{$kepalaKaki}:G{$barisKodeAkhir}")
          ->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        // Target capaian di bawah tabel boleh membungkus
        // (perintah pemilik 2026-12-12).
        $sheet->getStyle("B{$kepalaKaki}:B{$barisKodeAkhir}")
          ->getAlignment()->setWrapText(true);
        // Label kode rata kiri agar "Sumatif Akhir" yang lebih
        // lebar dari kolom A meluber terbaca ke kolom B yang
        // kosong, bukan terpotong di tengah.
        $sheet->getStyle("A{$kepalaKaki}:A{$barisKodeAkhir}")
          ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        // Tinggi baris keterangan menyesuaikan panjang target
        // capaian: sel gabungan tidak menyesuaikan tinggi
        // sendiri di Excel, jadi dihitung dari lebar gabungan
        // kolom target (perintah pemilik 2026-12-12).
        $lebarTarget = 0;
        for ($c = 1; $c <= 4; $c++) {
          $lebarTarget += $this->s['widths'][$c] ?? 11;
        }
        for ($r = $kepalaKaki + 1; $r <= $barisKodeAkhir; $r++) {
          $teks = (string) ($this->s['rows'][$r - $this->barisKepala - 1][1] ?? '');
          $barisTeks = max(1, (int) ceil(mb_strlen($teks) / max(10, $lebarTarget)));
          $sheet->getRowDimension($r)->setRowHeight($barisTeks * 15);
        }
        for ($r = $kepalaKaki; $r <= $barisKodeAkhir; $r++) {
          $sheet->mergeCells("B{$r}:E{$r}");
        }
        // Catatan sel berwarna paling bawah, rata kiri.
        $sheet->mergeCells("A{$barisAkhir}:G{$barisAkhir}");
        $sheet->getStyle("A{$barisAkhir}")->getAlignment()
          ->setHorizontal(Alignment::HORIZONTAL_LEFT)
          ->setWrapText(true);
        $sheet->getRowDimension($barisAkhir)->setRowHeight(30);
      }

      foreach ($this->s['selWarna'] ?? [] as $kunci => $rgb) {
        [$i, $kolom] = array_map('intval', explode(':', $kunci));
        $sel = $this->huruf($kolom) . ($this->barisKepala + 1 + $i);
        $sheet->getStyle($sel)->getFill()
          ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
      }
    }

    return [];
  }

  public function registerEvents(): array
  {
    return [
      AfterSheet::class => function (AfterSheet $event) {
        $sheet = $event->sheet->getDelegate();
        $kolomAkhir = $this->huruf($this->jumlahKolom - 1);
        $barisAkhir = $this->barisKepala + count($this->s['rows']);

        $sheet->freezePane('C' . ($this->barisKepala + 1));
        if (count($this->s['rows']) > 0) {
          // Bila sheet memuat dua tabel berdampingan (rincian:
          // nilai + keterangan kode), saringan hanya untuk
          // tabel pertama — menyaring/mengurutkan tidak boleh
          // menyembunyikan atau mengacak baris keterangan.
          $kolomFilterAkhir = ($this->s['pisahKolom'] ?? null) !== null
            ? $this->huruf($this->s['pisahKolom'] - 1)
            : $kolomAkhir;
          $barisFilterAkhir = ($this->s['saringanBaris'] ?? null) !== null
            ? $this->barisKepala + $this->s['saringanBaris']
            : $barisAkhir;
          $sheet->setAutoFilter("A{$this->barisKepala}:{$kolomFilterAkhir}{$barisFilterAkhir}");
        }

        $sheet->getPageSetup()
          ->setOrientation(($this->s['orientasi'] ?? null) === 'portrait'
            ? PageSetup::ORIENTATION_PORTRAIT
            : PageSetup::ORIENTATION_LANDSCAPE)
          ->setPaperSize(PageSetup::PAPERSIZE_A4)
          ->setFitToWidth(1)
          ->setFitToHeight(0)
          ->setFitToPage(true);
        // Kepala dua baris (rincian) diulang dua-duanya di
        // tiap halaman cetak; mengulang baris bawah saja
        // membuat halaman kedua kehilangan label No, Nama
        // Siswa, Sumatif, Sumatif Akhir, dan Nilai Akhir
        // karena label itu tinggal di baris atas yang
        // digabung menurun.
        $barisKepalaAwal = $this->barisKepala - (!empty($this->s['kepalaGrup']) ? 1 : 0);
        $sheet->getPageSetup()
          ->setRowsToRepeatAtTopByStartAndEnd($barisKepalaAwal, $this->barisKepala);
        $sheet->getHeaderFooter()->setOddFooter('&C&"Calibri"&9Halaman &P dari &N');
        $sheet->getPageMargins()
          ->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
      },
    ];
  }
}
