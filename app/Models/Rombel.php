<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Scopes\SekolahScope;

class Rombel extends Model
{
  use HasFactory, SoftDeletes;

  protected $table = 'tabel_rombel';
  protected $fillable = ['dapodik_id', 'gk_pembelajaran_id', 'gk_ptk_id', 'nama_rombel', 'tingkat', 'kurikulum_id', 'jadwal_pengaturan_id', 'semester_id', 'ptk_id', 'sekolah_id'];

  /**
   * Label kelas untuk ditampilkan: nama rombel dari
   * Dapodik kerap sudah berawalan "Kelas" (mis. "Kelas 5"),
   * sedangkan rombel buatan sendiri bisa hanya "4.A".
   * Awalan ditambah hanya bila belum ada, supaya tidak
   * tampil "Kelas Kelas 5" (tangkapan layar pantauan
   * orang tua 2026-12-27).
   */
  public static function labelKelas(?string $namaRombel): string
  {
    $nama = trim((string) $namaRombel);
    if ($nama === '' || $nama === '-') {
      return '-';
    }

    return preg_match('/^kelas\b/i', $nama) ? $nama : 'Kelas ' . $nama;
  }

  public function semester(): BelongsTo
  {
    return $this->belongsTo(Semester::class);
  }

  public function ptk(): BelongsTo
  {
    return $this->belongsTo(Ptk::class);
  }

  public function rombelAnggota(): HasMany
  {
    return $this->hasMany(RombelAnggota::class, 'rombel_id');
  }

  public function daftarSiswa()
  {
    return $this->belongsToMany(Siswa::class, 'tabel_rombel_anggota', 'rombel_id', 'siswa_id');
  }

  public function sekolah(): BelongsTo
  {
    return $this->belongsTo(Sekolah::class);
  }

  public function kurikulum(): BelongsTo
  {
    return $this->belongsTo(Kurikulum::class);
  }

  /** Model jadwal yang dipilih untuk rombel ini (boleh kosong). */
  public function jadwalPengaturan(): BelongsTo
  {
    return $this->belongsTo(JadwalPengaturan::class, 'jadwal_pengaturan_id');
  }

  protected static function booted()
  {
    static::addGlobalScope(new SekolahScope);
  }
}
