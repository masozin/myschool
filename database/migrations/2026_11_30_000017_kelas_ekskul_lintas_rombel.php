<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan #14 (keputusan user 2026-11-30): ekskul TIDAK harus
 * per kelas/rombel. Kelas ekskul dibuat bebas (ekskul + pembina),
 * lalu anggotanya diisi lintas rombel seperti Kelompok Kokurikuler.
 * Kolom rombel_id dipertahankan nullable untuk data lama.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('rapor_kelas_ekskul', function (Blueprint $table) {
      $table->dropUnique('rapor_kelas_ekskul_unik');
      $table->dropForeign(['rombel_id']);
      $table->unsignedBigInteger('rombel_id')->nullable()->change();
      $table->foreign('rombel_id')->references('id')->on('tabel_rombel')->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('rapor_kelas_ekskul', function (Blueprint $table) {
      $table->dropForeign(['rombel_id']);
      $table->unsignedBigInteger('rombel_id')->nullable(false)->change();
      $table->foreign('rombel_id')->references('id')->on('tabel_rombel')->cascadeOnDelete();
      $table->unique(['rombel_id', 'ekskul_id', 'semester_id', 'nama'], 'rapor_kelas_ekskul_unik');
    });
  }
};
