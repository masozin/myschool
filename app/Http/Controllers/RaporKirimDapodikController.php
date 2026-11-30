<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\RaporKirimDapodik;
use App\Models\RaporNilaiAkhir;
use App\Models\Semester;
use Illuminate\Support\Facades\Auth;

/**
 * ERAPOR Fase 2 — halaman pantau "Kirim ke Dapodik".
 *
 * Menampilkan per pengampu pada semester terpilih: jumlah nilai
 * FINAL, kesiapan jembatan Dapodik (GUID pembelajaran/rombel,
 * kode mapel, GUID anggota), dan status kirim terakhir yang
 * dilaporkan agen. Pengiriman sendiri dilakukan agen di
 * komputer sekolah (perintah kirim-nilai), bukan dari halaman ini.
 */
class RaporKirimDapodikController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  public function index()
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();

    $daftar = [];
    if ($semester) {
      $pengampuIds = RaporNilaiAkhir::where('semester_id', $semester->id)
        ->where('status', 'final')
        ->whereNotNull('nilai_akhir')
        ->whereNotNull('pengampu_id')
        ->distinct()
        ->pluck('pengampu_id');
      $kirimIdx = RaporKirimDapodik::whereIn('pengampu_id', $pengampuIds)
        ->get()->keyBy('pengampu_id');

      foreach (Pengampu::with(['rombel', 'ptk'])->whereIn('id', $pengampuIds)->get() as $pengampu) {
        $barisNilai = RaporNilaiAkhir::with(['anggotaRombel', 'mapelMaster'])
          ->where('pengampu_id', $pengampu->id)
          ->where('semester_id', $semester->id)
          ->where('status', 'final')
          ->whereNotNull('nilai_akhir')
          ->get();
        if ($barisNilai->isEmpty()) {
          continue;
        }
        $master = $barisNilai->first()?->mapelMaster;
        $kurang = [];
        if (!$pengampu->dapodik_id) {
          $kurang[] = 'GUID pembelajaran';
        }
        if (!$pengampu->rombel?->dapodik_id) {
          $kurang[] = 'GUID rombel';
        }
        if (!$master?->kode_dapodik) {
          $kurang[] = 'kode mapel';
        }
        $anggotaKurang = $barisNilai->filter(fn ($na) => !$na->anggotaRombel?->dapodik_id)->count();
        if ($anggotaKurang > 0) {
          $kurang[] = $anggotaKurang . ' siswa tanpa GUID anggota';
        }
        $kirim = $kirimIdx->get($pengampu->id);
        $daftar[] = [
          'rombel' => $pengampu->rombel?->nama_rombel ?? '-',
          'mapel' => $master?->nama ?? '-',
          'guru' => $pengampu->ptk?->nama_ptk ?? '-',
          'jumlah' => $barisNilai->count(),
          'kurang' => $kurang,
          'status' => $kirim?->status ?? 'belum',
          'jumlah_terkirim' => $kirim?->jumlah_terkirim ?? 0,
          'terakhir' => $kirim?->terakhir_kirim_at,
          'pesan' => $kirim?->pesan,
          'kkm' => $kirim?->kkm_kognitif,
        ];
      }
      usort($daftar, fn ($a, $b) => [$a['rombel'], $a['mapel']] <=> [$b['rombel'], $b['mapel']]);
    }

    return view('content.rapor.kirim-dapodik', compact('semester', 'daftar'));
  }
}
