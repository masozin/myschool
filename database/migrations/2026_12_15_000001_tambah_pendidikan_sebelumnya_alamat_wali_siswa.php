<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom halaman Identitas Peserta Didik rapor yang belum
 * ada: pendidikan_sebelumnya (mis. TK, RA, PAUD) dan
 * alamat_wali pada tabel_siswa. Aman dijalankan ulang:
 * kolom yang sudah ada dilewati.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasColumn('tabel_siswa', 'pendidikan_sebelumnya')) {
      Schema::table('tabel_siswa', function (Blueprint $table) {
        $table->string('pendidikan_sebelumnya', 100)->nullable()->after('agama');
      });
    }

    if (!Schema::hasColumn('tabel_siswa', 'alamat_wali')) {
      Schema::table('tabel_siswa', function (Blueprint $table) {
        $table->text('alamat_wali')->nullable()->after('pekerjaan_wali');
      });
    }
  }

  public function down(): void
  {
    foreach (['pendidikan_sebelumnya', 'alamat_wali'] as $kolom) {
      if (Schema::hasColumn('tabel_siswa', $kolom)) {
        Schema::table('tabel_siswa', function (Blueprint $table) use ($kolom) {
          $table->dropColumn($kolom);
        });
      }
    }
  }
};
