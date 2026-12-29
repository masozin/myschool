<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login operator + sandi database ARKAS dari server untuk
 * aplikasi desktop Sinkron MySchool.
 *
 * Sandi database ARKAS sama untuk semua instalasi dan tidak
 * ditanam di aplikasi: Admin mengisinya sekali di MySchool,
 * tersimpan terenkripsi, dan aplikasi mengambilnya lewat
 * HTTPS sesudah operator sekolah login. Setiap pengambilan
 * tercatat; akses sinkron per sekolah dan sesi per perangkat
 * bisa dicabut Admin.
 *
 * Aman dijalankan ulang: tiap tabel hanya dibuat bila belum
 * ada. Kunci unik terpanjang token_hash 64 huruf = 256 byte
 * utf8mb4, jauh di bawah batas MySQL 3.072 byte.
 */
return new class extends Migration
{
  public function up(): void
  {
    // Sandi ARKAS global, satu baris saja (id 1). Kolom sandi
    // memakai cast encrypted di model, jadi isi tabel saja
    // tidak cukup untuk membacanya.
    if (!Schema::hasTable('sinkron_arkas_sandi')) {
      Schema::create('sinkron_arkas_sandi', function (Blueprint $table) {
        $table->id();
        $table->text('sandi');
        $table->foreignId('diubah_oleh')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->timestamps();
      });
    }

    // Saklar akses sinkron per sekolah. Tanpa baris berarti
    // boleh; Admin mencabut dengan membuat baris aktif=false.
    if (!Schema::hasTable('sinkron_akses_sekolah')) {
      Schema::create('sinkron_akses_sekolah', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->unique()
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->boolean('aktif')->default(true);
        $table->foreignId('diubah_oleh')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->timestamps();
      });
    }

    // Sesi sinkron per perangkat hasil login operator.
    // Yang disimpan hanya hash sha256 tokennya.
    if (!Schema::hasTable('sinkron_sesi_perangkat')) {
      Schema::create('sinkron_sesi_perangkat', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->foreignId('user_id')
          ->constrained('users')->cascadeOnDelete();
        $table->string('nama_perangkat', 100)->nullable();
        $table->string('token_hash', 64)->unique();
        $table->dateTime('terakhir_dipakai')->nullable();
        $table->dateTime('kedaluwarsa_pada')->nullable();
        $table->dateTime('dicabut_pada')->nullable();
        $table->timestamps();
        $table->index(['sekolah_id', 'dicabut_pada']);
        $table->index('user_id');
      });
    }

    // Catatan setiap pengambilan sandi ARKAS oleh aplikasi.
    if (!Schema::hasTable('sinkron_ambil_sandi_log')) {
      Schema::create('sinkron_ambil_sandi_log', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->foreignId('sesi_id')->nullable()
          ->constrained('sinkron_sesi_perangkat')->nullOnDelete();
        $table->string('ip', 45)->nullable();
        $table->timestamps();
        $table->index(['sekolah_id', 'created_at']);
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('sinkron_ambil_sandi_log');
    Schema::dropIfExists('sinkron_sesi_perangkat');
    Schema::dropIfExists('sinkron_akses_sekolah');
    Schema::dropIfExists('sinkron_arkas_sandi');
  }
};
