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
      ];
    }

    return view('content.rapor.kelas-index', compact('semester', 'rombels', 'ringkasan'));
  }

  /** Konteks halaman lengkapi: semua data pelengkap satu rombel. */
  private function konteksLengkapi(Rombel $rombel): array
  {
    $anggota = $this->anggota($rombel);
    $anggotaIds = $anggota->pluck('id')->all();

    $kegiatan = RaporKokurikuler::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->first();

    $dimensi = RaporProfilDimensi::with(['subdimensi' => fn ($q) => $q->orderBy('urutan')->orderBy('id')])
      ->orderBy('urutan')->orderBy('id')->get();

    $nilaiKoku = [];
    foreach (RaporNilaiKokurikuler::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)->get() as $n) {
      $nilaiKoku[$n->anggota_rombel_id][$n->subdimensi_id] = $n->predikat;
    }
    $narasi = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->pluck('narasi', 'anggota_rombel_id')->all();

    $ekskulList = RaporEkskul::where('sekolah_id', $rombel->sekolah_id)
      ->where('aktif', true)->orderBy('urutan')->orderBy('id')->get();
    $nilaiEkskul = [];
    foreach (RaporNilaiEkskul::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)->get() as $n) {
      $nilaiEkskul[$n->anggota_rombel_id][$n->ekskul_id] = $n;
    }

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

    return compact(
      'anggota', 'kegiatan', 'dimensi', 'nilaiKoku', 'narasi',
      'ekskulList', 'nilaiEkskul', 'pelengkap', 'hadirHitung'
    );
  }

  /** Rombel ini kelas akhir jenjangnya? (SD/MI 6, SMP/MTs 9, SMA/MA/SMK 12). */
  private function kelasAkhir(Rombel $rombel): bool
  {
    $jenjang = strtoupper(trim((string) (Sekolah::find($rombel->sekolah_id)->jenjang ?? '')));
    $akhir = ['SD' => 6, 'MI' => 6, 'SMP' => 9, 'MTS' => 9, 'SMA' => 12, 'MA' => 12, 'SMK' => 12, 'MAK' => 12][$jenjang] ?? 6;

    return (int) $rombel->tingkat === $akhir;
  }

  public function lengkapi(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $data = $this->konteksLengkapi($rombel);
    $predikatKoku = self::PREDIKAT_KOKU;
    $bolehUbah = $this->adalahWali($rombel);
    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';
    $kelasAkhir = $this->kelasAkhir($rombel);

    return view('content.rapor.kelas-lengkapi', array_merge(
      compact('semester', 'rombel', 'predikatKoku', 'bolehUbah', 'semesterGenap', 'kelasAkhir'),
      $data
    ));
  }

  /**
   * Simpan SATU bagian pelengkap SATU siswa (dari modal kartu siswa):
   * kehadiran | catatan | kenaikan | kelulusan. Hanya kolom bagian
   * itu yang ditulis — bagian lain siswa tidak disentuh.
   */
  public function simpanPelengkapSatu(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $anggota = $this->anggota($rombel)->keyBy('id');
    $a = $anggota->get((int) $request->input('anggota_id'));
    if (!$a) {
      return back()->with('error', 'Siswa tidak ditemukan di rombel ini.');
    }

    $bagian = (string) $request->input('bagian');
    $genap = strtolower((string) ($semester->semester ?? '')) === 'genap';
    $angka = fn ($v) => ($v === null || $v === '') ? null : max(0, (int) $v);
    $teks = fn ($v) => trim((string) ($v ?? '')) === '' ? null : trim((string) $v);
    $nilai = ['sekolah_id' => $rombel->sekolah_id, 'siswa_id' => $a->siswa_id];
    $nama = $a->siswa?->nama_siswa ?? 'Siswa';

    if ($bagian === 'kehadiran') {
      $nilai += [
        'hadir_sakit' => $angka($request->input('sakit')),
        'hadir_izin' => $angka($request->input('izin')),
        'hadir_alpa' => $angka($request->input('alpa')),
      ];
      $pesan = "Kehadiran {$nama} disimpan.";
    } elseif ($bagian === 'catatan') {
      $nilai += ['catatan_wali' => $teks($request->input('catatan'))];
      $pesan = "Catatan wali kelas {$nama} disimpan.";
    } elseif ($bagian === 'kenaikan' && $genap && !$this->kelasAkhir($rombel)) {
      $status = $request->input('status');
      $nilai += [
        'kenaikan_status' => in_array($status, ['naik', 'tidak_naik'], true) ? $status : null,
        'kenaikan_teks' => $teks($request->input('teks')),
      ];
      $pesan = "Keputusan kenaikan {$nama} disimpan.";
    } elseif ($bagian === 'kelulusan' && $genap && $this->kelasAkhir($rombel)) {
      $status = $request->input('status');
      $nilai += [
        'kenaikan_status' => in_array($status, ['lulus', 'tidak_lulus'], true) ? $status : null,
        'kenaikan_teks' => $teks($request->input('teks')),
      ];
      $pesan = "Keputusan kelulusan {$nama} disimpan.";
    } else {
      return back()->with('error', 'Bagian tidak dikenal atau tidak berlaku pada semester/kelas ini.');
    }

    RaporPelengkap::updateOrCreate(
      ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
      $nilai
    );

    return back()->with('success', $pesan);
  }

  public function simpanKegiatan(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $data = $request->validate([
      'nama_kegiatan' => ['required', 'string', 'max:250'],
      'deskripsi' => ['nullable', 'string'],
    ]);
    RaporKokurikuler::updateOrCreate(
      ['rombel_id' => $rombel->id, 'semester_id' => $rombel->semester_id],
      ['sekolah_id' => $rombel->sekolah_id, 'nama_kegiatan' => $data['nama_kegiatan'], 'deskripsi' => $data['deskripsi'] ?? null]
    );

    return back()->with('success', 'Kegiatan kokurikuler disimpan.');
  }

  /** Susun narasi kokurikuler satu siswa dari predikat per subdimensi (pola printout). */
  private function susunNarasiKoku(Rombel $rombel, $anggotaSatu, array $predikatPerSub, $dimensi): string
  {
    $kegiatan = RaporKokurikuler::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->first();
    $namaKegiatan = $kegiatan?->nama_kegiatan ?? 'yang dilaksanakan semester ini';

    $kalimat = ["Pada semester ini, ananda menunjukkan capaian yang baik dalam penguatan profil lulusan, yang ditunjukkan melalui kegiatan kokurikuler {$namaKegiatan}."];
    foreach ($dimensi as $d) {
      $bagian = [];
      foreach ($d->subdimensi as $sub) {
        $p = $predikatPerSub[$sub->id] ?? null;
        if ($p) {
          $bagian[] = strtolower($p) . ' dalam subdimensi ' . lcfirst($sub->nama);
        }
      }
      if ($bagian !== []) {
        $gabung = count($bagian) === 1
          ? $bagian[0]
          : implode(', ', array_slice($bagian, 0, -1)) . ', ' . end($bagian);
        $kalimat[] = "Pada dimensi " . lcfirst($d->nama) . ", ananda {$gabung}.";
      }
    }

    return implode(' ', $kalimat);
  }

  public function simpanKokurikuler(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $anggota = $this->anggota($rombel)->keyBy('id');
    $dimensi = RaporProfilDimensi::with('subdimensi')->orderBy('urutan')->get();
    $susunNarasi = $request->boolean('susun_narasi');

    DB::transaction(function () use ($request, $rombel, $anggota, $dimensi, $susunNarasi) {
      foreach ((array) $request->input('koku', []) as $anggotaId => $perSub) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a) {
          continue;
        }
        foreach ((array) $perSub as $subId => $predikat) {
          $kunci = [
            'anggota_rombel_id' => $a->id,
            'subdimensi_id' => (int) $subId,
          ];
          if ($predikat === null || $predikat === '') {
            RaporNilaiKokurikuler::where($kunci)->delete();
          } else {
            RaporNilaiKokurikuler::updateOrCreate($kunci, [
              'sekolah_id' => $rombel->sekolah_id,
              'semester_id' => $rombel->semester_id,
              'siswa_id' => $a->siswa_id,
              'predikat' => $predikat,
            ]);
          }
        }
        if ($susunNarasi) {
          $predikatDb = RaporNilaiKokurikuler::where('anggota_rombel_id', $a->id)
            ->where('semester_id', $rombel->semester_id)
            ->pluck('predikat', 'subdimensi_id')->all();
          $narasiBaru = $this->susunNarasiKoku($rombel, $a, $predikatDb, $dimensi);
          $narasi = RaporKokurikulerNarasi::firstOrNew([
            'anggota_rombel_id' => $a->id,
            'semester_id' => $rombel->semester_id,
          ]);
          $narasi->sekolah_id = $rombel->sekolah_id;
          $narasi->siswa_id = $a->siswa_id;
          $narasi->narasi = $narasiBaru;
          $narasi->save();
        }
      }
      // Suntingan narasi manual hanya berlaku bila TIDAK menyusun ulang:
      // saat menyusun ulang, isi kotak narasi (narasi lama) harus diabaikan.
      if (!$susunNarasi) {
        foreach ((array) $request->input('narasi', []) as $anggotaId => $teks) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a) {
          continue;
        }
        RaporKokurikulerNarasi::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
          ['sekolah_id' => $rombel->sekolah_id, 'siswa_id' => $a->siswa_id, 'narasi' => $teks === '' ? null : $teks]
        );
        }
      }
    });

    return back()->with('success', 'Penilaian kokurikuler disimpan.');
  }

  public function simpanEkskul(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $anggota = $this->anggota($rombel)->keyBy('id');

    DB::transaction(function () use ($request, $rombel, $anggota) {
      foreach ((array) $request->input('ekskul', []) as $anggotaId => $perEkskul) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a) {
          continue;
        }
        foreach ((array) $perEkskul as $ekskulId => $isi) {
          $kunci = [
            'anggota_rombel_id' => $a->id,
            'ekskul_id' => (int) $ekskulId,
            'semester_id' => $rombel->semester_id,
          ];
          $predikat = $isi['predikat'] ?? '';
          $keterangan = $isi['keterangan'] ?? '';
          if ($predikat === '' && trim((string) $keterangan) === '') {
            RaporNilaiEkskul::where($kunci)->delete();
            continue;
          }
          RaporNilaiEkskul::updateOrCreate($kunci, [
            'sekolah_id' => $rombel->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'predikat' => $predikat === '' ? null : $predikat,
            'keterangan' => trim((string) $keterangan) === '' ? null : $keterangan,
          ]);
        }
      }
    });

    return back()->with('success', 'Nilai ekstrakurikuler disimpan.');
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
        if (!$a) {
          continue;
        }
        $angka = fn ($v) => ($v === null || $v === '') ? null : max(0, (int) $v);
        RaporPelengkap::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
          [
            'sekolah_id' => $rombel->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'catatan_wali' => ($isi['catatan'] ?? '') === '' ? null : $isi['catatan'],
            'kenaikan_status' => ($isi['kenaikan_status'] ?? '') === '' ? null : $isi['kenaikan_status'],
            'kenaikan_teks' => ($isi['kenaikan_teks'] ?? '') === '' ? null : $isi['kenaikan_teks'],
            'hadir_sakit' => $angka($isi['sakit'] ?? null),
            'hadir_izin' => $angka($isi['izin'] ?? null),
            'hadir_alpa' => $angka($isi['alpa'] ?? null),
          ]
        );
      }
    });

    return back()->with('success', 'Catatan, kenaikan & ketidakhadiran disimpan.');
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
