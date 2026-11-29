<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporKokuKegiatan extends Model
{
  protected $table = 'rapor_koku_kegiatan';

  protected $fillable = ['kelompok_id', 'tema_id', 'nama', 'tujuan', 'urutan'];

  public function kelompok(): BelongsTo
  {
    return $this->belongsTo(RaporKokuKelompok::class, 'kelompok_id');
  }

  public function tema(): BelongsTo
  {
    return $this->belongsTo(RaporKokuTema::class, 'tema_id');
  }

  public function target(): HasMany
  {
    return $this->hasMany(RaporKokuKegiatanTarget::class, 'kegiatan_id');
  }

  public function subdimensi(): BelongsToMany
  {
    return $this->belongsToMany(
      RaporProfilSubdimensi::class,
      'rapor_koku_kegiatan_target',
      'kegiatan_id',
      'subdimensi_id'
    );
  }
}
