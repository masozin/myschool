<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;
use App\Http\Controllers\Concerns\KonteksSekolah;

use App\Models\RaporEkskul;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokuNilai;
use App\Models\Rombel;
use App\Models\RombelAnggota;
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
  use JawabAjax, KonteksSekolah;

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

  /**
   * Sekolah konteks: Admin memilih lewat ?sekolah= (sesi
   * admin_sekolah_id), operator selalu sekolah PTK-nya.
   */
  private function sekolahTerpilih(Request $request): array
  {
    return [$this->sekolahKonteksAktif(), $this->daftarSekolahKonteks()];
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /**
   * Apakah sekolah+semester ini sudah punya rombel terfinalisasi?
   * Pengaturan rapor (tanggal & tempat tanda tangan) dibaca live
   * saat cetak, jadi mengubahnya sesudah ada finalisasi mengubah
   * rapor yang sudah resmi (audit menyeluruh 2026-12-03).
   */
  private function adaFinalisasiSekolahSemester(int $sekolahId, int $semesterId): bool
  {
    $rombelIds = Rombel::where('sekolah_id', $sekolahId)->pluck('id')->all();
    if ($rombelIds === []) {
      return false;
    }

    return RaporFinalisasiRombel::whereIn('rombel_id', $rombelIds)
      ->where('semester_id', $semesterId)->exists();
  }

  /**
   * Apakah query baris nilai (model bernilai anggota_rombel_id +
   * semester_id) menyentuh siswa dari rombel yang sudah
   * difinalisasi? Dipakai menjaga hapus master yang bercascade
   * ke nilai (ekskul, dimensi/subdimensi profil).
   */
  private function adaNilaiTerfinalisasi($query): bool
  {
    $baris = $query->get(['anggota_rombel_id', 'semester_id']);
    if ($baris->isEmpty()) {
      return false;
    }
    $petaRombel = RombelAnggota::whereIn('id', $baris->pluck('anggota_rombel_id')->unique()->all())
      ->pluck('rombel_id', 'id')->all();
    if ($petaRombel === []) {
      return false;
    }
    $final = RaporFinalisasiRombel::whereIn('rombel_id', array_unique(array_values($petaRombel)))
      ->get()->map(fn ($x) => $x->rombel_id . ':' . $x->semester_id)->flip()->all();
    foreach ($baris as $b) {
      $rid = $petaRombel[$b->anggota_rombel_id] ?? null;
      if ($rid !== null && isset($final[$rid . ':' . $b->semester_id])) {
        return true;
      }
    }

    return false;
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

    $pengaturanTerkunci = ($sekolah && $semester)
      ? $this->adaFinalisasiSekolahSemester((int) $sekolah->id, (int) $semester->id)
      : false;

    return view('content.rapor.pengaturan', compact(
      'sekolah', 'sekolahList', 'semester', 'pengaturan', 'dimensi', 'ekskul', 'pengaturanTerkunci'
    ));
  }

  public function simpanPengaturan(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['nullable', 'integer'],
      'semester_id' => ['required', 'integer'],
      'tanggal_rapor' => ['nullable', 'date'],
      'tempat' => ['nullable', 'string', 'max:100'],
    ]);
    // Sekolah tujuan selalu konteks pengguna: body sekolah_id
    // operator diabaikan, Admin memakainya sebagai pilihan
    // konteksnya (tersimpan di sesi).
    $data['sekolah_id'] = $this->wajibKonteksSekolahAktifId();
    if ($this->adaFinalisasiSekolahSemester((int) $data['sekolah_id'], (int) $data['semester_id'])) {
      return $this->jawabAjax($request, false, 'Pengaturan rapor tidak bisa diubah: sudah ada rombel terfinalisasi pada semester ini — tanggal & tempat rapor tercetak di rapor resmi mereka. Buka kunci finalisasi lebih dulu bila memang perlu mengubahnya.');
    }
    RaporPengaturan::updateOrCreate(
      ['sekolah_id' => $data['sekolah_id'], 'semester_id' => $data['semester_id']],
      $data
    );

    return $this->jawabAjax($request, true, 'Pengaturan rapor disimpan.');
  }

  public function storeDimensi(Request $request)
  {
    $this->pastikanAdmin();
    $data = $request->validate(['nama' => ['required', 'string', 'max:150']]);
    $data['urutan'] = RaporProfilDimensi::count();
    RaporProfilDimensi::create($data);

    return $this->jawabAjax($request, true, 'Dimensi ditambahkan.');
  }

  public function destroyDimensi(int $id)
  {
    $this->pastikanAdmin();
    $dimensi = RaporProfilDimensi::findOrFail($id);
    $subIds = $dimensi->subdimensi()->pluck('id')->all();
    if ($subIds !== [] && $this->adaNilaiTerfinalisasi(RaporKokuNilai::whereIn('subdimensi_id', $subIds))) {
      return back()->with('error', 'Dimensi ini tidak bisa dihapus: ada nilai kokurikuler milik rombel yang sudah difinalisasi yang akan ikut terhapus. Hapus hanya aman untuk dimensi yang belum bernilai final.');
    }
    $dimensi->delete();

    return back()->with('success', 'Dimensi dihapus beserta subdimensinya.');
  }

  public function storeSubdimensi(Request $request)
  {
    $this->pastikanAdmin();
    $data = $request->validate([
      'dimensi_id' => ['required', 'integer', 'exists:rapor_profil_dimensi,id'],
      'nama' => ['required', 'string', 'max:255'],
    ]);
    $data['urutan'] = RaporProfilSubdimensi::where('dimensi_id', $data['dimensi_id'])->count();
    RaporProfilSubdimensi::create($data);

    return $this->jawabAjax($request, true, 'Subdimensi ditambahkan.');
  }

  public function destroySubdimensi(int $id)
  {
    $this->pastikanAdmin();
    $sub = RaporProfilSubdimensi::findOrFail($id);
    if ($this->adaNilaiTerfinalisasi(RaporKokuNilai::where('subdimensi_id', $sub->id))) {
      return back()->with('error', 'Subdimensi ini tidak bisa dihapus: ada nilai kokurikuler milik rombel yang sudah difinalisasi yang akan ikut terhapus.');
    }
    $sub->delete();

    return back()->with('success', 'Subdimensi dihapus.');
  }

  public function storeEkskul(Request $request)
  {
    $this->pastikanAkses();
    $data = $request->validate([
      'sekolah_id' => ['nullable', 'integer'],
      'nama' => ['required', 'string', 'max:150'],
    ]);
    $data['sekolah_id'] = $this->wajibKonteksSekolahAktifId();
    $data['urutan'] = RaporEkskul::where('sekolah_id', $data['sekolah_id'])->count();
    RaporEkskul::create($data);

    return $this->jawabAjax($request, true, 'Ekstrakurikuler ditambahkan.');
  }

  public function destroyEkskul(int $id)
  {
    $this->pastikanAkses();
    $ekskul = RaporEkskul::findOrFail($id);
    $this->pastikanBarisKonteksSekolah($ekskul->sekolah_id);
    if ($this->adaNilaiTerfinalisasi(RaporNilaiEkskul::where('ekskul_id', $ekskul->id))) {
      return back()->with('error', 'Ekstrakurikuler ini tidak bisa dihapus: ada nilai ekskul milik rombel yang sudah difinalisasi yang akan ikut terhapus beserta kelas dan pesertanya.');
    }
    $ekskul->delete();

    return back()->with('success', 'Ekstrakurikuler dihapus.');
  }
}
