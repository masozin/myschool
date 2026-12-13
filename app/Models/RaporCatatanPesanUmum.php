<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pesan umum sekelas dari wali kelas untuk AI Catatan Wali
 * Kelas (keputusan pemilik 2026-12-13): satu baris per rombel
 * per semester, tidak tercetak di rapor. Pesan khusus per
 * siswa (rapor_pelengkap.pesan_khusus) menang bila keduanya ada.
 */
class RaporCatatanPesanUmum extends Model
{
  protected $table = 'rapor_catatan_pesan_umum';

  protected $fillable = ['sekolah_id', 'rombel_id', 'semester_id', 'pesan'];
}
