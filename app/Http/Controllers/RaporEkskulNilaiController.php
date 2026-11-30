<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\RaporKelasEkskul;
use App\Models\RaporNilaiEkskul;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * ERAPOR — Nilai Ekskul (Pembina Ekskul).
 *
 * Guru yang ditunjuk operator sebagai pembina kelas ekskul
 * mengisi predikat (SB/B/C/K) dan keterangan tiap peserta.
 * Nilai tersimpan di rapor_nilai_ekskul — tabel yang sama yang
 * dibaca Rapor Kelas & cetak rapor (cetak menampilkan nama
 * ekskul + keterangan).
 */
class RaporEkskulNilaiController extends Controller
{
  private function semesterAktif(): ?Semester
  {
    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function ptkSaya(): ?Ptk
  {
    return Ptk::where('user_id', Auth::id())->first();
  }

  /** Kelas ekskul hanya dapat dibuka pembinanya sendiri. */
  private function muatKelas(int $id): RaporKelasEkskul
  {
    $ptk = $this->ptkSaya();
    $kelas = RaporKelasEkskul::with(['ekskul', 'rombel', 'pembina'])->findOrFail($id);
    if (!$ptk || (int) $kelas->pembina_ptk_id !== (int) $ptk->id) {
      abort(403, 'Kelas ekskul ini bukan kelas yang Anda bina.');
    }

    return $kelas;
  }

  /** Peserta kelas terurut nama siswa. */
  private function pesertaKelas(RaporKelasEkskul $kelas)
  {
    return $kelas->peserta()
      ->with('anggotaRombel.siswa')
      ->get()
      ->map(fn ($p) => $p->anggotaRombel)
      ->filter()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
  }

  public function index()
  {
    $semester = $this->semesterAktif();
    $ptk = $this->ptkSaya();
    $kelasList = collect();
    if ($ptk && $semester) {
      $kelasList = RaporKelasEkskul::with(['ekskul', 'rombel'])
        ->withCount('peserta')
        ->where('pembina_ptk_id', $ptk->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();
    }

    return view('content.rapor.ekskul-nilai-index', compact('semester', 'ptk', 'kelasList'));
  }

  public function grid(int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    // Nilai lama (diisi wali kelas sebelum modul ini, tanpa penanda
    // kelas) tetap tampil; baris berpenanda kelas kelas ini menang.
    $nilai = RaporNilaiEkskul::where('ekskul_id', $kelas->ekskul_id)
      ->where('semester_id', $kelas->semester_id)
      ->whereIn('anggota_rombel_id', $peserta->pluck('id')->all())
      ->get()
      ->sortBy(fn ($n) => $n->kelas_ekskul_id === null ? 0 : 1)
      ->keyBy('anggota_rombel_id');
    $predikatList = RaporNilaiEkskul::PREDIKAT;

    return view('content.rapor.ekskul-nilai-grid', compact('kelas', 'peserta', 'nilai', 'predikatList'));
  }

  public function simpan(Request $request, int $kelasId)
  {
    $kelas = $this->muatKelas($kelasId);
    $peserta = $this->pesertaKelas($kelas);
    $isianPredikat = (array) $request->input('predikat', []);
    $isianKet = (array) $request->input('keterangan', []);

    DB::transaction(function () use ($kelas, $peserta, $isianPredikat, $isianKet) {
      foreach ($peserta as $a) {
        $p = $isianPredikat[$a->id] ?? '';
        $ket = trim((string) ($isianKet[$a->id] ?? ''));
        if (!array_key_exists($p, RaporNilaiEkskul::PREDIKAT) && $ket === '') {
          RaporNilaiEkskul::where('anggota_rombel_id', $a->id)
            ->where('ekskul_id', $kelas->ekskul_id)
            ->where('semester_id', $kelas->semester_id)->delete();
          continue;
        }
        RaporNilaiEkskul::updateOrCreate(
          [
            'anggota_rombel_id' => $a->id,
            'ekskul_id' => $kelas->ekskul_id,
            'semester_id' => $kelas->semester_id,
          ],
          [
            'sekolah_id' => $kelas->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'kelas_ekskul_id' => $kelas->id,
            'predikat' => array_key_exists($p, RaporNilaiEkskul::PREDIKAT) ? $p : null,
            'keterangan' => $ket === '' ? null : $ket,
          ]
        );
      }
    });

    return back()->with('success', 'Nilai ekskul disimpan. Keterangan inilah yang tampil di rapor siswa.');
  }
}
