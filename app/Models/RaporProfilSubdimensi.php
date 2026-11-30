<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporProfilSubdimensi extends Model
{
  protected $table = 'rapor_profil_subdimensi';

  protected $fillable = ['dimensi_id','nama','urutan'];

  public function dimensi(): BelongsTo
  {
    return $this->belongsTo(RaporProfilDimensi::class, 'dimensi_id');
  }
}
