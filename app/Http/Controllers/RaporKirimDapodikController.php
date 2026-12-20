<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\RaporKirimDapodik;
use App\Models\RaporNilaiAkhir;
use App\Models\Rombel;
use App\Models\Sekolah;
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

  /** Sama dengan DapodikNilaiController: pembelajaran sendiri
   *  bila ada; bila tidak, pembelajaran Guru Kelas rombel untuk
   *  mapel wali kelas, guru pengampunya tidak harus wali kelas
   *  yang sama. Mapel berpembelajaran sendiri (agama, PJOK,
   *  Bahasa Inggris, Koding) tidak menumpang Guru Kelas bila
   *  gurunya bukan wali rombel itu. */
  private function mapelSendiri($master): bool
  {
    if (!$master) {
      return true;
    }
    if (($master->grup_induk ?? null) === 'AGAMA') {
      return true;
    }
    if (in_array($master->kode ?? null, ['PJOK', 'BING', 'AGM'], true)) {
      return true;
    }

    return in_array((int) ($master->kode_dapodik ?? 0), [402001000, 300210000, 500010000], true);
  }

  private function pembelajaranUntuk(Pengampu $pengampu, ?Rombel $rombel, $master = null): ?string
  {
    if ($pengampu->dapodik_id) {
      return $pengampu->dapodik_id;
    }
    if (!$rombel || !$rombel->gk_pembelajaran_id) {
      return null;
    }
    $guruDapodik = $pengampu->ptk?->dapodik_id;
    if ($rombel->gk_ptk_id && $guruDapodik && $guruDapodik === $rombel->gk_ptk_id) {
      return $rombel->gk_pembelajaran_id;
    }
    if ((int) $pengampu->ptk_id === (int) $rombel->ptk_id) {
      return $rombel->gk_pembelajaran_id;
    }
    if (!$this->mapelSendiri($master)) {
      return $rombel->gk_pembelajaran_id;
    }

    return null;
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /**
   * Sekolah konteks pemantauan (pola yang sama dengan Kartu
   * Ujian/SKHU): Admin memilih lewat ?sekolah_id= — tersimpan
   * di sesi 'admin_sekolah_id' yang dipakai bersama halaman
   * lain — peran lain memakai sekolah PTK-nya. Null hanya
   * untuk Admin yang belum memilih di antara beberapa
   * sekolah; daftarnya dikosongkan + pemilih tampil.
   */
  private function sekolahKonteksIdNullable(): ?int
  {
    $user = Auth::user();

    if ($user->hasRole('Admin')) {
      if (request()->filled('sekolah_id')) {
        session(['admin_sekolah_id' => request()->integer('sekolah_id')]);
      }

      $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;

      if (!$sekolahId && Sekolah::count() === 1) {
        $sekolahId = Sekolah::value('id');
      }

      return $sekolahId ? (int) $sekolahId : null;
    }

    return $user->ptk?->sekolah_id ? (int) $user->ptk->sekolah_id : null;
  }

  /** Daftar sekolah untuk pemilih Admin (kosong untuk peran lain). */
  private function daftarSekolahAdmin()
  {
    return Auth::user()->hasRole('Admin')
      ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
      : collect();
  }

  public function index()
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $sekolahId = $this->sekolahKonteksIdNullable();

    $daftar = [];
    if ($semester && !(Auth::user()->hasRole('Admin') && !$sekolahId)) {
      $pengampuIds = RaporNilaiAkhir::where('semester_id', $semester->id)
        ->where('status', 'final')
        ->whereNotNull('nilai_akhir')
        ->whereNotNull('pengampu_id')
        ->distinct()
        ->pluck('pengampu_id');
      $kirimIdx = RaporKirimDapodik::whereIn('pengampu_id', $pengampuIds)
        ->get()->keyBy('pengampu_id');

      foreach (Pengampu::with(['rombel', 'ptk', 'cabangMaster'])
        ->whereIn('id', $pengampuIds)
        ->when($sekolahId, fn ($q) => $q->whereHas('rombel', fn ($r) => $r->where('sekolah_id', $sekolahId)))
        ->get() as $pengampu) {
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
        // Cabang seni pilihan guru menentukan nama & kode
        // mapel yang ditampilkan sebagai kesiapan kirim.
        $master = $pengampu->cabangMaster ?? $master;
        $kurang = [];
        if (!$this->pembelajaranUntuk($pengampu, $pengampu->rombel, $master)) {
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

    return view('content.rapor.kirim-dapodik', compact('semester', 'daftar') + [
      'daftarSekolah' => $this->daftarSekolahAdmin(),
      'sekolahId' => $sekolahId,
    ]);
  }
}
