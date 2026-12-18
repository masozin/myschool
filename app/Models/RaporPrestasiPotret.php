<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Potret tiga capaian teratas satu rombel pada satu
 * semester, disimpan saat wali kelas memfinalisasi rapor
 * (keputusan pemilik 2026-12-18). Daftar siswa berprestasi
 * halaman publik dan penerima piagam membaca potret ini,
 * jadi siswa yang kemudian lulus/keluar atau pindah rombel
 * tidak mengubah daftar yang sudah terbit. Nama siswa dan
 * nama rombel ikut disimpan apa adanya saat finalisasi;
 * siswa_id hanya penunjuk pelengkap (NISN piagam) dan
 * boleh kosong bila data siswa terhapus. Finalisasi ulang
 * sesudah Buka Kunci mengganti potretnya.
 */
class RaporPrestasiPotret extends Model
{
  protected $table = 'rapor_prestasi_potret';

  protected $fillable = [
    'sekolah_id',
    'semester_id',
    'rombel_id',
    'siswa_id',
    'peringkat',
    'nama_siswa',
    'nama_rombel',
    'jumlah',
    'mapel',
    'difinalkan_pada',
  ];

  protected $casts = [
    'peringkat' => 'integer',
    'jumlah' => 'float',
    'mapel' => 'integer',
    'difinalkan_pada' => 'datetime',
  ];

  public function rombel(): BelongsTo
  {
    return $this->belongsTo(Rombel::class, 'rombel_id');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class, 'siswa_id');
  }
}
