<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda capaian MANUAL guru per sel kisi sumatif (perintah
 * pemilik 2026-12-10, meniru centang T/R eRapor resmi dengan
 * pola MySchool): pada halaman Input Nilai Sumatif, di bawah
 * isian nilai tiap penilaian ada dropdown kecil "Tercapai" /
 * "Perlu Peningkatan" yang bawaannya dihitung dari nilai
 * terhadap batas ketercapaian penilaian itu. Bawaan TIDAK
 * disimpan — tabel ini hanya menyimpan sel yang benar-benar
 * diubah guru (tanda manual). Saat deskripsi disusun, TP yang
 * ditandai manual selalu masuk kalimat capaian (tercapai →
 * capaian tertinggi, peningkatan → perlu penguatan); TP yang
 * tidak ditandai mengikuti pilihan otomatis dari selisih
 * nilai terhadap batas seperti sebelumnya. Menghapus baris
 * (reset per sel / reset semua) mengembalikan sel ke otomatis.
 *
 * Aman dijalankan ulang: tabel yang sudah ada (salinan
 * database hosting yang migrasinya belum tercatat) tidak
 * dibuat ulang, kolom yang kurang ditambahkan.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('rapor_tanda_capaian')) {
      Schema::create('rapor_tanda_capaian', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('sekolah_id')->index();
        $table->unsignedBigInteger('semester_id')->index();
        $table->unsignedBigInteger('pengampu_id')->index();
        $table->unsignedBigInteger('anggota_rombel_id')->index();
        $table->unsignedBigInteger('siswa_id')->index();
        $table->unsignedBigInteger('penilaian_id')->index();
        $table->string('tanda', 20);
        $table->timestamps();
        $table->unique(['pengampu_id', 'anggota_rombel_id', 'penilaian_id'], 'rapor_tanda_capaian_unik');
      });

      return;
    }

    Schema::table('rapor_tanda_capaian', function (Blueprint $table) {
      foreach (['sekolah_id', 'semester_id', 'pengampu_id', 'anggota_rombel_id', 'siswa_id', 'penilaian_id'] as $kolom) {
        if (!Schema::hasColumn('rapor_tanda_capaian', $kolom)) {
          $table->unsignedBigInteger($kolom)->index();
        }
      }
      if (!Schema::hasColumn('rapor_tanda_capaian', 'tanda')) {
        $table->string('tanda', 20);
      }
      if (!Schema::hasColumn('rapor_tanda_capaian', 'created_at')) {
        $table->timestamps();
      }
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_tanda_capaian');
  }
};
