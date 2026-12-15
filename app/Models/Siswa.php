<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravolt\Indonesia\Models\City;
use Laravolt\Indonesia\Models\District;
use Laravolt\Indonesia\Models\Province;
use Laravolt\Indonesia\Models\Village;

class Siswa extends Model
{
  use HasFactory, SoftDeletes;

  protected $table = 'tabel_siswa';
  protected $fillable = [
    'dapodik_id',
    'nama_siswa',
    'nisn',
    'jenis_kelamin',
    'tempat_lahir',
    'tgl_lahir',
    'nik',
    'agama',
    'pendidikan_sebelumnya',
    'alamat',
    'province_id',
    'regency_id',
    'district_id',
    'village_id',
    'disabilitas',
    'nama_ayah',
    'tahun_ayah',
    'nik_ayah',
    'pekerjaan_ayah',
    'nama_ibu',
    'tahun_ibu',
    'nik_ibu',
    'pekerjaan_ibu',
    'no_hp',
    'nama_wali',
    'tahun_wali',
    'nik_wali',
    'pekerjaan_wali',
    'alamat_wali',
    'no_hp_wali',
    'status',
    'user_id',
    'photo'
  ];

  protected $casts = [
    'tgl_lahir' => 'datetime:Y-m-d',
  ];

  public function rombelAnggota(): HasMany
  {
    return $this->hasMany(RombelAnggota::class, 'siswa_id');
  }

  // Siswa bisa memiliki banyak riwayat rombel (pindah kelas tiap semester)
  public function rombels()
  {
    return $this->belongsToMany(Rombel::class, 'tabel_rombel_anggota', 'siswa_id', 'rombel_id');
  }

  public function siswaRegistrasi(): HasMany
  {
    return $this->hasMany(SiswaRegistrasi::class, 'siswa_id');
  }

  public function registrasiTerbaru()
  {
    // Mengambil registrasi terbaru
    return $this->hasOne(SiswaRegistrasi::class, 'siswa_id')->latestOfMany();
  }

  // Wilayah alamat (kode Laravolt, pola yang sama
  // dengan SekolahDetail). Kolom alamat teks hanya
  // pelengkap: jalan, RT/RW, dusun.
  public function province(): BelongsTo
  {
    return $this->belongsTo(Province::class, 'province_id', 'code');
  }

  public function regency(): BelongsTo
  {
    return $this->belongsTo(City::class, 'regency_id', 'code');
  }

  public function district(): BelongsTo
  {
    return $this->belongsTo(District::class, 'district_id', 'code');
  }

  public function village(): BelongsTo
  {
    return $this->belongsTo(Village::class, 'village_id', 'code');
  }

  /** Rantai wilayah saja: "DESA, Kec. X, KABUPATEN, PROVINSI". */
  public function rantaiAlamat(): string
  {
    return collect([
      $this->village?->name,
      $this->district ? 'Kec. ' . $this->district->name : null,
      $this->regency?->name,
      $this->province?->name,
    ])->filter()->implode(', ');
  }

  /** Alamat tampil lengkap: detail teks + rantai wilayah. */
  public function getAlamatLengkapAttribute(): string
  {
    return collect([$this->alamat, $this->rantaiAlamat()])
      ->filter(fn($teks) => filled($teks))
      ->implode(', ');
  }

  // Relasi ke SKHU
  public function skhu(): HasMany
  {
    return $this->hasMany(\App\Models\Skhu::class, 'siswa_id');
  }

  // Relasi ke SKL
  public function skl(): HasMany
  {
    return $this->hasMany(\App\Models\Skl::class, 'siswa_id');
  }
}
