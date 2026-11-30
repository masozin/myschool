<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporKelasEkskul extends Model
{
  protected $table = 'rapor_kelas_ekskul';

  protected $fillable = ['sekolah_id', 'semester_id', 'ekskul_id', 'rombel_id', 'nama', 'pembina_ptk_id', 'sk', 'jam_per_minggu'];

  public function ekskul(): BelongsTo
  {
    return $this->belongsTo(RaporEkskul::class, 'ekskul_id');
  }

  public function rombel(): BelongsTo
  {
    return $this->belongsTo(Rombel::class);
  }

  public function pembina(): BelongsTo
  {
    return $this->belongsTo(Ptk::class, 'pembina_ptk_id');
  }

  public function peserta(): HasMany
  {
    return $this->hasMany(RaporKelasEkskulPeserta::class, 'kelas_ekskul_id');
  }
}
