<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sandi database ARKAS yang disimpan Admin di server.
 *
 * Satu baris global untuk semua sekolah, karena sandi
 * database ARKAS sama untuk semua instalasi. Kolom sandi
 * terenkripsi (cast encrypted, kunci APP_KEY) dan tidak
 * pernah ditampilkan lagi di halaman mana pun sesudah
 * disimpan, termasuk ke Admin; Admin hanya bisa menggantinya.
 * Aplikasi desktop mengambilnya lewat API sesudah operator
 * sekolah login, dan setiap pengambilan tercatat.
 */
class SinkronArkasSandi extends Model
{
  protected $table = 'sinkron_arkas_sandi';

  protected $fillable = [
    'sandi',
    'diubah_oleh',
  ];

  protected $hidden = [
    'sandi',
  ];

  protected $casts = [
    'sandi' => 'encrypted',
  ];

  public function pengubah(): BelongsTo
  {
    return $this->belongsTo(User::class, 'diubah_oleh');
  }

  /** Baris sandi yang berlaku, atau null bila belum diisi Admin. */
  public static function berlaku(): ?self
  {
    return static::query()->orderBy('id')->first();
  }
}
