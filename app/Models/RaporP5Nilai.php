<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporP5Nilai extends Model
{
  protected $table = 'rapor_p5_nilai';

  protected $fillable = ['peserta_id', 'dimensi', 'elemen', 'subelemen', 'capaian', 'tingkat', 'urutan'];

  /** Label tingkat capaian P5 sesuai ref_penilaian eRapor. */
  public const TINGKAT_LABEL = [
    1 => 'Mulai Berkembang',
    2 => 'Sedang Berkembang',
    3 => 'Berkembang Sesuai Harapan',
    4 => 'Sangat Berkembang',
  ];

  public function peserta(): BelongsTo
  {
    return $this->belongsTo(RaporP5Peserta::class, 'peserta_id');
  }
}
