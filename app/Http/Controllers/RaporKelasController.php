<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\KonteksSekolah;

use App\Http\Controllers\Concerns\JawabAjax;

use App\Models\AiPengaturan;
use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Presensi;
use App\Models\Ptk;
use App\Models\RaporCatatanPesanUmum;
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
use App\Support\GeminiAi;
use App\Support\PrestasiRapor;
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
 * Finalisasi & Buka Kunci hanya wali kelas rombel itu sendiri
 * atau Admin; Operator Sekolah hanya memantau status final.
 */
class RaporKelasController extends Controller
{
  use JawabAjax, KonteksSekolah;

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

  /**
   * Keputusan pemilik 2026-12-13: Finalisasi dan Buka Kunci
   * Finalisasi hanya oleh wali kelas rombel itu sendiri atau
   * Admin. Operator Sekolah hanya memantau sudah final apa
   * belum — tidak diberi tombol maupun wewenang keduanya
   * (kecuali bila ia juga wali kelas rombel itu).
   */
  private function bolehKelolaFinalisasi(Rombel $rombel): bool
  {
    return Auth::user()->hasRole('Admin') || $this->adalahWali($rombel);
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
    // Aturan bersama; non-Admin tanpa PTK ditolak (403),
    // bukan melihat semua rombel.
    return $this->konteksSekolahAktifId();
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
      if (!$sekolahId) {
        // Admin belum memilih sekolah: daftar kosong +
        // pemilih tampil. Non-Admin tanpa PTK sudah ditolak
        // 403 di konteks di atas.
        return collect();
      }
      $q->where('sekolah_id', $sekolahId);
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
    $anggotaAktifIds = [];
    $agamaAnggota = [];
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
          $anggotaAktifIds[$ag->id] = true;
          $agamaAnggota[$ag->id] = $this->normAgama($ag->siswa?->agama ?? null);
        }
        $anggotaKeRombel[$ag->id] = $ag->rombel_id;
      }
    }
    $naPerRombel = [];
    if ($anggotaAktifIds !== []) {
      // Hanya siswa aktif semester ini yang dihitung di kartu,
      // sama seperti Status: nilai lama siswa nonaktif dan
      // baris semester lain tidak ikut menggelembungkan hitungan.
      foreach (RaporNilaiAkhir::whereIn('anggota_rombel_id', array_keys($anggotaAktifIds))
        ->where('semester_id', $semester->id)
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

    // Ringkasan mapel terkirim/belum untuk dialog Finalisasi
    // & Buka (SweetAlert, keputusan pemilik 2026-12-13):
    // finalisasi hanya boleh bila semua mapel bernilai sudah
    // dikirim guru, jadi wali harus melihat mapel + guru mana
    // yang belum Kirim. Dihitung dari baris nilai akhir
    // bernilai milik anggota aktif yang BERHAK atas mapelnya:
    // induk payung agama/seni tidak dihitung (nilainya tinggal
    // di cabang), baris siswa beda agama tidak dihitung, dan
    // mapel tanpa siswa berhak tidak menghalangi. Mapel
    // terbaca Dikirim bila semua baris berhaknya berpenanda
    // dikirim_guru_pada, selain itu Belum Dikirim.
    $guruPerRombelMapel = [];
    if ($rombelIds !== []) {
      foreach (Pengampu::with(['mapping.masterMapel', 'ptk', 'cabangTerpilih'])
        ->whereIn('rombel_id', $rombelIds)
        ->where('semester_id', $semester->id)->get() as $pg) {
        $masterPg = $pg->mapping?->masterMapel;
        if (!$masterPg || !$pg->ptk) {
          continue;
        }
        // Pengampu induk payung: gurunya adalah guru cabang
        // terpilihnya, bukan guru induknya.
        $midPg = $this->masterPayung($masterPg)
          ? $pg->cabang_terpilih_id
          : $masterPg->id;
        if ($midPg) {
          $guruPerRombelMapel[$pg->rombel_id][$midPg][$pg->ptk->nama_ptk] = true;
        }
      }
    }
    $mapelPerRombel = [];
    if ($anggotaAktifIds !== []) {
      $naRows = RaporNilaiAkhir::whereIn('anggota_rombel_id', array_keys($anggotaAktifIds))
        ->where('semester_id', $semester->id)
        ->whereNotNull('nilai_akhir')
        ->get(['anggota_rombel_id', 'mapel_master_id', 'dikirim_guru_pada']);
      $masterRows = MapelMaster::whereIn('id', $naRows->pluck('mapel_master_id')->unique()->all())
        ->get()->keyBy('id');
      foreach ($naRows as $row) {
        $master = $masterRows[$row->mapel_master_id] ?? null;
        if ($master && $this->masterPayung($master)) {
          continue;
        }
        $varian = $master ? $this->varianAgamaMaster($master) : null;
        $agamaSiswa = $agamaAnggota[$row->anggota_rombel_id] ?? null;
        if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
          continue; // siswa terblokir agama di mapel ini
        }
        $rid = $anggotaKeRombel[$row->anggota_rombel_id];
        $mid = $row->mapel_master_id;
        $mapelPerRombel[$rid][$mid]['nama'] = $master?->nama ?? ('Mapel #' . $mid);
        $mapelPerRombel[$rid][$mid]['semua_terkirim'] =
          ($mapelPerRombel[$rid][$mid]['semua_terkirim'] ?? true) && $row->dikirim_guru_pada !== null;
      }
    }
    $jenjangPerSekolah = $rombelIds === [] ? collect()
      : Sekolah::whereIn('id', $rombels->pluck('sekolah_id')->unique()->all())->pluck('jenjang', 'id');

    $ringkasan = [];
    foreach ($rombels as $r) {
      $na = $naPerRombel[$r->id] ?? [];
      $terkirim = collect($mapelPerRombel[$r->id] ?? [])
        ->filter(fn ($m) => $m['semua_terkirim'])->pluck('nama')->sort()->values()->all();
      $belumDikirim = collect($mapelPerRombel[$r->id] ?? [])
        ->reject(fn ($m) => $m['semua_terkirim'])->pluck('nama')->sort()->values()->all();
      $belumDenganGuru = collect($mapelPerRombel[$r->id] ?? [])
        ->reject(fn ($m) => $m['semua_terkirim'])
        ->map(function ($m, $mid) use ($guruPerRombelMapel, $r) {
          $guru = array_keys($guruPerRombelMapel[$r->id][$mid] ?? []);
          sort($guru);

          return $m['nama'] . ($guru === [] ? '' : ' (' . implode(', ', $guru) . ')');
        })->sort()->values()->all();
      $daftar = fn (array $nama) => $nama === [] ? '<em>tidak ada</em>'
        : '<strong>' . implode('</strong>, <strong>', array_map(fn ($n) => e($n), $nama)) . '</strong>';
      // Isi dialog SweetAlert Finalisasi/Buka. Keputusan
      // pemilik 2026-12-13: finalisasi hanya bila semua mapel
      // sudah dikirim guru — bila masih ada yang belum, dialog
      // menyatakan belum bisa (tanpa tombol lanjut) dan
      // menyebut mapel + gurunya; penjaga server menolak juga.
      $pesanFinalisasi = $belumDikirim === []
        ? 'Semua mapel yang sudah bernilai sudah dikirim guru (' . $daftar($terkirim) . '). '
          . 'Finalisasi akan mengunci nilai rapor rombel ini; sesudah final, perubahan harus lewat tombol Buka.'
        : 'Finalisasi <strong>belum bisa</strong> dilakukan: masih ada mapel yang belum dikirim guru.<br><br>'
          . 'Mapel yang <strong>BELUM dikirim</strong>: ' . $daftar($belumDenganGuru) . '.<br><br>'
          . 'Ingatkan guru pengampunya untuk menekan <strong>Kirim</strong> pada mapel itu, '
          . 'baru sesudah semua mapel terkirim rombel ini bisa difinalisasi.';
      $pesanBuka = 'Buka kunci finalisasi rombel ini?<br><br>'
        . 'Nilai mapel yang sudah dikirim guru (' . $daftar($terkirim) . ') tetap terkunci berstatus Dikirim; '
        . 'nilai mapel yang belum dikirim (' . $daftar($belumDikirim) . ') kembali draf dan bisa diubah lagi.';
      $ringkasan[$r->id] = [
        'siswa' => $anggotaPerRombel[$r->id] ?? 0,
        'draf' => (int) ($na['draf'] ?? 0),
        'final' => (int) ($na['final'] ?? 0),
        'bisa_isi' => $this->adalahWali($r),
        'bisa_finalisasi' => $this->bolehKelolaFinalisasi($r),
        'sudah_finalisasi' => isset($finalisasiSet[$r->id]),
        'kelas_akhir' => $this->kelasAkhir($r, $jenjangPerSekolah[$r->sekolah_id] ?? null),
        'pesan_finalisasi' => $pesanFinalisasi,
        'finalisasi_terhalang' => $belumDikirim !== [],
        'pesan_buka' => $pesanBuka,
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

  /**
   * Keputusan akhir semester yang sah untuk rombel ini:
   * kelas akhir Lulus/Tidak Lulus, selainnya Naik/Tidak Naik.
   * Satu daftar untuk form, simpan, dan cek kelengkapan.
   */
  private function keputusanSah(Rombel $rombel): array
  {
    return $this->kelasAkhir($rombel)
      ? ['lulus' => 'Lulus', 'tidak_lulus' => 'Tidak Lulus']
      : ['naik' => 'Naik', 'tidak_naik' => 'Tidak Naik'];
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
      return back()->with('error', 'Rombel ini sudah difinalisasi — kehadiran tidak dapat diubah lagi, termasuk lewat impor. Minta wali kelas/Admin membuka kunci finalisasi lewat Rapor Kelas bila perlu mengubahnya.');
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
    $adalahWali = $this->adalahWali($rombel);
    $bolehUbah = $adalahWali && !$this->sudahFinalisasi($rombel);
    $aiAktif = AiPengaturan::ambil($rombel->sekolah_id)?->siap() ?? false;
    $pesanUmum = RaporCatatanPesanUmum::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->value('pesan') ?? '';

    return view('content.rapor.kelas-catatan', array_merge(
      compact('semester', 'rombel', 'bolehUbah', 'adalahWali', 'aiAktif', 'pesanUmum'),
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
      return $this->jawabAjax($request, false, 'Rombel ini sudah difinalisasi — kehadiran, catatan, dan keputusan kenaikan/kelulusan tidak dapat diubah lagi. Minta wali kelas/Admin membuka kunci finalisasi lewat Rapor Kelas bila perlu mengubahnya.');
    }
    $anggota = $this->anggota($rombel)->keyBy('id');
    $pelengkapLama = RaporPelengkap::whereIn('anggota_rombel_id', $anggota->keys()->all())
      ->where('semester_id', $rombel->semester_id)->get()->keyBy('anggota_rombel_id');

    // Keputusan kenaikan/kelulusan divalidasi sebelum apa pun
    // disimpan: hanya nilai sah rombel ini pada semester genap.
    // Teks keterangan opsional, maks 150 sesuai kolomnya.
    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';
    $keputusanSah = $this->keputusanSah($rombel);
    foreach ((array) $request->input('lengkap', []) as $anggotaId => $isi) {
      $a = $anggota->get((int) $anggotaId);
      if (!$a || !is_array($isi)) {
        continue;
      }
      $nama = $a->siswa?->nama_siswa ?? 'Siswa';
      if (array_key_exists('kenaikan_status', $isi)) {
        $status = trim((string) ($isi['kenaikan_status'] ?? ''));
        if ($status !== '' && (!$semesterGenap || !isset($keputusanSah[$status]))) {
          return $this->jawabAjax($request, false,
            "Keputusan untuk {$nama} tidak sah untuk rombel ini. Pilih "
            . implode(' atau ', array_values($keputusanSah))
            . ' pada semester genap, lalu simpan lagi.');
        }
      }
      if (array_key_exists('kenaikan_teks', $isi)
        && mb_strlen(trim((string) ($isi['kenaikan_teks'] ?? ''))) > 150) {
        return $this->jawabAjax($request, false,
          "Teks keterangan untuk {$nama} terlalu panjang (maks 150 huruf). Pendekkan, lalu simpan lagi.");
      }
    }

    DB::transaction(function () use ($request, $rombel, $anggota, $pelengkapLama) {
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
          // Simpan manual yang MENGUBAH teks menjadikan catatan
          // manual murni lagi: penanda AI dan Nilai Berubah
          // gugur. Teks yang sama tidak menyentuh penanda.
          $lama = $pelengkapLama[$a->id] ?? null;
          if ($catatanBersih !== trim((string) ($lama->catatan_wali ?? ''))) {
            $nilai['catatan_ai'] = false;
            $nilai['catatan_nilai_berubah'] = false;
          }
        }
        if (array_key_exists('pesan_khusus', $isi)) {
          $pesanKhusus = TeksCapaian::bersihkanKalimat((string) $isi['pesan_khusus']);
          $nilai['pesan_khusus'] = $pesanKhusus === '' ? null : $pesanKhusus;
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

    // Pesan umum sekelas untuk AI hanya dikirim halaman
    // Catatan Wali Kelas; halaman pelengkap lain tidak
    // menyentuhnya.
    if ($request->has('pesan_umum')) {
      $pesanUmum = TeksCapaian::bersihkanKalimat((string) $request->input('pesan_umum', ''));
      RaporCatatanPesanUmum::updateOrCreate(
        ['rombel_id' => $rombel->id, 'semester_id' => $rombel->semester_id],
        ['sekolah_id' => $rombel->sekolah_id, 'pesan' => $pesanUmum === '' ? null : $pesanUmum]
      );
    }

    return $this->jawabAjax($request, true, 'Pelengkap rapor disimpan.');
  }

  // ── AI CATATAN WALI KELAS (keputusan pemilik 2026-12-13) ──────
  // Dua mode: kotak kosong disusun dari data, catatan manual
  // dirapikan. Hasil hanya draf (modal sebelum vs sesudah /
  // modal draf massal); tersimpan hanya lewat Terapkan.
  // Nama siswa tidak dikirim ke AI.

  private function aiCatatanSiap(Rombel $rombel)
  {
    $ai = AiPengaturan::ambil($rombel->sekolah_id);

    return $ai && $ai->siap() ? $ai : null;
  }

  /**
   * Fakta satu siswa untuk AI + kelengkapannya.
   * Inti (nilai akhir/deskripsi capaian + kehadiran) kosong =
   * generate ditolak. Pelengkap (ekskul, narasi koku, status
   * kenaikan semester genap) kosong = peringatan, wali yang
   * memutuskan lanjut.
   *
   * @return array{fakta: string, inti_kurang: array, pelengkap_kurang: array}
   */
  private function faktaCatatanSiswa(Rombel $rombel, $semester, $a, array $konteks): array
  {
    $pel = $konteks['pelengkap'][$a->id] ?? null;
    $baris = [];
    $baris[] = '- Kelas: tingkat ' . $rombel->tingkat . ' (' . $rombel->nama_rombel . '), semester '
      . strtolower((string) ($semester->semester ?? '')) . ' ' . ($semester->tahun_pelajaran ?? '');

    // Gambaran nilai akhir (nama mapel saja untuk terkuat/perlu penguatan).
    $nilaiRows = $konteks['nilaiAkhir'][$a->id] ?? [];
    $intiKurang = [];
    if ($nilaiRows === []) {
      $intiKurang[] = 'nilai akhir dan deskripsi capaian';
    } else {
      $rata = array_sum(array_column($nilaiRows, 'nilai')) / count($nilaiRows);
      $tuntas = 0;
      $perlu = [];
      foreach ($nilaiRows as $n) {
        if ($n['perlu_penguatan']) {
          $perlu[] = $n['mapel'];
        } else {
          $tuntas++;
        }
      }
      $urut = $nilaiRows;
      usort($urut, fn ($x, $y) => $y['nilai'] <=> $x['nilai']);
      $terkuat = array_column(array_slice($urut, 0, 2), 'mapel');
      $baris[] = '- Rata-rata nilai akhir: ' . number_format($rata, 1, ',', '.')
        . ' dari ' . count($nilaiRows) . ' mata pelajaran, ' . $tuntas . ' tuntas';
      $baris[] = '- Mata pelajaran terkuat: ' . implode(', ', $terkuat);
      $baris[] = '- Mata pelajaran perlu penguatan: ' . ($perlu !== [] ? implode(', ', $perlu) : 'tidak ada');
    }

    // Kehadiran: timpaan wali menang atas hitungan presensi.
    $hitung = $konteks['hadirHitung'][$a->id] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $adaTimpaan = $pel && ($pel->hadir_sakit !== null || $pel->hadir_izin !== null || $pel->hadir_alpa !== null);
    $adaPresensi = isset($konteks['adaPresensiSiswa'][$a->siswa_id]);
    if (!$adaTimpaan && !$adaPresensi) {
      $intiKurang[] = 'kehadiran';
    } else {
      $sakit = $pel?->hadir_sakit !== null ? (int) $pel->hadir_sakit : $hitung['sakit'];
      $izin = $pel?->hadir_izin !== null ? (int) $pel->hadir_izin : $hitung['izin'];
      $alpa = $pel?->hadir_alpa !== null ? (int) $pel->hadir_alpa : $hitung['alpa'];
      $baris[] = "- Kehadiran semester ini: sakit {$sakit} hari, izin {$izin} hari, tanpa keterangan {$alpa} hari";
    }

    $pelengkapKurang = [];
    $ekskul = $konteks['ekskul'][$a->id] ?? [];
    if ($ekskul === []) {
      $pelengkapKurang[] = 'ekstrakurikuler';
    } else {
      foreach ($ekskul as $e) {
        $baris[] = '- Ekstrakurikuler: ' . $e;
      }
    }

    $narasi = trim((string) ($konteks['narasiKoku'][$a->id] ?? ''));
    if ($narasi === '') {
      $pelengkapKurang[] = 'deskripsi kokurikuler';
    } else {
      $baris[] = '- Ringkasan kokurikuler: ' . $narasi;
    }

    if (strtolower((string) ($semester->semester ?? '')) === 'genap') {
      $status = trim((string) ($pel->kenaikan_status ?? ''));
      $label = ['naik' => 'naik kelas', 'tidak_naik' => 'tidak naik kelas',
        'lulus' => 'lulus', 'tidak_lulus' => 'tidak lulus'][$status] ?? null;
      if ($label === null) {
        $pelengkapKurang[] = 'status kenaikan/kelulusan';
      } else {
        $baris[] = '- Keputusan akhir semester: ' . $label;
      }
    }

    return [
      'fakta' => implode("\n", $baris),
      'inti_kurang' => $intiKurang,
      'pelengkap_kurang' => $pelengkapKurang,
    ];
  }

  /** Data bersama fakta catatan satu rombel (nilai, ekskul, koku, presensi). */
  private function konteksFaktaCatatan(Rombel $rombel, $anggota): array
  {
    $anggotaIds = $anggota->pluck('id')->all();
    $nilaiAkhir = [];
    foreach (RaporNilaiAkhir::with('mapelMaster')
      ->whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->whereNotNull('nilai_akhir')->get() as $n) {
      // Baris tanpa deskripsi capaian sama sekali tidak ikut
      // gambaran: nilainya belum bisa diceritakan.
      if (trim((string) $n->deskripsi_tertinggi) === '' && trim((string) $n->deskripsi_terendah) === '') {
        continue;
      }
      $nilaiAkhir[$n->anggota_rombel_id][] = [
        'mapel' => $n->mapelMaster?->nama ?? 'Mata pelajaran',
        'nilai' => (float) $n->nilai_akhir,
        'perlu_penguatan' => trim((string) $n->deskripsi_terendah) !== '',
      ];
    }

    $ekskul = [];
    foreach (RaporNilaiEkskul::with('ekskul')
      ->whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)->get() as $ne) {
      $predikat = RaporNilaiEkskul::PREDIKAT[$ne->predikat] ?? trim((string) $ne->predikat);
      $ekskul[$ne->anggota_rombel_id][] = ($ne->ekskul?->nama ?? 'Ekstrakurikuler')
        . ($predikat !== '' ? ' (predikat ' . $predikat . ')' : '');
    }

    $narasiKoku = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $rombel->semester_id)
      ->pluck('narasi', 'anggota_rombel_id')->all();

    $adaPresensiSiswa = Presensi::whereIn('siswa_id', $anggota->pluck('siswa_id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->distinct()->pluck('siswa_id')->flip()->all();

    return compact('nilaiAkhir', 'ekskul', 'narasiKoku', 'adaPresensiSiswa');
  }

  /** Penjaga bersama endpoint AI catatan: wali + belum finalisasi + AI siap. */
  private function penjagaAiCatatan(Rombel $rombel)
  {
    $this->pastikanWali($rombel);
    if ($this->sudahFinalisasi($rombel)) {
      return [null, response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi — catatan wali terkunci.'], 422)];
    }
    $ai = $this->aiCatatanSiap($rombel);
    if (!$ai) {
      return [null, response()->json(['ok' => false, 'pesan' => 'AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator.'], 422)];
    }

    return [$ai, null];
  }

  /** Pesan khusus efektif: per siswa menang atas pesan umum sekelas. */
  private function pesanKhususEfektif(string $khusus, string $umum): string
  {
    return $khusus !== '' ? $khusus : $umum;
  }

  /**
   * Simpan pesan umum sekelas + pesan khusus per siswa untuk AI
   * dari modal persiapan (satu siswa maupun massal). Dipanggil
   * saat Generate ditekan, sebelum AI berjalan, agar pesan tetap
   * tersimpan walau generate gagal atau draf dibatalkan.
   */
  public function catatanAiSimpanPesan(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    if ($this->sudahFinalisasi($rombel)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi — catatan wali terkunci.'], 422);
    }
    $items = json_decode((string) $request->input('items_json', ''), true);
    $anggota = $this->anggota($rombel)->keyBy('id');
    DB::transaction(function () use ($request, $rombel, $anggota, $items) {
      if ($request->has('pesan_umum')) {
        $pesanUmum = TeksCapaian::bersihkanKalimat((string) $request->input('pesan_umum', ''));
        RaporCatatanPesanUmum::updateOrCreate(
          ['rombel_id' => $rombel->id, 'semester_id' => $rombel->semester_id],
          ['sekolah_id' => $rombel->sekolah_id, 'pesan' => $pesanUmum === '' ? null : $pesanUmum]
        );
      }
      foreach (is_array($items) ? $items : [] as $item) {
        $a = $anggota->get((int) ($item['anggota_id'] ?? 0));
        if (!$a || !array_key_exists('pesan_khusus', (array) $item)) {
          continue;
        }
        $pesanKhusus = TeksCapaian::bersihkanKalimat((string) $item['pesan_khusus']);
        RaporPelengkap::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
          [
            'sekolah_id' => $rombel->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'pesan_khusus' => $pesanKhusus === '' ? null : $pesanKhusus,
          ]
        );
      }
    });

    return response()->json(['ok' => true, 'pesan' => 'Pesan untuk AI tersimpan.']);
  }

  /** Susun/rapikan catatan satu siswa dengan AI (draf, tidak menyimpan). */
  public function catatanAiSatu(Request $request, int $rombelId, int $anggotaId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    [$ai, $tolak] = $this->penjagaAiCatatan($rombel);
    if ($tolak) {
      return $tolak;
    }
    $konteks = $this->konteksPelengkap($rombel);
    $a = $konteks['anggota']->firstWhere('id', $anggotaId);
    abort_if(!$a, 404);
    $konteks += $this->konteksFaktaCatatan($rombel, $konteks['anggota']);
    $fakta = $this->faktaCatatanSiswa($rombel, $semester, $a, $konteks);
    if ($fakta['inti_kurang'] !== []) {
      return response()->json(['ok' => false, 'pesan' =>
        'Catatan belum bisa disusun AI: data inti ' . implode(' dan ', $fakta['inti_kurang'])
        . ' siswa ini belum ada. Lengkapi dulu, lalu coba lagi.'], 422);
    }
    if ($fakta['pelengkap_kurang'] !== [] && !$request->boolean('paksa')) {
      return response()->json([
        'ok' => false,
        'perlu_konfirmasi' => true,
        'kurang' => $fakta['pelengkap_kurang'],
        'pesan' => 'Data pelengkap belum lengkap: ' . implode(', ', $fakta['pelengkap_kurang'])
          . ' belum ada. Catatan tetap bisa disusun dari data yang ada.',
      ], 422);
    }
    $catatanManual = TeksCapaian::bersihkanKalimat((string) $request->input('catatan', ''));
    $pesan = $this->pesanKhususEfektif(
      TeksCapaian::bersihkanKalimat((string) $request->input('pesan_khusus', '')),
      TeksCapaian::bersihkanKalimat((string) $request->input('pesan_umum', ''))
    );
    try {
      $hasil = GeminiAi::susunCatatanWali($ai->kunci_api, $ai->model, $fakta['fakta'], $catatanManual, $pesan);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
    if ($hasil === '') {
      return response()->json(['ok' => false, 'pesan' => 'AI tidak memberi hasil yang terbaca. Coba lagi.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI siap — periksa, lalu tekan Terapkan.',
      'teks' => $hasil,
      'kurang' => $fakta['pelengkap_kurang'],
    ]);
  }

  /** Susun/rapikan catatan seluruh siswa rombel (draf modal). */
  public function catatanAiSemua(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    [$ai, $tolak] = $this->penjagaAiCatatan($rombel);
    if ($tolak) {
      return $tolak;
    }
    $mentah = (string) $request->input('items_json', '');
    $isian = json_decode($mentah, true);
    $isianPerAnggota = [];
    if (is_array($isian)) {
      foreach ($isian as $baris) {
        if (is_array($baris) && isset($baris['anggota_id'])) {
          $isianPerAnggota[(int) $baris['anggota_id']] = $baris;
        }
      }
    }
    $pesanUmum = TeksCapaian::bersihkanKalimat((string) $request->input('pesan_umum', ''));
    $konteks = $this->konteksPelengkap($rombel);
    $konteks += $this->konteksFaktaCatatan($rombel, $konteks['anggota']);

    $items = [];
    $infoPerAnggota = [];
    $dilewatiInti = [];
    foreach ($konteks['anggota'] as $a) {
      $fakta = $this->faktaCatatanSiswa($rombel, $semester, $a, $konteks);
      if ($fakta['inti_kurang'] !== []) {
        $dilewatiInti[] = ($a->siswa?->nama_siswa ?? 'Siswa')
          . ' (' . implode(' dan ', $fakta['inti_kurang']) . ' belum ada)';
        continue;
      }
      $isi = $isianPerAnggota[$a->id] ?? [];
      $catatanManual = TeksCapaian::bersihkanKalimat((string) ($isi['catatan']
        ?? $konteks['pelengkap'][$a->id]->catatan_wali ?? ''));
      $pesan = $this->pesanKhususEfektif(
        TeksCapaian::bersihkanKalimat((string) ($isi['pesan_khusus']
          ?? $konteks['pelengkap'][$a->id]->pesan_khusus ?? '')),
        $pesanUmum
      );
      $items[(int) $a->id] = [$fakta['fakta'], $catatanManual, $pesan];
      $infoPerAnggota[$a->id] = [
        'nama' => $a->siswa?->nama_siswa ?? '-',
        'kurang' => $fakta['pelengkap_kurang'],
        'pernah_disunting' => $catatanManual !== '',
      ];
    }
    if ($items === []) {
      return response()->json(['ok' => false, 'pesan' =>
        'Tidak ada siswa yang bisa disusun catatannya: data inti semua siswa belum lengkap.'], 422);
    }
    try {
      $hasil = GeminiAi::susunCatatanWaliBanyak($ai->kunci_api, $ai->model, $items);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
    $draf = [];
    foreach ($hasil as $anggotaId => $teks) {
      $draf[] = [
        'anggota_id' => $anggotaId,
        'nama' => $infoPerAnggota[$anggotaId]['nama'],
        'teks' => $teks,
        'kurang' => $infoPerAnggota[$anggotaId]['kurang'],
        'pernah_disunting' => $infoPerAnggota[$anggotaId]['pernah_disunting'],
      ];
    }
    if ($draf === []) {
      return response()->json(['ok' => false, 'pesan' => 'AI tidak memberi hasil yang terbaca. Coba lagi.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI untuk ' . count($draf) . ' siswa siap. Pilih yang ingin diterapkan.'
        . ($dilewatiInti !== []
          ? ' Dilewati karena data inti belum lengkap: ' . implode('; ', $dilewatiInti) . '.'
          : ''),
      'items' => $draf,
    ]);
  }

  /** Terapkan draf AI terpilih (items_json) sebagai catatan wali berpenanda AI. */
  public function catatanAiTerapkan(Request $request, int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    $this->pastikanWali($rombel);
    if ($this->sudahFinalisasi($rombel)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi — catatan wali terkunci.'], 422);
    }
    $mentah = (string) $request->input('items_json', '');
    $items = json_decode($mentah, true);
    if (!is_array($items) || $items === []) {
      return response()->json(['ok' => false, 'pesan' =>
        'Daftar terpilih tidak terbaca (diterima ' . strlen($mentah) . ' karakter). Coba lagi.'], 422);
    }
    $anggota = $this->anggota($rombel)->keyBy('id');
    $tersimpan = 0;
    $diterapkan = [];
    DB::transaction(function () use ($items, $rombel, $anggota, &$tersimpan, &$diterapkan) {
      foreach ($items as $item) {
        $a = $anggota->get((int) ($item['anggota_id'] ?? 0));
        if (!$a) {
          continue;
        }
        $teks = TeksCapaian::bersihkanKalimat((string) ($item['teks'] ?? ''));
        if ($teks === '') {
          continue;
        }
        $nilai = [
          'sekolah_id' => $rombel->sekolah_id,
          'siswa_id' => $a->siswa_id,
          'catatan_wali' => $teks,
          'catatan_ai' => true,
          'catatan_nilai_berubah' => false,
        ];
        if (array_key_exists('pesan_khusus', (array) $item)) {
          $pesanKhusus = TeksCapaian::bersihkanKalimat((string) $item['pesan_khusus']);
          $nilai['pesan_khusus'] = $pesanKhusus === '' ? null : $pesanKhusus;
        }
        RaporPelengkap::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $rombel->semester_id],
          $nilai
        );
        $tersimpan++;
        $diterapkan[] = ['anggota_id' => (int) $a->id, 'teks' => $teks];
      }
    });
    if ($tersimpan === 0) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak ada catatan yang diterapkan.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => "Catatan {$tersimpan} siswa diterapkan dari draf AI.",
      'items' => $diterapkan,
    ]);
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
    // Syarat finalisasi selain kelengkapan isian: semua mapel
    // sudah dikirim guru (keputusan pemilik 2026-12-13).
    $belumDikirim = $this->mapelBelumDikirim($rombel, $anggota);

    return view('content.rapor.kelas-cek', compact(
      'semester', 'rombel', 'cek', 'semesterGenap', 'jmlSiap', 'belumDikirim'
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

    $keputusanSah = $this->keputusanSah($rombel);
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
      // Kelengkapan membaca KEPUTUSAN tersimpan, bukan teks
      // keterangan: keterangan boleh kosong (rapor menulis
      // otomatis dari keputusan). Semester ganjil belum
      // waktunya memutuskan, jadi tidak menghalangi.
      $keputusan = trim((string) ($pel->kenaikan_status ?? ''));
      $naikOk = !$semesterGenap || isset($keputusanSah[$keputusan]);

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
        'keputusan_label' => $keputusanSah[$keputusan] ?? null,
        'siap' => $siap,
      ];
    }
    return ['cek' => $cek, 'jmlSiap' => $jmlSiap];
  }

  /** Master induk payung agama/seni (nilainya tinggal di cabang). */
  private function masterPayung($master): bool
  {
    return $master->indukSeni()
      || ($master->indukAgama() && $this->varianAgamaMaster($master) === null);
  }

  /**
   * Mapel bernilai yang belum dikirim guru (keputusan pemilik
   * 2026-12-13: finalisasi hanya bila semua mapel sudah
   * dikirim guru). Dihitung atas siswa aktif yang berhak atas
   * mapelnya: induk payung agama/seni tidak menghalangi
   * (cabang bernilai wajib terkirim seperti mapel lain),
   * siswa nonaktif dan terblokir agama tidak dihitung, mapel
   * tanpa siswa berhak tidak menghalangi.
   *
   * @return array<int, array{nama: string, guru: string[]}>
   */
  private function mapelBelumDikirim(Rombel $rombel, $anggota): array
  {
    $anggota->loadMissing('siswa.registrasiTerbaru');
    $anggota = $anggota->filter(function ($a) {
      $status = $a->siswa?->registrasiTerbaru?->status;
      return $status === null || $status === 'aktif';
    })->values();
    if ($anggota->isEmpty()) {
      return [];
    }
    $agamaAnggota = $anggota->mapWithKeys(
      fn ($a) => [$a->id => $this->normAgama($a->siswa?->agama ?? null)]
    )->all();

    $guruPerMapel = [];
    foreach (Pengampu::with(['mapping.masterMapel', 'ptk'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->get() as $pg) {
      $masterPg = $pg->mapping?->masterMapel;
      if (!$masterPg || !$pg->ptk) {
        continue;
      }
      $midPg = $this->masterPayung($masterPg) ? $pg->cabang_terpilih_id : $masterPg->id;
      if ($midPg) {
        $guruPerMapel[$midPg][$pg->ptk->nama_ptk] = true;
      }
    }

    $rows = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->whereNotNull('nilai_akhir')
      ->whereNull('dikirim_guru_pada')
      ->get(['anggota_rombel_id', 'mapel_master_id']);
    if ($rows->isEmpty()) {
      return [];
    }
    $masterRows = MapelMaster::whereIn('id', $rows->pluck('mapel_master_id')->unique()->all())
      ->get()->keyBy('id');

    $belum = [];
    foreach ($rows as $row) {
      $master = $masterRows[$row->mapel_master_id] ?? null;
      if ($master && $this->masterPayung($master)) {
        continue;
      }
      $varian = $master ? $this->varianAgamaMaster($master) : null;
      $agamaSiswa = $agamaAnggota[$row->anggota_rombel_id] ?? null;
      if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
        continue;
      }
      $mid = $row->mapel_master_id;
      if (!isset($belum[$mid])) {
        $guru = array_keys($guruPerMapel[$mid] ?? []);
        sort($guru);
        $belum[$mid] = [
          'nama' => $master?->nama ?? ('Mapel #' . $mid),
          'guru' => $guru,
        ];
      }
    }

    return collect($belum)->sortBy('nama')->values()->all();
  }

  /**
   * Baris nilai akhir kosong yang benar-benar tanggungan
   * rombel ini, untuk peringatan dialog Finalisasi Berhasil.
   * Disaring dengan aturan penjaga yang sama seperti
   * hitungKelengkapan/mapelBelumDikirim: hanya siswa aktif,
   * semester ini, dan mapel wajib siswa itu — induk payung
   * agama/seni tidak dihitung, cabang agama hanya yang
   * seagama dengan siswa, seni hanya cabang terpilih (cabang
   * ditinggalkan yang tidak menyimpan nilai tidak dihitung).
   * Tanpa saringan ini peringatan muncul untuk baris
   * pengecualian (mis. siswa beda agama di mapel agama yang
   * barisnya sengaja dikosongkan penjaga agama) padahal
   * finalisasinya bersih dan arahannya mustahil diikuti
   * (kasus Kelas 6, 2026-12-13).
   *
   * @return array<int, array{siswa: string, mapel: string}>
   */
  private function barisKosongWajib(Rombel $rombel, $anggota): array
  {
    $anggota->loadMissing('siswa.registrasiTerbaru');
    $anggota = $anggota->filter(function ($a) {
      $status = $a->siswa?->registrasiTerbaru?->status;
      return $status === null || $status === 'aktif';
    })->values();
    if ($anggota->isEmpty()) {
      return [];
    }

    $pengampu = Pengampu::with(['mapping.masterMapel'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get();
    if ($pengampu->isEmpty()) {
      // Semester migrasi tanpa pengampu tidak punya struktur
      // mapel wajib; kelengkapannya cukup ada nilai rapor,
      // jadi baris kosong warisan tidak diperingatkan.
      return [];
    }

    // Peta mapel wajib — cermin hitungKelengkapan.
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

    // Cabang seni ditinggalkan yang tidak menyimpan nilai
    // akhir apa pun di rombel ini bukan lagi mapel wajib.
    if ($indukSeniPengampu) {
      $terpilihId = $indukSeniPengampu->cabang_terpilih_id;
      $midSeniLain = collect($masterBiasa)
        ->filter(fn ($m, $mid) => ($m->grup_induk ?? null) === 'SENI' && $mid !== $terpilihId)
        ->keys()->all();
      if ($midSeniLain !== []) {
        $bernilai = RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
          ->where('semester_id', $rombel->semester_id)
          ->whereIn('mapel_master_id', $midSeniLain)
          ->whereNotNull('nilai_akhir')
          ->distinct()->pluck('mapel_master_id')->flip()->all();
        foreach ($midSeniLain as $mid) {
          if (!isset($bernilai[$mid])) {
            unset($masterBiasa[$mid]);
          }
        }
      }
    }

    // Mapel wajib per siswa (id master => master).
    $wajibPerSiswa = [];
    $semuaMid = [];
    foreach ($anggota as $a) {
      $agamaSiswa = $this->normAgama($a->siswa?->agama ?? null);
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
          $wajib[$cabangSiswa?->id ?? $indukAgama->id] = $cabangSiswa ?? $indukAgama;
        } elseif ($cabangAgama === []) {
          $wajib[$indukAgama->id] = $indukAgama;
        } else {
          foreach ($cabangAgama as $m) {
            $wajib[$m->id] = $m;
          }
        }
      }
      if ($indukSeniPengampu && $indukSeniMaster) {
        $wajib[$seniTerpilih?->id ?? $indukSeniMaster->id] = $seniTerpilih ?? $indukSeniMaster;
      }
      foreach ($wajib as $mid => $master) {
        $varian = $this->varianAgamaMaster($master);
        if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
          unset($wajib[$mid]); // varian agama lain — bukan kewajiban siswa ini
        }
      }
      $wajibPerSiswa[$a->id] = $wajib;
      foreach (array_keys($wajib) as $mid) {
        $semuaMid[$mid] = true;
      }
    }
    if ($semuaMid === []) {
      return [];
    }

    $namaSiswa = $anggota->mapWithKeys(
      fn ($a) => [$a->id => $a->siswa?->nama_siswa ?? ('Siswa #' . $a->id)]
    )->all();
    $kosong = [];
    foreach (RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->whereIn('mapel_master_id', array_keys($semuaMid))
      ->where('status', 'draf')
      ->whereNull('nilai_akhir')
      ->get(['anggota_rombel_id', 'mapel_master_id']) as $row) {
      $master = $wajibPerSiswa[$row->anggota_rombel_id][$row->mapel_master_id] ?? null;
      if (!$master) {
        continue;
      }
      $kosong[] = [
        'siswa' => $namaSiswa[$row->anggota_rombel_id],
        'mapel' => $master->nama,
      ];
    }

    return collect($kosong)
      ->sort(fn ($x, $y) => [$x['siswa'], $x['mapel']] <=> [$y['siswa'], $y['mapel']])
      ->values()->all();
  }

  /**
   * Ringkasan mapel terkirim/belum dikirim guru untuk dialog
   * hasil Finalisasi/Buka (SweetAlert, koreksi pemilik
   * 2026-12-13: pesan berhasilnya dialog, bukan toast).
   * Dihitung dari baris nilai akhir bernilai milik siswa
   * aktif yang berhak atas mapelnya — saringan yang sama
   * seperti mapelBelumDikirim: induk payung dan baris siswa
   * beda agama tidak dihitung, semester ini saja. Mapel
   * terbaca Dikirim bila semua baris berhaknya berpenanda
   * dikirim_guru_pada.
   */
  private function ringkasanMapelDialog(Rombel $rombel, $anggota): array
  {
    $anggota->loadMissing('siswa.registrasiTerbaru');
    $anggota = $anggota->filter(function ($a) {
      $status = $a->siswa?->registrasiTerbaru?->status;
      return $status === null || $status === 'aktif';
    })->values();
    $agamaAnggota = $anggota->mapWithKeys(
      fn ($a) => [$a->id => $this->normAgama($a->siswa?->agama ?? null)]
    )->all();

    $rows = $anggota->isEmpty() ? collect() : RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->whereNotNull('nilai_akhir')
      ->get(['anggota_rombel_id', 'mapel_master_id', 'status', 'dikirim_guru_pada']);
    $masterRows = MapelMaster::whereIn('id', $rows->pluck('mapel_master_id')->unique()->all())
      ->get()->keyBy('id');
    $perMapel = [];
    $jmlNilai = 0;
    $jmlDraf = 0;
    $jmlFinalTanpaPenanda = 0;
    $jmlFinalBerpenanda = 0;
    foreach ($rows as $row) {
      $master = $masterRows[$row->mapel_master_id] ?? null;
      if ($master && $this->masterPayung($master)) {
        continue;
      }
      $varian = $master ? $this->varianAgamaMaster($master) : null;
      $agamaSiswa = $agamaAnggota[$row->anggota_rombel_id] ?? null;
      if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
        continue;
      }
      $mid = $row->mapel_master_id;
      $perMapel[$mid]['nama'] = $master?->nama ?? ('Mapel #' . $mid);
      $perMapel[$mid]['semua_terkirim'] =
        ($perMapel[$mid]['semua_terkirim'] ?? true) && $row->dikirim_guru_pada !== null;
      $jmlNilai++;
      if ($row->status === 'draf') {
        $jmlDraf++;
      } elseif ($row->dikirim_guru_pada === null) {
        $jmlFinalTanpaPenanda++;
      } else {
        $jmlFinalBerpenanda++;
      }
    }
    $daftar = fn (array $nama) => $nama === [] ? '<em>tidak ada</em>'
      : '<strong>' . implode('</strong>, <strong>', array_map(fn ($n) => e($n), $nama)) . '</strong>';

    return [
      'terkirim' => collect($perMapel)->filter(fn ($m) => $m['semua_terkirim'])->pluck('nama')->sort()->values()->all(),
      'belum' => collect($perMapel)->reject(fn ($m) => $m['semua_terkirim'])->pluck('nama')->sort()->values()->all(),
      'jml_mapel' => count($perMapel),
      'jml_nilai' => $jmlNilai,
      'jml_draf' => $jmlDraf,
      'jml_final_tanpa_penanda' => $jmlFinalTanpaPenanda,
      'jml_final_berpenanda' => $jmlFinalBerpenanda,
      'daftar' => $daftar,
    ];
  }

  public function finalisasi(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    if (!$this->bolehKelolaFinalisasi($rombel)) {
      abort(403, 'Hanya wali kelas rombel ini atau Admin yang dapat memfinalisasi.');
    }

    // Validasi kelengkapan (perintah pemilik 2026-12-03):
    // finalisasi DITOLAK selama masih ada isian rapor yang
    // belum lengkap, dengan aturan yang sama persis seperti
    // halaman Cek Kelengkapan. Keputusan pemilik 2026-12-13:
    // finalisasi juga hanya bila semua mapel sudah dikirim
    // guru — mapel bernilai yang belum Kirim menolak
    // finalisasi dan disebut nama mapel + guru pengampunya.
    $semesterGenap = strtolower((string) ($semester->semester ?? '')) === 'genap';
    $anggota = $this->anggota($rombel);
    $hasil = $this->hitungKelengkapan($rombel, $anggota, $semesterGenap);
    $belumDikirim = $this->mapelBelumDikirim($rombel, $anggota);
    if ($hasil['jmlSiap'] < count($hasil['cek']) || $belumDikirim !== []) {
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
        $belumKeputusan = $c->where('naik_ok', false)
          ->map(fn ($x) => $x['anggota']->siswa?->nama_siswa ?? 'Siswa')
          ->values()->all();
        if ($belumKeputusan !== []) {
          $kurang[] = 'keputusan kenaikan/kelulusan belum dipilih untuk: '
            . implode(', ', array_slice($belumKeputusan, 0, 10))
            . (count($belumKeputusan) > 10 ? ', dan ' . (count($belumKeputusan) - 10) . ' siswa lainnya' : '');
        }
      }

      $htmlKurang = '';
      if ($kurang !== []) {
        $htmlKurang .= 'Rapor rombel <strong>' . e($rombel->nama_rombel) . '</strong> belum lengkap:<br><br>'
          . '<ul class="text-start">' . implode('', array_map(fn ($k) => '<li>' . e(ucfirst($k)) . '</li>', $kurang)) . '</ul>';
      }
      if ($belumDikirim !== []) {
        $daftarBelum = implode('', array_map(
          fn ($m) => '<li><strong>' . e($m['nama']) . '</strong>'
            . ($m['guru'] === [] ? '' : ' — guru pengampu: ' . e(implode(', ', $m['guru']))) . '</li>',
          $belumDikirim
        ));
        $htmlKurang .= ($htmlKurang === '' ? '' : '<br>')
          . 'Mapel berikut <strong>belum dikirim guru</strong>, jadi rombel ini belum bisa difinalisasi:'
          . '<ul class="text-start">' . $daftarBelum . '</ul>'
          . 'Ingatkan guru pengampunya untuk menekan <strong>Kirim</strong> pada mapel itu, '
          . 'baru sesudah semua mapel terkirim finalisasi bisa berjalan.<br><br>';
      }
      $htmlKurang .= 'Periksa rinciannya lewat tombol <strong>Cek Kelengkapan</strong>, lengkapi dulu, lalu finalisasi lagi.';

      return back()->with('pesan_dialog', [
        'ikon' => 'error',
        'judul' => 'Finalisasi Ditolak',
        'html' => $htmlKurang,
      ]);
    }

    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');

    // Ringkasan dialog dihitung sebelum penguncian, atas siswa
    // aktif yang berhak saja (saringan penjaga yang sama).
    $ringkas = $this->ringkasanMapelDialog($rombel, $anggota);
    $jml = $ringkas['jml_draf'];

    // Hanya baris draf yang dikunci segel ini; penanda
    // dikirim_guru_* pada baris yang sudah terkirim guru tidak
    // ditimpa, agar Buka Kunci mengembalikan keadaan persis
    // sebelum finalisasi (keputusan pemilik 2026-12-13).
    RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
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

    // Potret tiga capaian teratas disimpan sekarang juga
    // (keputusan pemilik 2026-12-18): daftar publik dan
    // penerima piagam membaca potret ini, jadi siswa yang
    // kemudian lulus/keluar atau pindah rombel tidak
    // mengubah daftar yang sudah terbit. Finalisasi ulang
    // sesudah Buka Kunci mengganti potretnya.
    PrestasiRapor::simpanPotret($rombel);

    // Baris kosong yang diperingatkan hanya yang benar-benar
    // tanggungan rombel ini (siswa aktif, semester ini, mapel
    // wajib siswa itu) dan disebut nama siswa + mapelnya —
    // baris pengecualian seperti siswa beda agama di mapel
    // agama tidak lagi memicu peringatan.
    $sisaKosong = $this->barisKosongWajib($rombel, $anggota);

    $html = 'Rombel <strong>' . e($rombel->nama_rombel) . '</strong> sudah <strong>FINAL</strong>.<br><br>'
      . "{$jml} nilai rapor baru dikunci; total <strong>{$ringkas['jml_nilai']} nilai</strong> dari "
      . "<strong>{$ringkas['jml_mapel']} mapel</strong> kini terkunci.<br><br>";
    $html .= 'Semua mapel sudah dikirim guru sebelum finalisasi. '
      . 'Perubahan sesudah ini harus lewat tombol Buka.';
    if ($sisaKosong !== []) {
      $daftarKosong = implode('', array_map(
        fn ($k) => '<li><strong>' . e($k['siswa']) . '</strong> — ' . e($k['mapel']) . '</li>',
        array_slice($sisaKosong, 0, 20)
      ));
      if (count($sisaKosong) > 20) {
        $daftarKosong .= '<li>dan ' . (count($sisaKosong) - 20) . ' baris lainnya</li>';
      }
      $html .= '<br><br><strong>Perhatian:</strong> baris nilai berikut masih kosong dan TIDAK ikut dikunci (tetap draf):'
        . '<ul class="text-start">' . $daftarKosong . '</ul>'
        . 'Lengkapi dulu lewat guru pengampunya, lalu finalisasi lagi.';
    }

    return back()->with('pesan_dialog', [
      'ikon' => 'success',
      'judul' => 'Finalisasi Berhasil',
      'html' => $html,
    ]);
  }

  /**
   * Buka kunci finalisasi — hanya wali kelas rombel itu atau
   * Admin; Operator hanya memantau. Hanya melepas
   * segel wali kelas: baris yang belum terkirim guru kembali
   * draf, baris yang sudah terkirim guru tetap final berlabel
   * Dikirim dan tetap terkunci (koreksinya lewat Batalkan Kirim
   * oleh guru itu sendiri). Rombel yang terfinalisasi sebelum
   * penanda terkirim guru ada tidak punya catatan, jadi semua
   * barisnya kembali draf seperti perilaku lama.
   */
  public function bukaKunci(int $rombelId)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();
    $rombel = $this->ambilRombel($rombelId, $semester);
    if (!$this->bolehKelolaFinalisasi($rombel)) {
      abort(403, 'Hanya wali kelas rombel ini atau Admin yang dapat membuka kunci finalisasi.');
    }
    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)->pluck('id');
    // Ringkasan dialog dihitung sebelum segel dibuka, atas
    // siswa aktif yang berhak saja (saringan penjaga yang
    // sama) — baris pengecualian tidak ikut terhitung.
    $ringkas = $this->ringkasanMapelDialog($rombel, $this->anggota($rombel));
    $jml = $ringkas['jml_final_tanpa_penanda'];
    $tetapTerkirim = $ringkas['jml_final_berpenanda'];

    RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggotaIds)
      ->where('status', 'final')
      ->whereNull('dikirim_guru_pada')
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

    $html = 'Segel finalisasi rombel <strong>' . e($rombel->nama_rombel) . '</strong> sudah dibuka.<br><br>'
      . "<strong>{$jml} nilai</strong> kembali berstatus draf dan bisa diubah lagi"
      . ($ringkas['belum'] === [] ? '.' : ' (mapel: ' . $ringkas['daftar']($ringkas['belum']) . ').');
    if ($tetapTerkirim > 0) {
      $html .= "<br><br><strong>{$tetapTerkirim} nilai</strong> yang sudah dikirim guru tetap terkunci berstatus <strong>Dikirim</strong>"
        . ' (mapel: ' . $ringkas['daftar']($ringkas['terkirim']) . ') — koreksinya lewat Batalkan Kirim oleh guru pengampunya.';
    }

    return back()->with('pesan_dialog', [
      'ikon' => 'success',
      'judul' => 'Kunci Finalisasi Dibuka',
      'html' => $html,
    ]);
  }
}
