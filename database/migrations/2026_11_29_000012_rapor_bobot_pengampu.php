<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #5 — bobot antara nilai sumatif dan nilai
 * sumatif akhir, diatur per pengampu dari halaman pratinjau
 * (tombol Atur Bobot). Nilai rapor = rata-rata tertimbang
 * keduanya. Bawaan 1 : 1 (setara).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_pengaturan_pengampu', function (Blueprint $table) {
      $table->id();
      $table->foreignId('pengampu_id')->unique()->constrained('tabel_pengampu')->cascadeOnDelete();
      $table->decimal('bobot_sumatif', 6, 2)->default(1);
      $table->decimal('bobot_sumatif_akhir', 6, 2)->default(1);
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_pengaturan_pengampu');
  }
};
