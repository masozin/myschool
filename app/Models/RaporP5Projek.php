<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporP5Projek extends Model
{
  protected $table = 'rapor_p5_projek';

  protected $fillable = ['sekolah_id', 'semester_id', 'nama', 'deskripsi', 'fase'];

  public function peserta(): HasMany
  {
    return $this->hasMany(RaporP5Peserta::class, 'projek_id');
  }
}
