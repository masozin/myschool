<?php

use App\Models\Ptk;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Pastikan peran baku tersedia di database.
 *
 * Pendamping RolesSeeder untuk pemasangan tanpa SSH
 * (hosting bersama): mekanisme Pembaruan Aplikasi
 * hanya menjalankan migrasi, bukan seeder, jadi
 * pembuatan peran baku (idempoten, firstOrCreate —
 * sama persis dengan RolesSeeder) ditempuh lewat
 * migrasi data ini. Peran yang sudah ada tidak
 * diubah; down() sengaja kosong karena menghapus
 * peran berisiko bagi pengguna yang sudah memakainya.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('roles')) {
      return;
    }

    foreach (Ptk::PERAN_BAKU as $namaPeran) {
      Role::firstOrCreate(['name' => $namaPeran, 'guard_name' => 'web']);
    }
  }

  public function down(): void
  {
    // Tidak dibatalkan: peran yang sudah dibuat
    // mungkin sudah dipakai pengguna.
  }
};
