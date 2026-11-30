<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporProfilDimensi extends Model
{
  protected $table = 'rapor_profil_dimensi';

  protected $fillable = ['nama','urutan'];

  public function subdimensi(): HasMany
  {
    return $this->hasMany(RaporProfilSubdimensi::class, 'dimensi_id');
  }
}
