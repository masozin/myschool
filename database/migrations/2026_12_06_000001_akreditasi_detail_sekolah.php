<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akreditasi pindah ke detail sekolah
 * (tabel_sekolah_detail) sebagai satu-satunya
 * sumber untuk kop dokumen — sebelumnya dibaca
 * dari profil Web Sekolah (tabel_web_sekolah).
 *
 * Nilai yang sudah terisi di profil Web Sekolah
 * disalin ke detail sekolah (semua semester) agar
 * tidak hilang; kolom di Web Sekolah dibiarkan
 * apa adanya untuk tampilan situs publik.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_sekolah_detail', function (Blueprint $table) {
      $table->string('akreditasi', 30)->nullable()->after('email');
    });

    if (Schema::hasTable('tabel_web_sekolah')) {
      DB::statement(
        "UPDATE tabel_sekolah_detail d
         JOIN tabel_web_sekolah w ON w.sekolah_id = d.sekolah_id
         SET d.akreditasi = w.akreditasi
         WHERE (d.akreditasi IS NULL OR d.akreditasi = '')
           AND w.akreditasi IS NOT NULL AND w.akreditasi <> ''"
      );
    }
  }

  public function down(): void
  {
    Schema::table('tabel_sekolah_detail', function (Blueprint $table) {
      $table->dropColumn('akreditasi');
    });
  }
};
