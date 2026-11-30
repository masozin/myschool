<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKelasEkskulPeserta extends Model
{
  protected $table = 'rapor_kelas_ekskul_peserta';

  protected $fillable = ['kelas_ekskul_id', 'anggota_rombel_id'];

  public function anggotaRombel(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }
}
