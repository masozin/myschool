<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom penanda `dipakai` di tabel_mapel_dapodik_ref (Fase 2b lanjutan).
 *
 * getMataPelajaran Dapodik mengembalikan seluruh katalog nasional
 * (5.544 mapel di sekolah user) - terlalu banyak untuk ditampilkan
 * semua di halaman pemetaan. Agen/sinkron menandai mapel yang
 * benar-benar muncul di pembelajaran semester berjalan, dan halaman
 * pemetaan menampilkan yang terpakai lebih dulu.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_mapel_dapodik_ref', function (Blueprint $table) {
      $table->boolean('dipakai')->default(false)->index()->after('nama');
    });
  }

  public function down(): void
  {
    Schema::table('tabel_mapel_dapodik_ref', function (Blueprint $table) {
      $table->dropColumn('dipakai');
    });
  }
};
