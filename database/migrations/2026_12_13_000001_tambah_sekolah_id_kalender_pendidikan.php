<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda Kalender Pendidikan per sekolah (keputusan pemilik
 * 2026-12-13): Operator Sekolah mengisi agenda sekolahnya
 * sendiri, agenda umum semua sekolah tetap urusan Admin.
 * sekolah_id kosong (NULL) = agenda umum yang berlaku untuk
 * semua sekolah — seluruh data lama tetap umum. Terisi =
 * agenda khusus sekolah itu saja (mis. libur khusus sekolah
 * tidak meliburkan sekolah lain).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('kalender_pendidikan', function (Blueprint $table) {
      $table->foreignId('sekolah_id')
        ->nullable()
        ->constrained('tabel_sekolah')
        ->nullOnDelete();
      $table->index(['sekolah_id', 'tanggal_mulai']);
    });
  }

  public function down(): void
  {
    Schema::table('kalender_pendidikan', function (Blueprint $table) {
      $table->dropIndex(['sekolah_id', 'tanggal_mulai']);
      $table->dropConstrainedForeignId('sekolah_id');
    });
  }
};
