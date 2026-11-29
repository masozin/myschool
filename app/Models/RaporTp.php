<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporTp extends Model
{
  protected $table = 'rapor_tp';

  protected $fillable = ['sekolah_id','mapel_master_id','fase','tingkat','semester_ke','urutan','teks','ringkasan'];

  public function mapelMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'mapel_master_id');
  }

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }
}
