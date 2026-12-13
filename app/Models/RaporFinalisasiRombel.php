<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Penanda bahwa satu rombel pada satu semester SUDAH
 * difinalisasi wali kelas lewat Rapor Kelas. Selama penanda
 * belum ada, guru pengampu masih boleh membatalkan kirim
 * nilainya sendiri; Buka Kunci wali kelas/Admin menghapus
 * penanda ini.
 */
class RaporFinalisasiRombel extends Model
{
  protected $table = 'rapor_finalisasi_rombel';

  protected $fillable = [
    'rombel_id',
    'semester_id',
    'difinalkan_oleh',
    'difinalkan_pada',
  ];

  protected $casts = [
    'difinalkan_pada' => 'datetime',
  ];
}
