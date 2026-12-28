<?php

namespace Tests\Feature;

use App\Http\Controllers\KelolaBosController;
use App\Models\BosKasNota;
use App\Models\BosKasUmum;
use App\Models\BosSpjGrupAnggota;
use App\Models\BosSpjGrupManual;
use App\Models\BosSpjPenerima;
use App\Models\Sekolah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Uji pajak isian penerima masuk Rekap Pajak tanpa
 * dobel dengan pajak BKU: yang ditambah hanya
 * kelebihan isian penerima di atas pajak BKU
 * non-SIPLah per keluarga pajak dan per kelompok
 * grup yang berbagi nota.
 *
 * Cara menjalankan sama dengan test lain: database
 * MySQL testing terpisah bernama mengandung "test",
 * lalu php artisan test --filter=RekapPajakPenerimaTest
 */
class RekapPajakPenerimaTest extends TestCase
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
        'Uji Rekap Pajak butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    $this->sekolah = Sekolah::create(['npsn' => '10606179', 'jenjang' => 'SD']);
  }

  private function belanja(string $nota, string $uraian, float $saldo, string $tanggal = '2026-02-10 00:00:00'): BosKasUmum
  {
    return BosKasUmum::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'B' . (++$this->urutArkas),
      'id_kas_nota' => $nota,
      'id_anggaran_arkas' => 'ANG1',
      'id_ref_bku' => 4,
      'tanggal_transaksi' => $tanggal,
      'no_bukti' => 'BPU' . $this->urutArkas,
      'uraian' => $uraian,
      'saldo' => $saldo,
      'soft_delete' => false,
    ]);
  }

  private function pajakBku(string $nota, float $saldo, array $tanda): void
  {
    BosKasUmum::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'P' . (++$this->urutArkas),
      'id_kas_nota' => $nota,
      'id_anggaran_arkas' => 'ANG1',
      'id_ref_bku' => 10,
      'tanggal_transaksi' => '2026-02-10 00:00:00',
      'uraian' => 'Pajak Belanja Terima',
      'saldo' => $saldo,
      'soft_delete' => false,
    ] + $tanda);
  }

  private function penerima(string $kunci, array $potongan): void
  {
    BosSpjPenerima::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => $kunci,
      'nama' => 'Penerima Uji',
      'volume' => 1,
      'satuan' => 1000000,
    ] + $potongan);
  }

  private function rekap(): array
  {
    $method = new ReflectionMethod(KelolaBosController::class, 'rekapPajakSpj');
    $method->setAccessible(true);

    return $method->invoke(
      new KelolaBosController(),
      $this->sekolah->id,
      ['ANG1'],
      '2026-01-01 00:00:00',
      '2026-07-01 00:00:00'
    );
  }

  private function barisUraian(array $rekap, string $uraian): ?array
  {
    foreach ($rekap['baris'] as $baris) {
      if ($baris['uraian'] === $uraian) {
        return $baris;
      }
    }

    return null;
  }

  #[Test]
  public function kolom_jenis_pph_penerima_ada(): void
  {
    $this->assertTrue(Schema::hasColumn('bos_spj_penerima', 'pph_jenis'));
  }

  #[Test]
  public function pajak_isian_penerima_masuk_tanpa_dobel(): void
  {
    // Honor: pajak hanya dari isian penerima.
    $this->belanja('N1', 'Honor Pelatih', 1000000);
    $this->penerima('nota:N1', ['pph_rp' => 50000, 'pph_jenis' => '21']);

    // Pajak BKU dan isian penerima sama: satu kali.
    $this->belanja('N2', 'Belanja Dobel', 2000000);
    $this->pajakBku('N2', 100000, ['is_pph_21' => true]);
    $this->penerima('nota:N2', ['pph_rp' => 100000, 'pph_jenis' => '21']);

    // Isian penerima melebihi BKU: yang tampil yang
    // lebih besar, bukan jumlah keduanya.
    $this->belanja('N3', 'Jasa Lebih', 1000000);
    $this->pajakBku('N3', 40000, ['is_pph_23' => true]);
    $this->penerima('nota:N3', ['pph_rp' => 55000, 'pph_jenis' => '23']);

    // Data lama tanpa jenis: kolom PPh apa adanya.
    $this->belanja('N4', 'Honor Lama', 600000);
    $this->penerima('nota:N4', ['pph_rp' => 30000, 'pph_jenis' => null]);

    // SIPLah: isian penerima tidak menambah pajak
    // marketplace.
    BosKasNota::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'N5',
      'is_beli_di_siplah' => true,
      'soft_delete' => false,
    ]);
    $this->belanja('N5', 'Belanja SIPLah', 1100000);
    $this->pajakBku('N5', 110000, ['is_ppn' => true]);
    $this->penerima('nota:N5', ['ppn_rp' => 200000]);

    // Pecahan satu nota: seluruh pajak terlanjur di
    // satu grup pecahan, total kelompok tetap pajak
    // BKU dan tampil terbagi mengikuti belanja.
    $juli = $this->belanja('N6', 'Honor Juli', 500000, '2026-02-10 00:00:00');
    $agustus = $this->belanja('N6', 'Honor Agustus', 500000, '2026-03-10 00:00:00');
    $this->pajakBku('N6', 100000, ['is_pph_21' => true]);
    $grupJuli = BosSpjGrupManual::create([
      'sekolah_id' => $this->sekolah->id,
      'nama' => 'Honor Juli',
    ]);
    $grupAgustus = BosSpjGrupManual::create([
      'sekolah_id' => $this->sekolah->id,
      'nama' => 'Honor Agustus',
    ]);
    BosSpjGrupAnggota::create([
      'grup_manual_id' => $grupJuli->id,
      'sekolah_id' => $this->sekolah->id,
      'bos_kas_umum_id' => $juli->id,
    ]);
    BosSpjGrupAnggota::create([
      'grup_manual_id' => $grupAgustus->id,
      'sekolah_id' => $this->sekolah->id,
      'bos_kas_umum_id' => $agustus->id,
    ]);
    $this->penerima('manual:' . $grupJuli->id, ['pph_rp' => 100000, 'pph_jenis' => '21']);

    $rekap = $this->rekap();

    $honor = $this->barisUraian($rekap, 'Honor Pelatih');
    $this->assertNotNull($honor);
    $this->assertSame(50000.0, $honor['pajak']['pph_21']);
    $this->assertSame('10/02/2026', $honor['tanggal']);

    $dobel = $this->barisUraian($rekap, 'Belanja Dobel');
    $this->assertSame(100000.0, $dobel['pajak']['pph_21']);

    $lebih = $this->barisUraian($rekap, 'Jasa Lebih');
    $this->assertSame(55000.0, $lebih['pajak']['pph_23']);

    $lama = $this->barisUraian($rekap, 'Honor Lama');
    $this->assertSame(30000.0, $lama['pajak']['pph']);

    $siplah = $this->barisUraian($rekap, 'Belanja SIPLah');
    $this->assertSame(110000.0, $siplah['pajak']['ppn']);
    $this->assertSame('SIPLah', $siplah['keterangan_siplah']);

    $barisJuli = $this->barisUraian($rekap, 'Honor Juli');
    $barisAgustus = $this->barisUraian($rekap, 'Honor Agustus');
    $this->assertSame(50000.0, $barisJuli['pajak']['pph_21']);
    $this->assertSame(50000.0, $barisAgustus['pajak']['pph_21']);

    // Total: 50 + 100 + 55 + 30 + 110 + 100 ribu.
    $total = $rekap['total'];
    $this->assertSame(445000.0, $total['sspd'] + $total['pph'] + $total['ppn']);
    $this->assertSame(250000.0, $total['pajak']['pph_21']);
    $this->assertSame(55000.0, $total['pajak']['pph_23']);
    $this->assertSame(30000.0, $total['pajak']['pph']);
    $this->assertSame(110000.0, $total['pajak']['ppn']);
  }
}
