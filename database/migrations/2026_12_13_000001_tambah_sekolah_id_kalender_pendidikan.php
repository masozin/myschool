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
 *
 * Aman dijalankan ulang: kolom/indeks yang sudah ada (mis.
 * salinan database hosting yang migrasinya belum tercatat)
 * tidak ditambahkan lagi.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('kalender_pendidikan')) {
      return;
    }

    if (!Schema::hasColumn('kalender_pendidikan', 'sekolah_id')) {
      Schema::table('kalender_pendidikan', function (Blueprint $table) {
        $table->foreignId('sekolah_id')
          ->nullable()
          ->constrained('tabel_sekolah')
          ->nullOnDelete();
      });
    }

    $indeks = collect(Schema::getIndexes('kalender_pendidikan'))->pluck('name');
    if (!$indeks->contains('kalender_pendidikan_sekolah_id_tanggal_mulai_index')) {
      Schema::table('kalender_pendidikan', function (Blueprint $table) {
        $table->index(['sekolah_id', 'tanggal_mulai']);
      });
    }
  }

  public function down(): void
  {
    if (!Schema::hasTable('kalender_pendidikan')
      || !Schema::hasColumn('kalender_pendidikan', 'sekolah_id')) {
      return;
    }

    $indeks = collect(Schema::getIndexes('kalender_pendidikan'))->pluck('name');
    if ($indeks->contains('kalender_pendidikan_sekolah_id_tanggal_mulai_index')) {
      Schema::table('kalender_pendidikan', function (Blueprint $table) {
        $table->dropIndex(['sekolah_id', 'tanggal_mulai']);
      });
    }

    Schema::table('kalender_pendidikan', function (Blueprint $table) {
      $table->dropConstrainedForeignId('sekolah_id');
    });
  }
};
