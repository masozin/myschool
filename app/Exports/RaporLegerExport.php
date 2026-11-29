<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Ekspor Excel leger rapor satu rombel (Fase 1D).
 * Judul, headings, dan baris disusun RaporLegerController dari
 * matriks yang sama dengan halaman leger di layar.
 */
class RaporLegerExport implements FromArray, WithHeadings, WithTitle
{
  public function __construct(
    private string $judul,
    private array $headings,
    private array $rows,
  ) {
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
