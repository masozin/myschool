<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Umpan balik kritik/saran pengguna aplikasi: satu baris
 * per pengguna (user_id unik). Modal umpan balik muncul
 * sesudah login selama pengguna belum punya baris di sini,
 * dan tidak pernah muncul lagi sesudah ia mengisi.
 * Aman dijalankan ulang: tabel/kolom yang sudah ada
 * dilewati, kolom yang kurang ditambah satu per satu.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('umpan_balik')) {
      Schema::create('umpan_balik', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
        $table->foreignId('sekolah_id')->nullable()
          ->constrained('tabel_sekolah')->nullOnDelete();
        $table->unsignedTinyInteger('penilaian');
        $table->text('kritik_saran')->nullable();
        $table->timestamps();
      });

      return;
    }

    if (!Schema::hasColumn('umpan_balik', 'sekolah_id')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->foreignId('sekolah_id')->nullable()
          ->constrained('tabel_sekolah')->nullOnDelete();
      });
    }
    if (!Schema::hasColumn('umpan_balik', 'penilaian')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->unsignedTinyInteger('penilaian')->default(0);
      });
    }
    if (!Schema::hasColumn('umpan_balik', 'kritik_saran')) {
      Schema::table('umpan_balik', function (Blueprint $table) {
        $table->text('kritik_saran')->nullable();
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('umpan_balik');
  }
};
