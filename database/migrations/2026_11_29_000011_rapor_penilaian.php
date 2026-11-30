<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #4 — Penilaian sebagai entitas sendiri
 * (meniru tabel_sumatif_pas eRapor asli yang punya target,
 * batas/status capaian, dan bobotsum per penilaian).
 *
 * - rapor_penilaian: satu baris = satu kali penilaian sumatif
 *   pada satu pengampu: menunjuk target capaian (teksnya
 *   disnapshot di target_teks), punya batas ketercapaian dan
 *   bobot sendiri. Batas TIDAK lagi di target capaian.
 * - rapor_nilai.penilaian_id: nilai sumatif kini menunjuk
 *   penilaian; baris lama (penilaian_id kosong) tetap sah dan
 *   diperlakukan sebagai komponen berbobot 1.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_penilaian', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('pengampu_id')->constrained('tabel_pengampu')->cascadeOnDelete();
      $table->foreignId('target_id')->nullable()->constrained('rapor_target_capaian')->nullOnDelete();
      $table->text('target_teks');
      $table->decimal('batas', 5, 2)->nullable();
      $table->decimal('bobot', 6, 2)->default(1);
      $table->unsignedInteger('urutan')->default(0);
      $table->timestamps();
      $table->index(['pengampu_id'], 'rapor_penilaian_idx');
    });

    Schema::table('rapor_nilai', function (Blueprint $table) {
      $table->foreignId('penilaian_id')->nullable()->after('target_id')
        ->constrained('rapor_penilaian')->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('rapor_nilai', function (Blueprint $table) {
      $table->dropForeign(['penilaian_id']);
      $table->dropColumn('penilaian_id');
    });
    Schema::dropIfExists('rapor_penilaian');
  }
};
