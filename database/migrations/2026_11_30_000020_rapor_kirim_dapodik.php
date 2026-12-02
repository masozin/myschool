<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERAPOR Fase 2 — status kirim nilai ke Dapodik per pengampu.
 *
 * Satu baris per pengampu: id_evaluasi dibuat sekali dan dipakai
 * ulang pada setiap kirim (kirim ulang memperbarui mata evaluasi
 * yang sama di Dapodik, bukan membuat duplikat), KKM kognitif
 * yang dipakai, serta hasil kirim terakhir yang dilaporkan agen.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_kirim_dapodik', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('pengampu_id')->constrained('tabel_pengampu')->cascadeOnDelete();
      $table->string('id_evaluasi', 36);
      $table->decimal('kkm_kognitif', 5, 2)->nullable();
      $table->string('status', 20)->default('belum');
      $table->unsignedInteger('jumlah_terkirim')->default(0);
      $table->text('pesan')->nullable();
      $table->timestamp('terakhir_kirim_at')->nullable();
      $table->timestamps();
      $table->unique('pengampu_id', 'rapor_kirim_pengampu_unik');
      $table->unique('id_evaluasi', 'rapor_kirim_evaluasi_unik');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_kirim_dapodik');
  }
};
