<?php

namespace App\Models;

use App\Support\TeksCapaian;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target Capaian (Perbaikan Rapor #3) — unit penilaian sumatif
 * per mapel + tingkat + semester, disusun guru pengampu, meniru
 * tabel_targetcapaian pada eRapor asli. Teksnya dipakai sebagai
 * bahan deskripsi capaian di rapor.
 */
class RaporTargetCapaian extends Model
{
  protected $table = 'rapor_target_capaian';

  protected $fillable = ['sekolah_id','mapel_master_id','tingkat','semester_ke','kode','teks','batas','urutan'];

  public function mapelMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'mapel_master_id');
  }

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  /**
   * Kesetaraan dengan 'ringkasan' pada RaporTp supaya penyusun
   * deskripsi otomatis dapat memakai logika yang sama: teks
   * target tanpa titik akhir.
   */
  public function getRingkasanAttribute(): string
  {
    return TeksCapaian::ringkas($this->teks);
  }
}
