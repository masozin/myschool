<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perangkat Pembelajaran tahap 2: rencana pembelajaran
 * mendalam dan asesmen per TP.
 *
 * Satu TP bank rapor (rapor_target_capaian) mempunyai
 * paling banyak satu rencana, disimpan di tabel
 * perangkat_rencana: tujuan, profil lulusan, kegiatan
 * awal, inti, dan penutup, serta asesmennya (bentuk,
 * uraian, rubrik). Rencana mengikuti TP-nya, jadi TP
 * yang sama pada tingkat dan mata pelajaran yang sama
 * memakai rencana yang sama, sama seperti bank TP rapor
 * itu sendiri. Asesmen di rencana dapat dijadikan
 * penilaian sumatif pengampu dari halaman perangkat,
 * sehingga guru tidak menulis TP dua kali.
 *
 * Aman dijalankan ulang dari keadaan sebagian: tabel
 * yang sudah ada dilengkapi kolom yang kurang satu per
 * satu. Kunci unik target_id satu kolom angka 8 byte,
 * jauh di bawah batas MySQL 3.072 byte.
 */
return new class extends Migration
{
  /** Kolom teks rencana: nama kolom dan jenisnya. */
  private array $kolomTeks = [
    'tujuan' => 'text',
    'profil_lulusan' => 'string',
    'kegiatan_awal' => 'text',
    'kegiatan_inti' => 'text',
    'kegiatan_penutup' => 'text',
    'asesmen_bentuk' => 'string',
    'asesmen_teks' => 'text',
    'rubrik' => 'text',
  ];

  public function up(): void
  {
    if (!Schema::hasTable('perangkat_rencana')) {
      Schema::create('perangkat_rencana', function (Blueprint $table) {
        $table->id();
        $table->foreignId('target_id')
          ->constrained('rapor_target_capaian')
          ->cascadeOnDelete();
        $table->text('tujuan')->nullable();
        $table->string('profil_lulusan', 500)->nullable();
        $table->text('kegiatan_awal')->nullable();
        $table->text('kegiatan_inti')->nullable();
        $table->text('kegiatan_penutup')->nullable();
        $table->string('asesmen_bentuk', 120)->nullable();
        $table->text('asesmen_teks')->nullable();
        $table->text('rubrik')->nullable();
        $table->unsignedBigInteger('dibuat_oleh')->nullable();
        $table->timestamps();
        $table->unique('target_id', 'perangkat_rencana_target_unik');
      });

      return;
    }

    // Tabel terbentuk sebagian pada jalan sebelumnya:
    // lengkapi kolom yang kurang tanpa membuang isinya.
    foreach ($this->kolomTeks as $kolom => $jenis) {
      if (!Schema::hasColumn('perangkat_rencana', $kolom)) {
        Schema::table('perangkat_rencana', function (Blueprint $table) use ($kolom, $jenis) {
          if ($jenis === 'string') {
            $table->string($kolom, $kolom === 'asesmen_bentuk' ? 120 : 500)->nullable();
          } else {
            $table->text($kolom)->nullable();
          }
        });
      }
    }
    if (!Schema::hasColumn('perangkat_rencana', 'dibuat_oleh')) {
      Schema::table('perangkat_rencana', function (Blueprint $table) {
        $table->unsignedBigInteger('dibuat_oleh')->nullable();
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('perangkat_rencana');
  }
};
