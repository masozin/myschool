<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #1: TP menjadi per TINGKAT (bukan hanya per fase).
 * Bank TP tetap dikelompokkan per fase (fase diturunkan dari tingkat),
 * tetapi setiap TP kini menunjuk tingkat tujuannya sehingga kisi
 * kelas 1 dan kelas 2 tidak lagi berbagi daftar yang sama.
 * Kolom nullable: TP lama tanpa tingkat berlaku untuk semua
 * tingkat dalam fasenya (keserasian mundur).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('rapor_tp', function (Blueprint $table) {
      $table->unsignedTinyInteger('tingkat')->nullable()->after('fase');
      $table->index(['mapel_master_id', 'tingkat', 'semester_ke'], 'rapor_tp_tingkat_idx');
    });
  }

  public function down(): void
  {
    Schema::table('rapor_tp', function (Blueprint $table) {
      $table->dropIndex('rapor_tp_tingkat_idx');
      $table->dropColumn('tingkat');
    });
  }
};
