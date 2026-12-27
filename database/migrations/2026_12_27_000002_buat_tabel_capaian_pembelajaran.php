<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Capaian Pembelajaran SD bawaan pusat: Fase A, B, C semua
 * mata pelajaran SD dari Keputusan Kepala BSKAP Nomor
 * 046/H/KR/2025 Lampiran II (dokumen resmi
 * kurikulum.kemendikdasmen.go.id). Datanya ada di berkas
 * database/data/cp-sd-046-2025.json dan diisi di sini supaya
 * hosting mendapatkannya lewat migrasi paket pembaruan,
 * tanpa perintah manual. Aman dijalankan ulang: baris yang
 * sudah ada diperbarui, tidak dobel. Muatan lokal tidak ada
 * CP pusatnya, jadi tidak ikut.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('capaian_pembelajaran')) {
      Schema::create('capaian_pembelajaran', function (Blueprint $table) {
        $table->id();
        $table->string('kode_mapel', 30);
        $table->string('nama_mapel');
        $table->foreignId('mapel_master_id')->nullable()
          ->constrained('tabel_mapel_master')->nullOnDelete();
        $table->string('fase', 1);
        $table->string('elemen');
        $table->string('subelemen')->default('');
        $table->text('teks');
        $table->string('sumber');
        $table->unsignedSmallInteger('urutan')->default(0);
        $table->timestamps();
        $table->unique(
          ['sumber', 'kode_mapel', 'fase', 'elemen', 'subelemen'],
          'cp_unik_sumber_mapel_fase_elemen'
        );
        $table->index(['kode_mapel', 'fase', 'urutan']);
      });
    }

    $berkas = database_path('data/cp-sd-046-2025.json');
    if (!is_file($berkas)) {
      return;
    }
    $baris = json_decode((string) file_get_contents($berkas), true);
    if (!is_array($baris)) {
      return;
    }

    $masterPerKode = $this->masterPerKodeCp();
    $sekarang = now();
    foreach ($baris as $row) {
      DB::table('capaian_pembelajaran')->updateOrInsert(
        [
          'sumber' => $row['sumber'],
          'kode_mapel' => $row['kode_mapel'],
          'fase' => $row['fase'],
          'elemen' => $row['elemen'],
          'subelemen' => $row['subelemen'] ?? '',
        ],
        [
          'nama_mapel' => $row['nama_mapel'],
          'mapel_master_id' => $masterPerKode[$row['kode_mapel']] ?? null,
          'teks' => $row['teks'],
          'urutan' => $row['urutan'] ?? 0,
          'updated_at' => $sekarang,
          'created_at' => $sekarang,
        ]
      );
    }
  }

  /**
   * Hubungkan kode mapel CP ke master mapel MySchool yang
   * sudah ada, sebisa mungkin tanpa menyentuh pemetaan
   * Dapodik. Master bersama (tanpa sekolah) didahulukan.
   * Induk payung agama dan seni tidak dipilih: CP agama
   * menempel ke master cabangnya, CP seni ke master cabang
   * seninya. Bila master cabangnya belum ada, hubungan
   * dikosongkan dan CP tetap tampil dari nama resminya.
   */
  private function masterPerKodeCp(): array
  {
    if (!Schema::hasTable('tabel_mapel_master')) {
      return [];
    }

    $penanda = [
      'PAI' => ['islam'],
      'PAK' => ['kristen'],
      'PAKAT' => ['katolik', 'katholik'],
      'PAH' => ['hindu'],
      'PAB' => ['buddha', 'budha'],
      'PAKH' => ['khonghucu', 'konghucu'],
      'PPKN' => ['pendidikan pancasila', 'ppkn'],
      'BIN' => ['bahasa indonesia'],
      'MTK' => ['matematika'],
      'BING' => ['bahasa inggris'],
      'IPAS' => ['ilmu pengetahuan alam dan sosial', 'ipas'],
      'SENI-MUSIK' => ['seni musik', 'musik'],
      'SENI-RUPA' => ['seni rupa', 'rupa'],
      'SENI-TARI' => ['seni tari', 'tari'],
      'SENI-TEATER' => ['seni teater', 'teater'],
      'PJOK' => ['pendidikan jasmani', 'pjok'],
      'KKA' => ['koding'],
    ];
    $kodeMaster = [
      'PPKN' => 'PPKN', 'BIN' => 'BIN', 'MTK' => 'MTK',
      'BING' => 'BING', 'IPAS' => 'IPAS', 'PJOK' => 'PJOK',
    ];

    $masters = DB::table('tabel_mapel_master')
      ->whereNull('deleted_at')
      ->orderByRaw('sekolah_id IS NOT NULL')
      ->orderBy('id')
      ->get(['id', 'kode', 'nama', 'nama_sub_mapel', 'grup_induk', 'is_gabungan', 'sekolah_id']);

    $hasil = [];
    foreach ($penanda as $kodeCp => $kata) {
      foreach ($masters as $master) {
        $nama = strtolower(trim(($master->nama ?? '') . ' ' . ($master->nama_sub_mapel ?? '')));
        // Induk payung tidak mewakili satu cabang.
        if (!empty($master->is_gabungan)) {
          continue;
        }
        if (isset($kodeMaster[$kodeCp])
          && strtoupper((string) $master->kode) === $kodeMaster[$kodeCp]) {
          $hasil[$kodeCp] = $master->id;
          break;
        }
        foreach ($kata as $k) {
          if (str_contains($nama, $k)) {
            // Bahasa Indonesia tingkat lanjut bukan mapel SD ini.
            if ($kodeCp === 'BIN' && str_contains($nama, 'lanjut')) {
              continue 2;
            }
            $hasil[$kodeCp] = $master->id;
            break 2;
          }
        }
      }
    }

    return $hasil;
  }

  public function down(): void
  {
    Schema::dropIfExists('capaian_pembelajaran');
  }
};
