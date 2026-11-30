<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaporEkskul extends Model
{
  protected $table = 'rapor_ekskul';

  protected $fillable = ['sekolah_id','nama','urutan','aktif'];
  protected $casts = ['aktif' => 'boolean'];
}
