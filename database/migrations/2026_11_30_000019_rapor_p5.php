<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERAPOR Fase 1F — Lembar P5 (Projek Penguatan Profil Pelajar
 * Pancasila) untuk semester lama hasil migrasi dari eRapor.
 *
 * Struktur meniru data projek eRapor: projek per fase, peserta
 * (siswa × projek, membawa Catatan Proses), dan nilai capaian
 * per peserta (dimensi/elemen/subelemen/capaian + tingkat
 * 1–4: Mulai/Sedang/Berkembang Sesuai Harapan/Sangat Berkembang).
 * Semua teks disimpan sebagai potret (snapshot) dari eRapor
 * supaya lembar P5 dapat dicetak ulang persis aslinya.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_p5_projek', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->string('nama');
      $table->text('deskripsi')->nullable();
      $table->string('fase', 2);
      $table->timestamps();
      $table->unique(['sekolah_id', 'semester_id', 'nama', 'fase'], 'rapor_p5_projek_unik');
    });

    Schema::create('rapor_p5_peserta', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('projek_id')->constrained('rapor_p5_projek')->cascadeOnDelete();
      $table->text('catatan')->nullable();
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'projek_id'], 'rapor_p5_peserta_unik');
    });

    Schema::create('rapor_p5_nilai', function (Blueprint $table) {
      $table->id();
      $table->foreignId('peserta_id')->constrained('rapor_p5_peserta')->cascadeOnDelete();
      $table->string('dimensi');
      $table->string('elemen')->nullable();
      $table->string('subelemen');
      $table->text('capaian');
      $table->unsignedTinyInteger('tingkat');
      $table->unsignedInteger('urutan')->default(0);
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_p5_nilai');
    Schema::dropIfExists('rapor_p5_peserta');
    Schema::dropIfExists('rapor_p5_projek');
  }
};
