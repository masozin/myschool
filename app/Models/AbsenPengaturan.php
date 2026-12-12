<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengaturan Absen Guru satu sekolah: saklar aktif, titik
 * koordinat sekolah, radius geofence (meter), dan jam
 * masuk/pulang acuan. Sekolah tanpa baris / tidak aktif /
 * koordinat kosong = absensi mobile belum bisa dipakai.
 */
class AbsenPengaturan extends Model
{
  protected $table = 'absen_pengaturan';

  protected $fillable = [
    'sekolah_id',
    'aktif',
    'lintang',
    'bujur',
    'radius_meter',
    'jam_masuk',
    'jam_pulang',
  ];

  protected $casts = [
    'aktif' => 'boolean',
    'lintang' => 'float',
    'bujur' => 'float',
    'radius_meter' => 'integer',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  /** Pengaturan tersimpan sekolah ini, tanpa membuat baris baru. */
  public static function untukSekolah(?int $sekolahId): ?self
  {
    if (!$sekolahId) {
      return null;
    }

    return static::where('sekolah_id', $sekolahId)->first();
  }

  /** Titik lokasi sudah diatur (koordinat terisi). */
  public function titikDiatur(): bool
  {
    return $this->lintang !== null && $this->bujur !== null;
  }

  /** Siap menerima absensi: aktif dan titik lokasi terisi. */
  public function siap(): bool
  {
    return $this->aktif && $this->titikDiatur();
  }
}
