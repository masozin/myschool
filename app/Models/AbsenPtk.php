<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris absensi PTK per tanggal: jam masuk/pulang
 * (jam server), koordinat + akurasi + jarak dari titik
 * sekolah saat absen, tanda percobaan lokasi palsu, dan
 * status ketepatan terhadap jam masuk acuan.
 *
 * Baris dapat tercipta hanya dengan tanda lokasi palsu
 * (jam masih kosong) bila percobaan pertama ditolak;
 * absen masuk yang sah sesudahnya mengisi baris yang sama.
 */
class AbsenPtk extends Model
{
  protected $table = 'absen_ptk';

  protected $fillable = [
    'sekolah_id',
    'ptk_id',
    'user_id',
    'tanggal',
    'jam_masuk',
    'lintang_masuk',
    'bujur_masuk',
    'akurasi_masuk_meter',
    'jarak_masuk_meter',
    'lokasi_palsu_masuk',
    'jam_pulang',
    'lintang_pulang',
    'bujur_pulang',
    'akurasi_pulang_meter',
    'jarak_pulang_meter',
    'lokasi_palsu_pulang',
    'status',
  ];

  protected $casts = [
    'tanggal' => 'date:Y-m-d',
    'lintang_masuk' => 'float',
    'bujur_masuk' => 'float',
    'akurasi_masuk_meter' => 'float',
    'jarak_masuk_meter' => 'integer',
    'lokasi_palsu_masuk' => 'boolean',
    'lintang_pulang' => 'float',
    'bujur_pulang' => 'float',
    'akurasi_pulang_meter' => 'float',
    'jarak_pulang_meter' => 'integer',
    'lokasi_palsu_pulang' => 'boolean',
  ];

  public const STATUS_TEPAT = 'tepat';
  public const STATUS_TERLAMBAT = 'terlambat';

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function ptk(): BelongsTo
  {
    return $this->belongsTo(Ptk::class, 'ptk_id');
  }

  public function pengguna(): BelongsTo
  {
    return $this->belongsTo(User::class, 'user_id');
  }

  /** Ada percobaan lokasi palsu pada baris ini (masuk/pulang). */
  public function adaLokasiPalsu(): bool
  {
    return $this->lokasi_palsu_masuk || $this->lokasi_palsu_pulang;
  }
}
