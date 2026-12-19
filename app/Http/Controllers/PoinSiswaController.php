<?php

namespace App\Http\Controllers;

use App\Models\PoinCatatan;
use App\Models\PoinJenis;
use App\Models\PoinPengaturan;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Support\KompresGambar;
use App\Support\KopSekolah;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sistem Poin Siswa (keputusan pemilik 2026-12-19).
 *
 * Poin prestasi dan poin pelanggaran dua kantong
 * terpisah, tidak dicampur jadi satu angka. Jenis
 * kejadian dan batas tindak lanjut diatur Admin/
 * Operator per sekolah; semua guru mencatat kejadian;
 * Kepala Sekolah melihat rekap. Catatan menempel ke
 * siswa per semester, nilai poinnya dibekukan saat
 * dicatat, foto bukti opsional maks tersimpan 1 MB.
 *
 * Multi-sekolah ketat: semua query dibatasi sekolah
 * konteks (Admin dari pemilih sekolah, selain itu
 * sekolah PTK pengguna).
 */
class PoinSiswaController extends Controller
{
  /** Foto bukti diterima maks 10 MB, tersimpan maks 1 MB. */
  private const MAKS_TERIMA_FOTO_KB = 10240;
  private const MAKS_SIMPAN_FOTO_KB = 1024;

  /** Contoh awal jenis poin per sekolah, bebas diubah. */
  private const CONTOH_JENIS = [
    ['prestasi', 'Juara lomba tingkat kecamatan', 50],
    ['prestasi', 'Juara lomba tingkat sekolah', 25],
    ['prestasi', 'Hafalan satu juz', 30],
    ['prestasi', 'Petugas upacara', 5],
    ['prestasi', 'Membantu kegiatan sekolah', 5],
    ['pelanggaran', 'Terlambat masuk sekolah', 5],
    ['pelanggaran', 'Atribut tidak lengkap', 5],
    ['pelanggaran', 'Tidak mengerjakan tugas', 5],
    ['pelanggaran', 'Membuang sampah sembarangan', 5],
    ['pelanggaran', 'Merusak fasilitas sekolah', 25],
    ['pelanggaran', 'Berkelahi', 50],
    ['pelanggaran', 'Membawa barang terlarang', 50],
  ];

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

  private function bisaAtur(): bool
  {
    return Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah']);
  }

  private function bisaCatat(): bool
  {
    return Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru']);
  }

  /**
   * Pengaturan sekolah ini; pertama kali dibuat sekalian
   * contoh awal jenis poinnya. Baris pengaturan adalah
   * penandanya, jadi contoh tidak muncul lagi sesudah
   * sekolah menghapus semua jenisnya sendiri.
   */
  private function pengaturanSekolah(int $sekolahId): PoinPengaturan
  {
    $pengaturan = PoinPengaturan::firstOrCreate(
      ['sekolah_id' => $sekolahId],
      ['batas_wali_kelas' => 50, 'batas_guru_bk' => 100, 'batas_orang_tua' => 150]
    );

    if ($pengaturan->wasRecentlyCreated
      && !PoinJenis::where('sekolah_id', $sekolahId)->exists()) {
      foreach (self::CONTOH_JENIS as [$kategori, $nama, $poin]) {
        PoinJenis::create([
          'sekolah_id' => $sekolahId,
          'kategori' => $kategori,
          'nama' => $nama,
          'poin' => $poin,
          'aktif' => true,
        ]);
      }
    }

    return $pengaturan;
  }

  /** Semester terpilih: saringan halaman, lalu sesi, lalu yang aktif. */
  private function semesterTerpilih(Request $request): ?Semester
  {
    if ($request->filled('semester_id')) {
      $semester = Semester::find($request->integer('semester_id'));
      if ($semester) {
        return $semester;
      }
    }

    $semesterId = session('semester_id');
    if ($semesterId) {
      $semester = Semester::find($semesterId);
      if ($semester) {
        return $semester;
      }
    }

    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /** Label semester untuk judul, mis. "Semester Ganjil 2026/2027". */
  private function labelSemester(?Semester $semester): string
  {
    if (!$semester) {
      return '-';
    }

    return 'Semester ' . $semester->semester . ' ' . $semester->tahun_pelajaran;
  }

  /** Semester terkunci tidak boleh ditambah/diubah catatannya. */
  private function semesterTerkunci(Semester $semester): bool
  {
    return !$semester->is_active && !$semester->kunci_dibuka;
  }

  private function pesanTerkunci(Semester $semester): string
  {
    return $this->labelSemester($semester)
      . ' bukan semester aktif, jadi catatannya hanya dapat dilihat. '
      . 'Admin dapat membuka kunci semester ini dari halaman Semester bila memang diperlukan.';
  }

  /**
   * Baris rekap per siswa satu semester: anggota rombel
   * yang siswanya masih aktif, ditambah siswa yang sudah
   * bukan anggota lagi tetapi punya catatan semester itu
   * (riwayatnya tidak hilang dari rekap). Poin prestasi
   * dan pelanggaran dijumlah terpisah.
   *
   * @return array<int, array<string, mixed>>
   */
  private function barisRekap(
    int $sekolahId,
    Semester $semester,
    PoinPengaturan $pengaturan,
    ?int $rombelId = null
  ): array {
    $anggota = RombelAnggota::with(['siswa.registrasiTerbaru', 'rombel'])
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->when($rombelId, fn ($q) => $q->where('rombel_id', $rombelId))
      ->get()
      ->filter(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;

        return $a->siswa !== null && ($status === null || $status === 'aktif');
      });

    $total = PoinCatatan::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->selectRaw('siswa_id, kategori, SUM(poin) as jumlah')
      ->groupBy('siswa_id', 'kategori')
      ->get();

    $poinPerSiswa = [];
    foreach ($total as $t) {
      $poinPerSiswa[(int) $t->siswa_id][$t->kategori] = (int) $t->jumlah;
    }

    $baris = [];
    foreach ($anggota as $a) {
      $baris[(int) $a->siswa_id] = [
        'siswa_id' => (int) $a->siswa_id,
        'nama' => $a->siswa->nama_siswa,
        'nisn' => $a->siswa->nisn,
        'rombel_id' => (int) $a->rombel_id,
        'nama_rombel' => $a->rombel?->nama_rombel ?? '-',
        'anggota_aktif' => true,
      ];
    }

    // Siswa ber-catatan yang sudah bukan anggota aktif:
    // tetap tampil supaya riwayat semester itu terbaca.
    $siswaBerCatatan = array_diff(array_keys($poinPerSiswa), array_keys($baris));
    if ($siswaBerCatatan !== []) {
      $catatanTerakhir = PoinCatatan::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->whereIn('siswa_id', $siswaBerCatatan)
        ->when($rombelId, fn ($q) => $q->where('rombel_id', $rombelId))
        ->orderByDesc('tanggal')
        ->orderByDesc('id')
        ->get()
        ->unique('siswa_id');

      foreach ($catatanTerakhir as $c) {
        $siswa = Siswa::find($c->siswa_id);
        if (!$siswa) {
          continue;
        }
        $baris[(int) $c->siswa_id] = [
          'siswa_id' => (int) $c->siswa_id,
          'nama' => $siswa->nama_siswa,
          'nisn' => $siswa->nisn,
          'rombel_id' => $c->rombel_id ? (int) $c->rombel_id : null,
          'nama_rombel' => $c->nama_rombel ?? '-',
          'anggota_aktif' => false,
        ];
      }
    }

    foreach ($baris as $siswaId => $b) {
      $prestasi = $poinPerSiswa[$siswaId]['prestasi'] ?? 0;
      $pelanggaran = $poinPerSiswa[$siswaId]['pelanggaran'] ?? 0;
      $baris[$siswaId]['poin_prestasi'] = $prestasi;
      $baris[$siswaId]['poin_pelanggaran'] = $pelanggaran;
      $baris[$siswaId]['tindak_lanjut'] = $pengaturan->tindakLanjut($pelanggaran);
    }

    $baris = array_values($baris);
    usort($baris, function ($a, $b) {
      $rombel = strnatcasecmp((string) $a['nama_rombel'], (string) $b['nama_rombel']);
      if ($rombel !== 0) {
        return $rombel;
      }

      return strcasecmp((string) $a['nama'], (string) $b['nama']);
    });

    return $baris;
  }

  /** Halaman rekap poin per siswa/rombel satu semester. */
  public function index(Request $request)
  {
    $sekolahId = $this->sekolahKonteksId();
    $semester = $this->semesterTerpilih($request);

    $daftarSemester = Semester::orderByDesc('tahun_pelajaran')
      ->orderByDesc('id')
      ->get();

    if (!$sekolahId || !$semester) {
      return view('content.poin-siswa.index', [
        'sekolah' => null,
        'semester' => $semester,
        'daftarSemester' => $daftarSemester,
        'daftarRombel' => collect(),
        'rombelId' => null,
        'baris' => [],
        'daftarSiswaCatat' => [],
        'jenisAktif' => collect(),
        'pengaturan' => null,
        'bisaCatat' => $this->bisaCatat(),
        'bisaAtur' => $this->bisaAtur(),
        'terkunci' => $semester ? $this->semesterTerkunci($semester) : false,
        'labelSemester' => $this->labelSemester($semester),
      ]);
    }

    $pengaturan = $this->pengaturanSekolah($sekolahId);

    $daftarRombel = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->orderBy('tingkat')
      ->orderBy('nama_rombel')
      ->get();

    $rombelId = $request->filled('rombel_id')
      && $daftarRombel->contains('id', $request->integer('rombel_id'))
      ? $request->integer('rombel_id')
      : null;

    $baris = $this->barisRekap($sekolahId, $semester, $pengaturan, $rombelId);

    return view('content.poin-siswa.index', [
      'sekolah' => Sekolah::with('detailTerbaru')->find($sekolahId),
      'semester' => $semester,
      'daftarSemester' => $daftarSemester,
      'daftarRombel' => $daftarRombel,
      'rombelId' => $rombelId,
      'baris' => $baris,
      // Pilihan siswa di modal catat tidak ikut saringan
      // rombel: guru boleh mencatat siswa rombel lain.
      'daftarSiswaCatat' => $rombelId
        ? $this->barisRekap($sekolahId, $semester, $pengaturan)
        : $baris,
      'jenisAktif' => PoinJenis::where('sekolah_id', $sekolahId)
        ->where('aktif', true)
        ->orderBy('kategori')
        ->orderBy('nama')
        ->get(),
      'pengaturan' => $pengaturan,
      'bisaCatat' => $this->bisaCatat(),
      'bisaAtur' => $this->bisaAtur(),
      'terkunci' => $this->semesterTerkunci($semester),
      'labelSemester' => $this->labelSemester($semester),
    ]);
  }

  /** Riwayat catatan satu siswa satu semester (JSON untuk modal). */
  public function riwayat(Request $request, int $siswaId)
  {
    $sekolahId = $this->sekolahKonteksId();
    $semester = $this->semesterTerpilih($request);
    abort_unless($sekolahId && $semester, 404);

    $siswa = Siswa::find($siswaId);
    abort_unless($siswa, 404);

    $catatan = PoinCatatan::with('pencatat')
      ->where('sekolah_id', $sekolahId)
      ->where('siswa_id', $siswaId)
      ->where('semester_id', $semester->id)
      ->orderByDesc('tanggal')
      ->orderByDesc('id')
      ->get();

    // Siswa sekolah lain tidak punya catatan di sini dan
    // bukan anggota rombel sekolah ini: jangan bocorkan.
    $anggota = RombelAnggota::where('sekolah_id', $sekolahId)
      ->where('siswa_id', $siswaId)
      ->where('semester_id', $semester->id)
      ->exists();
    abort_unless($anggota || $catatan->isNotEmpty(), 404);

    return response()->json([
      'siswa' => [
        'id' => $siswa->id,
        'nama' => $siswa->nama_siswa,
        'nisn' => $siswa->nisn,
      ],
      'label_semester' => $this->labelSemester($semester),
      'poin_prestasi' => (int) $catatan->where('kategori', 'prestasi')->sum('poin'),
      'poin_pelanggaran' => (int) $catatan->where('kategori', 'pelanggaran')->sum('poin'),
      'terkunci' => $this->semesterTerkunci($semester),
      'anggota_aktif' => $this->anggotaAktifSiswa($sekolahId, $siswaId, $semester->id) !== null,
      'catatan' => $catatan->map(fn ($c) => $this->catatanJson($c))->values(),
    ]);
  }

  /** Bentuk JSON satu catatan, termasuk hak ubah pengguna ini. */
  private function catatanJson(PoinCatatan $c): array
  {
    return [
      'id' => $c->id,
      'siswa_id' => (int) $c->siswa_id,
      'jenis_id' => $c->jenis_id ? (int) $c->jenis_id : null,
      'kategori' => $c->kategori,
      'nama_kejadian' => $c->nama_kejadian,
      'poin' => (int) $c->poin,
      'tanggal' => $c->tanggal?->format('Y-m-d'),
      'tanggal_label' => $c->tanggal
        ? Carbon::parse($c->tanggal)->locale('id')->translatedFormat('d M Y')
        : '-',
      'keterangan' => $c->keterangan,
      'nama_rombel' => $c->nama_rombel,
      'pencatat' => $c->pencatat?->name ?? '-',
      'ada_bukti' => !empty($c->bukti_path),
      'bukti_nama' => $c->bukti_nama,
      'bukti_url' => $c->bukti_path
        ? route('poin-siswa.bukti', $c->id)
        : null,
      'boleh_ubah' => $this->bolehUbahCatatan($c),
    ];
  }

  /** Catatan diubah/dihapus pencatatnya dan Admin/Operator. */
  private function bolehUbahCatatan(PoinCatatan $c): bool
  {
    if (!$this->bisaCatat()) {
      return false;
    }

    return $this->bisaAtur() || (int) $c->dicatat_oleh === (int) Auth::id();
  }

  /** Anggota rombel aktif siswa ini pada semester itu, bila ada. */
  private function anggotaAktifSiswa(int $sekolahId, int $siswaId, int $semesterId): ?RombelAnggota
  {
    $anggota = RombelAnggota::with(['siswa.registrasiTerbaru', 'rombel'])
      ->where('sekolah_id', $sekolahId)
      ->where('siswa_id', $siswaId)
      ->where('semester_id', $semesterId)
      ->first();

    if (!$anggota || !$anggota->siswa) {
      return null;
    }

    $status = $anggota->siswa->registrasiTerbaru?->status;
    if ($status !== null && $status !== 'aktif') {
      return null;
    }

    return $anggota;
  }

  /**
   * Periksa dan siapkan foto bukti: diterima maks 10 MB,
   * dikecilkan (JavaScript dulu, server pengaman) sampai
   * tersimpan maks 1 MB. Mengembalikan [isi, ekstensi]
   * atau pesan penolakan.
   *
   * @return array{0: ?string, 1: ?string, 2: ?string}
   */
  private function siapkanFotoBukti($file): array
  {
    $namaAsli = $file->getClientOriginalName();
    $ukuranAsli = (int) $file->getSize();
    $maksSimpan = self::MAKS_SIMPAN_FOTO_KB * 1024;
    $maksTerima = self::MAKS_TERIMA_FOTO_KB * 1024;

    if ($ukuranAsli > $maksTerima) {
      return [null, null, '"' . $namaAsli . '" terlalu besar. Foto paling besar 10 MB. '
        . 'Kecilkan dulu berkasnya, lalu unggah lagi.'];
    }

    $hasil = null;
    foreach ([[1600, 82], [1280, 75], [1024, 70]] as [$maksSisi, $kualitas]) {
      $coba = KompresGambar::kompresBerkas($file->getRealPath(), $maksSisi, $kualitas);
      if ($coba === null) {
        break;
      }
      if (strlen($coba[0]) <= $maksSimpan) {
        $hasil = $coba;
        break;
      }
    }

    if ($hasil !== null && !($ukuranAsli <= $maksSimpan && strlen($hasil[0]) >= $ukuranAsli)) {
      return [$hasil[0], $hasil[1], null];
    }

    if ($ukuranAsli > $maksSimpan) {
      return [null, null, '"' . $namaAsli . '" tidak bisa dikecilkan sampai 1 MB. '
        . 'Kecilkan dulu berkasnya, lalu unggah lagi.'];
    }

    // Sudah maks 1 MB dan hasil kompres tidak lebih
    // kecil: simpan apa adanya.
    $isi = file_get_contents($file->getRealPath());
    if ($isi === false) {
      return [null, null, '"' . $namaAsli . '" tidak terbaca. Unggah lagi berkasnya.'];
    }

    return [$isi, strtolower($file->getClientOriginalExtension()) ?: 'jpg', null];
  }

  /** Simpan foto bukti ke disk privat, kembalikan path-nya. */
  private function simpanFotoBukti(int $sekolahId, string $isi, string $ekstensi): string
  {
    $path = 'bukti-poin/' . $sekolahId . '/' . Str::uuid()->toString() . '.' . $ekstensi;
    Storage::disk('local')->put($path, $isi);

    return $path;
  }

  /** Validasi isian catatan bersama untuk simpan dan ubah. */
  private function validasiCatatan(Request $request): array
  {
    return $request->validate([
      'siswa_id' => ['required', 'integer'],
      'semester_id' => ['required', 'integer'],
      'jenis_id' => ['required', 'integer'],
      'tanggal' => ['required', 'date', 'before_or_equal:today'],
      'keterangan' => ['nullable', 'string', 'max:1000'],
      'bukti' => ['nullable', 'file', 'mimes:jpg,jpeg,png'],
      'hapus_bukti' => ['nullable', 'boolean'],
    ], [
      'siswa_id.required' => 'Pilih dulu siswanya.',
      'jenis_id.required' => 'Pilih dulu jenis prestasi atau pelanggarannya.',
      'tanggal.required' => 'Tanggal kejadian wajib diisi.',
      'tanggal.before_or_equal' => 'Tanggal kejadian tidak boleh sesudah hari ini.',
      'bukti.mimes' => 'Bukti harus foto JPG atau PNG.',
    ]);
  }

  /** Catat kejadian prestasi/pelanggaran baru. */
  public function catatanSimpan(Request $request)
  {
    if (!$this->bisaCatat()) {
      return response()->json(['message' => 'Anda tidak berhak mencatat poin siswa.'], 403);
    }

    $sekolahId = $this->sekolahKonteksId();
    if (!$sekolahId) {
      return response()->json(['message' => 'Sekolah konteks belum dipilih.'], 422);
    }

    $data = $this->validasiCatatan($request);

    $semester = Semester::find($data['semester_id']);
    if (!$semester) {
      return response()->json(['message' => 'Semester tidak ditemukan.'], 422);
    }
    if ($this->semesterTerkunci($semester)) {
      return response()->json(['message' => $this->pesanTerkunci($semester)], 422);
    }

    $jenis = PoinJenis::where('sekolah_id', $sekolahId)
      ->where('aktif', true)
      ->find($data['jenis_id']);
    if (!$jenis) {
      return response()->json(['message' => 'Jenis poin tidak ditemukan atau sudah nonaktif di sekolah ini.'], 422);
    }

    $anggota = $this->anggotaAktifSiswa($sekolahId, (int) $data['siswa_id'], $semester->id);
    if (!$anggota) {
      return response()->json([
        'message' => 'Siswa itu bukan anggota rombel aktif sekolah ini pada '
          . $this->labelSemester($semester) . '.',
      ], 422);
    }

    $buktiPath = null;
    $buktiNama = null;
    if ($request->hasFile('bukti')) {
      [$isi, $ekstensi, $galat] = $this->siapkanFotoBukti($request->file('bukti'));
      if ($galat) {
        return response()->json(['message' => $galat], 422);
      }
      $buktiPath = $this->simpanFotoBukti($sekolahId, $isi, $ekstensi);
      $buktiNama = $request->file('bukti')->getClientOriginalName();
    }

    $catatan = PoinCatatan::create([
      'sekolah_id' => $sekolahId,
      'siswa_id' => (int) $data['siswa_id'],
      'semester_id' => $semester->id,
      'jenis_id' => $jenis->id,
      // Dibekukan saat dicatat.
      'kategori' => $jenis->kategori,
      'nama_kejadian' => $jenis->nama,
      'poin' => (int) $jenis->poin,
      'tanggal' => $data['tanggal'],
      'keterangan' => $data['keterangan'] ?? null,
      'rombel_id' => $anggota->rombel_id,
      'nama_rombel' => $anggota->rombel?->nama_rombel,
      'bukti_path' => $buktiPath,
      'bukti_nama' => $buktiNama,
      'dicatat_oleh' => Auth::id(),
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Catatan ' . $jenis->kategori . ' tersimpan untuk '
        . $anggota->siswa->nama_siswa . ' (' . $jenis->poin . ' poin).',
      'catatan' => $this->catatanJson($catatan->load('pencatat')),
    ]);
  }

  /** Ubah catatan: hanya pencatatnya dan Admin/Operator. */
  public function catatanUbah(Request $request, int $id)
  {
    $sekolahId = $this->sekolahKonteksId();
    $catatan = $sekolahId
      ? PoinCatatan::where('sekolah_id', $sekolahId)->find($id)
      : null;
    if (!$catatan) {
      return response()->json(['message' => 'Catatan tidak ditemukan di sekolah aktif.'], 404);
    }
    if (!$this->bolehUbahCatatan($catatan)) {
      return response()->json([
        'message' => 'Catatan ini hanya dapat diubah oleh guru yang mencatatnya atau Admin/Operator.',
      ], 403);
    }

    $data = $this->validasiCatatan($request);

    $semester = Semester::find($data['semester_id']);
    if (!$semester || (int) $semester->id !== (int) $catatan->semester_id) {
      return response()->json(['message' => 'Semester catatan tidak dapat dipindah. Hapus lalu catat ulang di semester yang benar.'], 422);
    }
    if ($this->semesterTerkunci($semester)) {
      return response()->json(['message' => $this->pesanTerkunci($semester)], 422);
    }

    $jenis = PoinJenis::where('sekolah_id', $sekolahId)->find($data['jenis_id']);
    if (!$jenis) {
      return response()->json(['message' => 'Jenis poin tidak ditemukan di sekolah ini.'], 422);
    }
    // Jenis yang sudah nonaktif hanya boleh tetap dipakai
    // bila memang jenis catatan ini sebelumnya.
    if (!$jenis->aktif && (int) $jenis->id !== (int) $catatan->jenis_id) {
      return response()->json(['message' => 'Jenis poin itu sudah nonaktif. Pilih jenis yang aktif.'], 422);
    }

    $siswaBerubah = (int) $data['siswa_id'] !== (int) $catatan->siswa_id;
    $anggota = $this->anggotaAktifSiswa($sekolahId, (int) $data['siswa_id'], $semester->id);
    if ($siswaBerubah && !$anggota) {
      return response()->json([
        'message' => 'Siswa tujuan bukan anggota rombel aktif sekolah ini pada '
          . $this->labelSemester($semester) . '.',
      ], 422);
    }

    $buktiPath = $catatan->bukti_path;
    $buktiNama = $catatan->bukti_nama;
    if ($request->hasFile('bukti')) {
      [$isi, $ekstensi, $galat] = $this->siapkanFotoBukti($request->file('bukti'));
      if ($galat) {
        return response()->json(['message' => $galat], 422);
      }
      $pathBaru = $this->simpanFotoBukti($sekolahId, $isi, $ekstensi);
      if ($buktiPath) {
        Storage::disk('local')->delete($buktiPath);
      }
      $buktiPath = $pathBaru;
      $buktiNama = $request->file('bukti')->getClientOriginalName();
    } elseif (!empty($data['hapus_bukti']) && $buktiPath) {
      Storage::disk('local')->delete($buktiPath);
      $buktiPath = null;
      $buktiNama = null;
    }

    $catatan->update([
      'siswa_id' => (int) $data['siswa_id'],
      'jenis_id' => $jenis->id,
      'kategori' => $jenis->kategori,
      'nama_kejadian' => $jenis->nama,
      'poin' => (int) $jenis->poin,
      'tanggal' => $data['tanggal'],
      'keterangan' => $data['keterangan'] ?? null,
      // Rombel mengikuti anggota sekarang bila ada; bila
      // siswa sudah keluar, keterangan rombel lama tetap.
      'rombel_id' => $anggota?->rombel_id ?? $catatan->rombel_id,
      'nama_rombel' => $anggota?->rombel?->nama_rombel ?? $catatan->nama_rombel,
      'bukti_path' => $buktiPath,
      'bukti_nama' => $buktiNama,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Catatan poin diperbarui.',
      'catatan' => $this->catatanJson($catatan->fresh()->load('pencatat')),
    ]);
  }

  /** Hapus catatan beserta foto buktinya. */
  public function catatanHapus(int $id)
  {
    $sekolahId = $this->sekolahKonteksId();
    $catatan = $sekolahId
      ? PoinCatatan::where('sekolah_id', $sekolahId)->find($id)
      : null;
    if (!$catatan) {
      return response()->json(['message' => 'Catatan tidak ditemukan di sekolah aktif.'], 404);
    }
    if (!$this->bolehUbahCatatan($catatan)) {
      return response()->json([
        'message' => 'Catatan ini hanya dapat dihapus oleh guru yang mencatatnya atau Admin/Operator.',
      ], 403);
    }

    $semester = Semester::find($catatan->semester_id);
    if ($semester && $this->semesterTerkunci($semester)) {
      return response()->json(['message' => $this->pesanTerkunci($semester)], 422);
    }

    if ($catatan->bukti_path) {
      Storage::disk('local')->delete($catatan->bukti_path);
    }
    $catatan->delete();

    return response()->json([
      'success' => true,
      'message' => 'Catatan poin dihapus.',
    ]);
  }

  /** Buka foto bukti catatan di peramban (berlogin, sekolah sama). */
  public function buktiLihat(int $id)
  {
    $sekolahId = $this->sekolahKonteksId();
    $catatan = $sekolahId
      ? PoinCatatan::where('sekolah_id', $sekolahId)->find($id)
      : null;

    abort_unless($catatan && $catatan->bukti_path, 404);
    abort_unless(Storage::disk('local')->exists($catatan->bukti_path), 404);

    return Storage::disk('local')->response(
      $catatan->bukti_path,
      $catatan->bukti_nama ?? 'bukti-poin.jpg'
    );
  }

  /** Halaman pengaturan jenis poin dan batas tindak lanjut. */
  public function pengaturan()
  {
    if (!$this->bisaAtur()) {
      abort(403, 'Pengaturan poin siswa hanya untuk Admin dan Operator Sekolah.');
    }

    $sekolahId = $this->sekolahKonteksId();

    return view('content.poin-siswa.pengaturan', [
      'sekolah' => $sekolahId
        ? Sekolah::with('detailTerbaru')->find($sekolahId)
        : null,
      'pengaturan' => $sekolahId ? $this->pengaturanSekolah($sekolahId) : null,
      'daftarJenis' => $sekolahId
        ? PoinJenis::where('sekolah_id', $sekolahId)
          ->orderBy('kategori')
          ->orderBy('nama')
          ->get()
        : collect(),
    ]);
  }

  /** Validasi isian jenis poin. */
  private function validasiJenis(Request $request): array
  {
    return $request->validate([
      'kategori' => ['required', 'in:prestasi,pelanggaran'],
      'nama' => ['required', 'string', 'max:150'],
      'poin' => ['required', 'integer', 'min:1', 'max:10000'],
      'aktif' => ['nullable', 'boolean'],
    ], [
      'kategori.required' => 'Pilih dulu kategorinya, prestasi atau pelanggaran.',
      'nama.required' => 'Nama jenis wajib diisi.',
      'poin.required' => 'Nilai poin wajib diisi.',
      'poin.min' => 'Nilai poin paling kecil 1.',
    ]);
  }

  public function jenisSimpan(Request $request)
  {
    if (!$this->bisaAtur()) {
      return response()->json(['message' => 'Anda tidak berhak mengatur jenis poin.'], 403);
    }

    $sekolahId = $this->sekolahKonteksId();
    if (!$sekolahId) {
      return response()->json(['message' => 'Sekolah konteks belum dipilih.'], 422);
    }
    $this->pengaturanSekolah($sekolahId);

    $data = $this->validasiJenis($request);

    $jenis = PoinJenis::create([
      'sekolah_id' => $sekolahId,
      'kategori' => $data['kategori'],
      'nama' => trim($data['nama']),
      'poin' => (int) $data['poin'],
      'aktif' => (bool) ($data['aktif'] ?? true),
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Jenis poin "' . $jenis->nama . '" ditambahkan.',
      'jenis' => $jenis,
    ]);
  }

  public function jenisUbah(Request $request, int $id)
  {
    if (!$this->bisaAtur()) {
      return response()->json(['message' => 'Anda tidak berhak mengatur jenis poin.'], 403);
    }

    $sekolahId = $this->sekolahKonteksId();
    $jenis = $sekolahId
      ? PoinJenis::where('sekolah_id', $sekolahId)->find($id)
      : null;
    if (!$jenis) {
      return response()->json(['message' => 'Jenis poin tidak ditemukan di sekolah aktif.'], 404);
    }

    $data = $this->validasiJenis($request);

    $jenis->update([
      'kategori' => $data['kategori'],
      'nama' => trim($data['nama']),
      'poin' => (int) $data['poin'],
      'aktif' => (bool) ($data['aktif'] ?? false),
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Jenis poin diperbarui. Catatan lama tidak berubah.',
      'jenis' => $jenis->fresh(),
    ]);
  }

  public function jenisHapus(int $id)
  {
    if (!$this->bisaAtur()) {
      return response()->json(['message' => 'Anda tidak berhak mengatur jenis poin.'], 403);
    }

    $sekolahId = $this->sekolahKonteksId();
    $jenis = $sekolahId
      ? PoinJenis::where('sekolah_id', $sekolahId)->find($id)
      : null;
    if (!$jenis) {
      return response()->json(['message' => 'Jenis poin tidak ditemukan di sekolah aktif.'], 404);
    }

    $dipakai = PoinCatatan::where('jenis_id', $jenis->id)->count();
    $nama = $jenis->nama;
    // Catatan lama tetap utuh: nama dan poinnya sudah
    // dibekukan, jenis_id-nya jadi kosong (nullOnDelete).
    $jenis->delete();

    return response()->json([
      'success' => true,
      'message' => 'Jenis poin "' . $nama . '" dihapus.'
        . ($dipakai > 0
          ? ' ' . $dipakai . ' catatan lama tetap tampil apa adanya.'
          : ''),
    ]);
  }

  /** Simpan batas tindak lanjut pelanggaran. */
  public function batasSimpan(Request $request)
  {
    if (!$this->bisaAtur()) {
      return response()->json(['message' => 'Anda tidak berhak mengatur batas tindak lanjut.'], 403);
    }

    $sekolahId = $this->sekolahKonteksId();
    if (!$sekolahId) {
      return response()->json(['message' => 'Sekolah konteks belum dipilih.'], 422);
    }

    $data = $request->validate([
      'batas_wali_kelas' => ['required', 'integer', 'min:1', 'max:100000'],
      'batas_guru_bk' => ['required', 'integer', 'min:1', 'max:100000'],
      'batas_orang_tua' => ['required', 'integer', 'min:1', 'max:100000'],
    ], [
      'batas_wali_kelas.required' => 'Batas wali kelas wajib diisi.',
      'batas_guru_bk.required' => 'Batas guru BK wajib diisi.',
      'batas_orang_tua.required' => 'Batas orang tua wajib diisi.',
    ]);

    if ((int) $data['batas_wali_kelas'] > (int) $data['batas_guru_bk']
      || (int) $data['batas_guru_bk'] > (int) $data['batas_orang_tua']) {
      return response()->json([
        'message' => 'Batas harus berurutan naik: wali kelas, lalu guru BK, lalu orang tua.',
      ], 422);
    }

    $pengaturan = $this->pengaturanSekolah($sekolahId);
    $pengaturan->update([
      'batas_wali_kelas' => (int) $data['batas_wali_kelas'],
      'batas_guru_bk' => (int) $data['batas_guru_bk'],
      'batas_orang_tua' => (int) $data['batas_orang_tua'],
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Batas tindak lanjut tersimpan.',
    ]);
  }

  /** Cetak PDF riwayat poin satu siswa satu semester. */
  public function cetakSiswa(Request $request, int $siswaId)
  {
    $sekolahId = $this->sekolahKonteksId();
    $semester = $this->semesterTerpilih($request);
    abort_unless($sekolahId && $semester, 404);

    $siswa = Siswa::find($siswaId);
    abort_unless($siswa, 404);

    $catatan = PoinCatatan::with('pencatat')
      ->where('sekolah_id', $sekolahId)
      ->where('siswa_id', $siswaId)
      ->where('semester_id', $semester->id)
      ->orderBy('tanggal')
      ->orderBy('id')
      ->get();

    $anggota = RombelAnggota::with('rombel.ptk')
      ->where('sekolah_id', $sekolahId)
      ->where('siswa_id', $siswaId)
      ->where('semester_id', $semester->id)
      ->first();
    abort_unless($anggota || $catatan->isNotEmpty(), 404);

    $pengaturan = $this->pengaturanSekolah($sekolahId);
    $poinPelanggaran = (int) $catatan->where('kategori', 'pelanggaran')->sum('poin');
    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);

    $pdf = Pdf::loadView('content.poin-siswa.cetak-siswa', [
      'kop' => $sekolah ? KopSekolah::data($sekolah) : [],
      'siswa' => $siswa,
      'namaRombel' => $anggota?->rombel?->nama_rombel
        ?? $catatan->last()?->nama_rombel
        ?? '-',
      'waliKelas' => $anggota?->rombel?->ptk?->nama_ptk,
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

    $namaBerkas = 'poin-' . Str::slug($siswa->nama_siswa) . '.pdf';

    return $pdf->stream($namaBerkas);
  }

  /** Cetak PDF rekap poin satu rombel (atau semua rombel). */
  public function cetakRombel(Request $request)
  {
    $sekolahId = $this->sekolahKonteksId();
    $semester = $this->semesterTerpilih($request);
    abort_unless($sekolahId && $semester, 404);

    $pengaturan = $this->pengaturanSekolah($sekolahId);

    $rombel = null;
    if ($request->filled('rombel_id')) {
      $rombel = Rombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->find($request->integer('rombel_id'));
      abort_unless($rombel, 404);
    }

    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);

    $pdf = Pdf::loadView('content.poin-siswa.cetak-rombel', [
      'kop' => $sekolah ? KopSekolah::data($sekolah) : [],
      'labelSemester' => $this->labelSemester($semester),
      'namaRombel' => $rombel?->nama_rombel ?? 'Semua Rombel',
      'waliKelas' => $rombel?->ptk?->nama_ptk,
      'baris' => $this->barisRekap(
        $sekolahId,
        $semester,
        $pengaturan,
        $rombel?->id
      ),
      'pengaturan' => $pengaturan,
      'kepalaSekolah' => $sekolah?->detailTerbaru?->kepala_sekolah,
      'nipKepala' => $sekolah?->detailTerbaru?->nip,
      'tanggalCetak' => Carbon::now()->locale('id')->translatedFormat('d F Y'),
    ])->setPaper('a4', 'portrait');

    $namaBerkas = 'rekap-poin-' . Str::slug($rombel?->nama_rombel ?? 'semua-rombel') . '.pdf';

    return $pdf->stream($namaBerkas);
  }
}
