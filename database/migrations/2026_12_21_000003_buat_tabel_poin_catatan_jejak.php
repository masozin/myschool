<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak perubahan Poin Siswa (keputusan pemilik
 * 2026-12-21): setiap catatan poin yang diubah atau
 * dihapus meninggalkan jejak — siapa yang mengubah/
 * menghapus, kapan, dan isi catatan sebelum-sesudah
 * (nama kejadian, kategori, poin, tanggal kejadian,
 * keterangan, foto bukti ada/tidak).
 *
 * Jejak harus selamat dari penghapusan catatannya,
 * jadi catatan_id TIDAK memakai foreign key dan isi
 * catatan disalin utuh ke kolom sebelum_*/sesudah_*.
 * sekolah_id, siswa_id, dan semester_id disimpan di
 * jejak itu sendiri supaya riwayat siswa tetap bisa
 * menampilkan jejak catatan yang sudah terhapus.
 * Nama pelaku, nama pencatat, dan nama siswa ikut
 * disalin supaya jejak tetap terbaca walaupun akun
 * atau data siswanya berubah sesudahnya.
 *
 * Foto bukti catatan yang dihapus tetap dihapus
 * berkasnya seperti sebelumnya; jejak hanya menyebut
 * foto itu ada atau tidak, bukan menyimpan fotonya.
 *
 * Aman dijalankan ulang: tabel yang sudah ada tidak
 * dibuat lagi dan kolom yang kurang ditambah satu
 * per satu.
 */
return new class extends Migration
{
  public function up(): void
  {
    $this->buatTabel('poin_catatan_jejak', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')
        ->constrained('tabel_sekolah')->cascadeOnDelete();
      // Siswa pemilik catatan sesudah perubahan (untuk
      // hapus: siswa pemilik catatan yang dihapus).
      $table->foreignId('siswa_id')
        ->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('semester_id')
        ->constrained('tabel_semester')->cascadeOnDelete();
      // Tanpa foreign key: jejak tidak boleh ikut
      // terhapus bersama catatannya.
      $table->unsignedBigInteger('catatan_id')->nullable();
      // 'ubah' atau 'hapus'.
      $table->string('aksi', 20);
      $table->foreignId('dilakukan_oleh')->nullable()
        ->constrained('users')->nullOnDelete();
      $table->string('nama_pelaku')->nullable();
      // Pencatat asli catatan, untuk hak lihat guru
      // atas jejak catatannya sendiri.
      $table->foreignId('dicatat_oleh')->nullable()
        ->constrained('users')->nullOnDelete();
      $table->string('nama_pencatat')->nullable();
      // Perpindahan siswa saat catatan diubah.
      $table->unsignedBigInteger('sebelum_siswa_id')->nullable();
      $table->string('sebelum_nama_siswa')->nullable();
      $table->string('sesudah_nama_siswa')->nullable();
      // Isi catatan sebelum diubah/dihapus.
      $table->string('sebelum_nama_kejadian')->nullable();
      $table->string('sebelum_kategori', 20)->nullable();
      $table->unsignedInteger('sebelum_poin')->nullable();
      $table->date('sebelum_tanggal')->nullable();
      $table->text('sebelum_keterangan')->nullable();
      $table->boolean('sebelum_ada_bukti')->default(false);
      // Isi catatan sesudah diubah; kosong untuk hapus.
      $table->string('sesudah_nama_kejadian')->nullable();
      $table->string('sesudah_kategori', 20)->nullable();
      $table->unsignedInteger('sesudah_poin')->nullable();
      $table->date('sesudah_tanggal')->nullable();
      $table->text('sesudah_keterangan')->nullable();
      $table->boolean('sesudah_ada_bukti')->nullable();
      $table->timestamps();
      $table->index(['sekolah_id', 'siswa_id', 'semester_id']);
      $table->index('catatan_id');
    }, [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'siswa_id' => fn (Blueprint $table) => $table->unsignedBigInteger('siswa_id')->nullable(),
      'semester_id' => fn (Blueprint $table) => $table->unsignedBigInteger('semester_id')->nullable(),
      'catatan_id' => fn (Blueprint $table) => $table->unsignedBigInteger('catatan_id')->nullable(),
      'aksi' => fn (Blueprint $table) => $table->string('aksi', 20)->default('ubah'),
      'dilakukan_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('dilakukan_oleh')->nullable(),
      'nama_pelaku' => fn (Blueprint $table) => $table->string('nama_pelaku')->nullable(),
      'dicatat_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('dicatat_oleh')->nullable(),
      'nama_pencatat' => fn (Blueprint $table) => $table->string('nama_pencatat')->nullable(),
      'sebelum_siswa_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sebelum_siswa_id')->nullable(),
      'sebelum_nama_siswa' => fn (Blueprint $table) => $table->string('sebelum_nama_siswa')->nullable(),
      'sesudah_nama_siswa' => fn (Blueprint $table) => $table->string('sesudah_nama_siswa')->nullable(),
      'sebelum_nama_kejadian' => fn (Blueprint $table) => $table->string('sebelum_nama_kejadian')->nullable(),
      'sebelum_kategori' => fn (Blueprint $table) => $table->string('sebelum_kategori', 20)->nullable(),
      'sebelum_poin' => fn (Blueprint $table) => $table->unsignedInteger('sebelum_poin')->nullable(),
      'sebelum_tanggal' => fn (Blueprint $table) => $table->date('sebelum_tanggal')->nullable(),
      'sebelum_keterangan' => fn (Blueprint $table) => $table->text('sebelum_keterangan')->nullable(),
      'sebelum_ada_bukti' => fn (Blueprint $table) => $table->boolean('sebelum_ada_bukti')->default(false),
      'sesudah_nama_kejadian' => fn (Blueprint $table) => $table->string('sesudah_nama_kejadian')->nullable(),
      'sesudah_kategori' => fn (Blueprint $table) => $table->string('sesudah_kategori', 20)->nullable(),
      'sesudah_poin' => fn (Blueprint $table) => $table->unsignedInteger('sesudah_poin')->nullable(),
      'sesudah_tanggal' => fn (Blueprint $table) => $table->date('sesudah_tanggal')->nullable(),
      'sesudah_keterangan' => fn (Blueprint $table) => $table->text('sesudah_keterangan')->nullable(),
      'sesudah_ada_bukti' => fn (Blueprint $table) => $table->boolean('sesudah_ada_bukti')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ]);
  }

  /** Buat tabel bila belum ada; bila sudah, lengkapi kolomnya. */
  private function buatTabel(string $nama, callable $buat, array $kolom): void
  {
    if (!Schema::hasTable($nama)) {
      Schema::create($nama, $buat);

      return;
    }

    foreach ($kolom as $kolomNama => $tambah) {
      if (!Schema::hasColumn($nama, $kolomNama)) {
        Schema::table($nama, $tambah);
      }
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('poin_catatan_jejak');
  }
};
