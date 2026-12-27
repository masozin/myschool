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
 *
 * Keunikan baris dijaga kolom sidik_unik (sidik SHA-256 dari
 * sumber, kode mapel, fase, elemen, dan subelemen), bukan
 * kunci gabungan kelima kolom teks itu: gabungannya 3.184
 * byte utf8mb4 dan ditolak MySQL (batas 3.072 byte, galat
 * 1071). Tabel yang sudah terbentuk sebagian dari migrasi
 * yang gagal di titik itu dilengkapi di sini, datanya
 * dipertahankan.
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
        $table->char('sidik_unik', 64)->nullable();
        $table->unsignedSmallInteger('urutan')->default(0);
        $table->timestamps();
        $table->unique('sidik_unik', 'cp_unik_sidik');
        $table->index(['kode_mapel', 'fase', 'urutan'], 'cp_mapel_fase_urutan_idx');
      });
    } else {
      $this->lengkapiTabelSebagian();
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
  }

  /** Sidik keunikan satu baris CP dari kelima kolom kuncinya. */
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
   * Lengkapi tabel yang sudah terbentuk sebagian, misalnya
   * migrasi sebelumnya berhenti saat membuat kunci gabungan
   * yang terlalu panjang: kolom yang belum ada ditambah satu
   * per satu, sidik baris lama diisi, baris dobel persis
   * dibuang menyisakan yang pertama, lalu kunci unik sidik
   * dan indeks tampil dibuat bila belum ada. Kunci gabungan
   * lama dibuang sesudah penggantinya berdiri.
   */
  private function lengkapiTabelSebagian(): void
  {
    $kolom = [
      'kode_mapel' => fn (Blueprint $t) => $t->string('kode_mapel', 30)->default(''),
      'nama_mapel' => fn (Blueprint $t) => $t->string('nama_mapel')->default(''),
      'fase' => fn (Blueprint $t) => $t->string('fase', 1)->default(''),
      'elemen' => fn (Blueprint $t) => $t->string('elemen')->default(''),
      'subelemen' => fn (Blueprint $t) => $t->string('subelemen')->default(''),
      'teks' => fn (Blueprint $t) => $t->text('teks')->nullable(),
      'sumber' => fn (Blueprint $t) => $t->string('sumber')->default(''),
      'sidik_unik' => fn (Blueprint $t) => $t->char('sidik_unik', 64)->nullable(),
      'urutan' => fn (Blueprint $t) => $t->unsignedSmallInteger('urutan')->default(0),
    ];
    foreach ($kolom as $nama => $buat) {
      if (!Schema::hasColumn('capaian_pembelajaran', $nama)) {
        Schema::table('capaian_pembelajaran', $buat);
      }
    }
    if (!Schema::hasColumn('capaian_pembelajaran', 'mapel_master_id')) {
      Schema::table('capaian_pembelajaran', function (Blueprint $table) {
        $table->foreignId('mapel_master_id')->nullable()
          ->constrained('tabel_mapel_master')->nullOnDelete();
      });
    }
    foreach (['created_at', 'updated_at'] as $nama) {
      if (!Schema::hasColumn('capaian_pembelajaran', $nama)) {
        Schema::table('capaian_pembelajaran', function (Blueprint $table) use ($nama) {
          $table->timestamp($nama)->nullable();
        });
      }
    }

    $terlihat = [];
    $barisLama = DB::table('capaian_pembelajaran')
      ->orderBy('id')
      ->get(['id', 'sumber', 'kode_mapel', 'fase', 'elemen', 'subelemen', 'sidik_unik']);
    foreach ($barisLama as $lama) {
      $sidik = $this->sidik([
        'sumber' => $lama->sumber,
        'kode_mapel' => $lama->kode_mapel,
        'fase' => $lama->fase,
        'elemen' => $lama->elemen,
        'subelemen' => $lama->subelemen ?? '',
      ]);
      if (isset($terlihat[$sidik])) {
        DB::table('capaian_pembelajaran')->where('id', $lama->id)->delete();
        continue;
      }
      $terlihat[$sidik] = true;
      if ($lama->sidik_unik !== $sidik) {
        DB::table('capaian_pembelajaran')
          ->where('id', $lama->id)
          ->update(['sidik_unik' => $sidik]);
      }
    }

    $namaIndeks = collect(Schema::getIndexes('capaian_pembelajaran'))
      ->pluck('name')
      ->all();
    if (!in_array('cp_unik_sidik', $namaIndeks, true)) {
      Schema::table('capaian_pembelajaran', function (Blueprint $table) {
        $table->unique('sidik_unik', 'cp_unik_sidik');
      });
    }
    if (in_array('cp_unik_sumber_mapel_fase_elemen', $namaIndeks, true)) {
      Schema::table('capaian_pembelajaran', function (Blueprint $table) {
        $table->dropUnique('cp_unik_sumber_mapel_fase_elemen');
      });
    }
    if (!in_array('cp_mapel_fase_urutan_idx', $namaIndeks, true)) {
      Schema::table('capaian_pembelajaran', function (Blueprint $table) {
        $table->index(['kode_mapel', 'fase', 'urutan'], 'cp_mapel_fase_urutan_idx');
      });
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
