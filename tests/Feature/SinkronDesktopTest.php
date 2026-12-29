<?php

namespace Tests\Feature;

use App\Models\BosSinkronToken;
use App\Models\Ptk;
use App\Models\Sekolah;
use App\Models\SinkronAksesSekolah;
use App\Models\SinkronAmbilSandiLog;
use App\Models\SinkronArkasLokasi;
use App\Models\SinkronArkasSandi;
use App\Models\SinkronSesiPerangkat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji login operator + sandi ARKAS dari server untuk
 * aplikasi desktop Sinkron MySchool: operator login memakai
 * akunnya, sesi terikat sekolahnya, sandi hanya bisa diambil
 * sesi sah dan tercatat, akses sekolah dan sesi perangkat
 * bisa dicabut, token manual lama tetap jalan tetapi tidak
 * bisa mengambil sandi.
 *
 * Database MySQL testing terpisah bernama mengandung
 * "test", mis. myschool_testing, lalu
 * php artisan test --filter=SinkronDesktopTest
 * Test dilewati (skip) bila env itu belum diset.
 */
class SinkronDesktopTest extends TestCase
{
  use RefreshDatabase;

  private Sekolah $sekolahA;
  private Sekolah $sekolahB;
  private User $admin;
  private User $operatorA;
  private User $guruA;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji Sinkron Desktop butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();

    foreach (['Admin', 'Operator Sekolah', 'Guru'] as $peran) {
      Role::firstOrCreate(['name' => $peran, 'guard_name' => 'web']);
    }

    $this->sekolahA = Sekolah::create(['npsn' => '11111111', 'jenjang' => 'SD']);
    $this->sekolahB = Sekolah::create(['npsn' => '22222222', 'jenjang' => 'SD']);

    $this->admin = User::factory()->create(['name' => 'Admin Uji']);
    $this->admin->assignRole('Admin');

    $this->operatorA = $this->buatStaf('Operator A', 'Operator Sekolah', $this->sekolahA);
    $this->guruA = $this->buatStaf('Guru A', 'Guru', $this->sekolahA);
  }

  private function buatStaf(string $nama, string $jabatan, Sekolah $sekolah): User
  {
    $user = User::factory()->create([
      'name' => $nama,
      'password' => 'sandi-uji-123',
    ]);
    $user->assignRole($jabatan);
    Ptk::create([
      'nama_ptk' => $nama,
      'jenis_kelamin' => 'L',
      'jabatan' => $jabatan,
      'sekolah_id' => $sekolah->id,
      'user_id' => $user->id,
      'status' => 'aktif',
    ]);

    return $user;
  }

  private function loginOperator(): string
  {
    $jawaban = $this->postJson('/api/sinkron/login', [
      'email' => $this->operatorA->email,
      'password' => 'sandi-uji-123',
      'nama_perangkat' => 'PC Operator Uji',
    ]);
    $jawaban->assertOk()
      ->assertJsonPath('sekolah.id', $this->sekolahA->id)
      ->assertJsonPath('pengguna.nama', 'Operator A');

    return (string) $jawaban->json('token');
  }

  #[Test]
  public function operator_login_dan_sesi_terikat_sekolahnya(): void
  {
    $token = $this->loginOperator();
    $this->assertNotSame('', $token);

    // Token asli tidak tersimpan; yang ada hanya hash-nya.
    $sesi = SinkronSesiPerangkat::first();
    $this->assertSame(hash('sha256', $token), $sesi->token_hash);
    $this->assertSame($this->sekolahA->id, (int) $sesi->sekolah_id);

    // Sesi dipakai endpoint sinkron lama sebagai kunci sekolah.
    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->getJson('/api/bos/sinkron/cek')
      ->assertOk();
  }

  #[Test]
  public function guru_dan_sandi_salah_ditolak_login(): void
  {
    $this->postJson('/api/sinkron/login', [
      'email' => $this->guruA->email,
      'password' => 'sandi-uji-123',
    ])->assertForbidden();

    $this->postJson('/api/sinkron/login', [
      'email' => $this->operatorA->email,
      'password' => 'sandi-salah',
    ])->assertUnauthorized();
  }

  #[Test]
  public function sandi_arkas_hanya_untuk_sesi_sah_dan_tercatat(): void
  {
    SinkronArkasSandi::create([
      'sandi' => 'sandi-arkas-uji',
      'diubah_oleh' => $this->admin->id,
    ]);

    // Di database tersimpan terenkripsi, bukan teks asli.
    $mentah = DB::table('sinkron_arkas_sandi')->value('sandi');
    $this->assertNotSame('sandi-arkas-uji', $mentah);
    $this->assertStringNotContainsString('sandi-arkas-uji', (string) $mentah);

    $token = $this->loginOperator();

    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->postJson('/api/sinkron/arkas-sandi')
      ->assertOk()
      ->assertJsonPath('sandi', 'sandi-arkas-uji');

    $log = SinkronAmbilSandiLog::first();
    $this->assertNotNull($log);
    $this->assertSame($this->sekolahA->id, (int) $log->sekolah_id);
    $this->assertSame($this->operatorA->id, (int) $log->user_id);

    // Tanpa sesi tidak bisa mengambil.
    $this->postJson('/api/sinkron/arkas-sandi')->assertUnauthorized();
  }

  #[Test]
  public function token_manual_lama_jalan_tetapi_tidak_bisa_ambil_sandi(): void
  {
    SinkronArkasSandi::create([
      'sandi' => 'sandi-arkas-uji',
      'diubah_oleh' => $this->admin->id,
    ]);
    BosSinkronToken::create([
      'sekolah_id' => $this->sekolahA->id,
      'token_hash' => hash('sha256', 'token-manual-uji'),
    ]);

    $this->withHeader('Authorization', 'Bearer token-manual-uji')
      ->getJson('/api/bos/sinkron/cek')
      ->assertOk();

    $this->withHeader('Authorization', 'Bearer token-manual-uji')
      ->postJson('/api/sinkron/arkas-sandi')
      ->assertUnauthorized();
  }

  #[Test]
  public function akses_sekolah_dicabut_menutup_login_sandi_dan_sinkron(): void
  {
    SinkronArkasSandi::create([
      'sandi' => 'sandi-arkas-uji',
      'diubah_oleh' => $this->admin->id,
    ]);
    $token = $this->loginOperator();

    SinkronAksesSekolah::create([
      'sekolah_id' => $this->sekolahA->id,
      'aktif' => false,
      'diubah_oleh' => $this->admin->id,
    ]);

    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->postJson('/api/sinkron/arkas-sandi')
      ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->getJson('/api/bos/sinkron/cek')
      ->assertForbidden();
    $this->postJson('/api/sinkron/login', [
      'email' => $this->operatorA->email,
      'password' => 'sandi-uji-123',
    ])->assertForbidden();
  }

  #[Test]
  public function sesi_dicabut_dan_kata_sandi_berubah_menutup_sesi(): void
  {
    $token = $this->loginOperator();

    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->postJson('/api/sinkron/logout')
      ->assertOk();
    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->getJson('/api/sinkron/saya')
      ->assertUnauthorized();

    $tokenBaru = $this->loginOperator();
    $this->operatorA->forceFill(['password' => 'sandi-baru-456'])->save();

    $this->withHeader('Authorization', 'Bearer ' . $tokenBaru)
      ->getJson('/api/sinkron/saya')
      ->assertUnauthorized();
  }

  #[Test]
  public function lokasi_database_ditentukan_admin_dan_dikirim_ke_aplikasi(): void
  {
    SinkronArkasSandi::create([
      'sandi' => 'sandi-arkas-uji',
      'diubah_oleh' => $this->admin->id,
    ]);

    // Admin menyimpan calon lokasi, satu per baris; baris
    // kosong dan duplikat (tanpa membedakan huruf) dibuang.
    $this->actingAs($this->admin)
      ->post('/sinkron-desktop/lokasi', [
        'lokasi' => "%APPDATA%\\Arkas\\arkas.db\n\n"
          . "%appdata%\\arkas\\ARKAS.DB\n"
          . 'C:\\Arkas\\arkas.db',
      ])
      ->assertRedirect();

    $this->assertSame(
      ['%APPDATA%\\Arkas\\arkas.db', 'C:\\Arkas\\arkas.db'],
      SinkronArkasLokasi::daftar()
    );

    // Lokasi bukan rahasia: tampil lagi di halaman Admin.
    $this->actingAs($this->admin)
      ->get('/sinkron-desktop')
      ->assertOk()
      ->assertSee('2 calon lokasi tersimpan')
      ->assertSee('%APPDATA%\\Arkas\\arkas.db');

    // Operator tidak boleh mengubah lokasi.
    $this->actingAs($this->operatorA)
      ->post('/sinkron-desktop/lokasi', ['lokasi' => 'C:\\Lain\\arkas.db'])
      ->assertForbidden();

    // Daftar lokasi ikut jawaban login dan pengambilan sandi.
    $jawaban = $this->postJson('/api/sinkron/login', [
      'email' => $this->operatorA->email,
      'password' => 'sandi-uji-123',
    ]);
    $jawaban->assertOk()
      ->assertJsonPath('arkas_lokasi_database.0', '%APPDATA%\\Arkas\\arkas.db')
      ->assertJsonPath('arkas_lokasi_database.1', 'C:\\Arkas\\arkas.db');
    $token = (string) $jawaban->json('token');

    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->getJson('/api/sinkron/saya')
      ->assertOk()
      ->assertJsonPath('arkas_lokasi_database.0', '%APPDATA%\\Arkas\\arkas.db');

    $this->withHeader('Authorization', 'Bearer ' . $token)
      ->postJson('/api/sinkron/arkas-sandi')
      ->assertOk()
      ->assertJsonPath('sandi', 'sandi-arkas-uji')
      ->assertJsonPath('arkas_lokasi_database.1', 'C:\\Arkas\\arkas.db');

    // Admin mengosongkan daftar: aplikasi kembali ke manual.
    $this->actingAs($this->admin)
      ->post('/sinkron-desktop/lokasi', ['lokasi' => ''])
      ->assertRedirect();
    $this->assertSame([], SinkronArkasLokasi::daftar());
  }

  #[Test]
  public function halaman_admin_tidak_menampilkan_sandi(): void
  {
    SinkronArkasSandi::create([
      'sandi' => 'sandi-arkas-uji',
      'diubah_oleh' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)
      ->get('/sinkron-desktop')
      ->assertOk()
      ->assertSee('Sudah tersimpan terenkripsi')
      ->assertDontSee('sandi-arkas-uji');

    // Operator tidak boleh membuka halaman Admin ini.
    $this->actingAs($this->operatorA)
      ->get('/sinkron-desktop')
      ->assertForbidden();
  }
}
