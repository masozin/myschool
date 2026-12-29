<?php

namespace Tests\Feature;

use App\Models\BosKasNota;
use App\Models\BosKasUmum;
use App\Models\BosSpjGrup;
use App\Models\BosSpjPenerima;
use App\Models\Sekolah;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji gabungan nota SIPLah dan biaya admin toko
 * SIPLah (2026-12-29): status Selesai gabungan
 * hanya menyala bila semua nota asal selesai, dan
 * penerima toko SIPLah bebas biaya admin di
 * formulir penerima sama seperti modal Keterangan
 * SIPLah, tanpa mengubah data tersimpan lama yang
 * tidak diganti banknya.
 *
 * Cara menjalankan sama dengan test lain: database
 * MySQL testing terpisah bernama mengandung "test",
 * lalu php artisan test --filter=GabungSiplahTest
 */
class GabungSiplahTest extends TestCase
{
  use RefreshDatabase;

  private Sekolah $sekolah;
  private int $urutArkas = 0;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji gabung SIPLah butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin);
    $this->sekolah = Sekolah::create(['npsn' => '10606179', 'jenjang' => 'SD']);
  }

  private function belanjaSiplah(string $nota, float $saldo): BosKasUmum
  {
    BosKasNota::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => $nota,
      'is_beli_di_siplah' => true,
      'soft_delete' => false,
    ]);

    return BosKasUmum::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'B' . (++$this->urutArkas),
      'id_kas_nota' => $nota,
      'id_anggaran_arkas' => 'ANG1',
      'id_ref_bku' => 4,
      'tanggal_transaksi' => '2026-02-10 00:00:00',
      'no_bukti' => 'BPU' . $this->urutArkas,
      'uraian' => 'Belanja SIPLah ' . $nota,
      'saldo' => $saldo,
      'soft_delete' => false,
    ]);
  }

  private function tokoSelesai(string $kunci, float $nilai): void
  {
    BosSpjPenerima::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => $kunci,
      'jenis' => 'toko',
      'nama' => 'Toko Uji',
      'volume' => 1,
      'satuan' => $nilai,
      'admin_rp' => 0,
      'selesai' => true,
      'urutan' => 1,
    ]);
    BosSpjGrup::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => $kunci,
      'status' => 'selesai',
    ]);
  }

  #[Test]
  public function gabungan_satu_nota_belum_selesai_tidak_tampil_selesai(): void
  {
    $selesai = $this->belanjaSiplah('NS1', 1000000);
    $belum = $this->belanjaSiplah('NS2', 500000);
    $this->tokoSelesai('nota:NS1', 1000000);
    // Nota NS2 belum disentuh: tanpa penerima dan
    // tanpa meta.

    $this->postJson('/kelola-bos/bku/grup-manual/gabung', [
      'nama' => 'Gabungan SIPLah Uji',
      'baris_ids' => [$selesai->id, $belum->id],
    ])->assertOk();

    $toko = BosSpjPenerima::where('sekolah_id', $this->sekolah->id)
      ->where('jenis', 'toko')
      ->first();
    $this->assertNotNull($toko);
    $this->assertFalse((bool) $toko->selesai);
    $meta = BosSpjGrup::where('sekolah_id', $this->sekolah->id)
      ->where('grup_kunci', $toko->grup_kunci)
      ->first();
    $this->assertTrue($meta === null || $meta->status === 'belum');

    $this->getJson('/kelola-bos/bku/' . $selesai->id . '/grup-anggota')
      ->assertOk()
      ->assertJsonPath('grup.status_tampil', 'belum');
  }

  #[Test]
  public function gabungan_semua_nota_selesai_tampil_selesai(): void
  {
    $satu = $this->belanjaSiplah('NS1', 1000000);
    $dua = $this->belanjaSiplah('NS2', 500000);
    $this->tokoSelesai('nota:NS1', 1000000);
    $this->tokoSelesai('nota:NS2', 500000);

    $this->postJson('/kelola-bos/bku/grup-manual/gabung', [
      'nama' => 'Gabungan SIPLah Selesai',
      'baris_ids' => [$satu->id, $dua->id],
    ])->assertOk();

    $this->getJson('/kelola-bos/bku/' . $satu->id . '/grup-anggota')
      ->assertOk()
      ->assertJsonPath('grup.status_tampil', 'selesai');
  }

  #[Test]
  public function toko_siplah_baru_bebas_admin_dan_data_lama_tidak_berubah_sendiri(): void
  {
    $baris = $this->belanjaSiplah('NS1', 1000000);

    // Penerima toko baru lewat formulir penerima:
    // admin nol walau banknya berbeda.
    $respons = $this->postJson('/kelola-bos/bku/' . $baris->id . '/penerima', [
      'nama' => 'Toko Uji',
      'jenis' => 'toko',
      'volume' => 1,
      'satuan' => 1000000,
      'nama_bank' => 'BCA',
      'no_rekening' => '1234567890',
      'admin_rp' => 2500,
    ])->assertOk();
    $this->assertSame(0.0, (float) $respons->json('data.biaya_admin'));

    // Data lama beradmin 2.500: menyimpan tanpa
    // mengganti bank mempertahankan angkanya,
    // mengganti bank menolkannya.
    $lama = BosSpjPenerima::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NS1',
      'jenis' => 'toko',
      'nama' => 'Toko Lama',
      'volume' => 1,
      'satuan' => 1000000,
      'nama_bank' => 'BCA',
      'no_rekening' => '1234567890',
      'admin_rp' => 2500,
      'urutan' => 2,
    ]);
    $payload = [
      'nama' => 'Toko Lama',
      'jenis' => 'toko',
      'volume' => 1,
      'satuan' => 1000000,
      'nama_bank' => 'BCA',
      'no_rekening' => '1234567890',
      'admin_rp' => 2500,
    ];
    $this->putJson(
      '/kelola-bos/bku/' . $baris->id . '/penerima/' . $lama->id,
      $payload
    )->assertOk();
    $this->assertSame(2500.0, (float) $lama->fresh()->admin_rp);

    $payload['nama_bank'] = 'BRI';
    $this->putJson(
      '/kelola-bos/bku/' . $baris->id . '/penerima/' . $lama->id,
      $payload
    )->assertOk();
    $this->assertSame(0.0, (float) $lama->fresh()->admin_rp);
  }
}
