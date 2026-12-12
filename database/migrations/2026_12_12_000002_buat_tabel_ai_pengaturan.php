<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan AI per sekolah (keputusan pemilik 2026-12-12):
 * sekolah yang ingin memakai AI untuk merapikan deskripsi
 * rapor memakai kunci API Gemini miliknya sendiri (tingkat
 * gratis Google AI Studio cukup). Kunci disimpan terenkripsi
 * lewat cast 'encrypted' pada model.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('ai_pengaturan', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->unique()->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->boolean('aktif')->default(false);
      $table->text('kunci_api')->nullable(); // terenkripsi
      $table->string('model', 60)->default('gemini-3.5-flash-lite');
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('ai_pengaturan');
  }
};
