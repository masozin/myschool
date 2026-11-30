<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Kokurikuler ala eRapor (Perbaikan #11): operator hanya
 * mengatur KELOMPOK + anggota + koordinator; tema, kegiatan,
 * target dimensi, nilai (Berkembang/Cakap/Mahir), dan deskripsi
 * diisi KOORDINATOR. Deskripsi final tetap ditulis ke tabel
 * rapor_kokurikuler_narasi yang sudah dipakai cetak rapor.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_koku_tema', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->string('nama', 200);
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->timestamps();
    });

    Schema::create('rapor_koku_kelompok', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->string('nama', 150);
      $table->foreignId('koordinator_ptk_id')->nullable()->constrained('tabel_ptk')->nullOnDelete();
      $table->timestamps();
    });

    Schema::create('rapor_koku_kelompok_anggota', function (Blueprint $table) {
      $table->id();
      $table->foreignId('kelompok_id')->constrained('rapor_koku_kelompok')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->timestamps();
      $table->unique(['kelompok_id', 'anggota_rombel_id'], 'rapor_koku_kelompok_anggota_unik');
    });

    Schema::create('rapor_koku_kegiatan', function (Blueprint $table) {
      $table->id();
      $table->foreignId('kelompok_id')->constrained('rapor_koku_kelompok')->cascadeOnDelete();
      $table->foreignId('tema_id')->nullable()->constrained('rapor_koku_tema')->nullOnDelete();
      $table->string('nama', 250);
      $table->text('tujuan')->nullable();
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->timestamps();
    });

    Schema::create('rapor_koku_kegiatan_target', function (Blueprint $table) {
      $table->id();
      $table->foreignId('kegiatan_id')->constrained('rapor_koku_kegiatan')->cascadeOnDelete();
      $table->foreignId('subdimensi_id')->constrained('rapor_profil_subdimensi')->cascadeOnDelete();
      $table->timestamps();
      $table->unique(['kegiatan_id', 'subdimensi_id'], 'rapor_koku_kegiatan_target_unik');
    });

    Schema::create('rapor_koku_nilai', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('kegiatan_id')->constrained('rapor_koku_kegiatan')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('subdimensi_id')->constrained('rapor_profil_subdimensi')->cascadeOnDelete();
      $table->string('predikat', 20); // Berkembang | Cakap | Mahir
      $table->timestamps();
      $table->unique(['kegiatan_id', 'anggota_rombel_id', 'subdimensi_id'], 'rapor_koku_nilai_unik');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_koku_nilai');
    Schema::dropIfExists('rapor_koku_kegiatan_target');
    Schema::dropIfExists('rapor_koku_kegiatan');
    Schema::dropIfExists('rapor_koku_kelompok_anggota');
    Schema::dropIfExists('rapor_koku_kelompok');
    Schema::dropIfExists('rapor_koku_tema');
  }
};
