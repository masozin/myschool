<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Penanda pengguna sudah disambut di satu semester, agar
 * spanduk selamat datang semester baru hanya tampil sekali.
 */
class SambutanSemester extends Model
{
  protected $table = 'sambutan_semester';

  protected $fillable = ['user_id', 'semester_id'];
}
