<?php

namespace App\Models;

use App\Support\TeksCapaian;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Penilaian sumatif (Perbaikan Rapor #4) — satu kali penilaian
 * pada satu pengampu, menunjuk satu target capaian, dengan
 * batas ketercapaian dan bobotnya sendiri. Meniru baris
 * tabel_sumatif_pas pada eRapor asli.
 */
class RaporPenilaian extends Model
{
  protected $table = 'rapor_penilaian';

  protected $fillable = ['sekolah_id','semester_id','pengampu_id','target_id','target_teks','batas','bobot','urutan'];

  public function target(): BelongsTo
  {
    return $this->belongsTo(RaporTargetCapaian::class, 'target_id');
  }

  public function pengampu(): BelongsTo
  {
    return $this->belongsTo(Pengampu::class);
  }

  public function nilai(): HasMany
  {
    return $this->hasMany(RaporNilai::class, 'penilaian_id');
  }

  /** Frasa untuk deskripsi rapor: teks target tanpa titik akhir. */
  public function getRingkasanAttribute(): string
  {
    return TeksCapaian::ringkas($this->target?->teks ?? $this->target_teks);
  }
}
