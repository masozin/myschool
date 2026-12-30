<?php

namespace Tests\Feature;

use App\Http\Controllers\KelolaBosController;
use App\Models\BosKasNota;
use App\Models\BosKasUmum;
use App\Models\BosSpjGrupAnggota;
use App\Models\BosSpjGrupManual;
use App\Models\BosSpjPenerima;
use App\Models\BosSpjRekonPajak;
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

  private function pajakBku(
    string $nota,
    float $saldo,
    array $tanda,
    string $tanggal = '2026-02-10 00:00:00'
  ): void {
    BosKasUmum::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'P' . (++$this->urutArkas),
      'id_kas_nota' => $nota,
      'id_anggaran_arkas' => 'ANG1',
      'id_ref_bku' => 10,
      'tanggal_transaksi' => $tanggal,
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

  private function rekap(
    string $dari = '2026-01-01 00:00:00',
    string $sampai = '2026-07-01 00:00:00'
  ): array {
    $method = new ReflectionMethod(KelolaBosController::class, 'rekapPajakSpj');
    $method->setAccessible(true);

    return $method->invoke(
      new KelolaBosController(),
      $this->sekolah->id,
      ['ANG1'],
      $dari,
      $sampai
    );
  }

  private function kelebihan(
    string $dari = '2026-01-01 00:00:00',
    string $sampai = '2026-07-01 00:00:00'
  ): float {
    $method = new ReflectionMethod(
      KelolaBosController::class,
      'kelebihanPajakPenerima'
    );
    $method->setAccessible(true);

    return $method->invoke(
      new KelolaBosController(),
      $this->sekolah->id,
      ['ANG1'],
      $dari,
      $sampai
    );
  }

  private function grupManual(string $nama, BosKasUmum ...$baris): BosSpjGrupManual
  {
    $grup = BosSpjGrupManual::create([
      'sekolah_id' => $this->sekolah->id,
      'nama' => $nama,
    ]);
    foreach ($baris as $b) {
      BosSpjGrupAnggota::create([
        'grup_manual_id' => $grup->id,
        'sekolah_id' => $this->sekolah->id,
        'bos_kas_umum_id' => $b->id,
      ]);
    }

    return $grup;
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
    $this->assertSame('BPU1', $honor['no_bukti']);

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

  #[Test]
  public function grup_campuran_siplah_lama_tidak_dobel(): void
  {
    // Grup manual lama berisi nota SIPLah dan nota
    // biasa. Isian penerima sama dengan total pajak
    // BKU grup: bagian SIPLah tidak terhitung lagi
    // sebagai kelebihan.
    BosKasNota::create([
      'sekolah_id' => $this->sekolah->id,
      'id_arkas' => 'NS1',
      'is_beli_di_siplah' => true,
      'soft_delete' => false,
    ]);
    $siplah = $this->belanja('NS1', 'Belanja SIPLah Campur', 1100000);
    $biasa = $this->belanja('NB1', 'Belanja Biasa Campur', 1000000);
    $this->pajakBku('NS1', 110000, ['is_ppn' => true]);
    $this->pajakBku('NB1', 100000, ['is_ppn' => true]);
    $grup = $this->grupManual('Grup Campuran Lama', $siplah, $biasa);
    $this->penerima('manual:' . $grup->id, ['ppn_rp' => 210000]);

    $rekap = $this->rekap();
    $baris = $this->barisUraian($rekap, 'Grup Campuran Lama');
    $this->assertNotNull($baris);
    $this->assertSame(210000.0, $baris['pajak']['ppn']);
    $this->assertSame('BPU1, BPU2', $baris['no_bukti']);
    $this->assertSame('SIPLah (sebagian)', $baris['keterangan_siplah']);
    $this->assertSame(0.0, $this->kelebihan());
  }

  #[Test]
  public function nota_pecah_dua_tahap_tidak_dobel(): void
  {
    // Satu nota dipecah grup manual tahap 1 dan
    // tahap 2; pajak BKU bertanggal tahap 1, isian
    // penerima terbagi dua grup. Tahap 2 tidak
    // menampilkan lagi separuh pajak yang sudah
    // tampil penuh di tahap 1.
    $awal = $this->belanja('NT1', 'Honor Awal', 500000, '2026-02-10 00:00:00');
    $akhir = $this->belanja('NT1', 'Honor Akhir', 500000, '2026-08-10 00:00:00');
    $this->pajakBku('NT1', 100000, ['is_pph_21' => true], '2026-02-10 00:00:00');
    $grupAwal = $this->grupManual('Honor Tahap Satu', $awal);
    $grupAkhir = $this->grupManual('Honor Tahap Dua', $akhir);
    $this->penerima('manual:' . $grupAwal->id, ['pph_rp' => 50000, 'pph_jenis' => '21']);
    $this->penerima('manual:' . $grupAkhir->id, ['pph_rp' => 50000, 'pph_jenis' => '21']);

    $tahap1 = $this->rekap('2026-01-01 00:00:00', '2026-07-01 00:00:00');
    $baris1 = $this->barisUraian($tahap1, 'Honor Tahap Satu');
    $this->assertSame(100000.0, $baris1['pajak']['pph_21']);
    $this->assertSame(0.0, $this->kelebihan('2026-01-01 00:00:00', '2026-07-01 00:00:00'));

    $tahap2 = $this->rekap('2026-07-01 00:00:00', '2027-01-01 00:00:00');
    $this->assertNull($this->barisUraian($tahap2, 'Honor Tahap Dua'));
    $this->assertSame(0.0, $this->kelebihan('2026-07-01 00:00:00', '2027-01-01 00:00:00'));
  }

  #[Test]
  public function kelebihan_global_lintas_tahap_muncul_di_tahap_grupnya(): void
  {
    // Isian penerima total melebihi pajak BKU nota
    // pecah dua tahap: kelebihannya muncul pada
    // tahap grup tempat isian berlebih itu berada.
    $awal = $this->belanja('NT2', 'Jasa Awal', 500000, '2026-02-10 00:00:00');
    $akhir = $this->belanja('NT2', 'Jasa Akhir', 500000, '2026-08-10 00:00:00');
    $this->pajakBku('NT2', 100000, ['is_pph_21' => true], '2026-02-10 00:00:00');
    $grupAwal = $this->grupManual('Jasa Tahap Satu', $awal);
    $grupAkhir = $this->grupManual('Jasa Tahap Dua', $akhir);
    $this->penerima('manual:' . $grupAwal->id, ['pph_rp' => 50000, 'pph_jenis' => '21']);
    $this->penerima('manual:' . $grupAkhir->id, ['pph_rp' => 70000, 'pph_jenis' => '21']);

    $tahap1 = $this->rekap('2026-01-01 00:00:00', '2026-07-01 00:00:00');
    $this->assertSame(
      100000.0,
      $this->barisUraian($tahap1, 'Jasa Tahap Satu')['pajak']['pph_21']
    );
    $this->assertSame(0.0, $this->kelebihan('2026-01-01 00:00:00', '2026-07-01 00:00:00'));

    $tahap2 = $this->rekap('2026-07-01 00:00:00', '2027-01-01 00:00:00');
    $this->assertSame(
      20000.0,
      $this->barisUraian($tahap2, 'Jasa Tahap Dua')['pajak']['pph_21']
    );
    $this->assertSame(
      20000.0,
      $this->kelebihan('2026-07-01 00:00:00', '2027-01-01 00:00:00')
    );
  }

  #[Test]
  public function baris_rekon_pajak_satu_baris_per_jenis_dan_kode_akun_otomatis(): void
  {
    $this->belanja('NR1', 'Honor Pelatih', 800000);
    $this->pajakBku('NR1', 40000, ['is_pph_21' => true]);
    $this->belanja('NR2', 'Konsumsi Kombel', 280000);
    $this->pajakBku('NR2', 5600, ['is_pph_23' => true]);
    $this->pajakBku('NR2', 28000, ['is_sspd' => true]);

    $method = new ReflectionMethod(KelolaBosController::class, 'barisRekonPajak');
    $method->setAccessible(true);
    $semua = $method->invoke(
      new KelolaBosController(),
      $this->rekap(),
      'SD NEGERI 01 TOTO REJO',
      false
    );
    $pusat = $method->invoke(
      new KelolaBosController(),
      $this->rekap(),
      'SD NEGERI 01 TOTO REJO',
      true
    );

    // Satu baris per jenis pajak: honor PPh21, lalu
    // konsumsi PPh23 dan SSPD terpisah.
    $this->assertCount(3, $semua['rows']);
    $this->assertSame(
      [1, 'SD NEGERI 01 TOTO REJO', 'BPU1', 800000.0, 'Honor Pelatih', '411121', 'PPh21', 40000.0, '', '', '', ''],
      $semua['rows'][0]
    );
    $this->assertSame('411124', $semua['rows'][1][5]);
    $this->assertSame('PPh23', $semua['rows'][1][6]);
    $this->assertSame('', $semua['rows'][2][5]);
    $this->assertSame('SSPD', $semua['rows'][2][6]);
    $this->assertSame(73600.0, $semua['total']);

    // Lembar pajak pusat tanpa SSPD.
    $this->assertCount(2, $pusat['rows']);
    $this->assertSame(45600.0, $pusat['total']);
  }

  #[Test]
  public function isian_rekon_pajak_tersimpan_tampil_di_excel(): void
  {
    $this->belanja('NR3', 'Honor Pelatih', 800000);
    $this->pajakBku('NR3', 40000, ['is_pph_21' => true]);
    $this->belanja('NR4', 'Konsumsi Kombel', 280000);
    $this->pajakBku('NR4', 28000, ['is_sspd' => true]);
    $this->belanja('NR7', 'Belanja Barang', 500000);
    $this->pajakBku('NR7', 55000, ['is_ppn' => true]);

    // Kunci grup ikut terbawa baris Rekap Pajak,
    // kunci yang sama dengan bukti BKU.
    $rekap = $this->rekap();
    $this->assertSame('nota:NR3', $this->barisUraian($rekap, 'Honor Pelatih')['kunci']);

    BosSpjRekonPajak::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NR3',
      'jenis_pajak' => 'pph_21',
      'tanggal_bayar' => '2026-03-05',
      'nomor_ntpn' => 'NTPN123',
      'id_billing' => 'BILL456',
      'kode_ebupot' => 'EBUPOT789',
    ]);
    // Isian lama yang melanggar aturan: SSPD tidak
    // memakai NTPN, ID billing, dan e-Bupot, PPN
    // tidak memakai
    // e-Bupot. Nilai itu tidak boleh tampil lagi.
    BosSpjRekonPajak::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NR4',
      'jenis_pajak' => 'sspd',
      'tanggal_bayar' => '2026-03-06',
      'nomor_ntpn' => 'SSPD123',
      'id_billing' => 'BILLSSPD',
      'kode_ebupot' => 'EBSSPD',
    ]);
    BosSpjRekonPajak::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NR7',
      'jenis_pajak' => 'ppn',
      'tanggal_bayar' => '2026-03-08',
      'nomor_ntpn' => 'NTPNPPN',
      'id_billing' => 'BILLPPN',
      'kode_ebupot' => 'EBPPN',
    ]);

    $method = new ReflectionMethod(KelolaBosController::class, 'barisRekonPajak');
    $method->setAccessible(true);
    $semua = $method->invoke(
      new KelolaBosController(),
      $rekap,
      'SD NEGERI 01 TOTO REJO',
      false,
      $this->sekolah->id
    );
    $pusat = $method->invoke(
      new KelolaBosController(),
      $rekap,
      'SD NEGERI 01 TOTO REJO',
      true,
      $this->sekolah->id
    );

    // Tanggal bayar, NTPN, ID billing, dan kode
    // e-Bupot tampil di lembar Rekon Pajak maupun
    // lembar Pajak Pusat; isian SSPD hanya di lembar
    // pertama.
    $this->assertSame(
      ['05/03/2026', 'NTPN123', 'BILL456', 'EBUPOT789'],
      array_slice($semua['rows'][0], 8)
    );
    $this->assertSame(
      ['05/03/2026', 'NTPN123', 'BILL456', 'EBUPOT789'],
      array_slice($pusat['rows'][0], 8)
    );
    // Baris SSPD: tanggal bayar tetap tampil, NTPN,
    // ID billing, dan e-Bupot lama disembunyikan.
    $barisSspd = null;
    $barisPpn = null;
    foreach ($semua['rows'] as $r) {
      if ($r[6] === 'SSPD') {
        $barisSspd = $r;
      }
      if ($r[6] === 'PPN') {
        $barisPpn = $r;
      }
    }
    $this->assertSame(
      ['06/03/2026', '', '', ''],
      array_slice($barisSspd, 8)
    );
    // Baris PPN: NTPN tampil, e-Bupot lama
    // disembunyikan karena e-Bupot hanya untuk PPh.
    $this->assertSame(
      ['08/03/2026', 'NTPNPPN', 'BILLPPN', ''],
      array_slice($barisPpn, 8)
    );
    $this->assertCount(2, $pusat['rows']);
  }

  #[Test]
  public function aturan_ntpn_billing_dan_ebupot_per_jenis_pajak(): void
  {
    $ntpn = new ReflectionMethod(KelolaBosController::class, 'jenisPajakBisaNtpnBilling');
    $ntpn->setAccessible(true);
    $ebupot = new ReflectionMethod(KelolaBosController::class, 'jenisPajakBisaEbupot');
    $ebupot->setAccessible(true);
    $c = new KelolaBosController();

    foreach (['pph_21', 'pph_22', 'pph_23', 'pph_4', 'pph', 'ppn'] as $jenis) {
      $this->assertTrue($ntpn->invoke($c, $jenis), $jenis);
    }
    $this->assertFalse($ntpn->invoke($c, 'sspd'));

    foreach (['pph_21', 'pph_22', 'pph_23', 'pph_4', 'pph'] as $jenis) {
      $this->assertTrue($ebupot->invoke($c, $jenis), $jenis);
    }
    $this->assertFalse($ebupot->invoke($c, 'ppn'));
    $this->assertFalse($ebupot->invoke($c, 'sspd'));
  }

  #[Test]
  public function isian_rekon_pajak_ikut_pindah_saat_grup_digabung(): void
  {
    BosSpjRekonPajak::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NR5',
      'jenis_pajak' => 'pph_21',
      'nomor_ntpn' => 'NTPN-AWAL',
    ]);
    BosSpjRekonPajak::create([
      'sekolah_id' => $this->sekolah->id,
      'grup_kunci' => 'nota:NR6',
      'jenis_pajak' => 'pph_21',
      'tanggal_bayar' => '2026-03-07',
      'nomor_ntpn' => 'NTPN-LAIN',
      'id_billing' => 'BILL-LAIN',
    ]);

    $method = new ReflectionMethod(
      KelolaBosController::class,
      'pindahIsianRekonPajak'
    );
    $method->setAccessible(true);
    $method->invoke(
      new KelolaBosController(),
      $this->sekolah->id,
      ['nota:NR5', 'nota:NR6'],
      'manual:99'
    );

    // Satu baris tersisa di grup tujuan: NTPN pertama
    // dipertahankan, kolom kosong dilengkapi dari
    // isian berikutnya.
    $isian = BosSpjRekonPajak::where('sekolah_id', $this->sekolah->id)->get();
    $this->assertCount(1, $isian);
    $this->assertSame('manual:99', $isian[0]->grup_kunci);
    $this->assertSame('NTPN-AWAL', $isian[0]->nomor_ntpn);
    $this->assertSame('BILL-LAIN', $isian[0]->id_billing);
    $this->assertSame('2026-03-07', $isian[0]->tanggal_bayar->format('Y-m-d'));
  }
}
