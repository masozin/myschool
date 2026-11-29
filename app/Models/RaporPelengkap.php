<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporPelengkap extends Model
{
  protected $table = 'rapor_pelengkap';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','catatan_wali','kenaikan_status','kenaikan_teks','hadir_sakit','hadir_izin','hadir_alpa'];

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }

  public function anggotaRombel(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }
}
