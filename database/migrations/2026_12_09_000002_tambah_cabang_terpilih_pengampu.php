<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cabang seni TERPILIH pada pengampu induk (perintah pemilik
 * 2026-12-09): sesudah guru memilih cabang seni pertama kali
 * lewat modal pintu masuk, tombol Isi Nilai pada baris induk
 * langsung menuju pengampu cabang itu — modal tidak muncul
 * lagi. Kolom ini penunjuk UI murni untuk mengingat pilihan
 * terakhir guru; ia tidak mengubah nama cetak, leger, maupun
 * kirim Dapodik (itu urusan cabang_master_id pada jalur
 * warisan). Mengganti pilihan dilakukan lewat tombol Ganti
 * di samping tombol Isi.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->foreignId('cabang_terpilih_id')
        ->nullable()
        ->after('cabang_master_id')
        ->constrained('tabel_mapel_master')
        ->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->dropConstrainedForeignId('cabang_terpilih_id');
    });
  }
};
