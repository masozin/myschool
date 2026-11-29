<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi mata pelajaran Dapodik per sekolah (Fase 2b agen, 2026-11-29).
 *
 * Agen sinkron mengirim daftar getMataPelajaran dari WebService
 * Dapodik; daftar itu disimpan di sini (satu salinan per sekolah)
 * sebagai bahan halaman Pemetaan Mapel Dapodik: operator memilih
 * master MySchool untuk tiap kode Dapodik, dan pilihan itu mengisi
 * kolom kode_dapodik di tabel_mapel_master. Sesudah terpetakan,
 * pencocokan pembelajaran berjalan lewat kode - nama bebas beda.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::create('tabel_mapel_dapodik_ref', function (Blueprint $table) {
      $table->id();
      $table->unsignedBigInteger('sekolah_id')->index();
      $table->unsignedBigInteger('kode_dapodik');
      $table->string('nama');
      $table->timestamps();

      $table->unique(['sekolah_id', 'kode_dapodik']);
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('tabel_mapel_dapodik_ref');
  }
};
