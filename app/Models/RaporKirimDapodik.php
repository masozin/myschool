<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKirimDapodik extends Model
{
  protected $table = 'rapor_kirim_dapodik';

  protected $fillable = [
    'sekolah_id', 'semester_id', 'pengampu_id', 'id_evaluasi', 'kkm_kognitif',
    'status', 'jumlah_terkirim', 'pesan', 'terakhir_kirim_at',
  ];

  protected $casts = [
    'terakhir_kirim_at' => 'datetime',
    'kkm_kognitif' => 'decimal:2',
  ];

  public function pengampu(): BelongsTo
  {
    return $this->belongsTo(Pengampu::class);
  }
}
