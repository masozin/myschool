<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda sambutan semester baru: satu baris per pengguna per
 * semester. Spanduk "Selamat datang di Semester ..." tampil
 * sekali saat pengguna pertama kali masuk semester yang baru
 * diaktifkan, lalu baris ini membuatnya tidak muncul lagi.
 * Aman dijalankan ulang.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('sambutan_semester')) {
      Schema::create('sambutan_semester', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
        $table->timestamps();
        $table->unique(['user_id', 'semester_id']);
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('sambutan_semester');
  }
};
