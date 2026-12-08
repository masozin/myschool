<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengampu extends Model
{
  protected $table = 'tabel_pengampu';

  protected $fillable = [
    'dapodik_id',
    'sekolah_id',
    'semester_id',
    'rombel_id',
    'mapel_mapping_id',
    'cabang_master_id',
    'cabang_terpilih_id',
    'ptk_id',
    'target_jam',
  ];

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  public function semester(): BelongsTo
  {
    return $this->belongsTo(Semester::class, 'semester_id');
  }

  public function rombel(): BelongsTo
  {
    return $this->belongsTo(Rombel::class, 'rombel_id');
  }

  public function mapping(): BelongsTo
  {
    return $this->belongsTo(MapelMapping::class, 'mapel_mapping_id');
  }

  public function ptk(): BelongsTo
  {
    return $this->belongsTo(Ptk::class, 'ptk_id');
  }

  /** Cabang seni yang dipilih guru untuk pengampu ini (bila ada). */
  public function cabangMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'cabang_master_id');
  }

  /**
   * Master yang berlaku untuk pengampu ini: cabang pilihan
   * guru bila sudah dipilih, selain itu master dari mapping.
   * Dipakai untuk nama cetak rapor/leger dan kode Dapodik
   * saat kirim nilai — data nilainya sendiri tetap tercatat
   * pada master mapping.
   */
  /** Cabang seni yang sedang dituju tombol Isi Nilai pada pengampu induk. */
  public function cabangTerpilih(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'cabang_terpilih_id');
  }

  public function masterEfektif(): ?MapelMaster
  {
    return $this->cabangMaster ?? $this->mapping?->masterMapel;
  }

  /** Nama mapel sebagaimana tampil di rapor, leger, dan kirim Dapodik. */
  public function namaMapelTampil(): string
  {
    return $this->masterEfektif()?->nama ?? '-';
  }

  public function jadwal(): HasMany
  {
    return $this->hasMany(JadwalPelajaran::class, 'pengampu_id');
  }
}
