<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #3 lanjutan — batas ketercapaian per target
 * capaian. Nilai sumatif siswa pada target itu dibandingkan ke
 * batas ini saat menyusun deskripsi rapor ("perlu penguatan" bila
 * di bawah batas). Boleh kosong: bila kosong dipakai KKTP mapel
 * dari Pengaturan Rapor seperti sebelumnya.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('rapor_target_capaian', function (Blueprint $table) {
      $table->decimal('batas', 5, 2)->nullable()->after('teks');
    });
  }

  public function down(): void
  {
    Schema::table('rapor_target_capaian', function (Blueprint $table) {
      $table->dropColumn('batas');
    });
  }
};
