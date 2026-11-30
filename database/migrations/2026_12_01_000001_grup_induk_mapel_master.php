<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grup induk mapel: penanda varian yang saling menggantikan dalam
 * satu induk — agama per agama (AGAMA) dan seni per cabang (SENI).
 *
 * Dipakai saringan cetak SKL/SKHU: dalam satu grup, hanya varian
 * yang ada nilainya untuk siswa itu yang tercetak; varian kosong
 * saudaranya tidak ikut tampil sebagai baris kosong. Bila satu
 * grup seluruhnya kosong, satu baris tetap tampil sebagai penanda
 * belum diisi. Penanda juga menentukan kelengkapan SKL per grup.
 *
 * Isi bawaan diisi dari kode_dapodik yang dikenal + kode master
 * bawaan; sekolah dapat mengisi/mengubahnya lewat formulir Mapel.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->string('grup_induk', 30)->nullable()->after('nama_sub_mapel')->index();
    });

    DB::table('tabel_mapel_master')
      ->whereIn('kode_dapodik', [100011070, 100012050, 100013010])
      ->update(['grup_induk' => 'AGAMA']);

    DB::table('tabel_mapel_master')
      ->whereIn('kode_dapodik', [600020000, 700109000, 700110000, 700121000, 700122000])
      ->update(['grup_induk' => 'SENI']);

    // Jangkar kode master bawaan, bila kode_dapodik-nya belum terisi.
    DB::table('tabel_mapel_master')
      ->where('kode', 'PABP')->whereNull('grup_induk')
      ->update(['grup_induk' => 'AGAMA']);
    DB::table('tabel_mapel_master')
      ->where('kode', 'SENI')->whereNull('grup_induk')
      ->update(['grup_induk' => 'SENI']);
  }

  public function down(): void
  {
    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->dropColumn('grup_induk');
    });
  }
};
