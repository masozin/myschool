<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Isian penyetoran Rekon Pajak SPJ BOS: tanggal
 * bayar, nomor NTPN, ID billing, dan kode e-Bupot
 * per jenis pajak per grup belanja. Satu baris untuk
 * satu pasangan grup dan jenis pajak; grup memakai
 * grup_kunci yang sama dengan penerima, meta grup,
 * dan bukti BKU, sehingga isian tetap menempel
 * sesudah sinkron ulang ARKAS.
 *
 * Aman dijalankan ulang: tabel yang sudah ada tidak
 * dibuat lagi, kolom yang kurang ditambah satu per
 * satu, dan indeks unik hanya dibuat bila belum ada.
 * Panjang kunci unik: sekolah_id 8 byte, grup_kunci
 * 255 huruf kali 4 byte, jenis_pajak 20 huruf kali
 * 4 byte, total 1.108 byte, jauh di bawah batas
 * MySQL 3.072 byte.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (!Schema::hasTable('bos_spj_rekon_pajak')) {
      Schema::create('bos_spj_rekon_pajak', function (Blueprint $table) {
        $table->id();
        $table->foreignId('sekolah_id')
          ->constrained('tabel_sekolah')->cascadeOnDelete();
        $table->string('grup_kunci');
        $table->string('jenis_pajak', 20);
        $table->date('tanggal_bayar')->nullable();
        $table->string('nomor_ntpn', 100)->nullable();
        $table->string('id_billing', 100)->nullable();
        $table->string('kode_ebupot', 100)->nullable();
        $table->foreignId('diisi_oleh')->nullable()
          ->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->unique(
          ['sekolah_id', 'grup_kunci', 'jenis_pajak'],
          'bos_spj_rekon_pajak_unik'
        );
      });

      return;
    }

    $kolom = [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'grup_kunci' => fn (Blueprint $table) => $table->string('grup_kunci')->default(''),
      'jenis_pajak' => fn (Blueprint $table) => $table->string('jenis_pajak', 20)->default(''),
      'tanggal_bayar' => fn (Blueprint $table) => $table->date('tanggal_bayar')->nullable(),
      'nomor_ntpn' => fn (Blueprint $table) => $table->string('nomor_ntpn', 100)->nullable(),
      'id_billing' => fn (Blueprint $table) => $table->string('id_billing', 100)->nullable(),
      'kode_ebupot' => fn (Blueprint $table) => $table->string('kode_ebupot', 100)->nullable(),
      'diisi_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('diisi_oleh')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ];
    foreach ($kolom as $nama => $tambah) {
      if (!Schema::hasColumn('bos_spj_rekon_pajak', $nama)) {
        Schema::table('bos_spj_rekon_pajak', $tambah);
      }
    }
    if (!Schema::hasIndex('bos_spj_rekon_pajak', 'bos_spj_rekon_pajak_unik')) {
      Schema::table('bos_spj_rekon_pajak', function (Blueprint $table) {
        $table->unique(
          ['sekolah_id', 'grup_kunci', 'jenis_pajak'],
          'bos_spj_rekon_pajak_unik'
        );
      });
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('bos_spj_rekon_pajak');
  }
};
