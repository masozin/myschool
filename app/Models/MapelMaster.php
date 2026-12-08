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

  protected $fillable = ['mapel_kelompok_id', 'kode', 'kode_dapodik', 'nama', 'nama_sub_mapel', 'grup_induk', 'is_gabungan', 'induk_id', 'nama_singkat', 'sekolah_id', 'is_aktif'];

  protected $casts = [
    'is_aktif' => 'boolean',
    'is_gabungan' => 'boolean',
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
      && ($this->is_gabungan || $this->kode === 'SENI' || (int) $this->kode_dapodik === 600020000);
  }

  /**
   * Master gabungan Agama (induk bagi varian-varian agama):
   * ditandai is_gabungan atau berjangkar kode PABP. Varian
   * agamanya sendiri ditentukan pemanggil (harus kosong —
   * master umum tidak mewakili satu agama).
   */
  public function indukAgama(): bool
  {
    return $this->grup_induk === 'AGAMA'
      && ($this->is_gabungan || $this->kode === 'PABP');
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
      ->where('is_aktif', true)
      ->where('id', '!=', $this->id)
      ->where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId))
      ->where(function ($q) {
        // Cabang yang sudah tertaut ke induk ini.
        $q->where('induk_id', $this->id)
          // Cabang lama yang belum tertaut: satu grup, bukan
          // gabungan, dan bukan master gabungan lain (kasus
          // Seni Budaya Dan Prakarya tidak lagi menyelinap).
          ->orWhere(fn ($q2) => $q2->whereNull('induk_id')
            ->where('grup_induk', $this->grup_induk)
            ->where('is_gabungan', false)
            ->where(fn ($q3) => $q3->whereNull('kode')->orWhere('kode', '!=', 'SENI'))
            ->where(fn ($q3) => $q3->whereNull('kode_dapodik')->orWhere('kode_dapodik', '!=', 600020000)));
      })
      ->orderBy('nama')
      ->get();
  }

    // -------------------------------------------------------
    // Relationships
    // -------------------------------------------------------

  /** Master induk bagi master cabang ini */
  public function induk(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'induk_id');
  }

  /** Master-master cabang di bawah induk ini */
  public function cabang(): HasMany
  {
    return $this->hasMany(MapelMaster::class, 'induk_id');
  }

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
