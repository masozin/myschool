<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tanda tingkat capaian manual guru pada satu sel kisi
 * sumatif (pengampu + anggota rombel + penilaian). Hanya sel
 * yang diubah guru dari bawaan skala yang punya baris di
 * sini; tidak adanya baris berarti sel itu mengikuti
 * otomatis. Nilai tanda adalah salah satu dari 5 tingkat:
 * 'peningkatan' | 'cukup' | 'baik' | 'sangat_baik' |
 * 'istimewa'.
 */
class RaporTandaCapaian extends Model
{
  protected $table = 'rapor_tanda_capaian';

  protected $fillable = ['sekolah_id', 'semester_id', 'pengampu_id', 'anggota_rombel_id', 'siswa_id', 'penilaian_id', 'tanda'];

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
    return $this->belongsTo(Siswa::class, 'siswa_id');
  }

  public function anggotaRombel(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }
}
