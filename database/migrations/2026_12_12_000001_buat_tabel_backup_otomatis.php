<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan backup otomatis ke Google Drive (keputusan pemilik
 * 2026-12-12): satu baris konfigurasi — jadwal, retensi, kata
 * sandi enkripsi opsional, kredensial OAuth Google, dan catatan
 * jalan terakhir. Kolom rahasia (client secret, refresh token,
 * kata sandi) disimpan terenkripsi lewat cast 'encrypted'.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('backup_otomatis', function (Blueprint $table) {
      $table->id();
      $table->boolean('aktif')->default(false);
      $table->string('frekuensi', 20)->default('harian'); // harian|mingguan
      $table->unsignedTinyInteger('hari')->nullable(); // 0=Minggu .. 6=Sabtu, untuk mingguan
      $table->string('jam', 5)->default('23:00'); // HH:MM waktu server/aplikasi
      $table->string('jenis', 20)->default('database'); // database|lengkap
      $table->unsignedSmallInteger('retensi')->default(7);
      $table->text('kata_sandi')->nullable(); // terenkripsi; kosong = tanpa enkripsi
      $table->string('google_client_id')->nullable();
      $table->text('google_client_secret')->nullable(); // terenkripsi
      $table->text('google_refresh_token')->nullable(); // terenkripsi
      $table->string('google_email')->nullable();
      $table->string('google_folder_id')->nullable();
      $table->timestamp('terakhir_jalan_at')->nullable();
      $table->timestamp('terakhir_sukses_at')->nullable();
      $table->string('terakhir_status', 20)->nullable(); // sukses|gagal
      $table->text('terakhir_pesan')->nullable();
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('backup_otomatis');
  }
};
