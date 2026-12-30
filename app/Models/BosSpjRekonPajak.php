<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isian penyetoran satu baris Rekon Pajak SPJ BOS:
 * tanggal bayar, nomor NTPN, ID billing, dan kode
 * e-Bupot untuk satu jenis pajak pada satu grup
 * belanja. Baris pajaknya sendiri tetap berasal dari
 * Rekap Pajak (cermin ARKAS ditambah kelebihan isian
 * penerima); tabel ini hanya lapisan kerja bendahara
 * sesudah pajak disetor.
 *
 * Grup diidentifikasi teks grup_kunci — kunci yang
 * sama dengan penerima, meta grup, dan bukti BKU
 * ("nota:{id}" / "bukti:{no}|{tgl}" / "baris:{id}" /
 * "manual:{id}") — ditambah jenis pajaknya, sehingga
 * isian tetap menempel sesudah sinkron ulang ARKAS.
 * Saat grup manual digabung, dipecah, atau
 * dibubarkan, pengendali memindahkan isian ini
 * bersama bukti BKU agar tidak hilang.
 */
class BosSpjRekonPajak extends Model
{
  protected $table = 'bos_spj_rekon_pajak';

  protected $fillable = [
    'sekolah_id',
    'grup_kunci',
    'jenis_pajak',
    'tanggal_bayar',
    'nomor_ntpn',
    'id_billing',
    'kode_ebupot',
    'diisi_oleh',
  ];

  protected $casts = [
    'tanggal_bayar' => 'date:Y-m-d',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function pengisi(): BelongsTo
  {
    return $this->belongsTo(User::class, 'diisi_oleh');
  }
}
