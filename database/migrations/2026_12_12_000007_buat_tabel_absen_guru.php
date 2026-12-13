<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absen Guru geofence (keputusan pemilik 2026-12-12): PTK
 * absen masuk/pulang dari aplikasi mobile, diterima hanya
 * bila posisi GPS berada dalam radius titik sekolah.
 * Pengaturan per sekolah (satu baris per sekolah, seperti
 * ai_pengaturan); satu baris absensi per PTK per tanggal.
 * Percobaan dengan lokasi palsu ditolak tetapi tandanya
 * tetap dicatat (baris bisa ada dengan jam masih kosong)
 * agar terlihat di Rekap Absensi Guru.
 *
 * Aman dijalankan ulang (2026-12-13): database lokal bisa
 * berisi salinan hosting yang tabelnya sudah ada tetapi
 * migrasinya belum tercatat — tabel yang sudah ada tidak
 * dibuat ulang, kolom yang kurang ditambahkan, data utuh.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('absen_pengaturan')) {
      Schema::create('absen_pengaturan', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->unique()->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->boolean('aktif')->default(false);
        $table->decimal('lintang', 10, 7)->nullable();
        $table->decimal('bujur', 11, 7)->nullable();
        $table->unsignedInteger('radius_meter')->default(100);
        $table->time('jam_masuk')->nullable();   // acuan ketepatan waktu
        $table->time('jam_pulang')->nullable();  // acuan, tampil di aplikasi
        $table->timestamps();
      });
    } else {
      Schema::table('absen_pengaturan', function (Blueprint $table) {
        if (!Schema::hasColumn('absen_pengaturan', 'sekolah_id')) {
          $table->foreignId('sekolah_id')->unique()->constrained('tabel_sekolah')->cascadeOnDelete();
        }
        if (!Schema::hasColumn('absen_pengaturan', 'aktif')) {
          $table->boolean('aktif')->default(false);
        }
        if (!Schema::hasColumn('absen_pengaturan', 'lintang')) {
          $table->decimal('lintang', 10, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_pengaturan', 'bujur')) {
          $table->decimal('bujur', 11, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_pengaturan', 'radius_meter')) {
          $table->unsignedInteger('radius_meter')->default(100);
        }
        if (!Schema::hasColumn('absen_pengaturan', 'jam_masuk')) {
          $table->time('jam_masuk')->nullable();
        }
        if (!Schema::hasColumn('absen_pengaturan', 'jam_pulang')) {
          $table->time('jam_pulang')->nullable();
        }
        if (!Schema::hasColumn('absen_pengaturan', 'created_at')) {
          $table->timestamps();
        }
      });
    }

    if (!Schema::hasTable('absen_ptk')) {
      Schema::create('absen_ptk', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->foreignId('ptk_id')->constrained('tabel_ptk')->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->date('tanggal');
        $table->time('jam_masuk')->nullable();
        $table->decimal('lintang_masuk', 10, 7)->nullable();
        $table->decimal('bujur_masuk', 11, 7)->nullable();
        $table->decimal('akurasi_masuk_meter', 8, 2)->nullable();
        $table->unsignedInteger('jarak_masuk_meter')->nullable();
        $table->boolean('lokasi_palsu_masuk')->default(false);
        $table->time('jam_pulang')->nullable();
        $table->decimal('lintang_pulang', 10, 7)->nullable();
        $table->decimal('bujur_pulang', 11, 7)->nullable();
        $table->decimal('akurasi_pulang_meter', 8, 2)->nullable();
        $table->unsignedInteger('jarak_pulang_meter')->nullable();
        $table->boolean('lokasi_palsu_pulang')->default(false);
        $table->string('status', 20)->nullable(); // tepat | terlambat
        $table->timestamps();
        $table->unique(['ptk_id', 'tanggal']);
        $table->index(['sekolah_id', 'tanggal']);
      });
    } else {
      Schema::table('absen_ptk', function (Blueprint $table) {
        if (!Schema::hasColumn('absen_ptk', 'sekolah_id')) {
          $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
        }
        if (!Schema::hasColumn('absen_ptk', 'ptk_id')) {
          $table->foreignId('ptk_id')->constrained('tabel_ptk')->cascadeOnDelete();
        }
        if (!Schema::hasColumn('absen_ptk', 'user_id')) {
          $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        }
        if (!Schema::hasColumn('absen_ptk', 'tanggal')) {
          $table->date('tanggal');
        }
        if (!Schema::hasColumn('absen_ptk', 'jam_masuk')) {
          $table->time('jam_masuk')->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'lintang_masuk')) {
          $table->decimal('lintang_masuk', 10, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'bujur_masuk')) {
          $table->decimal('bujur_masuk', 11, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'akurasi_masuk_meter')) {
          $table->decimal('akurasi_masuk_meter', 8, 2)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'jarak_masuk_meter')) {
          $table->unsignedInteger('jarak_masuk_meter')->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'lokasi_palsu_masuk')) {
          $table->boolean('lokasi_palsu_masuk')->default(false);
        }
        if (!Schema::hasColumn('absen_ptk', 'jam_pulang')) {
          $table->time('jam_pulang')->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'lintang_pulang')) {
          $table->decimal('lintang_pulang', 10, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'bujur_pulang')) {
          $table->decimal('bujur_pulang', 11, 7)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'akurasi_pulang_meter')) {
          $table->decimal('akurasi_pulang_meter', 8, 2)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'jarak_pulang_meter')) {
          $table->unsignedInteger('jarak_pulang_meter')->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'lokasi_palsu_pulang')) {
          $table->boolean('lokasi_palsu_pulang')->default(false);
        }
        if (!Schema::hasColumn('absen_ptk', 'status')) {
          $table->string('status', 20)->nullable();
        }
        if (!Schema::hasColumn('absen_ptk', 'created_at')) {
          $table->timestamps();
        }
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('absen_ptk');
    Schema::dropIfExists('absen_pengaturan');
  }
};
