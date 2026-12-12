<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Admin terpisah dari AI sekolah (keputusan pemilik
 * 2026-12-12): Admin adalah super admin tanpa sekolah,
 * kunci API-nya untuk kepentingan Admin sendiri (baris
 * sekolah_id kosong, satu baris). Sekolah membuat kunci
 * API-nya sendiri lewat Operator Sekolah.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('ai_pengaturan', function (Blueprint $table) {
      $table->unsignedBigInteger('sekolah_id')->nullable()->change();
    });
  }

  public function down(): void
  {
    Schema::table('ai_pengaturan', function (Blueprint $table) {
      $table->unsignedBigInteger('sekolah_id')->nullable(false)->change();
    });
  }
};
