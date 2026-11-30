<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporKelasEkskul;
use App\Models\RaporKelasEkskulPeserta;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ERAPOR — Kelas Ekskul (Admin/Operator Sekolah).
 *
 * Pembagian peran ekstrakurikuler ala eRapor: operator mengatur
 * kelas ekskul per rombel (nama tampil, SK, jam/minggu), peserta,
 * dan pembinanya. Nilai diisi pembina lewat Nilai Ekskul.
 */
class RaporEkskulKelasController extends Controller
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
    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function muatKelas(int $id): RaporKelasEkskul
  {
    return RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])->findOrFail($id);
  }

  public function index(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah, $sekolahList] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();

    $kelasList = collect();
    $ekskulList = collect();
    $rombelList = collect();
    $ptkList = collect();
    if ($sekolah && $semester) {
      $kelasList = RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])
        ->withCount('peserta')
        ->where('sekolah_id', $sekolah->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();
      $ekskulList = RaporEkskul::where('sekolah_id', $sekolah->id)
        ->where('aktif', true)->orderBy('urutan')->orderBy('id')->get();
      $rombelList = Rombel::where('sekolah_id', $sekolah->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama_rombel')->get();
      $ptkList = Ptk::where('sekolah_id', $sekolah->id)
        ->orderBy('nama_ptk')->get();
    }

    return view('content.rapor.ekskul-kelas-index', compact(
      'sekolah', 'sekolahList', 'semester', 'kelasList', 'ekskulList', 'rombelList', 'ptkList'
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
      'ekskul_id' => ['nullable', 'integer'],
      'ekskul_baru' => ['nullable', 'string', 'max:150'],
      'rombel_id' => ['required', 'integer'],
      'nama' => ['nullable', 'string', 'max:150'],
      'pembina_ptk_id' => ['nullable', 'integer'],
      'sk' => ['nullable', 'string', 'max:100'],
      'jam_per_minggu' => ['nullable', 'integer', 'min:0', 'max:40'],
    ]);
    $namaBaru = trim((string) ($data['ekskul_baru'] ?? ''));
    if ($namaBaru !== '') {
      $ekskul = RaporEkskul::firstOrCreate(
        ['sekolah_id' => $sekolah->id, 'nama' => $namaBaru],
        ['urutan' => (int) RaporEkskul::where('sekolah_id', $sekolah->id)->max('urutan') + 1, 'aktif' => true]
      );
    } elseif (!empty($data['ekskul_id'])) {
      $ekskul = RaporEkskul::where('sekolah_id', $sekolah->id)->findOrFail($data['ekskul_id']);
    } else {
      return back()->with('error', 'Pilih ekstrakurikuler dari daftar, atau tulis nama ekskul baru.');
    }
    RaporKelasEkskul::create([
      'sekolah_id' => $sekolah->id,
      'semester_id' => $semester->id,
      'ekskul_id' => $ekskul->id,
      'rombel_id' => $data['rombel_id'],
      'nama' => trim((string) ($data['nama'] ?? '')) ?: $ekskul->nama,
      'pembina_ptk_id' => $data['pembina_ptk_id'] ?: null,
      'sk' => $data['sk'] ?? null,
      'jam_per_minggu' => $data['jam_per_minggu'] ?? null,
    ]);

    return back()->with('success', 'Kelas ekskul dibuat. Lanjutkan dengan mengisi pesertanya.');
  }

  public function update(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'pembina_ptk_id' => ['nullable', 'integer'],
      'sk' => ['nullable', 'string', 'max:100'],
      'jam_per_minggu' => ['nullable', 'integer', 'min:0', 'max:40'],
    ]);
    $kelas->update([
      'nama' => $data['nama'],
      'pembina_ptk_id' => $data['pembina_ptk_id'] ?: null,
      'sk' => $data['sk'] ?? null,
      'jam_per_minggu' => $data['jam_per_minggu'] ?? null,
    ]);

    return back()->with('success', 'Kelas ekskul diperbarui.');
  }

  public function destroy(int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $kelas->delete();

    return back()->with('success', 'Kelas ekskul dihapus beserta pesertanya. Nilai yang sudah terlanjur tersimpan tetap ada di data rapor siswa.');
  }

  /** Halaman peserta: centang siswa dari rombel kelas ini. */
  public function peserta(int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $anggotaRombel = RombelAnggota::with('siswa')
      ->where('rombel_id', $kelas->rombel_id)
      ->where('semester_id', $kelas->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
    $terpilih = $kelas->peserta()->pluck('anggota_rombel_id')->all();

    return view('content.rapor.ekskul-kelas-peserta', compact('kelas', 'anggotaRombel', 'terpilih'));
  }

  public function simpanPeserta(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $dicentang = array_map('intval', (array) $request->input('anggota_ids', []));
    $anggotaRombelIds = RombelAnggota::where('rombel_id', $kelas->rombel_id)
      ->where('semester_id', $kelas->semester_id)->pluck('id')->all();

    RaporKelasEkskulPeserta::where('kelas_ekskul_id', $kelas->id)
      ->whereNotIn('anggota_rombel_id', $dicentang)
      ->delete();
    foreach ($dicentang as $anggotaId) {
      if (in_array($anggotaId, $anggotaRombelIds, true)) {
        RaporKelasEkskulPeserta::firstOrCreate([
          'kelas_ekskul_id' => $kelas->id,
          'anggota_rombel_id' => $anggotaId,
        ]);
      }
    }

    return back()->with('success', 'Peserta kelas ekskul disimpan.');
  }
}
