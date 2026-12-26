<?php

namespace Tests\Feature;

use App\Models\Fitur;
use App\Models\Kurikulum;
use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporKelasEkskul;
use App\Models\RaporKokuKelompok;
use App\Models\RaporPengaturan;
use App\Models\RaporTp;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Models\Skhu;
use App\Models\Skl;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji keamanan dua sekolah (audit 2026-12-21, celah 1, 2, 4, 6).
 *
 * Operator Sekolah A mencoba membuka dan mengubah data Sekolah B
 * pada modul siswa, SKL, SKHU, ekskul, kokurikuler, pengaturan
 * rapor, bank TP, dan anggota rombel. Semuanya harus ditolak dan
 * data Sekolah B tidak boleh berubah. Ditambah uji positif data
 * sekolah sendiri, pendaftaran akun mandiri yang mati, larangan
 * operator memberi jabatan berkuasa, dan cek kelulusan publik
 * yang wajib NISN + tanggal lahir.
 *
 * CARA MENJALANKAN (lokal, PowerShell, satu perintah per baris):
 * Buat dulu database KOSONG bernama myschool_testing
 * (mis. lewat phpMyAdmin), lalu:
 *
 *   $env:DB_CONNECTION = "mysql"
 *   $env:DB_DATABASE = "myschool_testing"
 *   php artisan test --filter=KeamananDuaSekolahTest
 *
 * Kenapa bukan sqlite :memory: dari phpunit.xml: beberapa migrasi
 * memakai sintaks khusus MySQL tanpa penjaga driver (UPDATE ...
 * JOIN pada 2026_11_06_000003, 2026_11_06_000005,
 * 2026_11_07_000005, 2026_12_06_000001, 2026_12_13_000003, plus
 * information_schema dan MONTH()), sehingga migrate:fresh di
 * sqlite pasti berhenti di tengah. Test ini karena itu memakai
 * database MySQL testing TERPISAH.
 *
 * RefreshDatabase menjalankan migrate:fresh pada database yang
 * ditunjuk env di atas, jadi JANGAN pernah mengarahkannya ke
 * database asli. Sebagai pengaman, setUp() melewati (skip) test
 * ini bila DB_CONNECTION bukan mysql atau nama databasenya tidak
 * mengandung kata "test".
 */
class KeamananDuaSekolahTest extends TestCase
{
  use RefreshDatabase;

  private Semester $semester;
  private Sekolah $sekolahA;
  private Sekolah $sekolahB;
  private User $operatorA;
  private User $operatorB;
  private User $guruA;
  private Ptk $ptkGuruA;
  private Siswa $siswaA;
  private Siswa $siswaB;
  private Rombel $rombelA;
  private Rombel $rombelB;
  private RombelAnggota $anggotaB;
  private Skl $sklB;
  private Skhu $skhuB;
  private RaporKelasEkskul $kelasEkskulB;
  private RaporKokuKelompok $kelompokB;
  private RaporTp $tpB;

  protected function setUp(): void
  {
    // Pengaman sebelum RefreshDatabase menyentuh database apa pun:
    // hanya jalan di MySQL testing terpisah (lihat kepala berkas).
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji dua sekolah butuh database MySQL testing terpisah '
        . '(migrasi memakai sintaks MySQL, sqlite tidak bisa). '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi; '
        . 'lihat komentar di kepala berkas test ini.'
      );
    }

    parent::setUp();

    $this->siapkanDuaSekolah();
  }

  /** Operator Sekolah A masuk, dengan semester sesi = semester aktif. */
  private function loginOperatorA(): void
  {
    $this->actingAs($this->operatorA);
    $this->withSession(['semester_id' => $this->semester->id]);
  }

  private function siapkanDuaSekolah(): void
  {
    foreach (['Admin', 'Kepala Sekolah', 'Operator Sekolah', 'Guru'] as $peran) {
      Role::firstOrCreate(['name' => $peran, 'guard_name' => 'web']);
    }

    // Satu semester Genap aktif: semester kelulusan SKL/SKHU adalah
    // semester ini sendiri dan angkatannya belum terkunci.
    $this->semester = Semester::create([
      'kode_semester' => '20252',
      'semester' => 'Genap',
      'tahun_pelajaran' => '2025/2026',
      'is_active' => true,
    ]);

    $kurikulum = Kurikulum::create([
      'kode' => 'MERDEKA',
      'nama' => 'Kurikulum Merdeka',
      'tahun_berlaku' => 2022,
    ]);

    // Kode fitur unik: ambil baris yang sudah ada
    // (mis. dari migrasi/seeder), jangan buat lagi.
    $fiturSkl = Fitur::firstOrCreate(['kode' => 'skl'], ['nama' => 'SKL']);
    $fiturSkhu = Fitur::firstOrCreate(['kode' => 'skhu'], ['nama' => 'SKHU']);

    $this->sekolahA = $this->buatSekolah('11111111', 'SD Sekolah A', [$fiturSkl, $fiturSkhu]);
    $this->sekolahB = $this->buatSekolah('22222222', 'SD Sekolah B', [$fiturSkl, $fiturSkhu]);

    [$this->operatorA] = $this->buatPengguna('Operator Sekolah A', 'Operator Sekolah', $this->sekolahA);
    [$this->operatorB] = $this->buatPengguna('Operator Sekolah B', 'Operator Sekolah', $this->sekolahB);
    [$this->guruA, $this->ptkGuruA] = $this->buatPengguna('Guru Sekolah A', 'Guru', $this->sekolahA);
    [, $ptkGuruB] = $this->buatPengguna('Guru Sekolah B', 'Guru', $this->sekolahB);

    $this->siswaA = $this->buatSiswa(
      'Siswa Milik Sekolah A',
      '1000000001',
      '2013-05-17',
      'Ayah Rahasia Sekolah A',
      $this->sekolahA
    );
    $this->siswaB = $this->buatSiswa(
      'Siswa Milik Sekolah B',
      '1000000002',
      '2013-08-21',
      'Ayah Rahasia Sekolah B',
      $this->sekolahB
    );

    $this->rombelA = Rombel::create([
      'nama_rombel' => '6.A',
      'tingkat' => 6,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $this->ptkGuruA->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    $this->rombelB = Rombel::create([
      'nama_rombel' => '6.B',
      'tingkat' => 6,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruB->id,
      'sekolah_id' => $this->sekolahB->id,
    ]);

    RombelAnggota::create([
      'siswa_id' => $this->siswaA->id,
      'rombel_id' => $this->rombelA->id,
      'semester_id' => $this->semester->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    $this->anggotaB = RombelAnggota::create([
      'siswa_id' => $this->siswaB->id,
      'rombel_id' => $this->rombelB->id,
      'semester_id' => $this->semester->id,
      'sekolah_id' => $this->sekolahB->id,
    ]);

    // SKL Sekolah A sudah disetujui: bahan uji cek kelulusan publik.
    Skl::create([
      'siswa_id' => $this->siswaA->id,
      'sekolah_id' => $this->sekolahA->id,
      'semester_id' => $this->semester->id,
      'nomor_skl' => 'SKL-A-001',
      'status' => 'disetujui',
    ]);
    $this->sklB = Skl::create([
      'siswa_id' => $this->siswaB->id,
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'nomor_skl' => 'SKL-B-001',
      'status' => 'draft',
    ]);

    $this->skhuB = Skhu::create([
      'siswa_id' => $this->siswaB->id,
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'nomor_surat' => 'SKHU-B-001',
      'status' => 'draft',
    ]);

    $ekskulB = RaporEkskul::create([
      'sekolah_id' => $this->sekolahB->id,
      'nama' => 'Pramuka',
      'urutan' => 1,
      'aktif' => true,
    ]);
    $this->kelasEkskulB = RaporKelasEkskul::create([
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'ekskul_id' => $ekskulB->id,
      'rombel_id' => null,
      'nama' => 'Pramuka Sekolah B',
      'pembina_ptk_id' => $ptkGuruB->id,
    ]);

    $this->kelompokB = RaporKokuKelompok::create([
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'nama' => 'Kelompok Kokurikuler B',
      'koordinator_ptk_id' => $ptkGuruB->id,
    ]);

    RaporPengaturan::create([
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'tanggal_rapor' => '2026-06-20',
      'tempat' => 'Kota Sekolah B',
    ]);

    $kelompokMapelId = DB::table('tabel_mapel_kelompok')->insertGetId([
      'kode' => 'NASIONAL',
      'nama' => 'Muatan Nasional',
      'urutan' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);
    $mapelMasterId = DB::table('tabel_mapel_master')->insertGetId([
      'kode' => 'MTK',
      'mapel_kelompok_id' => $kelompokMapelId,
      'nama' => 'Matematika',
      'is_aktif' => true,
      'created_at' => now(),
      'updated_at' => now(),
    ]);
    $this->tpB = RaporTp::create([
      'sekolah_id' => $this->sekolahB->id,
      'mapel_master_id' => $mapelMasterId,
      'fase' => 'C',
      'tingkat' => 6,
      'semester_ke' => 2,
      'urutan' => 0,
      'teks' => 'TP milik Sekolah B',
      'ringkasan' => 'Ringkasan TP Sekolah B',
    ]);
  }

  /** @param  array<int, Fitur>  $fiturs */
  private function buatSekolah(string $npsn, string $nama, array $fiturs): Sekolah
  {
    $sekolah = Sekolah::create(['npsn' => $npsn, 'jenjang' => 'SD']);
    $sekolah->sekolahDetail()->create([
      'semester_id' => $this->semester->id,
      'nama_sekolah' => $nama,
      'kepala_sekolah' => 'Kepala ' . $nama,
    ]);
    foreach ($fiturs as $fitur) {
      DB::table('tabel_fitur_sekolah')->updateOrInsert(
        ['sekolah_id' => $sekolah->id, 'fitur_id' => $fitur->id], [
        'sekolah_id' => $sekolah->id,
        'fitur_id' => $fitur->id,
        'aktif' => true,
        'created_at' => now(),
        'updated_at' => now(),
      ]);
    }

    return $sekolah;
  }

  /** @return array{0: User, 1: Ptk} */
  private function buatPengguna(string $nama, string $jabatan, Sekolah $sekolah): array
  {
    $user = User::factory()->create(['name' => $nama]);
    $user->assignRole($jabatan);
    $ptk = Ptk::create([
      'nama_ptk' => $nama,
      'jenis_kelamin' => 'L',
      'jabatan' => $jabatan,
      'sekolah_id' => $sekolah->id,
      'user_id' => $user->id,
    ]);

    return [$user, $ptk];
  }

  private function buatSiswa(
    string $nama,
    string $nisn,
    string $tglLahir,
    string $namaAyah,
    Sekolah $sekolah
  ): Siswa {
    $siswa = Siswa::create([
      'nama_siswa' => $nama,
      'nisn' => $nisn,
      'jenis_kelamin' => 'L',
      'tempat_lahir' => 'Kota Uji',
      'tgl_lahir' => $tglLahir,
      'agama' => 'Islam',
      'alamat' => 'Jalan Uji Nomor 1',
      'nama_ayah' => $namaAyah,
      'nama_ibu' => 'Ibu ' . $nama,
      'status' => 'aktif',
    ]);
    SiswaRegistrasi::create([
      'siswa_id' => $siswa->id,
      'sekolah_id' => $sekolah->id,
      'nis' => 'NIS-' . $nisn,
      'tingkat' => '6',
      'status' => 'aktif',
    ]);

    return $siswa;
  }

  // ── Siswa ────────────────────────────────────────────────────

  #[Test]
  public function siswa_sekolah_lain_tidak_bisa_dibuka_dan_diubah(): void
  {
    $this->loginOperatorA();

    $this->get("/siswa/{$this->siswaB->id}/show")
      ->assertNotFound()
      ->assertDontSee('Siswa Milik Sekolah B');

    $this->getJson("/siswa/{$this->siswaB->id}/edit")
      ->assertNotFound();

    $this->putJson("/siswa/{$this->siswaB->id}", [
      'nama_siswa' => 'Nama Diubah Paksa',
    ])->assertNotFound();

    $this->assertDatabaseHas('tabel_siswa', [
      'id' => $this->siswaB->id,
      'nama_siswa' => 'Siswa Milik Sekolah B',
    ]);
  }

  #[Test]
  public function siswa_sekolah_sendiri_tetap_bisa_dibuka(): void
  {
    $this->loginOperatorA();

    // Jalur baca JSON formulir edit siswa sendiri tetap terbuka.
    $this->getJson("/siswa/{$this->siswaA->id}/edit")
      ->assertOk()
      ->assertJsonPath('status', 'success')
      ->assertJsonPath('data.nama_siswa', 'Siswa Milik Sekolah A');

    // Daftar anggota rombel sendiri juga tetap terbuka.
    $this->getJson("/anggota-rombel/{$this->rombelA->id}/list")
      ->assertOk()
      ->assertJsonPath('anggota.0.siswa.nama_siswa', 'Siswa Milik Sekolah A');
  }

  #[Test]
  public function akun_tanpa_ptk_ditolak_membuka_siswa(): void
  {
    $tanpaPtk = User::factory()->create(['name' => 'Operator Tanpa PTK']);
    $tanpaPtk->assignRole('Operator Sekolah');

    $this->actingAs($tanpaPtk);
    $this->withSession(['semester_id' => $this->semester->id]);

    // Fail-closed: akun non-Admin tanpa PTK tidak punya konteks
    // sekolah, jadi ditolak 403 — bukan melihat semua sekolah.
    $this->get("/siswa/{$this->siswaA->id}/show")
      ->assertForbidden()
      ->assertDontSee('Siswa Milik Sekolah A');
  }

  // ── SKL ──────────────────────────────────────────────────────

  #[Test]
  public function skl_sekolah_lain_tidak_bisa_dibuka_diajukan_atau_dihapus(): void
  {
    $this->loginOperatorA();

    $this->get("/skl/{$this->sklB->id}")
      ->assertNotFound();

    $this->postJson("/skl/{$this->sklB->id}/ajukan")
      ->assertNotFound();

    $this->deleteJson("/skl/{$this->sklB->id}")
      ->assertNotFound();

    $this->assertDatabaseHas('tabel_skl', [
      'id' => $this->sklB->id,
      'sekolah_id' => $this->sekolahB->id,
      'status' => 'draft',
    ]);
  }

  // ── SKHU ─────────────────────────────────────────────────────

  #[Test]
  public function skhu_sekolah_lain_tidak_bisa_dibuka_disimpan_atau_difinalkan(): void
  {
    $this->loginOperatorA();

    // Formulir SKHU siswa Sekolah B: tidak ditemukan di sekolah A.
    $this->get("/skhu/siswa/{$this->siswaB->id}")
      ->assertNotFound();

    // Simpan nilai untuk siswa Sekolah B ditolak 422 dan tidak
    // membuat baris SKHU baru di sekolah mana pun.
    $this->postJson("/skhu/siswa/{$this->siswaB->id}/simpan", [
      'nilai' => ['999' => 90],
    ])->assertStatus(422);

    // Finalisasi SKHU Sekolah B lewat id-nya: tidak ditemukan.
    $this->postJson("/skhu/siswa/{$this->skhuB->id}/updateStatus")
      ->assertNotFound();

    $this->assertDatabaseHas('tabel_skhu', [
      'id' => $this->skhuB->id,
      'sekolah_id' => $this->sekolahB->id,
      'status' => 'draft',
    ]);
    $this->assertDatabaseMissing('tabel_skhu', [
      'siswa_id' => $this->siswaB->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
  }

  // ── Ekstrakurikuler ──────────────────────────────────────────

  #[Test]
  public function kelas_ekskul_sekolah_lain_tidak_bisa_dibuka_diubah_atau_dihapus(): void
  {
    $this->loginOperatorA();

    $this->get("/rapor/ekskul/kelas/{$this->kelasEkskulB->id}/peserta")
      ->assertNotFound();

    $this->putJson("/rapor/ekskul/kelas/{$this->kelasEkskulB->id}", [
      'nama' => 'Nama Ekskul Diubah Paksa',
    ])->assertNotFound();

    $this->deleteJson("/rapor/ekskul/kelas/{$this->kelasEkskulB->id}")
      ->assertNotFound();

    $this->assertDatabaseHas('rapor_kelas_ekskul', [
      'id' => $this->kelasEkskulB->id,
      'sekolah_id' => $this->sekolahB->id,
      'nama' => 'Pramuka Sekolah B',
    ]);
  }

  // ── Kokurikuler ──────────────────────────────────────────────

  #[Test]
  public function kelompok_kokurikuler_sekolah_lain_tidak_bisa_dibuka_diubah_atau_dihapus(): void
  {
    $this->loginOperatorA();

    $this->get("/rapor/koku/kelompok/{$this->kelompokB->id}/anggota")
      ->assertNotFound();

    $this->putJson("/rapor/koku/kelompok/{$this->kelompokB->id}", [
      'nama' => 'Nama Kelompok Diubah Paksa',
    ])->assertNotFound();

    $this->deleteJson("/rapor/koku/kelompok/{$this->kelompokB->id}")
      ->assertNotFound();

    $this->assertDatabaseHas('rapor_koku_kelompok', [
      'id' => $this->kelompokB->id,
      'sekolah_id' => $this->sekolahB->id,
      'nama' => 'Kelompok Kokurikuler B',
    ]);
  }

  // ── Pengaturan rapor ─────────────────────────────────────────

  #[Test]
  public function parameter_sekolah_lain_pada_pengaturan_rapor_diabaikan(): void
  {
    $this->loginOperatorA();

    // Operator A mengirim sekolah_id Sekolah B: simpanan harus
    // jatuh ke sekolah konteksnya sendiri (A), bukan ke B.
    $this->postJson('/rapor/pengaturan', [
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'tanggal_rapor' => '2026-06-21',
      'tempat' => 'Tempat Bajakan',
    ])->assertOk()->assertJsonPath('ok', true);

    $this->assertDatabaseHas('rapor_pengaturan', [
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'tempat' => 'Kota Sekolah B',
    ]);
    $this->assertDatabaseHas('rapor_pengaturan', [
      'sekolah_id' => $this->sekolahA->id,
      'semester_id' => $this->semester->id,
      'tempat' => 'Tempat Bajakan',
    ]);
  }

  // ── Bank TP ──────────────────────────────────────────────────

  #[Test]
  public function bank_tp_sekolah_lain_tidak_bisa_diubah_atau_dihapus(): void
  {
    $this->loginOperatorA();

    $this->putJson("/rapor/tp/{$this->tpB->id}", [
      'teks' => 'TP diubah paksa',
      'ringkasan' => 'Ringkasan diubah paksa',
      'urutan' => 0,
    ])->assertNotFound();

    $this->deleteJson("/rapor/tp/{$this->tpB->id}")
      ->assertNotFound();

    $this->assertDatabaseHas('rapor_tp', [
      'id' => $this->tpB->id,
      'sekolah_id' => $this->sekolahB->id,
      'teks' => 'TP milik Sekolah B',
    ]);
  }

  // ── Anggota rombel ───────────────────────────────────────────

  #[Test]
  public function anggota_rombel_sekolah_lain_tidak_bisa_dibuka_atau_diubah(): void
  {
    $this->loginOperatorA();

    // Daftar anggota rombel Sekolah B tidak ditemukan.
    $this->getJson("/anggota-rombel/{$this->rombelB->id}/list")
      ->assertNotFound();

    // Menambah siswa ke rombel Sekolah B tidak ditemukan.
    $this->postJson('/anggota-rombel', [
      'rombel_id' => $this->rombelB->id,
      'siswa_ids' => [$this->siswaB->id],
    ])->assertNotFound();

    // Siswa Sekolah B tidak bisa dimasukkan ke rombel Sekolah A
    // tanpa mutasi masuk: ditolak 422, tidak ada baris baru.
    $this->postJson('/anggota-rombel', [
      'rombel_id' => $this->rombelA->id,
      'siswa_ids' => [$this->siswaB->id],
    ])->assertStatus(422);

    // Mengeluarkan anggota rombel Sekolah B ditolak
    // (403 dari policy atau 404 dari scope rombel).
    $respons = $this->deleteJson("/anggota-rombel/{$this->anggotaB->id}");
    $this->assertContains($respons->status(), [403, 404]);

    $this->assertDatabaseHas('tabel_rombel_anggota', [
      'id' => $this->anggotaB->id,
      'rombel_id' => $this->rombelB->id,
      'sekolah_id' => $this->sekolahB->id,
    ]);
    $this->assertDatabaseMissing('tabel_rombel_anggota', [
      'siswa_id' => $this->siswaB->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
  }

  // ── Penjaga lain yang baru ditutup ───────────────────────────

  #[Test]
  public function pendaftaran_akun_mandiri_tidak_membuat_akun(): void
  {
    // POST /register tidak ada (registrasi Fortify dimatikan,
    // halaman GET /register hanya info Registrasi Sekolah).
    $this->postJson('/register', [
      'name' => 'Penyusup Uji',
      'email' => 'penyusup-uji@example.com',
      'password' => 'kata-sandi-uji-123',
      'password_confirmation' => 'kata-sandi-uji-123',
    ])->assertStatus(405);

    $this->assertDatabaseMissing('users', [
      'email' => 'penyusup-uji@example.com',
    ]);
    $this->assertGuest();
  }

  #[Test]
  public function operator_tidak_bisa_memberi_jabatan_berkuasa_lewat_ptk(): void
  {
    $this->loginOperatorA();

    $payload = [
      'nama_ptk' => 'Guru Sekolah A',
      'jenis_kelamin' => 'L',
    ];

    // Menaikkan guru menjadi Kepala Sekolah: hanya Admin.
    $this->putJson("/ptk/{$this->ptkGuruA->id}", $payload + [
      'jabatan' => 'Kepala Sekolah',
    ])->assertForbidden();

    // Jabatan Admin tidak ada dalam daftar sah: ditolak validasi.
    $this->putJson("/ptk/{$this->ptkGuruA->id}", $payload + [
      'jabatan' => 'Admin',
    ])->assertStatus(422);

    $this->assertDatabaseHas('tabel_ptk', [
      'id' => $this->ptkGuruA->id,
      'jabatan' => 'Guru',
    ]);
    $this->assertFalse($this->guruA->fresh()->hasRole('Kepala Sekolah'));
    $this->assertFalse($this->guruA->fresh()->hasRole('Admin'));
  }

  #[Test]
  public function cek_kelulusan_publik_wajib_nisn_dan_tanggal_lahir(): void
  {
    // NISN benar, tanggal lahir salah: tidak ditemukan, dan
    // nama siswa/nama ayah tidak bocor.
    $this->postJson('/api/validasi-skl', [
      'nisn' => '1000000001',
      'tanggal_lahir' => '01/01/2000',
    ])->assertNotFound()
      ->assertJsonPath('status', 'not_found')
      ->assertDontSee('Siswa Milik Sekolah A')
      ->assertDontSee('Ayah Rahasia Sekolah A');

    // NISN + tanggal lahir benar: SKL terbit tampil, tetapi
    // nama ayah dan tanggal lahir tetap tidak ditampilkan.
    $this->postJson('/api/validasi-skl', [
      'nisn' => '1000000001',
      'tanggal_lahir' => '17/05/2013',
    ])->assertOk()
      ->assertJsonPath('status', 'ok')
      ->assertJsonPath('siswa.nama', 'Siswa Milik Sekolah A')
      ->assertDontSee('Ayah Rahasia Sekolah A')
      ->assertDontSee('2013-05-17')
      ->assertDontSee('17/05/2013');
  }
}
