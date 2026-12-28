<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jenis PPh pada potongan penerima SPJ: kolom
 * pph_jenis di bos_spj_penerima menyimpan pilihan
 * guru/operator ('21', '22', '23', atau '4' untuk
 * PPh 4(2)) agar pajak yang ditambahkan sendiri di
 * formulir penerima — yang tidak tercatat sebagai
 * baris pajak BKU ARKAS — bisa dipisahkan per jenis
 * di Rekap Pajak. Kosong berarti belum dipilih;
 * data lama tetap kosong dan masuk kolom PPh apa
 * adanya. Tanpa indeks baru.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('bos_spj_penerima')
      && !Schema::hasColumn('bos_spj_penerima', 'pph_jenis')) {
      Schema::table('bos_spj_penerima', function (Blueprint $table) {
        $table->string('pph_jenis', 10)->nullable()->after('pph_rp');
      });
    }
  }

  public function down(): void
  {
    if (Schema::hasTable('bos_spj_penerima')
      && Schema::hasColumn('bos_spj_penerima', 'pph_jenis')) {
      Schema::table('bos_spj_penerima', function (Blueprint $table) {
        $table->dropColumn('pph_jenis');
      });
    }
  }
};
