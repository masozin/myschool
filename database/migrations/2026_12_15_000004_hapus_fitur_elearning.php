<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-learning dihapus (keputusan pemilik 2026-12-15):
 * baris kode 'elearning' dibersihkan dari tabel_fitur agar
 * nama E-Learning tidak lagi tampil di pengaturan fitur
 * sekolah dan daftar penilaian umpan balik. Baris pivot
 * tabel_fitur_sekolah dihapus lebih dulu (FK-nya memang
 * cascadeOnDelete, tetapi penghapusan eksplisit membuat
 * migrasi ini aman di mesin basis data mana pun).
 * Tabel data e-learning lain tidak disentuh.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('tabel_fitur')) {
      return;
    }

    $fiturId = DB::table('tabel_fitur')->where('kode', 'elearning')->value('id');

    if ($fiturId === null) {
      return;
    }

    if (Schema::hasTable('tabel_fitur_sekolah')) {
      $sekolahIds = DB::table('tabel_fitur_sekolah')
        ->where('fitur_id', $fiturId)
        ->pluck('sekolah_id');

      DB::table('tabel_fitur_sekolah')->where('fitur_id', $fiturId)->delete();

      // FiturHelper meng-cache hasil per sekolah 5 menit.
      foreach ($sekolahIds as $sekolahId) {
        Cache::forget("fitur_{$sekolahId}_elearning");
        Cache::forget("fitur_{$sekolahId}_semua");
      }
    }

    DB::table('tabel_fitur')->where('id', $fiturId)->delete();
  }

  public function down(): void
  {
    if (!Schema::hasTable('tabel_fitur')) {
      return;
    }

    DB::table('tabel_fitur')->insertOrIgnore([
      'kode' => 'elearning',
      'nama' => 'E-Learning',
      'deskripsi' => '',
      'created_at' => now(),
      'updated_at' => now(),
    ]);
  }
};
