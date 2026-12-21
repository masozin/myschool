<?php

namespace Tests\Feature;

use App\Models\Fitur;
use App\Models\Kurikulum;
use App\Models\OrangTuaAnak;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji Manajemen Akun (2026-12-21): generate massal
 * orang tua per rombel melewati yang sudah punya akun,
 * operator hanya sekolahnya dan tidak menyentuh akun
 * berkuasa, tab sekolah khusus Admin, alamat pengguna
 * lama diarahkan ke halaman baru.
 *
 * Database MySQL testing terpisah bernama mengandung
 * "test", mis. myschool_testing, lalu
 * php artisan test --filter=ManajemenAkunTest
 * Test dilewati (skip) bila env itu belum diset.
 */
class ManajemenAkunTest extends TestCase
{
  use RefreshDatabase;

  private Semester $semester;
  private Sekolah $sekolahA;
  private Sekolah $sekolahB;
  private User $admin;
  private User $operatorA;
  private Ptk $ptkOperatorA;
  private Ptk $ptkGuruBaruA;
  private Ptk $ptkGuruB;
  private Rombel $rombelA;
  private Siswa $anakSudahPunya;
  private Siswa $anakBelumPunya;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji Manajemen Akun butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    $this->siapkanData();
  }

  private function siapkanData(): void
  {
    foreach (['Admin', 'Operator Sekolah', 'Guru', 'Orang Tua'] as $peran) {
      Role::firstOrCreate(['name' => $peran, 'guard_name' => 'web']);
    }

    $this->semester = Semester::create([
      'kode_semester' => '20261',
      'semester' => 'Ganjil',
      'tahun_pelajaran' => '2026/2027',
      'is_active' => true,
    ]);
    $kurikulum = Kurikulum::create([
      'kode' => 'MERDEKA',
      'nama' => 'Kurikulum Merdeka',
      'tahun_berlaku' => 2022,
    ]);
    $fiturPoin = Fitur::create(['kode' => 'sistem-point', 'nama' => 'Poin Siswa']);

    $this->sekolahA = $this->buatSekolah('11111111', 'SD Sekolah A', $fiturPoin);
    $this->sekolahB = $this->buatSekolah('22222222', 'SD Sekolah B', $fiturPoin);

    $this->admin = User::factory()->create(['name' => 'Admin Uji']);
    $this->admin->assignRole('Admin');

    [$this->operatorA, $this->ptkOperatorA] = $this->buatStaf(
      'Operator A', 'Operator Sekolah', $this->sekolahA
    );
    [, $ptkGuruA] = $this->buatStaf('Guru A', 'Guru', $this->sekolahA);
    $this->ptkGuruBaruA = Ptk::create([
      'nama_ptk' => 'Guru Baru A',
      'jenis_kelamin' => 'P',
      'jabatan' => 'Guru',
      'sekolah_id' => $this->sekolahA->id,
    ]);
    [, $this->ptkGuruB] = $this->buatStaf('Guru B', 'Guru', $this->sekolahB);

    $this->anakSudahPunya = $this->buatSiswa(
      'Anak Sudah Punya', '1000000011', $this->sekolahA
    );
    $this->anakBelumPunya = $this->buatSiswa(
      'Anak Belum Punya', '1000000012', $this->sekolahA
    );

    $this->rombelA = Rombel::create([
      'nama_rombel' => '4.A', 'tingkat' => 4,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruA->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    foreach ([$this->anakSudahPunya, $this->anakBelumPunya] as $siswa) {
      RombelAnggota::create([
        'siswa_id' => $siswa->id,
        'rombel_id' => $this->rombelA->id,
        'semester_id' => $this->semester->id,
        'sekolah_id' => $this->sekolahA->id,
      ]);
    }

    $orangTuaLama = User::factory()->create([
      'name' => 'Ibu Anak Sudah Punya',
      'user_name' => 'ibulama1234',
    ]);
    $orangTuaLama->assignRole('Orang Tua');
    OrangTuaAnak::create([
      'user_id' => $orangTuaLama->id,
      'siswa_id' => $this->anakSudahPunya->id,
      'sekolah_id' => $this->sekolahA->id,
      'hubungan' => 'Ibu',
    ]);
  }

  private function buatSekolah(string $npsn, string $nama, Fitur $fiturPoin): Sekolah
  {
    $sekolah = Sekolah::create(['npsn' => $npsn, 'jenjang' => 'SD']);
    $sekolah->sekolahDetail()->create([
      'semester_id' => $this->semester->id,
      'nama_sekolah' => $nama,
      'kepala_sekolah' => 'Kepala ' . $nama,
    ]);
    DB::table('tabel_fitur_sekolah')->insert([
      'sekolah_id' => $sekolah->id,
      'fitur_id' => $fiturPoin->id,
      'aktif' => true,
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    return $sekolah;
  }

  /** @return array{0: User, 1: Ptk} */
  private function buatStaf(string $nama, string $jabatan, Sekolah $sekolah): array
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

  private function buatSiswa(string $nama, string $nisn, Sekolah $sekolah): Siswa
  {
    $siswa = Siswa::create([
      'nama_siswa' => $nama,
      'nisn' => $nisn,
      'jenis_kelamin' => 'L',
      'nama_ibu' => 'Ibu ' . $nama,
      'no_hp_wali' => '081298765432',
      'status' => 'aktif',
    ]);
    SiswaRegistrasi::create([
      'siswa_id' => $siswa->id,
      'sekolah_id' => $sekolah->id,
      'nis' => 'NIS-' . $nisn,
      'tingkat' => '4',
      'status' => 'aktif',
    ]);

    return $siswa;
  }

  #[Test]
  public function generate_massal_melewati_yang_sudah_punya_akun(): void
  {
    $respons = $this->actingAs($this->operatorA)
      ->withSession(['semester_id' => $this->semester->id])
      ->postJson('/manajemen-akun/orang-tua/massal', [
        'rombel_id' => $this->rombelA->id,
      ]);

    $respons->assertOk();
    $respons->assertHeader('X-Akun-Dibuat', '1');
    $respons->assertHeader('X-Akun-Dilewati', '1');
    $isi = $respons->streamedContent();
    $this->assertStringContainsString('Anak Belum Punya', $isi);
    $this->assertStringContainsString('sudah punya akun orang tua', $isi);

    $this->assertDatabaseHas('orang_tua_anak', [
      'siswa_id' => $this->anakBelumPunya->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    $akunBaru = OrangTuaAnak::where('siswa_id', $this->anakBelumPunya->id)
      ->first()->orangTua;
    $this->assertTrue((bool) $akunBaru->wajib_ganti_sandi);
    $this->assertTrue($akunBaru->hasRole('Orang Tua'));
  }

  #[Test]
  public function operator_tidak_menyentuh_ptk_sekolah_lain_dan_akun_berkuasa(): void
  {
    $sesi = ['semester_id' => $this->semester->id];

    $this->actingAs($this->operatorA)->withSession($sesi)
      ->postJson('/manajemen-akun/ptk/' . $this->ptkGuruB->id . '/reset-sandi')
      ->assertForbidden();

    $this->actingAs($this->operatorA)->withSession($sesi)
      ->postJson('/manajemen-akun/ptk/' . $this->ptkOperatorA->id . '/reset-sandi')
      ->assertForbidden();

    $this->actingAs($this->operatorA)->withSession($sesi)
      ->postJson('/manajemen-akun/ptk/' . $this->ptkGuruBaruA->id . '/generate')
      ->assertOk()
      ->assertJsonPath('data.nama', 'Guru Baru A');
    $this->assertNotNull($this->ptkGuruBaruA->fresh()->user_id);
  }

  #[Test]
  public function tab_sekolah_khusus_admin_dan_alamat_lama_diarahkan(): void
  {
    $sesi = ['semester_id' => $this->semester->id];

    $this->actingAs($this->operatorA)->withSession($sesi)
      ->get('/manajemen-akun?tab=sekolah')
      ->assertOk()
      ->assertDontSee('Daftar Akun per Sekolah');

    $this->actingAs($this->admin)->withSession($sesi)
      ->get('/manajemen-akun?tab=sekolah')
      ->assertOk()
      ->assertSee('Daftar Akun per Sekolah')
      ->assertSee('SD Sekolah B');

    $this->actingAs($this->operatorA)->withSession($sesi)
      ->get('/user/laravel')
      ->assertRedirect('/manajemen-akun');
    $this->actingAs($this->operatorA)->withSession($sesi)
      ->get('/poin-siswa/orang-tua')
      ->assertRedirect('/manajemen-akun?tab=orang-tua');
  }
}
