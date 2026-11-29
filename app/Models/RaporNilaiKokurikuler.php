<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporNilaiKokurikuler extends Model
{
  protected $table = 'rapor_nilai_kokurikuler';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','subdimensi_id','predikat'];

  public function subdimensi(): BelongsTo
  {
    return $this->belongsTo(RaporProfilSubdimensi::class, 'subdimensi_id');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }
}
