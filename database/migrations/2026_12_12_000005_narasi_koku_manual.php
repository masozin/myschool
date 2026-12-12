<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda deskripsi kokurikuler suntingan manual (keputusan
 * pemilik 2026-12-12, pola sama dengan deskripsi capaian):
 * deskripsi tersusun otomatis setiap nilai disimpan, tetapi
 * narasi yang disunting koordinator tidak ditimpa susunan
 * otomatis. Tombol Generate mengembalikan ke otomatis.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_kokurikuler_narasi')
      && !Schema::hasColumn('rapor_kokurikuler_narasi', 'manual')) {
      Schema::table('rapor_kokurikuler_narasi', function (Blueprint $table) {
        $table->boolean('manual')->default(false);
      });
    }
  }

  public function down(): void
  {
    if (Schema::hasTable('rapor_kokurikuler_narasi')
      && Schema::hasColumn('rapor_kokurikuler_narasi', 'manual')) {
      Schema::table('rapor_kokurikuler_narasi', function (Blueprint $table) {
        $table->dropColumn('manual');
      });
    }
  }
};
