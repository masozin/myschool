<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokuKelompokAnggota extends Model
{
  protected $table = 'rapor_koku_kelompok_anggota';

  protected $fillable = ['kelompok_id', 'anggota_rombel_id'];

  public function anggotaRombel(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }

  public function kelompok(): BelongsTo
  {
    return $this->belongsTo(RaporKokuKelompok::class, 'kelompok_id');
  }
}
