<?php

namespace App\Http\Controllers;

use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporTargetCapaian;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Target Capaian (Perbaikan Rapor #3) — unit penilaian sumatif
 * meniru tabel_targetcapaian eRapor asli: per mapel master +
 * tingkat + semester_ke, disusun oleh guru pengampu mapelnya.
 * Admin/operator hanya melihat (dengan saringan); mengubah
 * isinya hanya guru pengampu. Pola halaman mengikuti bank TP.
 */
class RaporTargetController extends Controller
{
  private function pastikanLihat(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  private function pastikanKelola(int $mapelMasterId): void
  {
    if (!Auth::user()->hasRole('Guru')
      || !in_array($mapelMasterId, $this->masterSaya(), true)) {
      abort(403, 'Target capaian hanya dapat dikelola oleh guru pengampu mapel ini.');
    }
  }

  private function sekolahUtama(): ?Sekolah
  {
    return Sekolah::orderBy('id')->first();
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function masterSaya(): array
  {
    $semester = $this->semesterAktif();
    if (!$semester) {
      return [];
    }
    $ptkIds = Ptk::where('user_id', Auth::id())->pluck('id')->all();
    if ($ptkIds === []) {
      return [];
    }

    return Pengampu::with('mapping')
      ->where('semester_id', $semester->id)
      ->whereIn('ptk_id', $ptkIds)
      ->get()
      ->map(fn ($p) => $p->mapping?->mapel_master_id)
      ->filter()
      ->unique()
      ->values()
      ->all();
  }

  private function tingkatSaya(): array
  {
    $semester = $this->semesterAktif();
    if (!$semester) {
      return [];
    }
    $ptkIds = Ptk::where('user_id', Auth::id())->pluck('id')->all();
    if ($ptkIds === []) {
      return [];
    }

    return Pengampu::with('rombel')
      ->where('semester_id', $semester->id)
      ->whereIn('ptk_id', $ptkIds)
      ->get()
      ->map(fn ($p) => $p->rombel?->tingkat)
      ->filter()
      ->unique()
      ->values()
      ->all();
  }

  private function masterTerlihat(?int $sekolahId)
  {
    return MapelMaster::where(fn ($q) => $q->whereNull('sekolah_id')
        ->orWhere('sekolah_id', $sekolahId))
      ->orderBy('nama')
      ->get(['id', 'nama', 'nama_singkat', 'sekolah_id']);
  }

  private function masterDipakai(?int $sekolahId)
  {
    $semester = $this->semesterAktif();
    if ($sekolahId && $semester) {
      $ids = Pengampu::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->with('mapping')
        ->get()
        ->map(fn ($p) => $p->mapping?->mapel_master_id)
        ->filter()
        ->unique()
        ->all();
      if ($ids !== []) {
        return MapelMaster::whereIn('id', $ids)
          ->orderBy('nama')
          ->get(['id', 'nama', 'nama_singkat', 'sekolah_id']);
      }
    }

    return $this->masterTerlihat($sekolahId);
  }

  private function semesterKeAktif(): int
  {
    $aktif = Semester::where('is_active', true)->first();

    return ($aktif && $aktif->semester === 'Genap') ? 2 : 1;
  }

  public function index(Request $request)
  {
    $this->pastikanLihat();
    $user = Auth::user();
    $sekolah = $this->sekolahUtama();

    if ($user->hasRole('Guru')) {
      // Tampilan guru: tanpa saringan, semua target mapel ampunannya
      // pada semester aktif (pola halaman TP Perbaikan #2).
      $masterIds = $this->masterSaya();
      $masters = MapelMaster::whereIn('id', $masterIds)
        ->orderBy('nama')
        ->get(['id', 'nama', 'nama_singkat', 'sekolah_id']);
      $semesterKe = $this->semesterKeAktif();
      $tingkatPilihan = $this->tingkatSaya();

      $targets = RaporTargetCapaian::with('mapelMaster')
        ->where('sekolah_id', $sekolah?->id)
        ->whereIn('mapel_master_id', $masterIds)
        ->where('semester_ke', $semesterKe)
        ->orderBy('mapel_master_id')->orderBy('tingkat')->orderBy('urutan')->orderBy('id')
        ->get();

      return view('content.rapor.target', [
        'untukGuru' => true,
        'sekolah' => $sekolah,
        'masters' => $masters,
        'tingkatPilihan' => $tingkatPilihan,
        'semesterKe' => $semesterKe,
        'targets' => $targets,
        'bisaKelola' => $masterIds !== [],
      ]);
    }

    // Tampilan pemantau (admin/operator): dengan saringan.
    $masters = $this->masterDipakai($sekolah?->id);
    $mapelId = (int) $request->query('mapel', $masters->first()?->id ?? 0);
    $tingkat = (int) $request->query('tingkat', 1);
    if ($tingkat < 1 || $tingkat > 6) {
      $tingkat = 1;
    }
    $semesterKe = (int) $request->query('semester_ke', $this->semesterKeAktif());
    if (!in_array($semesterKe, [1, 2], true)) {
      $semesterKe = 1;
    }

    $targets = RaporTargetCapaian::where('sekolah_id', $sekolah?->id)
      ->where('mapel_master_id', $mapelId)
      ->where('tingkat', $tingkat)
      ->where('semester_ke', $semesterKe)
      ->orderBy('urutan')->orderBy('id')
      ->get();

    return view('content.rapor.target', compact(
      'sekolah', 'masters', 'mapelId', 'tingkat', 'semesterKe', 'targets'
    ) + ['untukGuru' => false, 'bisaKelola' => false]);
  }

  public function store(Request $request)
  {
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'tingkat' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_ke' => ['required', 'in:1,2'],
      'kode' => ['nullable', 'string', 'max:20'],
      'teks' => ['required', 'string'],
      'batas' => ['nullable', 'numeric', 'min:0', 'max:100'],
    ]);
    $this->pastikanKelola((int) $data['mapel_master_id']);
    $data['urutan'] = RaporTargetCapaian::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('tingkat', $data['tingkat'])
      ->where('semester_ke', $data['semester_ke'])
      ->count();
    RaporTargetCapaian::create($data);

    return back()->with('success', 'Target capaian ditambahkan.');
  }

  public function update(Request $request, int $id)
  {
    $target = RaporTargetCapaian::findOrFail($id);
    $this->pastikanKelola((int) $target->mapel_master_id);
    $data = $request->validate([
      'kode' => ['nullable', 'string', 'max:20'],
      'teks' => ['required', 'string'],
      'batas' => ['nullable', 'numeric', 'min:0', 'max:100'],
      'urutan' => ['required', 'integer', 'min:0'],
    ]);
    $target->update($data);

    return back()->with('success', 'Target capaian diperbarui.');
  }

  public function destroy(int $id)
  {
    $target = RaporTargetCapaian::findOrFail($id);
    $this->pastikanKelola((int) $target->mapel_master_id);
    $target->delete();

    return back()->with('success', 'Target capaian dihapus. Nilai sumatif yang sudah menunjuk target ini tidak ikut terhapus (tautannya dilepas).');
  }

  /** Salin target capaian antar tingkat/semester untuk mapel yang sama. */
  public function salin(Request $request)
  {
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'tingkat_sumber' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_sumber' => ['required', 'in:1,2'],
      'tingkat_tujuan' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_tujuan' => ['required', 'in:1,2'],
    ]);
    $this->pastikanKelola((int) $data['mapel_master_id']);

    $sumber = RaporTargetCapaian::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('tingkat', (int) $data['tingkat_sumber'])
      ->where('semester_ke', (int) $data['semester_sumber'])
      ->orderBy('urutan')->orderBy('id')
      ->get();
    $teksAda = RaporTargetCapaian::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('tingkat', (int) $data['tingkat_tujuan'])
      ->where('semester_ke', (int) $data['semester_tujuan'])
      ->pluck('teks')->all();

    $tersalin = 0;
    foreach ($sumber as $t) {
      if (in_array($t->teks, $teksAda, true)) {
        continue;
      }
      RaporTargetCapaian::create([
        'sekolah_id' => $data['sekolah_id'],
        'mapel_master_id' => $data['mapel_master_id'],
        'tingkat' => (int) $data['tingkat_tujuan'],
        'semester_ke' => (int) $data['semester_tujuan'],
        'kode' => $t->kode,
        'teks' => $t->teks,
        'batas' => $t->batas,
        'urutan' => $t->urutan,
      ]);
      $tersalin++;
    }

    return back()->with('success', "Penyalinan selesai: {$tersalin} target disalin ({$sumber->count()} target sumber).");
  }
}
