<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perangkat Pembelajaran tahap 1 (ATP, Prota, Prosem,
 * rincian minggu efektif).
 *
 * TP tidak dibuatkan tabel baru: TP ATP adalah baris yang
 * sama dengan bank target capaian rapor
 * (rapor_target_capaian per sekolah + mapel master +
 * tingkat + semester_ke), supaya TP yang disusun guru di
 * ATP langsung menjadi TP di Input Nilai Rapor. Migrasi
 * ini hanya menambah kolom perangkat pada tabel itu:
 *
 * - capaian_pembelajaran_id: CP resmi asal TP ini (boleh
 *   kosong untuk TP lama / muatan lokal tanpa CP pusat).
 * - elemen: elemen CP asal TP, disalin agar tetap terbaca
 *   walau hubungan CP kosong.
 * - alokasi_jam: alokasi jam pelajaran TP ini (Prota).
 * - prosem_minggu: Senin minggu TP ini dijadwalkan pada
 *   Prosem semesternya (kosong = belum terjadwal).
 *
 * Tabel perangkat_minggu_tidak_efektif menyimpan tanda
 * manual guru/operator bahwa satu minggu tidak efektif
 * beserta alasannya, untuk minggu yang kaldiknya belum
 * lengkap. Minggu efektif selebihnya dihitung dari
 * kaldik dan jadwal, tidak disimpan.
 *
 * Aman dijalankan ulang dari keadaan sebagian: kolom dan
 * tabel yang sudah ada dilewati. Kunci unik minggu manual
 * (sekolah 8 + tahun pelajaran 9 huruf x 4 + semester 1
 * + tanggal 3 = 48 byte) jauh di bawah batas MySQL.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_target_capaian')) {
      if (!Schema::hasColumn('rapor_target_capaian', 'capaian_pembelajaran_id')) {
        Schema::table('rapor_target_capaian', function (Blueprint $table) {
          $table->unsignedBigInteger('capaian_pembelajaran_id')->nullable();
        });
      }
      if (!Schema::hasColumn('rapor_target_capaian', 'elemen')) {
        Schema::table('rapor_target_capaian', function (Blueprint $table) {
          $table->string('elemen', 120)->nullable();
        });
      }
      if (!Schema::hasColumn('rapor_target_capaian', 'alokasi_jam')) {
        Schema::table('rapor_target_capaian', function (Blueprint $table) {
          $table->unsignedSmallInteger('alokasi_jam')->default(0);
        });
      }
      if (!Schema::hasColumn('rapor_target_capaian', 'prosem_minggu')) {
        Schema::table('rapor_target_capaian', function (Blueprint $table) {
          $table->date('prosem_minggu')->nullable();
        });
      }
    }

    if (!Schema::hasTable('perangkat_minggu_tidak_efektif')) {
      Schema::create('perangkat_minggu_tidak_efektif', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->string('tahun_pelajaran', 9);
        $table->unsignedTinyInteger('semester_ke');
        $table->date('tanggal_mulai');
        $table->string('alasan');
        $table->unsignedBigInteger('dibuat_oleh')->nullable();
        $table->timestamps();
        $table->unique(
          ['sekolah_id', 'tahun_pelajaran', 'semester_ke', 'tanggal_mulai'],
          'perangkat_minggu_unik'
        );
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('perangkat_minggu_tidak_efektif');

    if (Schema::hasTable('rapor_target_capaian')) {
      foreach (['prosem_minggu', 'alokasi_jam', 'elemen', 'capaian_pembelajaran_id'] as $kolom) {
        if (Schema::hasColumn('rapor_target_capaian', $kolom)) {
          Schema::table('rapor_target_capaian', function (Blueprint $table) use ($kolom) {
            $table->dropColumn($kolom);
          });
        }
      }
    }
  }
};
