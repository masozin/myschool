<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporNilai extends Model
{
  protected $table = 'rapor_nilai';

  protected $fillable = ['sekolah_id','semester_id','pengampu_id','anggota_rombel_id','siswa_id','tp_id','target_id','penilaian_id','jenis','penilaian_ke','nilai'];

  public function tp(): BelongsTo
  {
    return $this->belongsTo(RaporTp::class, 'tp_id');
  }

  public function target(): BelongsTo
  {
    return $this->belongsTo(RaporTargetCapaian::class, 'target_id');
  }

  public function penilaian(): BelongsTo
  {
    return $this->belongsTo(RaporPenilaian::class, 'penilaian_id');
  }

  public function pengampu(): BelongsTo
  {
    return $this->belongsTo(Pengampu::class);
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }

  public function anggotaRombel(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }
}
