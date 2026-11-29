<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan nomor surat RESMI untuk Dokumen Pembelian
 * Barang (Surat Pesanan & Berita Acara Serah Terima)
 * yang diterbitkan dari modal dokumen barang di BKU.
 * Satu baris per (sekolah, grup BKU, jenis dokumen):
 * nomor lahir sebagai SuratKeluar bersumber
 * 'dokumen-barang' (sumber_id = id baris ini), kategori
 * 900 Keuangan, dan sejak itu terkunci — cetak ulang
 * selalu memakai nomor yang sama. Bila suratnya
 * dibatalkan dari agenda Surat Keluar, pemetaan
 * berhenti dihormati dan dokumen boleh diterbitkan
 * ulang dari modal yang sama.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('bos_dokumen_barang_nomor')) {
      return;
    }

    Schema::create('bos_dokumen_barang_nomor', function (Blueprint $table) {
      $table->id();
      $table->unsignedBigInteger('sekolah_id')->index();
      $table->string('grup_kunci');
      $table->string('jenis', 20);
      $table->unsignedBigInteger('surat_keluar_id')->nullable();
      $table->string('nomor_surat')->nullable();
      $table->timestamps();

      $table->unique(
        ['sekolah_id', 'grup_kunci', 'jenis'],
        'bos_dok_barang_nomor_grup_unik'
      );
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('bos_dokumen_barang_nomor');
  }
};
