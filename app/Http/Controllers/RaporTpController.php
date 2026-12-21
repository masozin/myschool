<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;
use App\Http\Controllers\Concerns\KonteksSekolah;

use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporTp;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Support\TeksCapaian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Bank Tujuan Pembelajaran (eRapor Fase 1A, diperbarui Perbaikan #1).
 *
 * TP kini PER TINGKAT: bank dikelompokkan mapel master + tingkat +
 * semester_ke (1 Ganjil / 2 Genap); fase diturunkan dari tingkat.
 * TP lama tanpa tingkat tetap tampil dan berlaku untuk semua
 * tingkat dalam fasenya (keserasian mundur).
 *
 * Yang MENGELOLA TP hanyalah guru pengampu mapel itu sendiri.
 * Admin/operator dapat membuka halaman ini untuk MELIHAT (dengan
 * saringan tingkat dsb.) tetapi tidak dapat mengubah isinya.
 * Setiap TP punya TEKS lengkap dan RINGKASAN: ringkasan inilah
 * bahan kalimat deskripsi capaian di rapor.
 */
class RaporTpController extends Controller
{
  use JawabAjax, KonteksSekolah;

  private function pastikanLihat(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /** Kelola (tambah/ubah/hapus/salin) hanya oleh guru pengampu mapelnya. */
  private function pastikanKelola(int $mapelMasterId): void
  {
    if (!Auth::user()->hasRole('Guru')
      || !in_array($mapelMasterId, $this->masterSaya(), true)) {
      abort(403, 'TP hanya dapat dikelola oleh guru pengampu mapel ini.');
    }
  }

  /**
   * Bank TP milik sekolah konteks pengguna: guru memakai
   * sekolah PTK-nya, Admin sekolah pilihan konteksnya —
   * bukan lagi sekolah pertama untuk semua orang.
   */
  private function sekolahUtama(): ?Sekolah
  {
    return $this->sekolahKonteksAktif();
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /** Master mapel yang diampu akun ini pada semester aktif. */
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
      ->where('sekolah_id', $this->konteksSekolahAktifId() ?? 0)
      ->where('semester_id', $semester->id)
      ->whereIn('ptk_id', $ptkIds)
      ->get()
      ->map(fn ($p) => $p->mapping?->mapel_master_id)
      ->filter()
      ->unique()
      ->values()
      ->all();
  }

  /** Tingkat rombel yang diampu akun ini pada semester aktif. */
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
      ->where('sekolah_id', $this->konteksSekolahAktifId() ?? 0)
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

  /**
   * Master yang diampu di sekolah ini pada semester aktif (untuk
   * tampilan admin/operator) — daftar pendek, bebas nama kembar.
   */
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

  private function faseDariTingkat(int $tingkat): string
  {
    return match (true) {
      $tingkat <= 2 => 'A',
      $tingkat <= 4 => 'B',
      default => 'C',
    };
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
    $adalahGuru = $user->hasRole('Guru');

    if ($adalahGuru) {
      // Tampilan GURU (Perbaikan #2): tanpa panel saringan. Tabel
      // memuat semua TP mapel yang diampunya pada semester aktif,
      // semua tingkat; pilihan mapel/kelas pindah ke modal Tambah.
      $masterIds = $this->masterSaya();
      $masters = MapelMaster::whereIn('id', $masterIds)
        ->orderBy('nama')
        ->get(['id', 'nama', 'nama_singkat', 'sekolah_id']);
      $semesterKe = $this->semesterKeAktif();
      $tingkatPilihan = $this->tingkatSaya();

      $tps = RaporTp::with('mapelMaster')
        ->where('sekolah_id', $sekolah?->id)
        ->whereIn('mapel_master_id', $masterIds)
        ->where('semester_ke', $semesterKe)
        ->orderBy('mapel_master_id')->orderBy('tingkat')->orderBy('urutan')->orderBy('id')
        ->get();

      return view('content.rapor.tp', [
        'untukGuru' => true,
        'sekolah' => $sekolah,
        'masters' => $masters,
        'tingkatPilihan' => $tingkatPilihan,
        'semesterKe' => $semesterKe,
        'tps' => $tps,
        'bisaKelola' => $masterIds !== [],
      ]);
    }

    // Tampilan PEMANTAU (admin/operator): dengan panel saringan.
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
    $fase = $this->faseDariTingkat($tingkat);

    $tps = RaporTp::where('sekolah_id', $sekolah?->id)
      ->where('mapel_master_id', $mapelId)
      ->where('semester_ke', $semesterKe)
      ->where(fn ($q) => $q->where('tingkat', $tingkat)->orWhereNull('tingkat'))
      ->orderBy('urutan')->orderBy('id')
      ->get();

    return view('content.rapor.tp', compact(
      'sekolah', 'masters', 'mapelId', 'tingkat', 'fase', 'semesterKe', 'tps'
    ) + ['untukGuru' => false, 'bisaKelola' => false]);
  }

  public function store(Request $request)
  {
    $data = $request->validate([
      'sekolah_id' => ['nullable', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'tingkat' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_ke' => ['required', 'in:1,2'],
      'teks' => ['required', 'string', 'max:500'],
      'ringkasan' => ['required', 'string', 'max:500'],
    ]);
    // Bank tujuan selalu sekolah konteks; sekolah_id body
    // yang berbeda untuk non-Admin diabaikan.
    $data['sekolah_id'] = $this->wajibKonteksSekolahAktifId();
    $this->pastikanKelola((int) $data['mapel_master_id']);
    // Sanitasi tempelan sama seperti target capaian sumatif.
    $data['teks'] = TeksCapaian::bersihkan($data['teks']);
    $data['ringkasan'] = TeksCapaian::bersihkan($data['ringkasan']);
    $data['fase'] = $this->faseDariTingkat((int) $data['tingkat']);
    $data['urutan'] = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('tingkat', $data['tingkat'])
      ->where('semester_ke', $data['semester_ke'])
      ->count();
    RaporTp::create($data);

    return $this->jawabAjax($request, true, 'Tujuan Pembelajaran ditambahkan.');
  }

  public function update(Request $request, int $id)
  {
    $tp = RaporTp::where('sekolah_id', $this->wajibKonteksSekolahAktifId())->findOrFail($id);
    $this->pastikanKelola((int) $tp->mapel_master_id);
    $data = $request->validate([
      'teks' => ['required', 'string', 'max:500'],
      'ringkasan' => ['required', 'string', 'max:500'],
      'urutan' => ['required', 'integer', 'min:0'],
    ]);
    $data['teks'] = TeksCapaian::bersihkan($data['teks']);
    $data['ringkasan'] = TeksCapaian::bersihkan($data['ringkasan']);
    $tp->update($data);

    return $this->jawabAjax($request, true, 'Tujuan Pembelajaran diperbarui.');
  }

  public function destroy(int $id)
  {
    $tp = RaporTp::where('sekolah_id', $this->wajibKonteksSekolahAktifId())->findOrFail($id);
    $this->pastikanKelola((int) $tp->mapel_master_id);
    $tp->delete();

    return back()->with('success', 'Tujuan Pembelajaran dihapus. Nilai formatif yang sudah menunjuk TP ini tidak ikut terhapus (tautannya dilepas).');
  }

  /** Salin bank TP antar tingkat/semester untuk mapel yang sama. */
  public function salin(Request $request)
  {
    $data = $request->validate([
      'sekolah_id' => ['nullable', 'integer'],
      'mapel_master_id' => ['required', 'integer'],
      'tingkat_sumber' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_sumber' => ['required', 'in:1,2'],
      'tingkat_tujuan' => ['required', 'integer', 'min:1', 'max:6'],
      'semester_tujuan' => ['required', 'in:1,2'],
    ]);
    $data['sekolah_id'] = $this->wajibKonteksSekolahAktifId();
    $this->pastikanKelola((int) $data['mapel_master_id']);

    $sumber = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('semester_ke', $data['semester_sumber'])
      ->where(fn ($q) => $q->where('tingkat', (int) $data['tingkat_sumber'])->orWhereNull('tingkat'))
      ->orderBy('urutan')->orderBy('id')
      ->get();
    $teksAda = RaporTp::where('sekolah_id', $data['sekolah_id'])
      ->where('mapel_master_id', $data['mapel_master_id'])
      ->where('tingkat', (int) $data['tingkat_tujuan'])
      ->where('semester_ke', (int) $data['semester_tujuan'])
      ->pluck('teks')->all();

    $tersalin = 0;
    foreach ($sumber as $tp) {
      if (in_array($tp->teks, $teksAda, true)) {
        continue;
      }
      RaporTp::create([
        'sekolah_id' => $data['sekolah_id'],
        'mapel_master_id' => $data['mapel_master_id'],
        'fase' => $this->faseDariTingkat((int) $data['tingkat_tujuan']),
        'tingkat' => (int) $data['tingkat_tujuan'],
        'semester_ke' => (int) $data['semester_tujuan'],
        'urutan' => $tp->urutan,
        'teks' => $tp->teks,
        'ringkasan' => $tp->ringkasan,
      ]);
      $tersalin++;
    }

    return $this->jawabAjax($request, true, "Penyalinan selesai: {$tersalin} TP disalin ({$sumber->count()} TP sumber).");
  }
}
