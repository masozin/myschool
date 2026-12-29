<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Calon lokasi berkas database ARKAS yang ditentukan Admin.
 *
 * Satu baris global berisi daftar jalur, satu calon per baris
 * di halaman Admin. Lokasi bukan rahasia dan boleh tampil di
 * halaman Admin. Aplikasi desktop mengambil daftar ini
 * sesudah operator login, mengembangkan penanda seperti
 * %APPDATA% di PC operator, lalu memakai calon pertama yang
 * berkasnya ditemukan. Pilihan berkas manual di aplikasi
 * tetap menjadi cadangan.
 */
class SinkronArkasLokasi extends Model
{
  protected $table = 'sinkron_arkas_lokasi';

  protected $fillable = [
    'lokasi',
    'diubah_oleh',
  ];

  protected $casts = [
    'lokasi' => 'array',
  ];

  public function pengubah(): BelongsTo
  {
    return $this->belongsTo(User::class, 'diubah_oleh');
  }

  /** Baris lokasi yang berlaku, atau null bila belum diisi Admin. */
  public static function berlaku(): ?self
  {
    return static::query()->orderBy('id')->first();
  }

  /** Daftar calon lokasi bersih, urutan sama dengan isian Admin. */
  public static function daftar(): array
  {
    $baris = static::berlaku();
    $daftar = is_array($baris?->lokasi) ? $baris->lokasi : [];

    return static::bersihkan($daftar);
  }

  /**
   * Rapikan daftar calon: buang baris kosong dan duplikat.
   * Jalur Windows tidak peka huruf besar-kecil, jadi duplikat
   * dibandingkan tanpa membedakan huruf; bentuk pertama yang
   * dipertahankan.
   */
  public static function bersihkan(array $daftar): array
  {
    $hasil = [];
    $terlihat = [];

    foreach ($daftar as $lokasi) {
      $lokasi = trim((string) $lokasi);
      if ($lokasi === '') {
        continue;
      }
      $kunci = mb_strtolower($lokasi);
      if (isset($terlihat[$kunci])) {
        continue;
      }
      $terlihat[$kunci] = true;
      $hasil[] = $lokasi;
    }

    return $hasil;
  }
}
