<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;
use App\Http\Controllers\Concerns\KonteksSekolah;

use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKelasEkskul;
use App\Models\RaporKelasEkskulPeserta;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * ERAPOR — Kelas Ekskul (Admin/Operator Sekolah).
 *
 * Pembagian peran ekstrakurikuler ala eRapor: operator mengatur
 * kelas ekskul per rombel (nama tampil, SK, jam/minggu), peserta,
 * dan pembinanya. Nilai diisi pembina lewat Nilai Ekskul.
 */
class RaporEkskulKelasController extends Controller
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

  private function muatKelas(int $id): RaporKelasEkskul
  {
    $kelas = RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])->findOrFail($id);
    $this->pastikanBarisKonteksSekolah($kelas->sekolah_id);

    return $kelas;
  }

  /** Pembina wajib PTK sekolah kelas ini. */
  private function aturanPembina(int $sekolahId): array
  {
    return ['nullable', 'integer', Rule::exists('tabel_ptk', 'id')->where(
      fn ($q) => $q->where('sekolah_id', $sekolahId)->whereNull('deleted_at')
    )];
  }


  /**
   * Kunci finalisasi untuk struktur ekskul (perintah pemilik
   * 2026-12-03): peserta dari rombel yang rapornya sudah
   * difinalisasi tidak boleh diubah keanggotaannya, dan kelas
   * ekskul yang memiliki peserta terkunci tidak boleh dihapus.
   */
  private function rombelSudahFinalisasi(int $rombelId, int $semesterId): bool
  {
    return RaporFinalisasiRombel::where('rombel_id', $rombelId)
      ->where('semester_id', $semesterId)->exists();
  }

  private function kelasTerkunci(RaporKelasEkskul $kelas): bool
  {
    $rombelIds = RombelAnggota::whereIn('id', $kelas->peserta()->pluck('anggota_rombel_id')->all())
      ->pluck('rombel_id')->unique()->all();
    if ($rombelIds === []) {
      return false;
    }

    return RaporFinalisasiRombel::whereIn('rombel_id', $rombelIds)
      ->where('semester_id', $kelas->semester_id)->exists();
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

    $kelasTerkunci = $kelasList
      ->filter(fn ($k) => $this->kelasTerkunci($k))->pluck('id')->all();

    return view('content.rapor.ekskul-kelas-index', compact(
      'sekolah', 'sekolahList', 'semester', 'kelasList', 'ekskulList', 'rombelList', 'ptkList', 'kelasTerkunci'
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
      'ekskul_id' => ['nullable', 'integer'],
      'ekskul_baru' => ['nullable', 'string', 'max:150'],
      'nama' => ['nullable', 'string', 'max:150'],
      'pembina_ptk_id' => $this->aturanPembina((int) $sekolah->id),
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
      return $this->jawabAjax($request, false, 'Pilih ekstrakurikuler dari daftar, atau tulis nama ekskul baru.');
    }
    RaporKelasEkskul::create([
      'sekolah_id' => $sekolah->id,
      'semester_id' => $semester->id,
      'ekskul_id' => $ekskul->id,
      'rombel_id' => null,
      'nama' => trim((string) ($data['nama'] ?? '')) ?: $ekskul->nama,
      'pembina_ptk_id' => $data['pembina_ptk_id'] ?: null,
      'sk' => $data['sk'] ?? null,
      'jam_per_minggu' => $data['jam_per_minggu'] ?? null,
    ]);

    return $this->jawabAjax($request, true, 'Kelas ekskul dibuat. Lanjutkan dengan mengisi anggotanya.');
  }

  public function update(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    if ($this->kelasTerkunci($kelas)) {
      return $this->jawabAjax($request, false, 'Kelas ekskul ini tidak bisa diubah: ada rombel pesertanya yang sudah difinalisasi — nama kelas tercetak di rapor mereka. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait lebih dulu.');
    }
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:150'],
      'pembina_ptk_id' => $this->aturanPembina((int) $kelas->sekolah_id),
      'sk' => ['nullable', 'string', 'max:100'],
      'jam_per_minggu' => ['nullable', 'integer', 'min:0', 'max:40'],
    ]);
    $kelas->update([
      'nama' => $data['nama'],
      'pembina_ptk_id' => $data['pembina_ptk_id'] ?: null,
      'sk' => $data['sk'] ?? null,
      'jam_per_minggu' => $data['jam_per_minggu'] ?? null,
    ]);

    return $this->jawabAjax($request, true, 'Kelas ekskul diperbarui.');
  }

  public function destroy(int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    if ($this->kelasTerkunci($kelas)) {
      return back()->with('error', 'Kelas ekskul ini tidak bisa dihapus: ada peserta dari rombel yang rapornya sudah difinalisasi. Buka kunci finalisasi rombel terkait dulu bila memang harus dihapus.');
    }
    $kelas->delete();

    return back()->with('success', 'Kelas ekskul dihapus beserta pesertanya. Nilai yang sudah terlanjur tersimpan tetap ada di data rapor siswa.');
  }

  /**
   * Halaman anggota (rancangan pemilik 2026-12-09): halaman
   * utama hanya daftar anggota dengan tombol Hapus per
   * anggota; menambah lewat modal yang memuat daftar siswa
   * per rombel tanpa muat ulang dan pilihan lintas rombel
   * terkumpul jadi satu simpanan.
   */
  public function peserta(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);

    $rombels = Rombel::where('semester_id', $kelas->semester_id)
      ->where('sekolah_id', $kelas->sekolah_id)
      ->orderBy('tingkat')->orderBy('nama_rombel')->get();

    $anggotaSaatIni = $kelas->peserta()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->get()
      ->sortBy(fn ($p) => $p->anggotaRombel?->siswa?->nama_siswa ?? '')
      ->values();

    $rombelFinalisasi = RaporFinalisasiRombel::where('semester_id', $kelas->semester_id)
      ->whereIn('rombel_id', $rombels->pluck('id')->all())
      ->pluck('rombel_id')->map(fn ($v) => (int) $v)->all();

    return view('content.rapor.ekskul-kelas-peserta', compact(
      'kelas', 'rombels', 'anggotaSaatIni', 'rombelFinalisasi'
    ));
  }

  /** JSON daftar siswa satu rombel untuk modal tambah anggota. */
  public function daftarSiswaRombel(int $id, int $rombelId)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $rombel = Rombel::where('id', $rombelId)
      ->where('sekolah_id', $kelas->sekolah_id)
      ->where('semester_id', $kelas->semester_id)
      ->firstOrFail();

    $terpilih = $kelas->peserta()->pluck('anggota_rombel_id')->all();
    // Hanya siswa AKTIF (patokan yang sama dengan daftar
    // siswa utama): siswa yang sudah mutasi/keluar/lulus
    // baris anggota rombelnya masih ada, tetapi tidak boleh
    // dipilih menjadi anggota baru.
    $siswa = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $kelas->semester_id)
      ->whereHas('siswa.registrasiTerbaru', fn ($q) => $q->where('status', 'aktif'))
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->map(fn ($a) => [
        'anggota_id' => $a->id,
        'nama' => $a->siswa?->nama_siswa ?? '-',
        'nisn' => $a->siswa?->nisn ?? '-',
        'sudah_anggota' => in_array($a->id, $terpilih, true),
      ])->values();

    return response()->json([
      'terkunci' => $this->rombelSudahFinalisasi($rombel->id, (int) $kelas->semester_id),
      'siswa' => $siswa,
    ]);
  }

  /**
   * Tambah anggota — bisa lintas rombel sekaligus karena
   * pilihan di modal terkumpul. Sifatnya hanya MENAMBAH:
   * mengeluarkan anggota memakai tombol Hapus per anggota.
   */
  public function simpanPeserta(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $dicentang = array_values(array_unique(array_map('intval', (array) $request->input('anggota_ids', []))));
    if ($dicentang === []) {
      return $this->jawabAjax($request, false, 'Belum ada siswa yang dipilih.');
    }

    $anggota = RombelAnggota::whereIn('id', $dicentang)
      ->where('semester_id', $kelas->semester_id)
      ->whereHas('rombel', fn ($q) => $q->where('sekolah_id', $kelas->sekolah_id))
      ->whereHas('siswa.registrasiTerbaru', fn ($q) => $q->where('status', 'aktif'))
      ->get();
    if ($anggota->count() !== count($dicentang)) {
      return $this->jawabAjax($request, false, 'Sebagian siswa yang dipilih tidak ditemukan di antara siswa aktif pada semester kelas ini.');
    }

    $rombelTerkunci = $anggota->pluck('rombel_id')->unique()
      ->first(fn ($rombelId) => $this->rombelSudahFinalisasi((int) $rombelId, (int) $kelas->semester_id));
    if ($rombelTerkunci !== null) {
      $namaRombel = Rombel::find($rombelTerkunci)?->nama_rombel ?? ('#' . $rombelTerkunci);
      return $this->jawabAjax($request, false, "Peserta dari rombel {$namaRombel} tidak bisa diubah: rapor rombel tersebut sudah difinalisasi. Buka kunci finalisasinya dulu bila memang perlu mengubah peserta.");
    }

    $baru = 0;
    foreach ($anggota as $a) {
      $peserta = RaporKelasEkskulPeserta::firstOrCreate([
        'kelas_ekskul_id' => $kelas->id,
        'anggota_rombel_id' => $a->id,
      ]);
      if ($peserta->wasRecentlyCreated) {
        $baru++;
      }
    }

    return $this->jawabAjax($request, true, "Anggota kelas ekskul ditambahkan: {$baru} siswa baru" . ($baru < $anggota->count() ? ' (sisanya sudah menjadi anggota)' : '') . '.');
  }

  /** Keluarkan satu anggota dari kelas ekskul (AJAX: tanpa muat ulang). */
  public function hapusPeserta(Request $request, int $id, int $pesertaId)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $peserta = $kelas->peserta()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->findOrFail($pesertaId);
    $rombelId = (int) ($peserta->anggotaRombel?->rombel_id ?? 0);
    if ($rombelId && $this->rombelSudahFinalisasi($rombelId, (int) $kelas->semester_id)) {
      $pesan = 'Anggota ini tidak bisa dikeluarkan: rapor rombelnya sudah difinalisasi. Buka kunci finalisasi rombel tersebut dulu bila memang perlu mengubah peserta.';
      if ($request->expectsJson()) {
        return response()->json(['ok' => false, 'pesan' => $pesan], 422);
      }
      return back()->with('error', $pesan);
    }
    $nama = $peserta->anggotaRombel?->siswa?->nama_siswa ?? 'Siswa';
    $peserta->delete();

    if ($request->expectsJson()) {
      return response()->json(['ok' => true, 'nama' => $nama]);
    }

    return back()->with('success', "Anggota dikeluarkan: {$nama}. Nilai ekskul yang sudah terlanjur tersimpan tetap ada di data rapor siswa.");
  }

  /** Keluarkan banyak anggota sekaligus dari daftar tercentang (AJAX). */
  public function hapusMassal(Request $request, int $id)
  {
    $this->pastikanAkses();
    $kelas = $this->muatKelas($id);
    $ids = array_values(array_unique(array_map('intval', (array) $request->input('peserta_ids', []))));
    if ($ids === []) {
      return response()->json(['ok' => false, 'pesan' => 'Belum ada anggota yang dipilih.'], 422);
    }

    $peserta = $kelas->peserta()
      ->with(['anggotaRombel.siswa', 'anggotaRombel.rombel'])
      ->whereIn('id', $ids)->get();
    if ($peserta->count() !== count($ids)) {
      return response()->json(['ok' => false, 'pesan' => 'Sebagian anggota tidak ditemukan di kelas ini.'], 422);
    }

    $terkunci = $peserta->first(fn ($p) => ($p->anggotaRombel?->rombel_id ?? 0)
      && $this->rombelSudahFinalisasi((int) $p->anggotaRombel->rombel_id, (int) $kelas->semester_id));
    if ($terkunci) {
      $namaRombel = $terkunci->anggotaRombel?->rombel?->nama_rombel ?? '-';
      return response()->json(['ok' => false, 'pesan' => "Ada anggota dari rombel {$namaRombel} yang rapornya sudah difinalisasi — keanggotaannya tidak bisa diubah. Buka kunci finalisasi rombel itu dulu, atau batalkan pilihan pada anggota tersebut."], 422);
    }

    $jumlah = $peserta->count();
    $kelas->peserta()->whereIn('id', $ids)->delete();

    return response()->json(['ok' => true, 'terhapus' => $jumlah]);
  }
}
