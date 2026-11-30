<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaporKokuTema extends Model
{
  protected $table = 'rapor_koku_tema';

  protected $fillable = ['sekolah_id', 'nama', 'urutan'];
}
