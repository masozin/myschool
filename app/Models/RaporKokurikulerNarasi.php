<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokurikulerNarasi extends Model
{
  protected $table = 'rapor_kokurikuler_narasi';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','narasi','manual'];

  protected $casts = ['manual' => 'boolean'];

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }
}
