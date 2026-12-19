<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Batas tindak lanjut poin pelanggaran per sekolah
 * (Sistem Poin Siswa, keputusan pemilik 2026-12-19):
 * mencapai batas wali kelas, guru BK, lalu orang tua.
 * Barisnya juga penanda contoh awal jenis poin sudah
 * dibuat untuk sekolah itu.
 */
class PoinPengaturan extends Model
{
  protected $table = 'poin_pengaturan';

  protected $fillable = [
    'sekolah_id',
    'batas_wali_kelas',
    'batas_guru_bk',
    'batas_orang_tua',
  ];

  protected $casts = [
    'batas_wali_kelas' => 'integer',
    'batas_guru_bk' => 'integer',
    'batas_orang_tua' => 'integer',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  /** Label tindak lanjut untuk jumlah poin pelanggaran. */
  public function tindakLanjut(int $poinPelanggaran): ?array
  {
    if ($poinPelanggaran >= $this->batas_orang_tua) {
      return ['label' => 'Panggil orang tua', 'kelas' => 'bg-label-danger'];
    }
    if ($poinPelanggaran >= $this->batas_guru_bk) {
      return ['label' => 'Guru BK', 'kelas' => 'bg-label-warning'];
    }
    if ($poinPelanggaran >= $this->batas_wali_kelas) {
      return ['label' => 'Wali kelas', 'kelas' => 'bg-label-info'];
    }

    return null;
  }
}
