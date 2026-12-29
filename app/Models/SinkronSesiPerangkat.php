<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi sinkron per perangkat hasil login operator sekolah
 * di aplikasi desktop Sinkron MySchool.
 *
 * Yang disimpan hanya hash sha256 tokennya; token asli
 * hanya hidup di aplikasi (terenkripsi DPAPI di PC operator).
 * Sesi terikat sekolah operator saat login, berlaku 90 hari
 * dan diperpanjang saat dipakai, dan bisa dicabut Admin,
 * saat operator keluar dari aplikasi, kata sandi akun
 * berubah, akun dinonaktifkan, atau PTK tidak aktif lagi.
 */
class SinkronSesiPerangkat extends Model
{
  protected $table = 'sinkron_sesi_perangkat';

  protected $fillable = [
    'sekolah_id',
    'user_id',
    'nama_perangkat',
    'token_hash',
    'terakhir_dipakai',
    'kedaluwarsa_pada',
    'dicabut_pada',
  ];

  protected $hidden = [
    'token_hash',
  ];

  protected $casts = [
    'terakhir_dipakai' => 'datetime',
    'kedaluwarsa_pada' => 'datetime',
    'dicabut_pada' => 'datetime',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function pengguna(): BelongsTo
  {
    return $this->belongsTo(User::class, 'user_id');
  }

  /** Sesi masih boleh dipakai: belum dicabut, belum kedaluwarsa. */
  public function masihBerlaku(): bool
  {
    if ($this->dicabut_pada !== null) {
      return false;
    }

    return $this->kedaluwarsa_pada === null
      || $this->kedaluwarsa_pada->isFuture();
  }

  /** Cari sesi dari token asli yang dikirim aplikasi. */
  public static function dariToken(?string $token): ?self
  {
    if (!$token) {
      return null;
    }

    return static::query()
      ->where('token_hash', hash('sha256', $token))
      ->first();
  }

  /**
   * Cabut semua sesi seorang pengguna. Dipanggil saat kata
   * sandi berubah, akun dinonaktifkan/dihapus, atau PTK
   * tidak aktif lagi. Aman dipanggil sebelum migrasi jalan.
   */
  public static function cabutUntukPengguna(?int $userId): void
  {
    if (!$userId || !Schema::hasTable('sinkron_sesi_perangkat')) {
      return;
    }

    static::query()
      ->where('user_id', $userId)
      ->whereNull('dicabut_pada')
      ->update(['dicabut_pada' => now()]);
  }
}
