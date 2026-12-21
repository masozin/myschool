<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\KonteksSekolah;
use App\Imports\SklImport;
use App\Support\KonteksSekolah as Konteks;
use App\Models\MapelMapping;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Skl;
use App\Models\SklKomponen;
use App\Models\SklKonfigurasi;
use App\Support\KunciKelulusan;
use App\Models\SklNilai;
use App\Models\SklNilaiKomponen;
use App\Models\SklNilaiKomponenSub;
use App\Models\SklTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/**
 * Diakses oleh Operator Sekolah dan Guru Walikelas.
 * Mengelola dokumen SKL (Surat Keterangan Lulus) + input nilai per siswa.
 * Mode input (jadi/manual) diambil dari SklKonfigurasi sekolah.
 *
 * Halaman index menampilkan SEMUA siswa kelas akhir (tingkat 6/9/12).
 * Siswa yang belum memiliki SKL ditampilkan dengan status 'belum'.
 *
 * View: semua halaman siswa → satu file content.skl.show
 *       dibedakan lewat $viewMode: 'create' | 'edit' | 'show'
 */
class SklController extends Controller
{
  use KonteksSekolah;


  // Tingkat akhir per jenjang
  private array $tingkatAkhir = [
    'SD'  => 6,
    'SMP' => 9,
    'SMA' => 12,
    'SMK' => 12,
  ];

  /**
   * Ambil sekolah_id konteks user. Peran berkait sekolah memakai
   * sekolah PTK-nya. Admin tidak punya PTK, jadi konteksnya dipilih
   * lewat parameter ?sekolah_id= (disimpan di sesi 'admin_sekolah_id',
   * dipakai bersama menu SKHU) atau — bila hanya ada satu sekolah —
   * sekolah satu-satunya itu. Mengembalikan null hanya untuk Admin
   * yang belum memilih di antara beberapa sekolah; peran lain tanpa
   * tautan sekolah menerima 403 seperti sebelumnya.
   */
  private function getSekolahIdNullable(): ?int
  {
    return $this->konteksSekolahAktifId();
  }

  /**
   * Kunci urutan tampilan berdasarkan nomor dokumen: yang sudah
   * memiliki nomor tampil lebih dulu mengikuti nomornya — setiap
   * kelompok angka pada nomor dibandingkan sebagai bilangan
   * (bukan teks), supaya "2" mendahului "10" walau pola nomor
   * tidak memakai nol di depan — lalu nama sebagai penentu akhir.
   * Yang belum memiliki nomor tampil sesudahnya menurut nama.
   */
  private function kunciUrutNomor(?string $nomor, string $nama): array
  {
    if (!$nomor) {
      return [1, '', $nama];
    }

    $normal = preg_replace_callback(
      '/\d+/',
      fn($m) => str_pad($m[0], 10, '0', STR_PAD_LEFT),
      $nomor
    );

    return [0, $normal, $nama];
  }

  /**
   * Tolak perubahan pada angkatan yang sudah terkunci otomatis
   * (musim kelulusan berikutnya telah dimulai dan Admin belum
   * membuka kuncinya). Melihat dan mencetak tidak dibatasi.
   */
  private function abortJikaTerkunci(int $sekolahId, int $semesterId): void
  {
    abort_if(
      KunciKelulusan::terkunci('skl', $sekolahId, $semesterId),
      403,
      'Angkatan ini sudah terkunci karena musim kelulusan berikutnya telah dimulai. Admin dapat membuka kunci bila memang diperlukan.'
    );
  }

  /** Buka / terapkan kembali kunci angkatan (khusus Admin). */
  public function kunci(Request $request)
  {
    abort_unless(Auth::user()->hasRole('Admin'), 403);

    $buka = $request->input('aksi') === 'buka';

    $konfig = SklKonfigurasi::firstOrCreate([
      'sekolah_id'  => $this->getSekolahId(),
      'semester_id' => (int) Semester::smtIdKelulusan(),
    ]);
    $konfig->update(['kunci_dibuka' => $buka]);

    return redirect()->back()->with(
      'success',
      $buka
        ? 'Kunci angkatan dibuka. Perubahan kembali diizinkan.'
        : 'Kunci angkatan diterapkan kembali.'
    );
  }

  private function getSekolahId(): int
  {
    $sekolahId = $this->getSekolahIdNullable();
    abort_if(!$sekolahId, 403, 'Sebagai Admin, pilih sekolah terlebih dahulu dari halaman SKL.');
    return $sekolahId;
  }

  /**
   * Id siswa yang boleh dikelola Guru yang login: siswa pada
   * rombel yang ia wali kelasi di sekolah ini pada semester
   * itu. Guru lain tidak punya akses ke SKL siswa tersebut.
   */
  private function siswaIdsWaliKelas(int $sekolahId, int $semesterId): array
  {
    $user = Auth::user();

    if (!$user->hasRole('Guru') || !$user->ptk) {
      return [];
    }

    return RombelAnggota::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->whereHas('rombel', fn($q) => $q->where('ptk_id', $user->ptk->id))
      ->pluck('siswa_id')
      ->map(fn($id) => (int) $id)
      ->all();
  }

  /** Penjaga per-SKL untuk Guru: hanya siswa rombelnya sendiri. */
  private function abortUnlessWaliKelasSkl(Skl $skl): void
  {
    if (!Auth::user()->hasRole('Guru')) {
      return;
    }

    $ids = $this->siswaIdsWaliKelas((int) $skl->sekolah_id, (int) $skl->semester_id);

    abort_unless(
      in_array((int) $skl->siswa_id, $ids, true),
      403,
      'Anda bukan wali kelas siswa ini.'
    );
  }

  /**
   * Cakupan aksi massal: selalu dibatasi sekolah konteks, dan
   * untuk Guru dibatasi siswa rombelnya (sebelumnya aksi massal
   * tidak dibatasi sekolah sama sekali — id dari sekolah lain
   * pun bisa ikut terproses).
   */
  private function cakupanMassal($query)
  {
    $query->where('sekolah_id', $this->getSekolahId());

    if (Auth::user()->hasRole('Guru')) {
      $query->whereIn(
        'siswa_id',
        $this->siswaIdsWaliKelas($this->getSekolahId(), (int) Semester::smtIdKelulusan())
      );
    }

    return $query;
  }

  /**
   * Tingkat kelas akhir berdasarkan jenjang sekolah.
   * SD=6, SMP=9, SMA/SMK=12
   */
  private function getTingkatAkhir(int $sekolahId): int
  {
    $jenjang = \App\Models\Sekolah::find($sekolahId)?->jenjang ?? 'SMA';
    return match ($jenjang) {
      'SD'       => 6,
      'SMP'      => 9,
      default    => 12, // SMA, SMK
    };
  }

  // ── Index ─────────────────────────────────────────────────────────────

  public function index(Request $request)
  {
    $semesterId = Semester::smtIdKelulusan();

    // Admin tanpa konteks sekolah (beberapa sekolah, belum memilih)
    // mendapat halaman pemilih, bukan 403
    $sekolahId = $this->getSekolahIdNullable();
    if (!$sekolahId) {
      return view('content.kelulusan.pilih-sekolah', [
        'judul'         => 'SKL',
        'urlTujuan'     => '/skl',
        'daftarSekolah' => Sekolah::with('detailTerbaru')->orderBy('id')->get(),
      ]);
    }

    $semester    = Semester::find($semesterId);
    $konfigurasi = SklKonfigurasi::untukSekolah($sekolahId, (int) $semesterId);

    if (!$konfigurasi) {
      // Operator diarahkan melengkapi konfigurasi; Guru (pengisi)
      // mendapat halaman pemberitahuan di menu SKL itu sendiri —
      // bukan pantulan kembali tanpa kejelasan
      if (Auth::user()->hasRole('Operator Sekolah')) {
        return redirect()->route('skl.konfigurasi.edit')
          ->with('error', 'Silakan lengkapi konfigurasi SKL terlebih dahulu sebelum mengakses menu SKL.');
      }

      if (Auth::user()->hasRole('Guru')) {
        return view('content.skl.belum-konfigurasi', [
          'semester' => Semester::find($semesterId),
        ]);
      }

      // Admin & Kepala Sekolah hanya memantau: daftar tetap
      // ditampilkan walau konfigurasi belum diatur Operator —
      // mereka tidak menginput apa pun, jadi tidak perlu menunggu
    }

    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);

    // $konfigurasi = SklKonfigurasi::firstOrDefault($sekolahId, (int) $semesterId);
    $tingkatAkhir = $this->getTingkatAkhir($sekolahId);

    // Ambil semua siswa kelas akhir
    $siswaQuery = Siswa::whereHas('rombelAnggota', function ($q) use ($semesterId, $sekolahId, $tingkatAkhir) {
      $q->where('semester_id', $semesterId)
        ->whereHas('rombel', function ($r) use ($sekolahId, $tingkatAkhir) {
          $r->where('sekolah_id', $sekolahId)
            ->where('tingkat', $tingkatAkhir);
        });
    })->orderBy('nama_siswa');

    // Guru hanya melihat siswa pada rombel yang ia wali kelasi
    if (Auth::user()->hasRole('Guru')) {
      $siswaQuery->whereIn('id', $this->siswaIdsWaliKelas($sekolahId, (int) $semesterId));
    }

    if ($request->filled('search')) {
      $siswaQuery->where(function ($q) use ($request) {
        $q->where('nama_siswa', 'like', '%' . $request->search . '%')
          ->orWhere('nisn', 'like', '%' . $request->search . '%');
      });
    }

    $semuaSiswa = $siswaQuery->get();

    // Ambil SKL yang sudah ada untuk semester & sekolah ini
    // $sklExisting = Skl::with(['siswa', 'nilais'])
    //   ->where('sekolah_id', $sekolahId)
    //   ->where('semester_id', $semesterId)
    //   ->whereIn('siswa_id', $semuaSiswa->pluck('id'))
    //   ->get()
    //   ->keyBy('siswa_id');

    // Ambil SKL yang sudah ada untuk semester & sekolah ini (Eager Loading tingkat mendalam)
    $sklExisting = Skl::with([
      'siswa',
      'nilais.komponens.komponen.komponenSub',
      'nilais.komponens.nilaiKomponenSub'
    ])
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->whereIn('siswa_id', $semuaSiswa->pluck('id'))
      ->get()
      ->keyBy('siswa_id');

    // Gabungkan: setiap siswa + SKL-nya (null jika belum ada)
    $daftarSiswa = $semuaSiswa->map(fn($siswa) => [
      'siswa' => $siswa,
      'skl'   => $sklExisting->get($siswa->id),
    ]);

    // Yang sudah memiliki nomor SKL tampil mengikuti nomornya
    $daftarSiswa = $daftarSiswa
      ->sort(fn($a, $b) => $this->kunciUrutNomor(
        $a['skl']?->nomor_skl,
        $a['siswa']->nama_siswa
      ) <=> $this->kunciUrutNomor(
        $b['skl']?->nomor_skl,
        $b['siswa']->nama_siswa
      ))
      ->values();

    // Saringan status dikerjakan di browser (tabel biasa tanpa
    // DataTables, keputusan pemilik 2026-12-13): seluruh siswa
    // kelas akhir dikirim sekali, halaman menyaring barisnya
    // sendiri. Nilai awal saringan tetap mengikuti ?status=...
    // di alamat, dibaca view lewat request('status').

    // Stat
    $statBelum     = $semuaSiswa->count() - $sklExisting->count();
    $statDraft     = $sklExisting->where('status', 'draft')->count();
    $statPengajuan = $sklExisting->where('status', 'pengajuan')->count();
    $statDisetujui = $sklExisting->where('status', 'disetujui')->count();
    $statDitolak   = $sklExisting->where('status', 'ditolak')->count();

    $daftarSekolah = Auth::user()->hasRole('Admin')
      ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
      : collect();

    $terkunci         = KunciKelulusan::terkunci('skl', $sekolahId, (int) $semesterId);
    $terkunciOtomatis = KunciKelulusan::terkunciOtomatis((int) $semesterId);
    $kunciDibuka      = KunciKelulusan::dibukaManual('skl', $sekolahId, (int) $semesterId);

    return view('content.skl.index', compact(
      'daftarSiswa',
      'semester',
      'sekolah',
      'konfigurasi',
      'statBelum',
      'statDraft',
      'statPengajuan',
      'statDisetujui',
      'statDitolak',
      'tingkatAkhir',
      'daftarSekolah',
      'sekolahId',
      'terkunci',
      'terkunciOtomatis',
      'kunciDibuka',
    ));
  }

  // ── Show ──────────────────────────────────────────────────────────────

  public function show(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortUnlessWaliKelasSkl($skl);

    $skl->load(['siswa', 'sekolah.detailTerbaru', 'semester']);
    $nilais = $skl->nilaisLengkap();

    return view('content.skl.show', compact('skl', 'nilais'))
      ->with('viewMode', 'show');
  }

  // ── Buat SKL baru untuk siswa (dipanggil dari tombol di index) ─────────

  public function store(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    $request->validate(['siswa_id' => 'required|exists:tabel_siswa,id']);

    // Siswa wajib terdaftar di sekolah konteks (registrasi
    // terbaru globalnya di sekolah ini) — SKL tidak dibuatkan
    // untuk siswa sekolah lain.
    if (!Konteks::siswaMilikSekolah((int) $request->siswa_id, $this->getSekolahId())) {
      $pesan = 'Siswa ini tidak terdaftar di sekolah Anda, jadi SKL-nya tidak dibuat di sini.';
      if ($request->expectsJson()) return response()->json(['message' => $pesan], 422);
      return back()->withErrors(['siswa_id' => $pesan]);
    }

    // Guru hanya boleh membuat SKL untuk siswa rombelnya sendiri
    if (Auth::user()->hasRole('Guru')) {
      $ids = $this->siswaIdsWaliKelas($this->getSekolahId(), (int) Semester::smtIdKelulusan());
      abort_unless(
        in_array((int) $request->siswa_id, $ids, true),
        403,
        'Anda bukan wali kelas siswa ini.'
      );
    }

    $semesterId  = Semester::smtIdKelulusan();
    $sekolahId   = $this->getSekolahId();
    $semester    = Semester::findOrFail($semesterId);

    // 1. Cek Ketersediaan Konfigurasi SKL
    $konfigurasi = SklKonfigurasi::untukSekolah($sekolahId, (int) $semesterId);

    if (!$konfigurasi) {
      $pesanError = "Konfigurasi SKL untuk semester ini belum diatur. Silakan atur konfigurasi terlebih dahulu.";
      if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
      return back()->with('error', $pesanError);
    }

    $modeInput   = $konfigurasi->mode_input;

    // Dapatkan Jenjang dan Tingkat Akhir sekolah ini
    $sekolah = \App\Models\Sekolah::findOrFail($sekolahId);
    $jenjang = strtoupper($sekolah->jenjang);
    $tingkatAkhir = $this->getTingkatAkhir($sekolahId);

    $sudahAda = Skl::where('siswa_id', $request->siswa_id)
      ->where('sekolah_id', $sekolahId)
      ->exists();

    if ($sudahAda) {
      if ($request->expectsJson()) {
        return response()->json(['message' => 'Siswa ini sudah memiliki data SKL.'], 422);
      }
      return back()->withErrors(['siswa_id' => 'Siswa ini sudah memiliki data SKL.']);
    }

    // ══════════════════════════════════════════════════════════════════════
    // PENGECEKAN VALIDASI MASTER DATA SEBELUM GENERATE
    // ══════════════════════════════════════════════════════════════════════

    // A. Cek Ketersediaan Mapel Mapping
    $mappings = MapelMapping::berlakuUntuk($sekolahId, $jenjang, (int) $tingkatAkhir, (int) $semesterId)
      ->orderBy('urutan')
      ->get();

    if ($mappings->isEmpty()) {
      $pesanError = "Mata pelajaran untuk jenjang {$jenjang} tingkat {$tingkatAkhir} belum dikonfigurasi.";
      if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
      return back()->with('error', $pesanError);
    }

    // B. Cek Ketersediaan Komponen (Jika mode manual)
    $komponens = collect();
    if ($modeInput === 'manual') {
      $komponens = SklKomponen::untuk((int) $semesterId, $jenjang)
        ->with('komponenSub')
        ->get();

      // B1. Apakah komponen sudah dibuat?
      if ($komponens->isEmpty()) {
        $pesanError = "Komponen nilai SKL (mode manual berbobot) belum dikonfigurasi oleh Admin. Admin mengaturnya di halaman Komponen Nilai SKL (dari Konfigurasi SKL atau daftar SKL), dan total bobotnya harus 100%.";
        if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
        return back()->with('error', $pesanError);
      }

      // B2. Apakah total bobot komponen genap 100%?
      $totalBobot = $komponens->sum('bobot');
      if ($totalBobot != 100) {
        $pesanError = "Total bobot komponen SKL saat ini adalah {$totalBobot}%. Bobot harus genap 100% agar sistem dapat membuat data SKL.";
        if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
        return back()->with('error', $pesanError);
      }
    }

    // Saring mapping menurut kurikulum rombel siswa ini (aturan yang
    // sama seperti Sinkronisasi): siswa hanya menerima mapel dari
    // kurikulumnya sendiri, bukan gabungan semua kurikulum
    $kurikulumSiswa = RombelAnggota::where('siswa_id', $request->siswa_id)
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', (int) $semesterId)
      ->with('rombel')
      ->first()?->rombel?->kurikulum_id;

    if ($kurikulumSiswa !== null) {
      $mappings = $mappings->filter(
        fn($m) => $m->kurikulum_id === null || (int) $m->kurikulum_id === (int) $kurikulumSiswa
      )->values();

      if ($mappings->isEmpty()) {
        $pesanError = "Tidak ada mata pelajaran yang berlaku untuk kurikulum siswa ini.";
        if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
        return back()->with('error', $pesanError);
      }
    }

    // ══════════════════════════════════════════════════════════════════════
    // PROSES GENERATE DATA
    // ══════════════════════════════════════════════════════════════════════

    DB::transaction(function () use ($request, $semesterId, $sekolahId, $modeInput, $konfigurasi, $mappings, $komponens) {
      $skl = Skl::create([
        'siswa_id'    => $request->siswa_id,
        'sekolah_id'  => $sekolahId,
        'semester_id' => $semesterId,
        'status'      => 'draft',
      ]);

      $konfigurasi->kunci();

      foreach ($mappings as $mapping) {
        $sklNilai = SklNilai::create([
          'skl_id'           => $skl->id,
          'mapel_mapping_id' => $mapping->id,
          'nilai_akhir'      => null,
        ]);

        if ($modeInput === 'manual') {
          foreach ($komponens as $komponen) {
            $sklNilaiKomponen = SklNilaiKomponen::create([
              'skl_nilai_id' => $sklNilai->id,
              'komponen_id'  => $komponen->id,
              'nilai'        => null,
            ]);

            foreach ($komponen->komponenSub as $sub) {
              SklNilaiKomponenSub::create([
                'skl_nilai_komponen_id' => $sklNilaiKomponen->id,
                'komponen_sub_id'       => $sub->id,
                'nilai'                 => null,
              ]);
            }
          }
        }
      }
    });

    if ($request->expectsJson()) {
      $skl = Skl::where('siswa_id', $request->siswa_id)
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterId)
        ->first();
      return response()->json([
        'message'  => 'Data SKL berhasil dibuat.',
        'skl_id'   => $skl->id,
        'edit_url' => route('skl.nilai.edit', $skl),
      ]);
    }

    return redirect()
      ->route('skl.index')
      ->with('success', 'Data SKL berhasil dibuat. Silakan input nilai.');
  }

  // ── Edit Nilai ────────────────────────────────────────────────────────

  public function editNilai(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortUnlessWaliKelasSkl($skl);

    // Angkatan terkunci: formulir nilai tidak dibuka sama sekali,
    // pengguna diarahkan ke tampilan detail yang hanya-lihat
    if (KunciKelulusan::terkunci('skl', (int) $skl->sekolah_id, (int) $skl->semester_id)) {
      return redirect()->route('skl.show', $skl);
    }

    abort_if(
      !in_array($skl->status, ['draft', 'ditolak']),
      403,
      'Nilai tidak dapat diubah pada status ' . $skl->status
    );

    $skl->load(['siswa', 'semester']);
    $nilais = $skl->nilaisLengkap();

    return view('content.skl.show', compact('skl', 'nilais'))
      ->with('viewMode', 'edit');
  }

  public function updateNilai(Request $request, Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    $this->abortUnlessWaliKelasSkl($skl);

    abort_if(
      !in_array($skl->status, ['draft', 'ditolak']),
      403,
      'Nilai tidak dapat diubah pada status ' . $skl->status
    );

    // Terima koma desimal ala Excel Indonesia ("85,5" → 85.5)
    $this->normalisasiDesimal($request);

    DB::transaction(function () use ($request, $skl) {
      if ($skl->mode_input === 'jadi') {
        $this->simpanNilaiJadi($request, $skl);
      } else {
        $this->simpanNilaiManual($request, $skl);
      }
    });

    return response()->json(['message' => 'Nilai berhasil disimpan.']);
  }

  // ── Input Nomor SKL ───────────────────────────────────────────────────

  public function editNomor(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    abort_if(!in_array($skl->status, ['draft', 'ditolak', 'disetujui']), 403);
    return view('content.skl.edit', compact('skl'));
  }

  public function updateNomor(Request $request, Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    abort_if(!in_array($skl->status, ['draft', 'ditolak', 'disetujui']), 403);

    // Tanggal terbit tidak lagi per siswa — ia milik konfigurasi
    // angkatan dan diatur di halaman Tanggal & Penomoran
    $data = $request->validate([
      'nomor_skl'  => 'nullable|string|max:100',
      'keterangan' => 'nullable|in:LULUS,TIDAK LULUS',
    ]);

    $skl->update($data);

    if ($request->expectsJson()) {
      return response()->json(['message' => 'Nomor SKL berhasil disimpan.']);
    }

    return redirect()
      ->route('skl.show', $skl)
      ->with('success', 'Nomor SKL berhasil diperbarui.');
  }

  // ── Alur Status ───────────────────────────────────────────────────────

  public function ajukan(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    $this->abortUnlessWaliKelasSkl($skl);

    abort_if(!in_array($skl->status, ['draft', 'ditolak']), 403);

    if (!$skl->sudahLengkap()) {
      return response()->json([
        'message' => 'Semua nilai mapel harus diisi sebelum mengajukan.',
        'errors'  => ['nilai' => 'Semua nilai mapel harus diisi sebelum mengajukan.'],
      ], 422);
    }

    $skl->update(['status' => 'pengajuan']);

    return response()->json(['message' => 'SKL berhasil diajukan.']);
  }

  public function setujui(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    abort_unless(Auth::user()->hasRole('Kepala Sekolah'), 403, 'Persetujuan SKL hanya oleh Kepala Sekolah.');

    abort_if($skl->status !== 'pengajuan', 403);

    // Disetujui = terbit: bekukan identitas siswa ke snapshot agar
    // perubahan data induk sesudahnya tidak mengubah dokumen
    $skl->isiSnapshotIdentitas();
    $skl->update(['status' => 'disetujui', 'generated_at' => now()]);

    return response()->json(['message' => 'SKL berhasil disetujui.']);
  }

  public function tolak(Request $request, Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    abort_unless(Auth::user()->hasRole('Kepala Sekolah'), 403, 'Persetujuan SKL hanya oleh Kepala Sekolah.');

    abort_if($skl->status !== 'pengajuan', 403);

    $request->validate(['catatan' => 'required|string|max:500']);

    $skl->update(['status' => 'ditolak', 'catatan' => $request->catatan]);

    return response()->json(['message' => 'SKL dikembalikan untuk diperbaiki.']);
  }

  public function destroy(Skl $skl)
  {
    $this->pastikanBarisKonteksSekolah($skl->sekolah_id);
    $this->abortJikaTerkunci((int) $skl->sekolah_id, (int) $skl->semester_id);

    $this->abortUnlessWaliKelasSkl($skl);

    abort_if($skl->status === 'disetujui', 403, 'SKL yang sudah disetujui tidak dapat dihapus.');

    $sekolahId = $skl->sekolah_id;
    $semesterId = $skl->semester_id;

    // Ganti delete() menjadi forceDelete() agar terhapus permanen dari MySQL
    $skl->forceDelete();

    // CEK MANUAL: Apakah masih ada SKL lain?
    $masihAda = Skl::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->exists();

    // Jika sudah tidak ada, buka kunci
    if (!$masihAda) {
      SklKonfigurasi::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterId)
        ->update(['is_terkunci' => false]);
    }

    if (request()->expectsJson()) {
      return response()->json(['message' => 'Data SKL berhasil dihapus.']);
    }

    return redirect()->route('skl.index')->with('success', 'Data SKL dihapus.');
  }

  public function bulkAjukan(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    $request->validate(['ids' => 'required|array']);

    // Hanya ubah yang statusnya masih draft atau ditolak
    $affected = $this->cakupanMassal(Skl::whereIn('id', $request->ids))
      ->whereIn('status', ['draft', 'ditolak'])
      ->update(['status' => 'pengajuan']);

    return response()->json(['message' => "$affected SKL berhasil diajukan."]);
  }

  public function bulkSetujui(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    abort_unless(Auth::user()->hasRole('Kepala Sekolah'), 403, 'Persetujuan SKL hanya oleh Kepala Sekolah.');

    $request->validate(['ids' => 'required|array']);

    // Hanya ubah yang statusnya pengajuan; snapshot identitas
    // dibekukan per SKL, jadi diproses per model
    $daftar = $this->cakupanMassal(Skl::whereIn('id', $request->ids))
      ->where('status', 'pengajuan')
      ->get();

    foreach ($daftar as $skl) {
      $skl->isiSnapshotIdentitas();
      $skl->update(['status' => 'disetujui']);
    }

    $affected = $daftar->count();

    return response()->json(['message' => "$affected SKL berhasil disetujui."]);
  }

  public function bulkBatalSetujui(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    abort_unless(Auth::user()->hasRole('Kepala Sekolah'), 403, 'Persetujuan SKL hanya oleh Kepala Sekolah.');

    $request->validate(['ids' => 'required|array']);

    // Hanya memproses SKL yang saat ini berstatus 'disetujui'
    // Status dikembalikan ke 'pengajuan' agar bisa diperiksa/diedit
    // kembali; snapshot identitas dikosongkan (kembali mengikuti
    // data induk) sampai disetujui ulang
    $daftar = $this->cakupanMassal(Skl::whereIn('id', $request->ids))
      ->where('status', 'disetujui')
      ->get();

    foreach ($daftar as $skl) {
      $skl->hapusSnapshotIdentitas();
      $skl->update([
        'status' => 'pengajuan',
        'catatan' => 'batal disetujui'
      ]);
    }

    $affected = $daftar->count();

    return response()->json([
      'status' => 'success',
      'message' => "$affected SKL berhasil dibatalkan persetujuannya."
    ]);
  }

  public function bulkTolak(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    abort_unless(Auth::user()->hasRole('Kepala Sekolah'), 403, 'Persetujuan SKL hanya oleh Kepala Sekolah.');

    $request->validate([
      'ids' => 'required|array',
      'catatan' => 'required|string'
    ]);

    // Update status menjadi ditolak dan isikan catatan
    $affected = $this->cakupanMassal(Skl::whereIn('id', $request->ids))
      ->where('status', 'pengajuan')
      ->update([
        'status' => 'ditolak',
        'catatan' => $request->catatan
      ]);

    return response()->json(['message' => "$affected SKL berhasil ditolak."]);
  }

  public function bulkHapus(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    $request->validate(['ids' => 'required|array']);

    // Opsional: cegah penghapusan data yang sudah disetujui
    $affected = $this->cakupanMassal(Skl::whereIn('id', $request->ids))
      ->where('status', '!=', 'disetujui')
      ->delete();

    return response()->json(['message' => "$affected data SKL berhasil dihapus permanen."]);
  }

  // ── Pengaturan Nomor SKL Massal ─────────────────────────────────────
  // Penomoran massal berpola seperti Pengaturan Angkatan SKHU: nomor
  // mengikuti POSISI siswa dalam urutan yang dipilih (nama/NIS,
  // dapat dikelompokkan per rombel). SKL berstatus disetujui tidak
  // pernah diubah; siswa yang belum punya SKL dilewati tetapi tetap
  // memakan posisi urutnya, jadi menjalankan ulang halaman ini
  // setelah SKL mereka dibuat memberi nomor pada posisi yang sama.

  public function pengaturanNomor()
  {
    abort_unless(Auth::user()->hasRole('Operator Sekolah'), 403);

    $data        = $this->dataPengaturanNomor();
    $konfigurasi = SklKonfigurasi::untukSekolah($data['sekolahId'], (int) $data['semester']->id);

    return view('content.skl.pengaturan-nomor', [
      'semester'    => $data['semester'],
      'baris'       => $data['baris'],
      'konfigurasi' => $konfigurasi,
    ]);
  }

  public function simpanPengaturanNomor(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    abort_unless(Auth::user()->hasRole('Operator Sekolah'), 403);

    $data = $request->validate([
      'pola_nomor'      => ['required', 'string', 'max:100', 'regex:/\{no(?::\d+|;\d+)?\}/'],
      'nomor_awal'      => 'required|integer|min:0',
      'urutan'          => 'required|in:nama,nis',
      'kelompok_rombel' => 'nullable|boolean',
      'timpa'           => 'nullable|boolean',
      'tanggal_terbit'  => 'nullable|date',
      'tempat_terbit'   => 'nullable|string|max:100',
    ]);

    ['sekolahId' => $sekolahId, 'semester' => $semester, 'baris' => $baris]
      = $this->dataPengaturanNomor();

    // Tempat terbit dan tanggal terbit kini tinggal di halaman ini
    // (Konfigurasi SKL hanya memilih mode input): simpan ke
    // konfigurasi lebih dulu, lalu pakai untuk generate
    $konfigurasi = SklKonfigurasi::firstOrDefault($sekolahId, (int) $semester->id);

    if (array_key_exists('tempat_terbit', $data)) {
      $konfigurasi->tempat_terbit = $data['tempat_terbit'] ?: null;
    }
    if (!empty($data['tanggal_terbit'])) {
      $konfigurasi->tanggal_terbit = $data['tanggal_terbit'];
    }
    $konfigurasi->save();

    $timpa       = !empty($data['timpa']);

    $terurut = $this->urutkanBarisNomor($baris, $data['urutan'], !empty($data['kelompok_rombel']));

    $tahun = !empty($data['tanggal_terbit'])
      ? (int) \Carbon\Carbon::parse($data['tanggal_terbit'])->format('Y')
      : (int) ($konfigurasi?->tanggal_terbit?->format('Y') ?? now()->format('Y'));

    // Nomor hasil generate per SKL, mengikuti posisi pada urutan penuh
    $hasil = [];
    foreach ($terurut as $i => $b) {
      if ($b['skl']) {
        $hasil[$b['skl']->id] = $this->formatNomorSkl(
          $data['pola_nomor'],
          $data['nomor_awal'] + $i,
          $tahun
        );
      }
    }

    // Nomor SKL yang sudah disetujui tidak boleh tertabrak
    $nomorDisetujui = Skl::where('sekolah_id', $sekolahId)
      ->where('status', 'disetujui')
      ->whereNotNull('nomor_skl')
      ->pluck('nomor_skl')
      ->flip();

    $tabrakan = collect($hasil)->filter(fn($n) => $nomorDisetujui->has($n))->values();

    if ($tabrakan->isNotEmpty()) {
      return response()->json([
        'message' => 'Nomor hasil generate (' . $tabrakan->implode(', ') . ') sudah dipakai SKL yang telah disetujui. Ubah pola atau nomor awal.',
      ], 422);
    }

    $terisi = 0;
    $dilewati = 0;
    $tanpaSkl = 0;

    DB::transaction(function () use ($terurut, $hasil, $data, $timpa, &$terisi, &$dilewati, &$tanpaSkl) {
      foreach ($terurut as $b) {
        if (!$b['skl']) {
          $tanpaSkl++;
          continue;
        }

        $skl = $b['skl'];

        if ($skl->status === 'disetujui' || (!$timpa && filled($skl->nomor_skl))) {
          $dilewati++;
          continue;
        }

        // Tanggal terbit tidak ditulis ke baris SKL — ia sudah
        // tersimpan di konfigurasi angkatan di atas
        $skl->update(['nomor_skl' => $hasil[$skl->id]]);
        $terisi++;
      }
    });

    return response()->json([
      'message' => "Pengaturan nomor SKL tersimpan: {$terisi} nomor terisi, {$dilewati} dilewati"
        . ($tanpaSkl > 0 ? ", {$tanpaSkl} siswa belum memiliki SKL" : '') . '.',
    ]);
  }

  private function dataPengaturanNomor(): array
  {
    $sekolahId    = $this->getSekolahId();
    $semester     = Semester::findOrFail(Semester::smtIdKelulusan());
    $tingkatAkhir = $this->getTingkatAkhir($sekolahId);

    $anggota = RombelAnggota::with(['siswa.registrasiTerbaru', 'rombel'])
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->whereHas('rombel', fn($q) => $q->where('tingkat', $tingkatAkhir))
      ->get();

    $sklPerSiswa = Skl::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->whereIn('siswa_id', $anggota->pluck('siswa_id'))
      ->get()
      ->keyBy('siswa_id');

    $baris = $anggota
      ->filter(fn($a) => $a->siswa && in_array($a->siswa->registrasiTerbaru?->status, ['aktif', 'lulus'], true))
      ->map(fn($a) => [
        'siswa'  => $a->siswa,
        'rombel' => $a->rombel?->nama_rombel,
        'nis'    => $a->siswa->registrasiTerbaru?->nis,
        'skl'    => $sklPerSiswa->get($a->siswa_id),
      ])
      ->values();

    return ['sekolahId' => $sekolahId, 'semester' => $semester, 'baris' => $baris];
  }

  private function urutkanBarisNomor($baris, string $urutan, bool $kelompokRombel)
  {
    return $baris->sort(function ($a, $b) use ($urutan, $kelompokRombel) {
      if ($kelompokRombel) {
        $perRombel = strcmp((string) $a['rombel'], (string) $b['rombel']);
        if ($perRombel !== 0) {
          return $perRombel;
        }
      }

      if ($urutan === 'nis') {
        return strnatcmp((string) $a['nis'], (string) $b['nis']);
      }

      return strcmp(
        mb_strtolower($a['siswa']->nama_siswa ?? ''),
        mb_strtolower($b['siswa']->nama_siswa ?? '')
      );
    })->values();
  }

  private function formatNomorSkl(string $pola, int $nomorUrut, int $tahun): string
  {
    $hasil = preg_replace_callback(
      '/\{no(?::(\d+)|;(\d+))?\}/',
      fn($m) => str_pad(
        (string) $nomorUrut,
        (int) ($m[1] ?? $m[2] ?? 0),
        '0',
        STR_PAD_LEFT
      ),
      $pola
    );

    return str_replace('{tahun}', (string) $tahun, $hasil);
  }

  // ── Sinkronisasi Struktur & Perhitungan Ulang Nilai SKL ─────────────────

  public function sync(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    // Operator menyinkronkan seluruh sekolah; Guru wali kelas
    // hanya SKL siswa rombelnya (disaring tepat setelah ini)
    abort_unless(Auth::user()->hasAnyRole(['Operator Sekolah', 'Guru']), 403);

    $semesterId  = Semester::smtIdKelulusan();
    $sekolahId   = $this->getSekolahId();

    $konfigurasi = SklKonfigurasi::untukSekolah($sekolahId, (int) $semesterId);
    if (!$konfigurasi) {
      return response()->json(['message' => 'Konfigurasi SKL tidak ditemukan.'], 422);
    }

    $modeInput   = $konfigurasi->mode_input;
    $sekolah     = \App\Models\Sekolah::findOrFail($sekolahId);
    $jenjang     = strtoupper($sekolah->jenjang);
    $tingkatAkhir = $this->getTingkatAkhir($sekolahId);

    // 1. Ambil semua SKL sekolah ini di semester ini yang BELUM disetujui
    $skls = Skl::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->where('status', '!=', 'disetujui')
      ->get();

    if (Auth::user()->hasRole('Guru') && !Auth::user()->hasRole('Operator Sekolah')) {
      $skls = $skls->whereIn(
        'siswa_id',
        $this->siswaIdsWaliKelas($sekolahId, (int) $semesterId)
      )->values();
    }

    if ($skls->isEmpty()) {
      return response()->json(['message' => 'Tidak ada data SKL aktif yang perlu disinkronkan.']);
    }

    // 2. Ambil mapping mapel yang berlaku (rumus tunggal di
    //    MapelMapping); kurikulum disaring per siswa di langkah 4
    $mappings = MapelMapping::berlakuUntuk($sekolahId, $jenjang, (int) $tingkatAkhir, (int) $semesterId)->get();

    // Kurikulum tiap siswa, dari rombelnya pada semester ini
    $kurikulumPerSiswa = RombelAnggota::where('semester_id', $semesterId)
      ->where('sekolah_id', $sekolahId)
      ->with('rombel')
      ->get()
      ->mapWithKeys(fn($a) => [$a->siswa_id => $a->rombel?->kurikulum_id]);

    // 3. Ambil Master Komponen Terbaru
    $komponens = collect();
    if ($modeInput === 'manual') {
      $komponens = SklKomponen::untuk((int) $semesterId, $jenjang)->with('komponenSub')->get();

      // Validasi total bobot wajib 100%
      if ($komponens->sum('bobot') != 100) {
        return response()->json([
          'message' => 'Gagal sinkronisasi. Total bobot komponen saat ini ' . $komponens->sum('bobot') . '%. Harap perbaiki bobot hingga genap 100% terlebih dahulu.'
        ], 422);
      }
    }

    // 4. Proses Eksekusi Sinkronisasi secara Massal dalam Database Transaction
    DB::transaction(function () use ($skls, $mappings, $komponens, $modeInput, $kurikulumPerSiswa) {
      foreach ($skls as $skl) {

        // Saring mapping menurut kurikulum rombel siswa ini
        $kurikulumSiswa = $kurikulumPerSiswa[$skl->siswa_id] ?? null;
        $mappingsSiswa  = $kurikulumSiswa === null
          ? $mappings
          : $mappings->filter(fn($m) => $m->kurikulum_id === null || (int) $m->kurikulum_id === (int) $kurikulumSiswa)->values();

        // --- A. SINKRONISASI MAPEL MAPPING (TAMBAH / HAPUS MAPEL) ---
        $existingMappingIds = SklNilai::where('skl_id', $skl->id)->pluck('mapel_mapping_id')->toArray();
        $currentMappingIds = $mappingsSiswa->pluck('id')->toArray();

        // Tambah jika ada mapel mapping baru bertambah
        foreach ($mappingsSiswa as $mapping) {
          if (!in_array($mapping->id, $existingMappingIds)) {
            $sklNilai = SklNilai::create([
              'skl_id'           => $skl->id,
              'mapel_mapping_id' => $mapping->id,
              'nilai_akhir'      => null,
            ]);

            // Jika mode manual, buat juga struktur komponen kosongan di bawahnya
            if ($modeInput === 'manual') {
              foreach ($komponens as $komponen) {
                $sklNilaiKomponen = SklNilaiKomponen::create([
                  'skl_nilai_id' => $sklNilai->id,
                  'komponen_id'  => $komponen->id,
                  'nilai'        => null,
                ]);

                foreach ($komponen->komponenSub as $sub) {
                  SklNilaiKomponenSub::create([
                    'skl_nilai_komponen_id' => $sklNilaiKomponen->id,
                    'komponen_sub_id'       => $sub->id,
                    'nilai'                 => null,
                  ]);
                }
              }
            }
          }
        }

        // Hapus data SklNilai jika MapelMapping aslinya sudah dihapus dari master data
        SklNilai::where('skl_id', $skl->id)
          ->whereNotIn('mapel_mapping_id', $currentMappingIds)
          ->delete();


        // --- B. SINKRONISASI STRUKTUR KOMPONEN & HITUNG ULANG BOBOT BARU ---
        if ($modeInput === 'manual') {
          // Load ulang data nilai setelah update struktur mapel tadi
          $sklNilais = SklNilai::where('skl_id', $skl->id)->get();

          foreach ($sklNilais as $sklNilai) {
            foreach ($komponens as $komponen) {

              // Gunakan firstOrCreate untuk mengamankan jika ada komponen master yang baru bertambah
              $kn = SklNilaiKomponen::firstOrCreate([
                'skl_nilai_id' => $sklNilai->id,
                'komponen_id'  => $komponen->id,
              ]);

              foreach ($komponen->komponenSub as $sub) {
                SklNilaiKomponenSub::firstOrCreate([
                  'skl_nilai_komponen_id' => $kn->id,
                  'komponen_sub_id'       => $sub->id,
                ]);
              }
            }

            // Jalankan perhitungan ulang secara sekuensial memanfaatkan method pembantu yang sudah Anda buat
            foreach ($sklNilai->komponens as $kn) {
              if ($kn->komponen->komponenSub->isNotEmpty()) {
                $kn->refresh()->hitungDariSub();
              }
            }

            // Trigger perhitungan nilai akhir berdasarkan bobot terbaru yang tersimpan di master komponen
            $sklNilai->refresh()->hitungNilaiAkhir();
          }
        } else {
          // Jika mode input "jadi", kita cukup memicu ulang konversi angka ke huruf jika barangkali diperlukan
          foreach ($skl->nilais as $sklNilai) {
            if ($sklNilai->nilai_akhir !== null) {
              $sklNilai->update([
                'nilai_huruf' => SklNilai::angkaKeHuruf((float) $sklNilai->nilai_akhir)
              ]);
            }
          }
        }
      }
    });

    return response()->json([
      'message' => 'Sinkronisasi berhasil! Struktur mata pelajaran telah disesuaikan dan seluruh nilai siswa berhasil dihitung ulang berdasarkan bobot terbaru.'
    ]);
  }

  // ── Private Helpers ───────────────────────────────────────────────────

  /**
   * Ubah koma desimal menjadi titik pada isian nilai ("85,5"
   * menjadi "85.5") sebelum validasi numeric berjalan. Menyalin
   * angka dari Excel Indonesia menghasilkan koma, dan tanpa ini
   * nilainya ditolak validasi atau terbaca keliru.
   */
  private function normalisasiDesimal(Request $request): void
  {
    foreach (['nilai', 'sub'] as $grup) {
      $data = $request->input($grup);
      if (!is_array($data)) {
        continue;
      }
      array_walk_recursive($data, function (&$v) {
        if (is_string($v)) {
          $v = str_replace(',', '.', trim($v));
        }
      });
      $request->merge([$grup => $data]);
    }
  }

  private function simpanNilaiJadi(Request $request, Skl $skl): void
  {
    $rules = [];
    foreach ($skl->nilais as $sklNilai) {
      $rules["nilai.{$sklNilai->id}"] = 'nullable|numeric|min:0|max:100';
    }
    $request->validate($rules);

    foreach ($skl->nilais as $sklNilai) {
      $nilaiInput = $request->input("nilai.{$sklNilai->id}");
      $sklNilai->update([
        'nilai_akhir' => $nilaiInput,
        'nilai_huruf' => $nilaiInput !== null
          ? SklNilai::angkaKeHuruf((float) $nilaiInput)
          : null,
      ]);
    }
  }

  private function simpanNilaiManual(Request $request, Skl $skl): void
  {
    $rules = [];
    foreach ($skl->nilais as $sklNilai) {
      foreach ($sklNilai->komponens as $kn) {
        if ($kn->komponen->komponenSub->isNotEmpty()) {
          // Aturan dibangun dari sub MASTER: form menampilkan semua
          // sub master, termasuk yang baris nilainya belum terbentuk
          foreach ($kn->komponen->komponenSub as $sub) {
            $rules["sub.{$sklNilai->id}.{$kn->komponen_id}.{$sub->id}"]
              = 'nullable|numeric|min:0|max:100';
          }
        } else {
          $rules["nilai.{$sklNilai->id}.{$kn->komponen_id}"]
            = 'nullable|numeric|min:0|max:100';
        }
      }
    }
    $request->validate($rules);

    foreach ($skl->nilais as $sklNilai) {
      foreach ($sklNilai->komponens as $kn) {
        if ($kn->komponen->komponenSub->isNotEmpty()) {
          foreach ($kn->komponen->komponenSub as $sub) {
            // Baris nilai dibentuk bila belum ada. Sub yang ditambah
            // Admin SETELAH SKL dibuat belum punya baris, dan tanpa
            // ini isian form untuk sub itu hilang senyap saat
            // disimpan — notifikasi tetap "berhasil", nilainya tidak.
            $nsk = SklNilaiKomponenSub::firstOrCreate([
              'skl_nilai_komponen_id' => $kn->id,
              'komponen_sub_id'       => $sub->id,
            ]);
            $nsk->update([
              'nilai' => $request->input(
                "sub.{$sklNilai->id}.{$kn->komponen_id}.{$sub->id}"
              ),
            ]);
          }
          $kn->refresh()->hitungDariSub();
        } else {
          $kn->update([
            'nilai' => $request->input("nilai.{$sklNilai->id}.{$kn->komponen_id}"),
          ]);
        }
      }
      $sklNilai->refresh()->hitungNilaiAkhir();
    }
  }

  private function getMapels(string $jenjang, int $tingkat, int $semesterId, int $sekolahId, ?int $kurikulumId = null)
  {
    return MapelMapping::with(['masterMapel.kelompok', 'kelompok'])
      ->berlakuUntuk($sekolahId, $jenjang, $tingkat, $semesterId, $kurikulumId)
      ->get()
      ->sortBy(fn($m) => [
        $m->kelompokTampil()?->urutan ?? 999,
        $m->urutan ?? 999,
      ]);
  }

  // =========================================================================
  // GENERATE TEMPLATE EXCEL (MULTI-MODE)
  // =========================================================================
  /**
   * Tajuk kolom mapel pada template Excel: nama singkat bila
   * terisi, kalau tidak kode mapel, terakhir nama aslinya.
   * Nama lengkap selalu tersedia sebagai komentar sel.
   */
  private function tajukMapel($masterMapel): string
  {
    foreach (['nama_singkat', 'kode'] as $kolom) {
      $nilai = trim((string) ($masterMapel->{$kolom} ?? ''));
      if ($nilai !== '') {
        return $nilai;
      }
    }

    return (string) $masterMapel->nama;
  }

  public function downloadTemplate(Request $request)
  {
    return $this->buatBukuNilai($request, false);
  }

  /**
   * Leger SKL: bentuk sama persis dengan template impor, tetapi
   * sel nilainya terisi nilai tersimpan; khusus mode manual
   * ditambah lembar rekap Nilai Jadi di bagian akhir.
   */
  public function downloadLeger(Request $request)
  {
    return $this->buatBukuNilai($request, true);
  }

  private function buatBukuNilai(Request $request, bool $leger)
  {
    $user = Auth::user();

    // Operator: template satu angkatan. Guru wali kelas: boleh,
    // tetapi daftar siswanya dikurung ke rombelnya sendiri
    // (penjaga di daftar siswa di bawah).
    if (!$user->hasAnyRole(['Operator Sekolah', 'Guru'])) {
      abort(403);
    }

    $hanyaRombelSendiri = $user->hasRole('Guru') && !$user->hasRole('Operator Sekolah');

    // 1. Ambil Semester & Data Sekolah PERSIS seperti menu SKHU Anda
    $semester = Semester::where('id', Semester::smtIdKelulusan())->first()
      ?? Semester::where('is_active', 1)->first();

    $sekolahId = $this->getSekolahId();

    $sekolah = Sekolah::with('detailTerbaru')->findOrFail($sekolahId);
    $jenjang = strtoupper($sekolah->jenjang);

    $tingkatAkhir = $this->tingkatAkhir[$jenjang] ?? 12;

    // 2. Ambil Mapel menggunakan fungsi bawaan controller Anda,
    //    disaring kurikulum rombel kelas akhir semester ini — satu
    //    tingkat memakai satu kurikulum (aturan yang sama seperti
    //    template SKHU)
    $kurikulumIds = \App\Models\Rombel::where('sekolah_id', $sekolah->id)
      ->where('semester_id', $semester->id)
      ->where('tingkat', $tingkatAkhir)
      ->whereNotNull('kurikulum_id')
      ->distinct()
      ->pluck('kurikulum_id');

    if ($kurikulumIds->count() > 1) {
      $namaKurikulum = \App\Models\Kurikulum::whereIn('id', $kurikulumIds)
        ->pluck('nama')
        ->implode(', ');

      return response()->json([
        'message' => "Rombel tingkat {$tingkatAkhir} memakai lebih dari satu kurikulum ({$namaKurikulum}). Samakan dulu kurikulum rombel setingkat, lalu unduh template lagi.",
      ], 422);
    }

    $mapels = $this->getMapels($jenjang, $tingkatAkhir, $semester->id, $sekolah->id, $kurikulumIds->first());

    if ($mapels->isEmpty()) {
      return response()->json([
        'message' => "Belum ada mapel untuk jenjang {$jenjang} semester {$semester->kode_semester}.",
      ], 422);
    }

    // 3. Ambil data siswa menggunakan RombelAnggota (Persis seperti menu SKHU)
    $siswaList = RombelAnggota::with(['siswa', 'rombel'])
      ->whereHas(
        'rombel',
        function ($q) use ($sekolah, $semester, $tingkatAkhir, $hanyaRombelSendiri, $user) {
          $q->where('sekolah_id', $sekolah->id)
            ->where('semester_id', $semester->id)
            ->where('tingkat', $tingkatAkhir);

          if ($hanyaRombelSendiri) {
            $q->where('ptk_id', $user->ptk?->id);
          }
        }
      )
      ->whereHas('siswa', fn($q) => $q->whereHas('registrasiTerbaru', fn($qr) => $qr->whereIn('status', ['aktif', 'lulus'])))
      ->get();

    // 4. Cek Konfigurasi SKL Sekolah Anda
    $konfigurasi = SklKonfigurasi::where('sekolah_id', $sekolah->id)
      ->where('semester_id', $semester->id)
      ->first();

    if (!$konfigurasi) {
      return back()->with('error', 'Konfigurasi SKL belum diatur.');
    }

    // 5. Ambil Data SKL yang sudah ada untuk mapping nomor & status lock
    $skls = Skl::where('sekolah_id', $sekolah->id)
      ->where('semester_id', $semester->id)
      ->when($leger, fn($q) => $q->with('nilais.komponens.nilaiKomponenSub'))
      ->get()
      ->keyBy('siswa_id');

    // Yang sudah memiliki nomor SKL tampil mengikuti nomornya
    $siswaList = $siswaList
      ->sort(fn($a, $b) => $this->kunciUrutNomor(
        $skls->get($a->siswa_id)?->nomor_skl,
        $a->siswa->nama_siswa
      ) <=> $this->kunciUrutNomor(
        $skls->get($b->siswa_id)?->nomor_skl,
        $b->siswa->nama_siswa
      ))
      ->values();

    $spreadsheet = new Spreadsheet();

    // 6. Percabangan Sheet berdasarkan Mode Input SKL
    if ($konfigurasi->mode_input === 'jadi') {
      // MODE JADI: 1 Sheet Saja
      $sheet = $spreadsheet->getActiveSheet();
      $sheet->setTitle('Nilai Akhir');
      $this->buildSheetModeJadi($sheet, $mapels, $siswaList, $skls);
    } else {
      // MODE MANUAL: Multi-Sheet berdasarkan Master Komponen Nilai SKL
      $komponens = SklKomponen::where('semester_id', $semester->id)
        ->where('jenjang', $jenjang)
        ->with('komponenSub')
        ->get();

      if ($komponens->isEmpty()) {
        return back()->with('error', 'Komponen master nilai belum dikonfigurasi.');
      }

      $sheetIndex = 0;
      foreach ($komponens as $komponen) {
        if ($sheetIndex === 0) {
          $sheet = $spreadsheet->getActiveSheet();
        } else {
          $sheet = $spreadsheet->createSheet();
        }

        // 1. Bersihkan nama komponen dari karakter terlarang Excel: \ / ? * : [ ]
        $namaClean = str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $komponen->label ?? '');

        // 2. Potong maksimal 31 karakter & bersihkan spasi di ujungnya
        $title = trim(substr($namaClean, 0, 31));

        // 3. Jaga-jaga jika nama komponen di DB kosong/berisi karakter aneh, beri nama default
        if (empty($title)) {
          $title = 'Komponen ' . ($sheetIndex + 1);
        }

        // Set nama sheet yang sudah aman
        $sheet->setTitle($title);

        $this->buildSheetModeManual($sheet, $komponen, $mapels, $siswaList, $skls);
        $sheetIndex++;
      }
      $spreadsheet->setActiveSheetIndex(0);
    }

    // Leger: tambahkan lembar Nilai Jadi (mode manual), lalu isi
    // seluruh sel nilai dari kunci baris pertama tiap lembar
    if ($leger) {
      if ($konfigurasi->mode_input === 'manual') {
        $this->tambahLembarNilaiJadi($spreadsheet, $mapels, $siswaList, $skls);
      }

      $this->isiNilaiLeger($spreadsheet, $skls);
    }

    $namaFile = ($leger ? 'Leger' : 'Template') . "-Nilai-SKL-{$jenjang}-" . str_replace('/', '-', $semester->tahun_pelajaran) . ".xlsx";
    $writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

    // Kirim response stream download
    return response()->streamDownload(function () use ($writer) {
      // Bersihkan output buffer terlebih dahulu agar file binary tidak korup/invalid
      if (ob_get_contents()) {
        ob_end_clean();
      }
      $writer->save('php://output');
    }, $namaFile, [
      'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      'Cache-Control' => 'max-age=0',
    ]);
  }

  /**
   * Lembar rekap Nilai Jadi pada leger mode manual: satu kolom
   * per mapel berisi nilai akhir, mengikuti bentuk lembar mode
   * jadi (termasuk kunci baris pertamanya) agar dapat diisi
   * oleh pengisi leger yang sama.
   */
  private function tambahLembarNilaiJadi($spreadsheet, $mapels, $siswaList, $skls): void
  {
    $sheet = $spreadsheet->createSheet();
    $sheet->setTitle('Nilai Jadi');

    $sheet->setCellValue('A1', 'id_siswa');
    $sheet->setCellValue('B1', 'Nama Siswa');
    $sheet->setCellValue('C1', 'NISN');
    $sheet->setCellValue('D1', 'Status');
    $sheet->setCellValue('E1', 'nomor_skl');

    $col = 6; // Mulai dari Kolom F
    foreach ($mapels as $mapel) {
      $sheet->setCellValue([$col, 1], "mapel_{$mapel->id}");

      $sheet->mergeCells([$col, 2, $col, 3]);
      $sheet->setCellValue([$col, 2], $this->tajukMapel($mapel->masterMapel));

      $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
      $sheet->getComment("{$colStr}2")->getText()->createTextRun($mapel->masterMapel->nama . ' — Nilai Jadi');

      $col++;
    }

    $this->fillDataSiswa($sheet, $siswaList, $skls, $col - 1);
  }

  /**
   * Isi sel nilai pada buku leger dari kunci teknis baris
   * pertama tiap lembar — kunci yang sama dengan yang dibaca
   * mesin impor: mapel_{id} → nilai akhir; mapel_{m}_komp_{k}
   * → nilai komponen; mapel_{m}_komp_{k}_sub_{s} → nilai
   * sub-komponen.
   */
  private function isiNilaiLeger($spreadsheet, $skls): void
  {
    foreach ($spreadsheet->getAllSheets() as $sheet) {
      $kolomAkhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString(
        $sheet->getHighestDataColumn(1)
      );
      $barisAkhir = $sheet->getHighestDataRow();

      // Peta kolom dari kunci baris pertama
      $petaKolom = [];
      for ($col = 6; $col <= $kolomAkhir; $col++) {
        $kunci = (string) $sheet->getCell([$col, 1])->getValue();
        if (preg_match('/^mapel_(\d+)(?:_komp_(\d+)(?:_sub_(\d+))?)?$/', $kunci, $m)) {
          $petaKolom[$col] = [
            'mapel' => (int) $m[1],
            'komp'  => isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null,
            'sub'   => isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null,
          ];
        }
      }

      if (!$petaKolom) {
        continue;
      }

      for ($row = 4; $row <= $barisAkhir; $row++) {
        $skl = $skls->get((int) $sheet->getCell([1, $row])->getValue());
        if (!$skl) {
          continue;
        }

        $nilaiPerMapel = $skl->nilais->keyBy('mapel_mapping_id');

        foreach ($petaKolom as $col => $info) {
          $nilaiMapel = $nilaiPerMapel->get($info['mapel']);
          if (!$nilaiMapel) {
            continue;
          }

          $isi = null;
          if ($info['komp'] === null) {
            $isi = $nilaiMapel->nilai_akhir;
          } else {
            $nilaiKomp = $nilaiMapel->komponens->firstWhere('komponen_id', $info['komp']);
            if ($nilaiKomp) {
              $isi = $info['sub'] === null
                ? $nilaiKomp->nilai
                : $nilaiKomp->nilaiKomponenSub->firstWhere('komponen_sub_id', $info['sub'])?->nilai;
            }
          }

          if ($isi !== null) {
            $sheet->setCellValue([$col, $row], $isi + 0);
          }
        }
      }
    }
  }

  // Helper: Build Sheet Mode Jadi (Tanpa Sub-Komponen)
  private function buildSheetModeJadi($sheet, $mapels, $siswaList, $skls)
  {
    $sheet->setCellValue('A1', 'id_siswa');
    $sheet->setCellValue('B1', 'Nama Siswa');
    $sheet->setCellValue('C1', 'NISN');
    $sheet->setCellValue('D1', 'Status');
    $sheet->setCellValue('E1', 'nomor_skl');

    $col = 6; // Mulai dari Kolom F
    foreach ($mapels as $mapel) {
      // Baris 1: Tetap diisi Kunci ID untuk kebutuhan Engine Import
      $sheet->setCellValue([$col, 1], "mapel_{$mapel->id}");

      // Baris 2 & 3: Merge vertikal, diisi Nama Singkat Mapel
      $sheet->mergeCells([$col, 2, $col, 3]);
      $sheet->setCellValue([$col, 2], $this->tajukMapel($mapel->masterMapel));

      // Tambahkan Hover Comment Nama Panjang Mapel
      $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
      $sheet->getComment("{$colStr}2")->getText()->createTextRun($mapel->masterMapel->nama);

      $col++;
    }

    $this->fillDataSiswa($sheet, $siswaList, $skls, $col - 1);
  }

  // Helper: Build Sheet Mode Manual (Hierarki Dibalik Sesuai Request)
  private function buildSheetModeManual($sheet, $komponen, $mapels, $siswaList, $skls)
  {
    $sheet->setCellValue('A1', 'id_siswa');
    $sheet->setCellValue('B1', 'Nama Siswa');
    $sheet->setCellValue('C1', 'NISN');
    $sheet->setCellValue('D1', 'Status');
    $sheet->setCellValue('E1', 'nomor_skl');

    $col = 6;
    if ($komponen->komponenSub->isNotEmpty()) {
      // LOOP 1: Sub-Komponen diletakkan di atas (Baris 2)
      foreach ($komponen->komponenSub as $sub) {
        $startCol = $col;

        // LOOP 2: Mapel diletakkan di bawahnya (Baris 3)
        foreach ($mapels as $mapel) {
          // Baris 1: Simpan Hidden Key Komplit untuk Engine Import
          $sheet->setCellValue([$col, 1], "mapel_{$mapel->id}_komp_{$komponen->id}_sub_{$sub->id}");

          // Baris 3: Nama Singkat Mapel Master
          $sheet->setCellValue([$col, 3], $this->tajukMapel($mapel->masterMapel));

          // Beri Hover Comment Nama Lengkap Mapel pada Baris 3
          $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
          $sheet->getComment("{$colStr}3")->getText()->createTextRun($mapel->masterMapel->nama);

          $col++;
        }

        // Merge Label Sub-Komponen di Baris 2 sepanjang mapel yang ada
        $sheet->mergeCells([$startCol, 2, $col - 1, 2]);
        $sheet->setCellValue([$startCol, 2], $sub->label);
        $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startCol);
        $sheet->getComment("{$colStr}2")->getText()->createTextRun($sub->keterangan);
      }
    } else {
      // JIKA TIDAK ADA SUB-KOMPONEN: Mapel langsung di-merge Baris 2 & 3
      foreach ($mapels as $mapel) {
        $sheet->setCellValue([$col, 1], "mapel_{$mapel->id}_komp_{$komponen->id}");
        $sheet->mergeCells([$col, 2, $col, 3]);
        $sheet->setCellValue([$col, 2], $this->tajukMapel($mapel->masterMapel));

        $colStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
        $sheet->getComment("{$colStr}2")->getText()->createTextRun($mapel->masterMapel->nama);
        $col++;
      }
    }

    $this->fillDataSiswa($sheet, $siswaList, $skls, $col - 1);
  }

  // Helper: Mewarnai, Mengunci Cell, Paksa NISN Text & Auto-Size Column Width
  private function fillDataSiswa($sheet, $siswaList, $skls, $maxCol)
  {
    $maxColStr = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($maxCol);

    // 1. Pengaturan Tinggi Baris (Biar longgar & estetik)
    $sheet->getRowDimension(1)->setVisible(false); // Brankas Kunci tetap sembunyi
    $sheet->getColumnDimension('A')->setVisible(false); // ID Siswa tetap sembunyi
    $sheet->getRowDimension(2)->setRowHeight(26);
    $sheet->getRowDimension(3)->setRowHeight(26);

    // 2. Set Judul Utama Kolom Profil Siswa
    $sheet->setCellValue('B2', 'Nama Siswa')->mergeCells('B2:B3');
    $sheet->setCellValue('C2', 'NISN')->mergeCells('C2:C3');
    $sheet->setCellValue('D2', 'Status SKL')->mergeCells('D2:D3');
    $sheet->setCellValue('E2', 'Nomor SKL')->mergeCells('E2:E3');

    // 3. Styling Header Utama (Baris 2 & 3)
    $styleHeader = [
      'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
      'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4A5568']], // Slate Gray Modern
      'alignment' => [
        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
        'wrapText' => true
      ],
      'borders' => [
        'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E0']]
      ]
    ];
    $sheet->getStyle("B2:{$maxColStr}3")->applyFromArray($styleHeader);

    // 4. Looping Isi Data Siswa
    $row = 4;
    foreach ($siswaList as $anggota) {
      $siswa = $anggota->siswa;
      $skl = $skls->get($siswa->id);
      $status = $skl ? ucfirst($skl->status) : 'Belum';

      $sheet->getRowDimension($row)->setRowHeight(20); // Tinggi baris data siswa

      $sheet->setCellValue("A{$row}", $siswa->id);
      $sheet->setCellValue("B{$row}", $siswa->nama_siswa);

      // --- MANDATORI REQUEST: Paksa NISN Menjadi Text Jamak (Mencegah Angka 0 di depan hilang) ---
      $sheet->setCellValueExplicit("C{$row}", $siswa->nisn ?? '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode(\PhpOffice\PhpSpreadsheet\Style\NumberFormat::FORMAT_TEXT);

      $sheet->setCellValue("D{$row}", $status);
      $sheet->setCellValue("E{$row}", $skl?->nomor_skl ?? '');

      // Styling standar baris siswa (Border tipis & vertical alignment middle)
      $styleRowDefault = [
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
        'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER]
      ];
      $sheet->getStyle("B{$row}:{$maxColStr}{$row}")->applyFromArray($styleRowDefault);

      // Perataan tengah untuk Kolom NISN, Status, dan semua kolom Nilai ke kanan
      $sheet->getStyle("C{$row}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
      $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
      if ($maxCol >= 6) {
        $sheet->getStyle("F{$row}:{$maxColStr}{$row}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
      }

      // Jika statusnya DISETUJUI, warnai merah muda lembut & kunci barisnya
      if ($skl && $skl->status === 'disetujui') {
        $sheet->getStyle("B{$row}:{$maxColStr}{$row}")->applyFromArray([
          'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'color' => ['rgb' => 'FFF5F5']], // Soft Red
          'font' => ['color' => ['rgb' => 'C53030']]
        ]);
        $sheet->setCellValue("B{$row}", $siswa->nama_siswa . " (Terkunci)");
      }
      $row++;
    }

    // 5. Freeze Pane (Agar kolom nama siswa tidak ikut tergeser saat scroll ke kanan)
    $sheet->freezePane('F4');

    // 6. Proteksi Lembar Kerja (Password: 123)
    $prot = $sheet->getProtection();
    $prot->setSheet(true);
    $prot->setPassword('123');

    // Buka proteksi khusus untuk area input nilai (Kolom E ke kanan, baris 4 sampai bawah)
    $sheet->getStyle("E4:{$maxColStr}" . ($row - 1))->getProtection()->setLocked(\PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);

    // Kunci mati kembali khusus baris siswa yang sudah berstatus 'disetujui'
    $rowLagi = 4;
    foreach ($siswaList as $anggota) {
      $siswa = $anggota->siswa;
      $skl = $skls->get($siswa->id);
      if ($skl && $skl->status === 'disetujui') {
        $sheet->getStyle("E{$rowLagi}:{$maxColStr}{$rowLagi}")->getProtection()->setLocked(\PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_PROTECTED);
      }
      $rowLagi++;
    }

    // 7. LEBAR KOLOM: profil siswa (B–E) auto-fit; kolom nilai
    // (F ke atas — mapel/komponen) tetap ramping 9 dengan tajuk
    // terbungkus (wrap text pada gaya header di atas), agar
    // belasan kolom mapel tidak melebar mengikuti isinya.
    // Iterasi per indeks ANGKA: range('B', $maxColStr) meledak di
    // PHP 8 begitu kolom melewati Z (huruf kolom menjadi 2 byte,
    // mis. 'AX') — persis yang terjadi pada template mode manual
    // dengan banyak mapel × sub.
    for ($colIdx = 2; $colIdx <= $maxCol; $colIdx++) {
      $columnID = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
      if ($colIdx >= 6) {
        $dimensi = $sheet->getColumnDimension($columnID);
        $dimensi->setAutoSize(false);
        $dimensi->setWidth(9);
      } else {
        $sheet->getColumnDimension($columnID)->setAutoSize(true);
      }
    }
  }

  // =========================================================================
  // EKSEKUSI IMPORT
  // =========================================================================
  public function importNilai(Request $request)
  {
    $this->abortJikaTerkunci($this->getSekolahId(), (int) Semester::smtIdKelulusan());

    $request->validate([
      'file_excel' => 'required|file|mimes:xlsx,xls|max:10240',
    ]);

    $sekolahId  = $this->getSekolahId();
    $semesterId = Semester::smtIdKelulusan();

    $konfigurasi = SklKonfigurasi::untukSekolah($sekolahId, (int) $semesterId);

    if (!$konfigurasi) {
      $pesanError = "Konfigurasi SKL untuk semester ini belum diatur. Silakan atur konfigurasi terlebih dahulu.";
      if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
      return back()->with('error', $pesanError);
    }

    $modeInput   = $konfigurasi->mode_input;

    // Dapatkan Jenjang dan Tingkat Akhir sekolah ini
    $sekolah = \App\Models\Sekolah::findOrFail($sekolahId);
    $jenjang = strtoupper($sekolah->jenjang);
    $tingkatAkhir = $this->getTingkatAkhir($sekolahId);

    // ══════════════════════════════════════════════════════════════════════
    // PENGECEKAN VALIDASI MASTER DATA SEBELUM GENERATE
    // ══════════════════════════════════════════════════════════════════════

    // A. Cek Ketersediaan Mapel Mapping
    $mappings = MapelMapping::berlakuUntuk($sekolahId, $jenjang, (int) $tingkatAkhir, (int) $semesterId)
      ->orderBy('urutan')
      ->get();

    if ($mappings->isEmpty()) {
      $pesanError = "Mata pelajaran untuk jenjang {$jenjang} tingkat {$tingkatAkhir} belum dikonfigurasi.";
      if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
      return back()->with('error', $pesanError);
    }

    // B. Cek Ketersediaan Komponen (Jika mode manual)
    $komponens = collect();
    if ($modeInput === 'manual') {
      $komponens = SklKomponen::untuk((int) $semesterId, $jenjang)
        ->with('komponenSub')
        ->get();

      // B1. Apakah komponen sudah dibuat?
      if ($komponens->isEmpty()) {
        $pesanError = "Komponen nilai SKL (mode manual berbobot) belum dikonfigurasi oleh Admin. Admin mengaturnya di halaman Komponen Nilai SKL (dari Konfigurasi SKL atau daftar SKL), dan total bobotnya harus 100%.";
        if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
        return back()->with('error', $pesanError);
      }

      // B2. Apakah total bobot komponen genap 100%?
      $totalBobot = $komponens->sum('bobot');
      if ($totalBobot != 100) {
        $pesanError = "Total bobot komponen SKL saat ini adalah {$totalBobot}%. Bobot harus genap 100% agar sistem dapat membuat data SKL.";
        if ($request->expectsJson()) return response()->json(['message' => $pesanError], 422);
        return back()->with('error', $pesanError);
      }
    }

    try {
      // Guru wali kelas hanya boleh mengimpor nilai siswa
      // rombelnya; baris siswa lain dilewati & dihitung import
      $siswaIdsDiizinkan = null;
      if (Auth::user()->hasRole('Guru') && !Auth::user()->hasRole('Operator Sekolah')) {
        $siswaIdsDiizinkan = $this->siswaIdsWaliKelas($sekolahId, (int) $semesterId);
      }

      $import = new SklImport($sekolahId, $semesterId, $konfigurasi->mode_input, $mappings, $komponens, $siswaIdsDiizinkan);
      Excel::import($import, $request->file('file_excel'));

      return response()->json([
        'status'     => 'success',
        'message'    => "Import selesai. {$import->berhasil} siswa diperbarui/dibuat. {$import->dilewati} siswa dilewati (sudah disetujui atau di luar rombel Anda).",
        'berhasil'   => $import->berhasil,
        'dilewati'   => $import->dilewati,
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'status'  => 'error',
        'message' => 'Terjadi kesalahan saat memproses file: ' . $e->getMessage()
      ], 500);
    }
  }

  // 1. Preview PDF langsung di Browser (Termasuk QR Code)
  // ── Template Cetak ──────────────────────────────────────────────────
  // SKL kini punya tabel template seperti SKHU (tabel_skl_template).
  // Selama belum ada pendaftaran aktif untuk jenjang + semester
  // dokumen, cetakan memakai file bawaan 'skl-2425-sd'.

  private function viewTemplateSkl(Skl $skl): string
  {
    $jenjang  = strtoupper($skl->sekolah->jenjang ?? '');
    $template = SklTemplate::aktifUntuk($jenjang, (string) $skl->semester_id);

    return $template?->view_name ?? 'templates.skl-template.skl-2425-sd';
  }

  private function daftarFileTemplateSkl(): array
  {
    $base = resource_path('views/templates/skl-template');
    if (!is_dir($base)) {
      return [];
    }

    $files = [];
    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
    foreach ($it as $file) {
      if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
        $files[] = substr($rel, 0, -strlen('.blade.php'));
      }
    }
    sort($files);

    return $files;
  }

  public function templateIndex()
  {
    $templates = SklTemplate::with(['semester', 'kurikulum'])
      ->orderBy('jenjang')
      ->orderByDesc('semester_id')
      ->get();

    $semesters  = Semester::orderByDesc('kode_semester')->get();
    $kurikulums = \App\Models\Kurikulum::orderBy('nama')->get();
    $fileList   = $this->daftarFileTemplateSkl();

    return view('content.skl.template', compact(
      'templates', 'semesters', 'kurikulums', 'fileList'
    ));
  }

  public function templateStore(Request $request)
  {
    $data = $request->validate([
      'jenjang'      => 'required|in:SD,SMP,SMA,SMK',
      'semester_id'  => 'required|exists:tabel_semester,id',
      'kurikulum_id' => 'required|exists:tabel_kurikulum,id',
      'nama_file'    => 'required|string|max:255',
      'keterangan'   => 'nullable|string|max:255',
      'is_active'    => 'nullable|boolean',
    ]);

    if (!in_array($data['nama_file'], $this->daftarFileTemplateSkl(), true)) {
      return back()->withInput()
        ->with('error', 'File template tidak ditemukan di folder templates/skl-template.');
    }

    $duplikat = SklTemplate::where('jenjang', $data['jenjang'])
      ->where('semester_id', $data['semester_id'])
      ->exists();
    if ($duplikat) {
      return back()->withInput()
        ->with('error', "Template untuk jenjang {$data['jenjang']} pada semester itu sudah terdaftar. Edit entri yang ada.");
    }

    SklTemplate::create([
      'jenjang'      => $data['jenjang'],
      'semester_id'  => $data['semester_id'],
      'kurikulum_id' => $data['kurikulum_id'],
      'nama_file'    => $data['nama_file'],
      'keterangan'   => $data['keterangan'] ?? null,
      'is_active'    => $request->boolean('is_active'),
    ]);

    return back()->with('success', 'Template SKL berhasil didaftarkan.');
  }

  public function templateUpdate(Request $request, int $id)
  {
    $template = SklTemplate::findOrFail($id);

    $data = $request->validate([
      'jenjang'      => 'required|in:SD,SMP,SMA,SMK',
      'semester_id'  => 'required|exists:tabel_semester,id',
      'kurikulum_id' => 'required|exists:tabel_kurikulum,id',
      'nama_file'    => 'required|string|max:255',
      'keterangan'   => 'nullable|string|max:255',
      'is_active'    => 'nullable|boolean',
    ]);

    if (!in_array($data['nama_file'], $this->daftarFileTemplateSkl(), true)) {
      return back()->withInput()
        ->with('error', 'File template tidak ditemukan di folder templates/skl-template.');
    }

    $duplikat = SklTemplate::where('jenjang', $data['jenjang'])
      ->where('semester_id', $data['semester_id'])
      ->where('id', '!=', $id)
      ->exists();
    if ($duplikat) {
      return back()->withInput()
        ->with('error', "Template untuk jenjang {$data['jenjang']} pada semester itu sudah terdaftar.");
    }

    $template->update([
      'jenjang'      => $data['jenjang'],
      'semester_id'  => $data['semester_id'],
      'kurikulum_id' => $data['kurikulum_id'],
      'nama_file'    => $data['nama_file'],
      'keterangan'   => $data['keterangan'] ?? null,
      'is_active'    => $request->boolean('is_active'),
    ]);

    return back()->with('success', 'Template SKL berhasil diperbarui.');
  }

  public function templateDestroy(int $id)
  {
    SklTemplate::findOrFail($id)->delete();

    return back()->with('success', 'Pendaftaran template dihapus. File Blade-nya tidak ikut terhapus.');
  }

  public function previewPdf(int $sklId)
  {
    $user    = Auth::user();
    $sekolah = Sekolah::findOrFail($this->getSekolahId());

    $skl = Skl::with([
      'siswa',
      'sekolah.detailPerSemester.village'
    ])
      ->where('sekolah_id', $sekolah->id)
      ->findOrFail($sklId);

    $this->abortUnlessWaliKelasSkl($skl);

    // Generate URL untuk QR Code Validator
    // QR menuju halaman cek kelulusan; pembuka memasukkan NISN +
    // tanggal lahir sendiri (tidak ada data terbuka hanya dari QR).
    $urlCekSkl = route('validasi-kelulusan.index');

    $options = new QROptions([
      'version'          => 5,
      'outputType'       => 'svg',
      'eccLevel'         => 1,
      'scale'            => 10,
      'imageBase64'      => true,
      'drawLightModules' => true,
      'svgConnectPaths'  => true,
    ]);

    $qrCodeBase64 = (new QRCode($options))->render($urlCekSkl);

    $html = view($this->viewTemplateSkl($skl), [
      'skl'   => $skl,
      'qrCode' => $qrCodeBase64,
      'watermark' => $skl->status !== 'disetujui' ? 'DRAFT' : null,
    ])->render();

    $pdf = Pdf::loadHTML($html)
      ->setPaper('a4', 'portrait')
      ->setOptions([
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled'      => true,
        'defaultFont'          => 'serif',
        'dpi'                  => 150,
      ]);

    $namaSiswa = str_replace(' ', '_', strtoupper($skl->siswa->nama_siswa));
    $namaFile  = "PREVIEW_SKL_{$namaSiswa}.pdf";

    return $pdf->stream($namaFile, ['attachment' => false]);
  }

  // 2. Download Langsung PDF Tunggal per Siswa
  public function generatePdf(int $sklId)
  {
    $user    = Auth::user();
    $sekolah = Sekolah::findOrFail($this->getSekolahId());

    $skl = Skl::with([
      'siswa',
      'sekolah.detailPerSemester.village'
    ])
      ->where('sekolah_id', $sekolah->id)
      ->findOrFail($sklId);

    $this->abortUnlessWaliKelasSkl($skl);

    // Tetap buat QR Code agar hasil download resmi memiliki QR Code
    $urlCekSkl = route('validasi-kelulusan.index');
    $options   = new QROptions(['version' => 5, 'outputType' => 'svg', 'eccLevel' => 1, 'scale' => 10, 'imageBase64' => true]);
    $qrCodeBase64 = (new QRCode($options))->render($urlCekSkl);

    $html = view($this->viewTemplateSkl($skl), [
      'skl'    => $skl,
      'qrCode' => $qrCodeBase64,
      'watermark' => $skl->status !== 'disetujui' ? 'DRAFT' : null,
    ])->render();

    $pdf = Pdf::loadHTML($html)
      ->setPaper('a4', 'portrait')
      ->setOptions([
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled'      => true,
        'defaultFont'          => 'serif',
        'dpi'                  => 150,
      ]);

    $namaSiswa = str_replace(' ', '_', strtoupper($skl->siswa->nama_siswa));
    $namaFile  = "SKL_{$namaSiswa}_{$skl->tahun_pelajaran}.pdf";

    return $pdf->download($namaFile);
  }

  // 3. Download Masal Terpilih via Checkbox menjadi file ZIP
  public function generateBulk(Request $request)
  {
    $user     = Auth::user();
    $sekolah  = Sekolah::findOrFail($this->getSekolahId());
    $semester = Semester::findOrFail(Semester::smtIdKelulusan());

    $query = Skl::with([
      'siswa',
      'sekolah.detailPerSemester.village'
    ])
      ->where('semester_id', $semester->id);

    // Cakupan sama dengan aksi massal lain: sekolah konteks, dan
    // untuk Guru hanya siswa rombel yang ia wali kelasi. Tanpa ini
    // Guru bisa mengunduh ZIP berisi SKL seluruh sekolah.
    $this->cakupanMassal($query);

    // Filter berdasarkan checkbox ID jika parameter dikirimkan
    if ($request->filled('ids')) {
      $idsArray = collect(explode(',', (string) $request->ids))
        ->map(fn($id) => (int) trim($id))
        ->filter(fn($id) => $id > 0)
        ->unique()
        ->values()
        ->all();
      $query->whereIn('id', $idsArray);
    }

    $skls = $query->get();

    if ($skls->isEmpty()) {
      return response()->json(['message' => 'Belum ada data SKL yang bisa didownload.'], 404);
    }

    $zipNama = "BULK_SKL_" . date('Ymd_His') . '.zip';
    $zipPath = storage_path("app/temp/{$zipNama}");

    if (!file_exists(storage_path('app/temp'))) {
      mkdir(storage_path('app/temp'), 0755, true);
    }

    $zip = new ZipArchive();
    $zip->open($zipPath, ZipArchive::CREATE | \ZipArchive::OVERWRITE);

    foreach ($skls as $skl) {
      $urlCekSkl = route('validasi-kelulusan.index');
      $options   = new QROptions(['version' => 5, 'outputType' => 'svg', 'eccLevel' => 1, 'scale' => 10, 'imageBase64' => true]);
      $qrCodeBase64 = (new QRCode($options))->render($urlCekSkl);

      $html = view($this->viewTemplateSkl($skl), [
        'skl'    => $skl,
        'qrCode' => $qrCodeBase64,
        'watermark' => $skl->status !== 'disetujui' ? 'DRAFT' : null,
      ])->render();

      $pdf = Pdf::loadHTML($html)
        ->setPaper('a4', 'portrait')
        ->setOptions([
          'isHtml5ParserEnabled' => true,
          'isRemoteEnabled'      => true,
          'defaultFont'          => 'serif',
          'dpi'                  => 150,
        ]);

      $namaSiswa = str_replace(' ', '_', strtoupper($skl->siswa->nama_siswa));
      $zip->addFromString("SKL_{$namaSiswa}.pdf", $pdf->output());
    }

    $zip->close();

    return response()->download($zipPath, $zipNama)->deleteFileAfterSend(true);
  }
}
