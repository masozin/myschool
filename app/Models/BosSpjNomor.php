<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nomor surat resmi yang diterbitkan untuk satu dokumen
 * SPJ BOS pada satu cakupan (tahun, tahap, sumber dana).
 * Nomornya hidup sebagai SuratKeluar bersumber 'spj-bos';
 * baris ini adalah pemetaan cakupan → suratnya.
 */
class BosSpjNomor extends Model
{
  protected $table = 'bos_spj_nomor';

  protected $fillable = [
    'sekolah_id',
    'tahun',
    'tahap',
    'sumber_dana_id',
    'jenis',
    'surat_keluar_id',
    'nomor_surat',
  ];

  public function suratKeluar(): BelongsTo
  {
    return $this->belongsTo(SuratKeluar::class, 'surat_keluar_id');
  }
}
