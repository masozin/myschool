<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks komposit jalur panas rapor (optimasi 2026-12-12):
 * daftar pengampu & kisi menyaring rapor_nilai per
 * pengampu+jenis dan rapor_nilai_akhir per pengampu+status.
 * Kolom FK tunggal sudah terindeks InnoDB; komposit ini
 * menghindari saring sisa baris pengampu yang sama.
 *
 * Aman dijalankan ulang: indeks yang sudah ada (salinan
 * database hosting yang migrasinya belum tercatat) tidak
 * dibuat lagi.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_nilai') && Schema::hasColumn('rapor_nilai', 'jenis')
      && !collect(Schema::getIndexes('rapor_nilai'))->pluck('name')->contains('rapor_nilai_pengampu_jenis_idx')) {
      Schema::table('rapor_nilai', function (Blueprint $table) {
        $table->index(['pengampu_id', 'jenis'], 'rapor_nilai_pengampu_jenis_idx');
      });
    }
    if (Schema::hasTable('rapor_nilai_akhir') && Schema::hasColumn('rapor_nilai_akhir', 'status')
      && !collect(Schema::getIndexes('rapor_nilai_akhir'))->pluck('name')->contains('rapor_na_pengampu_status_idx')) {
      Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
        $table->index(['pengampu_id', 'status'], 'rapor_na_pengampu_status_idx');
      });
    }
  }

  public function down(): void
  {
    if (Schema::hasTable('rapor_nilai')
      && collect(Schema::getIndexes('rapor_nilai'))->pluck('name')->contains('rapor_nilai_pengampu_jenis_idx')) {
      Schema::table('rapor_nilai', function (Blueprint $table) {
        $table->dropIndex('rapor_nilai_pengampu_jenis_idx');
      });
    }
    if (Schema::hasTable('rapor_nilai_akhir')
      && collect(Schema::getIndexes('rapor_nilai_akhir'))->pluck('name')->contains('rapor_na_pengampu_status_idx')) {
      Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
        $table->dropIndex('rapor_na_pengampu_status_idx');
      });
    }
  }
};
