<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporPelengkap extends Model
{
  protected $table = 'rapor_pelengkap';

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','catatan_wali','kenaikan_status','kenaikan_teks','hadir_sakit','hadir_izin','hadir_alpa','pesan_khusus','catatan_ai','catatan_nilai_berubah'];

  protected $casts = ['catatan_ai' => 'boolean', 'catatan_nilai_berubah' => 'boolean'];

  /**
   * Tandai catatan hasil AI yang nilai akhirnya berubah
   * sesudah catatan dibuat (lencana 'Nilai Berubah', pola
   * kokurikuler). Catatan manual murni tidak ditandai.
   */
  public static function tandaiCatatanNilaiBerubah(array $anggotaIds, int $semesterId): void
  {
    $anggotaIds = array_values(array_unique(array_map('intval', $anggotaIds)));
    if ($anggotaIds === []) {
      return;
    }
    static::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $semesterId)
      ->where('catatan_ai', true)
      ->update(['catatan_nilai_berubah' => true]);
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
