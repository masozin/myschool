<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan #7 eRapor: deskripsi capaian dipecah seperti di
 * eRapor menjadi Deskripsi Capaian Tertinggi dan Deskripsi
 * Capaian Terendah. Kolom deskripsi lama dipertahankan sebagai
 * teks gabungan keduanya (dipakai cetak rapor, pratinjau, leger).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      $table->text('deskripsi_tertinggi')->nullable()->after('deskripsi');
      $table->text('deskripsi_terendah')->nullable()->after('deskripsi_tertinggi');
    });
  }

  public function down(): void
  {
    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      $table->dropColumn(['deskripsi_tertinggi', 'deskripsi_terendah']);
    });
  }
};
