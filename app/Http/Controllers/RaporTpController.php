<?php

namespace App\Http\Controllers;

use App\Models\MapelMaster;
use App\Models\RaporTp;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bank Tujuan Pembelajaran (eRapor Fase 1A).
 *
 * TP dikelola per sekolah + mapel master + fase + semester_ke
 * (1 Ganjil / 2 Genap) dan dipakai bersama oleh semua rombel
 * se-fase — guru tidak menginput TP yang sama berulang kali.
 * Setiap TP punya TEKS lengkap dan RINGKASAN: ringkasan inilah
 * bahan kalimat deskripsi capaian di rapor.
 */
class RaporTpController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /** Sekolah terpilih lewat ?sekolah= (pola halaman Pemetaan Mapel Dapodik). */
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

  private function masterTerlihat(?int $sekolahId)
  {
    return MapelMaster::where(fn ($q) => $q->whereNull('sekolah_id')
        ->orWhere('sekolah_id', $sekolahId))
      ->orderBy('nama')
      ->get(['id', 'nama', 'nama_singkat', 'sekolah_id']);
  }

  /** Semester ke (1/2) bawaan dari semester aktif MySchool. */
  private function semesterKeAktif(): int
  {
    $aktif = Semester::where('is_active', true)->first();

    return ($aktif && $aktif->semester === 'Genap') ? 2 : 1;
  }

  public function index(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah, $sekolahList] = $this->sekolahTerpilih($request);
    $masters = $this->masterTerlihat($sekolah?->id);

    $mapelId = (int) $request->query('mapel', $masters->first()?->id ?? 0);
    $fase = strtoupper((string) $request->query('fase', 'A'));
    if (!in_array($fase, ['A', 'B', 'C'], true)) {
      $fase = 'A';
    }
    $semesterKe = (int) $request->query('semester_ke', $this->semesterKeAktif());
    if (!in_array($semesterKe, [1, 2], true)) {
      $semesterKe = 1;
    }

    $tps = RaporTp::where('sekolah_id', $sekolah?->id)
      ->where('mapel_master_id', $mapelId)
      ->where('fase', $fase)
      ->where('semester_ke', $semesterKe)
      ->orderBy('urutan')->orderBy('id')
      ->get();

    return view('content.rapor.tp', compact(
      'sekolah', 'sekolahList', 'masters', 'mapelId', 'fase', 'semesterKe', 'tps'
    ));
  }

  public function store(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'fase' => ['required', 'in:A,B,C'],
      'semester_ke' => ['required', 'in:1,2'],
      'teks' => ['required', 'string'],
      'ringkasan' => ['required', 'string', 'max:500'],
    ]);
    $data['urutan'] = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('fase', $data['fase'])
      ->where('semester_ke', $data['semester_ke'])
      ->count();
    RaporTp::create($data);

    return back()->with('success', 'Tujuan Pembelajaran ditambahkan.');
  }

  public function update(Request $request, int $id)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'teks' => ['required', 'string'],
      'ringkasan' => ['required', 'string', 'max:500'],
      'urutan' => ['required', 'integer', 'min:0'],
    ]);
    RaporTp::findOrFail($id)->update($data);

    return back()->with('success', 'Tujuan Pembelajaran diperbarui.');
  }

  public function destroy(int $id)
  {
    $this->pastikanAkses();
    RaporTp::findOrFail($id)->delete();

    return back()->with('success', 'Tujuan Pembelajaran dihapus. Nilai formatif yang sudah menunjuk TP ini tidak ikut terhapus (tautannya dilepas).');
  }

  /** Salin bank TP dari satu fase/semester_ke ke tampilan yang sedang dibuka. */
  public function salin(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'fase_tujuan' => ['required', 'in:A,B,C'],
      'semester_tujuan' => ['required', 'in:1,2'],
      'fase_sumber' => ['required', 'in:A,B,C'],
      'semester_sumber' => ['required', 'in:1,2'],
    ]);

    $sumber = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('fase', $data['fase_sumber'])
      ->where('semester_ke', $data['semester_sumber'])
      ->orderBy('urutan')->orderBy('id')
      ->get();
    $teksAda = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('fase', $data['fase_tujuan'])
      ->where('semester_ke', $data['semester_tujuan'])
      ->pluck('teks')->all();

    $tersalin = 0;
    foreach ($sumber as $tp) {
      if (in_array($tp->teks, $teksAda, true)) {
        continue;
      }
      RaporTp::create([
        'sekolah_id' => $data['sekolah_id'],
        'mapel_master_id' => $data['mapel_master_id'],
        'fase' => $data['fase_tujuan'],
        'semester_ke' => (int) $data['semester_tujuan'],
        'urutan' => $tp->urutan,
        'teks' => $tp->teks,
        'ringkasan' => $tp->ringkasan,
      ]);
      $tersalin++;
    }

    return back()->with('success', "Penyalinan selesai: {$tersalin} TP disalin ({$sumber->count()} TP sumber).");
  }
}
