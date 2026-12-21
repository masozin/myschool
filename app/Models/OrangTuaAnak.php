<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hubungan akun orang tua dengan anak yang dipantaunya
 * di Poin Siswa (keputusan pemilik 2026-12-21). Satu
 * akun boleh punya banyak baris (kakak-adik), termasuk
 * anak di sekolah berbeda; sekolah_id adalah sekolah
 * anak saat hubungan dibuat, dipakai untuk lingkup
 * operator dan pemeriksaan fitur poin per sekolah.
 * Baris ini hanya dibuat/dilepas operator sekolah anak
 * itu atau Admin — orang tua tidak bisa mengklaim anak
 * sendiri.
 */
class OrangTuaAnak extends Model
{
  protected $table = 'orang_tua_anak';

  protected $fillable = [
    'user_id',
    'siswa_id',
    'sekolah_id',
    'hubungan',
    'dibuat_oleh',
  ];

  public function orangTua(): BelongsTo
  {
    return $this->belongsTo(User::class, 'user_id');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  public function pembuat(): BelongsTo
  {
    return $this->belongsTo(User::class, 'dibuat_oleh');
  }
}
