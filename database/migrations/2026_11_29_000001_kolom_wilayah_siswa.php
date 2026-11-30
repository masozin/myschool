<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alamat siswa dipecah dua: wilayah (desa s.d. provinsi)
 * disimpan sebagai kode Laravolt — sama seperti
 * tabel_sekolah_detail — sedangkan kolom alamat lama
 * menjadi pelengkap opsional (jalan, RT/RW, dusun).
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('tabel_siswa')) {
      return;
    }

    Schema::table('tabel_siswa', function (Blueprint $table) {
      if (!Schema::hasColumn('tabel_siswa', 'province_id')) {
        $table->string('province_id', 2)->nullable()->after('alamat');
      }
      if (!Schema::hasColumn('tabel_siswa', 'regency_id')) {
        $table->string('regency_id', 5)->nullable()->after('province_id');
      }
      if (!Schema::hasColumn('tabel_siswa', 'district_id')) {
        $table->string('district_id', 8)->nullable()->after('regency_id');
      }
      if (!Schema::hasColumn('tabel_siswa', 'village_id')) {
        $table->string('village_id', 13)->nullable()->after('district_id');
      }
      // Alamat teks kini pelengkap — boleh kosong.
      $table->text('alamat')->nullable()->change();
    });
  }

  public function down(): void
  {
    if (!Schema::hasTable('tabel_siswa')) {
      return;
    }

    Schema::table('tabel_siswa', function (Blueprint $table) {
      foreach (['province_id', 'regency_id', 'district_id', 'village_id'] as $kolom) {
        if (Schema::hasColumn('tabel_siswa', $kolom)) {
          $table->dropColumn($kolom);
        }
      }
    });
  }
};
