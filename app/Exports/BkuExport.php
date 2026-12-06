<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Ekspor Excel daftar BKU dari halaman Kelola BOS.
 * Judul, headings, dan baris disusun
 * KelolaBosController::eksporBkuExcel dari susunan
 * tampil yang sama dengan tabel BKU (grup SPJ tampil
 * sebagai judul grupnya saja), jadi isinya cocok
 * dengan yang terlihat di layar untuk saringan yang
 * sama. Kolom Tanggal, Kode Kegiatan, Kode Rekening,
 * dan No. Bukti dipaksa teks supaya nol di depan
 * tidak hilang di Excel.
 */
class BkuExport extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, WithCustomValueBinder
{
  // Kolom yang HARUS selalu dianggap teks (bukan angka)
  protected $kolomText = ['B', 'C', 'D', 'E']; // Tanggal, Kode Kegiatan, Kode Rekening, No. Bukti

  public function __construct(
    private string $judul,
    private array $headings,
    private array $rows,
  ) {
  }

  public function bindValue(Cell $cell, $value)
  {
    $col = preg_replace('/[0-9]/', '', $cell->getCoordinate());

    if (in_array($col, $this->kolomText) && $value !== null) {
      $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
      return true;
    }

    return parent::bindValue($cell, $value);
  }

  public function array(): array
  {
    return $this->rows;
  }

  public function headings(): array
  {
    return $this->headings;
  }

  public function title(): string
  {
    return substr($this->judul, 0, 31); // batas panjang nama sheet Excel
  }
}
