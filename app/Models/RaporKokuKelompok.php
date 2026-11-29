<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporKokuKelompok extends Model
{
  protected $table = 'rapor_koku_kelompok';

  protected $fillable = ['sekolah_id', 'semester_id', 'nama', 'koordinator_ptk_id'];

  public function koordinator(): BelongsTo
  {
    return $this->belongsTo(Ptk::class, 'koordinator_ptk_id');
  }

  public function anggota(): HasMany
  {
    return $this->hasMany(RaporKokuKelompokAnggota::class, 'kelompok_id');
  }

  public function kegiatan(): HasMany
  {
    return $this->hasMany(RaporKokuKegiatan::class, 'kelompok_id')->orderBy('urutan')->orderBy('id');
  }
}
