<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan "Tidak Lulus" ada di form kelulusan dan cetak rapor,
 * tetapi belum ada di daftar nilai kolom kenaikan_status
 * (naik/tidak_naik/lulus), sehingga pilihan itu gagal tersimpan
 * atau tersimpan kosong di MySQL. Tambahkan tidak_lulus.
 * Aman dijalankan ulang: mengubah enum ke bentuk yang sama
 * tidak mengubah data.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('rapor_pelengkap')
      || !Schema::hasColumn('rapor_pelengkap', 'kenaikan_status')) {
      return;
    }
    if (DB::getDriverName() !== 'mysql') {
      return;
    }
    DB::statement(
      "ALTER TABLE rapor_pelengkap MODIFY kenaikan_status "
      . "ENUM('naik','tidak_naik','lulus','tidak_lulus') NULL"
    );
  }

  public function down(): void
  {
    if (!Schema::hasTable('rapor_pelengkap')
      || !Schema::hasColumn('rapor_pelengkap', 'kenaikan_status')
      || DB::getDriverName() !== 'mysql') {
      return;
    }
    // Keputusan tidak_lulus dikosongkan dulu supaya penyempitan
    // enum tidak gagal atau memotong data diam-diam.
    DB::table('rapor_pelengkap')
      ->where('kenaikan_status', 'tidak_lulus')
      ->update(['kenaikan_status' => null]);
    DB::statement(
      "ALTER TABLE rapor_pelengkap MODIFY kenaikan_status "
      . "ENUM('naik','tidak_naik','lulus') NULL"
    );
  }
};
