<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun orang tua pantau Poin Siswa (keputusan pemilik
 * 2026-12-21): peran tersendiri 'Orang Tua', terpisah
 * dari guru. Satu akun boleh memantau lebih dari satu
 * anak (kakak-adik), termasuk anak di sekolah berbeda:
 * hubungan orang tua-anak disimpan per baris di tabel
 * orang_tua_anak, lengkap dengan sekolah anak itu,
 * karena hak operator dan fitur poin diperiksa per
 * sekolah anak. Hubungan hanya dibuat operator/Admin
 * dari data wali yang ada; orang tua tidak bisa
 * mengklaim anak sendiri.
 *
 * Kolom tambahan:
 * - users.wajib_ganti_sandi: kata sandi awal acak dari
 *   operator wajib diganti saat login pertama.
 * - users.akun_nonaktif: akun yang dinonaktifkan
 *   operator/Admin tidak bisa masuk lagi.
 * - users.no_hp: nomor orang tua untuk keperluan
 *   operator menghubungi (tidak ditampilkan ke siapa
 *   pun selain Admin/Operator sekolah anaknya).
 * - tabel_ptk.no_hp: nomor WhatsApp PTK, dipakai
 *   tombol hubungi wali kelas di pantauan orang tua.
 *   Diisi operator lewat form PTK; kosong berarti
 *   tombolnya tidak tampil, hanya nama wali kelas.
 *
 * Aman dijalankan ulang: peran dibuat hanya bila
 * belum ada, tabel yang sudah ada tidak dibuat lagi
 * dan kolom yang kurang ditambah satu per satu.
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
    Schema::dropIfExists('orang_tua_anak');

    foreach (['wajib_ganti_sandi', 'akun_nonaktif', 'no_hp'] as $kolom) {
      if (Schema::hasTable('users') && Schema::hasColumn('users', $kolom)) {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn($kolom));
      }
    }
    if (Schema::hasTable('tabel_ptk') && Schema::hasColumn('tabel_ptk', 'no_hp')) {
      Schema::table('tabel_ptk', fn (Blueprint $table) => $table->dropColumn('no_hp'));
    }
    // Peran 'Orang Tua' sengaja tidak dihapus: akun
    // yang sudah memakainya tidak boleh kehilangan
    // perannya diam-diam saat migrasi dibatalkan.
  }
};
