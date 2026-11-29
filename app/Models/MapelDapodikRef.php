<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Referensi mata pelajaran dari WebService Dapodik (getMataPelajaran),
 * disimpan per sekolah oleh agen sinkron. Dipakai halaman Pemetaan
 * Mapel Dapodik untuk mengisi kode_dapodik di MapelMaster.
 */
class MapelDapodikRef extends Model
{
  protected $table = 'tabel_mapel_dapodik_ref';

  protected $fillable = [
    'sekolah_id',
    'kode_dapodik',
    'nama',
    'dipakai',
  ];

  protected $casts = [
    'kode_dapodik' => 'integer',
    'dipakai'      => 'boolean',
  ];
}
