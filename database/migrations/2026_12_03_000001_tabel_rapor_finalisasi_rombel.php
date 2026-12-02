<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda finalisasi Rapor Kelas per rombel + semester.
 *
 * Finalisasi wali kelas dan Kirim guru pengampu sama-sama
 * mengunci baris nilai rapor menjadi FINAL, jadi status baris
 * saja tidak dapat membedakan keduanya. Tabel ini mencatat
 * rombel yang SUDAH difinalisasi wali kelas: selama belum ada
 * barisnya, guru masih boleh membatalkan kirimnya sendiri;
 * sesudah ada, pembukaan kunci hanya lewat Buka Kunci
 * admin/operator (yang sekaligus menghapus penanda ini).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_finalisasi_rombel', function (Blueprint $table) {
      $table->id();
      $table->unsignedBigInteger('rombel_id')->index();
      $table->unsignedBigInteger('semester_id')->index();
      $table->unsignedBigInteger('difinalkan_oleh')->nullable();
      $table->timestamp('difinalkan_pada')->nullable();
      $table->timestamps();
      $table->unique(['rombel_id', 'semester_id']);
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_finalisasi_rombel');
  }
};
