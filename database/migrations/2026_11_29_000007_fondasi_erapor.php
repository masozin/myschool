<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi modul eRapor (Fase 1A) — rancangan:
 * ~/workspace/projects/myschool-rancangan-erapor-fase1.md §3.
 *
 * Semua tabel baru berawalan rapor_. Nilai terikat GANDA ke
 * anggota rombel + siswa (pelajaran dari kajian DB eRapor):
 * riwayat nilai aman walau susunan rombel berubah. Nilai akhir
 * adalah SNAPSHOT (rapor_nilai_akhir) — rapor yang sudah terbit
 * tidak berubah diam-diam.
 */
return new class extends Migration
{
  public function up(): void
  {
    // ── Tujuan Pembelajaran: bank TP per sekolah + mapel master + fase.
    //    semester_ke 1 = Ganjil, 2 = Genap (TP dipakai lintas tahun).
    Schema::create('rapor_tp', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('mapel_master_id')->constrained('tabel_mapel_master')->cascadeOnDelete();
      $table->char('fase', 1); // A / B / C
      $table->unsignedTinyInteger('semester_ke'); // 1 / 2
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->text('teks'); // rumusan TP lengkap
      $table->string('ringkasan', 500); // ringkasan bahan deskripsi rapor
      $table->timestamps();
      $table->index(['sekolah_id', 'mapel_master_id', 'fase', 'semester_ke'], 'rapor_tp_idx');
    });

    // ── KKTP per mapel + fase + semester_ke.
    Schema::create('rapor_kktp', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('mapel_master_id')->constrained('tabel_mapel_master')->cascadeOnDelete();
      $table->char('fase', 1);
      $table->unsignedTinyInteger('semester_ke');
      $table->decimal('kktp', 5, 2);
      $table->timestamps();
      $table->unique(['sekolah_id', 'mapel_master_id', 'fase', 'semester_ke'], 'rapor_kktp_unik');
    });

    // ── Nilai harian: formatif (per TP), sumatif lingkup (per TP/bebas),
    //    sumatif akhir (STS/SAS, tp_id kosong).
    Schema::create('rapor_nilai', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('pengampu_id')->constrained('tabel_pengampu')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('tp_id')->nullable()->constrained('rapor_tp')->nullOnDelete();
      $table->enum('jenis', ['formatif', 'sumatif', 'sumatif_akhir']);
      $table->unsignedTinyInteger('penilaian_ke')->default(1);
      $table->decimal('nilai', 5, 2);
      $table->timestamps();
      $table->index(['anggota_rombel_id', 'pengampu_id', 'jenis'], 'rapor_nilai_idx');
    });

    // ── Nilai akhir (snapshot rapor) per siswa per mapel per semester.
    Schema::create('rapor_nilai_akhir', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('mapel_master_id')->constrained('tabel_mapel_master')->cascadeOnDelete();
      $table->foreignId('pengampu_id')->nullable()->constrained('tabel_pengampu')->nullOnDelete();
      $table->decimal('nilai_akhir', 5, 2)->nullable();
      $table->text('deskripsi')->nullable(); // capaian kompetensi final (dapat disunting)
      $table->enum('status', ['draf', 'final'])->default('draf');
      $table->foreignId('difinalkan_oleh')->nullable()->constrained('users')->nullOnDelete();
      $table->timestamp('difinalkan_pada')->nullable();
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'mapel_master_id'], 'rapor_na_unik');
    });

    // ── Referensi Dimensi Profil Lulusan + subdimensi (data, bukan kode:
    //    Admin dapat menyunting daftarnya mengikuti panduan terbaru).
    Schema::create('rapor_profil_dimensi', function (Blueprint $table) {
      $table->id();
      $table->string('nama', 150);
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->timestamps();
    });
    Schema::create('rapor_profil_subdimensi', function (Blueprint $table) {
      $table->id();
      $table->foreignId('dimensi_id')->constrained('rapor_profil_dimensi')->cascadeOnDelete();
      $table->string('nama', 255);
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->timestamps();
    });

    // ── Kokurikuler: kegiatan per rombel per semester + nilai per siswa.
    Schema::create('rapor_kokurikuler', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('rombel_id')->constrained('tabel_rombel')->cascadeOnDelete();
      $table->string('nama_kegiatan', 250);
      $table->text('deskripsi')->nullable();
      $table->timestamps();
      $table->unique(['rombel_id', 'semester_id'], 'rapor_koku_unik');
    });
    Schema::create('rapor_nilai_kokurikuler', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('subdimensi_id')->constrained('rapor_profil_subdimensi')->cascadeOnDelete();
      $table->string('predikat', 30); // mis. Cakap — daftar bebas dari pengaturan sekolah
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'subdimensi_id'], 'rapor_nkoku_unik');
    });
    Schema::create('rapor_kokurikuler_narasi', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->text('narasi')->nullable(); // narasi final per siswa (draf otomatis, dapat disunting)
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'semester_id'], 'rapor_koku_narasi_unik');
    });

    // ── Ekstrakurikuler: master per sekolah + nilai per siswa.
    Schema::create('rapor_ekskul', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->string('nama', 150);
      $table->unsignedSmallInteger('urutan')->default(0);
      $table->boolean('aktif')->default(true);
      $table->timestamps();
    });
    Schema::create('rapor_nilai_ekskul', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('ekskul_id')->constrained('rapor_ekskul')->cascadeOnDelete();
      $table->string('predikat', 5)->nullable(); // SB / B / C / K
      $table->text('keterangan')->nullable();
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'ekskul_id', 'semester_id'], 'rapor_nekskul_unik');
    });

    // ── Pelengkap rapor per siswa per semester: catatan wali, kenaikan,
    //    timpaan ketidakhadiran (kosong = hitung dari presensi).
    Schema::create('rapor_pelengkap', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->foreignId('siswa_id')->constrained('tabel_siswa')->cascadeOnDelete();
      $table->text('catatan_wali')->nullable();
      $table->enum('kenaikan_status', ['naik', 'tidak_naik', 'lulus'])->nullable();
      $table->string('kenaikan_teks', 150)->nullable(); // mis. "Naik ke kelas VI"
      $table->unsignedSmallInteger('hadir_sakit')->nullable();
      $table->unsignedSmallInteger('hadir_izin')->nullable();
      $table->unsignedSmallInteger('hadir_alpa')->nullable();
      $table->timestamps();
      $table->unique(['anggota_rombel_id', 'semester_id'], 'rapor_pelengkap_unik');
    });

    // ── Pengaturan rapor per sekolah per semester.
    Schema::create('rapor_pengaturan', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->unsignedTinyInteger('bobot_formatif')->default(50);
      $table->unsignedTinyInteger('bobot_sumatif')->default(50);
      $table->decimal('ambang_sangat_baik', 5, 2)->default(90); // kata deskripsi "sangat baik"
      $table->date('tanggal_rapor')->nullable();
      $table->string('tempat', 100)->nullable(); // tempat tanda tangan, mis. "Toto Rejo"
      $table->timestamps();
      $table->unique(['sekolah_id', 'semester_id'], 'rapor_pengaturan_unik');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_pengaturan');
    Schema::dropIfExists('rapor_pelengkap');
    Schema::dropIfExists('rapor_nilai_ekskul');
    Schema::dropIfExists('rapor_ekskul');
    Schema::dropIfExists('rapor_kokurikuler_narasi');
    Schema::dropIfExists('rapor_nilai_kokurikuler');
    Schema::dropIfExists('rapor_kokurikuler');
    Schema::dropIfExists('rapor_profil_subdimensi');
    Schema::dropIfExists('rapor_profil_dimensi');
    Schema::dropIfExists('rapor_nilai_akhir');
    Schema::dropIfExists('rapor_nilai');
    Schema::dropIfExists('rapor_kktp');
    Schema::dropIfExists('rapor_tp');
  }
};
