<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan setiap pengambilan sandi database ARKAS oleh
 * aplikasi desktop: sekolah, akun operator, sesi perangkat,
 * alamat IP, dan waktunya. Isi sandinya sendiri tidak
 * pernah ikut tercatat.
 */
class SinkronAmbilSandiLog extends Model
{
  protected $table = 'sinkron_ambil_sandi_log';

  protected $fillable = [
    'sekolah_id',
    'user_id',
    'sesi_id',
    'ip',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function pengguna(): BelongsTo
  {
    return $this->belongsTo(User::class, 'user_id');
  }

  public function sesi(): BelongsTo
  {
    return $this->belongsTo(SinkronSesiPerangkat::class, 'sesi_id');
  }
}
