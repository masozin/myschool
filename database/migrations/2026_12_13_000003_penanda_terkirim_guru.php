<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda terkirim guru (keputusan pemilik 2026-12-13): Buka
 * Kunci Finalisasi hanya melepas segel wali kelas, tidak
 * membatalkan Kirim guru. dikirim_guru_pada/oleh diisi saat
 * guru menekan Kirim dan dikosongkan saat Batalkan Kirim;
 * finalisasi tidak menimpanya, sehingga Buka Kunci tahu baris
 * mana yang harus tetap final (Dikirim) dan mana yang kembali
 * draf.
 *
 * Data lama: baris final di rombel yang BELUM terfinalisasi
 * pasti hasil Kirim guru (satu-satunya jalan menjadi final
 * tanpa segel), jadi penandanya diisi dari difinalkan_pada/
 * oleh. Baris final di rombel yang SUDAH terfinalisasi sebelum
 * fitur ini tidak punya catatan mana yang terkirim guru, jadi
 * penandanya dibiarkan kosong dan buka kuncinya mengembalikan
 * semua ke draf seperti perilaku lama — tidak mengarang.
 * Berpenjaga hasTable/hasColumn agar aman dijalankan ulang.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('rapor_nilai_akhir')) {
      return;
    }

    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      if (!Schema::hasColumn('rapor_nilai_akhir', 'dikirim_guru_oleh')) {
        $table->foreignId('dikirim_guru_oleh')->nullable()->constrained('users')->nullOnDelete();
      }
      if (!Schema::hasColumn('rapor_nilai_akhir', 'dikirim_guru_pada')) {
        $table->timestamp('dikirim_guru_pada')->nullable();
      }
    });

    if (Schema::hasTable('tabel_rombel_anggota') && Schema::hasTable('rapor_finalisasi_rombel')) {
      DB::statement(
        'UPDATE rapor_nilai_akhir na'
        . ' JOIN tabel_rombel_anggota a ON a.id = na.anggota_rombel_id'
        . ' LEFT JOIN rapor_finalisasi_rombel f'
        . ' ON f.rombel_id = a.rombel_id AND f.semester_id = na.semester_id'
        . ' SET na.dikirim_guru_pada = COALESCE(na.difinalkan_pada, NOW()),'
        . ' na.dikirim_guru_oleh = na.difinalkan_oleh'
        . " WHERE na.status = 'final' AND f.id IS NULL AND na.dikirim_guru_pada IS NULL"
      );
    }
  }

  public function down(): void
  {
    if (!Schema::hasTable('rapor_nilai_akhir')) {
      return;
    }

    Schema::table('rapor_nilai_akhir', function (Blueprint $table) {
      foreach (['dikirim_guru_pada', 'dikirim_guru_oleh'] as $kolom) {
        if (Schema::hasColumn('rapor_nilai_akhir', $kolom)) {
          $table->dropColumn($kolom);
        }
      }
    });
  }
};
