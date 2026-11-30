<?php

namespace App\Http\Controllers;

use App\Models\RaporEkskul;
use App\Models\RaporPengaturan;
use App\Models\RaporProfilDimensi;
use App\Models\RaporProfilSubdimensi;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan Rapor: tanggal & tempat tanda tangan rapor dan
 * master ekstrakurikuler per sekolah terpilih, untuk semester
 * aktif MySchool. Referensi Dimensi Profil Lulusan (baku
 * nasional) hanya dapat diubah Admin, untuk berjaga bila
 * panduan nasionalnya berubah.
 */
class RaporPengaturanController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /** Kelola referensi dimensi profil lulusan hanya untuk Admin. */
  private function pastikanAdmin(): void
  {
    if (!Auth::user()->hasRole('Admin')) {
      abort(403, 'Referensi dimensi profil lulusan hanya dapat diubah Admin.');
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

  public function index(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah, $sekolahList] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();

    $pengaturan = $semester
      ? RaporPengaturan::where('sekolah_id', $sekolah?->id)
          ->where('semester_id', $semester->id)->first()
      : null;

    // Referensi dimensi profil lulusan hanya dimuat untuk Admin:
    // daftarnya baku nasional, diubah hanya bila panduan berubah.
    $dimensi = Auth::user()->hasRole('Admin')
      ? RaporProfilDimensi::with(['subdimensi' => fn ($q) => $q->orderBy('urutan')->orderBy('id')])
        ->orderBy('urutan')->orderBy('id')->get()
      : collect();
    $ekskul = $sekolah
      ? RaporEkskul::where('sekolah_id', $sekolah->id)->orderBy('urutan')->orderBy('id')->get()
      : collect();

    return view('content.rapor.pengaturan', compact(
      'sekolah', 'sekolahList', 'semester', 'pengaturan', 'dimensi', 'ekskul'
    ));
  }

  public function simpanPengaturan(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['required', 'integer'],
      'semester_id' => ['required', 'integer'],
      'tanggal_rapor' => ['nullable', 'date'],
      'tempat' => ['nullable', 'string', 'max:100'],
    ]);
    RaporPengaturan::updateOrCreate(
      ['sekolah_id' => $data['sekolah_id'], 'semester_id' => $data['semester_id']],
      $data
    );

    return back()->with('success', 'Pengaturan rapor disimpan.');
  }

  public function storeDimensi(Request $request)
  {
    $this->pastikanAdmin();
    $data = $request->validate(['nama' => ['required', 'string', 'max:150']]);
    $data['urutan'] = RaporProfilDimensi::count();
    RaporProfilDimensi::create($data);

    return back()->with('success', 'Dimensi ditambahkan.');
  }

  public function destroyDimensi(int $id)
  {
    $this->pastikanAdmin();
    RaporProfilDimensi::findOrFail($id)->delete();

    return back()->with('success', 'Dimensi dihapus beserta subdimensinya.');
  }

  public function storeSubdimensi(Request $request)
  {
    $this->pastikanAdmin();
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
    $this->pastikanAdmin();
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
