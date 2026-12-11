<?php

namespace App\Http\Controllers;

use App\Exports\RaporLegerExport;
use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiAkhir;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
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
    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();

    $nilai = RaporNilaiAkhir::with(['mapelMaster.kelompok', 'pengampu.cabangMaster'])
      ->whereIn('anggota_rombel_id', $anggota->pluck('id'))
      ->get();

    // Cabang seni pilihan guru per master gabungan di rombel
    // ini (perintah pemilik 2026-12-08): kolom leger memakai
    // nama cabangnya, kunci matriksnya tetap id master asal.
    $petaCabang = [];
    foreach ($nilai as $n) {
      if ($n->pengampu?->cabangMaster) {
        $petaCabang[$n->mapel_master_id] = $n->pengampu->cabangMaster;
      }
    }

    // Kolom mapel: hanya mapel yang punya nilai di rombel ini,
    // urut kelompok lalu nama.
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
      ->sortBy(fn ($m) => ($m->kelompok?->urutan ?? 99) . $m->nama)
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

  public function excel(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->rombelTerlihat($semester)->firstWhere('id', $rombelId);
    if (!$rombel) {
      abort(404, 'Rombel tidak ditemukan atau bukan bimbingan Anda.');
    }
    $data = $this->dataLeger($rombel);
    $sudahFinalisasiExcel = RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $semester->id)->exists();

    $headings = array_merge(
      ['No', 'Nama Siswa'],
      $data['kolom']->map(fn ($m) => $m->nama_singkat ?: $m->nama)->all(),
      ['Jumlah', 'Rata-rata', 'Peringkat', 'Status']
    );
    $rows = [];
    $no = 0;
    foreach ($data['anggota'] as $a) {
      $no++;
      $row = [$no, $a->siswa?->nama_siswa ?? '-'];
      foreach ($data['kolom'] as $m) {
        $v = $data['matriks'][$a->id][$m->id] ?? null;
        $row[] = $v === null ? '' : (int) round((float) $v);
      }
      $row[] = $data['jumlahSiswa'][$a->id] === null ? '' : (int) round($data['jumlahSiswa'][$a->id]);
      $row[] = $data['rataSiswa'][$a->id] === null ? '' : round($data['rataSiswa'][$a->id], 2);
      $row[] = $data['peringkat'][$a->id] ?? '';
      // Status eksplisit di ekspor (audit kesiapan 2026-12-02):
      // leger campuran Draf+Final tidak boleh beredar seolah
      // hasil akhir tanpa penanda.
      $row[] = !isset($data['statusFinal'][$a->id])
        ? 'Belum ada nilai'
        : ($data['statusFinal'][$a->id] ? ($sudahFinalisasiExcel ? 'FINAL' : 'Dikirim') : 'Draf');
      $rows[] = $row;
    }
    $rataRow = ['', 'Rata-rata Kelas'];
    foreach ($data['kolom'] as $m) {
      $rataRow[] = $data['rataMapel'][$m->id] === null ? '' : round($data['rataMapel'][$m->id], 2);
    }
    $rataRow = array_merge($rataRow, ['', '', '', '']);
    $rows[] = $rataRow;

    $judul = 'Leger ' . $rombel->nama_rombel . ' — ' . ($semester?->semester ?? '')
      . ' ' . ($semester?->tahun_pelajaran ?? '');
    $namaFile = 'leger-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $rombel->nama_rombel)) . '.xlsx';

    return Excel::download(new RaporLegerExport($judul, $headings, $rows), $namaFile);
  }
}
