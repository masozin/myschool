<?php

namespace Database\Seeders;

use App\Models\RaporProfilDimensi;
use App\Models\RaporProfilSubdimensi;
use Illuminate\Database\Seeder;

/**
 * Referensi 8 Dimensi Profil Lulusan (format kokurikuler 2025).
 *
 * Daftar dimensi + 25 subdimensi resmi sesuai referensi aplikasi
 * eRapor (tabel projec_dpl_subdimensi, diverifikasi dari basis
 * data sekolah 2026-11-29). Daftar ini DATA, bukan kode: koreksi
 * tetap dapat dilakukan Admin lewat halaman Pengaturan Rapor.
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
        'Hubungan dengan Lingkungan Alam',
      ],
      'Kewargaan' => [
        'Kewargaan Lokal',
        'Kewargaan Nasional',
        'Kewargaan Global',
      ],
      'Penalaran Kritis' => [
        'Penyampaian Argumentasi',
        'Pengambilan Keputusan',
        'Penyelesaian Masalah',
      ],
      'Kreativitas' => [
        'Gagasan baru',
        'Fleksibilitas berpikir',
        'Karya',
      ],
      'Kolaborasi' => [
        'Peduli',
        'Berbagi',
        'Kerja sama',
      ],
      'Kemandirian' => [
        'Bertanggung Jawab',
        'Kepemimpinan',
        'Pengembangan Diri',
      ],
      'Kesehatan' => [
        'Hidup bersih dan sehat',
        'Kebugaran, kesehatan fisik, dan kesehatan mental',
        'Kesehatan Lingkungan',
      ],
      'Komunikasi' => [
        'Menyimak',
        'Berbicara',
        'Membaca',
        'Menulis',
      ],
    ];

    // Ejaan lama (seed Fase 1A dari contoh rapor) → ejaan resmi,
    // agar menjalankan ulang seeder tidak menggandakan subdimensi.
    $ejaanLama = [
      'Bertanggung jawab' => 'Bertanggung Jawab',
      'Pengembangan diri' => 'Pengembangan Diri',
      'Hubungan dengan lingkungan alam' => 'Hubungan dengan Lingkungan Alam',
    ];

    $urut = 0;
    foreach ($dimensi as $nama => $subs) {
      $urut++;
      $d = RaporProfilDimensi::updateOrCreate(
        ['nama' => $nama],
        ['urutan' => $urut]
      );
      foreach ($ejaanLama as $lama => $baru) {
        RaporProfilSubdimensi::where('dimensi_id', $d->id)
          ->where('nama', $lama)->update(['nama' => $baru]);
      }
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
