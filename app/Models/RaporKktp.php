<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporKktp extends Model
{
  protected $table = 'rapor_kktp';

  protected $fillable = ['sekolah_id','mapel_master_id','fase','semester_ke','kktp'];

  public function mapelMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'mapel_master_id');
  }
}
