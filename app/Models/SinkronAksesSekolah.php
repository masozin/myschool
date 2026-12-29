<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saklar akses sinkron per sekolah untuk aplikasi desktop.
 * Tanpa baris berarti sekolah boleh sinkron; Admin mencabut
 * akses dengan baris aktif=false. Pencabutan berlaku untuk
 * login operator, pengambilan sandi ARKAS, sesi perangkat
 * yang sudah berjalan, dan token manual lama.
 */
class SinkronAksesSekolah extends Model
{
  protected $table = 'sinkron_akses_sekolah';

  protected $fillable = [
    'sekolah_id',
    'aktif',
    'diubah_oleh',
  ];

  protected $casts = [
    'aktif' => 'boolean',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function pengubah(): BelongsTo
  {
    return $this->belongsTo(User::class, 'diubah_oleh');
  }

  /** Sekolah boleh sinkron bila tidak ada baris pencabutan. */
  public static function bolehSinkron(int $sekolahId): bool
  {
    $baris = static::query()->where('sekolah_id', $sekolahId)->first();

    return $baris === null || (bool) $baris->aktif;
  }
}
