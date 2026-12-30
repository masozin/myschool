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
 * Ekspor Excel dokumen SPJ BOS (Rekap Pajak, KIB B,
 * KIB E, Rekap KIB) dari data yang sama dengan dokumen
 * cetaknya. KelolaBosController menyusun spesifikasi
 * tiap sheet; kelas ini menggambar tampilannya:
 * judul dokumen, kepala kolom, garis tabel, format
 * angka rupiah, baris jumlah tebal, dan blok tanda
 * tangan di bawah tabel.
 *
 * Spesifikasi sheet:
 *  nama      judul sheet (maks 31 aksara)
 *  judul     baris-baris kepala di atas tabel
 *  headings  kepala kolom
 *  rows      baris data (tanpa headings); angka tetap
 *            angka Excel, bukan teks
 *  widths    lebar per kolom
 *  tengah    indeks kolom (0-based) rata tengah
 *  uang      indeks kolom format ribuan rupiah
 *  desimal   indeks kolom format angka desimal
 *  bungkus   indeks kolom teks membungkus
 *  tebalBaris indeks baris data yang ditebalkan
 *            (baris jumlah)
 *  catatan   teks catatan di bawah tabel atau null
 *  ttdKiri   baris-baris blok tanda tangan kiri
 *  ttdKanan  baris-baris blok tanda tangan kanan
 *  orientasi 'portrait' atau 'landscape'
 *  judulKiri indeks baris judul rata kiri
 *  judulTebalSemua semua baris judul tebal ukuran 12
 *  tanpaBarisKosongJudul kepala kolom langsung sesudah
 *            judul, tanpa baris kosong pemisah
 *  headingsAtas baris kepala kolom pertama bila kepala
 *            kolomnya dua baris (headings baris kedua)
 *  kepalaPolos kepala kolom tanpa warna latar
 *  gabungKepala rentang gabungan kepala kolom, penanda
 *            {atas} dan {bawah} diganti nomor barisnya
 *  gabungBaris indeks baris data => rentang gabungan,
 *            penanda {baris} diganti nomor barisnya
 *  ttdKolomKiri/ttdKolomKanan indeks kolom awal blok
 *            tanda tangan; tanpa keduanya blok kiri di
 *            kolom pertama dan kanan di tengah
 */
class SpjDokumenExport implements WithMultipleSheets
{
  public function __construct(private array $sheets)
  {
  }

  public function sheets(): array
  {
    return array_map(fn($s) => new SpjDokumenSheet($s), $this->sheets);
  }
}

class SpjDokumenSheet implements FromArray, WithTitle, WithColumnWidths, WithStyles, WithEvents
{
  private int $barisKepala;
  private int $barisKepalaAtas;
  private int $jumlahKolom;
  private int $barisAkhirTabel;

  public function __construct(private array $s)
  {
    $jumlahBarisKepala = empty($s['headingsAtas']) ? 1 : 2;
    $this->barisKepalaAtas = count($s['judul'])
      + (empty($s['tanpaBarisKosongJudul']) ? 2 : 1);
    $this->barisKepala = $this->barisKepalaAtas + $jumlahBarisKepala - 1;
    $this->jumlahKolom = count($s['headings']);
    $this->barisAkhirTabel = $this->barisKepala + count($s['rows']);
  }

  public function title(): string
  {
    return substr($this->s['nama'], 0, 31);
  }

  public function array(): array
  {
    $baris = array_map(fn($j) => [$j], $this->s['judul']);
    if (empty($this->s['tanpaBarisKosongJudul'])) {
      // Baris kosong pemisah wajib berisi string kosong:
      // baris array kosong dilewati penulis Excel dan
      // menggeser kepala kolom (galat leger 2026-12-12).
      $baris[] = [''];
    }
    if (!empty($this->s['headingsAtas'])) {
      $baris[] = $this->s['headingsAtas'];
    }
    $baris[] = $this->s['headings'];
    $baris = array_merge($baris, $this->s['rows']);

    if (!empty($this->s['catatan'])) {
      $baris[] = [''];
      $baris[] = [$this->s['catatan']];
    }

    $ttdKiri = $this->s['ttdKiri'] ?? [];
    $ttdKanan = $this->s['ttdKanan'] ?? [];
    if ($ttdKiri || $ttdKanan) {
      $baris[] = [''];
      $kolomKiri = $this->s['ttdKolomKiri'] ?? 0;
      $kolomKanan = $this->s['ttdKolomKanan'] ?? intdiv($this->jumlahKolom, 2);
      $jumlahBarisTtd = max(count($ttdKiri), count($ttdKanan));
      for ($i = 0; $i < $jumlahBarisTtd; $i++) {
        $isi = array_fill(0, $this->jumlahKolom, '');
        $isi[$kolomKiri] = $ttdKiri[$i] ?? '';
        $isi[$kolomKanan] = $ttdKanan[$i] ?? '';
        $baris[] = $isi;
      }
    }

    return $baris;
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

    foreach ($this->s['judul'] as $i => $judul) {
      $r = $i + 1;
      $sheet->mergeCells("A{$r}:{$kolomAkhir}{$r}");
      $rataKiri = in_array($i, $this->s['judulKiri'] ?? [], true);
      $tebalSemua = !empty($this->s['judulTebalSemua']);
      $sheet->getStyle("A{$r}")->getFont()
        ->setBold($tebalSemua || (!$rataKiri && $i < 2))
        ->setSize($tebalSemua ? 12 : ($rataKiri ? 11 : ($i === 0 ? 14 : 11)));
      $sheet->getStyle("A{$r}")->getAlignment()
        ->setHorizontal($rataKiri
          ? Alignment::HORIZONTAL_LEFT
          : Alignment::HORIZONTAL_CENTER);
    }

    $kepala = "A{$this->barisKepalaAtas}:{$kolomAkhir}{$this->barisKepala}";
    $sheet->getStyle($kepala)->getFont()->setBold(true);
    if (empty($this->s['kepalaPolos'])) {
      $sheet->getStyle($kepala)->getFont()->getColor()->setRGB('FFFFFF');
      $sheet->getStyle($kepala)->getFill()
        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
    }
    $sheet->getStyle($kepala)->getAlignment()
      ->setHorizontal(Alignment::HORIZONTAL_CENTER)
      ->setVertical(Alignment::VERTICAL_CENTER)
      ->setWrapText(true);
    $sheet->getStyle($kepala)->getBorders()->getAllBorders()
      ->setBorderStyle(Border::BORDER_THIN)
      ->getColor()->setRGB(empty($this->s['kepalaPolos']) ? 'B4C6E7' : '000000');
    for ($r = $this->barisKepalaAtas; $r <= $this->barisKepala; $r++) {
      $sheet->getRowDimension($r)->setRowHeight(30);
    }
    foreach ($this->s['gabungKepala'] ?? [] as $rentang) {
      $sheet->mergeCells(str_replace(
        ['{atas}', '{bawah}'],
        [(string) $this->barisKepalaAtas, (string) $this->barisKepala],
        $rentang
      ));
    }
    foreach ($this->s['gabungBaris'] ?? [] as $i => $rentang) {
      $sheet->mergeCells(str_replace(
        '{baris}',
        (string) ($this->barisKepala + 1 + $i),
        $rentang
      ));
    }

    if (count($this->s['rows']) > 0) {
      $badan = 'A' . ($this->barisKepala + 1) . ":{$kolomAkhir}{$this->barisAkhirTabel}";
      $sheet->getStyle($badan)->getBorders()->getAllBorders()
        ->setBorderStyle(Border::BORDER_THIN)
        ->getColor()->setRGB(empty($this->s['kepalaPolos']) ? 'B4C6E7' : '000000');
      $sheet->getStyle($badan)->getAlignment()
        ->setVertical(Alignment::VERTICAL_CENTER);

      foreach ($this->s['rows'] as $i => $row) {
        if (in_array($i, $this->s['tebalBaris'] ?? [], true)) {
          $r = $this->barisKepala + 1 + $i;
          $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFont()->setBold(true);
          $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E2F3');
        }
      }

      foreach ($this->s['tengah'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$this->barisAkhirTabel}")
          ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
      }
      foreach ($this->s['bungkus'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$this->barisAkhirTabel}")
          ->getAlignment()->setWrapText(true);
      }
      foreach ($this->s['uang'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$this->barisAkhirTabel}")
          ->getNumberFormat()->setFormatCode('#,##0');
      }
      foreach ($this->s['desimal'] ?? [] as $i) {
        $h = $this->huruf($i);
        $sheet->getStyle("{$h}" . ($this->barisKepala + 1) . ":{$h}{$this->barisAkhirTabel}")
          ->getNumberFormat()->setFormatCode('#,##0.##');
      }
    }

    $barisBerikut = $this->barisAkhirTabel + 1;
    if (!empty($this->s['catatan'])) {
      $barisBerikut++; // baris kosong
      $sheet->mergeCells("A{$barisBerikut}:{$kolomAkhir}{$barisBerikut}");
      $sheet->getStyle("A{$barisBerikut}")->getAlignment()->setWrapText(true);
      $sheet->getRowDimension($barisBerikut)->setRowHeight(30);
      $barisBerikut++;
    }

    $ttdKiri = $this->s['ttdKiri'] ?? [];
    $ttdKanan = $this->s['ttdKanan'] ?? [];
    if ($ttdKiri || $ttdKanan) {
      $barisBerikut++; // baris kosong
      $kolomKiri = $this->s['ttdKolomKiri'] ?? 0;
      $tengah = $this->s['ttdKolomKanan'] ?? intdiv($this->jumlahKolom, 2);
      $hurufKiri = $this->huruf($kolomKiri);
      $hurufTengah = $this->huruf($tengah);
      $hurufKiriAkhir = $this->huruf(max(0, $tengah - 1));
      $jumlahBarisTtd = max(count($ttdKiri), count($ttdKanan));
      for ($i = 0; $i < $jumlahBarisTtd; $i++) {
        $r = $barisBerikut + $i;
        if (!isset($this->s['ttdKolomKiri'])) {
          if ($tengah > 1) {
            $sheet->mergeCells("A{$r}:{$hurufKiriAkhir}{$r}");
          }
          if ($tengah < $this->jumlahKolom - 1) {
            $sheet->mergeCells("{$hurufTengah}{$r}:{$kolomAkhir}{$r}");
          }
          $sheet->getStyle("A{$r}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
          $sheet->getStyle("{$hurufTengah}{$r}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        } else {
          $sheet->getStyle("{$hurufKiri}{$r}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT);
          $sheet->getStyle("{$hurufTengah}{$r}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }
      }
      // Nama penandatangan (baris sebelum NIP) ditebalkan
      // mengikuti dokumen cetaknya.
      foreach ([$ttdKiri, $ttdKanan] as $blok) {
        foreach ($blok as $i => $teks) {
          if (str_starts_with((string) $teks, 'NIP.') && $i > 0) {
            $r = $barisBerikut + $i - 1;
            $sheet->getStyle("A{$r}:{$kolomAkhir}{$r}")->getFont()->setBold(true);
          }
        }
      }
    }

    return [];
  }

  public function registerEvents(): array
  {
    return [
      AfterSheet::class => function (AfterSheet $event) {
        $sheet = $event->sheet->getDelegate();
        $sheet->freezePane('A' . ($this->barisKepala + 1));
        $sheet->getPageSetup()
          ->setOrientation(($this->s['orientasi'] ?? null) === 'portrait'
            ? PageSetup::ORIENTATION_PORTRAIT
            : PageSetup::ORIENTATION_LANDSCAPE)
          ->setPaperSize(PageSetup::PAPERSIZE_A4)
          ->setFitToWidth(1)
          ->setFitToHeight(0)
          ->setFitToPage(true);
        $sheet->getPageSetup()
          ->setRowsToRepeatAtTopByStartAndEnd($this->barisKepalaAtas, $this->barisKepala);
        $sheet->getHeaderFooter()->setOddFooter('&C&"Calibri"&9Halaman &P dari &N');
        $sheet->getPageMargins()
          ->setTop(0.4)->setBottom(0.4)->setLeft(0.3)->setRight(0.3);
      },
    ];
  }
}
