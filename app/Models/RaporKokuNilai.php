<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokuNilai extends Model
{
  protected $table = 'rapor_koku_nilai';

  /** Skala predikat kokurikuler eRapor: 1 Berkembang, 2 Cakap, 3 Mahir. */
  public const PREDIKAT = ['Berkembang', 'Cakap', 'Mahir'];

  protected $fillable = ['sekolah_id', 'semester_id', 'kegiatan_id', 'anggota_rombel_id', 'siswa_id', 'subdimensi_id', 'predikat'];

  public function subdimensi(): BelongsTo
  {
    return $this->belongsTo(RaporProfilSubdimensi::class, 'subdimensi_id');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }
}
