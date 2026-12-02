<?php

namespace App\Http\Controllers;

use App\Models\Presensi;
use App\Models\Ptk;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporP5Peserta;
use App\Models\RaporPelengkap;
use App\Models\RaporPengaturan;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Semester;
use App\Models\SiswaRegistrasi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;

/**
 * Cetak Rapor (eRapor Fase 1C) — PDF A4 dua halaman per siswa
 * meniru printout rapor sekolah: halaman 1 nilai akhir + capaian,
 * halaman 2 kokurikuler, ekstrakurikuler, ketidakhadiran, catatan
 * wali, kenaikan, dan tanda tangan. Per siswa atau massal per rombel.
 */
class RaporCetakController extends Controller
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

  private function bolehCetak(Rombel $rombel): bool
  {
    $user = Auth::user();
    if ($user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])) {
      return true;
    }
    $ptkSaya = Ptk::where('user_id', $user->id)->pluck('id')->all();

    return in_array($rombel->ptk_id, $ptkSaya, true);
  }

  private function faseDariTingkat(int $tingkat): string
  {
    return match (true) {
      $tingkat <= 2 => 'A',
      $tingkat <= 4 => 'B',
      default => 'C',
    };
  }

  private function namaBergelar(?Ptk $ptk): string
  {
    if (!$ptk) {
      return '-';
    }
    $nama = trim(($ptk->gelar_depan ? $ptk->gelar_depan . ' ' : '') . $ptk->nama_ptk
      . ($ptk->gelar_belakang ? ', ' . $ptk->gelar_belakang : ''));

    return $nama;
  }

  private function romawi(int $n): string
  {
    $map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
      7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

    return $map[$n] ?? (string) $n;
  }

  /** Rangkai semua data cetak satu siswa. */
  private function dataRapor(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester): array
  {
    $siswa = $anggota->siswa;
    $detail = $rombel->sekolah?->detailTerbaru;
    $semesterKe = ($semester && $semester->semester === 'Genap') ? 2 : 1;

    $nis = SiswaRegistrasi::where('siswa_id', $anggota->siswa_id)
      ->orderByDesc('id')->value('nis');

    // GERBANG RESMI (audit kesiapan 2026-12-02): rapor yang
    // dicetak HANYA memuat nilai akhir berstatus FINAL.
    // Nilai yang masih draf (belum dikirim guru / belum
    // difinalisasi wali kelas) tidak boleh tampil seolah
    // rapor resmi — barisnya tidak diambil sama sekali.
    $nilaiMentah = RaporNilaiAkhir::with(['mapelMaster.kelompok'])
      ->where('anggota_rombel_id', $anggota->id)
      ->where('status', 'final')
      ->get()
      ->sortBy(fn ($n) => ($n->mapelMaster?->kelompok?->urutan ?? 99) . ($n->mapelMaster?->nama ?? ''))
      ->values();
    // Kelompokkan untuk cetak (baris judul kelompok seperti printout),
    // nomor urut berjalan lintas kelompok.
    $nilai = [];
    $nomor = 0;
    foreach ($nilaiMentah as $n) {
      $nomor++;
      $kel = $n->mapelMaster?->kelompok?->nama ?? '';
      $nilai[$kel][] = [
        'nomor' => $nomor,
        'nama' => $n->mapelMaster?->nama ?? '-',
        'nilai' => $n->nilai_akhir,
        'deskripsi' => $n->deskripsi,
      ];
    }

    $narasiKoku = RaporKokurikulerNarasi::where('anggota_rombel_id', $anggota->id)
      ->where('semester_id', $rombel->semester_id)
      ->value('narasi');

    $ekskul = RaporNilaiEkskul::with(['ekskul', 'kelasEkskul'])
      ->where('anggota_rombel_id', $anggota->id)
      ->where('semester_id', $rombel->semester_id)
      ->get();

    $lengkap = RaporPelengkap::where('anggota_rombel_id', $anggota->id)
      ->where('semester_id', $rombel->semester_id)
      ->first();

    $hitung = Presensi::where('siswa_id', $anggota->siswa_id)
      ->where('semester_id', $rombel->semester_id)
      ->selectRaw('status, count(*) as jml')->groupBy('status')->pluck('jml', 'status');
    $hadir = [
      'sakit' => $lengkap?->hadir_sakit ?? (int) ($hitung['sakit'] ?? 0),
      'izin' => $lengkap?->hadir_izin ?? (int) ($hitung['izin'] ?? 0),
      'alpa' => $lengkap?->hadir_alpa ?? (int) ($hitung['alpa'] ?? 0),
    ];

    $kenaikanTeks = null;
    if ($semesterKe === 2 && $lengkap) {
      if ($lengkap->kenaikan_teks) {
        $kenaikanTeks = $lengkap->kenaikan_teks;
      } elseif ($lengkap->kenaikan_status === 'naik') {
        $kenaikanTeks = 'Naik ke kelas ' . $this->romawi(((int) $rombel->tingkat) + 1);
      } elseif ($lengkap->kenaikan_status === 'tidak_naik') {
        $kenaikanTeks = 'Tidak naik ke kelas ' . $this->romawi(((int) $rombel->tingkat) + 1)
          . ' (tinggal di kelas ' . $this->romawi((int) $rombel->tingkat) . ')';
      } elseif ($lengkap->kenaikan_status === 'lulus') {
        $kenaikanTeks = 'Lulus';
      } elseif ($lengkap->kenaikan_status === 'tidak_lulus') {
        $kenaikanTeks = 'Tidak Lulus';
      }
    }

    $pengaturan = RaporPengaturan::where('sekolah_id', $rombel->sekolah_id)
      ->where('semester_id', $rombel->semester_id)->first();

    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
      'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tanggalTeks = '';
    if ($pengaturan?->tanggal_rapor) {
      $t = $pengaturan->tanggal_rapor;
      $tanggalTeks = $t->day . ' ' . $bulan[(int) $t->month] . ' ' . $t->year;
    }

    return [
      'nama' => $siswa?->nama_siswa ?? '-',
      'nis' => $nis ?? '-',
      'nisn' => $siswa?->nisn ?? '-',
      'namaSekolah' => $detail?->nama_sekolah ?? '-',
      'alamatSekolah' => $detail?->alamat_sekolah ?? '-',
      'kelas' => $rombel->nama_rombel,
      'fase' => $this->faseDariTingkat((int) $rombel->tingkat),
      'semesterKe' => $semesterKe,
      'tahunPelajaran' => $semester?->tahun_pelajaran ?? '-',
      'nilai' => $nilai,
      'narasiKoku' => $narasiKoku,
      'ekskul' => $ekskul,
      'hadir' => $hadir,
      'catatanWali' => $lengkap?->catatan_wali,
      'kenaikanTeks' => $kenaikanTeks,
      'tempat' => $pengaturan?->tempat ?? '',
      'tanggalTeks' => $tanggalTeks,
      'waliNama' => $this->namaBergelar($rombel->ptk),
      'waliNip' => $rombel->ptk?->nip,
      'kepsekNama' => $detail?->kepala_sekolah ?? '-',
      'kepsekNip' => $detail?->nip,
    ];
  }

  /** Data halaman sampul & identitas peserta didik. */
  private function dataIdentitas(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester): array
  {
    $siswa = $anggota->siswa;
    $detail = $rombel->sekolah?->detailTerbaru;
    $nis = SiswaRegistrasi::where('siswa_id', $anggota->siswa_id)
      ->orderByDesc('id')->value('nis');

    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
      'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tglLahir = '-';
    if ($siswa?->tgl_lahir) {
      $t = $siswa->tgl_lahir;
      $tglLahir = $t->day . ' ' . $bulan[(int) $t->month] . ' ' . $t->year;
    }

    return [
      'nama' => $siswa?->nama_siswa ?? '-',
      'nis' => $nis ?? '-',
      'nisn' => $siswa?->nisn ?? '-',
      'tempatLahir' => $siswa?->tempat_lahir ?? '-',
      'tanggalLahir' => $tglLahir,
      'jenisKelamin' => $siswa?->jenis_kelamin === 'L' ? 'Laki-laki' : ($siswa?->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
      'agama' => $siswa?->agama ?? '-',
      'alamat' => $siswa?->alamat ?? '-',
      'namaAyah' => $siswa?->nama_ayah ?? '-',
      'pekerjaanAyah' => $siswa?->pekerjaan_ayah ?? '-',
      'namaIbu' => $siswa?->nama_ibu ?? '-',
      'pekerjaanIbu' => $siswa?->pekerjaan_ibu ?? '-',
      'namaWali' => $siswa?->nama_wali ?? '-',
      'pekerjaanWali' => $siswa?->pekerjaan_wali ?? '-',
      'noHp' => $siswa?->no_hp ?? '-',
      'namaSekolah' => $detail?->nama_sekolah ?? '-',
      'alamatSekolah' => $detail?->alamat_sekolah ?? '-',
      'npsn' => $rombel->sekolah?->npsn ?? '-',
      'kelas' => $rombel->nama_rombel,
      'tahunPelajaran' => $semester?->tahun_pelajaran ?? '-',
    ];
  }

  private function buatPdf(array $daftar, string $namaFile)
  {
    $pdf = Pdf::loadView('templates.rapor-template.rapor-sd', ['daftar' => $daftar])
      ->setPaper('a4', 'portrait')
      ->setOptions([
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled' => false,
        'defaultFont' => 'serif',
        'dpi' => 150,
      ]);

    return $pdf->stream($namaFile);
  }

  private function buatPdfView(string $view, array $daftar, string $namaFile)
  {
    $pdf = Pdf::loadView($view, ['daftar' => $daftar])
      ->setPaper('a4', 'portrait')
      ->setOptions([
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled' => false,
        'defaultFont' => 'serif',
        'dpi' => 150,
      ]);

    return $pdf->stream($namaFile);
  }

  /** Halaman cetak satu rombel: daftar siswa + tombol cetak per siswa/sampul/identitas/semua. */
  public function halamanCetak(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
    $p5Anggota = RaporP5Peserta::where('semester_id', $rombel->semester_id)
      ->whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->pluck('anggota_rombel_id')->all();

    return view('content.rapor.kelas-cetak', compact('semester', 'rombel', 'anggota', 'p5Anggota'));
  }

  /**
   * Lembar-lembar P5 satu siswa (satu lembar per projek) dari
   * data migrasi eRapor. Kosong bila siswa tak punya data P5
   * pada semester rombelnya.
   */
  private function lembarP5(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester): array
  {
    $peserta = RaporP5Peserta::with(['projek', 'nilai'])
      ->where('anggota_rombel_id', $anggota->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($p) => $p->projek?->nama ?? '')
      ->values();
    if ($peserta->isEmpty()) {
      return [];
    }
    $dasar = $this->dataRapor($anggota, $rombel, $semester);
    $lembar = [];
    foreach ($peserta as $i => $p) {
      $baris = [];
      $dimensiAktif = null;
      $nomor = 0;
      foreach ($p->nilai as $n) {
        if ($n->dimensi !== $dimensiAktif) {
          $dimensiAktif = $n->dimensi;
          $baris[] = ['tipe' => 'dimensi', 'teks' => $n->dimensi];
        }
        $baris[] = [
          'tipe' => 'capaian', 'nomor' => ++$nomor,
          'subelemen' => $n->subelemen, 'capaian' => $n->capaian,
          'tingkat' => (int) $n->tingkat,
        ];
      }
      $lembar[] = [
        'nama' => $dasar['nama'],
        'nis' => $dasar['nis'],
        'nisn' => $dasar['nisn'],
        'namaSekolah' => $dasar['namaSekolah'],
        'alamatSekolah' => $dasar['alamatSekolah'],
        'kelas' => $dasar['kelas'],
        'fase' => $dasar['fase'],
        'tahunPelajaran' => $dasar['tahunPelajaran'],
        'projekNomor' => $i + 1,
        'projekNama' => $p->projek?->nama ?? '-',
        'projekDeskripsi' => $p->projek?->deskripsi,
        'baris' => $baris,
        'catatan' => $p->catatan,
        'tempat' => $dasar['tempat'],
        'tanggalTeks' => $dasar['tanggalTeks'],
        'waliNama' => $dasar['waliNama'],
        'waliNip' => $dasar['waliNip'],
        'kepsekNama' => $dasar['kepsekNama'],
        'kepsekNip' => $dasar['kepsekNip'],
      ];
    }

    return $lembar;
  }

  /** Cetak lembar P5 satu siswa (semua projeknya). */
  public function cetakP5(int $anggotaId)
  {
    $this->pastikanAkses();
    $anggota = RombelAnggota::with(['siswa', 'rombel.ptk', 'rombel.sekolah.detailTerbaru'])
      ->findOrFail($anggotaId);
    $rombel = $anggota->rombel;
    if (!$rombel || !$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $daftar = $this->lembarP5($anggota, $rombel, $semester);
    if ($daftar === []) {
      abort(404, 'Siswa ini tidak memiliki data P5 pada semester rombelnya.');
    }

    return $this->buatPdfView(
      'templates.rapor-template.p5',
      $daftar,
      'p5-' . $anggota->id . '.pdf'
    );
  }

  /** Cetak lembar P5 seluruh rombel (hanya siswa yang punya data P5). */
  public function cetakP5Rombel(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
    $daftar = [];
    foreach ($anggota as $a) {
      foreach ($this->lembarP5($a, $rombel, $semester) as $lembar) {
        $daftar[] = $lembar;
      }
    }
    if ($daftar === []) {
      abort(404, 'Tidak ada data P5 untuk rombel ini pada semesternya.');
    }

    return $this->buatPdfView(
      'templates.rapor-template.p5',
      $daftar,
      'p5-rombel-' . $rombel->id . '.pdf'
    );
  }

  /** Cetak sampul rapor satu siswa. */
  public function cetakSampul(int $anggotaId)
  {
    $this->pastikanAkses();
    $anggota = RombelAnggota::with(['siswa', 'rombel.ptk', 'rombel.sekolah.detailTerbaru'])
      ->findOrFail($anggotaId);
    $rombel = $anggota->rombel;
    if (!$rombel || !$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();

    return $this->buatPdfView(
      'templates.rapor-template.sampul',
      [$this->dataIdentitas($anggota, $rombel, $semester)],
      'sampul-' . $anggota->id . '.pdf'
    );
  }

  /** Cetak halaman identitas peserta didik satu siswa. */
  public function cetakIdentitas(int $anggotaId)
  {
    $this->pastikanAkses();
    $anggota = RombelAnggota::with(['siswa', 'rombel.ptk', 'rombel.sekolah.detailTerbaru'])
      ->findOrFail($anggotaId);
    $rombel = $anggota->rombel;
    if (!$rombel || !$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();

    return $this->buatPdfView(
      'templates.rapor-template.identitas',
      [$this->dataIdentitas($anggota, $rombel, $semester)],
      'identitas-' . $anggota->id . '.pdf'
    );
  }

  public function cetakSiswa(int $anggotaId)
  {
    $this->pastikanAkses();
    $anggota = RombelAnggota::with(['siswa', 'rombel.ptk', 'rombel.sekolah.detailTerbaru'])
      ->findOrFail($anggotaId);
    $rombel = $anggota->rombel;
    if (!$rombel || !$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $data = $this->dataRapor($anggota, $rombel, $semester);

    return $this->buatPdf([$data], 'rapor-' . $anggota->id . '.pdf');
  }

  public function cetakRombel(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();

    $daftar = [];
    foreach ($anggota as $a) {
      $daftar[] = $this->dataRapor($a, $rombel, $semester);
    }

    return $this->buatPdf($daftar, 'rapor-' . $rombel->id . '.pdf');
  }
}
