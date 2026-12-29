<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calon lokasi berkas database ARKAS dari Admin untuk
 * aplikasi desktop Sinkron MySchool.
 *
 * Operator umumnya tidak tahu berkas database ARKAS ada di
 * mana, jadi Admin menentukan calon lokasinya sekali di
 * MySchool. Aplikasi mengambil daftar ini sesudah operator
 * login dan mencari berkasnya sendiri di PC operator.
 *
 * Aman dijalankan ulang: tabel hanya dibuat bila belum ada.
 * Tidak ada kunci unik baru.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('sinkron_arkas_lokasi')) {
      Schema::create('sinkron_arkas_lokasi', function (Blueprint $table) {
        $table->id();
        $table->json('lokasi')->nullable();
        $table->foreignId('diubah_oleh')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->timestamps();
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('sinkron_arkas_lokasi');
  }
};
