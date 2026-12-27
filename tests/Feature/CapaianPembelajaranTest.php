<?php

namespace Tests\Feature;

use App\Models\CapaianPembelajaran;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji Capaian Pembelajaran SD bawaan pusat: mata
 * pelajaran agama menurut Keputusan Kepala BKPDM Nomor
 * 020 Tahun 2026, mata pelajaran lain menurut Keputusan
 * Kepala BSKAP Nomor 046/H/KR/2025. Migrasi mengisi 221
 * baris Fase A/B/C, guru bisa membacanya, orang tua
 * ditolak.
 *
 * Cara menjalankan sama dengan test lain: database
 * MySQL testing terpisah bernama mengandung "test",
 * lalu php artisan test --filter=CapaianPembelajaranTest
 */
class CapaianPembelajaranTest extends TestCase
{
  use RefreshDatabase;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji CP butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    foreach (['Admin', 'Operator Sekolah', 'Guru', 'Kepala Sekolah', 'Orang Tua'] as $peran) {
      Role::firstOrCreate(['name' => $peran, 'guard_name' => 'web']);
    }
  }

  #[Test]
  public function migrasi_mengisi_cp_sd_lengkap(): void
  {
    $this->assertSame(221, CapaianPembelajaran::count());
    // Sidik keunikan terisi semua dan tidak ada yang dobel.
    $this->assertSame(0, CapaianPembelajaran::whereNull('sidik_unik')->count());
    $this->assertSame(221, CapaianPembelajaran::distinct()->count('sidik_unik'));
    $this->assertSame(17, CapaianPembelajaran::distinct()->count('kode_mapel'));
    // Bahasa Inggris dan IPAS mulai Fase B, Koding hanya Fase C.
    $this->assertSame(0, CapaianPembelajaran::where('kode_mapel', 'BING')->where('fase', 'A')->count());
    $this->assertSame(3, CapaianPembelajaran::where('kode_mapel', 'BING')->where('fase', 'B')->count());
    $this->assertSame(4, CapaianPembelajaran::where('kode_mapel', 'KKA')->where('fase', 'C')->count());
    // Enam agama versi 020 Tahun 2026: 96 baris, tidak ada
    // lagi baris agama bersumber keputusan 046.
    $agama = ['PAI', 'PAK', 'PAKAT', 'PAH', 'PAB', 'PAKH'];
    $this->assertSame(96, CapaianPembelajaran::whereIn('kode_mapel', $agama)
      ->where('sumber', 'Keputusan Kepala BKPDM Nomor 020 Tahun 2026')->count());
    $this->assertSame(0, CapaianPembelajaran::whereIn('kode_mapel', $agama)
      ->where('sumber', 'Keputusan Kepala BSKAP Nomor 046/H/KR/2025')->count());
    $this->assertSame(125, CapaianPembelajaran::whereNotIn('kode_mapel', $agama)
      ->where('sumber', 'Keputusan Kepala BSKAP Nomor 046/H/KR/2025')->count());
    $this->assertDatabaseHas('capaian_pembelajaran', [
      'kode_mapel' => 'PAI',
      'fase' => 'A',
      'elemen' => 'Akidah',
      'sumber' => 'Keputusan Kepala BKPDM Nomor 020 Tahun 2026',
    ]);
  }

  #[Test]
  public function guru_membaca_cp_orang_tua_ditolak(): void
  {
    $guru = User::factory()->create();
    $guru->assignRole('Guru');
    $this->actingAs($guru)
      ->get('/capaian-pembelajaran?mapel=BIN&fase=A')
      ->assertOk()
      ->assertSee('Bahasa Indonesia')
      ->assertSee('Menyimak')
      ->assertSee('046/H/KR/2025');

    // Halaman agama mencantumkan sumber keputusan 020.
    $this->actingAs($guru)
      ->get('/capaian-pembelajaran?mapel=PAI&fase=A')
      ->assertOk()
      ->assertSee('Pendidikan Agama Islam dan Budi Pekerti')
      ->assertSee('020 Tahun 2026');

    $orangTua = User::factory()->create();
    $orangTua->assignRole('Orang Tua');
    $this->actingAs($orangTua)
      ->get('/capaian-pembelajaran')
      ->assertForbidden();
  }
}
