<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;
use App\Http\Controllers\Concerns\KonteksSekolah;

use App\Models\Ptk;
use App\Models\RaporKokuKelompok;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokuKelompokAnggota;
use App\Models\RaporKokuNilai;
use App\Models\RaporKokurikulerNarasi;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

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
  use JawabAjax, KonteksSekolah;

  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /**
   * Sekolah konteks: Admin memilih lewat ?sekolah= (sesi
   * admin_sekolah_id), operator selalu sekolah PTK-nya —
   * parameter sekolah tidak mengalahkan operator, dan
   * daftar pemilihnya hanya berisi sekolahnya sendiri.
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

  private function muatKelompok(int $id): RaporKokuKelompok
  {
    $kelompok = RaporKokuKelompok::with('koordinator')->findOrFail($id);
    $this->pastikanBarisKonteksSekolah($kelompok->sekolah_id);

    return $kelompok;
  }

  /** Koordinator wajib PTK sekolah kelompok ini. */
  private function aturanKoordinator(int $sekolahId): array
  {
    return ['nullable', 'integer', Rule::exists('tabel_ptk', 'id')->where(
      fn ($q) => $q->where('sekolah_id', $sekolahId)->whereNull('deleted_at')
    )];
  }


  /**
   * Kunci finalisasi untuk struktur kokurikuler (perintah
   * pemilik 2026-12-03): rombel yang rapornya sudah difinalisasi
   * tidak boleh diubah keanggotaannya, dan kelompok yang memiliki
   * anggota dari rombel terkunci tidak boleh dihapus (hapus
   * kelompok menghapus nilai koku siswa di dalamnya).
   */
  private function rombelSudahFinalisasi(int $rombelId, int $semesterId): bool
  {
    return RaporFinalisasiRombel::where('rombel_id', $rombelId)
      ->where('semester_id', $semesterId)->exists();
  }

  private function kelompokTerkunci(RaporKokuKelompok $kelompok): bool
  {
    $rombelIds = RombelAnggota::whereIn('id', $kelompok->anggota()->pluck('anggota_rombel_id')->all())
      ->pluck('rombel_id')->unique()->all();
    if ($rombelIds === []) {
      return false;
    }

    return RaporFinalisasiRombel::whereIn('rombel_id', $rombelIds)
      ->where('semester_id', $kelompok->semester_id)->exists();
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

    $kelompokTerkunci = $kelompoks
      ->filter(fn ($k) => $this->kelompokTerkunci($k))->pluck('id')->all();

    return view('content.rapor.koku-kelompok-index', compact(
      'sekolah', 'sekolahList', 'semester', 'kelompoks', 'ptkList', 'kelompokTerkunci'
    ));
  }

  public function store(Request $request)
  {
    $this->pastikanAkses();
    [$sekolah] = $this->sekolahTerpilih($request);
    $semester = $this->semesterAktif();
    if (!$sekolah || !$semester) {
      return $this->jawabAjax($request, false, 'Sekolah/semester aktif tidak ditemukan.');
    }
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'koordinator_ptk_id' => $this->aturanKoordinator((int) $sekolah->id),
    ]);
    RaporKokuKelompok::create([
      'sekolah_id' => $sekolah->id,
      'semester_id' => $semester->id,
      'nama' => $data['nama'],
      'koordinator_ptk_id' => $data['koordinator_ptk_id'] ?: null,
    ]);

    return $this->jawabAjax($request, true, 'Kelompok kokurikuler dibuat. Lanjutkan dengan mengisi anggotanya.');
  }

  public function update(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'koordinator_ptk_id' => $this->aturanKoordinator((int) $kelompok->sekolah_id),
    ]);
    $kelompok->update([
      'nama' => $data['nama'],
      'koordinator_ptk_id' => $data['koordinator_ptk_id'] ?: null,
    ]);

    return $this->jawabAjax($request, true, 'Kelompok kokurikuler diperbarui.');
  }

  public function destroy(int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    if ($this->kelompokTerkunci($kelompok)) {
      return back()->with('error', 'Kelompok ini tidak bisa dihapus: ada rombel anggotanya yang rapornya sudah difinalisasi, dan menghapus kelompok akan menghapus nilai kokurikuler siswanya. Buka kunci finalisasi rombel terkait dulu bila memang harus dihapus.');
    }
    $anggotaBernilai = RaporKokuNilai::whereIn(
      'kegiatan_id', $kelompok->kegiatan()->pluck('id')->all()
    )->pluck('anggota_rombel_id')->all();
    $kelompok->delete();
    RaporKokurikulerNarasi::tandaiNilaiBerubah($anggotaBernilai, (int) $kelompok->semester_id);

    return back()->with('success', 'Kelompok kokurikuler dihapus beserta kegiatan & nilainya.');
  }

  /** Halaman anggota: daftar anggota saat ini + modal tambah. */
  public function anggota(int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);

    $rombels = Rombel::where('semester_id', $kelompok->semester_id)
      ->where('sekolah_id', $kelompok->sekolah_id)
      ->orderBy('tingkat')->orderBy('nama_rombel')->get();
    $anggotaSaatIni = $kelompok->anggota()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->get()
      ->sortBy(fn ($ka) => $ka->anggotaRombel?->siswa?->nama_siswa ?? '')
      ->values();
    $rombelFinalisasi = RaporFinalisasiRombel::where('semester_id', $kelompok->semester_id)
      ->whereIn('rombel_id', $rombels->pluck('id')->all())
      ->pluck('rombel_id')->all();

    return view('content.rapor.koku-kelompok-anggota', compact(
      'kelompok', 'rombels', 'anggotaSaatIni', 'rombelFinalisasi'
    ));
  }

  /** Daftar siswa satu rombel untuk modal tambah anggota (JSON). */
  public function daftarSiswaRombel(int $id, int $rombelId)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $rombel = Rombel::where('id', $rombelId)
      ->where('sekolah_id', $kelompok->sekolah_id)
      ->where('semester_id', $kelompok->semester_id)
      ->firstOrFail();

    $terpilih = $kelompok->anggota()->pluck('anggota_rombel_id')->all();
    $siswa = RombelAnggota::with('siswa.registrasiTerbaru')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $kelompok->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values()
      ->map(fn ($a) => [
        'anggota_id' => $a->id,
        'nama' => $a->siswa?->nama_siswa ?? '-',
        'nisn' => $a->siswa?->nisn ?? '-',
        'sudah_anggota' => in_array($a->id, $terpilih, true),
        'aktif' => ($a->siswa?->registrasiTerbaru?->status ?? null) === 'aktif',
      ])->all();

    return response()->json([
      'terkunci' => $this->rombelSudahFinalisasi((int) $rombel->id, (int) $kelompok->semester_id),
      'siswa' => $siswa,
    ]);
  }

  /**
   * Tambah anggota dari modal: siswa boleh berasal dari banyak
   * rombel sekaligus (pilihan menumpuk lintas rombel di sisi
   * klien). Sifatnya HANYA menambah — mengeluarkan anggota
   * memakai tombol Hapus per anggota. Siswa yang sudah tidak
   * aktif tidak bisa ditambah (patokan daftar siswa utama).
   */
  public function simpanAnggota(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $dicentang = array_values(array_unique(array_map('intval', (array) $request->input('anggota_ids', []))));
    if ($dicentang === []) {
      return $this->jawabAjax($request, false, 'Belum ada siswa yang dipilih.');
    }

    $anggota = RombelAnggota::with('rombel')
      ->whereIn('id', $dicentang)
      ->where('semester_id', $kelompok->semester_id)
      ->whereHas('rombel', fn ($q) => $q->where('sekolah_id', $kelompok->sekolah_id))
      ->whereHas('siswa.registrasiTerbaru', fn ($q) => $q->where('status', 'aktif'))
      ->get();
    if ($anggota->count() !== count($dicentang)) {
      return $this->jawabAjax($request, false, 'Sebagian siswa yang dipilih tidak ditemukan di antara siswa aktif pada semester kelompok ini.');
    }

    $terkunci = $anggota->first(fn ($a) => $this->rombelSudahFinalisasi((int) $a->rombel_id, (int) $kelompok->semester_id));
    if ($terkunci) {
      $namaRombel = $terkunci->rombel?->nama_rombel ?? '-';
      return $this->jawabAjax($request, false, "Ada siswa dari rombel {$namaRombel} yang rapornya sudah difinalisasi — anggota dari rombel itu tidak bisa diubah. Buka kunci finalisasi rombel tersebut dulu.");
    }

    $baru = 0;
    foreach ($anggota as $a) {
      $baris = RaporKokuKelompokAnggota::firstOrCreate([
        'kelompok_id' => $kelompok->id,
        'anggota_rombel_id' => $a->id,
      ]);
      if ($baris->wasRecentlyCreated) {
        $baru++;
      }
    }

    $pesan = $baru > 0
      ? "{$baru} anggota baru ditambahkan ke kelompok ini."
      : 'Tidak ada anggota baru — semua siswa yang dipilih sudah menjadi anggota.';
    return $this->jawabAjax($request, true, $pesan);
  }

  /** Keluarkan satu anggota dari kelompok (AJAX: tanpa muat ulang). */
  public function hapusAnggota(Request $request, int $id, int $anggotaId)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $anggota = $kelompok->anggota()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->findOrFail($anggotaId);
    $rombelId = (int) ($anggota->anggotaRombel?->rombel_id ?? 0);
    if ($rombelId && $this->rombelSudahFinalisasi($rombelId, (int) $kelompok->semester_id)) {
      $pesan = 'Anggota ini tidak bisa dikeluarkan: rapor rombelnya sudah difinalisasi. Buka kunci finalisasi rombel tersebut dulu bila memang perlu mengubah anggota.';
      if ($request->expectsJson()) {
        return response()->json(['ok' => false, 'pesan' => $pesan], 422);
      }
      return back()->with('error', $pesan);
    }
    $nama = $anggota->anggotaRombel?->siswa?->nama_siswa ?? 'Siswa';
    $anggota->delete();

    if ($request->expectsJson()) {
      return response()->json(['ok' => true, 'nama' => $nama]);
    }

    return back()->with('success', "Anggota dikeluarkan: {$nama}. Nilai kokurikuler yang sudah terlanjur tersimpan tetap ada di data rapor siswa.");
  }

  /** Keluarkan banyak anggota sekaligus dari daftar tercentang (AJAX). */
  public function hapusMassal(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelompok = $this->muatKelompok($id);
    $ids = array_values(array_unique(array_map('intval', (array) $request->input('anggota_ids', []))));
    if ($ids === []) {
      return response()->json(['ok' => false, 'pesan' => 'Belum ada anggota yang dipilih.'], 422);
    }

    $anggota = $kelompok->anggota()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->whereIn('id', $ids)->get();
    if ($anggota->count() !== count($ids)) {
      return response()->json(['ok' => false, 'pesan' => 'Sebagian anggota tidak ditemukan di kelompok ini.'], 422);
    }

    $terkunci = $anggota->first(fn ($a) => ($a->anggotaRombel?->rombel_id ?? 0)
      && $this->rombelSudahFinalisasi((int) $a->anggotaRombel->rombel_id, (int) $kelompok->semester_id));
    if ($terkunci) {
      $namaRombel = $terkunci->anggotaRombel?->rombel?->nama_rombel ?? '-';
      return response()->json(['ok' => false, 'pesan' => "Ada anggota dari rombel {$namaRombel} yang rapornya sudah difinalisasi — keanggotaannya tidak bisa diubah. Buka kunci finalisasi rombel itu dulu, atau batalkan pilihan pada anggota tersebut."], 422);
    }

    $jumlah = $anggota->count();
    $kelompok->anggota()->whereIn('id', $ids)->delete();

    return response()->json(['ok' => true, 'terhapus' => $jumlah]);
  }
}
