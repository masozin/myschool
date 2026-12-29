<?php

namespace Tests\Feature;

use App\Models\CapaianPembelajaran;
use App\Models\JadwalPelajaran;
use App\Models\KalenderPendidikan;
use App\Models\Kurikulum;
use App\Models\MapelKelompok;
use App\Models\MapelMapping;
use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\User;
use App\Support\MingguEfektif;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji Perangkat Pembelajaran tahap 1 (ATP, Prota, Prosem,
 * minggu efektif): guru pengampu menyusun TP dari CP ke
 * bank TP rapor yang sama, memindahkannya antar semester,
 * menjadwalkannya pada minggu Prosem, menandai minggu
 * tidak efektif, dan mencetak Prota. Guru sekolah lain
 * dan orang tua ditolak; operator dan kepala sekolah
 * hanya melihat.
 *
 * Database MySQL testing terpisah bernama mengandung
 * "test", mis. myschool_testing, lalu
 * php artisan test --filter=PerangkatPembelajaranTest
 * Test dilewati (skip) bila env itu belum diset.
 */
class PerangkatPembelajaranTest extends TestCase
{
  use RefreshDatabase;

  private Semester $semester;
  private Sekolah $sekolahA;
  private Sekolah $sekolahB;
  private User $guruA;
  private User $guruB;
  private User $operatorA;
  private User $kepalaA;
  private User $orangTua;
  private Pengampu $pengampuA;
  private Pengampu $pengampuB;
  private MapelMaster $master;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji Perangkat Pembelajaran butuh database MySQL testing terpisah. '
        . 'Set $env:DB_CONNECTION = "mysql" dan '
        . '$env:DB_DATABASE = "myschool_testing" lalu jalankan lagi.'
      );
    }

    parent::setUp();
    $this->siapkanData();
    $this->withSession(['semester_id' => $this->semester->id]);
  }

  private function siapkanData(): void
  {
    foreach (['Admin', 'Kepala Sekolah', 'Operator Sekolah', 'Guru', 'Orang Tua'] as $peran) {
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
    $kelompok = MapelKelompok::create(['kode' => 'NASIONAL', 'nama' => 'Muatan Nasional']);
    $this->master = MapelMaster::create([
      'kode' => 'BIN-UJI',
      'mapel_kelompok_id' => $kelompok->id,
      'nama' => 'Bahasa Indonesia',
      'is_aktif' => true,
    ]);
    $mapping = MapelMapping::create([
      'mapel_master_id' => $this->master->id,
      'jenjang' => 'SD',
      'tingkat' => 4,
      'semester_id' => $this->semester->id,
      'jenis' => 'pokok',
      'is_aktif' => true,
    ]);
    // CP resmi Bahasa Indonesia Fase B dihubungkan ke
    // master uji ini, seperti hasil pemetaan migrasi CP.
    CapaianPembelajaran::where('kode_mapel', 'BIN')
      ->where('fase', 'B')
      ->update(['mapel_master_id' => $this->master->id]);

    $this->sekolahA = $this->buatSekolah('11111111', 'SD Sekolah A');
    $this->sekolahB = $this->buatSekolah('22222222', 'SD Sekolah B');

    [$this->guruA, $ptkGuruA] = $this->buatStaf('Guru A', 'Guru', $this->sekolahA);
    [$this->guruB, $ptkGuruB] = $this->buatStaf('Guru B', 'Guru', $this->sekolahB);
    [$this->operatorA] = $this->buatStaf('Operator A', 'Operator Sekolah', $this->sekolahA);
    [$this->kepalaA] = $this->buatStaf('Kepala A', 'Kepala Sekolah', $this->sekolahA);
    $this->orangTua = User::factory()->create(['name' => 'Orang Tua Uji']);
    $this->orangTua->assignRole('Orang Tua');

    $rombelA = Rombel::create([
      'nama_rombel' => '4.A', 'tingkat' => 4,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruA->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    $rombelB = Rombel::create([
      'nama_rombel' => '4.A', 'tingkat' => 4,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruB->id,
      'sekolah_id' => $this->sekolahB->id,
    ]);
    $this->pengampuA = Pengampu::create([
      'sekolah_id' => $this->sekolahA->id,
      'semester_id' => $this->semester->id,
      'rombel_id' => $rombelA->id,
      'mapel_mapping_id' => $mapping->id,
      'ptk_id' => $ptkGuruA->id,
    ]);
    $this->pengampuB = Pengampu::create([
      'sekolah_id' => $this->sekolahB->id,
      'semester_id' => $this->semester->id,
      'rombel_id' => $rombelB->id,
      'mapel_mapping_id' => $mapping->id,
      'ptk_id' => $ptkGuruB->id,
    ]);

    // Jadwal Bahasa Indonesia kelas 4.A sekolah A:
    // Senin 2 JP dan Rabu 2 JP.
    foreach ([[1, 1], [1, 2], [3, 1], [3, 2]] as [$hari, $jamKe]) {
      JadwalPelajaran::create([
        'sekolah_id' => $this->sekolahA->id,
        'semester_id' => $this->semester->id,
        'rombel_id' => $rombelA->id,
        'pengampu_id' => $this->pengampuA->id,
        'hari' => $hari,
        'jam_ke' => $jamKe,
      ]);
    }

    // Satu minggu libur penuh di kaldik sekolah A.
    KalenderPendidikan::create([
      'sekolah_id' => $this->sekolahA->id,
      'tahun_pelajaran' => '2026/2027',
      'jenis_semester' => 'Ganjil',
      'jenis' => 'Libur Nasional',
      'tanggal_mulai' => '2026-07-13',
      'tanggal_selesai' => '2026-07-17',
      'is_libur' => true,
      'kegiatan' => 'Libur Uji',
    ]);
  }

  private function buatSekolah(string $npsn, string $nama): Sekolah
  {
    $sekolah = Sekolah::create(['npsn' => $npsn, 'jenjang' => 'SD']);
    $sekolah->sekolahDetail()->create([
      'semester_id' => $this->semester->id,
      'nama_sekolah' => $nama,
      'kepala_sekolah' => 'Kepala ' . $nama,
      'libur_mingguan' => ['Sabtu', 'Minggu'],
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

  #[Test]
  public function guru_menyusun_tp_prota_prosem_dan_minggu_manual(): void
  {
    $cp = CapaianPembelajaran::where('kode_mapel', 'BIN')
      ->where('fase', 'B')->orderBy('urutan')->first();

    $this->actingAs($this->guruA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id)
      ->assertOk()
      ->assertSee('Bahasa Indonesia')
      ->assertSee('Menyimak');

    $respons = $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp', [
        'teks' => 'memahami isi teks narasi sederhana',
        'capaian_pembelajaran_id' => $cp->id,
        'semester_ke' => 1,
        'alokasi_jam' => 8,
      ])
      ->assertOk();
    $tpId = $respons->json('tp_id');

    // TP masuk bank TP rapor yang sama, bukan tabel lain.
    $this->assertDatabaseHas('rapor_target_capaian', [
      'id' => $tpId,
      'sekolah_id' => $this->sekolahA->id,
      'mapel_master_id' => $this->master->id,
      'tingkat' => 4,
      'semester_ke' => 1,
      'capaian_pembelajaran_id' => $cp->id,
      'alokasi_jam' => 8,
    ]);

    // Jadwalkan pada minggu Prosem, lalu pindah semester
    // pada Prota: jadwal minggunya ikut dikosongkan.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/jadwalkan', [
        'minggu' => '2026-07-06',
      ])
      ->assertOk();
    $this->assertDatabaseHas('rapor_target_capaian', [
      'id' => $tpId,
      'prosem_minggu' => '2026-07-06',
    ]);

    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/pindah-semester', [
        'semester_ke' => 2,
      ])
      ->assertOk();
    $this->assertDatabaseHas('rapor_target_capaian', [
      'id' => $tpId,
      'semester_ke' => 2,
      'prosem_minggu' => null,
    ]);

    // Tandai minggu tidak efektif secara manual.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/minggu-manual', [
        'semester_ke' => 1,
        'tanggal_mulai' => '2026-07-20',
        'alasan' => 'Kegiatan sekolah uji',
      ])
      ->assertOk();
    $this->assertDatabaseHas('perangkat_minggu_tidak_efektif', [
      'sekolah_id' => $this->sekolahA->id,
      'tahun_pelajaran' => '2026/2027',
      'semester_ke' => 1,
      'alasan' => 'Kegiatan sekolah uji',
    ]);

    $this->actingAs($this->guruA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id . '/cetak/prota')
      ->assertOk()
      ->assertHeader('Content-Type', 'application/pdf');
  }

  #[Test]
  public function lintas_sekolah_dan_orang_tua_ditolak(): void
  {
    // Guru sekolah B tidak membuka dan tidak mengubah
    // perangkat sekolah A.
    $this->actingAs($this->guruB)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id)
      ->assertForbidden();
    $this->actingAs($this->guruB)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp', [
        'teks' => 'tp serangan sekolah lain',
        'semester_ke' => 1,
      ])
      ->assertForbidden();
    $this->assertDatabaseMissing('rapor_target_capaian', [
      'teks' => 'tp serangan sekolah lain',
    ]);

    // Operator dan kepala sekolah A melihat, tetapi tidak
    // mengubah TP guru.
    $this->actingAs($this->operatorA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id)
      ->assertOk();
    $this->actingAs($this->kepalaA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id)
      ->assertOk();
    $this->actingAs($this->operatorA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp', [
        'teks' => 'tp dari operator',
        'semester_ke' => 1,
      ])
      ->assertForbidden();

    // Orang tua ditolak seluruh halaman.
    $this->actingAs($this->orangTua)
      ->get('/perangkat-pembelajaran')
      ->assertForbidden();
    $this->actingAs($this->orangTua)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id)
      ->assertForbidden();
  }

  #[Test]
  public function guru_menyusun_rencana_dan_asesmen_menjadi_penilaian_sumatif(): void
  {
    $respons = $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp', [
        'teks' => 'memahami isi teks narasi sederhana',
        'semester_ke' => 1,
        'alokasi_jam' => 8,
      ])
      ->assertOk();
    $tpId = $respons->json('tp_id');

    // Penilaian belum bisa dibuat sebelum asesmen ditulis.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/asesmen/penilaian', [
        'batas' => 70,
        'bobot' => 1,
      ])
      ->assertStatus(422);

    // Draf AI ditolak jelas bila AI sekolah belum aktif,
    // bukan galat dan bukan tersimpan diam-diam.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana/ai')
      ->assertStatus(422);
    $this->assertDatabaseMissing('perangkat_rencana', ['target_id' => $tpId]);

    // Guru menyimpan rencana beserta asesmen dan rubrik.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana', [
        'tujuan' => 'Siswa memahami isi teks narasi sederhana.',
        'profil_lulusan' => 'penalaran kritis, komunikasi',
        'kegiatan_awal' => '1. Apersepsi dengan gambar cerita.',
        'kegiatan_inti' => '1. Siswa membaca teks berpasangan.',
        'kegiatan_penutup' => '1. Refleksi dan simpulan.',
        'asesmen_bentuk' => 'Tes tertulis',
        'asesmen_teks' => 'Menjawab pertanyaan isi teks narasi.',
        'rubrik' => 'Ketepatan isi: sangat baik, baik, perlu bimbingan.',
      ])
      ->assertOk();
    $this->assertDatabaseHas('perangkat_rencana', [
      'target_id' => $tpId,
      'asesmen_bentuk' => 'Tes tertulis',
    ]);

    // Asesmen menjadi penilaian sumatif pengampu ini,
    // sama seperti dibuat dari Input Nilai Rapor.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/asesmen/penilaian', [
        'batas' => 70,
        'bobot' => 2,
      ])
      ->assertOk();
    $this->assertDatabaseHas('rapor_penilaian', [
      'pengampu_id' => $this->pengampuA->id,
      'target_id' => $tpId,
      'batas' => 70,
      'bobot' => 2,
    ]);

    // Membuatnya kedua kali ditolak, tidak dobel.
    $this->actingAs($this->guruA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/asesmen/penilaian', [
        'batas' => 70,
        'bobot' => 1,
      ])
      ->assertStatus(422);
    $this->assertDatabaseCount('rapor_penilaian', 1);

    // Operator hanya melihat: tidak menyimpan rencana dan
    // tidak membuat penilaian. Guru sekolah lain dan
    // orang tua ditolak.
    $this->actingAs($this->operatorA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id . '?tab=rencana')
      ->assertOk()
      ->assertSee('Sudah jadi penilaian sumatif');
    $this->actingAs($this->operatorA)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana', [
        'tujuan' => 'rencana dari operator',
      ])
      ->assertForbidden();
    $this->actingAs($this->guruB)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana', [
        'tujuan' => 'rencana sekolah lain',
      ])
      ->assertForbidden();
    $this->actingAs($this->orangTua)
      ->postJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana', [
        'tujuan' => 'rencana orang tua',
      ])
      ->assertForbidden();
    $this->assertDatabaseMissing('perangkat_rencana', [
      'tujuan' => 'rencana dari operator',
    ]);

    // Cetak satu paket perangkat berisi rencana ini.
    $this->actingAs($this->guruA)
      ->get('/perangkat-pembelajaran/' . $this->pengampuA->id . '/cetak/paket')
      ->assertOk()
      ->assertHeader('Content-Type', 'application/pdf');

    // Hapus rencana tidak menghapus TP dan penilaiannya.
    $this->actingAs($this->guruA)
      ->deleteJson('/perangkat-pembelajaran/' . $this->pengampuA->id . '/tp/' . $tpId . '/rencana')
      ->assertOk();
    $this->assertDatabaseMissing('perangkat_rencana', ['target_id' => $tpId]);
    $this->assertDatabaseHas('rapor_target_capaian', ['id' => $tpId]);
    $this->assertDatabaseHas('rapor_penilaian', ['target_id' => $tpId]);
  }

  #[Test]
  public function minggu_efektif_dihitung_dari_kaldik_dan_jadwal(): void
  {
    $hasil = MingguEfektif::hitung(
      $this->sekolahA->id,
      '2026/2027',
      1,
      [1 => 2, 3 => 2]
    );

    $mingguLibur = collect($hasil['minggu'])
      ->first(fn ($m) => $m['mulai']->format('Y-m-d') === '2026-07-13');
    $this->assertNotNull($mingguLibur);
    $this->assertFalse($mingguLibur['efektif']);
    $this->assertSame(0, $mingguLibur['hari_efektif']);
    $this->assertContains('Libur Uji', $mingguLibur['pengurang']);

    // Jam tersedia berasal dari jadwal Senin dan Rabu
    // pada hari efektif, jadi lebih besar dari nol dan
    // kelipatan jam per hari yang dijadwalkan.
    $this->assertGreaterThan(0, $hasil['total_jam_tersedia']);
    $this->assertSame(0, $hasil['total_jam_tersedia'] % 2);
    $this->assertGreaterThan(0, $hasil['total_minggu_efektif']);
    $this->assertLessThan($hasil['total_minggu'], $hasil['total_minggu_efektif']);
  }
}
