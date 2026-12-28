<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rekening BOS sekolah untuk biaya admin otomatis
 * penerima SPJ: nama bank, nomor rekening, nama
 * pemilik, dan tarif BI-FAST (bawaan Rp2.500, bisa
 * diatur sekolah di Profil Sekolah).
 *
 * Kolom diletakkan di tabel_sekolah (menetap lintas
 * semester), bukan di detail per semester, supaya
 * rekening BOS tidak perlu diisi ulang tiap semester
 * dan tidak ikut tersalin sebagai data periodik.
 *
 * Aman dijalankan ulang dari keadaan sebagian: kolom
 * yang sudah ada dilewati. Tidak ada kunci unik baru.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('tabel_sekolah')) {
      return;
    }

    if (!Schema::hasColumn('tabel_sekolah', 'bos_nama_bank')) {
      Schema::table('tabel_sekolah', function (Blueprint $table) {
        $table->string('bos_nama_bank', 100)->nullable();
      });
    }
    if (!Schema::hasColumn('tabel_sekolah', 'bos_no_rekening')) {
      Schema::table('tabel_sekolah', function (Blueprint $table) {
        $table->string('bos_no_rekening', 30)->nullable();
      });
    }
    if (!Schema::hasColumn('tabel_sekolah', 'bos_nama_pemilik')) {
      Schema::table('tabel_sekolah', function (Blueprint $table) {
        $table->string('bos_nama_pemilik', 255)->nullable();
      });
    }
    if (!Schema::hasColumn('tabel_sekolah', 'bos_tarif_bifast')) {
      Schema::table('tabel_sekolah', function (Blueprint $table) {
        $table->unsignedInteger('bos_tarif_bifast')->default(2500);
      });
    }
  }

  public function down(): void
  {
    if (!Schema::hasTable('tabel_sekolah')) {
      return;
    }

    foreach (['bos_nama_bank', 'bos_no_rekening', 'bos_nama_pemilik', 'bos_tarif_bifast'] as $kolom) {
      if (Schema::hasColumn('tabel_sekolah', $kolom)) {
        Schema::table('tabel_sekolah', function (Blueprint $table) use ($kolom) {
          $table->dropColumn($kolom);
        });
      }
    }
  }
};
