<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penilaian satu fitur oleh satu pengguna, anak dari baris
 * umpan_balik pemiliknya. kode_fitur adalah kode tabel_fitur;
 * nama tampilannya diambil dari tabel_fitur saat ditampilkan.
 */
class UmpanBalikFitur extends Model
{
  protected $table = 'umpan_balik_fitur';

  protected $fillable = [
    'umpan_balik_id',
    'kode_fitur',
    'penilaian',
  ];

  protected $casts = [
    'penilaian' => 'integer',
  ];

  public function umpanBalik(): BelongsTo
  {
    return $this->belongsTo(UmpanBalik::class, 'umpan_balik_id');
  }
}
