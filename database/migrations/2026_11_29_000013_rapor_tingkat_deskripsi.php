<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan Rapor #6 — tingkat deskripsi capaian per siswa:
 * sangat_baik / baik / cukup / kurang. Tingkat dipilih OTOMATIS
 * dari ketercapaian batas penilaian (dan ambang sangat baik),
 * guru dapat memilih manual lewat radio di halaman Deskripsi,
 * dan dapat me-reset kembali ke otomatis. Kolom deskripsi_manual
 * menandai pilihan manual agar tidak ditimpa hitung ulang.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      $table->enum('tingkat_deskripsi', ['sangat_baik', 'baik', 'cukup', 'kurang'])
        ->nullable()->after('deskripsi');
      $table->boolean('deskripsi_manual')->default(false)->after('tingkat_deskripsi');
    });
  }

  public function down(): void
  {
    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      $table->dropColumn(['tingkat_deskripsi', 'deskripsi_manual']);
    });
  }
};
