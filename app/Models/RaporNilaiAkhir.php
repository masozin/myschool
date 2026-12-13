<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporNilaiAkhir extends Model
{
  protected $table = 'rapor_nilai_akhir';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','mapel_master_id','pengampu_id','nilai_akhir','deskripsi',
    'deskripsi_tertinggi',
    'deskripsi_terendah','tingkat_deskripsi','deskripsi_manual','status','difinalkan_oleh','difinalkan_pada',
    'dikirim_guru_oleh','dikirim_guru_pada'];
  protected $casts = ['difinalkan_pada' => 'datetime', 'dikirim_guru_pada' => 'datetime'];

  public function mapelMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'mapel_master_id');
  }

  public function pengampu(): BelongsTo
  {
    return $this->belongsTo(Pengampu::class, 'pengampu_id');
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
