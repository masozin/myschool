<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penilaian per fitur pada umpan balik pengguna: satu baris
 * per fitur yang dinilai, terikat baris umpan_balik pemiliknya
 * (unik per pasangan umpan_balik_id + kode_fitur). Kode fitur
 * disimpan sebagai teks kode tabel_fitur agar riwayat penilaian
 * tetap terbaca walau fitur kemudian dinonaktifkan/dihapus.
 * Sekalian penilaian keseluruhan umpan_balik dibuat nullable:
 * pengguna boleh hanya menilai fitur tanpa bintang keseluruhan.
 * Aman dijalankan ulang: tabel/kolom/indeks yang sudah ada
 * dilewati, yang kurang ditambah satu per satu.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('umpan_balik_fitur')) {
      Schema::create('umpan_balik_fitur', function (Blueprint $table) {
        $table->id();
        $table->foreignId('umpan_balik_id')
          ->constrained('umpan_balik')->cascadeOnDelete();
        $table->string('kode_fitur', 100);
        $table->unsignedTinyInteger('penilaian');
        $table->timestamps();
        $table->unique(['umpan_balik_id', 'kode_fitur'], 'umpan_balik_fitur_unik');
        $table->index('kode_fitur', 'umpan_balik_fitur_kode_idx');
      });
    } else {
      if (!Schema::hasColumn('umpan_balik_fitur', 'kode_fitur')) {
        Schema::table('umpan_balik_fitur', function (Blueprint $table) {
          $table->string('kode_fitur', 100)->default('');
        });
      }
      if (!Schema::hasColumn('umpan_balik_fitur', 'penilaian')) {
        Schema::table('umpan_balik_fitur', function (Blueprint $table) {
          $table->unsignedTinyInteger('penilaian')->default(0);
        });
      }

      $namaIndeks = collect(Schema::getIndexes('umpan_balik_fitur'))
        ->pluck('name')
        ->all();
      if (!in_array('umpan_balik_fitur_unik', $namaIndeks, true)) {
        Schema::table('umpan_balik_fitur', function (Blueprint $table) {
          $table->unique(['umpan_balik_id', 'kode_fitur'], 'umpan_balik_fitur_unik');
        });
      }
      if (!in_array('umpan_balik_fitur_kode_idx', $namaIndeks, true)) {
        Schema::table('umpan_balik_fitur', function (Blueprint $table) {
          $table->index('kode_fitur', 'umpan_balik_fitur_kode_idx');
        });
      }
    }

    if (Schema::hasTable('umpan_balik') && Schema::hasColumn('umpan_balik', 'penilaian')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->unsignedTinyInteger('penilaian')->nullable()->change();
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('umpan_balik_fitur');

    if (Schema::hasTable('umpan_balik') && Schema::hasColumn('umpan_balik', 'penilaian')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->unsignedTinyInteger('penilaian')->default(0)->change();
      });
    }
  }
};
