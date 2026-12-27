<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tanda manual bahwa satu minggu tidak efektif untuk
 * pembelajaran, beserta alasannya. Dipakai rincian minggu
 * efektif bila kaldik sekolah belum lengkap; minggu lain
 * dihitung dari kaldik dan jadwal, tidak disimpan.
 * tanggal_mulai selalu hari Senin minggu tersebut.
 */
class PerangkatMingguTidakEfektif extends Model
{
  protected $table = 'perangkat_minggu_tidak_efektif';

  protected $fillable = [
    'sekolah_id', 'tahun_pelajaran', 'semester_ke',
    'tanggal_mulai', 'alasan', 'dibuat_oleh',
  ];

  protected $casts = [
    'semester_ke' => 'integer',
    'tanggal_mulai' => 'date',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }
}
