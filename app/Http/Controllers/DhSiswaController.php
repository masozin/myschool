<?php

namespace App\Http\Controllers;

use App\Models\KalenderPendidikan;
use App\Models\Pengampu;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\SekolahDetail;
use App\Models\SekolahLogo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DhSiswaController extends Controller
{
  private const NAMA_BULAN = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
  ];

  // Sama seperti WARNA_JENIS_PDF di KalenderPendidikanController — sengaja
  // di-duplikasi (bukan di-share) supaya controller ini berdiri sendiri.
  private const WARNA_JENIS_PDF = [
    'Libur Nasional'          => ['solid' => '#dc3545', 'bg' => '#f8d7da'],
    'Libur Semester'          => ['solid' => '#ffc107', 'bg' => '#fff3cd'],
    'Penilaian'               => ['solid' => '#0dcaf0', 'bg' => '#cff4fc'],
    'Libur Puasa dan Lebaran' => ['solid' => '#6c757d', 'bg' => '#e2e3e5'],
    'Pembagian Rapor'         => ['solid' => '#696cff', 'bg' => '#e7e7fd'],
    'Lainnya'                 => ['solid' => '#212529', 'bg' => '#e9ecef'],
  ];

  private const HARI_1_HURUF = ['M', 'S', 'S', 'R', 'K', 'J', 'S']; // 0=Minggu .. 6=Sabtu

  /**
   * Rombel yang boleh dipilih pengguna pada semester yang
   * sedang dibuka (semester sesi): Admin semua rombel,
   * Operator dan Kepala Sekolah rombel sekolahnya, guru
   * hanya rombel yang diampunya — sebagai wali kelas atau
   * pengampu mata pelajaran — pada semester itu. Semester
   * lain tidak pernah tampil.
   */
  private function rombelBolehDipilih()
  {
    $user = auth()->user();
    $semesterId = session('semester_id');

    $query = Rombel::with('semester')
      ->where('semester_id', $semesterId)
      ->orderBy('tingkat')
      ->orderBy('nama_rombel');

    if (!$user || !$semesterId) {
      return $query->whereRaw('1 = 0');
    }

    if ($user->hasRole('Admin')) {
      return $query;
    }

    if ($user->hasAnyRole(['Operator Sekolah', 'Kepala Sekolah'])) {
      $sekolahId = $user->ptk?->sekolah_id;

      return $sekolahId
        ? $query->where('sekolah_id', $sekolahId)
        : $query->whereRaw('1 = 0');
    }

    $ptkId = $user->ptk?->id;

    if (!$ptkId) {
      return $query->whereRaw('1 = 0');
    }

    $rombelPengampuIds = Pengampu::where('ptk_id', $ptkId)
      ->where('semester_id', $semesterId)
      ->pluck('rombel_id');

    return $query->where(function ($q) use ($ptkId, $rombelPengampuIds) {
      $q->where('ptk_id', $ptkId)
        ->orWhereIn('id', $rombelPengampuIds);
    });
  }

  /**
   * Halaman pilih Kelas + Bulan sebelum download. Kelas
   * pertama langsung terpilih supaya pilihan bulan langsung
   * terisi tanpa klik tambahan.
   */
  public function index()
  {
    $rombelList = $this->rombelBolehDipilih()->get();
    $user = auth()->user();

    $pesanKosong = null;
    if ($rombelList->isEmpty()) {
      $pesanKosong = $user && $user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])
        ? 'Belum ada kelas pada semester aktif ini.'
        : 'Anda tidak mengampu kelas pada semester aktif ini, jadi belum ada lembar daftar hadir yang bisa diunduh. Hubungi Operator Sekolah bila Anda seharusnya menjadi wali kelas atau pengampu pada semester ini.';
    }

    return view('content.dh-siswa.index', [
      'rombelList'       => $rombelList,
      'rombelTerpilihId' => $rombelList->first()?->id,
      'pesanKosong'      => $pesanKosong,
    ]);
  }

  /**
   * GET /dh-siswa/cetak?rombel_id=..&bulan=7&tahun=2025
   * bulan=semua mengunduh lembar semua bulan semester rombel
   * itu dalam satu PDF. Hari libur mingguan diambil dari
   * Profil Sekolah pemilik rombel, sumber yang sama dengan
   * presensi siswa, bukan pilihan saat mengunduh.
   */
  public function cetak(Request $request)
  {
    $request->validate([
      'rombel_id' => ['required', 'exists:tabel_rombel,id'],
      'bulan'     => ['required'],
      'tahun'     => ['nullable', 'integer'],
    ]);

    $semuaBulan = $request->input('bulan') === 'semua';
    if (!$semuaBulan) {
      $request->validate([
        'bulan' => ['integer', 'between:1,12'],
        'tahun' => ['required', 'integer'],
      ]);
    }

    $rombel = Rombel::with(['semester', 'ptk', 'sekolah.detailTerbaru'])
      ->findOrFail($request->rombel_id);

    // Unduhan mengikuti saringan halaman pilihan: hanya
    // rombel semester aktif yang boleh dipilih pengguna.
    abort_unless(
      $this->rombelBolehDipilih()->whereKey($rombel->id)->exists(),
      403,
      'Kelas ini bukan kelas semester aktif yang Anda ampu.'
    );

    // Hari libur mingguan dari Profil Sekolah pemilik rombel,
    // sama seperti presensi siswa: detail sekolah terbaru,
    // bawaan Minggu bila belum diatur.
    $petaNamaHari = [
      'Minggu' => 0, 'Senin' => 1, 'Selasa' => 2, 'Rabu' => 3,
      'Kamis' => 4, 'Jumat' => 5, 'Sabtu' => 6,
    ];
    $namaHariLibur = $rombel->sekolah?->detailTerbaru?->libur_mingguan;
    $liburMingguan = collect(is_array($namaHariLibur) && $namaHariLibur ? $namaHariLibur : ['Minggu'])
      ->map(fn($n) => $petaNamaHari[$n] ?? null)
      ->filter(fn($d) => $d !== null)
      ->unique()
      ->values()
      ->all();

    $sekolahDetail = SekolahDetail::where('sekolah_id', $rombel->sekolah_id)
      ->where('semester_id', $rombel->semester_id)
      ->first();

    $daftarSiswa = RombelAnggota::with('siswa.registrasiTerbaru')
      ->where('rombel_id', $rombel->id)
      ->get()
      ->map(fn($a) => $a->siswa)
      ->filter()
      ->sortBy('nama_siswa')
      ->values();

    $tahunPelajaran = $rombel->semester->tahun_pelajaran ?? null;

    // Agenda yang berlaku untuk sekolah pemilik rombel:
    // umum + khusus sekolah itu.
    $kegiatanData = $tahunPelajaran
      ? KalenderPendidikan::untukSekolah((int) $rombel->sekolah_id)
      ->where('tahun_pelajaran', $tahunPelajaran)
      ->orderBy('tanggal_mulai')
      ->get()
      : collect();

    $daftarBulan = $semuaBulan
      ? $this->daftarBulanSemester($rombel)
      : [['bulan' => (int) $request->bulan, 'tahun' => (int) $request->tahun]];

    abort_if(empty($daftarBulan), 422, 'Bulan semester kelas ini tidak dapat ditentukan.');

    $daftarLembar = collect($daftarBulan)
      ->map(fn($b) => $this->dataLembar($b['bulan'], $b['tahun'], $liburMingguan, $kegiatanData))
      ->all();

    $pdf = Pdf::loadView('content.dh-siswa.cetak', [
      'namaSekolah'    => $sekolahDetail->nama_sekolah ?? '-',
      'tahunPelajaran' => $tahunPelajaran ?? '-',
      'namaRombel'     => $rombel->nama_rombel,
      'daftarLembar'   => $daftarLembar,
      'daftarSiswa'    => $daftarSiswa,
      'warnaJenis'     => self::WARNA_JENIS_PDF,
      'kepalaSekolah'  => $sekolahDetail->kepala_sekolah ?? '-',
      'nipKepsek'      => $sekolahDetail->nip ?? '-',
      'waliKelas'      => $rombel->ptk->nama_ptk ?? '-',
      'nipWaliKelas'   => $rombel->ptk->nip ?? '-',
    ])
      // dompdf 'folio' portrait = 612 x 936pt = 21.6cm x 33cm persis.
      // Landscape membalikkannya jadi 33cm x 21.6cm sesuai permintaan.
      ->setPaper('folio', 'landscape');

    if ($semuaBulan) {
      $semester = strtolower($rombel->semester->semester ?? 'semester');
      $tp = str_replace('/', '-', $tahunPelajaran ?? '');

      return $pdf->download("daftar-hadir-{$rombel->nama_rombel}-semua-bulan-{$semester}-{$tp}.pdf");
    }

    return $pdf->download("daftar-hadir-{$rombel->nama_rombel}-{$request->bulan}-{$request->tahun}.pdf");
  }

  /**
   * GET /dh-siswa/cover?rombel_id=..
   * Cover daftar hadir satu kelas pada semester aktif,
   * mengikuti contoh cover manual: judul, logo kabupaten
   * atau logo sekolah, kelas, wali kelas, NIP, lalu nama
   * sekolah dan wilayahnya dari data.
   */
  public function cover(Request $request)
  {
    $request->validate([
      'rombel_id' => ['required', 'exists:tabel_rombel,id'],
    ]);

    $rombel = Rombel::with(['semester', 'ptk', 'sekolah.detailTerbaru'])
      ->findOrFail($request->rombel_id);

    abort_unless(
      $this->rombelBolehDipilih()->whereKey($rombel->id)->exists(),
      403,
      'Kelas ini bukan kelas semester aktif yang Anda ampu.'
    );

    $detail = SekolahDetail::with(['district', 'regency', 'province'])
      ->where('sekolah_id', $rombel->sekolah_id)
      ->where('semester_id', $rombel->semester_id)
      ->first()
      ?? $rombel->sekolah?->detailTerbaru;

    // Logo kabupaten didahulukan, logo sekolah cadangan,
    // seperti catatan pada contoh cover manual.
    $logo = SekolahLogo::where('sekolah_id', $rombel->sekolah_id)
      ->whereIn('tipe', [SekolahLogo::TIPE_LOGO_KABUPATEN, SekolahLogo::TIPE_LOGO_SEKOLAH])
      ->get()
      ->sortBy(fn($l) => $l->tipe === SekolahLogo::TIPE_LOGO_KABUPATEN ? 0 : 1)
      ->first();

    $logoPath = $logo && is_file($logo->absolute_path) ? $logo->absolute_path : null;
    $logoLebar = 40;
    $logoTinggi = 40;
    if ($logoPath) {
      $ukuran = @getimagesize($logoPath);
      if ($ukuran && $ukuran[0] > 0 && $ukuran[1] > 0) {
        $skala = min(40 / $ukuran[0], 40 / $ukuran[1]);
        $logoLebar = round($ukuran[0] * $skala, 1);
        $logoTinggi = round($ukuran[1] * $skala, 1);
      }
    }

    $pdf = Pdf::loadView('content.dh-siswa.cover', [
      'semester'       => $rombel->semester->semester ?? '-',
      'tahunPelajaran' => $rombel->semester->tahun_pelajaran ?? '-',
      'namaRombel'     => $rombel->nama_rombel,
      // Nama lengkap beserta gelar depan dan belakang.
      'waliKelas'      => $rombel->ptk->nama_lengkap ?? '-',
      'nipWaliKelas'   => $rombel->ptk->nip ?? '-',
      'namaSekolah'    => $detail->nama_sekolah ?? '-',
      'kecamatan'      => $detail?->district?->name,
      'kabupaten'      => $detail?->regency?->name,
      'provinsi'       => $detail?->province?->name,
      'logoPath'       => $logoPath,
      'logoLebar'      => $logoLebar,
      'logoTinggi'     => $logoTinggi,
    ])->setPaper('folio', 'landscape');

    $semester = strtolower($rombel->semester->semester ?? 'semester');
    $tp = str_replace('/', '-', $rombel->semester->tahun_pelajaran ?? '');

    return $pdf->download("cover-daftar-hadir-{$rombel->nama_rombel}-{$semester}-{$tp}.pdf");
  }

  /**
   * Bulan-bulan satu semester rombel: Ganjil Juli-Desember
   * tahun awal, Genap Januari-Juni tahun akhir, sama seperti
   * pilihan bulan di halaman unduh.
   */
  private function daftarBulanSemester(Rombel $rombel): array
  {
    $tahunPelajaran = $rombel->semester->tahun_pelajaran ?? '';
    $bagian = explode('/', $tahunPelajaran);
    if (count($bagian) !== 2 || !is_numeric($bagian[0]) || !is_numeric($bagian[1])) {
      return [];
    }

    $ganjil = strtolower($rombel->semester->semester ?? '') === 'ganjil';
    $bulanList = $ganjil ? [7, 8, 9, 10, 11, 12] : [1, 2, 3, 4, 5, 6];
    $tahun = (int) ($ganjil ? $bagian[0] : $bagian[1]);

    return collect($bulanList)
      ->map(fn($b) => ['bulan' => $b, 'tahun' => $tahun])
      ->all();
  }

  /**
   * Data satu lembar bulan: kolom tanggal berwarna, daftar
   * kegiatan bulan itu, dan tanggal tanda tangan akhir bulan.
   * Prioritas warna kolom: kegiatan kalender pendidikan >
   * libur mingguan Profil Sekolah > default.
   */
  private function dataLembar(int $bulan, int $tahun, array $liburMingguan, $kegiatanData): array
  {
    $awal = Carbon::create($tahun, $bulan, 1);
    $akhir = $awal->copy()->endOfMonth();
    $jumlahHari = $akhir->day;

    // Peta tanggal -> jenis (untuk pewarnaan kolom tanggal)
    $petaJenis = [];
    foreach ($kegiatanData as $k) {
      $mulai = $k->tanggal_mulai->copy();
      $selesai = ($k->tanggal_selesai ?? $k->tanggal_mulai)->copy();
      if ($selesai->lt($awal) || $mulai->gt($akhir)) {
        continue;
      }
      $mulaiClip = $mulai->lt($awal) ? $awal->copy() : $mulai;
      $selesaiClip = $selesai->gt($akhir) ? $akhir->copy() : $selesai;
      for ($d = $mulaiClip->day; $d <= $selesaiClip->day; $d++) {
        $petaJenis[$d] ??= $k->jenis;
      }
    }

    $kolomTanggal = [];
    for ($d = 1; $d <= $jumlahHari; $d++) {
      $tglObj = Carbon::create($tahun, $bulan, $d);
      $dow = $tglObj->dayOfWeek;
      $isLM = in_array($dow, $liburMingguan, true);
      $jenis = $petaJenis[$d] ?? null;

      $warnaBg = null;
      if ($jenis && isset(self::WARNA_JENIS_PDF[$jenis])) {
        $warnaBg = self::WARNA_JENIS_PDF[$jenis]['bg'];
      } elseif ($isLM) {
        $warnaBg = '#f8d7da';
      }

      $kolomTanggal[] = [
        'angka'    => $d,
        'huruf'    => self::HARI_1_HURUF[$dow],
        'warna_bg' => $warnaBg,
      ];
    }

    // Daftar kegiatan bulan ini (tanggal di-clip ke batas bulan) untuk
    // daftar keterangan di bawah tabel.
    $daftarKegiatan = $kegiatanData->map(function ($k) use ($awal, $akhir) {
      $mulai = $k->tanggal_mulai->copy();
      $selesai = ($k->tanggal_selesai ?? $k->tanggal_mulai)->copy();
      if ($selesai->lt($awal) || $mulai->gt($akhir)) {
        return null;
      }
      $mulaiClip = $mulai->lt($awal) ? $awal->copy() : $mulai;
      $selesaiClip = $selesai->gt($akhir) ? $akhir->copy() : $selesai;

      return [
        'label'    => $mulaiClip->day === $selesaiClip->day
          ? (string) $mulaiClip->day
          : "{$mulaiClip->day}-{$selesaiClip->day}",
        'teks'     => $k->kegiatan ?: $k->jenis,
        'jenis'    => $k->jenis,
        'is_libur' => (bool) $k->is_libur,
      ];
    })->filter()->sortBy(fn($k) => (int) $k['label'])->values();

    return [
      'namaBulan'         => self::NAMA_BULAN[$bulan],
      'tahun'             => $tahun,
      'kolomTanggal'      => $kolomTanggal,
      'lebarKolomTanggal' => round(50 / max(count($kolomTanggal), 1), 3),
      'daftarKegiatan'    => $daftarKegiatan,
      'tanggalTtd'        => $akhir->day . ' ' . self::NAMA_BULAN[$bulan] . ' ' . $tahun,
    ];
  }
}
