<?php

use App\Models\RaporProfilDimensi;
use App\Models\RaporProfilSubdimensi;
use Illuminate\Database\Migrations\Migration;

/**
 * Isi referensi 8 Dimensi Profil Lulusan + 25 subdimensi
 * kokurikuler sebagai MIGRASI DATA (isi sama persis dengan
 * RaporProfilSeeder).
 *
 * Alasannya: Pembaruan Aplikasi di hosting hanya menjalankan
 * migrasi — seeder tidak pernah jalan di sana, sehingga tanpa
 * migrasi ini daftar dimensi/subdimensi di hosting akan kosong.
 * Idempoten (updateOrCreate berdasar nama), aman dijalankan
 * di basis data yang seedernya sudah pernah jalan.
 */
return new class extends Migration
{
  public function up(): void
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

    // Ejaan lama (seed awal dari contoh rapor) → ejaan resmi,
    // agar menjalankan ulang tidak menggandakan subdimensi.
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

  public function down(): void
  {
    // Data referensi resmi; tidak dihapus saat rollback.
  }
};
