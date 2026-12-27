<?php

namespace Tests\Feature;

use App\Helpers\FiturHelper;
use App\Models\Fitur;
use App\Models\Kurikulum;
use App\Models\OrangTuaAnak;
use App\Models\PoinCatatan;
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
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Uji akun orang tua pantau Poin Siswa (2026-12-21):
 * orang tua hanya melihat anak terhubungnya, catatan
 * baru ditahan tampil 1 hari, anak orang lain dan
 * modul lain ditolak, guru/operator tidak masuk
 * halaman orang tua, fitur poin sekolah yang mati
 * menyembunyikan anak sekolah itu, dan operator hanya
 * mengelola akun orang tua anak sekolahnya.
 *
 * Cara menjalankan sama dengan KeamananDuaSekolahTest:
 * database MySQL testing terpisah bernama mengandung
 * "test", mis. myschool_testing, lalu
 * php artisan test --filter=OrangTuaPantauPoinTest
 * Test dilewati (skip) bila env itu belum diset.
 */
class OrangTuaPantauPoinTest extends TestCase
{
  use RefreshDatabase;

  private Semester $semester;
  private Sekolah $sekolahA;
  private Sekolah $sekolahB;
  private User $operatorA;
  private User $operatorB;
  private User $guruA;
  private Siswa $anakA1;
  private Siswa $anakA2;
  private Siswa $anakB;
  private User $orangTua;
  private OrangTuaAnak $hubunganA1;
  private OrangTuaAnak $hubunganB;
  private PoinCatatan $catatanLama;
  private PoinCatatan $catatanBaru;
  private PoinCatatan $catatanAnakLain;

  protected function setUp(): void
  {
    $koneksi = (string) (getenv('DB_CONNECTION') ?: '');
    $database = (string) (getenv('DB_DATABASE') ?: '');
    if ($koneksi !== 'mysql' || !str_contains($database, 'test')) {
      $this->markTestSkipped(
        'Uji orang tua butuh database MySQL testing terpisah. '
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
    // Migrasi Poin Siswa sudah mendaftarkan fitur ini,
    // jadi ambil baris yang ada, jangan buat lagi.
    $fiturPoin = Fitur::firstOrCreate(
      ['kode' => 'sistem-point'],
      ['nama' => 'Poin Siswa']
    );

    $this->sekolahA = $this->buatSekolah('11111111', 'SD Sekolah A', $fiturPoin);
    $this->sekolahB = $this->buatSekolah('22222222', 'SD Sekolah B', $fiturPoin);

    [$this->operatorA] = $this->buatStaf('Operator A', 'Operator Sekolah', $this->sekolahA);
    [$this->operatorB] = $this->buatStaf('Operator B', 'Operator Sekolah', $this->sekolahB);
    [$this->guruA, $ptkGuruA] = $this->buatStaf('Guru A', 'Guru', $this->sekolahA);
    $ptkGuruA->forceFill(['no_hp' => '081234567890'])->save();
    [, $ptkGuruB] = $this->buatStaf('Guru B', 'Guru', $this->sekolahB);

    $this->anakA1 = $this->buatSiswa('Anak Pertama A', '1000000001', $this->sekolahA);
    $this->anakA2 = $this->buatSiswa('Anak Orang Lain A', '1000000002', $this->sekolahA);
    $this->anakB = $this->buatSiswa('Anak Sekolah B', '1000000003', $this->sekolahB);

    $rombelA = Rombel::create([
      'nama_rombel' => '4.A', 'tingkat' => 4,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruA->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);
    // Nama rombel ala Dapodik sudah berawalan "Kelas";
    // labelnya tidak boleh menjadi "Kelas Kelas 5".
    $rombelB = Rombel::create([
      'nama_rombel' => 'Kelas 5', 'tingkat' => 5,
      'kurikulum_id' => $kurikulum->id,
      'semester_id' => $this->semester->id,
      'ptk_id' => $ptkGuruB->id,
      'sekolah_id' => $this->sekolahB->id,
    ]);
    foreach ([[$this->anakA1, $rombelA, $this->sekolahA],
      [$this->anakA2, $rombelA, $this->sekolahA],
      [$this->anakB, $rombelB, $this->sekolahB]] as [$siswa, $rombel, $sekolah]) {
      RombelAnggota::create([
        'siswa_id' => $siswa->id,
        'rombel_id' => $rombel->id,
        'semester_id' => $this->semester->id,
        'sekolah_id' => $sekolah->id,
      ]);
    }

    // Orang tua memantau anak A1 dan anak B (beda sekolah).
    $this->orangTua = User::factory()->create([
      'name' => 'Ibu Pantau',
      'user_name' => 'ibupantau1234',
    ]);
    $this->orangTua->assignRole('Orang Tua');
    $this->hubunganA1 = OrangTuaAnak::create([
      'user_id' => $this->orangTua->id,
      'siswa_id' => $this->anakA1->id,
      'sekolah_id' => $this->sekolahA->id,
      'hubungan' => 'Ibu',
    ]);
    $this->hubunganB = OrangTuaAnak::create([
      'user_id' => $this->orangTua->id,
      'siswa_id' => $this->anakB->id,
      'sekolah_id' => $this->sekolahB->id,
      'hubungan' => 'Ibu',
    ]);

    Storage::disk('local')->put('bukti-poin/uji/lama.jpg', 'isi-foto-lama');
    Storage::disk('local')->put('bukti-poin/uji/baru.jpg', 'isi-foto-baru');
    Storage::disk('local')->put('bukti-poin/uji/lain.jpg', 'isi-foto-lain');

    // Catatan lama (2 hari) sudah tampil; catatan baru
    // (baru dicatat) masih ditahan dari orang tua.
    $this->catatanLama = $this->buatCatatan(
      $this->sekolahA, $this->anakA1, 'pelanggaran', 'Terlambat Lama', 5,
      'bukti-poin/uji/lama.jpg', now()->subDays(2)
    );
    $this->catatanBaru = $this->buatCatatan(
      $this->sekolahA, $this->anakA1, 'pelanggaran', 'Berkelahi Baru', 50,
      'bukti-poin/uji/baru.jpg', now()
    );
    $this->catatanAnakLain = $this->buatCatatan(
      $this->sekolahA, $this->anakA2, 'prestasi', 'Juara Anak Lain', 25,
      'bukti-poin/uji/lain.jpg', now()->subDays(2)
    );
  }

  private function buatSekolah(string $npsn, string $nama, Fitur $fiturPoin): Sekolah
  {
    $sekolah = Sekolah::create(['npsn' => $npsn, 'jenjang' => 'SD']);
    $sekolah->sekolahDetail()->create([
      'semester_id' => $this->semester->id,
      'nama_sekolah' => $nama,
      'kepala_sekolah' => 'Kepala ' . $nama,
    ]);
    DB::table('tabel_fitur_sekolah')->updateOrInsert(
      ['sekolah_id' => $sekolah->id, 'fitur_id' => $fiturPoin->id], [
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
      // tempat_lahir, tgl_lahir, agama wajib tanpa
      // default di tabel_siswa.
      'tempat_lahir' => 'Kota Uji',
      'tgl_lahir' => '2016-05-17',
      'agama' => 'Islam',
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

  private function buatCatatan(
    Sekolah $sekolah,
    Siswa $siswa,
    string $kategori,
    string $nama,
    int $poin,
    string $buktiPath,
    $dicatatPada
  ): PoinCatatan {
    $catatan = PoinCatatan::create([
      'sekolah_id' => $sekolah->id,
      'siswa_id' => $siswa->id,
      'semester_id' => $this->semester->id,
      'kategori' => $kategori,
      'nama_kejadian' => $nama,
      'poin' => $poin,
      'tanggal' => now()->toDateString(),
      'bukti_path' => $buktiPath,
      'bukti_nama' => basename($buktiPath),
      'dicatat_oleh' => $this->guruA->id,
    ]);
    $catatan->forceFill([
      'created_at' => $dicatatPada,
      'updated_at' => $dicatatPada,
    ])->save();

    return $catatan->fresh();
  }

  #[Test]
  public function orang_tua_melihat_anaknya_saja_dan_catatan_baru_ditahan(): void
  {
    $this->actingAs($this->orangTua);

    $this->get('/pantau-anak')
      ->assertOk()
      ->assertSee('Anak Pertama A')
      ->assertSee('Anak Sekolah B')
      ->assertDontSee('Anak Orang Lain A')
      ->assertSee('Terlambat Lama')
      // Catatan baru belum tampil dan tidak ikut total.
      ->assertDontSee('Berkelahi Baru')
      ->assertDontSee('Juara Anak Lain')
      // Kelas dan wali kelas anak tampil walau akun
      // orang tua tidak punya PTK/sekolah sendiri.
      ->assertSee('Kelas 4.A')
      ->assertSee('Kelas 5')
      ->assertDontSee('Kelas Kelas')
      ->assertSee('Guru A')
      // Tombol WhatsApp wali kelas dari nomor PTK.
      ->assertSee('https://wa.me/6281234567890', false);
  }

  #[Test]
  public function orang_tua_ditolak_modul_lain_dan_anak_orang_lain(): void
  {
    $this->actingAs($this->orangTua);

    $this->get('/home')->assertRedirect(route('pantau-anak.index'));
    $this->get('/poin-siswa')->assertRedirect(route('pantau-anak.index'));
    $this->get('/siswa')->assertRedirect(route('pantau-anak.index'));
    $this->get('/user/profile')->assertRedirect(route('pantau-anak.index'));
    $this->postJson('/umpan-balik', [])->assertForbidden();

    // Foto bukti anak sendiri yang sudah tampil boleh,
    // yang masih ditahan dan milik anak lain ditolak.
    $this->get('/pantau-anak/bukti/' . $this->catatanLama->id)->assertOk();
    $this->get('/pantau-anak/bukti/' . $this->catatanBaru->id)->assertNotFound();
    $this->get('/pantau-anak/bukti/' . $this->catatanAnakLain->id)->assertNotFound();

    // Cetak hubungan orang lain ditolak.
    $orangLain = User::factory()->create();
    $orangLain->assignRole('Orang Tua');
    $hubunganLain = OrangTuaAnak::create([
      'user_id' => $orangLain->id,
      'siswa_id' => $this->anakA2->id,
      'sekolah_id' => $this->sekolahA->id,
      'hubungan' => 'Ayah',
    ]);
    $this->get('/pantau-anak/cetak/' . $hubunganLain->id)->assertNotFound();
    $this->get('/pantau-anak/cetak/' . $this->hubunganA1->id)->assertOk();
  }

  #[Test]
  public function guru_dan_operator_tidak_masuk_halaman_orang_tua(): void
  {
    $this->actingAs($this->guruA);
    $this->get('/pantau-anak')->assertForbidden();

    $this->actingAs($this->operatorA);
    $this->withSession(['semester_id' => $this->semester->id]);
    $this->get('/pantau-anak')->assertForbidden();
    // Alamat lama diarahkan ke tab Orang Tua di
    // Manajemen Akun sejak halaman itu dibuat.
    $this->get('/poin-siswa/orang-tua')
      ->assertRedirect(route('manajemen-akun.index', ['tab' => 'orang-tua']));
  }

  #[Test]
  public function fitur_poin_mati_menyembunyikan_anak_sekolah_itu(): void
  {
    DB::table('tabel_fitur_sekolah')
      ->where('sekolah_id', $this->sekolahB->id)
      ->update(['aktif' => false]);
    FiturHelper::clearCache($this->sekolahB->id);

    $this->actingAs($this->orangTua);
    $this->get('/pantau-anak')
      ->assertOk()
      ->assertSee('Anak Pertama A')
      ->assertDontSee('Anak Sekolah B');
    $this->get('/pantau-anak/cetak/' . $this->hubunganB->id)->assertNotFound();
  }

  #[Test]
  public function wajib_ganti_sandi_saat_masuk_pertama(): void
  {
    $this->orangTua->forceFill(['wajib_ganti_sandi' => true])->save();
    $this->actingAs($this->orangTua);

    $this->get('/pantau-anak')->assertRedirect(route('pantau-anak.ganti-sandi'));
    $this->post('/pantau-anak/ganti-sandi', [
      'kata_sandi_sekarang' => 'password',
      'kata_sandi_baru' => 'sandi-baru-ortu',
      'kata_sandi_baru_confirmation' => 'sandi-baru-ortu',
    ])->assertRedirect(route('pantau-anak.index'));

    $this->assertFalse((bool) $this->orangTua->fresh()->wajib_ganti_sandi);
    $this->get('/pantau-anak')->assertOk();
  }

  #[Test]
  public function operator_membuat_menghubungkan_dan_melepas_akun_orang_tua(): void
  {
    $this->actingAs($this->operatorA);
    $this->withSession(['semester_id' => $this->semester->id]);

    // Anak sekolah lain tidak bisa dibuatkan akun dari sini.
    $this->postJson('/poin-siswa/orang-tua', [
      'siswa_id' => $this->anakB->id,
      'nama' => 'Ibu Anak B',
      'hubungan' => 'Ibu',
    ])->assertUnprocessable();

    $respons = $this->postJson('/poin-siswa/orang-tua', [
      'siswa_id' => $this->anakA2->id,
      'nama' => 'Ibu Anak Orang Lain A',
      'hubungan' => 'Ibu',
      'no_hp' => '081298765432',
    ])->assertOk();
    $username = $respons->json('data.username');
    $this->assertNotEmpty($username);
    $this->assertNotEmpty($respons->json('data.password'));

    $akunBaru = User::where('user_name', $username)->firstOrFail();
    $this->assertTrue($akunBaru->orangTuaMurni());
    $this->assertTrue((bool) $akunBaru->wajib_ganti_sandi);
    $this->assertDatabaseHas('orang_tua_anak', [
      'user_id' => $akunBaru->id,
      'siswa_id' => $this->anakA2->id,
      'sekolah_id' => $this->sekolahA->id,
    ]);

    // Hubungkan anak lain sekolah ini ke akun yang sama.
    $this->postJson('/poin-siswa/orang-tua/hubungkan', [
      'user_id' => $akunBaru->id,
      'siswa_id' => $this->anakA1->id,
      'hubungan' => 'Ibu',
    ])->assertOk();

    // Operator sekolah lain tidak bisa mereset akun ini.
    $this->actingAs($this->operatorB);
    $this->withSession(['semester_id' => $this->semester->id]);
    $this->postJson('/poin-siswa/orang-tua/' . $akunBaru->id . '/reset-sandi')
      ->assertForbidden();

    // Lepas hubungan dari sekolah anaknya.
    $this->actingAs($this->operatorA);
    $this->withSession(['semester_id' => $this->semester->id]);
    $hubungan = OrangTuaAnak::where('user_id', $akunBaru->id)
      ->where('siswa_id', $this->anakA1->id)
      ->firstOrFail();
    $this->deleteJson('/poin-siswa/orang-tua/hubungan/' . $hubungan->id)
      ->assertOk();
    $this->assertDatabaseMissing('orang_tua_anak', ['id' => $hubungan->id]);
  }

  #[Test]
  public function akun_nonaktif_tidak_bisa_masuk(): void
  {
    $this->actingAs($this->operatorA);
    $this->withSession(['semester_id' => $this->semester->id]);
    $this->postJson('/poin-siswa/orang-tua/' . $this->orangTua->id . '/status', [
      'nonaktif' => 1,
    ])->assertOk();

    $this->post('/logout');
    $this->post('/login', [
      'email' => 'ibupantau1234',
      'password' => 'password',
    ]);
    $this->assertGuest();
  }
}
