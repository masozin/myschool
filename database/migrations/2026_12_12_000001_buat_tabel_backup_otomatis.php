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
 *
 * Aman dijalankan ulang: tabel yang sudah ada (salinan
 * database hosting yang migrasinya belum tercatat) tidak
 * dibuat ulang, kolom yang kurang ditambahkan.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('backup_otomatis')) {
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

      return;
    }

    Schema::table('backup_otomatis', function (Blueprint $table) {
      if (!Schema::hasColumn('backup_otomatis', 'aktif')) {
        $table->boolean('aktif')->default(false);
      }
      if (!Schema::hasColumn('backup_otomatis', 'frekuensi')) {
        $table->string('frekuensi', 20)->default('harian');
      }
      if (!Schema::hasColumn('backup_otomatis', 'hari')) {
        $table->unsignedTinyInteger('hari')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'jam')) {
        $table->string('jam', 5)->default('23:00');
      }
      if (!Schema::hasColumn('backup_otomatis', 'jenis')) {
        $table->string('jenis', 20)->default('database');
      }
      if (!Schema::hasColumn('backup_otomatis', 'retensi')) {
        $table->unsignedSmallInteger('retensi')->default(7);
      }
      if (!Schema::hasColumn('backup_otomatis', 'kata_sandi')) {
        $table->text('kata_sandi')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'google_client_id')) {
        $table->string('google_client_id')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'google_client_secret')) {
        $table->text('google_client_secret')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'google_refresh_token')) {
        $table->text('google_refresh_token')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'google_email')) {
        $table->string('google_email')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'google_folder_id')) {
        $table->string('google_folder_id')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'terakhir_jalan_at')) {
        $table->timestamp('terakhir_jalan_at')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'terakhir_sukses_at')) {
        $table->timestamp('terakhir_sukses_at')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'terakhir_status')) {
        $table->string('terakhir_status', 20)->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'terakhir_pesan')) {
        $table->text('terakhir_pesan')->nullable();
      }
      if (!Schema::hasColumn('backup_otomatis', 'created_at')) {
        $table->timestamps();
      }
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('backup_otomatis');
  }
};
