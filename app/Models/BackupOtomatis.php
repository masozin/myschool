<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pengaturan backup otomatis ke Google Drive — satu baris
 * konfigurasi untuk seluruh aplikasi. Kolom rahasia memakai
 * cast 'encrypted' (kunci APP_KEY), jadi isi tabel saja tidak
 * cukup untuk memakai token/kata sandinya.
 */
class BackupOtomatis extends Model
{
  protected $table = 'backup_otomatis';

  protected $fillable = [
    'aktif', 'frekuensi', 'hari', 'jam', 'jenis', 'retensi',
    'kata_sandi', 'google_client_id', 'google_client_secret',
    'google_refresh_token', 'google_email', 'google_folder_id',
    'terakhir_jalan_at', 'terakhir_sukses_at', 'terakhir_status',
    'terakhir_pesan',
  ];

  protected $casts = [
    'aktif' => 'boolean',
    'hari' => 'integer',
    'retensi' => 'integer',
    'kata_sandi' => 'encrypted',
    'google_client_secret' => 'encrypted',
    'google_refresh_token' => 'encrypted',
    'terakhir_jalan_at' => 'datetime',
    'terakhir_sukses_at' => 'datetime',
  ];

  /** Baris konfigurasi tunggal; dibuat bila belum ada. */
  public static function ambil(): self
  {
    return static::firstOrCreate([], [
      'aktif' => false,
      'frekuensi' => 'harian',
      'jam' => '23:00',
      'jenis' => 'database',
      'retensi' => 7,
    ]);
  }

  public function terhubungDrive(): bool
  {
    return !empty($this->google_client_id)
      && !empty($this->google_client_secret)
      && !empty($this->google_refresh_token);
  }
}
