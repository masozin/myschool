<?php

namespace App\Http\Controllers;

use App\Exports\RaporLegerExport;
use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokuKelompokAnggota;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilai;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporPelengkap;
use App\Models\RaporPenilaian;
use App\Models\RaporPengaturanPengampu;
use App\Models\RaporTandaCapaian;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Support\UrutanMapelRapor;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Leger Rapor (eRapor Fase 1D) — rekap nilai rapor satu rombel
 * untuk semua mapel dalam satu matriks: baris siswa, kolom mapel,
 * plus jumlah, rata-rata, dan peringkat per siswa serta rata-rata
 * per mapel. Dapat diunduh sebagai Excel.
 */
class RaporLegerController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru', 'Kepala Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /**
   * Sekolah konteks pemantauan (pola yang sama dengan Kartu
   * Ujian/SKHU): Admin memilih lewat ?sekolah_id= — tersimpan
   * di sesi 'admin_sekolah_id' yang dipakai bersama halaman
   * lain — peran lain memakai sekolah PTK-nya. Null hanya
   * untuk Admin yang belum memilih di antara beberapa
   * sekolah; daftar rombelnya dikosongkan + pemilih tampil.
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

    return $user->ptk?->sekolah_id ? (int) $user->ptk->sekolah_id : null;
  }

  /** Daftar sekolah untuk pemilih Admin (kosong untuk peran lain). */
  private function daftarSekolahAdmin()
  {
    return Auth::user()->hasRole('Admin')
      ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
      : collect();
  }

  private function rombelTerlihat(?Semester $semester)
  {
    if (!$semester) {
      return collect();
    }
    $q = Rombel::with('ptk')->where('semester_id', $semester->id);
    $user = Auth::user();
    if ($user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])) {
      $ptkSaya = Ptk::where('user_id', $user->id)->pluck('id')->all();
      $q->whereIn('ptk_id', $ptkSaya);
    } else {
      // Admin/Operator/Kepala Sekolah memantau per sekolah
      // konteks — rombel sekolah lain tidak ikut tampil.
      $sekolahId = $this->sekolahKonteksIdNullable();
      if ($sekolahId) {
        $q->where('sekolah_id', $sekolahId);
      } elseif ($user->hasRole('Admin')) {
        return collect();
      }
    }

    return $q->orderBy('tingkat')->orderBy('nama_rombel')->get();
  }

  /** Susun matriks leger satu rombel. */
  private function dataLeger(Rombel $rombel): array
  {
    // Siswa aktif saja (keputusan pemilik 2026-12-12, menyamai
    // halaman cetak rapor): nonaktif tidak tampil di leger
    // layar maupun Excel, nilai tersimpannya tidak dihapus.
    $anggota = RombelAnggota::with(['siswa', 'siswa.registrasiTerbaru'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->filter(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;
        return $status === null || $status === 'aktif';
      })
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();

    $nilai = RaporNilaiAkhir::with(['mapelMaster.kelompok', 'pengampu.cabangMaster', 'pengampu.mapping.kelompok', 'pengampu.mapping.masterMapel.kelompok'])
      ->whereIn('anggota_rombel_id', $anggota->pluck('id'))
      ->get();

    // Cabang seni pilihan guru per master gabungan di rombel
    // ini (perintah pemilik 2026-12-08): kolom leger memakai
    // nama cabangnya, kunci matriksnya tetap id master asal.
    $petaCabang = [];
    // Kunci urutan dari mapping pengampu per master, cadangan
    // bila master-nya tidak ada di mapping yang berlaku.
    $kunciPengampu = [];
    foreach ($nilai as $n) {
      if ($n->pengampu?->cabangMaster) {
        $petaCabang[$n->mapel_master_id] = $n->pengampu->cabangMaster;
      }
      $mappingPengampu = $n->pengampu?->mapping;
      if ($mappingPengampu && (int) $mappingPengampu->mapel_master_id === (int) $n->mapel_master_id) {
        $kunciPengampu[$n->mapel_master_id] ??= UrutanMapelRapor::kunciMapping($mappingPengampu);
      }
    }

    // Kolom mapel: hanya mapel yang punya nilai di rombel ini,
    // urut mengikuti Mapping Mapel seperti cetak rapor
    // (keputusan pemilik 2026-12-15); yang tidak terpetakan
    // sesudahnya urut kelompok + nama.
    $petaUrutan = UrutanMapelRapor::peta($rombel);
    $kolom = $nilai->map(fn ($n) => $n->mapelMaster)
      ->filter()->unique('id')
      ->map(function ($m) use ($petaCabang) {
        $cabang = $petaCabang[$m->id] ?? null;
        if ($cabang) {
          $m = clone $m;
          $m->nama = $cabang->nama;
          $m->nama_singkat = $cabang->nama_singkat;
        }
        return $m;
      })
      ->sortBy(fn ($m) => UrutanMapelRapor::kunci(
        $petaUrutan,
        (int) $m->id,
        $kunciPengampu[$m->id] ?? null,
        $m->kelompok?->urutan,
        $m->nama ?? ''
      ))
      ->values();

    $matriks = [];
    $statusFinal = [];
    foreach ($nilai as $n) {
      $matriks[$n->anggota_rombel_id][$n->mapel_master_id] = $n->nilai_akhir;
      // Status hanya ditentukan baris yang BENAR-BENAR terisi
      // (audit kesiapan 2026-12-02): baris kosong tidak boleh
      // membuat siswa terbaca FINAL, dan tidak boleh menyeret
      // siswa yang nilai terisinya sudah final semua menjadi
      // Draf. Siswa tanpa nilai terisi tidak masuk peta ini
      // (tampil "Belum ada nilai").
      if ($n->nilai_akhir === null) {
        continue;
      }
      $statusFinal[$n->anggota_rombel_id] = ($statusFinal[$n->anggota_rombel_id] ?? true)
        && $n->status === 'final';
    }

    $rataSiswa = [];
    $jumlahSiswa = [];
    foreach ($anggota as $a) {
      $vals = array_values(array_filter(
        $matriks[$a->id] ?? [],
        fn ($v) => $v !== null
      ));
      $jumlahSiswa[$a->id] = $vals === [] ? null : array_sum($vals);
      $rataSiswa[$a->id] = $vals === [] ? null : array_sum($vals) / count($vals);
    }

    // Peringkat berdasar rata-rata (seri berbagi peringkat).
    $urut = collect($rataSiswa)->filter(fn ($v) => $v !== null)
      ->sortDesc();
    $peringkat = [];
    $posisi = 0;
    $nilaiSebelum = null;
    $peringkatSebelum = 0;
    foreach ($urut as $anggotaId => $rata) {
      $posisi++;
      if ($nilaiSebelum === null || $rata !== $nilaiSebelum) {
        $peringkatSebelum = $posisi;
        $nilaiSebelum = $rata;
      }
      $peringkat[$anggotaId] = $peringkatSebelum;
    }

    $rataMapel = [];
    foreach ($kolom as $m) {
      $vals = [];
      foreach ($anggota as $a) {
        $v = $matriks[$a->id][$m->id] ?? null;
        if ($v !== null) {
          $vals[] = (float) $v;
        }
      }
      $rataMapel[$m->id] = $vals === [] ? null : array_sum($vals) / count($vals);
    }

    return compact('anggota', 'kolom', 'matriks', 'rataSiswa', 'jumlahSiswa', 'peringkat', 'rataMapel', 'statusFinal');
  }

  public function index()
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombels = $this->rombelTerlihat($semester);

    return view('content.rapor.leger-index', compact('semester', 'rombels') + [
      'daftarSekolah' => $this->daftarSekolahAdmin(),
      'sekolahId' => $this->sekolahKonteksIdNullable(),
    ]);
  }

  public function show(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->rombelTerlihat($semester)->firstWhere('id', $rombelId);
    if (!$rombel) {
      abort(404, 'Rombel tidak ditemukan atau bukan bimbingan Anda.');
    }
    $data = $this->dataLeger($rombel);
    $data['sudahFinalisasi'] = RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $semester->id)->exists();

    return view('content.rapor.leger', array_merge(compact('semester', 'rombel'), $data));
  }

  /**
   * Unduh leger Excel banyak sheet (keputusan pemilik
   * 2026-12-12): Leger Rapor, Kehadiran, Ekskul, Kokurikuler,
   * lalu rincian sumatif per mata pelajaran.
   */
  public function excel(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->rombelTerlihat($semester)->firstWhere('id', $rombelId);
    if (!$rombel) {
      abort(404, 'Rombel tidak ditemukan atau bukan bimbingan Anda.');
    }
    $rombel->loadMissing(['ptk', 'sekolah.detailTerbaru']);
    $data = $this->dataLeger($rombel);
    $anggota = $data['anggota'];
    $anggotaIds = $anggota->pluck('id')->all();
    $sudahFinalisasi = RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $semester->id)->exists();

    $namaSekolah = $rombel->sekolah?->detailTerbaru?->nama_sekolah ?? '';
    $kepala = fn (string $judul) => array_filter([
      $judul,
      $namaSekolah,
      'Kelas ' . $rombel->nama_rombel . ' — Semester ' . ($semester?->semester ?? '')
        . ' Tahun Pelajaran ' . ($semester?->tahun_pelajaran ?? ''),
      'Wali Kelas: ' . ($rombel->ptk?->nama_ptk ?? '-'),
    ]);

    $sheets = [];

    // ── 1. Leger Rapor ────────────────────────────────────────
    $headings = array_merge(
      ['No', 'Nama Siswa'],
      $data['kolom']->map(fn ($m) => $m->nama)->all(),
      ['Jumlah', 'Rata-rata', 'Peringkat', 'Status']
    );
    $rows = [];
    foreach ($anggota as $i => $a) {
      $row = [$i + 1, $a->siswa?->nama_siswa ?? '-'];
      foreach ($data['kolom'] as $m) {
        $v = $data['matriks'][$a->id][$m->id] ?? null;
        $row[] = $v === null ? '' : (int) round((float) $v);
      }
      $row[] = $data['jumlahSiswa'][$a->id] === null ? '' : (int) round($data['jumlahSiswa'][$a->id]);
      $row[] = $data['rataSiswa'][$a->id] === null ? '' : round($data['rataSiswa'][$a->id], 2);
      $row[] = $data['peringkat'][$a->id] ?? '';
      $row[] = !isset($data['statusFinal'][$a->id])
        ? 'Belum ada nilai'
        : ($data['statusFinal'][$a->id] ? ($sudahFinalisasi ? 'FINAL' : 'Dikirim') : 'Draf');
      $rows[] = $row;
    }
    $rataRow = ['', 'Rata-rata Kelas'];
    foreach ($data['kolom'] as $m) {
      $rataRow[] = $data['rataMapel'][$m->id] === null ? '' : round($data['rataMapel'][$m->id], 2);
    }
    $rows[] = array_merge($rataRow, ['', '', '', '']);
    $jumlahKolom = count($headings);
    $sheets[] = [
      'nama' => 'Leger Rapor',
      'judul' => $kepala('LEGER NILAI RAPOR'),
      'headings' => $headings,
      'rows' => $rows,
      'widths' => array_merge([6, 34], array_fill(0, $data['kolom']->count(), 13), [11, 12, 11, 16]),
      'tengah' => array_merge([0], range(2, $jumlahKolom - 1)),
      'desimal' => array_merge(
        $data['kolom']->isEmpty() ? [] : range(2, 1 + $data['kolom']->count()),
        [$jumlahKolom - 3]
      ),
      'statusKolom' => $jumlahKolom - 1,
      'footer' => true,
    ];

    // ── 2. Kehadiran ──────────────────────────────────────────
    $pelengkap = RaporPelengkap::where('semester_id', $semester->id)
      ->whereIn('anggota_rombel_id', $anggotaIds)->get()
      ->keyBy('anggota_rombel_id');
    $rows = [];
    foreach ($anggota as $i => $a) {
      $p = $pelengkap[$a->id] ?? null;
      $rows[] = [
        $i + 1,
        $a->siswa?->nama_siswa ?? '-',
        $p?->hadir_sakit ?? '',
        $p?->hadir_izin ?? '',
        $p?->hadir_alpa ?? '',
        $p?->catatan_wali ?? '',
      ];
    }
    $sheets[] = [
      'nama' => 'Kehadiran',
      'judul' => $kepala('LEGER KEHADIRAN'),
      'headings' => ['No', 'Nama Siswa', 'Sakit', 'Izin', 'Tanpa Keterangan', 'Catatan Wali Kelas'],
      'rows' => $rows,
      'widths' => [6, 34, 12, 12, 18, 70],
      'tengah' => [0, 2, 3, 4],
      'bungkus' => [5],
    ];

    // ── 3. Ekskul ─────────────────────────────────────────────
    $nilaiEkskul = RaporNilaiEkskul::with('ekskul')
      ->where('semester_id', $semester->id)
      ->whereIn('anggota_rombel_id', $anggotaIds)->get();
    $daftarEkskul = $nilaiEkskul->map(fn ($n) => $n->ekskul)->filter()
      ->unique('id')->sortBy(fn ($e) => ($e->urutan ?? 99) . $e->nama)->values();
    $petaEkskul = [];
    foreach ($nilaiEkskul as $n) {
      $petaEkskul[$n->anggota_rombel_id][$n->ekskul_id] = $n;
    }
    $headings = ['No', 'Nama Siswa'];
    $widths = [6, 34];
    foreach ($daftarEkskul as $e) {
      $headings[] = $e->nama . ' (Predikat)';
      $headings[] = $e->nama . ' (Keterangan)';
      $widths[] = 16;
      $widths[] = 44;
    }
    $rows = [];
    foreach ($anggota as $i => $a) {
      $row = [$i + 1, $a->siswa?->nama_siswa ?? '-'];
      foreach ($daftarEkskul as $e) {
        $n = $petaEkskul[$a->id][$e->id] ?? null;
        $row[] = $n?->predikat ?? '';
        $row[] = $n?->keterangan ?? '';
      }
      $rows[] = $row;
    }
    $sheets[] = [
      'nama' => 'Ekskul',
      'judul' => $kepala('LEGER EKSTRAKURIKULER'),
      'headings' => $headings,
      'rows' => $rows,
      'widths' => $widths,
      'tengah' => array_merge([0], $daftarEkskul->keys()->map(fn ($k) => 2 + $k * 2)->all()),
      'bungkus' => $daftarEkskul->keys()->map(fn ($k) => 3 + $k * 2)->all(),
    ];

    // ── 4. Kokurikuler ────────────────────────────────────────
    $narasi = RaporKokurikulerNarasi::where('semester_id', $semester->id)
      ->whereIn('anggota_rombel_id', $anggotaIds)->get()
      ->keyBy('anggota_rombel_id');
    $kelompokAnggota = RaporKokuKelompokAnggota::with('kelompok.kegiatan')
      ->whereIn('anggota_rombel_id', $anggotaIds)->get()
      ->groupBy('anggota_rombel_id');
    $rows = [];
    foreach ($anggota as $i => $a) {
      $kelompok = collect($kelompokAnggota[$a->id] ?? [])
        ->map(fn ($ka) => $ka->kelompok)->filter();
      $namaKelompok = $kelompok->map(fn ($k) => $k->nama)->implode('; ');
      $kegiatan = $kelompok->flatMap(fn ($k) => $k->kegiatan)
        ->map(fn ($k) => $k->nama)->unique()->implode('; ');
      $rows[] = [
        $i + 1,
        $a->siswa?->nama_siswa ?? '-',
        $namaKelompok,
        $kegiatan,
        $narasi[$a->id]?->narasi ?? '',
      ];
    }
    $sheets[] = [
      'nama' => 'Kokurikuler',
      'judul' => $kepala('LEGER KOKURIKULER'),
      'headings' => ['No', 'Nama Siswa', 'Kelompok', 'Kegiatan', 'Deskripsi'],
      'rows' => $rows,
      'widths' => [6, 34, 30, 40, 90],
      'tengah' => [0],
      'bungkus' => [2, 3, 4],
    ];

    // ── 5. Rincian sumatif per mata pelajaran ─────────────────
    // Pengampu tiap kolom mapel (dari baris nilai akhir).
    $pengampuPerMapel = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->whereNotNull('pengampu_id')->get()
      ->groupBy('mapel_master_id')
      ->map(fn ($g) => $g->first()->pengampu_id);
    $pengampuIds = $pengampuPerMapel->values()->unique()->all();

    $penilaianPerPengampu = RaporPenilaian::whereIn('pengampu_id', $pengampuIds)
      ->orderBy('urutan')->orderBy('id')->get()->groupBy('pengampu_id');
    // Bobot gabungan Nilai Akhir per pengampu (rerata sumatif
    // : sumatif akhir), bawaan 1 : 1 bila belum diatur.
    $pengaturanPerPengampu = RaporPengaturanPengampu::whereIn('pengampu_id', $pengampuIds)
      ->get()->keyBy('pengampu_id');
    $fmtAngka = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $nilaiSumatif = RaporNilai::whereIn('pengampu_id', $pengampuIds)
      ->where('jenis', 'sumatif')->whereNotNull('penilaian_id')
      ->whereIn('anggota_rombel_id', $anggotaIds)->get();
    $petaSumatif = [];
    foreach ($nilaiSumatif as $n) {
      $petaSumatif[$n->pengampu_id][$n->anggota_rombel_id][$n->penilaian_id] = $n->nilai;
    }
    $petaSa = [];
    foreach (RaporNilai::whereIn('pengampu_id', $pengampuIds)
      ->where('jenis', 'sumatif_akhir')
      ->whereIn('anggota_rombel_id', $anggotaIds)->get() as $n) {
      $petaSa[$n->pengampu_id][$n->anggota_rombel_id] = $n->nilai;
    }
    $petaTanda = [];
    foreach (RaporTandaCapaian::whereIn('pengampu_id', $pengampuIds)
      ->whereIn('anggota_rombel_id', $anggotaIds)->get() as $t) {
      $petaTanda[$t->pengampu_id][$t->anggota_rombel_id][$t->penilaian_id] = $t->tanda;
    }
    $warnaTanda = [
      'peningkatan' => 'F8CBAD',
      'cukup' => 'FFE699',
      'baik' => 'BDD7EE',
      'sangat_baik' => 'C6EFCE',
      'istimewa' => 'E2CBF5',
    ];

    $namaSheetTerpakai = collect($sheets)->pluck('nama')->all();
    foreach ($data['kolom'] as $m) {
      $pengampuId = $pengampuPerMapel[$m->id] ?? null;
      if (!$pengampuId) {
        continue;
      }
      $penilaians = collect($penilaianPerPengampu[$pengampuId] ?? []);
      // Kepala kolom sumatif cukup kodenya (S1, S2, ...) +
      // bobotnya; target capaian, batas, dan bobot ditulis
      // sebagai keterangan di bawah tabel (perintah pemilik
      // 2026-12-12).
      $headings = ['No', 'Nama Siswa'];
      $keteranganKode = [];
      foreach ($penilaians as $j => $pen) {
        $kode = 'S' . ($j + 1);
        $headings[] = $kode;
        // Keterangan untuk semua kode yang ada penilaiannya
        // (penilaian sumatifnya dibuat), walau belum ada siswa
        // yang bernilai (klarifikasi pemilik 2026-12-12).
        $keteranganKode[] = [
          $kode,
          \App\Support\TeksCapaian::bersihkan($pen->target_teks),
          $pen->batas !== null ? $fmtAngka($pen->batas) : '',
          $fmtAngka($pen->bobot ?? 1),
        ];
      }
      $pengaturan = $pengaturanPerPengampu[$pengampuId] ?? null;
      $bobotSumatif = $fmtAngka($pengaturan?->bobot_sumatif ?? 1);
      $bobotSa = $fmtAngka($pengaturan?->bobot_sumatif_akhir ?? 1);
      $headings[] = "Sumatif Akhir\n(bobot " . $bobotSa . ')';
      $headings[] = 'Nilai Akhir';

      $rows = [];
      $selWarna = [];
      foreach ($anggota as $i => $a) {
        $row = [$i + 1, $a->siswa?->nama_siswa ?? '-'];
        foreach ($penilaians as $j => $pen) {
          $v = $petaSumatif[$pengampuId][$a->id][$pen->id] ?? null;
          $row[] = $v === null ? '' : (int) round((float) $v);
          $tanda = $petaTanda[$pengampuId][$a->id][$pen->id] ?? null;
          if ($tanda && isset($warnaTanda[$tanda])) {
            $selWarna[$i . ':' . (2 + $j)] = $warnaTanda[$tanda];
          }
        }
        $sa = $petaSa[$pengampuId][$a->id] ?? null;
        $row[] = $sa === null ? '' : (int) round((float) $sa);
        $na = $data['matriks'][$a->id][$m->id] ?? null;
        $row[] = $na === null ? '' : (int) round((float) $na);
        $rows[] = $row;
      }

      // Keterangan kode di bawah tabel nilai: kode, target
      // capaian, batas, bobot (bobot gabungan Sumatif dan
      // Sumatif Akhir ada di kepala tabel).
      $jumlahSiswa = count($rows);
      $kolomTerakhir = count($headings) - 1;
      // Kolom A kode, B:E target capaian, F batas, G bobot.
      $barisKeterangan = function (array $isi) {
        $row = array_fill(0, 7, '');
        $row[0] = $isi[0];
        $row[1] = $isi[1];
        $row[5] = $isi[2];
        $row[6] = $isi[3];

        return $row;
      };
      $rows[] = [''];
      $rows[] = ['Keterangan Kode Sumatif'];
      $rows[] = $barisKeterangan(['Kode', 'Target Capaian', 'Batas', 'Bobot']);
      foreach ($keteranganKode as $ket) {
        $rows[] = $barisKeterangan($ket);
      }
      $rows[] = [''];
      $rows[] = ['Sel berwarna = tanda capaian diubah manual oleh guru '
        . '(merah Perlu Peningkatan, kuning Cukup, biru Baik, hijau Sangat Baik, ungu Istimewa).'];

      $namaSheet = $this->namaSheetAman($m->nama_singkat ?: $m->nama, $namaSheetTerpakai);
      $namaSheetTerpakai[] = $namaSheet;
      $sheets[] = [
        'nama' => $namaSheet,
        'judul' => $kepala('RINCIAN NILAI ' . mb_strtoupper($m->nama)),
        'headings' => $headings,
        'rows' => $rows,
        // Lebar sekurang-kurangnya sampai kolom G agar tabel
        // keterangan (A kode, B:E target, F batas, G bobot)
        // tetap rapi walau sumatifnya kurang dari tiga.
        'widths' => array_pad(
          array_merge([8, 34], array_fill(0, $penilaians->count(), 11), [15, 13]),
          7,
          11
        ),
        // Tanpa sumatif sama sekali tidak ada kepala grup:
        // rentangnya akan terbalik dan menggagalkan unduhan.
        'kepalaGrup' => $penilaians->isEmpty()
          ? null
          : ['Sumatif (bobot ' . $bobotSumatif . ')', 2, 1 + $penilaians->count()],
        'orientasi' => 'portrait',
        'tengah' => array_merge([0], range(2, count($headings) - 1)),
        'saringanBaris' => $jumlahSiswa,
        'kakiMulai' => $jumlahSiswa,
        'selWarna' => $selWarna,
      ];
    }

    $namaFile = 'leger-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $rombel->nama_rombel)) . '.xlsx';

    return Excel::download(new RaporLegerExport($sheets), $namaFile);
  }

  /** Nama sheet Excel yang sah dan belum terpakai. */
  private function namaSheetAman(string $nama, array $terpakai): string
  {
    $nama = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $nama));
    $nama = mb_substr($nama !== '' ? $nama : 'Mapel', 0, 31);
    $dasar = $nama;
    $n = 2;
    while (in_array($nama, $terpakai, true)) {
      $akhiran = ' (' . $n++ . ')';
      $nama = mb_substr($dasar, 0, 31 - mb_strlen($akhiran)) . $akhiran;
    }
    return $nama;
  }
}
