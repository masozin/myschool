<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sistem Poin Siswa (keputusan pemilik 2026-12-19):
 * poin prestasi dan poin pelanggaran dua kantong
 * terpisah, tidak dicampur jadi satu angka.
 *
 * - poin_jenis: daftar jenis prestasi/pelanggaran per
 *   sekolah yang diatur Admin/Operator (nama, kategori,
 *   nilai poin, aktif/nonaktif). Contoh awal dibuat
 *   pengendali saat sekolah pertama kali membuka
 *   halamannya, bukan di migrasi ini.
 * - poin_pengaturan: batas tindak lanjut pelanggaran
 *   per sekolah (wali kelas, guru BK, orang tua).
 *   Barisnya juga penanda contoh awal sudah dibuat.
 * - poin_catatan: kejadian yang dicatat guru. Menempel
 *   ke siswa (bukan keanggotaan rombel) supaya pindah
 *   rombel tidak menghapus riwayat; rombel saat kejadian
 *   disimpan sebagai keterangan. Kategori, nama
 *   kejadian, dan nilai poin dibekukan saat dicatat,
 *   jadi mengubah jenis sesudahnya tidak mengubah
 *   riwayat lama. Foto bukti disimpan di disk privat
 *   (storage/app/private/bukti-poin/...) maks 1 MB.
 *
 * Kode fitur 'sistem-point' sudah ada di FiturSeeder
 * sejak lama tetapi belum ada halamannya; migrasi ini
 * mendaftarkan baris fiturnya dan mengaktifkannya untuk
 * sekolah yang sudah ada (Admin dapat menonaktifkannya
 * per sekolah dari Data Sekolah seperti fitur lain).
 *
 * Aman dijalankan ulang: tabel yang sudah ada tidak
 * dibuat lagi dan kolom yang kurang ditambah satu per
 * satu.
 */
return new class extends Migration
{
  public function up(): void
  {
    $this->buatTabel('poin_jenis', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')
        ->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->string('kategori', 20);
      $table->string('nama');
      $table->unsignedInteger('poin')->default(0);
      $table->boolean('aktif')->default(true);
      $table->timestamps();
      $table->index(['sekolah_id', 'kategori', 'aktif']);
    }, [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'kategori' => fn (Blueprint $table) => $table->string('kategori', 20)->default('prestasi'),
      'nama' => fn (Blueprint $table) => $table->string('nama')->default('-'),
      'poin' => fn (Blueprint $table) => $table->unsignedInteger('poin')->default(0),
      'aktif' => fn (Blueprint $table) => $table->boolean('aktif')->default(true),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ]);

    $this->buatTabel('poin_pengaturan', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')->unique()
        ->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->unsignedInteger('batas_wali_kelas')->default(50);
      $table->unsignedInteger('batas_guru_bk')->default(100);
      $table->unsignedInteger('batas_orang_tua')->default(150);
      $table->timestamps();
    }, [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'batas_wali_kelas' => fn (Blueprint $table) => $table->unsignedInteger('batas_wali_kelas')->default(50),
      'batas_guru_bk' => fn (Blueprint $table) => $table->unsignedInteger('batas_guru_bk')->default(100),
      'batas_orang_tua' => fn (Blueprint $table) => $table->unsignedInteger('batas_orang_tua')->default(150),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ]);

    $this->buatTabel('poin_catatan', function (Blueprint $table) {
      $table->id();
      $table->foreignId('sekolah_id')
        ->constrained('tabel_sekolah')->cascadeOnDelete();
      $table->foreignId('siswa_id')
        ->constrained('tabel_siswa')->cascadeOnDelete();
      $table->foreignId('semester_id')
        ->constrained('tabel_semester')->cascadeOnDelete();
      $table->foreignId('jenis_id')->nullable()
        ->constrained('poin_jenis')->nullOnDelete();
      $table->string('kategori', 20);
      $table->string('nama_kejadian');
      $table->unsignedInteger('poin')->default(0);
      $table->date('tanggal');
      $table->text('keterangan')->nullable();
      $table->foreignId('rombel_id')->nullable()
        ->constrained('tabel_rombel')->nullOnDelete();
      $table->string('nama_rombel')->nullable();
      $table->string('bukti_path')->nullable();
      $table->string('bukti_nama')->nullable();
      $table->foreignId('dicatat_oleh')->nullable()
        ->constrained('users')->nullOnDelete();
      $table->timestamps();
      $table->index(['sekolah_id', 'semester_id']);
      $table->index(['siswa_id', 'semester_id']);
    }, [
      'sekolah_id' => fn (Blueprint $table) => $table->unsignedBigInteger('sekolah_id')->nullable(),
      'siswa_id' => fn (Blueprint $table) => $table->unsignedBigInteger('siswa_id')->nullable(),
      'semester_id' => fn (Blueprint $table) => $table->unsignedBigInteger('semester_id')->nullable(),
      'jenis_id' => fn (Blueprint $table) => $table->unsignedBigInteger('jenis_id')->nullable(),
      'kategori' => fn (Blueprint $table) => $table->string('kategori', 20)->default('prestasi'),
      'nama_kejadian' => fn (Blueprint $table) => $table->string('nama_kejadian')->default('-'),
      'poin' => fn (Blueprint $table) => $table->unsignedInteger('poin')->default(0),
      'tanggal' => fn (Blueprint $table) => $table->date('tanggal')->nullable(),
      'keterangan' => fn (Blueprint $table) => $table->text('keterangan')->nullable(),
      'rombel_id' => fn (Blueprint $table) => $table->unsignedBigInteger('rombel_id')->nullable(),
      'nama_rombel' => fn (Blueprint $table) => $table->string('nama_rombel')->nullable(),
      'bukti_path' => fn (Blueprint $table) => $table->string('bukti_path')->nullable(),
      'bukti_nama' => fn (Blueprint $table) => $table->string('bukti_nama')->nullable(),
      'dicatat_oleh' => fn (Blueprint $table) => $table->unsignedBigInteger('dicatat_oleh')->nullable(),
      'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
      'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
    ]);

    $this->daftarkanFitur();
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

  /** Daftarkan fitur sistem-point dan aktifkan untuk sekolah lama. */
  private function daftarkanFitur(): void
  {
    if (!Schema::hasTable('tabel_fitur')) {
      return;
    }

    DB::table('tabel_fitur')->insertOrIgnore([
      'kode' => 'sistem-point',
      'nama' => 'Poin Siswa',
      'deskripsi' => 'Poin prestasi dan poin pelanggaran siswa per semester',
      'created_at' => now(),
      'updated_at' => now(),
    ]);
    // Nama lama di seeder "Sistem Point" disamakan.
    DB::table('tabel_fitur')
      ->where('kode', 'sistem-point')
      ->update(['nama' => 'Poin Siswa', 'updated_at' => now()]);

    if (!Schema::hasTable('tabel_fitur_sekolah') || !Schema::hasTable('tabel_sekolah')) {
      return;
    }

    $fiturId = DB::table('tabel_fitur')->where('kode', 'sistem-point')->value('id');
    if (!$fiturId) {
      return;
    }

    foreach (DB::table('tabel_sekolah')->pluck('id') as $sekolahId) {
      DB::table('tabel_fitur_sekolah')->insertOrIgnore([
        'sekolah_id' => $sekolahId,
        'fitur_id' => $fiturId,
        'aktif' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ]);
      // FiturHelper meng-cache hasil per sekolah 5 menit.
      Cache::forget("fitur_{$sekolahId}_sistem-point");
      Cache::forget("fitur_{$sekolahId}_semua");
    }
  }

  public function down(): void
  {
    Schema::dropIfExists('poin_catatan');
    Schema::dropIfExists('poin_pengaturan');
    Schema::dropIfExists('poin_jenis');

    if (Schema::hasTable('tabel_fitur')) {
      // Baris tabel_fitur_sekolah ikut terhapus cascade.
      DB::table('tabel_fitur')->where('kode', 'sistem-point')->delete();
    }
  }
};
