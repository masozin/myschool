<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi perbaikan (2026-12-21): di hosting, tabel
 * orang_tua_anak dari migrasi 000004 tidak terbentuk
 * (migrasi tidak jalan atau tercatat tanpa jalan),
 * sehingga halaman Akun Orang Tua galat.
 *
 * Migrasi ini memastikan SEMUA yang seharusnya dibuat
 * migrasi 000003 (jejak Poin Siswa) dan 000004 (akun
 * orang tua) benar-benar ada, dengan definisi persis
 * dari migrasi aslinya: tabel poin_catatan_jejak,
 * tabel orang_tua_anak, kolom users.wajib_ganti_sandi,
 * users.akun_nonaktif, users.no_hp, tabel_ptk.no_hp,
 * dan peran 'Orang Tua'.
 *
 * Idempoten dan tidak menghapus data: yang sudah ada
 * dilewati, kolom yang kurang ditambah satu per satu.
 * Migrasi lama tidak diubah.
 */
return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('roles')) {
      \Spatie\Permission\Models\Role::firstOrCreate([
        'name' => 'Orang Tua',
        'guard_name' => 'web',
      ]);
    }

    $this->tambahKolom('users', 'wajib_ganti_sandi',
      fn (Blueprint $table) => $table->boolean('wajib_ganti_sandi')->default(false));
    $this->tambahKolom('users', 'akun_nonaktif',
      fn (Blueprint $table) => $table->boolean('akun_nonaktif')->default(false));
    $this->tambahKolom('users', 'no_hp',
      fn (Blueprint $table) => $table->string('no_hp', 30)->nullable());
    $this->tambahKolom('tabel_ptk', 'no_hp',
      fn (Blueprint $table) => $table->string('no_hp', 30)->nullable());

    $this->buatTabel('orang_tua_anak', function (Blueprint $table) {
      $table->id();
      $table->foreignId('user_id')
        ->constrained('users')->cascadeOnDelete();
      $table->foreignId('siswa_id')
        ->constrained('tabel_siswa')->cascadeOnDelete();
      // Sekolah anak saat hubungan dibuat: lingkup
      // operator yang mengelola dan pemeriksaan fitur
      // poin per sekolah anak.
      $table->foreignId('sekolah_id')
        ->constrained('tabel_sekolah')->cascadeOnDelete();
      // Ayah / Ibu / Wali / Lainnya, sesuai data wali.
      $table->string('hubungan', 30)->nullable();
      $table->foreignId('dibuat_oleh')->nullable()
        ->constrained('users')->nullOnDelete();
      $table->timestamps();
      $table->unique(['user_id', 'siswa_id', 'sekolah_id'], 'orang_tua_anak_unik');
      $table->index(['sekolah_id', 'siswa_id']);
    }, [
      'user_id' => fn (Blueprint $table) => $table->unsignedBigInteger('user_id')->nullable(),
      'siswa_id' => fn (Blueprint $table) => $table->unsignedBigInteger('siswa_id')->nullable(),
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'hubungan' => fn (Blueprint $table) => $table->string('hubungan', 30)->nullable(),
      'dibuat_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('dibuat_oleh')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ]);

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

  /** Tambah satu kolom bila tabelnya ada dan kolomnya belum. */
  private function tambahKolom(string $tabel, string $kolom, callable $tambah): void
  {
    if (Schema::hasTable($tabel) && !Schema::hasColumn($tabel, $kolom)) {
      Schema::table($tabel, $tambah);
    }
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
    // Sengaja kosong: ini migrasi perbaikan. Membatalkan
    // migrasi ini tidak boleh menghapus tabel, kolom,
    // peran, atau data yang sudah terisi.
  }
};
