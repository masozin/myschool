<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom fitur yang diinginkan pengguna pada umpan balik:
 * jawaban pertanyaan "Fitur apa yang ingin Bapak/Ibu ada
 * di aplikasi ini?" pada modal umpan balik. Boleh kosong.
 * Aman dijalankan ulang: tabel/kolom yang sudah ada
 * dilewati, kolom yang kurang ditambah.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('umpan_balik')) {
      return;
    }

    if (!Schema::hasColumn('umpan_balik', 'fitur_diinginkan')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->text('fitur_diinginkan')->nullable();
      });
    }
  }

  public function down(): void
  {
    if (!Schema::hasTable('umpan_balik')) {
      return;
    }

    if (Schema::hasColumn('umpan_balik', 'fitur_diinginkan')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->dropColumn('fitur_diinginkan');
      });
    }
  }
};
