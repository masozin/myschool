<?php

namespace Database\Seeders;

use App\Models\RaporProfilDimensi;
use App\Models\RaporProfilSubdimensi;
use Illuminate\Database\Seeder;

/**
 * Referensi 8 Dimensi Profil Lulusan (format kokurikuler 2025).
 *
 * Daftar dimensi resmi; subdimensi yang sudah pasti dari contoh
 * rapor SDN 01 Toto Rejo (Keimanan & Kemandirian). Subdimensi
 * dimensi lain ditambahkan Admin lewat halaman Pengaturan Rapor
 * mengikuti panduan sekolah — daftar ini DATA, bukan kode, agar
 * koreksi tidak membutuhkan perubahan program.
 *
 * Jalankan: php artisan db:seed --class=RaporProfilSeeder
 */
class RaporProfilSeeder extends Seeder
{
  public function run(): void
  {
    $dimensi = [
      'Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa' => [
        'Hubungan dengan Tuhan Yang Maha Esa',
        'Hubungan dengan sesama manusia',
        'Hubungan dengan lingkungan alam',
      ],
      'Kewargaan' => [],
      'Penalaran Kritis' => [],
      'Kreativitas' => [],
      'Kolaborasi' => [],
      'Kemandirian' => [
        'Bertanggung jawab',
        'Kepemimpinan',
        'Pengembangan diri',
      ],
      'Kesehatan' => [],
      'Komunikasi' => [],
    ];

    $urut = 0;
    foreach ($dimensi as $nama => $subs) {
      $urut++;
      $d = RaporProfilDimensi::updateOrCreate(
        ['nama' => $nama],
        ['urutan' => $urut]
      );
      $u = 0;
      foreach ($subs as $sub) {
        $u++;
        RaporProfilSubdimensi::updateOrCreate(
          ['dimensi_id' => $d->id, 'nama' => $sub],
          ['urutan' => $u]
        );
      }
    }
  }
}
