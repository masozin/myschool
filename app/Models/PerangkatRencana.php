<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rencana pembelajaran mendalam satu TP (Perangkat
 * Pembelajaran tahap 2): tujuan, profil lulusan,
 * kegiatan awal, inti, dan penutup, beserta asesmennya
 * (bentuk, uraian, rubrik). Satu TP bank rapor paling
 * banyak satu rencana.
 */
class PerangkatRencana extends Model
{
  protected $table = 'perangkat_rencana';

  protected $fillable = [
    'target_id', 'tujuan', 'profil_lulusan',
    'kegiatan_awal', 'kegiatan_inti', 'kegiatan_penutup',
    'asesmen_bentuk', 'asesmen_teks', 'rubrik',
    'dibuat_oleh',
  ];

  /** TP bank rapor pemilik rencana ini. */
  public function target(): BelongsTo
  {
    return $this->belongsTo(RaporTargetCapaian::class, 'target_id');
  }

  /** Rencana terisi bila ada satu saja bagiannya ditulis. */
  public function terisi(): bool
  {
    foreach ([
      'tujuan', 'profil_lulusan', 'kegiatan_awal',
      'kegiatan_inti', 'kegiatan_penutup',
      'asesmen_bentuk', 'asesmen_teks', 'rubrik',
    ] as $kolom) {
      if (trim((string) $this->{$kolom}) !== '') {
        return true;
      }
    }

    return false;
  }

  /** Asesmen terisi bila bentuk atau uraiannya ditulis. */
  public function asesmenTerisi(): bool
  {
    return trim((string) $this->asesmen_bentuk) !== ''
      || trim((string) $this->asesmen_teks) !== '';
  }
}
