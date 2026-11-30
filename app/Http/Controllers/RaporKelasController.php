<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\Presensi;
use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporKokurikuler;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporNilaiKokurikuler;
use App\Models\RaporPelengkap;
use App\Models\RaporProfilDimensi;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Rapor Kelas (eRapor Fase 1C) — ruang kerja wali kelas:
 * kegiatan & nilai kokurikuler, nilai ekstrakurikuler, catatan
 * wali, kenaikan, timpaan ketidakhadiran, dan finalisasi nilai
 * akhir rombelnya. Guru hanya mengakses rombel bimbingannya
 * (rombel.ptk_id = PTK milik akunnya); Admin/Operator semua.
 */
class RaporKelasController extends Controller
{
  /** Daftar predikat kokurikuler (teks bebas tersimpan apa adanya). */
  public const PREDIKAT_KOKU = ['Mulai Berkembang', 'Berkembang', 'Cakap', 'Mahir'];

  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru', 'Kepala Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /**
   * Perbaikan Rapor #1: yang MENGISI rapor kelas (kokurikuler, ekskul,
   * catatan, finalisasi) hanyalah wali kelasnya sendiri. Admin,
   * operator, dan kepala sekolah hanya memantau.
   */
  private function adalahWali(Rombel $rombel): bool
  {
    return Auth::user()->hasRole('Guru')
      && in_array($rombel->ptk_id, $this->ptkSaya(), true);
  }

  private function pastikanWali(Rombel $rombel): void
  {
    if (!$this->adalahWali($rombel)) {
      abort(403, 'Hanya wali kelas rombel ini yang dapat mengisi dan mengubah datanya.');
    }
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function ptkSaya(): array
  {
    return Ptk::where('user_id', Auth::id())->pluck('id')->all();
  }

  private function rombelTerlihat(?Semester $semester)
  {
    if (!$semester) {
      return collect();
    }
    $q = Rombel::with('ptk')->where('semester_id', $semester->id);
    $user = Auth::user();
    if ($user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      $q->whereIn('ptk_id', $this->ptkSaya());
    }

    return $q->orderBy('tingkat')->orderBy('nama_rombel')->get();
  }

  private function ambilRombel(int $rombelId, ?Semester $semester): Rombel
  {
    $rombel = $this->rombelTerlihat($semester)->firstWhere('id', $rombelId);
    if (!$rombel) {
      abort(404, 'Rombel tidak ditemukan atau bukan bimbingan Anda.');
    }

    return $rombel;
  }

  private function anggota(Rombel $rombel)
  {
    return RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
  }

  public function index()
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombels = $this->rombelTerlihat($semester);

    $ringkasan = [];
    foreach ($rombels as $r) {
      $anggotaIds = RombelAnggota::where('rombel_id', $r->id)
        ->where('semester_id', $r->semester_id)->pluck('id');
      $na = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
        ->selectRaw('status, count(*) as jml')->groupBy('status')->pluck('jml', 'status');
      $ringkasan[$r->id] = [
        'siswa' => $anggotaIds->count(),
        'draf' => (int) ($na['draf'] ?? 0),
        'final' => (int) ($na['final'] ?? 0),
        'bisa_isi' => $this->adalahWali($r),
        'kelas_akhir' => $this->kelasAkhir($r),
      ];
    }

    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';

    return view('content.rapor.kelas-index', compact('semester', 'rombels', 'ringkasan', 'semesterGenap'));
  }

  /** Konteks halaman lengkapi: semua data pelengkap satu rombel. */
  /** Rombel ini kelas akhir jenjangnya? (SD/MI 6, SMP/MTs 9, SMA/MA/SMK 12). */
  private function kelasAkhir(Rombel $rombel): bool
  {
    $jenjang = strtoupper(trim((string) (Sekolah::find($rombel->sekolah_id)->jenjang ?? '')));
    $akhir = ['SD' => 6, 'MI' => 6, 'SMP' => 9, 'MTS' => 9, 'SMA' => 12, 'MA' => 12, 'SMK' => 12, 'MAK' => 12][$jenjang] ?? 6;

    return (int) $rombel->tingkat === $akhir;
  }

  /** Konteks halaman pelengkap per bagian: anggota + pelengkap tersimpan + hitungan presensi. */
  private function konteksPelengkap(Rombel $rombel): array
  {
    $anggota = $this->anggota($rombel);
    $anggotaIds = $anggota->pluck('id')->all();

    $pelengkap = RaporPelengkap::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->get()->keyBy('anggota_rombel_id');

    // Ketidakhadiran terhitung dari presensi (per siswa, semester ini).
    $hadirHitung = [];
    foreach ($anggota as $a) {
      $baris = Presensi::where('siswa_id', $a->siswa_id)
        ->where('semester_id', $rombel->semester_id)
        ->selectRaw('status, count(*) as jml')->groupBy('status')->pluck('jml', 'status');
      $hadirHitung[$a->id] = [
        'sakit' => (int) ($baris['sakit'] ?? 0),
        'izin' => (int) ($baris['izin'] ?? 0),
        'alpa' => (int) ($baris['alpa'] ?? 0),
      ];
    }

    return compact('anggota', 'pelengkap', 'hadirHitung');
  }

  /** Halaman isi kehadiran satu rombel (daftar siswa + kolom Sakit/Izin/Alpa). */
  public function kehadiran(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $bolehUbah = $this->adalahWali($rombel);

    return view('content.rapor.kelas-kehadiran', array_merge(
      compact('semester', 'rombel', 'bolehUbah'),
      $this->konteksPelengkap($rombel)
    ));
  }

  /** Halaman isi catatan wali kelas satu rombel. */
  public function catatan(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $bolehUbah = $this->adalahWali($rombel);

    return view('content.rapor.kelas-catatan', array_merge(
      compact('semester', 'rombel', 'bolehUbah'),
      $this->konteksPelengkap($rombel)
    ));
  }

  /** Halaman keputusan kenaikan — hanya semester genap & bukan kelas akhir. */
  public function kenaikan(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    if (strtolower((string) ($semester->semester ?? '')) !== 'genap' || $this->kelasAkhir($rombel)) {
      return redirect()->route('rapor.kelas')
        ->with('error', 'Kenaikan kelas hanya untuk rombel bukan kelas akhir pada semester genap.');
    }
    $bolehUbah = $this->adalahWali($rombel);

    return view('content.rapor.kelas-kenaikan', array_merge(
      compact('semester', 'rombel', 'bolehUbah'),
      $this->konteksPelengkap($rombel)
    ));
  }

  /** Halaman keputusan kelulusan — hanya kelas akhir pada semester genap. */
  public function kelulusan(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    if (strtolower((string) ($semester->semester ?? '')) !== 'genap' || !$this->kelasAkhir($rombel)) {
      return redirect()->route('rapor.kelas')
        ->with('error', 'Kelulusan hanya untuk kelas akhir pada semester genap.');
    }
    $bolehUbah = $this->adalahWali($rombel);

    return view('content.rapor.kelas-kelulusan', array_merge(
      compact('semester', 'rombel', 'bolehUbah'),
      $this->konteksPelengkap($rombel)
    ));
  }

  public function simpanPelengkap(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $anggota = $this->anggota($rombel)->keyBy('id');

    DB::transaction(function () use ($request, $rombel, $anggota) {
      foreach ((array) $request->input('lengkap', []) as $anggotaId => $isi) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a || !is_array($isi)) {
          continue;
        }
        $angka = fn ($v) => ($v === null || $v === '') ? null : max(0, (int) $v);
        $teks = fn ($v) => trim((string) ($v ?? '')) === '' ? null : trim((string) $v);
        // Hanya kolom yang DIKIRIM halaman asal yang ditulis — halaman
        // kehadiran tidak menimpa catatan/keputusan, dan sebaliknya.
        $nilai = ['sekolah_id' => $rombel->sekolah_id, 'siswa_id' => $a->siswa_id];
        if (array_key_exists('catatan', $isi)) {
          $nilai['catatan_wali'] = $teks($isi['catatan']);
        }
        if (array_key_exists('kenaikan_status', $isi)) {
          $nilai['kenaikan_status'] = $teks($isi['kenaikan_status']);
        }
        if (array_key_exists('kenaikan_teks', $isi)) {
          $nilai['kenaikan_teks'] = $teks($isi['kenaikan_teks']);
        }
        if (array_key_exists('sakit', $isi)) {
          $nilai['hadir_sakit'] = $angka($isi['sakit']);
        }
        if (array_key_exists('izin', $isi)) {
          $nilai['hadir_izin'] = $angka($isi['izin']);
        }
        if (array_key_exists('alpa', $isi)) {
          $nilai['hadir_alpa'] = $angka($isi['alpa']);
        }
        if (count($nilai) <= 2) {
          continue;
        }
        RaporPelengkap::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
          $nilai
        );
      }
    });

    return back()->with('success', 'Pelengkap rapor disimpan.');
  }

  /** Finalisasi: kunci semua nilai akhir draf rombel ini (per semester rombel). */
  public function finalisasi(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');

    $jml = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('status', 'draf')
      ->update([
        'status' => 'final',
        'difinalkan_oleh' => Auth::id(),
        'difinalkan_pada' => now(),
      ]);

    return back()->with('success', "Finalisasi selesai: {$jml} nilai akhir dikunci untuk {$rombel->nama_rombel}.");
  }

  /** Buka kunci finalisasi — hanya Admin/Operator. */
  public function bukaKunci(int $rombelId)
  {
    $this->pastikanAkses();
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Hanya Admin/Operator yang dapat membuka kunci finalisasi.');
    }
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');

    $jml = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('status', 'final')
      ->update([
        'status' => 'draf',
        'difinalkan_oleh' => null,
        'difinalkan_pada' => null,
      ]);

    return back()->with('success', "Kunci dibuka: {$jml} nilai akhir kembali berstatus draf.");
  }
}
