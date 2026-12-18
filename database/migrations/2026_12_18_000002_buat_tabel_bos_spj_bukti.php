<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Berkas bukti lampiran satu grup transaksi BKU (foto
 * nota, bukti transfer, foto barang, PDF, dsb.) —
 * keputusan pemilik 2026-12-18. Satu grup boleh punya
 * banyak berkas (dibatasi 10 di pengendali, satu berkas
 * maks 1 MB). Berkasnya sendiri disimpan di disk privat
 * (storage/app/private/bukti-bku/...) dan hanya dibuka
 * lewat rute berlogin; tabel ini menyimpan penunjuknya.
 *
 * Grup diidentifikasi teks grup_kunci — kunci yang sama
 * dengan penerima & meta SPJ ("nota:{id}" /
 * "bukti:{no}|{tgl}" / "baris:{id}" / "manual:{id}"),
 * sehingga bukti mengikuti grupnya saat grup manual
 * digabung/dipecah/dibubarkan (pengendali memindahkan
 * grup_kunci-nya bersama penerima).
 *
 * Aman dijalankan ulang: tabel yang sudah ada tidak
 * dibuat lagi dan kolom yang kurang ditambah satu per
 * satu.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('bos_spj_bukti')) {
      Schema::create('bos_spj_bukti', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->string('grup_kunci');
        $table->string('nama_asli');
        $table->string('path');
        $table->string('mime')->nullable();
        $table->unsignedBigInteger('ukuran')->default(0);
        $table->foreignId('diunggah_oleh')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->index(['sekolah_id', 'grup_kunci']);
      });

      return;
    }

    $kolom = [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'grup_kunci' => fn (Blueprint $table) => $table->string('grup_kunci')->default(''),
      'nama_asli' => fn (Blueprint $table) => $table->string('nama_asli')->default('-'),
      'path' => fn (Blueprint $table) => $table->string('path')->default(''),
      'mime' => fn (Blueprint $table) => $table->string('mime')->nullable(),
      'ukuran' => fn (Blueprint $table) => $table->unsignedBigInteger('ukuran')->default(0),
      'diunggah_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('diunggah_oleh')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ];
    foreach ($kolom as $nama => $tambah) {
      if (!Schema::hasColumn('bos_spj_bukti', $nama)) {
        Schema::table('bos_spj_bukti', $tambah);
      }
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('bos_spj_bukti');
  }
};
