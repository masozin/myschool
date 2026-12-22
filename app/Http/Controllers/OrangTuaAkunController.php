<?php

namespace App\Http\Controllers;

use App\Models\OrangTuaAnak;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Kelola akun orang tua pantau Poin Siswa oleh
 * operator sekolah anaknya atau Admin (keputusan
 * pemilik 2026-12-21), memakai pola Generate Akun
 * PTK: nama pengguna dibuat sistem, kata sandi awal
 * acak ditampilkan sekali ke operator untuk
 * diteruskan ke orang tua, dan wajib diganti saat
 * login pertama.
 *
 * Operator hanya mengelola akun orang tua anak
 * sekolahnya; Admin semua sekolah lewat pemilih
 * sekolah. Satu akun boleh memantau lebih dari satu
 * anak, termasuk anak di sekolah berbeda: operator
 * sekolah lain menghubungkan anaknya ke akun yang
 * sudah ada dengan mengetik nama penggunanya persis
 * (orang tua menyebutkan nama penggunanya, operator
 * mencocokkan nama akun dengan data wali anaknya)
 * sesudah memeriksa nama akun itu. Orang tua tidak
 * bisa mengklaim anak sendiri tanpa operator.
 *
 * Reset kata sandi dan nonaktifkan hanya untuk akun
 * orang tua murni: akun yang juga berperan staf
 * (guru yang juga orang tua) tidak disentuh dari
 * sini, supaya halaman ini tidak menjadi jalan
 * operator mereset kata sandi guru.
 */
class OrangTuaAkunController extends Controller
{
  /** Sekolah konteks: Admin dari pemilih sekolah, selain itu sekolah PTK-nya. */
  private function sekolahKonteksId(): ?int
  {
    $user = Auth::user();

    if ($user->hasRole('Admin')) {
      if (request()->filled('sekolah_id')) {
        session(['admin_sekolah_id' => request()->integer('sekolah_id')]);
      }

      $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;

      if (!$sekolahId && Sekolah::count() === 1) {
        $sekolahId = Sekolah::value('id');
      }

      return $sekolahId ? (int) $sekolahId : null;
    }

    $sekolahId = $user->ptk?->sekolah_id;

    return $sekolahId ? (int) $sekolahId : null;
  }

  /** Siswa aktif sekolah ini, untuk pilihan anak yang dihubungkan. */
  private function daftarSiswaSekolah(int $sekolahId)
  {
    $semesterAktifId = Semester::where('is_active', true)->value('id');
    $rombelPerSiswa = $semesterAktifId
      ? RombelAnggota::with('rombel')
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterAktifId)
        ->get()
        ->keyBy('siswa_id')
      : collect();

    return Siswa::whereHas('registrasiTerbaru', function ($q) use ($sekolahId) {
      $q->where('status', 'aktif')->where('sekolah_id', $sekolahId);
    })
      ->orderBy('nama_siswa')
      ->get()
      ->map(fn ($s) => [
        'id' => (int) $s->id,
        'nama' => $s->nama_siswa,
        'nisn' => $s->nisn,
        'nama_rombel' => $rombelPerSiswa->get($s->id)?->rombel?->nama_rombel,
        // Isian awal dari data wali yang ada; operator
        // memeriksa dan boleh mengubahnya.
        'nama_wali' => $s->nama_wali ?: ($s->nama_ibu ?: $s->nama_ayah),
        'hubungan_wali' => $s->nama_wali ? 'Wali' : ($s->nama_ibu ? 'Ibu' : 'Ayah'),
        'no_hp_wali' => $s->no_hp_wali ?: $s->no_hp,
      ])
      ->values()
      ->all();
  }

  /** Akun orang tua yang terhubung ke anak sekolah ini. */
  private function daftarAkunSekolah(int $sekolahId): array
  {
    $hubungan = OrangTuaAnak::with(['orangTua', 'siswa'])
      ->where('sekolah_id', $sekolahId)
      ->orderBy('id')
      ->get();

    $jumlahSekolahLain = OrangTuaAnak::where('sekolah_id', '!=', $sekolahId)
      ->whereIn('user_id', $hubungan->pluck('user_id')->unique())
      ->selectRaw('user_id, COUNT(*) as jumlah')
      ->groupBy('user_id')
      ->pluck('jumlah', 'user_id');

    $akun = [];
    foreach ($hubungan as $h) {
      if (!$h->orangTua) {
        continue;
      }
      $userId = (int) $h->user_id;
      if (!isset($akun[$userId])) {
        $akun[$userId] = [
          'user_id' => $userId,
          'nama' => $h->orangTua->name,
          'user_name' => $h->orangTua->user_name,
          'no_hp' => $h->orangTua->no_hp,
          'nonaktif' => (bool) $h->orangTua->akun_nonaktif,
          'wajib_ganti' => (bool) $h->orangTua->wajib_ganti_sandi,
          'juga_staf' => $h->orangTua->hasAnyRole(User::PERAN_STAF),
          'anak_sekolah_lain' => (int) ($jumlahSekolahLain[$userId] ?? 0),
          'anak' => [],
        ];
      }
      $akun[$userId]['anak'][] = [
        'hubungan_id' => (int) $h->id,
        'nama' => $h->siswa?->nama_siswa ?? '-',
        'hubungan' => $h->hubungan,
      ];
    }

    $akun = array_values($akun);
    usort($akun, fn ($a, $b) => strcasecmp($a['nama'], $b['nama']));

    return $akun;
  }

  /** Halaman kelola akun orang tua sekolah konteks. */
  public function index()
  {
    $sekolahId = $this->sekolahKonteksId();

    return view('content.poin-siswa.orang-tua', [
      'sekolah' => $sekolahId
        ? Sekolah::with('detailTerbaru')->find($sekolahId)
        : null,
      'daftarAkun' => $sekolahId ? $this->daftarAkunSekolah($sekolahId) : [],
      'daftarSiswa' => $sekolahId ? $this->daftarSiswaSekolah($sekolahId) : [],
    ]);
  }

  /** Siswa ini anak aktif sekolah konteks. */
  private function siswaSekolahIni(int $sekolahId, int $siswaId): ?Siswa
  {
    return Siswa::whereHas('registrasiTerbaru', function ($q) use ($sekolahId) {
      $q->where('status', 'aktif')->where('sekolah_id', $sekolahId);
    })->find($siswaId);
  }

  /** Nama pengguna dari nama orang tua + angka acak, tidak bentrok. */
  private function buatUserName(string $nama): string
  {
    $dasar = Str::substr(Str::slug($nama, ''), 0, 24);
    if ($dasar === '') {
      $dasar = 'orangtua';
    }

    do {
      $userName = $dasar . random_int(1000, 9999);
    } while (User::where('user_name', $userName)->exists());

    return $userName;
  }

  /** Buat akun orang tua baru sekalian hubungkan anak pertamanya. */
  public function simpan(Request $request)
  {
    $sekolahId = $this->sekolahKonteksId();
    abort_unless($sekolahId, 404);

    $data = $request->validate([
      'siswa_id' => ['required', 'integer'],
      'nama' => ['required', 'string', 'max:255'],
      'hubungan' => ['required', 'in:Ayah,Ibu,Wali,Lainnya'],
      'no_hp' => ['nullable', 'string', 'max:30'],
    ], [
      'nama.required' => 'Isi nama orang tua/wali sesuai data wali siswa.',
    ]);

    $siswa = $this->siswaSekolahIni($sekolahId, (int) $data['siswa_id']);
    if (!$siswa) {
      return response()->json([
        'message' => 'Siswa itu bukan siswa aktif sekolah ini, jadi akunnya tidak dibuat.',
      ], 422);
    }

    $userName = $this->buatUserName($data['nama']);
    $kataSandiAwal = Str::random(12);

    $hasil = DB::transaction(function () use ($data, $siswa, $sekolahId, $userName, $kataSandiAwal) {
      $user = User::create([
        'name' => trim($data['nama']),
        'user_name' => $userName,
        'password' => Hash::make($kataSandiAwal),
        'no_hp' => $data['no_hp'] ?? null,
        'wajib_ganti_sandi' => true,
        'akun_nonaktif' => false,
      ]);

      $peran = Role::firstOrCreate([
        'name' => User::PERAN_ORANG_TUA,
        'guard_name' => 'web',
      ]);
      $user->assignRole($peran);

      OrangTuaAnak::create([
        'user_id' => $user->id,
        'siswa_id' => $siswa->id,
        'sekolah_id' => $sekolahId,
        'hubungan' => $data['hubungan'],
        'dibuat_oleh' => Auth::id(),
      ]);

      return $user;
    });

    return response()->json([
      'message' => 'Akun orang tua untuk ' . $siswa->nama_siswa . ' berhasil dibuat.',
      'data' => [
        'nama' => $hasil->name,
        'username' => $userName,
        'password' => $kataSandiAwal,
        'anak' => $siswa->nama_siswa,
      ],
    ]);
  }

  /**
   * Periksa akun orang tua yang sudah ada dari nama
   * penggunanya persis, supaya operator bisa
   * mencocokkan nama akun dengan data wali sebelum
   * menghubungkan anak (termasuk anak sekolah lain).
   * Yang ditampilkan hanya nama akun dan jumlah anak
   * yang sudah terhubung, bukan nama anaknya.
   */
  public function cariAkun(Request $request)
  {
    $data = $request->validate([
      'username' => ['required', 'string', 'max:255'],
    ]);

    $user = User::where('user_name', trim($data['username']))->first();
    if (!$user || !$user->hasRole(User::PERAN_ORANG_TUA)) {
      return response()->json([
        'message' => 'Akun orang tua dengan nama pengguna itu tidak ditemukan. '
          . 'Periksa lagi ejaannya, atau buat akun baru.',
      ], 404);
    }

    return response()->json([
      'data' => [
        'user_id' => (int) $user->id,
        'nama' => $user->name,
        'username' => $user->user_name,
        'nonaktif' => (bool) $user->akun_nonaktif,
        'jumlah_anak' => $user->orangTuaAnak()->count(),
      ],
    ]);
  }

  /** Hubungkan anak sekolah ini ke akun orang tua yang sudah ada. */
  public function hubungkan(Request $request)
  {
    $sekolahId = $this->sekolahKonteksId();
    abort_unless($sekolahId, 404);

    $data = $request->validate([
      'user_id' => ['required', 'integer'],
      'siswa_id' => ['required', 'integer'],
      'hubungan' => ['required', 'in:Ayah,Ibu,Wali,Lainnya'],
    ]);

    $user = User::find((int) $data['user_id']);
    if (!$user || !$user->hasRole(User::PERAN_ORANG_TUA)) {
      return response()->json([
        'message' => 'Akun itu bukan akun orang tua, jadi anak tidak dihubungkan.',
      ], 422);
    }

    // Operator hanya menghubungkan ke akun yang sudah
    // terhubung ke sekolahnya, atau akun yang nama
    // penggunanya baru saja diperiksa lewat cariAkun
    // (anak sekolah lain). Admin boleh semua akun
    // orang tua.
    $sudahDiSekolahIni = OrangTuaAnak::where('user_id', $user->id)
      ->where('sekolah_id', $sekolahId)
      ->exists();
    if (!Auth::user()->hasRole('Admin')
      && !$sudahDiSekolahIni
      && trim((string) $request->input('username_diperiksa')) !== $user->user_name) {
      return response()->json([
        'message' => 'Periksa dulu nama pengguna akun orang tua itu, '
          . 'lalu hubungkan anaknya.',
      ], 422);
    }

    $siswa = $this->siswaSekolahIni($sekolahId, (int) $data['siswa_id']);
    if (!$siswa) {
      return response()->json([
        'message' => 'Siswa itu bukan siswa aktif sekolah ini, jadi tidak dihubungkan.',
      ], 422);
    }

    $sudahTerhubung = OrangTuaAnak::where('user_id', $user->id)
      ->where('siswa_id', $siswa->id)
      ->where('sekolah_id', $sekolahId)
      ->exists();
    if ($sudahTerhubung) {
      return response()->json([
        'message' => $user->name . ' sudah terhubung ke ' . $siswa->nama_siswa . '.',
      ], 422);
    }

    OrangTuaAnak::create([
      'user_id' => $user->id,
      'siswa_id' => $siswa->id,
      'sekolah_id' => $sekolahId,
      'hubungan' => $data['hubungan'],
      'dibuat_oleh' => Auth::id(),
    ]);

    return response()->json([
      'message' => $siswa->nama_siswa . ' sekarang terhubung ke akun ' . $user->name . '.',
    ]);
  }

  /** Lepas hubungan anak sekolah ini dari akun orang tuanya. */
  public function lepas(int $hubunganId)
  {
    $sekolahId = $this->sekolahKonteksId();
    abort_unless($sekolahId, 404);

    $hubungan = OrangTuaAnak::with(['orangTua', 'siswa'])
      ->where('sekolah_id', $sekolahId)
      ->find($hubunganId);
    abort_unless($hubungan, 404);

    $namaAnak = $hubungan->siswa?->nama_siswa ?? 'anak itu';
    $namaOrangTua = $hubungan->orangTua?->name ?? 'orang tua itu';
    $hubungan->delete();

    return response()->json([
      'message' => 'Hubungan ' . $namaOrangTua . ' ke ' . $namaAnak
        . ' dilepas. Akunnya tetap ada untuk anak lain yang masih terhubung.',
    ]);
  }

  /**
   * Akun orang tua yang boleh disentuh dari sekolah
   * konteks ini: terhubung ke anak sekolah ini, dan
   * orang tua murni (bukan akun staf).
   */
  private function akunBolehDikelola(int $sekolahId, int $userId): ?User
  {
    $user = User::find($userId);
    if (!$user || !$user->orangTuaMurni()) {
      return null;
    }

    // Akun yang data PTK-nya berkuasa (jabatan atau peran
    // tambahan Kepala/Operator) walau peran loginnya baru
    // Orang Tua tetap hanya disentuh Admin lewat jalur ini.
    if ($user->berkuasa() && !Auth::user()->hasRole('Admin')) {
      return null;
    }

    $terhubungDiSini = OrangTuaAnak::where('user_id', $user->id)
      ->where('sekolah_id', $sekolahId)
      ->exists();

    return $terhubungDiSini ? $user : null;
  }

  /** Reset kata sandi orang tua: acak baru, ditampilkan sekali. */
  public function resetSandi(int $userId)
  {
    $sekolahId = $this->sekolahKonteksId();
    abort_unless($sekolahId, 404);

    $user = $this->akunBolehDikelola($sekolahId, $userId);
    if (!$user) {
      return response()->json([
        'message' => 'Akun itu tidak dapat direset dari sekolah ini.',
      ], 403);
    }

    $kataSandiBaru = Str::random(12);
    $user->forceFill([
      'password' => Hash::make($kataSandiBaru),
      'wajib_ganti_sandi' => true,
    ])->save();

    return response()->json([
      'message' => 'Kata sandi ' . $user->name . ' berhasil direset.',
      'data' => [
        'nama' => $user->name,
        'username' => $user->user_name,
        'password' => $kataSandiBaru,
      ],
    ]);
  }

  /** Nonaktifkan atau aktifkan lagi akun orang tua. */
  public function status(Request $request, int $userId)
  {
    $sekolahId = $this->sekolahKonteksId();
    abort_unless($sekolahId, 404);

    $data = $request->validate([
      'nonaktif' => ['required', 'boolean'],
    ]);

    $user = $this->akunBolehDikelola($sekolahId, $userId);
    if (!$user) {
      return response()->json([
        'message' => 'Akun itu tidak dapat diubah statusnya dari sekolah ini.',
      ], 403);
    }

    $user->forceFill(['akun_nonaktif' => (bool) $data['nonaktif']])->save();

    if ($data['nonaktif']) {
      // Keluarkan dari semua perangkat/sesi yang sedang
      // berjalan, bukan hanya menolak login berikutnya.
      $user->tokens()->delete();
      if (Schema::hasTable('sessions')) {
        DB::table('sessions')->where('user_id', $user->id)->delete();
      }
    }

    $anakSekolahLain = OrangTuaAnak::where('user_id', $user->id)
      ->where('sekolah_id', '!=', $sekolahId)
      ->count();
    $catatanLain = $anakSekolahLain > 0
      ? ' Akun ini juga terhubung ke ' . $anakSekolahLain
        . ' anak di sekolah lain, jadi pantauan anak itu ikut '
        . ($data['nonaktif'] ? 'tertutup.' : 'terbuka lagi.')
      : '';

    return response()->json([
      'message' => ($data['nonaktif']
        ? 'Akun ' . $user->name . ' dinonaktifkan dan tidak bisa masuk lagi.'
        : 'Akun ' . $user->name . ' diaktifkan lagi.')
        . $catatanLain,
    ]);
  }
}
