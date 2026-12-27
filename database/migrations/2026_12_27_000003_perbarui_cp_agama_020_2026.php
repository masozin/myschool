<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbarui Capaian Pembelajaran enam mata pelajaran agama SD
 * Fase A, B, C ke Keputusan Kepala BKPDM Nomor 020 Tahun
 * 2026 (ditetapkan 11 Juni 2026), yang mengubah CP
 * Pendidikan Agama dan Budi Pekerti dari Keputusan Kepala
 * BSKAP Nomor 046/H/KR/2025. Mata pelajaran lain tidak
 * berubah dan tetap memakai keputusan 046.
 *
 * Dokumen resmi diunduh dari kurikulum.kemendikdasmen.go.id
 * (Salinan Kepka BKPDM No. 020 Tahun 2026, Lampiran I).
 * Datanya ada di database/data/cp-agama-sd-020-2026.json
 * dan diisi di sini supaya hosting mendapatkannya lewat
 * migrasi paket pembaruan, tanpa perintah manual.
 *
 * Aman dijalankan ulang: baris agama lama dari sumber
 * mana pun dibersihkan dulu, lalu baris versi 020
 * dimasukkan, jadi tidak dobel dan elemen lama yang
 * hilang di dokumen baru tidak tertinggal. Pendidikan
 * Kepercayaan terhadap Tuhan Yang Maha Esa tidak ada di
 * dokumen 020; CP-nya ditetapkan terpisah lewat
 * Keputusan Kepala BKPDM Nomor 021 Tahun 2026.
 */
return new class extends Migration
{
  /** Kode mapel agama yang diganti ke versi 020. */
  private array $kodeAgama = ['PAI', 'PAK', 'PAKAT', 'PAH', 'PAB', 'PAKH'];

  public function up(): void
  {
    if (!Schema::hasTable('capaian_pembelajaran')) {
      return;
    }
    if (!Schema::hasColumn('capaian_pembelajaran', 'sidik_unik')) {
      Schema::table('capaian_pembelajaran', function (Blueprint $table) {
        $table->char('sidik_unik', 64)->nullable();
      });
    }

    $berkas = database_path('data/cp-agama-sd-020-2026.json');
    if (!is_file($berkas)) {
      return;
    }
    $baris = json_decode((string) file_get_contents($berkas), true);
    if (!is_array($baris) || $baris === []) {
      return;
    }

    DB::transaction(function () use ($baris) {
      DB::table('capaian_pembelajaran')
        ->whereIn('kode_mapel', $this->kodeAgama)
        ->delete();

      $masterPerKode = $this->masterPerKodeCp();
      $sekarang = now();
      foreach ($baris as $row) {
        DB::table('capaian_pembelajaran')->updateOrInsert(
          ['sidik_unik' => $this->sidik($row)],
          [
            'sumber' => $row['sumber'],
            'kode_mapel' => $row['kode_mapel'],
            'fase' => $row['fase'],
            'elemen' => $row['elemen'],
            'subelemen' => $row['subelemen'] ?? '',
            'nama_mapel' => $row['nama_mapel'],
            'mapel_master_id' => $masterPerKode[$row['kode_mapel']] ?? null,
            'teks' => $row['teks'],
            'urutan' => $row['urutan'] ?? 0,
            'updated_at' => $sekarang,
            'created_at' => $sekarang,
          ]
        );
      }
    });
  }

  /**
   * Sidik keunikan satu baris CP, sama persis dengan migrasi
   * CP pertama: SHA-256 dari sumber, kode mapel, fase,
   * elemen, dan subelemen.
   */
  private function sidik(array $row): string
  {
    return hash('sha256', (string) json_encode([
      $row['sumber'] ?? '',
      $row['kode_mapel'] ?? '',
      $row['fase'] ?? '',
      $row['elemen'] ?? '',
      $row['subelemen'] ?? '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  }

  /**
   * Hubungkan kode mapel CP agama ke master mapel MySchool
   * cabangnya, sama seperti migrasi CP pertama: master
   * bersama didahulukan, induk payung agama tidak dipilih,
   * pemetaan Dapodik tidak disentuh.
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
    ];

    $masters = DB::table('tabel_mapel_master')
      ->whereNull('deleted_at')
      ->orderByRaw('sekolah_id IS NOT NULL')
      ->orderBy('id')
      ->get(['id', 'nama', 'nama_sub_mapel', 'is_gabungan', 'sekolah_id']);

    $hasil = [];
    foreach ($penanda as $kodeCp => $kata) {
      foreach ($masters as $master) {
        if (!empty($master->is_gabungan)) {
          continue;
        }
        $nama = strtolower(trim(($master->nama ?? '') . ' ' . ($master->nama_sub_mapel ?? '')));
        foreach ($kata as $k) {
          if (str_contains($nama, $k)) {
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
    // Baris agama versi 020 dibiarkan; menghapusnya akan
    // menghilangkan CP agama sama sekali.
  }
};
