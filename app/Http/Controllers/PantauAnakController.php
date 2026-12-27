<?php

namespace App\Http\Controllers;

use App\Helpers\FiturHelper;
use App\Models\OrangTuaAnak;
use App\Models\PoinCatatan;
use App\Models\PoinPengaturan;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Scopes\SekolahScope;
use App\Models\Semester;
use App\Support\KopSekolah;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Pantauan orang tua atas Poin Siswa anaknya
 * (keputusan pemilik 2026-12-21).
 *
 * Orang tua hanya melihat anak yang terhubung ke
 * akunnya oleh operator/Admin: total prestasi dan
 * pelanggaran, riwayat kejadian, foto bukti, dan
 * batas tindak lanjut yang tercapai. Setiap
 * permintaan diperiksa server terhadap baris
 * hubungan orang_tua_anak milik pengguna ini — anak
 * orang lain ditolak, termasuk foto bukti dan
 * cetakan. Jejak perubahan catatan tidak pernah
 * ditampilkan di sini.
 *
 * Catatan baru ditahan tampil selama masa perbaikan
 * guru: catatan baru terlihat orang tua sesudah 1
 * hari sejak dicatat (created_at). Total poin orang
 * tua mengikuti catatan yang sudah tampil saja.
 * Admin/Operator/guru tetap melihat langsung di
 * halaman Poin Siswa.
 *
 * Fitur poin diperiksa per sekolah anak: sekolah
 * yang mematikan fitur sistem-point membuat anak
 * sekolah itu tidak ditampilkan. Semester yang
 * dibuka adalah semester aktif, atau semester lama
 * pilihan orang tua lewat saringan — tanpa memilih
 * semester/sekolah lebih dulu.
 */
class PantauAnakController extends Controller
{
  /** Masa tahan tampil catatan baru ke orang tua. */
  private const TAHAN_HARI = 1;

  /** Batas waktu catatan sudah boleh tampil ke orang tua. */
  private function batasTampil(): Carbon
  {
    return now()->subDays(self::TAHAN_HARI);
  }

  /** Semester tampilan: saringan, lalu yang aktif. */
  private function semesterTerpilih(Request $request): ?Semester
  {
    if ($request->filled('semester_id')) {
      $semester = Semester::find($request->integer('semester_id'));
      if ($semester) {
        return $semester;
      }
    }

    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function labelSemester(?Semester $semester): string
  {
    if (!$semester) {
      return '-';
    }

    return 'Semester ' . $semester->semester . ' ' . $semester->tahun_pelajaran;
  }

  /**
   * Hubungan anak milik pengguna ini yang sekolahnya
   * menyalakan fitur poin. Hubungan lain (fitur mati)
   * tidak ditampilkan sama sekali.
   */
  private function hubunganTampil()
  {
    return OrangTuaAnak::with(['siswa', 'sekolah.detailTerbaru'])
      ->where('user_id', Auth::id())
      ->orderBy('id')
      ->get()
      ->filter(fn ($h) => $h->siswa !== null
        && FiturHelper::sekolahPunya((int) $h->sekolah_id, 'sistem-point'))
      ->values();
  }

  /** Satu hubungan milik pengguna ini + fitur sekolahnya menyala. */
  private function hubunganMilik(int $hubunganId): ?OrangTuaAnak
  {
    $hubungan = OrangTuaAnak::with(['siswa', 'sekolah.detailTerbaru'])
      ->where('user_id', Auth::id())
      ->find($hubunganId);

    if (!$hubungan || !$hubungan->siswa
      || !FiturHelper::sekolahPunya((int) $hubungan->sekolah_id, 'sistem-point')) {
      return null;
    }

    return $hubungan;
  }

  /** Catatan anak ini yang sudah boleh tampil ke orang tua. */
  private function catatanTampil(OrangTuaAnak $hubungan, Semester $semester)
  {
    return PoinCatatan::with('pencatat')
      ->where('sekolah_id', $hubungan->sekolah_id)
      ->where('siswa_id', $hubungan->siswa_id)
      ->where('semester_id', $semester->id)
      ->where('created_at', '<=', $this->batasTampil())
      ->orderByDesc('tanggal')
      ->orderByDesc('id')
      ->get();
  }

  /** Pengaturan batas sekolah anak; nilai awal bila belum diatur. */
  private function pengaturanSekolah(int $sekolahId): PoinPengaturan
  {
    return PoinPengaturan::firstOrNew(
      ['sekolah_id' => $sekolahId],
      ['batas_wali_kelas' => 50, 'batas_guru_bk' => 100, 'batas_orang_tua' => 150]
    );
  }

  /**
   * Wali kelas anak dari rombel aktifnya pada semester
   * berjalan (semester aktif), beserta tautan WhatsApp
   * bila nomornya ada di data PTK. Nomor tidak pernah
   * dikarang: tanpa nomor yang masuk akal, tautannya
   * kosong dan yang tampil hanya nama wali kelasnya.
   *
   * @return array{nama: ?string, tautanWa: ?string}
   */
  private function waliKelasAnak(OrangTuaAnak $hubungan, ?Semester $semesterAktif): array
  {
    if (!$semesterAktif) {
      return ['nama' => null, 'tautanWa' => null];
    }

    // Saringan sekolah dilepas khusus di sini: akun orang tua tidak punya PTK,
    // jadi saringan sekolah pada Rombel/Ptk menutup semua
    // baris (fail-closed) dan wali tidak pernah ketemu.
    // Penguncian tetap ada: anggota dan rombel wajib dari
    // sekolah anak yang terhubung ke akun ini.
    $anggota = RombelAnggota::with(['rombel' => fn ($q) => $q
        ->withoutGlobalScope(SekolahScope::class)
        ->where('sekolah_id', $hubungan->sekolah_id)
        ->with(['ptk' => fn ($q2) => $q2->withoutGlobalScope(SekolahScope::class)])])
      ->where('sekolah_id', $hubungan->sekolah_id)
      ->where('siswa_id', $hubungan->siswa_id)
      ->where('semester_id', $semesterAktif->id)
      ->first();

    $wali = $anggota?->rombel?->ptk;
    if (!$wali) {
      return ['nama' => null, 'tautanWa' => null];
    }

    $tautanWa = null;
    $angka = preg_replace('/\D+/', '', (string) ($wali->no_hp ?? ''));
    if (str_starts_with($angka, '0')) {
      $angka = '62' . substr($angka, 1);
    } elseif (str_starts_with($angka, '8')) {
      $angka = '62' . $angka;
    }
    if (preg_match('/^628\d{7,12}$/', $angka) === 1) {
      $pesan = 'Assalamualaikum, saya orang tua dari '
        . $hubungan->siswa->nama_siswa
        . '. Saya ingin bertanya tentang poin siswa anak saya. Terima kasih.';
      $tautanWa = 'https://wa.me/' . $angka . '?text=' . rawurlencode($pesan);
    }

    return ['nama' => $wali->nama_ptk, 'tautanWa' => $tautanWa];
  }

  /** Halaman pantauan: semua anak terhubung, satu semester. */
  public function index(Request $request)
  {
    $semester = $this->semesterTerpilih($request);
    $semesterAktif = Semester::where('is_active', true)->first();
    $daftarSemester = Semester::orderByDesc('tahun_pelajaran')
      ->orderByDesc('id')
      ->get();

    $semuaHubungan = OrangTuaAnak::where('user_id', Auth::id())->count();
    $hubunganTampil = $this->hubunganTampil();

    $anak = [];
    if ($semester) {
      foreach ($hubunganTampil as $hubungan) {
        $catatan = $this->catatanTampil($hubungan, $semester);
        $pengaturan = $this->pengaturanSekolah((int) $hubungan->sekolah_id);
        $poinPelanggaran = (int) $catatan->where('kategori', 'pelanggaran')->sum('poin');

        $anggota = RombelAnggota::with(['rombel' => fn ($q) => $q
            ->withoutGlobalScope(SekolahScope::class)
            ->where('sekolah_id', $hubungan->sekolah_id)])
          ->where('sekolah_id', $hubungan->sekolah_id)
          ->where('siswa_id', $hubungan->siswa_id)
          ->where('semester_id', $semester->id)
          ->first();

        $wali = $this->waliKelasAnak($hubungan, $semesterAktif);

        $anak[] = [
          'hubungan_id' => (int) $hubungan->id,
          'nama' => $hubungan->siswa->nama_siswa,
          'nisn' => $hubungan->siswa->nisn,
          'hubungan' => $hubungan->hubungan,
          'nama_sekolah' => $hubungan->sekolah?->detailTerbaru?->nama_sekolah ?? '-',
          'nama_rombel' => $anggota?->rombel?->nama_rombel
            ?? $catatan->first()?->nama_rombel
            ?? '-',
          'label_rombel' => Rombel::labelKelas(
            $anggota?->rombel?->nama_rombel
              ?? $catatan->first()?->nama_rombel
          ),
          'poin_prestasi' => (int) $catatan->where('kategori', 'prestasi')->sum('poin'),
          'poin_pelanggaran' => $poinPelanggaran,
          'tindak_lanjut' => $pengaturan->tindakLanjut($poinPelanggaran),
          'pengaturan' => $pengaturan,
          'wali_nama' => $wali['nama'],
          'wali_wa' => $wali['tautanWa'],
          'catatan' => $catatan->map(fn ($c) => [
            'kategori' => $c->kategori,
            'nama_kejadian' => $c->nama_kejadian,
            'poin' => (int) $c->poin,
            'tanggal_label' => $c->tanggal
              ? Carbon::parse($c->tanggal)->locale('id')->translatedFormat('d M Y')
              : '-',
            'keterangan' => $c->keterangan,
            'pencatat' => $c->pencatat?->name ?? '-',
            'bukti_url' => $c->bukti_path
              ? route('pantau-anak.bukti', $c->id)
              : null,
          ])->values()->all(),
        ];
      }
    }

    return view('content.pantau-anak.index', [
      'semester' => $semester,
      'labelSemester' => $this->labelSemester($semester),
      'daftarSemester' => $daftarSemester,
      'anak' => $anak,
      'punyaHubungan' => $semuaHubungan > 0,
      'adaYangDisembunyikan' => $semuaHubungan > $hubunganTampil->count(),
    ]);
  }

  /** Foto bukti satu catatan anak terhubung yang sudah tampil. */
  public function bukti(int $id)
  {
    $catatan = PoinCatatan::find($id);
    abort_unless($catatan && $catatan->bukti_path, 404);
    abort_unless(
      $catatan->created_at !== null
        && $catatan->created_at->lte($this->batasTampil()),
      404
    );

    $terhubung = OrangTuaAnak::where('user_id', Auth::id())
      ->where('siswa_id', $catatan->siswa_id)
      ->where('sekolah_id', $catatan->sekolah_id)
      ->exists();
    abort_unless($terhubung, 404);
    abort_unless(
      FiturHelper::sekolahPunya((int) $catatan->sekolah_id, 'sistem-point'),
      404
    );
    abort_unless(Storage::disk('local')->exists($catatan->bukti_path), 404);

    return Storage::disk('local')->response(
      $catatan->bukti_path,
      $catatan->bukti_nama ?? 'bukti-poin.jpg',
      ['X-Content-Type-Options' => 'nosniff']
    );
  }

  /** Cetak PDF riwayat poin anak terhubung, catatan yang sudah tampil. */
  public function cetak(Request $request, int $hubunganId)
  {
    $hubungan = $this->hubunganMilik($hubunganId);
    $semester = $this->semesterTerpilih($request);
    abort_unless($hubungan && $semester, 404);

    $catatan = $this->catatanTampil($hubungan, $semester)
      ->sortBy([['tanggal', 'asc'], ['id', 'asc']])
      ->values();
    $pengaturan = $this->pengaturanSekolah((int) $hubungan->sekolah_id);
    $poinPelanggaran = (int) $catatan->where('kategori', 'pelanggaran')->sum('poin');
    $sekolah = Sekolah::with('detailTerbaru')->find($hubungan->sekolah_id);
    $wali = $this->waliKelasAnak(
      $hubungan,
      Semester::where('is_active', true)->first()
    );

    $anggota = RombelAnggota::with(['rombel' => fn ($q) => $q
        ->withoutGlobalScope(SekolahScope::class)
        ->where('sekolah_id', $hubungan->sekolah_id)])
      ->where('sekolah_id', $hubungan->sekolah_id)
      ->where('siswa_id', $hubungan->siswa_id)
      ->where('semester_id', $semester->id)
      ->first();

    $pdf = Pdf::loadView('content.poin-siswa.cetak-siswa', [
      'kop' => $sekolah ? KopSekolah::data($sekolah) : [],
      'siswa' => $hubungan->siswa,
      'namaRombel' => $anggota?->rombel?->nama_rombel
        ?? $catatan->last()?->nama_rombel
        ?? '-',
      'waliKelas' => $wali['nama'],
      'labelSemester' => $this->labelSemester($semester),
      'catatan' => $catatan,
      'poinPrestasi' => (int) $catatan->where('kategori', 'prestasi')->sum('poin'),
      'poinPelanggaran' => $poinPelanggaran,
      'tindakLanjut' => $pengaturan->tindakLanjut($poinPelanggaran),
      'pengaturan' => $pengaturan,
      'kepalaSekolah' => $sekolah?->detailTerbaru?->kepala_sekolah,
      'nipKepala' => $sekolah?->detailTerbaru?->nip,
      'tanggalCetak' => Carbon::now()->locale('id')->translatedFormat('d F Y'),
    ])->setPaper('a4', 'portrait');

    $namaBerkas = 'poin-' . Str::slug($hubungan->siswa->nama_siswa) . '.pdf';

    return $pdf->stream($namaBerkas);
  }

  /** Formulir ganti kata sandi orang tua. */
  public function gantiSandi()
  {
    return view('content.pantau-anak.ganti-sandi', [
      'wajib' => (bool) Auth::user()->wajib_ganti_sandi,
    ]);
  }

  /** Simpan kata sandi baru; tanda wajib ganti dilepas. */
  public function gantiSandiSimpan(Request $request)
  {
    $data = $request->validate([
      'kata_sandi_sekarang' => ['required', 'string'],
      'kata_sandi_baru' => ['required', 'string', 'confirmed', Password::min(8)],
    ], [
      'kata_sandi_baru.confirmed' => 'Ulangan kata sandi baru tidak sama. Ketik ulang dengan sama persis.',
      'kata_sandi_baru.min' => 'Kata sandi baru paling sedikit 8 huruf/angka.',
    ]);

    $user = Auth::user();
    if (!Hash::check($data['kata_sandi_sekarang'], $user->password)) {
      return back()->withErrors([
        'kata_sandi_sekarang' => 'Kata sandi sekarang salah. Periksa lagi, lalu coba kembali.',
      ]);
    }
    if (Hash::check($data['kata_sandi_baru'], $user->password)) {
      return back()->withErrors([
        'kata_sandi_baru' => 'Kata sandi baru tidak boleh sama dengan kata sandi sekarang.',
      ]);
    }

    $user->forceFill([
      'password' => Hash::make($data['kata_sandi_baru']),
      'wajib_ganti_sandi' => false,
    ])->save();

    return redirect()->route('pantau-anak.index')
      ->with('success', 'Kata sandi berhasil diganti. Gunakan kata sandi baru ini pada masuk berikutnya.');
  }
}
