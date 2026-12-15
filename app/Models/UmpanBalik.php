<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kritik/saran pengguna aplikasi, satu baris per pengguna.
 * Keberadaan baris ini yang menentukan modal umpan balik
 * tidak ditampilkan lagi kepada pengguna tersebut.
 */
class UmpanBalik extends Model
{
  protected $table = 'umpan_balik';

  protected $fillable = [
    'user_id',
    'sekolah_id',
    'penilaian',
    'kritik_saran',
    'fitur_diinginkan',
  ];

  protected $casts = [
    'penilaian' => 'integer',
  ];

  public function user(): BelongsTo
  {
    return $this->belongsTo(User::class);
  }

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function fitur(): HasMany
  {
    return $this->hasMany(UmpanBalikFitur::class, 'umpan_balik_id');
  }
}
