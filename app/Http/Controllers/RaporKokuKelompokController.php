<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\RaporKokuKelompok;
use App\Models\RaporKokuKelompokAnggota;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ERAPOR — Kelompok Kokurikuler (Admin/Operator Sekolah).
 *
 * Pembagian peran modul kokurikuler: operator HANYA mengatur
 * kelompok, anggotanya, dan koordinatornya. Tema, kegiatan,
 * target dimensi, nilai, dan deskripsi diisi koordinator lewat
 * halaman Nilai Kokurikuler.
 */
class RaporKokuKelompokController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  private function sekolahTerpilih(Request $request): array
  {
    $list = Sekolah::with('detailTerbaru')->orderBy('id')->get();
    $id = (int) $request->query('sekolah', $list->first()?->id ?? 0);
    $sekolah = $list->firstWhere('id', $id) ?? $list->first();
    $listData = $list->map(fn ($s) => [
      'id' => $s->id,
      'nama' => $s->detailTerbaru?->nama_sekolah ?? ('Sekolah #' . $s->id),
    ])->all();

    return [$sekolah, $listData];
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function muatKelompok(int $id): RaporKokuKelompok
  {
    return RaporKokuKelompok::with('koordinator')->findOrFail($id);
  }

  public function index(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah, $sekolahList] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();

    $kelompoks = collect();
    $ptkList = collect();
    if ($sekolah && $semester) {
      $kelompoks = RaporKokuKelompok::with('koordinator')
        ->withCount('anggota')
        ->where('sekolah_id', $sekolah->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();
      $ptkList = Ptk::where('sekolah_id', $sekolah->id)
        ->orderBy('nama_ptk')->get();
    }

    return view('content.rapor.koku-kelompok-index', compact(
      'sekolah', 'sekolahList', 'semester', 'kelompoks', 'ptkList'
    ));
  }

  public function store(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();
    if (!$sekolah || !$semester) {
      return back()->with('error', 'Sekolah/semester aktif tidak ditemukan.');
    }
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'koordinator_ptk_id' => ['nullable', 'integer'],
    ]);
    RaporKokuKelompok::create([
      'sekolah_id' => $sekolah->id,
      'semester_id' => $semester->id,
      'nama' => $data['nama'],
      'koordinator_ptk_id' => $data['koordinator_ptk_id'] ?: null,
    ]);

    return back()->with('success', 'Kelompok kokurikuler dibuat. Lanjutkan dengan mengisi anggotanya.');
  }

  public function update(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'koordinator_ptk_id' => ['nullable', 'integer'],
    ]);
    $kelompok->update([
      'nama' => $data['nama'],
      'koordinator_ptk_id' => $data['koordinator_ptk_id'] ?: null,
    ]);

    return back()->with('success', 'Kelompok kokurikuler diperbarui.');
  }

  public function destroy(int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $kelompok->delete();

    return back()->with('success', 'Kelompok kokurikuler dihapus beserta kegiatan & nilainya.');
  }

  /** Halaman anggota: centang siswa dari rombel terpilih. */
  public function anggota(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);

    $rombels = Rombel::where('semester_id', $kelompok->semester_id)
      ->where('sekolah_id', $kelompok->sekolah_id)
      ->orderBy('nama_rombel')->get();
    $rombel = $rombels->firstWhere('id', (int) $request->query('rombel')) ?? $rombels->first();

    $anggotaRombel = collect();
    if ($rombel) {
      $anggotaRombel = RombelAnggota::with('siswa')
        ->where('rombel_id', $rombel->id)
        ->where('semester_id', $kelompok->semester_id)
        ->get()
        ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
        ->values();
    }
    $terpilih = $kelompok->anggota()->pluck('anggota_rombel_id')->all();
    $anggotaSaatIni = $kelompok->anggota()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->get()
      ->sortBy(fn ($ka) => $ka->anggotaRombel?->siswa?->nama_siswa ?? '')
      ->values();

    return view('content.rapor.koku-kelompok-anggota', compact(
      'kelompok', 'rombels', 'rombel', 'anggotaRombel', 'terpilih', 'anggotaSaatIni'
    ));
  }

  /**
   * Simpan anggota untuk rombel yang sedang dibuka saja:
   * yang tercentang ditambahkan, yang tidak tercentang (dari
   * rombel ini) dikeluarkan; anggota dari rombel lain utuh.
   */
  public function simpanAnggota(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $rombelId = (int) $request->input('rombel_id');
    $dicentang = array_map('intval', (array) $request->input('anggota_ids', []));

    $anggotaRombelIds = RombelAnggota::where('rombel_id', $rombelId)
      ->where('semester_id', $kelompok->semester_id)->pluck('id')->all();

    RaporKokuKelompokAnggota::where('kelompok_id', $kelompok->id)
      ->whereIn('anggota_rombel_id', $anggotaRombelIds)
      ->whereNotIn('anggota_rombel_id', $dicentang)
      ->delete();
    foreach ($dicentang as $anggotaId) {
      if (in_array($anggotaId, $anggotaRombelIds, true)) {
        RaporKokuKelompokAnggota::firstOrCreate([
          'kelompok_id' => $kelompok->id,
          'anggota_rombel_id' => $anggotaId,
        ]);
      }
    }

    return back()->with('success', 'Anggota kelompok disimpan.');
  }
}
