<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu berkas bukti lampiran satu grup transaksi BKU
 * (foto nota, bukti transfer, foto barang, PDF) —
 * lapisan SPJ di atas cermin ARKAS, sama seperti
 * penerima & meta grup. Berkasnya disimpan di disk
 * privat (storage/app/private, path pada kolom path)
 * dan hanya dibuka lewat rute berlogin di
 * KelolaBosController; nama_asli adalah nama berkas
 * saat diunggah untuk ditampilkan ke pengguna.
 *
 * Grup diidentifikasi teks grup_kunci — kunci yang sama
 * dengan kwitansi, penerima, dan meta grup
 * ("nota:{id}" / "bukti:{no}|{tgl}" / "baris:{id}" /
 * "manual:{id}"). Saat grup manual digabung, dipecah,
 * atau dibubarkan, pengendali memindahkan grup_kunci
 * bukti bersama penerima agar lampiran tidak hilang.
 */
class BosSpjBukti extends Model
{
  protected $table = 'bos_spj_bukti';

  protected $fillable = [
    'sekolah_id',
    'grup_kunci',
    'nama_asli',
    'path',
    'mime',
    'ukuran',
    'diunggah_oleh',
  ];

  protected $casts = [
    'ukuran' => 'integer',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function pengunggah(): BelongsTo
  {
    return $this->belongsTo(User::class, 'diunggah_oleh');
  }
}
