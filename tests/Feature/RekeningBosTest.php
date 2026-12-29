<?php

namespace Tests\Feature;

use App\Models\Sekolah;
use App\Support\DaftarBank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Uji rekening BOS di data sekolah: kolom bank,
 * nomor rekening, pemilik, dan tarif BI-FAST dengan
 * bawaan Rp2.500. Otomatisasi biaya adminnya sendiri
 * berjalan di formulir penerima (JavaScript).
 *
 * Cara menjalankan sama dengan test lain: database
 * MySQL testing terpisah bernama mengandung "test",
 * lalu php artisan test --filter=RekeningBosTest
 */
class RekeningBosTest extends TestCase
{
  use RefreshDatabase;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji rekening BOS butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
  }

  #[Test]
  public function kolom_rekening_bos_ada_dan_tarif_bawaan_2500(): void
  {
    foreach (['bos_nama_bank', 'bos_no_rekening', 'bos_nama_pemilik', 'bos_tarif_bifast'] as $kolom) {
      $this->assertTrue(Schema::hasColumn('tabel_sekolah', $kolom), $kolom);
    }

    $sekolah = Sekolah::create(['npsn' => '10606179', 'jenjang' => 'SD']);
    $this->assertSame(2500, (int) $sekolah->fresh()->bos_tarif_bifast);
    $this->assertNull($sekolah->fresh()->bos_nama_bank);

    $sekolah->update([
      'bos_nama_bank' => 'Bank Sumsel Babel',
      'bos_no_rekening' => '1234567890',
      'bos_nama_pemilik' => 'SDN 01 Toto Rejo',
      'bos_tarif_bifast' => 3000,
    ]);
    $segar = $sekolah->fresh();
    $this->assertSame('Bank Sumsel Babel', $segar->bos_nama_bank);
    $this->assertSame('1234567890', $segar->bos_no_rekening);
    $this->assertSame('SDN 01 Toto Rejo', $segar->bos_nama_pemilik);
    $this->assertSame(3000, (int) $segar->bos_tarif_bifast);
  }

  #[Test]
  public function daftar_bank_dropdown_lengkap_dan_tidak_dobel(): void
  {
    $semua = DaftarBank::semua();
    $this->assertSame($semua, array_values(array_unique($semua)));
    foreach (['Bank Sumsel Babel', 'BRI', 'BNI', 'Bank Mandiri', 'BCA', 'BTN', 'BSI'] as $bank) {
      $this->assertContains($bank, $semua);
    }
    $this->assertCount(27, DaftarBank::kelompok()['Bank Pembangunan Daerah']);
    foreach ($semua as $bank) {
      $this->assertLessThanOrEqual(100, strlen($bank), $bank);
    }
  }

  #[Test]
  public function nilai_bank_tersimpan_cocok_ke_opsi_dropdown(): void
  {
    // Nama baku dan nama lama yang dikenal memilih
    // opsi yang sama saat halaman dibuka lagi; nama
    // di luar daftar dan nilai kosong tidak cocok
    // ke opsi mana pun (bank lain ketik sendiri).
    $this->assertSame('Bank Sumsel Babel', DaftarBank::cocok('Bank Sumsel Babel'));
    $this->assertSame('Bank Sumsel Babel', DaftarBank::cocok('BPD Sumsel Babel'));
    $this->assertSame('BRI', DaftarBank::cocok('bri'));
    $this->assertSame('BRI', DaftarBank::cocok('Bank Rakyat Indonesia'));
    $this->assertSame('Bank Mandiri', DaftarBank::cocok('mandiri'));
    $this->assertNull(DaftarBank::cocok('Bank Contoh Sejahtera'));
    $this->assertNull(DaftarBank::cocok(''));
    $this->assertNull(DaftarBank::cocok(null));
  }
}
