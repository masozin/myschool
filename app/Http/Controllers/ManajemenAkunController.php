<?php

namespace App\Http\Controllers;

use App\Helpers\FiturHelper;
use App\Models\OrangTuaAnak;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Support\KonteksSekolah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Manajemen Akun (keputusan pemilik 2026-12-21): satu
 * halaman untuk akun orang tua, PTK, siswa (tab
 * disiapkan, belum dipakai), dan daftar akun per
 * sekolah khusus Admin. Menggantikan halaman pengguna
 * lama dan halaman akun orang tua di Poin Siswa,
 * supaya tidak ada dua tempat mengelola akun.
 *
 * Kewenangan: operator hanya akun sekolahnya, Admin
 * semua sekolah lewat pemilih sekolah. Operator tidak
 * menyentuh akun Admin, Kepala Sekolah, dan Operator
 * Sekolah lain. Reset kata sandi selalu acak,
 * ditampilkan sekali, dan mencabut token mobile lewat
 * pengamat model User.
 */
class ManajemenAkunController extends Controller
{
  private function isAdmin(): bool
  {
    return Auth::user()->hasRole('Admin');
  }

  public function index(Request $request)
  {
    $sekolahId = KonteksSekolah::idAktif();
    $tab = $request->query('tab', 'orang-tua');
    if (!in_array($tab, ['orang-tua', 'ptk', 'siswa', 'sekolah'], true)) {
      $tab = 'orang-tua';
    }
    if ($tab === 'sekolah' && !$this->isAdmin()) {
      $tab = 'orang-tua';
    }

    $daftarAkunOrangTua = $sekolahId ? $this->daftarAkunOrangTua($sekolahId) : [];
    $daftarPtk = $sekolahId ? $this->daftarPtk($sekolahId) : [];
    $ringkasanSekolah = $this->isAdmin() ? $this->ringkasanSekolah() : [];

    return view('content.manajemen-akun.index', [
      'tab' => $tab,
      'isAdmin' => $this->isAdmin(),
      'sekolah' => $sekolahId
        ? Sekolah::with('detailTerbaru')->find($sekolahId)
        : null,
      'daftarSekolah' => $this->isAdmin()
        ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
        : collect(),
      'daftarAkunOrangTua' => $daftarAkunOrangTua,
      'ringkasanOrangTua' => [
        'total' => count($daftarAkunOrangTua),
        'belum_ganti' => collect($daftarAkunOrangTua)
          ->where('wajib_ganti', true)->count(),
        'nonaktif' => collect($daftarAkunOrangTua)
          ->where('nonaktif', true)->count(),
      ],
      'daftarSiswa' => $sekolahId ? $this->daftarSiswa($sekolahId) : [],
      'daftarRombel' => $sekolahId ? $this->daftarRombel($sekolahId) : [],
      'daftarPtk' => $daftarPtk,
      'ringkasanPtk' => [
        'total' => count($daftarPtk),
        'punya_akun' => collect($daftarPtk)
          ->filter(fn ($ptk) => $ptk['user_id'])->count(),
        'belum_punya' => collect($daftarPtk)
          ->filter(fn ($ptk) => !$ptk['user_id'])->count(),
        'belum_ganti' => collect($daftarPtk)
          ->where('wajib_ganti', true)->count(),
      ],
      'ringkasanSekolah' => $ringkasanSekolah,
      'totalSekolah' => [
        'sekolah' => count($ringkasanSekolah),
        'akun_ptk' => collect($ringkasanSekolah)->sum('akun_ptk'),
        'akun_orang_tua' => collect($ringkasanSekolah)->sum('akun_orang_tua'),
      ],
    ]);
  }

  /** Akun orang tua terhubung ke anak sekolah ini. */
  private function daftarAkunOrangTua(int $sekolahId): array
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

  /** Siswa aktif sekolah ini untuk pilihan hubungkan anak. */
  private function daftarSiswa(int $sekolahId): array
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
        'nama_wali' => $s->nama_wali ?: ($s->nama_ibu ?: $s->nama_ayah),
        'hubungan_wali' => $s->nama_wali ? 'Wali' : ($s->nama_ibu ? 'Ibu' : 'Ayah'),
        'no_hp_wali' => $s->no_hp_wali ?: $s->no_hp,
      ])
      ->values()
      ->all();
  }

  /** Rombel semester aktif beserta siswa dan tanda sudah punya akun orang tua. */
  private function daftarRombel(int $sekolahId): array
  {
    $semesterAktifId = Semester::where('is_active', true)->value('id');
    if (!$semesterAktifId) {
      return [];
    }

    $sudahPunyaAkun = OrangTuaAnak::where('sekolah_id', $sekolahId)
      ->pluck('siswa_id')
      ->map(fn ($id) => (int) $id)
      ->flip();

    return Rombel::withoutGlobalScopes()
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAktifId)
      ->orderBy('tingkat')
      ->orderBy('nama_rombel')
      ->get()
      ->map(function ($rombel) use ($sekolahId, $semesterAktifId, $sudahPunyaAkun) {
        $anggota = RombelAnggota::with('siswa')
          ->where('rombel_id', $rombel->id)
          ->where('sekolah_id', $sekolahId)
          ->where('semester_id', $semesterAktifId)
          ->get()
          ->filter(fn ($a) => $a->siswa
            && KonteksSekolah::siswaAktifDiSekolah((int) $a->siswa_id, $sekolahId))
          ->sortBy(fn ($a) => $a->siswa->nama_siswa)
          ->map(fn ($a) => [
            'id' => (int) $a->siswa_id,
            'nama' => $a->siswa->nama_siswa,
            'nisn' => $a->siswa->nisn,
            'nama_wali' => $a->siswa->nama_wali
              ?: ($a->siswa->nama_ibu ?: $a->siswa->nama_ayah),
            'sudah_punya_akun' => $sudahPunyaAkun->has((int) $a->siswa_id),
          ])
          ->values()
          ->all();

        return [
          'id' => (int) $rombel->id,
          'nama' => $rombel->nama_rombel,
          'siswa' => $anggota,
          'belum_punya_akun' => collect($anggota)
            ->where('sudah_punya_akun', false)->count(),
        ];
      })
      ->all();
  }

  /** PTK sekolah ini beserta keadaan akun loginnya. */
  private function daftarPtk(int $sekolahId): array
  {
    return Ptk::withoutGlobalScopes()
      ->with('user.roles')
      ->where('sekolah_id', $sekolahId)
      ->orderBy('nama_ptk')
      ->get()
      ->map(fn ($ptk) => [
        'id' => (int) $ptk->id,
        'nama' => $ptk->nama_ptk,
        'jabatan' => $ptk->jabatan,
        'status_ptk' => $ptk->status ?? 'aktif',
        'user_id' => $ptk->user_id ? (int) $ptk->user_id : null,
        'user_name' => $ptk->user?->user_name,
        'akun_nonaktif' => (bool) ($ptk->user?->akun_nonaktif ?? false),
        'wajib_ganti' => (bool) ($ptk->user?->wajib_ganti_sandi ?? false),
        // Jabatan, peran tambahan, atau peran login:
        // yang belum sinkron pun bertanda hanya Admin.
        'berkuasa' => $ptk->berkuasa(),
      ])
      ->all();
  }

  /** Jumlah akun per sekolah per jenis, khusus Admin. */
  private function ringkasanSekolah(): array
  {
    $akunPtk = DB::table('tabel_ptk')
      ->whereNotNull('user_id')
      ->whereNull('deleted_at')
      ->selectRaw('sekolah_id, COUNT(DISTINCT user_id) as jumlah')
      ->groupBy('sekolah_id')
      ->pluck('jumlah', 'sekolah_id');

    $akunOrangTua = DB::table('orang_tua_anak')
      ->selectRaw('sekolah_id, COUNT(DISTINCT user_id) as jumlah')
      ->groupBy('sekolah_id')
      ->pluck('jumlah', 'sekolah_id');

    return Sekolah::with('detailTerbaru')
      ->orderBy('id')
      ->get()
      ->map(fn ($sekolah) => [
        'id' => (int) $sekolah->id,
        'nama' => $sekolah->detailTerbaru?->nama_sekolah ?? 'Sekolah ' . $sekolah->id,
        'npsn' => $sekolah->npsn,
        'akun_ptk' => (int) ($akunPtk[$sekolah->id] ?? 0),
        'akun_orang_tua' => (int) ($akunOrangTua[$sekolah->id] ?? 0),
        'akun_siswa' => 0,
      ])
      ->all();
  }

  /** Nama pengguna dari nama orang tua + angka acak, tidak bentrok. */
  private function buatUserNameOrangTua(string $nama): string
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

  /**
   * Generate akun orang tua massal satu rombel semester
   * aktif. Siswa yang sudah terhubung ke akun orang tua
   * di sekolah ini dilewati. Kakak-adik tidak digabung
   * otomatis. Hasilnya unduhan CSV berisi nama pengguna
   * dan kata sandi awal per siswa yang dibuat, plus
   * baris yang dilewati beserta alasannya, untuk
   * dibagikan pribadi ke orang tua masing-masing.
   */
  public function massalOrangTua(Request $request)
  {
    $sekolahId = KonteksSekolah::idAktif();
    abort_unless($sekolahId, 404);

    if (!FiturHelper::sekolahPunya($sekolahId, 'sistem-point')) {
      return response()->json([
        'message' => 'Fitur Poin Siswa tidak aktif di sekolah ini, '
          . 'jadi akun orang tua tidak dibuat.',
      ], 422);
    }

    $data = $request->validate([
      'rombel_id' => ['required', 'integer'],
    ]);

    $semesterAktifId = Semester::where('is_active', true)->value('id');
    $rombel = $semesterAktifId
      ? Rombel::withoutGlobalScopes()
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterAktifId)
        ->find((int) $data['rombel_id'])
      : null;
    if (!$rombel) {
      return response()->json([
        'message' => 'Rombel itu bukan rombel semester aktif sekolah ini.',
      ], 422);
    }

    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAktifId)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '');

    $sudahPunyaAkun = OrangTuaAnak::where('sekolah_id', $sekolahId)
      ->pluck('siswa_id')
      ->map(fn ($id) => (int) $id)
      ->flip();

    $baris = [];
    $dibuat = 0;
    $dilewati = 0;

    foreach ($anggota as $a) {
      $siswa = $a->siswa;
      if (!$siswa
        || !KonteksSekolah::siswaAktifDiSekolah((int) $a->siswa_id, $sekolahId)) {
        $dilewati++;
        $baris[] = [
          $siswa?->nama_siswa ?? '-', $siswa?->nisn ?? '', $rombel->nama_rombel,
          '', '', '', '', 'Dilewati: bukan siswa aktif sekolah ini',
        ];
        continue;
      }

      $namaWali = $siswa->nama_wali ?: ($siswa->nama_ibu ?: $siswa->nama_ayah);
      $hubungan = $siswa->nama_wali ? 'Wali' : ($siswa->nama_ibu ? 'Ibu' : 'Ayah');

      if ($sudahPunyaAkun->has((int) $siswa->id)) {
        $dilewati++;
        $baris[] = [
          $siswa->nama_siswa, $siswa->nisn, $rombel->nama_rombel,
          $namaWali, $hubungan, '', '',
          'Dilewati: sudah punya akun orang tua terhubung',
        ];
        continue;
      }

      if (!trim((string) $namaWali)) {
        $dilewati++;
        $baris[] = [
          $siswa->nama_siswa, $siswa->nisn, $rombel->nama_rombel,
          '', '', '', '',
          'Dilewati: nama wali kosong di data siswa, lengkapi dulu',
        ];
        continue;
      }

      $userName = $this->buatUserNameOrangTua($namaWali);
      $kataSandiAwal = Str::random(12);

      DB::transaction(function () use (
        $siswa, $sekolahId, $namaWali, $hubungan, $userName, $kataSandiAwal
      ) {
        $user = User::create([
          'name' => trim($namaWali),
          'user_name' => $userName,
          'password' => Hash::make($kataSandiAwal),
          'no_hp' => $siswa->no_hp_wali ?: $siswa->no_hp,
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
          'hubungan' => $hubungan,
          'dibuat_oleh' => Auth::id(),
        ]);
      });

      $dibuat++;
      $baris[] = [
        $siswa->nama_siswa, $siswa->nisn, $rombel->nama_rombel,
        $namaWali, $hubungan, $userName, $kataSandiAwal,
        'Akun dibuat, wajib ganti kata sandi saat masuk pertama',
      ];
    }

    $namaFile = 'akun-orang-tua-'
      . Str::slug($rombel->nama_rombel) . '-'
      . now()->format('Ymd-His') . '.csv';

    return response()->streamDownload(function () use ($baris) {
      $keluar = fopen('php://output', 'w');
      // BOM supaya Excel membaca aksara dengan benar.
      fwrite($keluar, "\xEF\xBB\xBF");
      fputcsv($keluar, [
        'Nama Siswa', 'NISN', 'Rombel', 'Nama Orang Tua', 'Hubungan',
        'Nama Pengguna', 'Kata Sandi Awal', 'Keterangan',
      ], ';');
      foreach ($baris as $b) {
        fputcsv($keluar, $b, ';');
      }
      fclose($keluar);
    }, $namaFile, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'X-Akun-Dibuat' => (string) $dibuat,
      'X-Akun-Dilewati' => (string) $dilewati,
    ]);
  }

  /** PTK sekolah konteks yang boleh disentuh aktor ini. */
  private function ptkBolehDikelola(int $sekolahId, int $ptkId): ?Ptk
  {
    $ptk = Ptk::withoutGlobalScopes()
      ->with('user.roles')
      ->where('sekolah_id', $sekolahId)
      ->find($ptkId);
    if (!$ptk) {
      return null;
    }

    if (!$this->isAdmin() && $ptk->berkuasa()) {
      return null;
    }

    return $ptk;
  }

  /** Generate akun PTK yang belum punya akun login. */
  public function generatePtk(int $ptkId)
  {
    $sekolahId = KonteksSekolah::idAktif();
    abort_unless($sekolahId, 404);

    $ptk = $this->ptkBolehDikelola($sekolahId, $ptkId);
    if (!$ptk) {
      return response()->json([
        'message' => 'Akun itu tidak dapat dibuat dari sekolah ini. '
          . 'Akun Kepala Sekolah dan Operator Sekolah hanya dibuat Admin.',
      ], 403);
    }
    if ($ptk->user_id) {
      return response()->json([
        'message' => $ptk->nama_ptk . ' sudah memiliki akun login.',
      ], 422);
    }

    $userName = $ptk->nip ?: Str::slug($ptk->nama_ptk, '');
    if ($userName === '') {
      $userName = 'ptk' . $ptk->id;
    }
    if (User::where('user_name', $userName)->exists()) {
      $userName .= Str::lower(Str::random(3));
    }
    $kataSandiAwal = Str::random(12);

    DB::transaction(function () use ($ptk, $userName, $kataSandiAwal) {
      $user = User::create([
        'name' => $ptk->nama_ptk,
        'user_name' => $userName,
        'password' => Hash::make($kataSandiAwal),
        'wajib_ganti_sandi' => true,
        'akun_nonaktif' => false,
      ]);

      $roles = [];
      foreach ($ptk->semuaPeran() as $namaPeran) {
        $roles[] = Role::firstOrCreate([
          'name' => $namaPeran,
          'guard_name' => 'web',
        ]);
      }
      if ($roles) {
        $user->assignRole($roles);
      }

      $ptk->update(['user_id' => $user->id]);
    });

    return response()->json([
      'message' => 'Akun untuk ' . $ptk->nama_ptk . ' berhasil dibuat.',
      'data' => [
        'nama' => $ptk->nama_ptk,
        'username' => $userName,
        'password' => $kataSandiAwal,
      ],
    ]);
  }

  /** Reset kata sandi PTK: acak baru, ditampilkan sekali. */
  public function resetPtk(int $ptkId)
  {
    $sekolahId = KonteksSekolah::idAktif();
    abort_unless($sekolahId, 404);

    $ptk = $this->ptkBolehDikelola($sekolahId, $ptkId);
    if (!$ptk || !$ptk->user) {
      return response()->json([
        'message' => 'Akun itu tidak dapat direset dari sekolah ini.',
      ], 403);
    }

    $kataSandiBaru = Str::random(12);
    // Token mobile dicabut pengamat model User saat
    // kata sandi berubah.
    $ptk->user->forceFill([
      'password' => Hash::make($kataSandiBaru),
      'wajib_ganti_sandi' => true,
    ])->save();

    return response()->json([
      'message' => 'Kata sandi ' . $ptk->nama_ptk . ' berhasil direset.',
      'data' => [
        'nama' => $ptk->nama_ptk,
        'username' => $ptk->user->user_name,
        'password' => $kataSandiBaru,
      ],
    ]);
  }

  /** Nonaktifkan atau aktifkan lagi akun login PTK. */
  public function statusPtk(Request $request, int $ptkId)
  {
    $sekolahId = KonteksSekolah::idAktif();
    abort_unless($sekolahId, 404);

    $data = $request->validate([
      'nonaktif' => ['required', 'boolean'],
    ]);

    $ptk = $this->ptkBolehDikelola($sekolahId, $ptkId);
    if (!$ptk || !$ptk->user) {
      return response()->json([
        'message' => 'Akun itu tidak dapat diubah statusnya dari sekolah ini.',
      ], 403);
    }
    if ((int) $ptk->user->id === (int) Auth::id() && $data['nonaktif']) {
      return response()->json([
        'message' => 'Akun sendiri tidak dapat dinonaktifkan.',
      ], 422);
    }

    $ptk->user->forceFill([
      'akun_nonaktif' => (bool) $data['nonaktif'],
    ])->save();

    if ($data['nonaktif']) {
      $ptk->user->tokens()->delete();
      if (Schema::hasTable('sessions')) {
        DB::table('sessions')->where('user_id', $ptk->user->id)->delete();
      }
    }

    return response()->json([
      'message' => $data['nonaktif']
        ? 'Akun ' . $ptk->nama_ptk . ' dinonaktifkan dan tidak bisa masuk lagi.'
        : 'Akun ' . $ptk->nama_ptk . ' diaktifkan lagi.',
    ]);
  }
}
