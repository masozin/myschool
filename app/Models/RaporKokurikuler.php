<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKokurikuler extends Model
{
  protected $table = 'rapor_kokurikuler';

  protected $fillable = ['sekolah_id','semester_id','rombel_id','nama_kegiatan','deskripsi'];

  public function rombel(): BelongsTo
  {
    return $this->belongsTo(Rombel::class);
  }
}
