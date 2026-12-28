<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji membuka alamat /logout dengan GET (2026-12-28):
 * GET tidak boleh mengeluarkan pengguna (keluar tetap
 * POST + CSRF Fortify), hanya mengantar tamu ke login,
 * orang tua murni ke pantauan anaknya, dan pengguna
 * login lain ke home. Sebelumnya GET /logout menampilkan
 * halaman galat 405.
 *
 * Cara menjalankan sama dengan test lain: database
 * MySQL testing terpisah bernama mengandung "test",
 * lalu php artisan test --filter=LogoutGetTest
 */
class LogoutGetTest extends TestCase
{
  use RefreshDatabase;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji GET /logout butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    Role::firstOrCreate(['name' => 'Orang Tua', 'guard_name' => 'web']);
  }

  #[Test]
  public function tamu_membuka_get_logout_diarahkan_ke_login(): void
  {
    $this->get('/logout')
      ->assertRedirect(route('login', absolute: false));

    $this->assertGuest();
  }

  #[Test]
  public function pengguna_login_membuka_get_logout_diarahkan_ke_home_dan_tetap_login(): void
  {
    $user = User::factory()->create();

    $this->actingAs($user)
      ->get('/logout')
      ->assertRedirect(route('home', absolute: false));

    $this->assertAuthenticatedAs($user);
  }

  #[Test]
  public function orang_tua_murni_membuka_get_logout_diarahkan_ke_pantauan_anak_dan_tetap_login(): void
  {
    $orangTua = User::factory()->create();
    $orangTua->assignRole('Orang Tua');

    $this->actingAs($orangTua)
      ->get('/logout')
      ->assertRedirect(route('pantau-anak.index', absolute: false));

    $this->assertAuthenticatedAs($orangTua);
  }
}
