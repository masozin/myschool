<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NPWP pada snapshot penerima SPJ (bos_spj_penerima):
 * kolom identitas Tanda Terima memakai NPWP (meniru
 * contoh resmi), dan NPWP memang tersimpan di data
 * PTK maupun induk penerima — tetapi snapshot
 * penerima selama ini tidak memiliki kolomnya sama
 * sekali sehingga NPWP tidak pernah terbawa ke
 * dokumen. Kolom ini menyelaraskannya dengan
 * nip/pangkat_gol/nik yang sudah lebih dulu ada.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('bos_spj_penerima', function (Blueprint $table) {
      if (!Schema::hasColumn('bos_spj_penerima', 'npwp')) {
        $table->string('npwp', 30)->nullable()->after('nik');
      }
    });
  }

  public function down(): void
  {
    Schema::table('bos_spj_penerima', function (Blueprint $table) {
      if (Schema::hasColumn('bos_spj_penerima', 'npwp')) {
        $table->dropColumn('npwp');
      }
    });
  }
};
