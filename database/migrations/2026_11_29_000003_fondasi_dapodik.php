<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi sinkronisasi Dapodik (Fase Fondasi, 2026-11-29).
 *
 * Menambah kolom penampung identitas Dapodik pada entitas yang
 * nantinya disinkronkan lewat WebService Dapodik:
 *  - dapodik_id (varchar 36, GUID Dapodik) di tabel_siswa
 *    (peserta_didik_id), tabel_rombel (rombongan_belajar_id),
 *    tabel_rombel_anggota (anggota_rombel_id), tabel_ptk (ptk_id),
 *    dan tabel_pengampu (pembelajaran_id).
 *  - kode_dapodik (integer, mata_pelajaran_id nasional) di
 *    tabel_mapel_master.
 *
 * Semua kolom NULLABLE dan hanya diindeks (bukan unik): satu
 * database MySchool menampung banyak sekolah, dan baris lama /
 * baris buatan lokal memang tidak punya identitas Dapodik.
 * Kolom ini TIDAK mengubah perilaku aplikasi sama sekali —
 * hanya menyiapkan rumah bagi sinkronisasi berikutnya
 * (impor Excel mencocokkan via NISN/NIK, agen WebService yang
 * akan mengisi GUID ini, push nilai yang membutuhkannya).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_siswa', function (Blueprint $table) {
      $table->string('dapodik_id', 36)->nullable()->index()->after('id');
    });

    Schema::table('tabel_rombel', function (Blueprint $table) {
      $table->string('dapodik_id', 36)->nullable()->index()->after('id');
    });

    Schema::table('tabel_rombel_anggota', function (Blueprint $table) {
      $table->string('dapodik_id', 36)->nullable()->index()->after('id');
    });

    Schema::table('tabel_ptk', function (Blueprint $table) {
      $table->string('dapodik_id', 36)->nullable()->index()->after('id');
    });

    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->string('dapodik_id', 36)->nullable()->index()->after('id');
    });

    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->unsignedInteger('kode_dapodik')->nullable()->index()->after('kode');
    });
  }

  public function down(): void
  {
    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->dropColumn('kode_dapodik');
    });

    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->dropColumn('dapodik_id');
    });

    Schema::table('tabel_ptk', function (Blueprint $table) {
      $table->dropColumn('dapodik_id');
    });

    Schema::table('tabel_rombel_anggota', function (Blueprint $table) {
      $table->dropColumn('dapodik_id');
    });

    Schema::table('tabel_rombel', function (Blueprint $table) {
      $table->dropColumn('dapodik_id');
    });

    Schema::table('tabel_siswa', function (Blueprint $table) {
      $table->dropColumn('dapodik_id');
    });
  }
};
