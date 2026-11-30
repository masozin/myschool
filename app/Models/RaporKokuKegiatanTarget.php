<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokuKegiatanTarget extends Model
{
  protected $table = 'rapor_koku_kegiatan_target';

  protected $fillable = ['kegiatan_id', 'subdimensi_id'];

  public function subdimensi(): BelongsTo
  {
    return $this->belongsTo(RaporProfilSubdimensi::class, 'subdimensi_id');
  }
}
