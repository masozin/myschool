<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;

use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKelasEkskul;
use App\Models\RaporNilaiEkskul;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Semester;
use App\Support\TeksCapaian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * ERAPOR — Nilai Ekskul (Pembina Ekskul & Wali Kelas).
 *
 * Guru yang ditunjuk operator sebagai pembina kelas ekskul
 * mengisi predikat (SB/B/C/K) dan keterangan tiap peserta.
 * Sejak Perbaikan #29 wali kelas juga dapat mengisi, khusus
 * untuk siswa rombelnya sendiri yang mengikuti ekskul itu:
 * daftar kelas & peserta yang tampil baginya tersaring ke
 * rombel bimbingannya. Nilai tersimpan di rapor_nilai_ekskul —
 * tabel yang sama yang dibaca Rapor Kelas & cetak rapor
 * (cetak menampilkan nama ekskul + keterangan).
 */
class RaporEkskulNilaiController extends Controller
{
  use JawabAjax;

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function ptkSaya(): ?Ptk
  {
    return Ptk::where('user_id', Auth::id())->first();
  }

  /** Id rombel yang diwalikan PTK saya pada semester tertentu. */
  private function rombelWaliIds(int $semesterId): array
  {
    $ptk = $this->ptkSaya();
    if (!$ptk) {
      return [];
    }

    return Rombel::where('ptk_id', $ptk->id)
      ->where('semester_id', $semesterId)
      ->pluck('id')->map(fn ($id) => (int) $id)->all();
  }

  /**
   * Peran user di kelas ekskul ini: 'pembina' bila ia pembinanya,
   * 'wali' bila ia wali kelas dari rombel yang punya peserta di
   * kelas ini, null bila tidak berkaitan.
   */
  private function peranDiKelas(RaporKelasEkskul $kelas): ?string
  {
    $ptk = $this->ptkSaya();
    if (!$ptk) {
      return null;
    }
    if ((int) $kelas->pembina_ptk_id === (int) $ptk->id) {
      return 'pembina';
    }
    $rombelIds = $this->rombelWaliIds((int) $kelas->semester_id);
    if ($rombelIds !== []) {
      $adaPesertaRombelSaya = $kelas->peserta()
        ->whereHas('anggotaRombel', fn ($q) => $q->whereIn('rombel_id', $rombelIds))
        ->exists();
      if ($adaPesertaRombelSaya) {
        return 'wali';
      }
    }

    return null;
  }

  /** Kelas ekskul hanya dapat dibuka pembinanya atau wali kelas peserta di dalamnya. */
  private function muatKelas(int $id): RaporKelasEkskul
  {
    $kelas = RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])->findOrFail($id);
    // Kelas sekolah lain tidak dibuka walau data lama
    // menunjuk PTK ini sebagai pembinanya.
    if ((int) $kelas->sekolah_id !== (int) ($this->ptkSaya()?->sekolah_id ?? 0)) {
      abort(404);
    }
    if ($this->peranDiKelas($kelas) === null) {
      abort(403, 'Kelas ekskul ini bukan kelas yang Anda bina dan tidak berisi siswa rombel Anda.');
    }

    return $kelas;
  }

  /**
   * Peserta kelas terurut nama siswa. Untuk wali kelas, hanya
   * peserta dari rombel bimbingannya yang dikembalikan.
   */
  private function pesertaKelas(RaporKelasEkskul $kelas)
  {
    $peserta = $kelas->peserta()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.siswa.registrasiTerbaru'])
      ->get()
      ->map(fn ($p) => $p->anggotaRombel)
      ->filter()
      // Siswa yang sudah tidak aktif (registrasi terakhir bukan
      // 'aktif') tidak ditampilkan dan tidak dinilai lagi di
      // kelas ekskul ini; nilai tersimpan tetap tercetak.
      ->reject(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;
        return $status !== null && $status !== 'aktif';
      })
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
    if ($this->peranDiKelas($kelas) === 'wali') {
      $rombelIds = $this->rombelWaliIds((int) $kelas->semester_id);
      $peserta = $peserta
        ->filter(fn ($a) => in_array((int) $a->rombel_id, $rombelIds, true))
        ->values();
    }

    return $peserta;
  }

  /**
   * Syarat hitung label jumlah peserta di daftar kelas: hanya
   * siswa aktif (registrasi terakhir 'aktif' atau belum punya
   * registrasi sama sekali) — sama seperti saringan
   * pesertaKelas(), supaya label sama dengan isi halaman
   * penilaiannya.
   */
  private function saringHitungAktif($q)
  {
    return $q->whereHas('anggotaRombel.siswa', fn ($q2) => $q2
      ->where(fn ($q3) => $q3->whereDoesntHave('registrasiTerbaru')
        ->orWhereHas('registrasiTerbaru', fn ($q4) => $q4->where('status', 'aktif'))));
  }

  public function index()
  {
    $semester = $this->semesterAktif();
    $ptk = $this->ptkSaya();
    $kelasList = collect();
    $kelasWaliList = collect();
    if ($ptk && $semester) {
      $kelasList = RaporKelasEkskul::with(['ekskul', 'rombel'])
        ->withCount(['peserta' => fn ($q) => $this->saringHitungAktif($q)])
        ->where('sekolah_id', $ptk->sekolah_id)
        ->where('pembina_ptk_id', $ptk->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();

      // Kelas ekskul (bukan binaan sendiri) yang diikuti siswa
      // rombel saya — untuk wali kelas (Perbaikan #29). Jumlah
      // peserta yang dihitung hanya siswa rombel saya.
      $rombelIds = $this->rombelWaliIds((int) $semester->id);
      if ($rombelIds !== []) {
        $kelasWaliList = RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])
          ->where('sekolah_id', $ptk->sekolah_id)
          ->where('semester_id', $semester->id)
          ->where('pembina_ptk_id', '!=', $ptk->id)
          ->whereHas('peserta.anggotaRombel', fn ($q) => $q->whereIn('rombel_id', $rombelIds))
          ->withCount(['peserta' => fn ($q) => $this->saringHitungAktif($q->whereHas('anggotaRombel', fn ($q2) => $q2->whereIn('rombel_id', $rombelIds)))])
          ->orderBy('nama')->get();
      }
    }

    // Semester lama (mis. hasil Migrasi eRapor) tidak punya kelas
    // ekskul — tampilkan nilai ekskul tersimpan (baris lama tanpa
    // kelas) sebagai daftar baca-saja.
    $nilaiLama = collect();
    if ($ptk && $kelasList->isEmpty() && $kelasWaliList->isEmpty() && $semester) {
      // Daftar lama hanya sekolah guru ini — guru tanpa kelas
      // tidak melihat nilai ekskul semua sekolah.
      $rows = RaporNilaiEkskul::with(['siswa', 'ekskul'])
        ->where('sekolah_id', $ptk->sekolah_id)
        ->where('semester_id', $semester->id)
        ->whereNull('kelas_ekskul_id')->get();
      if ($rows->isNotEmpty()) {
        $rombelPerSiswa = RombelAnggota::with('rombel')
          ->where('sekolah_id', $ptk->sekolah_id)
          ->where('semester_id', $semester->id)
          ->whereIn('siswa_id', $rows->pluck('siswa_id')->all())
          ->get()->keyBy('siswa_id');
        $nilaiLama = $rows->map(fn ($n) => [
          'siswa' => $n->siswa?->nama_siswa ?? '-',
          'rombel' => $rombelPerSiswa[$n->siswa_id]?->rombel?->nama_rombel ?? '-',
          'ekskul' => $n->ekskul?->nama ?? '-',
          'predikat' => RaporNilaiEkskul::PREDIKAT[$n->predikat] ?? $n->predikat,
          'keterangan' => $n->keterangan,
        ])->sort(fn ($a, $b) => strcmp($a['ekskul'], $b['ekskul']) ?: strcmp($a['siswa'], $b['siswa']))
          ->values();
      }
    }

    return view('content.rapor.ekskul-nilai-index', compact('semester', 'ptk', 'kelasList', 'kelasWaliList', 'nilaiLama'));
  }

  public function grid(int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    // Nilai lama (diisi wali kelas sebelum modul ini, tanpa penanda
    // kelas) tetap tampil; baris berpenanda kelas kelas ini menang.
    $nilai = RaporNilaiEkskul::where('ekskul_id', $kelas->ekskul_id)
      ->where('semester_id', $kelas->semester_id)
      ->whereIn('anggota_rombel_id', $peserta->pluck('id')->all())
      ->get()
      ->sortBy(fn ($n) => $n->kelas_ekskul_id === null ? 0 : 1)
      ->keyBy('anggota_rombel_id');
    $predikatList = RaporNilaiEkskul::PREDIKAT;
    $peran = $this->peranDiKelas($kelas);

    $terkunci = $this->pesertaTerkunciFinalisasi($peserta);

    return view('content.rapor.ekskul-nilai-grid', compact('kelas', 'peserta', 'nilai', 'predikatList', 'peran', 'terkunci'));
  }

  /**
   * Peta peserta (id anggota => true) yang rombelnya SUDAH
   * difinalisasi wali kelas — nilai ekskul mereka terkunci
   * (aturan pemilik 2026-12-03). Kelas ekskul dapat lintas
   * rombel, jadi kuncinya per siswa.
   */
  private function pesertaTerkunciFinalisasi($peserta): array
  {
    $final = RaporFinalisasiRombel::whereIn(
      'rombel_id',
      $peserta->pluck('rombel_id')->unique()->all()
    )->get();
    $setFinal = $final->map(fn ($x) => $x->rombel_id . ':' . $x->semester_id)->flip()->all();
    $terkunci = [];
    foreach ($peserta as $a) {
      if (isset($setFinal[$a->rombel_id . ':' . $a->semester_id])) {
        $terkunci[$a->id] = true;
      }
    }

    return $terkunci;
  }

  public function simpan(Request $request, int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    $isianPredikat = (array) $request->input('predikat', []);
    $isianKet = (array) $request->input('keterangan', []);
    $terkunci = $this->pesertaTerkunciFinalisasi($peserta);
    if ($peserta->isNotEmpty() && count($terkunci) >= $peserta->count()) {
      return $this->jawabAjax($request, false, 'Semua peserta kelas ekskul ini berasal dari rombel yang sudah difinalisasi — nilai ekskul tidak dapat diubah lagi.');
    }

    DB::transaction(function () use ($kelas, $peserta, $isianPredikat, $isianKet, $terkunci) {
      foreach ($peserta as $a) {
        if (isset($terkunci[$a->id])) {
          continue;
        }
        $p = $isianPredikat[$a->id] ?? '';
        $ket = TeksCapaian::bersihkanKalimat((string) ($isianKet[$a->id] ?? ''));
        if (!array_key_exists($p, RaporNilaiEkskul::PREDIKAT) && $ket === '') {
          RaporNilaiEkskul::where('anggota_rombel_id', $a->id)
            ->where('ekskul_id', $kelas->ekskul_id)
            ->where('semester_id', $kelas->semester_id)->delete();
          continue;
        }
        RaporNilaiEkskul::updateOrCreate(
          [
            'anggota_rombel_id' => $a->id,
            'ekskul_id' => $kelas->ekskul_id,
            'semester_id' => $kelas->semester_id,
          ],
          [
            'sekolah_id' => $kelas->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'kelas_ekskul_id' => $kelas->id,
            'predikat' => array_key_exists($p, RaporNilaiEkskul::PREDIKAT) ? $p : null,
            'keterangan' => $ket === '' ? null : $ket,
          ]
        );
      }
    });

    $pesan = 'Nilai ekskul disimpan. Keterangan inilah yang tampil di rapor siswa.';
    if ($terkunci !== []) {
      $pesan .= ' ' . count($terkunci) . ' siswa dilewati karena rombelnya sudah difinalisasi.';
    }

    return $this->jawabAjax($request, true, $pesan);
  }

  // ── IMPOR NILAI EKSKUL (Perbaikan #27) ───────────────────────
  // Pola sama dengan impor lain: unduh template per kelas ekskul,
  // isi predikat + keterangan di Excel, unggah, periksa pratinjau,
  // lalu terapkan. Sel kosong TIDAK mengubah data. Bila predikat
  // diisi tetapi keterangan dikosongkan, keterangan diisi templat
  // otomatis dari predikat — sama seperti input manual (#18).

  /** Templat keterangan otomatis per predikat (salinan sisi server dari templat di kisi manual). */
  private function templatKeterangan(RaporKelasEkskul $kelas, string $predikat): string
  {
    $nama = $kelas->nama;
    return match ($predikat) {
      'SB' => 'Sangat aktif mengikuti kegiatan ' . $nama . ' dan menunjukkan keterampilan yang sangat baik pada semester ini.',
      'B' => 'Aktif mengikuti kegiatan ' . $nama . ' dengan keterampilan yang baik pada semester ini.',
      'C' => 'Cukup aktif mengikuti kegiatan ' . $nama . ' pada semester ini dan keterampilannya masih perlu ditingkatkan.',
      'K' => 'Kurang aktif mengikuti kegiatan ' . $nama . ' pada semester ini dan perlu bimbingan lebih lanjut agar keterampilannya meningkat.',
      default => '',
    };
  }

  /** Nilai tersimpan tergabung (baris kelas ini menang atas baris lama tanpa penanda kelas) — sama seperti grid(). */
  private function nilaiTersimpan(RaporKelasEkskul $kelas, $peserta)
  {
    return RaporNilaiEkskul::where('ekskul_id', $kelas->ekskul_id)
      ->where('semester_id', $kelas->semester_id)
      ->whereIn('anggota_rombel_id', $peserta->pluck('id')->all())
      ->get()
      ->sortBy(fn ($n) => $n->kelas_ekskul_id === null ? 0 : 1)
      ->keyBy('anggota_rombel_id');
  }

  /** Halaman impor nilai satu kelas ekskul (+ pratinjau dari sesi bila ada). */
  public function impor(int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    $nilai = $this->nilaiTersimpan($kelas, $peserta);
    $predikatList = RaporNilaiEkskul::PREDIKAT;
    $pratinjau = session("impor_ekskul_{$kelas->id}");
    $peran = $this->peranDiKelas($kelas);

    $terkunci = $this->pesertaTerkunciFinalisasi($peserta);

    return view('content.rapor.ekskul-nilai-impor', compact(
      'kelas', 'peserta', 'nilai', 'predikatList', 'pratinjau', 'peran', 'terkunci'
    ));
  }

  /** Unduh template Excel impor: kolom Predikat + Keterangan, terisi nilai saat ini. */
  public function templateImpor(int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    $nilai = $this->nilaiTersimpan($kelas, $peserta);

    $buku = new Spreadsheet();
    $sheet = $buku->getActiveSheet();
    $sheet->setTitle('Nilai Ekskul');
    $sheet->setCellValue('A1', 'No');
    $sheet->setCellValue('B1', 'NISN');
    $sheet->setCellValue('C1', 'Nama Siswa');
    $sheet->setCellValue('D1', 'Predikat (SB/B/C/K)');
    $sheet->setCellValue('D2', 'P');
    $sheet->setCellValue('E1', 'Keterangan');
    $sheet->setCellValue('E2', 'K');

    $baris = 3;
    foreach ($peserta as $i => $a) {
      $sheet->setCellValueByColumnAndRow(1, $baris, $i + 1);
      $sheet->setCellValueExplicitByColumnAndRow(2, $baris, (string) ($a->siswa?->nisn ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $sheet->setCellValueByColumnAndRow(3, $baris, $a->siswa?->nama_siswa ?? '-');
      $n = $nilai[$a->id] ?? null;
      if ($n?->predikat) {
        $sheet->setCellValueByColumnAndRow(4, $baris, $n->predikat);
      }
      if ($n?->keterangan) {
        $sheet->setCellValueByColumnAndRow(5, $baris, $n->keterangan);
      }
      $baris++;
    }

    $sheet->getStyle('A1:E1')->getFont()->setBold(true);
    $sheet->getStyle('A2:E2')->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getColumnDimension('B')->setWidth(16);
    $sheet->getColumnDimension('C')->setWidth(30);
    $sheet->getColumnDimension('D')->setWidth(18);
    $sheet->getColumnDimension('E')->setWidth(70);
    $sheet->freezePane('D3');

    $nama = 'template-ekskul-' . $kelas->id . '.xlsx';
    $path = storage_path('app/' . $nama);
    (new Xlsx($buku))->save($path);

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Baca berkas unggahan menjadi pratinjau per baris (disimpan di sesi). */
  public function pratinjauImpor(Request $request, int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $request->validate(['file_excel' => 'required|file|mimes:xlsx,xls|max:5120']);
    $peserta = $this->pesertaKelas($kelas);
    $nilai = $this->nilaiTersimpan($kelas, $peserta);

    try {
      $sheet = IOFactory::load($request->file('file_excel')->getRealPath())->getSheet(0);
    } catch (\Throwable $e) {
      return back()->with('error', 'Berkas tidak dapat dibaca sebagai Excel.');
    }

    // Peta kolom dari baris kode (baris 2): P = predikat, K = keterangan.
    $kolomPredikat = null;
    $kolomKeterangan = null;
    $kolomTerakhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
    for ($k = 4; $k <= $kolomTerakhir; $k++) {
      $kode = strtoupper(trim((string) $sheet->getCellByColumnAndRow($k, 2)->getValue()));
      if ($kode === 'P') {
        $kolomPredikat = $k;
      } elseif ($kode === 'K') {
        $kolomKeterangan = $k;
      }
    }
    if ($kolomPredikat === null && $kolomKeterangan === null) {
      return back()->with('error', 'Baris kode kolom (baris ke-2) tidak ditemukan. Gunakan template dari tombol Unduh Template dan jangan mengubah dua baris pertamanya.');
    }

    // Isian predikat yang diterima → kode resmi.
    $petaPredikat = [
      'sb' => 'SB', 'b' => 'B', 'c' => 'C', 'k' => 'K',
      'sangat baik' => 'SB', 'baik' => 'B', 'cukup' => 'C', 'kurang' => 'K',
    ];

    $perNisn = [];
    $perNama = [];
    foreach ($peserta as $a) {
      if (($a->siswa?->nisn ?? '') !== '') {
        $perNisn[trim((string) $a->siswa->nisn)] = $a;
      }
      $perNama[strtolower(trim((string) ($a->siswa?->nama_siswa ?? '')))][] = $a;
    }

    $selSiap = [];
    $tampilan = [];
    $takDitemukan = [];
    for ($r = 3; $r <= $sheet->getHighestRow(); $r++) {
      $nisn = trim((string) $sheet->getCellByColumnAndRow(2, $r)->getValue());
      $nama = trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue());
      if ($nisn === '' && $nama === '') {
        continue;
      }
      $a = $perNisn[$nisn] ?? null;
      if (!$a && $nama !== '' && count($perNama[strtolower($nama)] ?? []) === 1) {
        $a = $perNama[strtolower($nama)][0];
      }
      if (!$a) {
        $takDitemukan[] = $nama !== '' ? $nama : ('NISN ' . $nisn);
        continue;
      }
      $lama = $nilai[$a->id] ?? null;
      $lamaPredikat = $lama?->predikat;
      $lamaKet = $lama?->keterangan;

      $mentahP = $kolomPredikat !== null ? $sheet->getCellByColumnAndRow($kolomPredikat, $r)->getValue() : null;
      $mentahK = $kolomKeterangan !== null ? $sheet->getCellByColumnAndRow($kolomKeterangan, $r)->getValue() : null;
      $teksP = $mentahP === null ? '' : trim((string) $mentahP);
      $teksK = $mentahK === null ? '' : trim((string) $mentahK);

      $barisTampil = [
        'anggota_id' => $a->id,
        'nama' => $a->siswa?->nama_siswa ?? '-',
        'predikat' => ['status' => 'kosong', 'nilai' => null, 'lama' => $lamaPredikat],
        'keterangan' => ['status' => 'kosong', 'nilai' => null, 'lama' => $lamaKet, 'otomatis' => false],
      ];

      if ($teksP === '' && $teksK === '') {
        $tampilan[] = $barisTampil;
        continue;
      }
      $predikatBaru = null;
      if ($teksP !== '') {
        $predikatBaru = $petaPredikat[strtolower($teksP)] ?? null;
        if ($predikatBaru === null) {
          $barisTampil['predikat'] = ['status' => 'ralat', 'nilai' => $teksP, 'lama' => $lamaPredikat];
          $tampilan[] = $barisTampil;
          continue;
        }
      }

      // Nilai akhir baris ini: aspek yang tidak diisi mempertahankan nilai lama.
      $predikatAkhir = $predikatBaru ?? $lamaPredikat;
      $ketOtomatis = false;
      if ($teksK !== '') {
        $ketAkhir = $teksK;
      } elseif ($predikatBaru !== null) {
        $ketAkhir = $this->templatKeterangan($kelas, $predikatBaru);
        $ketOtomatis = true;
      } else {
        $ketAkhir = $lamaKet;
      }

      if ($predikatBaru !== null) {
        $barisTampil['predikat'] = [
          'status' => $lamaPredikat === null ? 'baru' : ($lamaPredikat === $predikatBaru ? 'sama' : 'berubah'),
          'nilai' => $predikatBaru,
          'lama' => $lamaPredikat,
        ];
      }
      if ($teksK !== '' || $ketOtomatis) {
        $barisTampil['keterangan'] = [
          'status' => $lamaKet === null || $lamaKet === '' ? 'baru' : ($lamaKet === $ketAkhir ? 'sama' : 'berubah'),
          'nilai' => $ketAkhir,
          'lama' => $lamaKet,
          'otomatis' => $ketOtomatis,
        ];
      }
      if ($barisTampil['predikat']['status'] !== 'kosong' || $barisTampil['keterangan']['status'] !== 'kosong') {
        $selSiap[$a->id] = ['predikat' => $predikatAkhir, 'keterangan' => $ketAkhir];
      }
      $tampilan[] = $barisTampil;
    }

    session(["impor_ekskul_{$kelas->id}" => [
      'sel' => $selSiap,
      'tampilan' => $tampilan,
      'tak_ditemukan' => $takDitemukan,
    ]]);

    return redirect()->route('rapor.ekskul.nilai.impor', $kelas->id)
      ->with('success', 'Pratinjau impor siap — periksa tabelnya, lalu tekan Terapkan Impor.');
  }

  /** Terapkan pratinjau impor dari sesi (penulisan yang sama dengan simpan manual). */
  public function terapkanImpor(int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $data = session("impor_ekskul_{$kelas->id}");
    if (!$data || empty($data['sel'])) {
      return back()->with('error', 'Tidak ada pratinjau impor yang siap diterapkan. Unggah berkasnya dulu.');
    }
    $peserta = $this->pesertaKelas($kelas)->keyBy('id');
    $terkunci = $this->pesertaTerkunciFinalisasi($peserta->values());

    $tersimpan = 0;
    $dilewati = 0;
    DB::transaction(function () use ($kelas, $data, $peserta, $terkunci, &$tersimpan, &$dilewati) {
      foreach ($data['sel'] as $anggotaId => $isi) {
        $a = $peserta->get((int) $anggotaId);
        if (!$a) {
          continue;
        }
        if (isset($terkunci[$a->id])) {
          $dilewati++;
          continue;
        }
        RaporNilaiEkskul::updateOrCreate(
          [
            'anggota_rombel_id' => $a->id,
            'ekskul_id' => $kelas->ekskul_id,
            'semester_id' => $kelas->semester_id,
          ],
          [
            'sekolah_id' => $kelas->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'kelas_ekskul_id' => $kelas->id,
            'predikat' => $isi['predikat'] ?? null,
            'keterangan' => ($isi['keterangan'] ?? '') === '' ? null : TeksCapaian::bersihkanKalimat((string) $isi['keterangan']),
          ]
        );
        $tersimpan++;
      }
    });
    session()->forget("impor_ekskul_{$kelas->id}");

    if ($tersimpan === 0 && $dilewati > 0) {
      return redirect()->route('rapor.ekskul.nilai.grid', $kelas->id)
        ->with('error', "Tidak ada yang diterapkan — {$dilewati} peserta dilewati karena rombelnya sudah difinalisasi.");
    }
    $pesan = "Impor nilai ekskul diterapkan ({$tersimpan} peserta tersimpan).";
    if ($dilewati > 0) {
      $pesan .= " {$dilewati} peserta dilewati karena rombelnya sudah difinalisasi.";
    }

    return redirect()->route('rapor.ekskul.nilai.grid', $kelas->id)
      ->with('success', $pesan);
  }
}
