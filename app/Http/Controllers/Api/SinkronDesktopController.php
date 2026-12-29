<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ptk;
use App\Models\SinkronAksesSekolah;
use App\Models\SinkronAmbilSandiLog;
use App\Models\SinkronArkasLokasi;
use App\Models\SinkronArkasSandi;
use App\Models\SinkronSesiPerangkat;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Login operator untuk aplikasi desktop Sinkron MySchool.
 *
 * Operator masuk memakai akun MySchool-nya sendiri (email
 * atau user_name/NIP + kata sandi, aturan sama dengan login
 * web dan mobile). Server tahu sekolahnya dari data PTK,
 * jadi token agen tidak dimasukkan manual lagi: aplikasi
 * menerima token sesi per perangkat yang terikat sekolah
 * itu, dan token sesi itulah yang dipakai sinkron Dapodik
 * dan ARKAS (middleware bos.token mengenalinya).
 *
 * Sandi database ARKAS tidak ikut dikirim saat login.
 * Aplikasi mengambilnya terpisah hanya saat sinkron ARKAS
 * berjalan, lewat HTTPS, sesudah sesi terbukti sah dan
 * sekolahnya tidak dicabut aksesnya; setiap pengambilan
 * tercatat. Jalan lama token manual tetap hidup di server
 * sampai cara baru ini terbukti, tetapi token manual tidak
 * bisa mengambil sandi karena tidak terikat akun operator.
 */
class SinkronDesktopController extends Controller
{
  /** Susunan jawaban login/saya yang dilihat aplikasi. */
  private function ringkasan(SinkronSesiPerangkat $sesi, ?string $tokenAsli = null): array
  {
    $pengguna = $sesi->pengguna;
    $sekolah = $sesi->sekolah;

    $hasil = [
      'pengguna' => [
        'id' => $pengguna?->id,
        'nama' => $pengguna?->name,
        'user_name' => $pengguna?->user_name,
      ],
      'sekolah' => [
        'id' => $sekolah?->id,
        'nama_sekolah' => $sekolah?->detailTerbaru?->nama_sekolah,
        'npsn' => $sekolah?->npsn,
      ],
      // Aplikasi tahu sandi tersedia atau belum, tanpa
      // isinya ikut terkirim saat login.
      'arkas_sandi_tersedia' => SinkronArkasSandi::berlaku() !== null,
      // Lokasi bukan rahasia: aplikasi memakainya untuk
      // mencari berkas database ARKAS di PC operator.
      'arkas_lokasi_database' => SinkronArkasLokasi::daftar(),
      'kedaluwarsa_pada' => $sesi->kedaluwarsa_pada?->toIso8601String(),
    ];

    if ($tokenAsli !== null) {
      $hasil['token'] = $tokenAsli;
    }

    return $hasil;
  }

  /**
   * PTK operator milik akun ini, dibaca tanpa lingkup
   * sekolah aktor karena belum ada konteks sekolah saat
   * login. Operator dikenali dari peran login, jabatan,
   * atau peran tambahan, karena ketiganya bisa belum sinkron.
   */
  private function ptkOperator(User $user): ?Ptk
  {
    $ptk = Ptk::withoutGlobalScopes()
      ->where('user_id', $user->id)
      ->first();

    if (!$ptk || !$ptk->sekolah_id) {
      return null;
    }

    $peran = array_merge(
      [(string) ($ptk->jabatan ?? '')],
      is_array($ptk->peran_tambahan) ? $ptk->peran_tambahan : []
    );
    $peran = array_map(fn ($nama) => trim((string) $nama), $peran);

    if (!$user->hasRole('Operator Sekolah')
      && !in_array('Operator Sekolah', $peran, true)) {
      return null;
    }

    return $ptk;
  }

  public function login(Request $request)
  {
    $data = $request->validate([
      // BUKAN format email: isinya boleh email atau user_name (NIP).
      'email' => ['required', 'string', 'max:255'],
      'password' => ['required', 'string'],
      'nama_perangkat' => ['nullable', 'string', 'max:100'],
    ]);

    $isian = trim($data['email']);

    // Batas percobaan seperti login mobile: 5 kegagalan per
    // menit untuk pasangan isian + alamat yang sama.
    $kunciBatas = 'login-sinkron:' . Str::lower($isian) . '|' . $request->ip();
    if (RateLimiter::tooManyAttempts($kunciBatas, 5)) {
      return response()->json([
        'message' => 'Terlalu banyak percobaan masuk. Tunggu '
          . RateLimiter::availableIn($kunciBatas) . ' detik, lalu coba lagi.',
      ], 429);
    }

    $user = User::where('email', $isian)->orWhere('user_name', $isian)->first();

    if (!$user || !Hash::check($data['password'], $user->password)) {
      RateLimiter::hit($kunciBatas, 60);
      return response()->json([
        'message' => 'Email/NIP atau kata sandi salah.',
      ], 401);
    }

    if ($user->akun_nonaktif) {
      return response()->json([
        'message' => 'Akun ini sudah dinonaktifkan. Hubungi Admin.',
      ], 403);
    }

    if ($user->wajib_ganti_sandi) {
      return response()->json([
        'message' => 'Kata sandi awal harus diganti dulu lewat halaman web MySchool, baru bisa masuk aplikasi sinkron.',
      ], 403);
    }

    $ptk = $this->ptkOperator($user);
    if (!$ptk) {
      return response()->json([
        'message' => 'Akun ini bukan operator sekolah, jadi tidak bisa masuk aplikasi sinkron.',
      ], 403);
    }

    if (($ptk->status ?? 'aktif') !== 'aktif') {
      return response()->json([
        'message' => 'Data PTK akun ini sudah tidak aktif. Hubungi Admin.',
      ], 403);
    }

    if (!SinkronAksesSekolah::bolehSinkron((int) $ptk->sekolah_id)) {
      return response()->json([
        'message' => 'Akses sinkron sekolah ini sedang dicabut Admin. Hubungi Admin untuk mengaktifkannya lagi.',
      ], 403);
    }

    RateLimiter::clear($kunciBatas);

    $tokenAsli = Str::random(64);
    $sesi = SinkronSesiPerangkat::create([
      'sekolah_id' => (int) $ptk->sekolah_id,
      'user_id' => $user->id,
      'nama_perangkat' => $data['nama_perangkat'] ?? null,
      'token_hash' => hash('sha256', $tokenAsli),
      'terakhir_dipakai' => now(),
      'kedaluwarsa_pada' => now()->addDays(90),
    ]);

    return response()->json($this->ringkasan($sesi, $tokenAsli));
  }

  /**
   * Sesi perangkat dari token yang dikirim aplikasi,
   * sekaligus memastikan akun dan sekolahnya masih boleh.
   * Mengembalikan [sesi, null] atau [null, jawaban galat].
   */
  private function sesiSah(Request $request): array
  {
    $token = $request->bearerToken() ?: $request->header('X-Bos-Token');
    $sesi = SinkronSesiPerangkat::dariToken($token);

    if (!$sesi || !$sesi->masihBerlaku()) {
      return [null, response()->json([
        'message' => 'Sesi sinkron sudah tidak berlaku. Masuk lagi memakai akun operator.',
      ], 401)];
    }

    $pengguna = $sesi->pengguna;
    if (!$pengguna || $pengguna->akun_nonaktif) {
      return [null, response()->json([
        'message' => 'Akun operator sudah tidak aktif. Hubungi Admin.',
      ], 403)];
    }

    $ptk = $this->ptkOperator($pengguna);
    if (!$ptk || (int) $ptk->sekolah_id !== (int) $sesi->sekolah_id
      || ($ptk->status ?? 'aktif') !== 'aktif') {
      return [null, response()->json([
        'message' => 'Akun ini bukan lagi operator sekolah tersebut. Masuk lagi memakai akun operator.',
      ], 403)];
    }

    if (!SinkronAksesSekolah::bolehSinkron((int) $sesi->sekolah_id)) {
      return [null, response()->json([
        'message' => 'Akses sinkron sekolah ini sedang dicabut Admin. Hubungi Admin untuk mengaktifkannya lagi.',
      ], 403)];
    }

    // Perpanjang masa berlaku sesi yang masih dipakai,
    // sama seperti token mobile.
    $isian = ['terakhir_dipakai' => now()];
    if ($sesi->kedaluwarsa_pada === null
      || $sesi->kedaluwarsa_pada->lt(now()->addDays(30))) {
      $isian['kedaluwarsa_pada'] = now()->addDays(90);
    }
    $sesi->forceFill($isian)->saveQuietly();

    return [$sesi, null];
  }

  public function saya(Request $request)
  {
    [$sesi, $galat] = $this->sesiSah($request);
    if ($galat) {
      return $galat;
    }

    return response()->json($this->ringkasan($sesi));
  }

  /**
   * Ambil sandi database ARKAS untuk membuka berkas ARKAS
   * di PC operator. Hanya sesi login operator yang sah,
   * hanya untuk sekolahnya, dan tercatat setiap kali.
   */
  public function ambilSandiArkas(Request $request)
  {
    [$sesi, $galat] = $this->sesiSah($request);
    if ($galat) {
      return $galat;
    }

    // Pengambilan wajar hanya sekali per sinkron ARKAS;
    // batasi supaya token bocor tidak bisa memanen berulang.
    $kunciBatas = 'ambil-sandi-arkas:' . $sesi->id;
    if (RateLimiter::tooManyAttempts($kunciBatas, 10)) {
      return response()->json([
        'message' => 'Terlalu sering mengambil sandi ARKAS. Tunggu '
          . RateLimiter::availableIn($kunciBatas) . ' detik, lalu coba lagi.',
      ], 429);
    }
    RateLimiter::hit($kunciBatas, 60);

    $baris = SinkronArkasSandi::berlaku();
    if (!$baris) {
      return response()->json([
        'message' => 'Sandi database ARKAS belum diisi Admin di MySchool. Minta Admin mengisinya di Pengaturan, Sinkron Desktop.',
      ], 404);
    }

    SinkronAmbilSandiLog::create([
      'sekolah_id' => (int) $sesi->sekolah_id,
      'user_id' => (int) $sesi->user_id,
      'sesi_id' => (int) $sesi->id,
      'ip' => $request->ip(),
    ]);

    return response()->json([
      'sandi' => $baris->sandi,
      'arkas_lokasi_database' => SinkronArkasLokasi::daftar(),
    ]);
  }

  /** Keluar dari aplikasi: sesi perangkat ini dicabut. */
  public function logout(Request $request)
  {
    $token = $request->bearerToken() ?: $request->header('X-Bos-Token');
    $sesi = SinkronSesiPerangkat::dariToken($token);

    if ($sesi && $sesi->dicabut_pada === null) {
      $sesi->forceFill(['dicabut_pada' => now()])->saveQuietly();
    }

    return response()->json([
      'message' => 'Sudah keluar. Sesi perangkat ini dicabut.',
    ]);
  }
}
