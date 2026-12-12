<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokurikulerNarasi extends Model
{
  protected $table = 'rapor_kokurikuler_narasi';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','narasi','manual','nilai_berubah'];

  protected $casts = ['manual' => 'boolean', 'nilai_berubah' => 'boolean'];

  /**
   * Tandai deskripsi manual yang nilainya berubah sesudah
   * disunting (lencana 'Nilai Berubah'). Baris otomatis tidak
   * ditandai — deskripsinya tersusun ulang sendiri.
   */
  public static function tandaiNilaiBerubah(array $anggotaIds, int $semesterId): void
  {
    $anggotaIds = array_values(array_unique(array_map('intval', $anggotaIds)));
    if ($anggotaIds === []) {
      return;
    }
    static::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $semesterId)
      ->where('manual', true)
      ->update(['nilai_berubah' => true]);
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }
}
