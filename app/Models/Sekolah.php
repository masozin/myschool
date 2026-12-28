<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Sekolah extends Model
{
  use HasFactory, SoftDeletes;

  protected $table = 'tabel_sekolah';

  protected $fillable = [
    'npsn',
    'jenjang',
    'bos_nama_bank',
    'bos_no_rekening',
    'bos_nama_pemilik',
    'bos_tarif_bifast',
  ];

  protected $casts = [
    'npsn' => 'string',
    'bos_tarif_bifast' => 'integer',
  ];

  public function rombel(): HasMany
  {
    return $this->hasMany(Rombel::class, 'sekolah_id');
  }

  public function ptk(): HasMany
  {
    return $this->hasMany(Ptk::class, 'sekolah_id');
  }

  // Relasi ke siswa melalui tabel registrasi (HasManyThrough)
  public function siswa(): HasManyThrough
  {
    return $this->hasManyThrough(
      Siswa::class,
      SiswaRegistrasi::class,
      'sekolah_id', // Foreign key di tabel registrasi
      'id',         // Foreign key di tabel siswa
      'id',         // Local key di tabel sekolah
      'siswa_id'    // Local key di tabel registrasi
    );
  }

  public function sekolahDetail(): HasMany
  {
    return $this->hasMany(SekolahDetail::class, 'sekolah_id');
  }

  public function detailTerbaru(): HasOne
  {
    return $this->hasOne(SekolahDetail::class, 'sekolah_id')->latestOfMany();
  }

  public function detailPerSemester(): HasOne
  {
    // Mengambil data detail yang spesifik pada semester yang dipilih di Navbar
    return $this->hasOne(SekolahDetail::class, 'sekolah_id')
      ->where('semester_id', session('semester_id'));
  }

  public function siswaRegistrasi(): HasMany
  {
    return $this->hasMany(SiswaRegistrasi::class, 'sekolah_id');
  }

  public function fiturs()
  {
    return $this->belongsToMany(Fitur::class, 'tabel_fitur_sekolah')
      ->withPivot('aktif')
      ->withTimestamps();
  }

  public function hasFitur(string $kode): bool
  {
    return $this->fiturs()
      ->where('kode', $kode)
      ->wherePivot('aktif', true)
      ->exists();
  }

  public function asets(): HasMany
  {
    return $this->hasMany(SekolahLogo::class, 'sekolah_id');
  }

  // Helper: ambil aset berdasarkan tipe
  public function aset(string $tipe): ?SekolahLogo
  {
    return $this->asets->where('tipe', $tipe)->first();
  }

  // ── Web Sekolah (landing page publik) ──────────────────────────────
  public function webSekolah(): HasOne
  {
    return $this->hasOne(WebSekolah::class, 'sekolah_id');
  }

  public function webBerita(): HasMany
  {
    return $this->hasMany(WebBerita::class, 'sekolah_id');
  }

  public function webGaleri(): HasMany
  {
    return $this->hasMany(WebGaleri::class, 'sekolah_id');
  }

  public function webGaleriKegiatan(): HasMany
  {
    return $this->hasMany(WebGaleriKegiatan::class, 'sekolah_id');
  }

  public function webDokumen(): HasMany
  {
    return $this->hasMany(WebDokumen::class, 'sekolah_id');
  }
}
