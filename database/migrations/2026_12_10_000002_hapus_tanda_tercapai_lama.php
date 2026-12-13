<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda 'tercapai' warisan rancangan 2 pilihan (dipakai hanya
 * sehari, 2026-12-10) dihapus: rancangan final memakai
 * dropdown 5 tingkat (peningkatan/cukup/baik/sangat_baik/
 * istimewa) dan nilai 'tercapai' tidak punya padanan tunggal
 * di dalamnya — kata tingkatnya memang selalu dihitung dari
 * nilai, jadi mengembalikan sel-sel itu ke otomatis tidak
 * mengubah deskripsi yang akan disusun. Baris 'peningkatan'
 * dipertahankan karena artinya sama di kedua rancangan.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_tanda_capaian')) {
      DB::table('rapor_tanda_capaian')->where('tanda', 'tercapai')->delete();
    }
  }

  public function down(): void
  {
    // Tidak dapat dibalikkan: baris yang dihapus memang
    // dimaksudkan kembali ke otomatis.
  }
};
