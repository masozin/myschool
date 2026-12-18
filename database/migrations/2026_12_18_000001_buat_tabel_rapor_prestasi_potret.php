<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Potret tiga capaian teratas per rombel + semester,
 * disimpan saat finalisasi rapor (keputusan pemilik
 * 2026-12-18) supaya daftar siswa berprestasi halaman
 * publik dan penerima piagam tidak berubah sesudah siswa
 * lulus/keluar atau pindah rombel. Nama siswa dan nama
 * rombel disimpan apa adanya; siswa_id hanya penunjuk
 * pelengkap dan menjadi kosong bila data siswa terhapus.
 *
 * Aman dijalankan ulang: tabel yang sudah ada tidak dibuat
 * lagi, kolom yang kurang ditambah satu per satu, dan
 * indeks unik hanya ditambah bila belum ada.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('rapor_prestasi_potret')) {
      Schema::create('rapor_prestasi_potret', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')->nullable()
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->foreignId('semester_id')
          ->constrained('tabel_semester')->cascadeOnDelete();
        $table->foreignId('rombel_id')
          ->constrained('tabel_rombel')->cascadeOnDelete();
        $table->foreignId('siswa_id')->nullable()
          ->constrained('tabel_siswa')->nullOnDelete();
        $table->unsignedTinyInteger('peringkat');
        $table->string('nama_siswa');
        $table->string('nama_rombel')->nullable();
        $table->decimal('jumlah', 10, 2)->default(0);
        $table->unsignedSmallInteger('mapel')->default(0);
        $table->timestamp('difinalkan_pada')->nullable();
        $table->timestamps();
        $table->unique(
          ['rombel_id', 'semester_id', 'peringkat'],
          'rapor_prestasi_potret_unik'
        );
        $table->index(['sekolah_id', 'semester_id']);
      });

      return;
    }

    $kolom = [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'semester_id' => fn (Blueprint $table) => $table->unsignedBigInteger('semester_id')->nullable(),
      'rombel_id' => fn (Blueprint $table) => $table->unsignedBigInteger('rombel_id')->nullable(),
      'siswa_id' => fn (Blueprint $table) => $table->unsignedBigInteger('siswa_id')->nullable(),
      'peringkat' => fn (Blueprint $table) => $table->unsignedTinyInteger('peringkat')->default(0),
      'nama_siswa' => fn (Blueprint $table) => $table->string('nama_siswa')->default('-'),
      'nama_rombel' => fn (Blueprint $table) => $table->string('nama_rombel')->nullable(),
      'jumlah' => fn (Blueprint $table) => $table->decimal('jumlah', 10, 2)->default(0),
      'mapel' => fn (Blueprint $table) => $table->unsignedSmallInteger('mapel')->default(0),
      'difinalkan_pada' => fn (Blueprint $table) => $table->timestamp('difinalkan_pada')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ];
    foreach ($kolom as $nama => $tambah) {
      if (!Schema::hasColumn('rapor_prestasi_potret', $nama)) {
        Schema::table('rapor_prestasi_potret', $tambah);
      }
    }

    $adaUnik = false;
    if (method_exists(Schema::class, 'getIndexes')) {
      foreach (Schema::getIndexes('rapor_prestasi_potret') as $indeks) {
        if (($indeks['name'] ?? null) === 'rapor_prestasi_potret_unik') {
          $adaUnik = true;
          break;
        }
      }
    }
    if (!$adaUnik) {
      Schema::table('rapor_prestasi_potret', function (Blueprint $table) {
        $table->unique(
          ['rombel_id', 'semester_id', 'peringkat'],
          'rapor_prestasi_potret_unik'
        );
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('rapor_prestasi_potret');
  }
};
