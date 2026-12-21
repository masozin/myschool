<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Token mobile lama tidak punya masa berlaku. Beri batas 30 hari
 * sejak migrasi ini berjalan: token yang masih dipakai guru akan
 * diperpanjang otomatis oleh middleware token.mobile, token
 * yang terlantar (perangkat hilang/ganti) mati sendiri.
 * Aman dijalankan ulang: hanya baris expires_at kosong yang diisi.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('personal_access_tokens')
      || !Schema::hasColumn('personal_access_tokens', 'expires_at')) {
      return;
    }

    DB::table('personal_access_tokens')
      ->whereNull('expires_at')
      ->update(['expires_at' => now()->addDays(30)]);
  }

  public function down(): void
  {
    // Tidak dikembalikan: masa berlaku token adalah pengaman,
    // mencabutnya lagi membuka celah lama.
  }
};
