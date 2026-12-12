<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absen Guru masuk sistem fitur per sekolah (keputusan
 * pemilik 2026-12-12 malam): kode fitur 'absen-guru'
 * didaftarkan seperti fitur lain (FiturSeeder juga memuatnya
 * untuk instalasi baru). Sekolah yang sudah menyiapkan
 * absensi (punya baris absen_pengaturan, aktif atau belum)
 * langsung diberi fiturnya agar tidak kehilangan akses;
 * sekolah lain menunggu Admin mengaktifkannya dari data
 * sekolah, sama seperti modul lain.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('tabel_fitur')) {
      return;
    }

    DB::table('tabel_fitur')->insertOrIgnore([
      'kode' => 'absen-guru',
      'nama' => 'Absen Guru',
      'deskripsi' => 'Absensi PTK dari aplikasi mobile dengan lokasi (geofence titik sekolah)',
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    if (!Schema::hasTable('tabel_fitur_sekolah') || !Schema::hasTable('absen_pengaturan')) {
      return;
    }

    $fiturId = DB::table('tabel_fitur')->where('kode', 'absen-guru')->value('id');

    foreach (DB::table('absen_pengaturan')->pluck('sekolah_id') as $sekolahId) {
      DB::table('tabel_fitur_sekolah')->insertOrIgnore([
        'sekolah_id' => $sekolahId,
        'fitur_id' => $fiturId,
        'aktif' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ]);
      // FiturHelper meng-cache hasil per sekolah 5 menit.
      Cache::forget("fitur_{$sekolahId}_absen-guru");
      Cache::forget("fitur_{$sekolahId}_semua");
    }
  }

  public function down(): void
  {
    if (!Schema::hasTable('tabel_fitur')) {
      return;
    }

    // Baris tabel_fitur_sekolah ikut terhapus cascade.
    DB::table('tabel_fitur')->where('kode', 'absen-guru')->delete();
  }
};
