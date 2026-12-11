<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporNilai;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPenilaian;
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

  // Cermin dua helper penjaga agama dari RaporNilaiController —
  // diperlukan agar persentase sel mapel agama tidak dihitung
  // atas siswa yang memang tidak berhak atas varian itu.
  private function normAgama(?string $agama): ?string
  {
    $s = strtolower(trim((string) $agama));
    if ($s === '') {
      return null;
    }

    return [
      'katholik' => 'katolik',
      'protestan' => 'kristen',
      'budha' => 'buddha',
      'konghucu' => 'khonghucu',
    ][$s] ?? $s;
  }

  private function varianAgamaMaster($master): ?string
  {
    if ($master === null || ($master->grup_induk ?? null) !== 'AGAMA') {
      return null;
    }
    $varian = $this->normAgama($master->nama_sub_mapel ?? null);
    if ($varian !== null) {
      return $varian;
    }
    $kode = strtolower((string) ($master->kode ?? ''));
    foreach (['islam', 'kristen', 'katolik', 'katholik', 'hindu', 'buddha', 'budha', 'khonghucu', 'konghucu'] as $kata) {
      if (str_contains($kode, $kata)) {
        return $this->normAgama($kata);
      }
    }

    return null;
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
    // Siswa nonaktif (registrasi terakhir bukan 'aktif') tidak
    // lagi diisi nilainya: penyebut kelengkapan memakai siswa
    // aktif saja, menyamai halaman input — tanpa ini mapel yang
    // sebenarnya tuntas terbaca belum lengkap selamanya
    // (dilaporkan pemilik 2026-12-11).
    $anggotaAktifIds = RombelAnggota::with('siswa.registrasiTerbaru')
      ->whereIn('id', $anggotaIds)->get()
      ->filter(fn ($a) => ($a->siswa?->registrasiTerbaru?->status ?? 'aktif') === 'aktif')
      ->pluck('id')->all();
    $jumlahSiswa = count($anggotaAktifIds);

    $pengampu = Pengampu::with(['ptk', 'mapping.masterMapel', 'cabangMaster'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($p) => $p->namaMapelTampil())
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

    // Kelengkapan berbasis SEL (menyamai progres Input Nilai,
    // 2026-12-03): sel = penilaian sumatif + sumatif akhir,
    // dihitung hanya atas siswa yang berhak atas mapel itu
    // (siswa beda agama tidak dihitung untuk varian agama lain).
    $penilaianPerPengampu = [];
    $selPerPengampu = [];
    $saSelPerPengampu = [];
    if ($pengampuIds !== []) {
      foreach (RaporPenilaian::whereIn('pengampu_id', $pengampuIds)
        ->selectRaw('pengampu_id, count(*) as jml')
        ->groupBy('pengampu_id')->get() as $row) {
        $penilaianPerPengampu[$row->pengampu_id] = (int) $row->jml;
      }
      foreach (RaporNilai::whereIn('pengampu_id', $pengampuIds)
        ->where('jenis', 'sumatif')->whereNotNull('penilaian_id')
        ->selectRaw('pengampu_id, count(*) as jml')
        ->groupBy('pengampu_id')->get() as $row) {
        $selPerPengampu[$row->pengampu_id] = (int) $row->jml;
      }
      foreach (RaporNilai::whereIn('pengampu_id', $pengampuIds)
        ->where('jenis', 'sumatif_akhir')
        ->selectRaw('pengampu_id, count(distinct anggota_rombel_id) as jml')
        ->groupBy('pengampu_id')->get() as $row) {
        $saSelPerPengampu[$row->pengampu_id] = (int) $row->jml;
      }
    }
    $agamaPerAnggota = RombelAnggota::with('siswa:id,agama')
      ->whereIn('id', $anggotaAktifIds)->get()
      ->mapWithKeys(fn ($a) => [$a->id => $a->siswa?->agama])->all();

    $baris = [];
    foreach ($pengampu as $p) {
      $na = $naPerPengampu[$p->id] ?? [];
      $draf = (int) ($na['draf'] ?? 0);
      $final = (int) ($na['final'] ?? 0);
      $sudahIsi = $isiPerPengampu[$p->id] ?? 0;

      $varian = $this->varianAgamaMaster($p->mapping?->masterMapel);
      $terblokir = 0;
      if ($varian !== null) {
        foreach ($agamaPerAnggota as $agama) {
          $n = $this->normAgama($agama);
          if ($n !== null && $n !== $varian) {
            $terblokir++;
          }
        }
      }
      // Pengampu induk payung (agama/seni) tidak menampung nilai
      // sendiri — nilainya tinggal di pengampu cabang. Baris
      // kosongnya hanya terbaca 'belum diisi' 0% selamanya dan
      // menyesatkan pantauan (dilaporkan pemilik 2026-12-11:
      // 'Pendidikan Agama dan Budi Pekerti' 0/37 di samping
      // cabang Islam yang terisi). Sembunyikan, kecuali masih
      // ada nilai lama yang tinggal di induk itu.
      // Penanda payungnya menyamai penjaga galatIndukPayung di
      // RaporNilaiController (indukAgama tanpa varian / indukSeni),
      // bukan is_gabungan semata: induk seni berjangkar kode
      // SENI/SBdP tanpa centang gabungan tetap payung, dan master
      // gabungan di luar agama/seni yang memang belum diisi tidak
      // boleh ikut tersembunyi (sapuan 2026-12-11).
      $master = $p->mapping?->masterMapel;
      $payung = $master && (($master->indukAgama() && $varian === null) || $master->indukSeni());
      if ($payung && $draf + $final === 0 && $sudahIsi === 0) {
        continue;
      }

      // Penyebut status = siswa yang berhak atas mapel ini:
      // siswa aktif dikurangi yang terblokir agama. Cabang agama
      // di kelas campuran tidak akan pernah mencapai jumlah
      // seluruh siswa, jadi membandingkannya ke sana membuat
      // statusnya tidak pernah 'Lengkap'.
      $berhak = max(0, $jumlahSiswa - $terblokir);
      $selTotal = (($penilaianPerPengampu[$p->id] ?? 0) + 1) * $berhak;
      $selTerisi = ($selPerPengampu[$p->id] ?? 0) + ($saSelPerPengampu[$p->id] ?? 0);

      $status = 'Belum diisi';
      if ($berhak > 0 && $final >= $berhak) {
        $status = 'Final';
      } elseif ($berhak > 0 && ($draf + $final) >= $berhak) {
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
        'sel_terisi' => $selTerisi,
        'sel_total' => $selTotal,
        'persen_sel' => $selTotal > 0 ? min(100, (int) round($selTerisi / $selTotal * 100)) : 0,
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
        // Penyebutnya siswa berhak seperti jalur pengampu di
        // atas: cabang agama warisan di kelas campuran tidak
        // pernah mencapai jumlah seluruh siswa aktif.
        $varian = $this->varianAgamaMaster($grup->first()->mapelMaster);
        $terblokir = 0;
        if ($varian !== null) {
          foreach ($agamaPerAnggota as $agama) {
            $n = $this->normAgama($agama);
            if ($n !== null && $n !== $varian) {
              $terblokir++;
            }
          }
        }
        $berhak = max(0, $jumlahSiswa - $terblokir);
        $status = 'Belum diisi';
        if ($berhak > 0 && $final >= $berhak) {
          $status = 'Final';
        } elseif ($berhak > 0 && ($draf + $final) >= $berhak) {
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
          'sel_terisi' => 0,
          'sel_total' => 0,
          'persen_sel' => null,
        ];
      }
      usort($baris, fn ($a, $b) => strcmp(
        $a['pengampu']->namaMapelTampil(),
        $b['pengampu']->namaMapelTampil()
      ));
    }

    $sudahFinalisasi = RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->exists();

    return view('content.rapor.status', compact('semester', 'rombel', 'jumlahSiswa', 'baris', 'sudahFinalisasi'));
  }
}
