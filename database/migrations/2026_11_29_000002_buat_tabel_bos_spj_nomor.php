<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan nomor surat RESMI untuk dokumen SPJ BOS yang
 * diterbitkan dari halaman SPJ BOS (Pengantar, Pernyataan,
 * SP3B). Satu baris per (sekolah, tahun, tahap, sumber
 * dana, jenis dokumen): nomor lahir sebagai SuratKeluar
 * bersumber 'spj-bos' (sumber_id = id baris ini) dan sejak
 * itu terkunci — cetak ulang selalu memakai nomor yang
 * sama. Bila suratnya dibatalkan dari agenda Surat Keluar,
 * pemetaan berhenti dihormati dan dokumen boleh diterbitkan
 * ulang dari halaman SPJ BOS.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('bos_spj_nomor')) {
      return;
    }

    Schema::create('bos_spj_nomor', function (Blueprint $table) {
      $table->id();
      $table->unsignedBigInteger('sekolah_id')->index();
      $table->unsignedSmallInteger('tahun');
      $table->unsignedTinyInteger('tahap');
      $table->unsignedInteger('sumber_dana_id');
      $table->string('jenis', 20);
      $table->unsignedBigInteger('surat_keluar_id')->nullable();
      $table->string('nomor_surat')->nullable();
      $table->timestamps();

      $table->unique(
        ['sekolah_id', 'tahun', 'tahap', 'sumber_dana_id', 'jenis'],
        'bos_spj_nomor_cakupan_unik'
      );
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('bos_spj_nomor');
  }
};
