<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;

use App\Models\Pengampu;
use App\Models\Presensi;
use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporKokurikuler;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporKelasEkskul;
use App\Models\RaporKelasEkskulPeserta;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporNilaiKokurikuler;
use App\Models\RaporPelengkap;
use App\Models\RaporProfilDimensi;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Support\TeksCapaian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Rapor Kelas (eRapor Fase 1C) — ruang kerja wali kelas:
 * kegiatan & nilai kokurikuler, nilai ekstrakurikuler, catatan
 * wali, kenaikan, timpaan ketidakhadiran, dan finalisasi nilai
 * akhir rombelnya. Guru hanya mengakses rombel bimbingannya
 * (rombel.ptk_id = PTK milik akunnya); Admin/Operator semua.
 */
class RaporKelasController extends Controller
{
  use JawabAjax;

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
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function ptkSaya(): array
  {
    return Ptk::where('user_id', Auth::id())->pluck('id')->all();
  }

  /**
   * Sekolah konteks pemantauan (pola yang sama dengan Kartu
   * Ujian/SKHU): Admin memilih lewat ?sekolah_id= — tersimpan
   * di sesi 'admin_sekolah_id' yang dipakai bersama halaman
   * lain — peran lain memakai sekolah PTK-nya. Null hanya
   * untuk Admin yang belum memilih di antara beberapa
   * sekolah; daftar rombelnya dikosongkan + pemilih tampil.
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

  private function rombelTerlihat(?Semester $semester)
  {
    if (!$semester) {
      return collect();
    }
    $q = Rombel::with('ptk')->where('semester_id', $semester->id);
    $user = Auth::user();
    if ($user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      $q->whereIn('ptk_id', $this->ptkSaya());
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
    // Siswa yang sudah tidak aktif (registrasi terakhir bukan
    // 'aktif' — keluar/pindah/lulus di tengah semester) tidak
    // ditampilkan pada halaman isian wali kelas dan tidak ikut
    // diperiksa kelengkapannya: mereka bukan lagi anggota kelas
    // berjalan. Nilai & pelengkap yang sudah tersimpan tidak
    // dihapus dan tetap tercetak. Siswa tanpa baris registrasi
    // dianggap aktif.
    return RombelAnggota::with(['siswa', 'siswa.registrasiTerbaru'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->filter(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;
        return $status === null || $status === 'aktif';
      })
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
  }

  public function index()
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombels = $this->rombelTerlihat($semester);

    // Ringkasan semua rombel dalam beberapa query besar
    // (Optimalisasi C, 2026-12-02): sebelumnya dua query
    // terpisah per rombel. Hanya nilai yang terisi yang
    // dihitung di kartu (konsisten dengan Status & Leger).
    $rombelIds = $rombels->pluck('id')->all();
    $anggotaPerRombel = [];
    $anggotaKeRombel = [];
    if ($rombelIds !== []) {
      foreach (RombelAnggota::with('siswa.registrasiTerbaru')
        ->whereIn('rombel_id', $rombelIds)
        ->where('semester_id', $semester->id)
        ->get(['id', 'rombel_id', 'siswa_id']) as $ag) {
        // Jumlah siswa di kartu = siswa aktif saja, sama seperti
        // daftar isian wali kelas: registrasi terakhir bukan
        // 'aktif' (keluar/pindah/lulus tengah semester) tidak
        // dihitung; tanpa baris registrasi dianggap aktif.
        $status = $ag->siswa?->registrasiTerbaru?->status;
        if ($status === null || $status === 'aktif') {
          $anggotaPerRombel[$ag->rombel_id] = ($anggotaPerRombel[$ag->rombel_id] ?? 0) + 1;
        }
        $anggotaKeRombel[$ag->id] = $ag->rombel_id;
      }
    }
    $naPerRombel = [];
    if ($anggotaKeRombel !== []) {
      foreach (RaporNilaiAkhir::whereIn('anggota_rombel_id', array_keys($anggotaKeRombel))
        ->whereNotNull('nilai_akhir')
        ->selectRaw('anggota_rombel_id, status, count(*) as jml')
        ->groupBy('anggota_rombel_id', 'status')->get() as $row) {
        $rid = $anggotaKeRombel[$row->anggota_rombel_id];
        $naPerRombel[$rid][$row->status] = ($naPerRombel[$rid][$row->status] ?? 0) + (int) $row->jml;
      }
    }
    $finalisasiSet = $rombelIds === [] ? []
      : RaporFinalisasiRombel::whereIn('rombel_id', $rombelIds)
        ->where('semester_id', $semester->id)->pluck('rombel_id')->flip()->all();
    $jenjangPerSekolah = $rombelIds === [] ? collect()
      : Sekolah::whereIn('id', $rombels->pluck('sekolah_id')->unique()->all())->pluck('jenjang', 'id');

    $ringkasan = [];
    foreach ($rombels as $r) {
      $na = $naPerRombel[$r->id] ?? [];
      $ringkasan[$r->id] = [
        'siswa' => $anggotaPerRombel[$r->id] ?? 0,
        'draf' => (int) ($na['draf'] ?? 0),
        'final' => (int) ($na['final'] ?? 0),
        'bisa_isi' => $this->adalahWali($r),
        'sudah_finalisasi' => isset($finalisasiSet[$r->id]),
        'kelas_akhir' => $this->kelasAkhir($r, $jenjangPerSekolah[$r->sekolah_id] ?? null),
      ];
    }

    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';

    return view('content.rapor.kelas-index', compact('semester', 'rombels', 'ringkasan', 'semesterGenap') + [
      'daftarSekolah' => $this->daftarSekolahAdmin(),
      'sekolahId' => $this->sekolahKonteksIdNullable(),
    ]);
  }

  /** Konteks halaman lengkapi: semua data pelengkap satu rombel. */
  /** Rombel ini kelas akhir jenjangnya? (SD/MI 6, SMP/MTs 9, SMA/MA/SMK 12). */
  private function kelasAkhir(Rombel $rombel, ?string $jenjangDiketahui = null): bool
  {
    $jenjang = strtoupper(trim((string) ($jenjangDiketahui ?? (Sekolah::find($rombel->sekolah_id)->jenjang ?? ''))));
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

    // Perbaikan #25: sekolah/rombel tanpa data presensi semester ini —
    // halaman kehadiran & impor memberi tahu bahwa angka harus diisi
    // sendiri, karena kosong akan tercetak "-" (bukan hitungan presensi).
    $adaPresensi = Presensi::whereIn('siswa_id', $anggota->pluck('siswa_id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->exists();

    return compact('anggota', 'pelengkap', 'hadirHitung', 'adaPresensi');
  }

  /** Apakah rombel ini sudah difinalisasi (penanda rapor_finalisasi_rombel). */
  private function sudahFinalisasi(Rombel $rombel): bool
  {
    return RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->exists();
  }

  /** Halaman isi kehadiran satu rombel (daftar siswa + kolom Sakit/Izin/Alpa). */
  public function kehadiran(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $bolehUbah = $this->adalahWali($rombel) && !$this->sudahFinalisasi($rombel);

    return view('content.rapor.kelas-kehadiran', array_merge(
      compact('semester', 'rombel', 'bolehUbah'),
      $this->konteksPelengkap($rombel)
    ));
  }

  // ── IMPOR KEHADIRAN (Perbaikan #24) ─────────────────────────────
  // Pola sama dengan Impor Nilai #23: unduh template, isi di Excel,
  // unggah, periksa pratinjau per sel, lalu terapkan. Angka yang
  // diterapkan menjadi TIMPAAN rapor (hadir_* di rapor_pelengkap);
  // sel kosong pada berkas TIDAK mengubah data (kosong tetap berarti
  // "pakai hitungan presensi"). Hanya wali kelas yang menerapkan.

  /** Halaman impor kehadiran satu rombel (+ pratinjau dari sesi bila ada). */
  public function imporKehadiran(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $bolehUbah = $this->adalahWali($rombel) && !$this->sudahFinalisasi($rombel);
    $pratinjau = session("impor_hadir_{$rombel->id}");

    return view('content.rapor.kelas-kehadiran-impor', array_merge(
      compact('semester', 'rombel', 'bolehUbah', 'pratinjau'),
      $this->konteksPelengkap($rombel)
    ));
  }

  /** Unduh template Excel impor kehadiran: terisi timpaan saat ini + hitungan presensi sebagai acuan. */
  public function templateImporKehadiran(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    ['anggota' => $anggota, 'pelengkap' => $pelengkap, 'hadirHitung' => $hadirHitung] =
      $this->konteksPelengkap($rombel);

    $buku = new Spreadsheet();
    $sheet = $buku->getActiveSheet();
    $sheet->setTitle('Kehadiran');
    $sheet->setCellValue('A1', 'No');
    $sheet->setCellValue('B1', 'NISN');
    $sheet->setCellValue('C1', 'Nama Siswa');
    $sheet->setCellValue('D1', 'Sakit');
    $sheet->setCellValue('D2', 'S');
    $sheet->setCellValue('E1', 'Izin');
    $sheet->setCellValue('E2', 'I');
    $sheet->setCellValue('F1', 'Tanpa Keterangan');
    $sheet->setCellValue('F2', 'A');
    // Kolom acuan (tanpa kode di baris 2 → diabaikan saat impor).
    $sheet->setCellValue('G1', 'Sakit (presensi)');
    $sheet->setCellValue('H1', 'Izin (presensi)');
    $sheet->setCellValue('I1', 'Tanpa Keterangan (presensi)');

    $baris = 3;
    foreach ($anggota as $i => $a) {
      $sheet->setCellValueByColumnAndRow(1, $baris, $i + 1);
      $sheet->setCellValueExplicitByColumnAndRow(2, $baris, (string) ($a->siswa?->nisn ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $sheet->setCellValueByColumnAndRow(3, $baris, $a->siswa?->nama_siswa ?? '-');
      $p = $pelengkap[$a->id] ?? null;
      if ($p?->hadir_sakit !== null) {
        $sheet->setCellValueByColumnAndRow(4, $baris, (int) $p->hadir_sakit);
      }
      if ($p?->hadir_izin !== null) {
        $sheet->setCellValueByColumnAndRow(5, $baris, (int) $p->hadir_izin);
      }
      if ($p?->hadir_alpa !== null) {
        $sheet->setCellValueByColumnAndRow(6, $baris, (int) $p->hadir_alpa);
      }
      $sheet->setCellValueByColumnAndRow(7, $baris, $hadirHitung[$a->id]['sakit']);
      $sheet->setCellValueByColumnAndRow(8, $baris, $hadirHitung[$a->id]['izin']);
      $sheet->setCellValueByColumnAndRow(9, $baris, $hadirHitung[$a->id]['alpa']);
      $baris++;
    }

    $sheet->getStyle('A1:I1')->getFont()->setBold(true);
    $sheet->getStyle('A2:I2')->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getStyle('G1:I1')->getFont()->setBold(false)->setItalic(true)->getColor()->setRGB('999999');
    $sheet->getColumnDimension('B')->setWidth(16);
    $sheet->getColumnDimension('C')->setWidth(30);
    $sheet->freezePane('D3');

    $nama = 'template-kehadiran-' . $rombel->id . '.xlsx';
    $path = storage_path('app/' . $nama);
    (new Xlsx($buku))->save($path);

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Baca berkas unggahan menjadi pratinjau per sel (disimpan di sesi). */
  public function pratinjauImporKehadiran(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    $request->validate(['file_excel' => 'required|file|mimes:xlsx,xls|max:5120']);
    ['anggota' => $anggota, 'pelengkap' => $pelengkap] = $this->konteksPelengkap($rombel);

    try {
      $sheet = IOFactory::load($request->file('file_excel')->getRealPath())->getSheet(0);
    } catch (\Throwable $e) {
      return back()->with('error', 'Berkas tidak dapat dibaca sebagai Excel.');
    }

    // Peta kolom dari baris kode (baris 2): S = sakit, I = izin, A = alpa.
    $kodeKolom = ['S' => 'sakit', 'I' => 'izin', 'A' => 'alpa'];
    $kolomPeta = [];
    $kolomTerakhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
    for ($k = 4; $k <= $kolomTerakhir; $k++) {
      $kode = strtoupper(trim((string) $sheet->getCellByColumnAndRow($k, 2)->getValue()));
      if (isset($kodeKolom[$kode])) {
        $kolomPeta[$k] = $kodeKolom[$kode];
      }
    }
    if ($kolomPeta === []) {
      return back()->with('error', 'Baris kode kolom (baris ke-2) tidak ditemukan. Gunakan template dari tombol Unduh Template dan jangan mengubah dua baris pertamanya.');
    }

    $perNisn = [];
    $perNama = [];
    foreach ($anggota as $a) {
      if (($a->siswa?->nisn ?? '') !== '') {
        $perNisn[trim((string) $a->siswa->nisn)] = $a;
      }
      $perNama[strtolower(trim((string) ($a->siswa?->nama_siswa ?? '')))][] = $a;
    }

    $selSiap = [];
    $tampilan = [];
    $takDitemukan = [];
    for ($r = 3; $r <= $sheet->getHighestRow(); $r++) {
      $nisn = trim((string) $sheet->getCellByColumnAndRow(2, $r)->getValue());
      $nama = trim((string) $sheet->getCellByColumnAndRow(3, $r)->getValue());
      if ($nisn === '' && $nama === '') {
        continue;
      }
      $a = $perNisn[$nisn] ?? null;
      if (!$a && $nama !== '' && count($perNama[strtolower($nama)] ?? []) === 1) {
        $a = $perNama[strtolower($nama)][0];
      }
      if (!$a) {
        $takDitemukan[] = $nama !== '' ? $nama : ('NISN ' . $nisn);
        continue;
      }
      $p = $pelengkap[$a->id] ?? null;
      $lamaMap = [
        'sakit' => $p?->hadir_sakit !== null ? (int) $p->hadir_sakit : null,
        'izin' => $p?->hadir_izin !== null ? (int) $p->hadir_izin : null,
        'alpa' => $p?->hadir_alpa !== null ? (int) $p->hadir_alpa : null,
      ];
      $barisTampil = ['anggota_id' => $a->id, 'nama' => $a->siswa?->nama_siswa ?? '-', 'sel' => []];
      foreach (['sakit', 'izin', 'alpa'] as $jenis) {
        $barisTampil['sel'][$jenis] = ['status' => 'kosong', 'nilai' => null];
      }
      foreach ($kolomPeta as $k => $jenis) {
        $mentah = $sheet->getCellByColumnAndRow($k, $r)->getValue();
        if ($mentah === null || trim((string) $mentah) === '') {
          continue;
        }
        if (!is_numeric($mentah) || (float) $mentah < 0 || floor((float) $mentah) !== (float) $mentah) {
          $barisTampil['sel'][$jenis] = ['status' => 'ralat', 'nilai' => $mentah];
          continue;
        }
        $v = (int) $mentah;
        $lama = $lamaMap[$jenis];
        $status = $lama === null ? 'baru' : ($lama === $v ? 'sama' : 'berubah');
        $barisTampil['sel'][$jenis] = ['status' => $status, 'nilai' => $v, 'lama' => $lama];
        $selSiap[$a->id][$jenis] = $v;
      }
      $tampilan[] = $barisTampil;
    }

    session(["impor_hadir_{$rombel->id}" => [
      'sel' => $selSiap,
      'tampilan' => $tampilan,
      'tak_ditemukan' => $takDitemukan,
    ]]);

    return redirect()->route('rapor.kelas.kehadiran.impor', $rombel->id)
      ->with('success', 'Pratinjau impor siap — periksa tabelnya, lalu tekan Terapkan Impor.');
  }

  /** Terapkan pratinjau impor dari sesi sebagai timpaan kehadiran (cara yang sama dengan simpanPelengkap). */
  public function terapkanImporKehadiran(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    if ($this->sudahFinalisasi($rombel)) {
      return back()->with('error', 'Rombel ini sudah difinalisasi — kehadiran tidak dapat diubah lagi, termasuk lewat impor. Minta Admin/Operator membuka kunci finalisasi lewat Rapor Kelas bila perlu mengubahnya.');
    }
    $data = session("impor_hadir_{$rombel->id}");
    if (!$data || empty($data['sel'])) {
      return back()->with('error', 'Tidak ada pratinjau impor yang siap diterapkan. Unggah berkasnya dulu.');
    }
    $anggota = $this->anggota($rombel)->keyBy('id');
    $kolomDb = ['sakit' => 'hadir_sakit', 'izin' => 'hadir_izin', 'alpa' => 'hadir_alpa'];

    $tersimpan = 0;
    DB::transaction(function () use ($rombel, $data, $anggota, $kolomDb, &$tersimpan) {
      foreach ($data['sel'] as $anggotaId => $perJenis) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a) {
          continue;
        }
        $nilai = ['sekolah_id' => $rombel->sekolah_id, 'siswa_id' => $a->siswa_id];
        foreach ($perJenis as $jenis => $v) {
          if (isset($kolomDb[$jenis])) {
            $nilai[$kolomDb[$jenis]] = max(0, (int) $v);
            $tersimpan++;
          }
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
    session()->forget("impor_hadir_{$rombel->id}");

    return redirect()->route('rapor.kelas.kehadiran', $rombel->id)
      ->with('success', "Impor kehadiran diterapkan ({$tersimpan} sel tersimpan).");
  }

  /** Halaman isi catatan wali kelas satu rombel. */
  public function catatan(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $bolehUbah = $this->adalahWali($rombel) && !$this->sudahFinalisasi($rombel);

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
    $bolehUbah = $this->adalahWali($rombel) && !$this->sudahFinalisasi($rombel);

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
    $bolehUbah = $this->adalahWali($rombel) && !$this->sudahFinalisasi($rombel);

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
    if ($this->sudahFinalisasi($rombel)) {
      return $this->jawabAjax($request, false, 'Rombel ini sudah difinalisasi — kehadiran, catatan, dan keputusan kenaikan/kelulusan tidak dapat diubah lagi. Minta Admin/Operator membuka kunci finalisasi lewat Rapor Kelas bila perlu mengubahnya.');
    }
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
          $catatanBersih = TeksCapaian::bersihkanKalimat((string) $isi['catatan']);
          $nilai['catatan_wali'] = $catatanBersih === '' ? null : $catatanBersih;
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

    return $this->jawabAjax($request, true, 'Pelengkap rapor disimpan.');
  }

  /**
   * Finalisasi: kunci nilai rapor draf rombel ini yang SUDAH
   * terisi (per semester rombel). Baris draf bernilai kosong
   * TIDAK ikut dikunci (audit kesiapan 2026-12-02): FINAL
   * kosong akan memblokir guru mengisi nilainya dan terbaca
   * tuntas padahal kosong. Sisa kosong dilaporkan di pesan
   * hasil agar wali kelas menindaklanjutinya.
   */
  // Cermin dua helper penjaga agama dari RaporNilaiController —
  // untuk menentukan mapel agama mana yang wajib bagi siswa.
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

  /**
   * Cek Kelengkapan (permintaan pemilik 2026-12-03): satu tabel
   * per siswa memeriksa isian rapor SEBELUM finalisasi — nilai
   * rapor semua mapel, kehadiran, catatan wali, kokurikuler,
   * ekskul, dan (semester genap) kenaikan. Sifatnya pemeriksaan
   * saja; tidak mengubah data apa pun.
   */
  public function cekKelengkapan(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $anggota = $this->anggota($rombel);
    $anggotaIds = $anggota->pluck('id')->all();
    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';

    $hasil = $this->hitungKelengkapan($rombel, $anggota, $semesterGenap);
    $cek = $hasil['cek'];
    $jmlSiap = $hasil['jmlSiap'];

    return view('content.rapor.kelas-cek', compact(
      'semester', 'rombel', 'cek', 'semesterGenap', 'jmlSiap'
    ));
  }

  /**
   * Hitungan kelengkapan isian rapor per siswa — dipakai
   * halaman Cek Kelengkapan dan penjaga Finalisasi (keduanya
   * harus menilai dengan aturan yang persis sama).
   */
  private function hitungKelengkapan(Rombel $rombel, $anggota, bool $semesterGenap): array
  {
    // Siswa yang sudah tidak aktif (registrasi terakhir bukan
    // 'aktif' — keluar/pindah/lulus di tengah semester) bukan
    // lagi tanggungan kelengkapan rombel ini: dikeluarkan dari
    // pemeriksaan, sejalan dengan halaman input nilai guru,
    // supaya finalisasi tidak terkunci oleh siswa yang sudah
    // tidak ada di kelas. Nilai mereka yang sudah tersimpan
    // tetap tercetak di rapor/leger.
    $anggota->loadMissing('siswa.registrasiTerbaru');
    $anggota = $anggota->filter(function ($a) {
      $status = $a->siswa?->registrasiTerbaru?->status;
      return $status === null || $status === 'aktif';
    })->values();

    $anggotaIds = $anggota->pluck('id')->all();

    $pengampu = Pengampu::with(['mapping.masterMapel'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get();

    $naPerSiswa = [];
    $naDeskripsiOk = [];
    foreach (RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->whereNotNull('nilai_akhir')->get() as $n) {
      $naPerSiswa[$n->anggota_rombel_id][$n->mapel_master_id] = $n->status;
      // Deskripsi wajib (keputusan pemilik 2026-12-03): nilai
      // tanpa deskripsi capaian belum dianggap lengkap.
      // Cukup salah satu terisi: capaian terendah sah kosong
      // bila semua TP tuntas (sama seperti penjaga kirim).
      $naDeskripsiOk[$n->anggota_rombel_id][$n->mapel_master_id] =
        trim((string) $n->deskripsi_tertinggi) !== '' || trim((string) $n->deskripsi_terendah) !== '';
    }

    $pelengkap = RaporPelengkap::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->get()->keyBy('anggota_rombel_id');

    $adaPresensi = Presensi::whereIn('siswa_id', $anggota->pluck('siswa_id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->distinct()->pluck('siswa_id')->flip()->all();

    $narasiKoku = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->get()->keyBy('anggota_rombel_id');

    // Ekskul per siswa per kelas ekskul — supaya yang belum
    // dinilai bisa disebut NAMA ekskulnya (permintaan pemilik).
    $pesertaRows = RaporKelasEkskulPeserta::whereIn('anggota_rombel_id', $anggotaIds)->get();
    $kelasEkskul = RaporKelasEkskul::with('ekskul')
      ->whereIn('id', $pesertaRows->pluck('kelas_ekskul_id')->unique()->all())
      ->get()->keyBy('id');
    $ekskulPerSiswa = [];
    foreach ($pesertaRows as $pr) {
      $k = $kelasEkskul[$pr->kelas_ekskul_id] ?? null;
      $ekskulPerSiswa[$pr->anggota_rombel_id][$pr->kelas_ekskul_id] =
        $k?->ekskul?->nama ?? $k?->nama ?? 'Ekskul';
    }
    $nilaiEkskulPerSiswa = [];
    foreach (RaporNilaiEkskul::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)->get() as $ne) {
      $nilaiEkskulPerSiswa[$ne->anggota_rombel_id][$ne->kelas_ekskul_id] = true;
    }

    // Peta mapel wajib periksa. Mapel induk PAYUNG (agama
    // netral & seni gabungan) tidak pernah menyimpan nilai
    // sendiri — nilainya tinggal di master cabangnya — jadi
    // induk tidak diperiksa sebagai mapel tersendiri: agama
    // dinilai lewat cabang sesuai agama siswa, seni lewat
    // cabang terpilih pengampunya. Tanpa ini induk selalu
    // terbaca kurang dan finalisasi tidak pernah lolos.
    $masterBiasa = [];
    $indukAgama = null;
    $indukSeniPengampu = null;
    foreach ($pengampu as $p) {
      $master = $p->mapping?->masterMapel;
      if (!$master) {
        continue;
      }
      if (($master->grup_induk ?? null) === 'AGAMA' && $master->indukAgama() && $this->varianAgamaMaster($master) === null) {
        $indukAgama = $master;
        continue;
      }
      if ($master->indukSeni()) {
        $indukSeniPengampu = $p;
        continue;
      }
      $masterBiasa[$master->id] = $master;
    }
    // Keluarga cabang agama: cabang yang tertaut ke induk
    // digabung cabang yang sudah ber-pengampu di rombel ini.
    $cabangAgama = [];
    if ($indukAgama) {
      foreach ($indukAgama->cabang as $m) {
        if ($this->varianAgamaMaster($m) !== null) {
          $cabangAgama[$m->id] = $m;
        }
      }
      foreach ($masterBiasa as $m) {
        if (($m->grup_induk ?? null) === 'AGAMA' && $this->varianAgamaMaster($m) !== null) {
          $cabangAgama[$m->id] = $m;
        }
      }
    }
    $indukSeniMaster = $indukSeniPengampu?->mapping?->masterMapel;
    $seniTerpilih = $indukSeniPengampu?->cabangTerpilih;

    // Cabang seni yang DITINGGALKAN — dulu dipilih lalu
    // diganti, dan nilainya sudah dibersihkan sampai habis —
    // tidak lagi wajib diperiksa: bukan cabang terpilih
    // induk dan tidak menyimpan nilai akhir apa pun di
    // rombel ini. Tanpa ini, sisa pengampu kosongnya
    // membuat finalisasi tersendat selamanya sesudah guru
    // membetulkan pilihan cabang yang salah. Cabang yang
    // masih bernilai tetap wajib (nilainya ikut tercetak).
    if ($indukSeniPengampu) {
      $terpilihId = $indukSeniPengampu->cabang_terpilih_id;
      foreach (array_keys($masterBiasa) as $mid) {
        $m = $masterBiasa[$mid];
        if (($m->grup_induk ?? null) !== 'SENI' || $mid === $terpilihId) {
          continue;
        }
        $adaNa = false;
        foreach ($naPerSiswa as $perSiswa) {
          if (isset($perSiswa[$mid])) {
            $adaNa = true;
            break;
          }
        }
        if (!$adaNa) {
          unset($masterBiasa[$mid]);
        }
      }
    }

    $cek = [];
    $jmlSiap = 0;
    foreach ($anggota as $a) {
      $agamaSiswa = $this->normAgama($a->siswa?->agama ?? null);
      $kurangMapel = [];
      $deskripsiKurang = [];
      $semuaFinal = true;

      $wajib = $masterBiasa;
      if ($indukAgama) {
        if ($agamaSiswa !== null) {
          $cabangSiswa = null;
          foreach ($cabangAgama as $m) {
            if ($this->varianAgamaMaster($m) === $agamaSiswa) {
              $cabangSiswa = $m;
              break;
            }
          }
          // Agama siswa tidak punya master cabang: yang
          // ditandai kurang adalah induknya (nilainya memang
          // belum bisa diisi di mana pun).
          $wajib[$cabangSiswa?->id ?? $indukAgama->id] = $cabangSiswa ?? $indukAgama;
        } elseif ($cabangAgama === []) {
          $wajib[$indukAgama->id] = $indukAgama;
        } else {
          // Agama siswa tidak terbaca: semua cabang keluarga
          // wajib diperiksa (semantik lama pemeriksaan varian).
          foreach ($cabangAgama as $m) {
            $wajib[$m->id] = $m;
          }
        }
      }
      if ($indukSeniPengampu && $indukSeniMaster) {
        $wajib[$seniTerpilih?->id ?? $indukSeniMaster->id] = $seniTerpilih ?? $indukSeniMaster;
      }

      foreach ($wajib as $master) {
        $varian = $this->varianAgamaMaster($master);
        if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
          continue; // varian agama lain — bukan kewajiban siswa ini
        }
        $st = $naPerSiswa[$a->id][$master->id] ?? null;
        if ($st === null) {
          $kurangMapel[] = $master->nama;
          $semuaFinal = false;
        } elseif ($st !== 'final') {
          $semuaFinal = false;
        }
        if ($st !== null && !($naDeskripsiOk[$a->id][$master->id] ?? false)) {
          $deskripsiKurang[] = $master->nama;
        }
      }
      if ($pengampu->isEmpty()) {
        // Semester migrasi tanpa pengampu: cukup ada nilai rapor.
        $nilaiOk = !empty($naPerSiswa[$a->id]);
        $semuaFinal = $nilaiOk && !in_array('draf', array_values($naPerSiswa[$a->id] ?? []), true);
      } else {
        $nilaiOk = $kurangMapel === [] && $deskripsiKurang === [];
      }

      $pel = $pelengkap[$a->id] ?? null;
      $hadirOk = ($pel && ($pel->hadir_sakit !== null || $pel->hadir_izin !== null || $pel->hadir_alpa !== null))
        || isset($adaPresensi[$a->siswa_id]);
      $catatanOk = $pel && trim((string) $pel->catatan_wali) !== '';
      $kokuOk = isset($narasiKoku[$a->id]) && trim((string) $narasiKoku[$a->id]->narasi) !== '';
      $ekskulKurang = [];
      foreach ($ekskulPerSiswa[$a->id] ?? [] as $kelasId => $namaEkskul) {
        if (!isset($nilaiEkskulPerSiswa[$a->id][$kelasId])) {
          $ekskulKurang[] = $namaEkskul;
        }
      }
      $ekskul = empty($ekskulPerSiswa[$a->id] ?? []) ? 'tidak' : ($ekskulKurang === [] ? 'ok' : 'belum');
      $naikOk = !$semesterGenap || ($pel && trim((string) $pel->kenaikan_teks) !== '');

      $siap = $nilaiOk && $hadirOk && $catatanOk && $kokuOk && $ekskul !== 'belum' && $naikOk;
      if ($siap) {
        $jmlSiap++;
      }
      $cek[] = [
        'anggota' => $a,
        'nilai_ok' => $nilaiOk,
        'kurang_mapel' => $kurangMapel,
        'deskripsi_kurang' => $deskripsiKurang,
        'semua_final' => $semuaFinal,
        'hadir_ok' => $hadirOk,
        'catatan_ok' => $catatanOk,
        'koku_ok' => $kokuOk,
        'ekskul' => $ekskul,
        'ekskul_kurang' => $ekskulKurang,
        'naik_ok' => $naikOk,
        'siap' => $siap,
      ];
    }
    return ['cek' => $cek, 'jmlSiap' => $jmlSiap];
  }

  public function finalisasi(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);

    // Validasi kelengkapan (perintah pemilik 2026-12-03):
    // finalisasi DITOLAK selama masih ada isian rapor yang
    // belum lengkap, dengan aturan yang sama persis seperti
    // halaman Cek Kelengkapan. Pesan merinci jumlah kekurangan
    // per jenis isian.
    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';
    $hasil = $this->hitungKelengkapan($rombel, $this->anggota($rombel), $semesterGenap);
    if ($hasil['jmlSiap'] < count($hasil['cek'])) {
      $c = collect($hasil['cek']);
      $kurang = [];
      $n = $c->where('nilai_ok', false)->count();
      if ($n > 0) {
        $kurang[] = "nilai rapor {$n} siswa belum lengkap";
      }
      $n = $c->where('hadir_ok', false)->count();
      if ($n > 0) {
        $kurang[] = "kehadiran {$n} siswa belum terisi";
      }
      $n = $c->where('catatan_ok', false)->count();
      if ($n > 0) {
        $kurang[] = "catatan wali {$n} siswa belum terisi";
      }
      $n = $c->where('koku_ok', false)->count();
      if ($n > 0) {
        $kurang[] = "kokurikuler {$n} siswa belum terisi";
      }
      $n = $c->where('ekskul', 'belum')->count();
      if ($n > 0) {
        $kurang[] = "ekskul {$n} siswa belum dinilai";
      }
      if ($semesterGenap) {
        $n = $c->where('naik_ok', false)->count();
        if ($n > 0) {
          $kurang[] = "kenaikan/kelulusan {$n} siswa belum terisi";
        }
      }

      return back()->with('error', 'Finalisasi ditolak — rapor rombel ini belum lengkap: ' . implode('; ', $kurang) . '. Periksa rinciannya lewat tombol Cek Kelengkapan, lengkapi dulu, lalu finalisasi lagi.');
    }

    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');

    $jml = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('status', 'draf')
      ->whereNotNull('nilai_akhir')
      ->update([
        'status' => 'final',
        'difinalkan_oleh' => Auth::id(),
        'difinalkan_pada' => now(),
      ]);

    // Catat penanda finalisasi rombel: mulai sekarang guru
    // pengampu tidak dapat lagi membatalkan kirimnya sendiri.
    RaporFinalisasiRombel::updateOrCreate(
      ['rombel_id' => $rombel->id, 'semester_id' => $rombel->semester_id],
      ['difinalkan_oleh' => Auth::id(), 'difinalkan_pada' => now()]
    );

    $sisaKosong = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('status', 'draf')
      ->whereNull('nilai_akhir')
      ->count();

    $pesan = "Finalisasi selesai: {$jml} nilai rapor dikunci untuk {$rombel->nama_rombel}.";
    if ($sisaKosong > 0) {
      $pesan .= " Perhatian: {$sisaKosong} baris nilai masih kosong dan TIDAK ikut dikunci (tetap draf) — lengkapi dulu lewat guru pengampunya, lalu finalisasi lagi.";
    }

    return back()->with('success', $pesan);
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

    // Penanda finalisasi ikut dicabut — guru dapat mengisi dan
    // membatalkan kirimnya lagi seperti sebelum finalisasi.
    RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->delete();

    return back()->with('success', "Kunci dibuka: {$jml} nilai rapor kembali berstatus draf.");
  }
}
