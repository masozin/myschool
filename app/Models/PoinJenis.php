<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jenis prestasi/pelanggaran per sekolah (Sistem Poin
 * Siswa, keputusan pemilik 2026-12-19). Diatur
 * Admin/Operator; nilai poinnya disalin beku ke
 * poin_catatan saat kejadian dicatat.
 */
class PoinJenis extends Model
{
  protected $table = 'poin_jenis';

  protected $fillable = [
    'sekolah_id',
    'kategori',
    'nama',
    'poin',
    'aktif',
  ];

  protected $casts = [
    'poin' => 'integer',
    'aktif' => 'boolean',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  public function catatan(): HasMany
  {
    return $this->hasMany(PoinCatatan::class, 'jenis_id');
  }
}
