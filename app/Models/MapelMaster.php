<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MapelMaster extends Model
{
  use HasFactory, SoftDeletes;

  protected $table = 'tabel_mapel_master';

  protected $fillable = ['mapel_kelompok_id', 'kode', 'kode_dapodik', 'nama', 'nama_sub_mapel', 'grup_induk', 'nama_singkat', 'sekolah_id', 'is_aktif'];

  protected $casts = [
    'is_aktif' => 'boolean',
  ];

  /**
   * Master gabungan Seni (SBdP): cabangnya tidak diurus di
   * Mapping/Jadwal, melainkan dipilih guru per pengampu saat
   * mengisi nilai (keputusan pemilik 2026-12-08). Jangkarnya
   * sama dengan pengisian grup_induk: kode master 'SENI' atau
   * kode Dapodik SBdP 600020000.
   */
  public function indukSeni(): bool
  {
    return $this->grup_induk === 'SENI'
      && ($this->kode === 'SENI' || (int) $this->kode_dapodik === 600020000);
  }

  /**
   * Master cabang satu grup induk (Seni Rupa, Seni Musik, ...)
   * yang dapat dipilih guru untuk master gabungan ini: aktif,
   * global atau milik sekolah yang bersangkutan.
   */
  public function daftarCabang(int $sekolahId)
  {
    if (!$this->indukSeni()) {
      return collect();
    }

    return static::query()
      ->where('grup_induk', $this->grup_induk)
      ->where('id', '!=', $this->id)
      ->where('is_aktif', true)
      ->where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId))
      ->orderBy('nama')
      ->get();
  }

    // -------------------------------------------------------
    // Relationships
    // -------------------------------------------------------

  /** Kelompok mapel (Muatan Nasional, Peminatan, Kejuruan, dst) */
  public function kelompok(): BelongsTo
  {
    return $this->belongsTo(MapelKelompok::class, 'mapel_kelompok_id');
  }

  /** Kurikulum yang menggunakan mapel ini */
  public function kurikulum(): BelongsToMany
  {
    return $this->belongsToMany(Kurikulum::class, 'tabel_mapel_kurikulum');
  }

  /** Info jenjang & rentang kelas */
  public function mapelJenjang(): HasMany
  {
    return $this->hasMany(MapelJenjang::class, 'mapel_master_id');
  }

  /** Info jenjang & rentang kelas */
  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class, 'sekolah_id');
  }

  /** Mapping ke kelas/semester di sekolah-sekolah */
  public function mapelMapping(): HasMany
  {
    return $this->hasMany(MapelMapping::class, 'mapel_master_id');
  }

    // -------------------------------------------------------
    // SCOPES
    // -------------------------------------------------------

  /**
   * Scope untuk mapel yang aktif dan sesuai jenjang
   */
  public function scopeAktifUntukJenjang($query, string $jenjang)
  {
    return $query->where('is_aktif', true)
      ->whereHas('mapelJenjang', function ($q) use ($jenjang) {
        $q->where('jenjang', $jenjang);
      })
      ->when(auth()->user()?->hasRole('Operator Sekolah'), function ($q) {
        $sekolahId = auth()->user()->ptk->sekolah_id ?? null;
        if ($sekolahId) {
          $q->where(function ($sub) use ($sekolahId) {
            $sub->whereNull('sekolah_id')
              ->orWhere('sekolah_id', $sekolahId);
          });
        }
      });
  }
}
