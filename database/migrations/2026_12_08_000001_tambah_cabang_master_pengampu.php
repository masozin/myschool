<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cabang seni pilihan guru per pengampu (keputusan pemilik
 * 2026-12-08): Mapping Mapel dan Jadwal Pelajaran tetap memakai
 * master gabungan "Seni dan Budaya" supaya operator tidak perlu
 * mengurus cabang; guru yang mengampu rombel memilih cabang
 * (Seni Rupa / Musik / Tari / Teater) saat mulai mengisi nilai.
 *
 * Pilihan ini TIDAK memindahkan data apa pun — nilai tetap
 * tercatat pada master gabungan. Ia hanya menentukan master
 * yang namanya tercetak di rapor & leger dan yang kode
 * Dapodiknya dipakai saat kirim nilai. Kosong (null) berarti
 * memakai nama umum master gabungannya.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->foreignId('cabang_master_id')
        ->nullable()
        ->after('mapel_mapping_id')
        ->constrained('tabel_mapel_master')
        ->nullOnDelete();
    });
  }

  public function down(): void
  {
    Schema::table('tabel_pengampu', function (Blueprint $table) {
      $table->dropConstrainedForeignId('cabang_master_id');
    });
  }
};
