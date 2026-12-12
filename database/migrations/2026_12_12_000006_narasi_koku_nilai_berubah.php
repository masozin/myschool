<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda nilai kokurikuler berubah sesudah deskripsi manual
 * disunting (keputusan pemilik 2026-12-12): deskripsi manual/AI
 * tidak disusun ulang saat nilai diubah, jadi lencana
 * 'Nilai Berubah' memberi tahu koordinator bahwa deskripsinya
 * belum mengikuti nilai terbaru. Penanda hilang sesudah
 * deskripsi diedit, hasil AI diterapkan, reset, atau Generate
 * Otomatis dari Nilai.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_kokurikuler_narasi')
      && !Schema::hasColumn('rapor_kokurikuler_narasi', 'nilai_berubah')) {
      Schema::table('rapor_kokurikuler_narasi', function (Blueprint $table) {
        $table->boolean('nilai_berubah')->default(false);
      });
    }
  }

  public function down(): void
  {
    if (Schema::hasTable('rapor_kokurikuler_narasi')
      && Schema::hasColumn('rapor_kokurikuler_narasi', 'nilai_berubah')) {
      Schema::table('rapor_kokurikuler_narasi', function (Blueprint $table) {
        $table->dropColumn('nilai_berubah');
      });
    }
  }
};
