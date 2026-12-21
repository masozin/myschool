<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak satu perubahan catatan Poin Siswa (keputusan
 * pemilik 2026-12-21): siapa mengubah/menghapus,
 * kapan, dan isi catatan sebelum-sesudah.
 *
 * catatan_id sengaja tanpa foreign key dan isi
 * catatan disalin ke kolom sebelum dan sesudah,
 * supaya jejak tetap utuh sesudah catatannya dihapus.
 * Foto bukti tidak disalin; jejak hanya menyebut
 * foto itu ada atau tidak.
 */
class PoinCatatanJejak extends Model
{
  protected $table = 'poin_catatan_jejak';

  protected $fillable = [
    'sekolah_id',
    'siswa_id',
    'semester_id',
    'catatan_id',
    'aksi',
    'dilakukan_oleh',
    'nama_pelaku',
    'dicatat_oleh',
    'nama_pencatat',
    'sebelum_siswa_id',
    'sebelum_nama_siswa',
    'sesudah_nama_siswa',
    'sebelum_nama_kejadian',
    'sebelum_kategori',
    'sebelum_poin',
    'sebelum_tanggal',
    'sebelum_keterangan',
    'sebelum_ada_bukti',
    'sesudah_nama_kejadian',
    'sesudah_kategori',
    'sesudah_poin',
    'sesudah_tanggal',
    'sesudah_keterangan',
    'sesudah_ada_bukti',
  ];

  protected $casts = [
    'sebelum_poin' => 'integer',
    'sesudah_poin' => 'integer',
    'sebelum_tanggal' => 'date:Y-m-d',
    'sesudah_tanggal' => 'date:Y-m-d',
    'sebelum_ada_bukti' => 'boolean',
    'sesudah_ada_bukti' => 'boolean',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }

  public function semester(): BelongsTo
  {
    return $this->belongsTo(Semester::class);
  }

  /** Pengguna yang mengubah/menghapus catatan. */
  public function pelaku(): BelongsTo
  {
    return $this->belongsTo(User::class, 'dilakukan_oleh');
  }

  /** Guru yang pertama mencatat kejadian ini. */
  public function pencatat(): BelongsTo
  {
    return $this->belongsTo(User::class, 'dicatat_oleh');
  }
}
