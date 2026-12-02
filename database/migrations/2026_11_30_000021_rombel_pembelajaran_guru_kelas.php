<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERAPOR Fase 2 — jembatan pembelajaran "Guru Kelas" Dapodik.
 *
 * Di Dapodik SD, mapel yang diampu wali kelas TIDAK punya
 * pembelajaran sendiri — semuanya terangkum dalam satu
 * pembelajaran Guru Kelas SD/MI/SLB (kode 400200000) per rombel.
 * Sinkron menyimpan GUID pembelajaran itu + GUID gurunya di
 * rombel, supaya kirim nilai mapel-mapel wali kelas (Bahasa
 * Indonesia, Matematika, dst.) memakai pembelajaran_id tersebut.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_rombel', function (Blueprint $table) {
      $table->string('gk_pembelajaran_id', 36)->nullable()->after('dapodik_id');
      $table->string('gk_ptk_id', 36)->nullable()->after('gk_pembelajaran_id');
    });
  }

  public function down(): void
  {
    Schema::table('tabel_rombel', function (Blueprint $table) {
      $table->dropColumn(['gk_pembelajaran_id', 'gk_ptk_id']);
    });
  }
};
