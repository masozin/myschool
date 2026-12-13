<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agenda Kalender Pendidikan. sekolah_id kosong = agenda
 * UMUM yang berlaku untuk semua sekolah (diisi Admin);
 * terisi = agenda khusus sekolah itu saja (diisi Operator
 * Sekolah sekolah tersebut, atau Admin untuk sekolah itu).
 * Semua pemakai (presensi, absen guru, pengingat, web
 * sekolah, dst.) wajib menyaring lewat scopeUntukSekolah()
 * agar agenda/libur khusus satu sekolah tidak berlaku di
 * sekolah lain.
 */
class KalenderPendidikan extends Model
{
  use HasFactory;

  protected $table = 'kalender_pendidikan';

  protected $fillable = [
    'sekolah_id',
    'tahun_pelajaran',
    'jenis_semester',
    'jenis',
    'tanggal_mulai',
    'tanggal_selesai',
    'is_libur',
    'kegiatan',
  ];

  protected $casts = [
    'sekolah_id'      => 'integer',
    'tanggal_mulai'   => 'date',
    'tanggal_selesai' => 'date',
    'is_libur'        => 'boolean',
  ];

  /** Sekolah pemilik agenda khusus; null untuk agenda umum. */
  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  /** Hanya agenda umum (berlaku semua sekolah). */
  public function scopeUmum(Builder $query): Builder
  {
    return $query->whereNull('sekolah_id');
  }

  /**
   * Agenda yang berlaku untuk satu sekolah: agenda umum
   * ditambah agenda khusus sekolah itu. $sekolahId null
   * (mis. Admin tanpa sekolah) = agenda umum saja — bukan
   * semua agenda semua sekolah.
   */
  public function scopeUntukSekolah(Builder $query, ?int $sekolahId): Builder
  {
    return $query->where(function (Builder $q) use ($sekolahId) {
      $q->whereNull('sekolah_id');
      if ($sekolahId) {
        $q->orWhere('sekolah_id', $sekolahId);
      }
    });
  }
}
