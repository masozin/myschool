<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan AI satu sekolah: saklar aktif, kunci API Gemini
 * milik sekolah itu (terenkripsi), dan model yang dipakai.
 * Sekolah tanpa baris / tidak aktif = deskripsi rapor tetap
 * susunan otomatis seperti biasa.
 */
class AiPengaturan extends Model
{
  protected $table = 'ai_pengaturan';

  protected $fillable = ['sekolah_id', 'aktif', 'kunci_api', 'model'];

  protected $casts = [
    'aktif' => 'boolean',
    'kunci_api' => 'encrypted',
  ];

  public static function ambil(?int $sekolahId): ?self
  {
    if (!$sekolahId) {
      return null;
    }

    return static::firstOrCreate(
      ['sekolah_id' => $sekolahId],
      ['aktif' => false, 'model' => 'gemini-3.5-flash-lite']
    );
  }

  /** Pengaturan AI Admin (super admin, tanpa sekolah). */
  public static function ambilAdmin(): self
  {
    return static::firstOrCreate(
      ['sekolah_id' => null],
      ['aktif' => false, 'model' => 'gemini-3.5-flash-lite']
    );
  }

  /** Siap dipakai guru: aktif dan kuncinya terisi. */
  public function siap(): bool
  {
    return $this->aktif && !empty($this->kunci_api);
  }
}
