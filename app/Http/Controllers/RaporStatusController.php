<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporNilai;
use App\Models\RaporNilaiAkhir;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Support\Facades\Auth;

/**
 * Status Nilai Rapor (Perbaikan Rapor #1) — halaman PANTAU untuk
 * admin/operator/kepala sekolah (semua rombel) dan wali kelas
 * (rombel bimbingannya): per rombel terlihat mapel mana yang
 * gurunya sudah mengisi nilai, sudah menghitung nilai rapor,
 * dan sudah final — tanpa bisa mengubah apa pun di sini.
 */
class RaporStatusController extends Controller
{
  private function pastikanAkses(): void
  {
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Guru', 'Kepala Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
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
   * sekolah.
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

  private function rombelTerlihat(?Semester $semester)
  {
    if (!$semester) {
      return collect();
    }
    $q = Rombel::with('ptk')->where('semester_id', $semester->id);
    $user = Auth::user();
    if ($user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])) {
      $ptkSaya = Ptk::where('user_id', $user->id)->pluck('id')->all();
      $q->whereIn('ptk_id', $ptkSaya);
    } else {
      // Admin/Operator/Kepala Sekolah memantau per sekolah
      // konteks — rombel sekolah lain tidak ikut tampil.
      $sekolahId = $this->sekolahKonteksIdNullable();
      if ($sekolahId) {
        $q->where('sekolah_id', $sekolahId);
      } elseif ($user->hasRole('Admin')) {
        return collect();
      }
    }

    return $q->orderBy('tingkat')->orderBy('nama_rombel')->get();
  }

  public function show(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->rombelTerlihat($semester)->firstWhere('id', $rombelId);
    if (!$rombel) {
      abort(404, 'Rombel tidak ditemukan atau bukan bimbingan Anda.');
    }

    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');
    $jumlahSiswa = $anggotaIds->count();

    $pengampu = Pengampu::with(['ptk', 'mapping.masterMapel'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($p) => $p->mapping?->masterMapel?->nama ?? '')
      ->values();

    // Hitungan semua pengampu dalam dua query besar
    // (Optimalisasi C, 2026-12-02): sebelumnya dua query
    // terpisah per pengampu. Hanya baris yang BENAR-BENAR
    // terisi yang dihitung (audit kesiapan): baris NA
    // kosong tidak boleh membuat mapel terbaca Lengkap/Final.
    $pengampuIds = $pengampu->pluck('id')->all();
    $naPerPengampu = [];
    $isiPerPengampu = [];
    if ($pengampuIds !== []) {
      foreach (RaporNilaiAkhir::whereIn('pengampu_id', $pengampuIds)
        ->whereNotNull('nilai_akhir')
        ->selectRaw('pengampu_id, status, count(*) as jml')
        ->groupBy('pengampu_id', 'status')->get() as $row) {
        $naPerPengampu[$row->pengampu_id][$row->status] = (int) $row->jml;
      }
      foreach (RaporNilai::whereIn('pengampu_id', $pengampuIds)
        ->selectRaw('pengampu_id, count(distinct anggota_rombel_id) as jml')
        ->groupBy('pengampu_id')->get() as $row) {
        $isiPerPengampu[$row->pengampu_id] = (int) $row->jml;
      }
    }

    $baris = [];
    foreach ($pengampu as $p) {
      $na = $naPerPengampu[$p->id] ?? [];
      $draf = (int) ($na['draf'] ?? 0);
      $final = (int) ($na['final'] ?? 0);
      $sudahIsi = $isiPerPengampu[$p->id] ?? 0;

      $status = 'Belum diisi';
      if ($jumlahSiswa > 0 && $final >= $jumlahSiswa) {
        $status = 'Final';
      } elseif (($draf + $final) >= $jumlahSiswa && $jumlahSiswa > 0) {
        $status = 'Lengkap, belum final';
      } elseif (($draf + $final) > 0 || $sudahIsi > 0) {
        $status = 'Sedang diisi';
      }

      $baris[] = [
        'pengampu' => $p,
        'sudah_isi' => $sudahIsi,
        'draf' => $draf,
        'final' => $final,
        'status' => $status,
      ];
    }

    // Semester lama (mis. hasil Migrasi eRapor) belum tentu punya
    // baris pengampu — susun daftar mapel dari nilai rapor yang ada
    // supaya status tetap terbaca.
    if ($baris === [] && $anggotaIds->isNotEmpty()) {
      $naRows = RaporNilaiAkhir::with('mapelMaster')
        ->whereIn('anggota_rombel_id', $anggotaIds)
        ->where('semester_id', $rombel->semester_id)
        ->whereNotNull('nilai_akhir')
        ->get();
      foreach ($naRows->groupBy('mapel_master_id') as $grup) {
        $draf = $grup->where('status', 'draf')->count();
        $final = $grup->where('status', 'final')->count();
        $status = 'Belum diisi';
        if ($jumlahSiswa > 0 && $final >= $jumlahSiswa) {
          $status = 'Final';
        } elseif ($jumlahSiswa > 0 && ($draf + $final) >= $jumlahSiswa) {
          $status = 'Lengkap, belum final';
        } elseif (($draf + $final) > 0) {
          $status = 'Sedang diisi';
        }
        $baris[] = [
          'pengampu' => (object) [
            'mapping' => (object) ['masterMapel' => $grup->first()->mapelMaster],
            'ptk' => null,
          ],
          'sudah_isi' => $draf + $final,
          'draf' => $draf,
          'final' => $final,
          'status' => $status,
        ];
      }
      usort($baris, fn ($a, $b) => strcmp(
        $a['pengampu']->mapping->masterMapel?->nama ?? '',
        $b['pengampu']->mapping->masterMapel?->nama ?? ''
      ));
    }

    return view('content.rapor.status', compact('semester', 'rombel', 'jumlahSiswa', 'baris'));
  }
}
