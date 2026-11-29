<?php

namespace App\Http\Controllers;

use App\Models\MapelMaster;
use App\Models\RaporEkskul;
use App\Models\RaporKktp;
use App\Models\RaporPengaturan;
use App\Models\RaporProfilDimensi;
use App\Models\RaporProfilSubdimensi;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan Rapor (eRapor Fase 1A): bobot nilai akhir, KKTP per
 * mapel per fase, referensi Dimensi Profil Lulusan (kokurikuler),
 * dan master ekstrakurikuler — semuanya per sekolah terpilih.
 * Pengaturan nilai berlaku untuk semester aktif MySchool.
 */
class RaporPengaturanController extends Controller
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

  public function index(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah, $sekolahList] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();
    $semesterKe = ($semester && $semester->semester === 'Genap') ? 2 : 1;

    $pengaturan = $semester
      ? RaporPengaturan::where('sekolah_id', $sekolah?->id)
          ->where('semester_id', $semester->id)->first()
      : null;

    $masters = MapelMaster::where(fn ($q) => $q->whereNull('sekolah_id')
        ->orWhere('sekolah_id', $sekolah?->id))
      ->orderBy('nama')->get(['id', 'nama', 'nama_singkat']);

    $kktpMap = [];
    if ($sekolah) {
      foreach (RaporKktp::where('sekolah_id', $sekolah->id)
        ->where('semester_ke', $semesterKe)->get() as $k) {
        $kktpMap[$k->mapel_master_id][$k->fase] = $k->kktp;
      }
    }

    $dimensi = RaporProfilDimensi::with(['subdimensi' => fn ($q) => $q->orderBy('urutan')->orderBy('id')])
      ->orderBy('urutan')->orderBy('id')->get();
    $ekskul = $sekolah
      ? RaporEkskul::where('sekolah_id', $sekolah->id)->orderBy('urutan')->orderBy('id')->get()
      : collect();

    return view('content.rapor.pengaturan', compact(
      'sekolah', 'sekolahList', 'semester', 'semesterKe', 'pengaturan',
      'masters', 'kktpMap', 'dimensi', 'ekskul'
    ));
  }

  public function simpanPengaturan(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'semester_id' => ['required', 'integer'],
      'bobot_formatif' => ['required', 'integer', 'min:0', 'max:100'],
      'bobot_sumatif' => ['required', 'integer', 'min:0', 'max:100'],
      'ambang_sangat_baik' => ['required', 'numeric', 'min:0', 'max:100'],
      'tanggal_rapor' => ['nullable', 'date'],
      'tempat' => ['nullable', 'string', 'max:100'],
    ]);
    if ((int) $data['bobot_formatif'] + (int) $data['bobot_sumatif'] === 0) {
      return back()->with('error', 'Bobot formatif dan sumatif tidak boleh sama-sama nol.');
    }
    RaporPengaturan::updateOrCreate(
      ['sekolah_id' => $data['sekolah_id'], 'semester_id' => $data['semester_id']],
      $data
    );

    return back()->with('success', 'Pengaturan rapor disimpan.');
  }

  /** KKTP dikirim sebagai kktp[mapel_id][fase] — kosong berarti hapus. */
  public function simpanKktp(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'semester_ke' => ['required', 'in:1,2'],
      'kktp' => ['nullable', 'array'],
    ]);
    foreach ((array) ($data['kktp'] ?? []) as $mapelId => $perFase) {
      foreach ((array) $perFase as $fase => $nilai) {
        if (!in_array($fase, ['A', 'B', 'C'], true)) {
          continue;
        }
        $kunci = [
          'sekolah_id' => $data['sekolah_id'],
          'mapel_master_id' => (int) $mapelId,
          'fase' => $fase,
          'semester_ke' => (int) $data['semester_ke'],
        ];
        if ($nilai === null || $nilai === '') {
          RaporKktp::where($kunci)->delete();
        } else {
          RaporKktp::updateOrCreate($kunci, ['kktp' => (float) $nilai]);
        }
      }
    }

    return back()->with('success', 'KKTP disimpan.');
  }

  public function storeDimensi(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate(['nama' => ['required', 'string', 'max:150']]);
    $data['urutan'] = RaporProfilDimensi::count();
    RaporProfilDimensi::create($data);

    return back()->with('success', 'Dimensi ditambahkan.');
  }

  public function destroyDimensi(int $id)
  {
    $this->pastikanAkses();
    RaporProfilDimensi::findOrFail($id)->delete();

    return back()->with('success', 'Dimensi dihapus beserta subdimensinya.');
  }

  public function storeSubdimensi(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'dimensi_id' => ['required', 'integer'],
      'nama' => ['required', 'string', 'max:255'],
    ]);
    $data['urutan'] = RaporProfilSubdimensi::where('dimensi_id', $data['dimensi_id'])->count();
    RaporProfilSubdimensi::create($data);

    return back()->with('success', 'Subdimensi ditambahkan.');
  }

  public function destroySubdimensi(int $id)
  {
    $this->pastikanAkses();
    RaporProfilSubdimensi::findOrFail($id)->delete();

    return back()->with('success', 'Subdimensi dihapus.');
  }

  public function storeEkskul(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'nama' => ['required', 'string', 'max:150'],
    ]);
    $data['urutan'] = RaporEkskul::where('sekolah_id', $data['sekolah_id'])->count();
    RaporEkskul::create($data);

    return back()->with('success', 'Ekstrakurikuler ditambahkan.');
  }

  public function destroyEkskul(int $id)
  {
    $this->pastikanAkses();
    RaporEkskul::findOrFail($id)->delete();

    return back()->with('success', 'Ekstrakurikuler dihapus.');
  }
}
