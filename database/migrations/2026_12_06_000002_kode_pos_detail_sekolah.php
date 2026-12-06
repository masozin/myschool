<?php

use App\Models\SekolahDetail;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravolt\Indonesia\Models\Village;

/**
 * Kode pos menjadi isian detail sekolah
 * (tabel_sekolah_detail.kode_pos) agar sekolah
 * dapat membetulkannya sendiri — sebelumnya kop
 * hanya membaca kode pos dari meta desa Laravolt
 * yang tidak selalu tepat dan tidak dapat diubah.
 *
 * Nilai awal disalin dari meta desa masing-masing
 * detail (bila ada) supaya tampilan kop tidak
 * berubah bagi sekolah yang belum mengisinya.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_sekolah_detail', function (Blueprint $table) {
      $table->string('kode_pos', 10)->nullable()->after('akreditasi');
    });

    if (Schema::hasTable('indonesia_villages')) {
      SekolahDetail::query()
        ->whereNull('kode_pos')
        ->whereNotNull('village_id')
        ->chunkById(200, function ($rows) {
          foreach ($rows as $row) {
            $meta = Village::where('code', $row->village_id)->value('meta');
            $meta = is_string($meta) ? json_decode($meta, true) : $meta;
            $pos = is_array($meta) ? ($meta['pos'] ?? null) : null;
            if ($pos) {
              $row->update(['kode_pos' => (string) $pos]);
            }
          }
        });
    }
  }

  public function down(): void
  {
    Schema::table('tabel_sekolah_detail', function (Blueprint $table) {
      $table->dropColumn('kode_pos');
    });
  }
};
