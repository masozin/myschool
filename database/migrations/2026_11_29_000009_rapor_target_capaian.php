<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #3 — model Target Capaian (meniru praktik eRapor
 * asli sekolah: formatif per TP tidak dipakai; penilaian berjalan
 * lewat sumatif per target capaian).
 *
 * - Tabel rapor_target_capaian: target per sekolah + mapel master +
 *   tingkat + semester_ke, disusun guru pengampu. Teks target adalah
 *   bahan deskripsi rapor (seperti ringkasan pada TP).
 * - rapor_nilai.target_id: nilai sumatif kini dapat menunjuk satu
 *   target capaian; baris sumatif lama tanpa target tetap sah
 *   (diperlakukan sebagai satu kolom "Sumatif" umum).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_target_capaian', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('mapel_master_id')->constrained('tabel_mapel_master')->cascadeOnDelete();
      $table->unsignedTinyInteger('tingkat');
      $table->unsignedTinyInteger('semester_ke');
      $table->string('kode', 20)->nullable();
      $table->text('teks');
      $table->unsignedInteger('urutan')->default(0);
      $table->timestamps();
      $table->index(['sekolah_id', 'mapel_master_id', 'tingkat', 'semester_ke'], 'rapor_target_idx');
    });

    Schema::table('rapor_nilai', function (Blueprint $table) {
      $table->foreignId('target_id')->nullable()->after('tp_id')
        ->constrained('rapor_target_capaian')->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('rapor_nilai', function (Blueprint $table) {
      $table->dropForeign(['target_id']);
      $table->dropColumn('target_id');
    });
    Schema::dropIfExists('rapor_target_capaian');
  }
};
