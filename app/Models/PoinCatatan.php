<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kejadian prestasi/pelanggaran siswa (Sistem
 * Poin Siswa, keputusan pemilik 2026-12-19).
 *
 * Menempel ke siswa, bukan keanggotaan rombel, supaya
 * pindah rombel tidak menghapus riwayat. Kategori,
 * nama kejadian, nilai poin, dan nama rombel dibekukan
 * saat dicatat: mengubah jenis atau memindah rombel
 * sesudahnya tidak mengubah riwayat lama.
 */
class PoinCatatan extends Model
{
  protected $table = 'poin_catatan';

  protected $fillable = [
    'sekolah_id',
    'siswa_id',
    'semester_id',
    'jenis_id',
    'kategori',
    'nama_kejadian',
    'poin',
    'tanggal',
    'keterangan',
    'rombel_id',
    'nama_rombel',
    'bukti_path',
    'bukti_nama',
    'dicatat_oleh',
  ];

  protected $casts = [
    'poin' => 'integer',
    'tanggal' => 'date:Y-m-d',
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

  public function jenis(): BelongsTo
  {
    return $this->belongsTo(PoinJenis::class, 'jenis_id');
  }

  public function rombel(): BelongsTo
  {
    return $this->belongsTo(Rombel::class);
  }

  public function pencatat(): BelongsTo
  {
    return $this->belongsTo(User::class, 'dicatat_oleh');
  }
}
