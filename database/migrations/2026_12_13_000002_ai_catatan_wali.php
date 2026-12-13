<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Catatan Wali Kelas (keputusan pemilik 2026-12-13):
 * - pesan_khusus: pesan wali per siswa untuk AI, tidak tercetak.
 * - catatan_ai: catatan hasil AI yang diterapkan (lencana
 *   'Disunting'); catatan manual murni tidak ditandai.
 * - catatan_nilai_berubah: nilai berubah sesudah catatan AI
 *   dibuat (lencana 'Nilai Berubah', pola kokurikuler).
 * - rapor_catatan_pesan_umum: pesan umum sekelas untuk AI,
 *   satu baris per rombel per semester, tidak tercetak.
 * Berpenjaga hasTable/hasColumn agar aman dijalankan ulang.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('rapor_pelengkap')) {
      Schema::table('rapor_pelengkap', function (Blueprint $table) {
        if (!Schema::hasColumn('rapor_pelengkap', 'pesan_khusus')) {
          $table->text('pesan_khusus')->nullable();
        }
        if (!Schema::hasColumn('rapor_pelengkap', 'catatan_ai')) {
          $table->boolean('catatan_ai')->default(false);
        }
        if (!Schema::hasColumn('rapor_pelengkap', 'catatan_nilai_berubah')) {
          $table->boolean('catatan_nilai_berubah')->default(false);
        }
      });
    }

    if (!Schema::hasTable('rapor_catatan_pesan_umum')) {
      Schema::create('rapor_catatan_pesan_umum', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->nullable()->constrained('tabel_sekolah')->nullOnDelete();
        $table->unsignedBigInteger('rombel_id');
        $table->unsignedBigInteger('semester_id');
        $table->text('pesan')->nullable();
        $table->timestamps();
        $table->unique(['rombel_id', 'semester_id'], 'rapor_pesan_umum_unik');
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_catatan_pesan_umum');
    if (Schema::hasTable('rapor_pelengkap')) {
      Schema::table('rapor_pelengkap', function (Blueprint $table) {
        foreach (['pesan_khusus', 'catatan_ai', 'catatan_nilai_berubah'] as $kolom) {
          if (Schema::hasColumn('rapor_pelengkap', $kolom)) {
            $table->dropColumn($kolom);
          }
        }
      });
    }
  }
};
