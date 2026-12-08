<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Struktur induk–cabang mapel master (perintah pemilik
 * 2026-12-09): master gabungan (induk) ditandai is_gabungan,
 * master cabang menunjuk induknya lewat induk_id. Menggantikan
 * penebakan peran dari kode semata — kasus pemicunya: master
 * gabungan lain (Seni Budaya Dan Prakarya) ikut tampil sebagai
 * "cabang" pada pemilih cabang seni.
 *
 * Isian awal bersifat konservatif: induk yang ditandai hanya
 * jangkar yang sudah dikenal (Seni: kode SENI / kode Dapodik
 * SBdP; Agama: kode PABP), dan cabang tertaut ke induk pilihan
 * utama grupnya (Seni → kode SENI, Agama → kode PABP; induk
 * global didahulukan dari induk milik sekolah). Admin dapat
 * membetulkan tanda & tautan kapan pun dari Master Mapel.
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->boolean('is_gabungan')->default(false)->after('grup_induk');
      $table->foreignId('induk_id')->nullable()->after('is_gabungan')
        ->constrained('tabel_mapel_master')->nullOnDelete();
    });

    DB::table('tabel_mapel_master')
      ->where('grup_induk', 'SENI')
      ->where(fn ($q) => $q->where('kode', 'SENI')->orWhere('kode_dapodik', '600020000'))
      ->update(['is_gabungan' => true]);

    DB::table('tabel_mapel_master')
      ->where('grup_induk', 'AGAMA')
      ->where('kode', 'PABP')
      ->update(['is_gabungan' => true]);

    $kodeUtama = ['SENI' => 'SENI', 'AGAMA' => 'PABP'];
    foreach ($kodeUtama as $grup => $kode) {
      $induk = DB::table('tabel_mapel_master')
        ->where('grup_induk', $grup)
        ->where('is_gabungan', true)
        ->orderByRaw('case when kode = ? then 0 else 1 end', [$kode])
        ->orderByRaw('sekolah_id is not null')
        ->orderBy('id')
        ->get();
      if ($induk->isEmpty()) {
        continue;
      }
      $anak = DB::table('tabel_mapel_master')
        ->where('grup_induk', $grup)
        ->where('is_gabungan', false)
        ->whereNull('induk_id')
        ->get();
      foreach ($anak as $a) {
        $tujuan = $induk->first(fn ($i) => $i->sekolah_id === null
          || (int) $i->sekolah_id === (int) $a->sekolah_id) ?? $induk->first();
        if ($tujuan) {
          DB::table('tabel_mapel_master')->where('id', $a->id)
            ->update(['induk_id' => $tujuan->id]);
        }
      }
    }
  }

  public function down(): void
  {
    Schema::table('tabel_mapel_master', function (Blueprint $table) {
      $table->dropConstrainedForeignId('induk_id');
      $table->dropColumn('is_gabungan');
    });
  }
};
