<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporPengaturan extends Model
{
  protected $table = 'rapor_pengaturan';

  protected $fillable = ['sekolah_id','semester_id','bobot_formatif','bobot_sumatif','ambang_sangat_baik','tanggal_rapor','tempat'];
  protected $casts = ['tanggal_rapor' => 'date'];

  public function semester(): BelongsTo
  {
    return $this->belongsTo(Semester::class);
  }
}
