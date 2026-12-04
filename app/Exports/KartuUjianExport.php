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
 * Ekspor Excel daftar peserta ujian dari halaman Kartu Ujian.
 * Judul, headings, dan baris disusun KartuUjianController dari
 * daftar bernomor yang sama dengan cetakan kartunya, jadi nomor
 * peserta (NoPes) di berkas ini selalu sama dengan yang tercetak
 * di kartu untuk pilihan dan pengaturan yang sama.
 * Kolom NoPes, NIS, dan NISN dipaksa teks supaya nol di depan
 * (mis. nomor "021" atau NISN berawalan 0) tidak hilang di Excel.
 */
class KartuUjianExport extends DefaultValueBinder implements FromArray, WithHeadings, WithTitle, WithCustomValueBinder
{
  // Kolom yang HARUS selalu dianggap teks (bukan angka)
  protected $kolomText = ['B', 'G', 'H']; // NoPes, NIS, NISN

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
