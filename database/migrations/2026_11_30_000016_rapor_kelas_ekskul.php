<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ekstrakurikuler ala eRapor (Perbaikan #13): ekskul diselenggarakan
 * sebagai KELAS EKSKUL per rombel (nama, SK, jam/minggu) yang diatur
 * operator + pesertanya + pembinanya; nilai (predikat SB/B/C/K +
 * keterangan) diisi PEMBINA. Nilai tetap disimpan di tabel
 * rapor_nilai_ekskul yang sudah dipakai cetak rapor, ditambah
 * penanda kelas ekskul asalnya.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('rapor_kelas_ekskul', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('semester_id')->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('ekskul_id')->constrained('rapor_ekskul')->cascadeOnDelete();
      $table->foreignId('rombel_id')->constrained('tabel_rombel')->cascadeOnDelete();
      $table->string('nama', 150); // nama tampil, bawaan dari master, dapat diubah (mis. Pramuka Siaga Bantu)
      $table->foreignId('pembina_ptk_id')->nullable()->constrained('tabel_ptk')->nullOnDelete();
      $table->string('sk', 100)->nullable();
      $table->unsignedSmallInteger('jam_per_minggu')->nullable();
      $table->timestamps();
      $table->unique(['rombel_id', 'ekskul_id', 'semester_id', 'nama'], 'rapor_kelas_ekskul_unik');
    });

    Schema::create('rapor_kelas_ekskul_peserta', function (Blueprint $table) {
      $table->id();
      $table->foreignId('kelas_ekskul_id')->constrained('rapor_kelas_ekskul')->cascadeOnDelete();
      $table->foreignId('anggota_rombel_id')->constrained('tabel_rombel_anggota')->cascadeOnDelete();
      $table->timestamps();
      $table->unique(['kelas_ekskul_id', 'anggota_rombel_id'], 'rapor_kelas_ekskul_peserta_unik');
    });

    Schema::table('rapor_nilai_ekskul', function (Blueprint $table) {
      $table->foreignId('kelas_ekskul_id')->nullable()
        ->constrained('rapor_kelas_ekskul')->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('rapor_nilai_ekskul', function (Blueprint $table) {
      $table->dropConstrainedForeignId('kelas_ekskul_id');
    });
    Schema::dropIfExists('rapor_kelas_ekskul_peserta');
    Schema::dropIfExists('rapor_kelas_ekskul');
  }
};
