<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaporNilaiEkskul extends Model
{
  protected $table = 'rapor_nilai_ekskul';

  /** Predikat ekskul tersimpan sebagai kode; label untuk tampilan. */
  public const PREDIKAT = ['SB' => 'Sangat Baik', 'B' => 'Baik', 'C' => 'Cukup', 'K' => 'Kurang'];

  protected $fillable = ['sekolah_id','semester_id','anggota_rombel_id','siswa_id','ekskul_id','kelas_ekskul_id','predikat','keterangan'];

  public function ekskul(): BelongsTo
  {
    return $this->belongsTo(RaporEkskul::class, 'ekskul_id');
  }

  public function kelasEkskul(): BelongsTo
  {
    return $this->belongsTo(RaporKelasEkskul::class, 'kelas_ekskul_id');
  }

  public function siswa(): BelongsTo
  {
    return $this->belongsTo(Siswa::class);
  }
}
