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
    $this->barisKepala = count($s['judul']) + 2; // judul + baris kosong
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
    $baris[] = $this->s['headings'];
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

    $kepala = "A{$this->barisKepala}:{$kolomAkhir}{$this->barisKepala}";
    $sheet->getStyle($kepala)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $sheet->getStyle($kepala)->getFill()
      ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
    $sheet->getStyle($kepala)->getAlignment()
      ->setHorizontal(Alignment::HORIZONTAL_CENTER)
      ->setVertical(Alignment::VERTICAL_CENTER)
      ->setWrapText(true);
    $sheet->getRowDimension($this->barisKepala)->setRowHeight(42);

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
          $sheet->setAutoFilter("A{$this->barisKepala}:{$kolomAkhir}{$barisAkhir}");
        }

        $sheet->getPageSetup()
          ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
          ->setPaperSize(PageSetup::PAPERSIZE_A4)
          ->setFitToWidth(1)
          ->setFitToHeight(0)
          ->setFitToPage(true);
        $sheet->getPageSetup()
          ->setRowsToRepeatAtTopByStartAndEnd($this->barisKepala, $this->barisKepala);
        $sheet->getHeaderFooter()->setOddFooter('&C&"Calibri"&9Halaman &P dari &N');
        $sheet->getPageMargins()
          ->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
      },
    ];
  }
}
