<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaporP5Peserta extends Model
{
  protected $table = 'rapor_p5_peserta';

  protected $fillable = ['sekolah_id', 'semester_id', 'anggota_rombel_id', 'siswa_id', 'projek_id', 'catatan'];

  public function projek(): BelongsTo
  {
    return $this->belongsTo(RaporP5Projek::class, 'projek_id');
  }

  public function nilai(): HasMany
  {
    return $this->hasMany(RaporP5Nilai::class, 'peserta_id')->orderBy('urutan');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }

  public function anggota(): BelongsTo
  {
    return $this->belongsTo(RombelAnggota::class, 'anggota_rombel_id');
  }
}
