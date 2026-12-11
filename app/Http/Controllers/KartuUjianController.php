<?php

namespace App\Http\Controllers;

use App\Exports\KartuUjianExport;
use App\Models\Rombel;
use App\Models\Sekolah;
use App\Models\SekolahLogo;
use App\Models\Semester;
use App\Models\Siswa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Kartu Peserta Ujian: generator kartu peserta untuk penilaian /
 * ujian sekolah. Kepala kartu = judul, nama sekolah, dan tahun
 * pelajaran, diapit logo kiri/kanan pilihan pengguna (pemda /
 * sekolah / Tut Wuri Handayani). Field kartu tetap — nomor,
 * rombel, TTL, NIS/NISN — dengan urutan yang bisa disusun
 * pengguna. Pengaturan diisi per cetakan lewat formulir, tidak
 * disimpan di basis data — halaman menyimpan isi terakhirnya
 * di localStorage browser per sekolah. Pola nomor memakai
 * token {no}, {no:3}, {no:3:1}
 * (angka terakhir = nomor mulai), dan {t} / {t:2} untuk tingkat;
 * penomoran bisa berurutan per tingkat atau menyeluruh, dengan
 * urutan di dalam kelas menurut nama atau NIS. Nomor peserta
 * dihitung dari kedudukan siswa di antara SELURUH siswa aktif
 * sekolah (populasi), bukan hanya yang ikut dicetak — mencetak
 * satu rombel saja tetap memakai nomor lanjutannya.
 */
class KartuUjianController extends Controller
{
  protected array $bulanIndo = [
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

  /**
   * Sekolah konteks pengguna — pola yang sama dengan SKHU/SKL dan
   * Kartu Pelajar. Null hanya untuk Admin yang belum memilih di
   * antara beberapa sekolah; peran lain tanpa tautan sekolah 403.
   */
  private function sekolahKonteksIdNullable(): ?int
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
    abort_if(!$sekolahId, 403, 'Akun Anda belum terhubung ke sekolah.');

    return (int) $sekolahId;
  }

  public function index()
  {
    $sekolahId = $this->sekolahKonteksIdNullable();

    $rombels = $sekolahId
      ? Rombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', session('semester_id'))
        ->orderBy('nama_rombel')
        ->get()
      : collect();

    $daftarSekolah = Auth::user()->hasRole('Admin')
      ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
      : collect();

    // Nilai bawaan formulir dari data sekolah konteks: penanda
    // tangan = kepala sekolah, NIP-nya, tempat titimangsa =
    // kecamatan sekolah, tahun pelajaran dari semester sesi.
    // Semua masih bisa diubah di formulir.
    $detail = $sekolahId ? Sekolah::find($sekolahId)?->detailTerbaru : null;
    $bawaan = [
      'penanda_tangan'    => $detail->kepala_sekolah ?? '',
      'nip_penanda'       => $detail->nip ?? '',
      'titimangsa_tempat' => '',
      'titimangsa_tanggal' => now()->format('Y-m-d'),
      'tahun_pelajaran'   => Semester::find(session('semester_id'))?->tahun_pelajaran ?? '',
    ];

    if ($detail) {
      $detail->loadMissing('district');
      if ($detail->district?->name) {
        $bawaan['titimangsa_tempat'] = ucwords(strtolower($detail->district->name));
      }
    }

    return view('content.kartu-ujian.index', compact('rombels', 'sekolahId', 'daftarSekolah', 'bawaan'));
  }

  public function data(Request $request)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();

    if (!$sekolahId) {
      return response()->json([]);
    }

    $query = Siswa::query()
      ->whereHas('registrasiTerbaru', fn($q) => $q->where('status', 'aktif')->where('sekolah_id', $sekolahId));

    if ($request->filled('rombel_id')) {
      $rombelValid = Rombel::where('id', $request->rombel_id)
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', session('semester_id'))
        ->exists();

      if (!$rombelValid) {
        return response()->json([]);
      }

      $query->whereHas('rombels', fn($q) => $q->where('tabel_rombel_anggota.rombel_id', $request->rombel_id));
    }
    if ($request->filled('search')) {
      $search = $request->search;
      $query->where(fn($q) => $q->where('nama_siswa', 'like', "%{$search}%")
        ->orWhere('nisn', 'like', "%{$search}%"));
    }

    return response()->json(
      $query->orderBy('nama_siswa')->get(['id', 'nama_siswa', 'nisn', 'jenis_kelamin', 'photo'])
    );
  }

  public function cetak(Request $request)
  {
    $data = $request->validate([
      'siswa_ids'          => 'required|array|min:1',
      'siswa_ids.*'        => 'exists:tabel_siswa,id',
      'judul'              => 'required|string|max:45',
      'tahun_pelajaran'    => 'required|string|max:20',
      'pola_nomor'         => 'required|string|max:60',
      'penomoran'          => 'required|in:per_tingkat,semua',
      'kertas'             => 'required|in:a4,f4',
      'urutan_kelas'       => 'required|in:nama,nis',
      'logo_kiri'          => 'required|in:pemda,sekolah,twh,kosong',
      'logo_kanan'         => 'required|in:pemda,sekolah,twh,kosong',
      'urutan_nomor'       => 'nullable|integer|between:1,4',
      'urutan_rombel'      => 'nullable|integer|between:1,4',
      'urutan_ttl'         => 'nullable|integer|between:1,4',
      'urutan_nis_nisn'    => 'nullable|integer|between:1,4',
      'titimangsa_tempat'  => 'required|string|max:100',
      'titimangsa_tanggal' => 'required|date',
      'penanda_tangan'     => 'required|string|max:100',
      'nip_penanda'        => 'nullable|string|max:30',
    ]);

    if (!preg_match('/\{no(?:[:;]\d+){0,2}\}/', $data['pola_nomor'])) {
      return back()->withInput()
        ->with('error', 'Pola nomor peserta harus mengandung token nomor, contoh {no:3}.');
    }

    $sekolahId = $this->sekolahKonteksIdNullable();

    if (!$sekolahId) {
      return back()->withInput()
        ->with('error', 'Pilih sekolah dulu lewat pemilih konteks sekolah di halaman Kartu Ujian.');
    }

    $semesterId = (int) session('semester_id');

    $siswaList = Siswa::with([
      'rombels' => fn($q) => $q->orderByDesc('tabel_rombel_anggota.id'),
      'registrasiTerbaru',
    ])
      ->whereIn('id', $data['siswa_ids'])
      ->whereHas('registrasiTerbaru', fn($q) => $q->where('sekolah_id', $sekolahId))
      ->get();

    if ($siswaList->isEmpty()) {
      return back()->withInput()
        ->with('error', 'Tidak ada siswa terpilih yang termasuk sekolah konteks Anda.');
    }

    $siswaList = $this->siapkanDaftarBernomor($data, $sekolahId, $semesterId, $siswaList);
    foreach ($siswaList as $siswa) {
      $siswa->nilai_field = [
        'nomor'    => $siswa->nomor_peserta,
        'rombel'   => $siswa->kelas_label,
        'ttl'      => $siswa->ttl_label,
        'nis_nisn' => $siswa->nis_nisn_label,
      ];
    }

    $sekolah = Sekolah::find($sekolahId);
    $detail = $sekolah?->detailTerbaru;

    $sekolahGlobal = [
      'nama_sekolah' => $detail->nama_sekolah ?? '-',
      'npsn'         => $sekolah?->npsn ?? '-',
    ];

    $logos = SekolahLogo::where('sekolah_id', $sekolahId)
      ->whereIn('tipe', [
        SekolahLogo::TIPE_LOGO_KABUPATEN,
        SekolahLogo::TIPE_LOGO_SEKOLAH,
        SekolahLogo::TIPE_TTD_KS,
        SekolahLogo::TIPE_STEMPEL,
      ])
      ->get()->keyBy('tipe');

    $ambilPath = function (string $tipe) use ($logos) {
      $logo = $logos->get($tipe);
      return $logo && file_exists($logo->absolute_path) ? $logo->absolute_path : null;
    };

    // Logo pengapit kepala kartu: pemda / sekolah dari tabel logo,
    // twh (Tut Wuri Handayani) dari berkas aset yang ditaruh manual
    // di public/assets/img/logo-twh.png.
    $ambilLogo = function (string $pilihan) use ($ambilPath) {
      return match ($pilihan) {
        'pemda'   => $ambilPath(SekolahLogo::TIPE_LOGO_KABUPATEN),
        'sekolah' => $ambilPath(SekolahLogo::TIPE_LOGO_SEKOLAH),
        'twh'     => file_exists(public_path('assets/img/logo-twh.png'))
          ? public_path('assets/img/logo-twh.png')
          : null,
        default   => null,
      };
    };

    $pengaturan = [
      'kertas'          => $data['kertas'],
      'judul'           => $data['judul'],
      'tahun_pelajaran' => $data['tahun_pelajaran'],
      'pakai_foto'      => $request->boolean('pakai_foto'),
      'pakai_ttd'       => $request->boolean('pakai_ttd'),
      'pakai_stempel'   => $request->boolean('pakai_stempel'),
      'titimangsa'      => $data['titimangsa_tempat'] . ', ' . $this->labelTanggal($data['titimangsa_tanggal']),
      'penanda_tangan'  => $data['penanda_tangan'],
      'nip_penanda'     => $data['nip_penanda'] ?? '',
      'logoKiriPath'    => $ambilLogo($data['logo_kiri']),
      'logoKananPath'   => $ambilLogo($data['logo_kanan']),
      'ttdPath'         => $ambilPath(SekolahLogo::TIPE_TTD_KS),
      'stempelPath'     => $ambilPath(SekolahLogo::TIPE_STEMPEL),
      'urutan_field'    => $this->urutanField($data),
      'label_field'     => [
        'nomor'    => 'Nomor',
        'rombel'   => 'Rombel',
        'ttl'      => 'TTL',
        'nis_nisn' => 'NIS/NISN',
      ],
    ];

    // Ukuran kertas pilihan pengguna: A4 (4 baris kartu) atau
    // F4/folio 215 x 330 mm (5 baris kartu; margin halamannya
    // diatur di templat cetak). F4 dinyatakan dalam poin PDF
    // (1 mm = 72/25,4 pt) supaya ukurannya persis.
    $pdf = $data['kertas'] === 'f4'
      ? Pdf::setPaper([0, 0, 609.45, 935.43], 'portrait')
      : Pdf::setPaper('a4', 'portrait');
    $pdf->setOption(['isRemoteEnabled' => true, 'defaultFont' => 'sans-serif']);
    $pdf->loadView('content.kartu-ujian.cetak', compact('siswaList', 'sekolahGlobal', 'pengaturan'));

    return $pdf->stream('kartu-peserta-ujian.pdf');
  }

  /**
   * Unduh Excel daftar peserta untuk siswa yang sedang dipilih
   * di halaman Kartu Ujian: No, NoPes, Nama, Rombel, Tempat
   * Lahir, Tanggal Lahir, NIS, NISN. NoPes berasal dari daftar
   * bernomor yang sama dengan cetakan kartu (siapkanDaftarBernomor)
   * untuk pola nomor, cara penomoran, dan urutan kelas yang
   * sedang diatur di formulir — jadi daftar ini selalu cocok
   * dengan nomor yang tercetak di kartu.
   */
  public function eksporExcel(Request $request)
  {
    $data = $request->validate([
      'siswa_ids'    => 'required|array|min:1',
      'siswa_ids.*'  => 'exists:tabel_siswa,id',
      'pola_nomor'   => 'required|string|max:60',
      'penomoran'    => 'required|in:per_tingkat,semua',
      'urutan_kelas' => 'required|in:nama,nis',
    ]);

    if (!preg_match('/\{no(?:[:;]\d+){0,2}\}/', $data['pola_nomor'])) {
      return back()->withInput()
        ->with('error', 'Pola nomor peserta harus mengandung token nomor, contoh {no:3}.');
    }

    $sekolahId = $this->sekolahKonteksIdNullable();

    if (!$sekolahId) {
      return back()->withInput()
        ->with('error', 'Pilih sekolah dulu lewat pemilih konteks sekolah di halaman Kartu Ujian.');
    }

    $semesterId = (int) session('semester_id');

    $siswaList = Siswa::with([
      'rombels' => fn($q) => $q->orderByDesc('tabel_rombel_anggota.id'),
      'registrasiTerbaru',
    ])
      ->whereIn('id', $data['siswa_ids'])
      ->whereHas('registrasiTerbaru', fn($q) => $q->where('sekolah_id', $sekolahId))
      ->get();

    if ($siswaList->isEmpty()) {
      return back()->withInput()
        ->with('error', 'Tidak ada siswa terpilih yang termasuk sekolah konteks Anda.');
    }

    $siswaList = $this->siapkanDaftarBernomor($data, $sekolahId, $semesterId, $siswaList);

    $headings = ['No', 'NoPes', 'Nama', 'Rombel', 'Tempat Lahir', 'Tanggal Lahir', 'NIS', 'NISN'];
    $rows = [];
    $no = 0;
    foreach ($siswaList as $siswa) {
      $no++;
      $rows[] = [
        $no,
        $siswa->nomor_peserta,
        $siswa->nama_siswa,
        $siswa->kelas_label,
        $siswa->tempat_lahir ?? '',
        $siswa->tgl_lahir ? $siswa->tgl_lahir->format('d/m/Y') : '',
        $siswa->registrasiTerbaru?->nis ?? '',
        $siswa->nisn ?? '',
      ];
    }

    return Excel::download(
      new KartuUjianExport('Daftar Peserta Ujian', $headings, $rows),
      'daftar-peserta-ujian.xlsx'
    );
  }

  /**
   * Beri label (rombel, tingkat, NIS, TTL) dan nomor peserta ke
   * daftar siswa terpilih, lalu kembalikan daftarnya dalam urutan
   * cetak. Dipakai bersama oleh cetak kartu dan ekspor Excel
   * daftar peserta supaya nomor di kedua keluaran selalu sama:
   * nomor adalah kedudukan siswa dalam urutan cetak (tingkat,
   * nama rombel, lalu nama/NIS di dalam kelas) di antara SELURUH
   * siswa aktif sekolah — mencetak/mengunduh sebagian siswa
   * memakai nomor lanjutannya, bukan nomor dari 1 lagi.
   */
  private function siapkanDaftarBernomor(array $data, int $sekolahId, int $semesterId, $siswaList)
  {
    // Kelas acuan = rombel siswa pada semester sesi (jatuh ke rombel
    // terakhirnya bila semester ini belum punya rombel). Label yang
    // sama dipakai daftar terpilih maupun populasi penomoran.
    $beriLabel = function ($siswa) use ($semesterId, $data) {
      $rombelSesi = $siswa->rombels->firstWhere('semester_id', $semesterId)
        ?? $siswa->rombels->first();
      $siswa->kelas_label = $rombelSesi?->nama_rombel ?? '-';
      $siswa->tingkat_acuan = (int) ($rombelSesi?->tingkat ?? 0);
      $siswa->nis_label = $siswa->registrasiTerbaru?->nis ?? '-';
      $siswa->nis_nisn_label = $siswa->nis_label . ' / ' . ($siswa->nisn ?? '-');
      // Kunci urut di dalam kelas: nama (A-Z) atau NIS (angka
      // dinaturalkan dengan nol di depan agar 9 < 10 terbaca benar).
      $siswa->kunci_urut = ($data['urutan_kelas'] ?? 'nama') === 'nis'
        ? preg_replace_callback('/\d+/', fn($m) => str_pad($m[0], 10, '0', STR_PAD_LEFT), (string) $siswa->nis_label)
        : mb_strtoupper($siswa->nama_siswa);
      $siswa->ttl_label = trim(
        ($siswa->tempat_lahir ?? '-') . ', ' .
          ($siswa->tgl_lahir
            ? $siswa->tgl_lahir->day . ' ' . $this->bulanIndo[$siswa->tgl_lahir->month] . ' ' . $siswa->tgl_lahir->year
            : '-')
      );
      $siswa->jk_label = $siswa->jenis_kelamin === 'L' ? 'Laki-laki' : 'Perempuan';
    };
    foreach ($siswaList as $siswa) {
      $beriLabel($siswa);
    }

    // Urutan cetak: tingkat, lalu nama rombel, lalu kunci urut
    // dalam kelas (nama atau NIS, sesuai pilihan pengguna).
    $urutCetak = fn($s) => [$s->tingkat_acuan, $s->kelas_label, $s->kunci_urut];

    // PENOMORAN DARI POPULASI: nomor peserta adalah kedudukan
    // siswa dalam urutan cetak SELURUH siswa aktif sekolah ini,
    // bukan hanya yang ikut dicetak. Mencetak satu rombel saja
    // karenanya memakai nomor lanjutannya (mode 'semua'), dan
    // mode 'per_tingkat' menghitung dari seluruh siswa tingkat
    // itu. Mencetak semua siswa hasilnya sama seperti sebelumnya.
    $populasi = Siswa::with([
      'rombels' => fn($q) => $q->orderByDesc('tabel_rombel_anggota.id'),
      'registrasiTerbaru',
    ])
      ->whereHas('registrasiTerbaru', fn($q) => $q->where('status', 'aktif')->where('sekolah_id', $sekolahId))
      ->get();
    foreach ($populasi as $siswa) {
      $beriLabel($siswa);
    }
    $populasi = $populasi->sortBy($urutCetak)->values();

    $hitungSemua = 0;
    $hitungPerTingkat = [];
    $nomorBerikutnya = function ($siswa) use (&$hitungSemua, &$hitungPerTingkat, $data) {
      if ($data['penomoran'] === 'per_tingkat') {
        $hitungPerTingkat[$siswa->tingkat_acuan] = ($hitungPerTingkat[$siswa->tingkat_acuan] ?? 0) + 1;

        return $hitungPerTingkat[$siswa->tingkat_acuan];
      }

      return ++$hitungSemua;
    };
    $nomorPerSiswa = [];
    foreach ($populasi as $siswa) {
      $nomorPerSiswa[$siswa->id] = $this->formatNomor($data['pola_nomor'], $nomorBerikutnya($siswa), $siswa->tingkat_acuan);
    }

    $siswaList = $siswaList->sortBy($urutCetak)->values();
    foreach ($siswaList as $siswa) {
      // Siswa terpilih yang tidak ada di populasi aktif (kasus
      // tepi: status registrasinya berubah) menerima nomor
      // lanjutan sesudah seluruh populasi.
      $siswa->nomor_peserta = $nomorPerSiswa[$siswa->id]
        ?? $this->formatNomor($data['pola_nomor'], $nomorBerikutnya($siswa), $siswa->tingkat_acuan);
    }

    return $siswaList;
  }

  /**
   * Pola → nomor peserta jadi. Token nomor: {no}, {no:3} (3 digit),
   * dan {no:3:1} — angka kedua setelah lebar adalah nomor MULAI,
   * jadi urutan tidak harus diawali 1. Pemisah boleh ":" atau ";".
   * Token tingkat: {t}, {t:2}. Contoh: "PS-{t}-{no:3:21}" untuk
   * peserta ke-1 tingkat 6 → "PS-6-021".
   */
  private function formatNomor(string $pola, int $nomor, int $tingkat): string
  {
    $hasil = preg_replace_callback(
      '/\{no(?:[:;](\d+))?(?:[:;](\d+))?\}/',
      function ($m) use ($nomor) {
        $lebar = isset($m[1]) && $m[1] !== '' ? (int) $m[1] : 0;
        $mulai = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 1;
        $nilai = $mulai + $nomor - 1;
        return $lebar > 0
          ? str_pad((string) $nilai, $lebar, '0', STR_PAD_LEFT)
          : (string) $nilai;
      },
      trim($pola)
    );

    return preg_replace_callback(
      '/\{t(?:[:;](\d+))?\}/',
      fn($m) => isset($m[1]) && $m[1] !== ''
        ? str_pad((string) $tingkat, (int) $m[1], '0', STR_PAD_LEFT)
        : (string) $tingkat,
      $hasil
    );
  }

  /**
   * Urutan field pada kartu dari pilihan pengguna. Bawaan: nomor,
   * rombel, ttl, nis/nisn. Angka urutan yang sama diselesaikan
   * dengan urutan bawaan, jadi tidak ada field yang hilang.
   */
  private function urutanField(array $data): array
  {
    $bawaan = ['nomor' => 1, 'rombel' => 2, 'ttl' => 3, 'nis_nisn' => 4];
    $kunci = array_keys($bawaan);

    usort($kunci, function ($a, $b) use ($data, $bawaan) {
      $ua = (int) ($data['urutan_' . $a] ?? $bawaan[$a]);
      $ub = (int) ($data['urutan_' . $b] ?? $bawaan[$b]);
      return [$ua, $bawaan[$a]] <=> [$ub, $bawaan[$b]];
    });

    return $kunci;
  }

  /** "2026-11-10" → "10 November 2026". */
  private function labelTanggal(string $tanggal): string
  {
    $waktu = strtotime($tanggal);
    return date('j', $waktu) . ' ' . $this->bulanIndo[(int) date('n', $waktu)] . ' ' . date('Y', $waktu);
  }
}
