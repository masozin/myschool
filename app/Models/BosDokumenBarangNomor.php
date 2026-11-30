<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nomor surat resmi yang diterbitkan untuk satu dokumen
 * pembelian barang (Surat Pesanan / BA Serah Terima)
 * pada satu grup BKU. Nomornya hidup sebagai SuratKeluar
 * bersumber 'dokumen-barang'; baris ini adalah pemetaan
 * grup → suratnya.
 */
class BosDokumenBarangNomor extends Model
{
  protected $table = 'bos_dokumen_barang_nomor';

  protected $fillable = [
    'sekolah_id',
    'grup_kunci',
    'jenis',
    'surat_keluar_id',
    'nomor_surat',
  ];

  public function suratKeluar(): BelongsTo
  {
    return $this->belongsTo(SuratKeluar::class, 'surat_keluar_id');
  }
}
