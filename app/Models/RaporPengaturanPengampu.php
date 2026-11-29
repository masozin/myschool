<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bobot nilai sumatif vs sumatif akhir per pengampu
 * (Perbaikan Rapor #5), diatur guru dari tombol Atur Bobot.
 */
class RaporPengaturanPengampu extends Model
{
  protected $table = 'rapor_pengaturan_pengampu';

  protected $fillable = ['pengampu_id','bobot_sumatif','bobot_sumatif_akhir'];

  public function pengampu(): BelongsTo
  {
    return $this->belongsTo(Pengampu::class);
  }
}
