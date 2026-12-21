<?php

namespace App\Http\Controllers;

use App\Models\Presensi;
use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporP5Peserta;
use App\Models\RaporPelengkap;
use App\Models\RaporPengaturan;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\SekolahLogo;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Support\KopSekolah;
use App\Support\PrestasiRapor;
use App\Support\TeksCetak;
use App\Support\UrutanMapelRapor;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Dompdf\Options;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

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
    if ($user->hasRole('Admin')) {
      return true;
    }

    // Eksplisit per sekolah (tidak hanya mengandalkan
    // SekolahScope pada pemuatan rombel): Operator/Kepala
    // Sekolah hanya rombel sekolah PTK-nya, Guru hanya
    // rombel yang ia wali kelasi di sekolahnya. Akun tanpa
    // PTK tidak boleh mencetak apa pun.
    $sekolahId = \App\Support\KonteksSekolah::sekolahIdPtk($user);
    if ($sekolahId === null || (int) $rombel->sekolah_id !== $sekolahId) {
      return false;
    }
    if ($user->hasAnyRole(['Operator Sekolah', 'Kepala Sekolah'])) {
      return true;
    }
    $ptkSaya = Ptk::where('user_id', $user->id)->pluck('id')->all();

    return in_array($rombel->ptk_id, $ptkSaya, true);
  }

  private array $cacheFinalisasi = [];

  private array $cacheUrutanMapel = [];

  /** Peta urutan Mapping Mapel rombel ini, dihitung sekali per rombel. */
  private function petaUrutanMapel(Rombel $rombel): array
  {
    return $this->cacheUrutanMapel[$rombel->id] ??= UrutanMapelRapor::peta($rombel);
  }

  /**
   * Apakah rombel sudah difinalisasi wali kelas (penanda
   * rapor_finalisasi_rombel). Selama belum, hasil cetak rapor
   * diberi cap DRAF — BELUM FINAL (permintaan pemilik
   * 2026-12-03).
   */
  private function sudahFinalisasi(Rombel $rombel): bool
  {
    $kunci = $rombel->id . ':' . $rombel->semester_id;

    return $this->cacheFinalisasi[$kunci] ??= RaporFinalisasiRombel::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->exists();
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

  /**
   * Bagian muat massal yang hanya dibutuhkan halaman
   * identitas (NIS + registrasi awal), dipisah agar Cetak
   * Semua Identitas tidak ikut memuat nilai, kokurikuler,
   * ekskul, dan presensi seluruh rombel.
   */
  private function muatMassalIdentitas(Rombel $rombel, $anggota): array
  {
    $siswaIds = $anggota->pluck('siswa_id')->all();

    $nis = [];
    foreach (SiswaRegistrasi::whereIn('siswa_id', $siswaIds)->orderByDesc('id')->get(['siswa_id', 'nis']) as $r) {
      $nis[$r->siswa_id] ??= $r->nis;
    }

    // Registrasi paling awal di sekolah ini per siswa, untuk
    // halaman identitas (pendidikan sebelumnya dari
    // sekolah_asal dan tanggal tanda tangan dari
    // tanggal_diterima).
    $registrasiAwal = [];
    foreach (SiswaRegistrasi::whereIn('siswa_id', $siswaIds)
      ->where('sekolah_id', $rombel->sekolah_id)
      ->orderBy('tanggal_diterima')->orderBy('id')
      ->get(['siswa_id', 'sekolah_asal', 'tanggal_diterima']) as $r) {
      $registrasiAwal[$r->siswa_id] ??= $r;
    }

    return ['nis' => $nis, 'registrasiAwal' => $registrasiAwal];
  }

  /**
   * Muat massal data cetak SATU rombel sekali jalan
   * (Optimalisasi B, 2026-12-02): jalur per-siswa di
   * dataRapor() menelan ±7 query per siswa; untuk cetak
   * rombel semua ditarik dalam beberapa query besar lalu
   * dibagikan per anggota lewat bundel ini.
   */
  private function muatMassal(Rombel $rombel, $anggota): array
  {
    $anggotaIds = $anggota->pluck('id')->all();
    $siswaIds = $anggota->pluck('siswa_id')->all();
    $identitas = $this->muatMassalIdentitas($rombel, $anggota);

    $presensi = [];
    foreach (Presensi::whereIn('siswa_id', $siswaIds)
      ->where('semester_id', $rombel->semester_id)
      ->selectRaw('siswa_id, status, count(*) as jml')->groupBy('siswa_id', 'status')->get() as $p) {
      $presensi[$p->siswa_id][$p->status] = $p->jml;
    }

    return [
      'nis' => $identitas['nis'],
      'registrasiAwal' => $identitas['registrasiAwal'],
      'na' => RaporNilaiAkhir::with(['mapelMaster.kelompok', 'pengampu.cabangMaster', 'pengampu.mapping.kelompok', 'pengampu.mapping.masterMapel.kelompok'])
        ->whereIn('anggota_rombel_id', $anggotaIds)
        ->where('status', 'final')
        ->get()->groupBy('anggota_rombel_id')->all(),
      'koku' => RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggotaIds)
        ->where('semester_id', $rombel->semester_id)
        ->pluck('narasi', 'anggota_rombel_id')->all(),
      'ekskul' => RaporNilaiEkskul::with(['ekskul', 'kelasEkskul'])
        ->whereIn('anggota_rombel_id', $anggotaIds)
        ->where('semester_id', $rombel->semester_id)
        ->get()->groupBy('anggota_rombel_id')->all(),
      'pelengkap' => RaporPelengkap::whereIn('anggota_rombel_id', $anggotaIds)
        ->where('semester_id', $rombel->semester_id)
        ->get()->keyBy('anggota_rombel_id')->all(),
      'presensi' => $presensi,
      'pengaturan' => RaporPengaturan::where('sekolah_id', $rombel->sekolah_id)
        ->where('semester_id', $rombel->semester_id)->first(),
    ];
  }

  /** Rangkai semua data cetak satu siswa. */
  private function dataRapor(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester, ?array $massal = null, bool $denganIdentitas = true): array
  {
    $siswa = $anggota->siswa;
    $detail = $rombel->sekolah?->detailTerbaru;
    $semesterKe = ($semester && $semester->semester === 'Genap') ? 2 : 1;

    $nis = $massal !== null
      ? ($massal['nis'][$anggota->siswa_id] ?? null)
      : SiswaRegistrasi::where('siswa_id', $anggota->siswa_id)
        ->orderByDesc('id')->value('nis');

    // GERBANG RESMI (audit kesiapan 2026-12-02): rapor yang
    // dicetak HANYA memuat nilai akhir berstatus FINAL.
    // Nilai yang masih draf (belum dikirim guru / belum
    // difinalisasi wali kelas) tidak boleh tampil seolah
    // rapor resmi — barisnya tidak diambil sama sekali.
    // Urutan mapel mengikuti Mapping Mapel rombel ini
    // (keputusan pemilik 2026-12-15); yang tidak terpetakan
    // tampil sesudahnya urut kelompok + nama.
    $petaUrutan = $this->petaUrutanMapel($rombel);
    $nilaiMentah = ($massal !== null
      ? collect($massal['na'][$anggota->id] ?? [])
      : RaporNilaiAkhir::with(['mapelMaster.kelompok', 'pengampu.cabangMaster', 'pengampu.mapping.kelompok', 'pengampu.mapping.masterMapel.kelompok'])
        ->where('anggota_rombel_id', $anggota->id)
        ->where('status', 'final')
        ->get())
      ->sortBy(function ($n) use ($petaUrutan) {
        $mappingPengampu = $n->pengampu?->mapping;

        return UrutanMapelRapor::kunci(
          $petaUrutan,
          $n->mapel_master_id ? (int) $n->mapel_master_id : null,
          $mappingPengampu && (int) $mappingPengampu->mapel_master_id === (int) $n->mapel_master_id
            ? UrutanMapelRapor::kunciMapping($mappingPengampu)
            : null,
          $n->mapelMaster?->kelompok?->urutan,
          $n->pengampu?->cabangMaster?->nama ?? $n->mapelMaster?->nama ?? ''
        );
      })
      ->values();
    // Daftar datar sesuai urutan di atas (baris judul kelompok
    // sudah dihapus dari cetak 2026-12-13), nomor urut berjalan.
    $nilai = [];
    $nomor = 0;
    foreach ($nilaiMentah as $n) {
      $nomor++;
      $nilai[] = [
        'nomor' => $nomor,
        // Cabang seni pilihan guru menggantikan nama umum
        // master gabungan di rapor (perintah pemilik 2026-12-08).
        'nama' => $n->pengampu?->cabangMaster?->nama ?? $n->mapelMaster?->nama ?? '-',
        'nilai' => $n->nilai_akhir,
        'deskripsi' => \App\Support\TeksCapaian::rapikanSubjekGanda($n->deskripsi),
      ];
    }

    $narasiKoku = $massal !== null
      ? ($massal['koku'][$anggota->id] ?? null)
      : RaporKokurikulerNarasi::where('anggota_rombel_id', $anggota->id)
        ->where('semester_id', $rombel->semester_id)
        ->value('narasi');

    // Ekskul diratakan menjadi array biasa (bukan model)
    // supaya seluruh teksnya ikut dibersihkan TeksCetak
    // sebelum dicetak.
    $ekskul = ($massal !== null
      ? collect($massal['ekskul'][$anggota->id] ?? [])
      : RaporNilaiEkskul::with(['ekskul', 'kelasEkskul'])
        ->where('anggota_rombel_id', $anggota->id)
        ->where('semester_id', $rombel->semester_id)
        ->get())
      ->map(fn ($e) => [
        'nama' => $e->kelasEkskul?->nama ?? $e->ekskul?->nama ?? '-',
        'keterangan' => $e->keterangan ?? $e->predikat ?? '',
      ])
      ->values()
      ->all();

    $lengkap = $massal !== null
      ? ($massal['pelengkap'][$anggota->id] ?? null)
      : RaporPelengkap::where('anggota_rombel_id', $anggota->id)
        ->where('semester_id', $rombel->semester_id)
        ->first();

    $hitung = $massal !== null
      ? ($massal['presensi'][$anggota->siswa_id] ?? [])
      : Presensi::where('siswa_id', $anggota->siswa_id)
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

    $pengaturan = $massal !== null
      ? $massal['pengaturan']
      : RaporPengaturan::where('sekolah_id', $rombel->sekolah_id)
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
      'npsn' => $rombel->sekolah?->npsn ?? '-',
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
      'draf' => !$this->sudahFinalisasi($rombel),
      'waliNama' => $this->namaBergelar($rombel->ptk),
      'waliNip' => $rombel->ptk?->nip,
      'kepsekNama' => $detail?->kepala_sekolah ?? '-',
      'kepsekNip' => $detail?->nip,
      // Halaman pertama cetak rapor (tanpa nomor); lembar P5
      // tidak membutuhkannya jadi tidak ikut dihitung.
      'identitas' => $denganIdentitas
        ? $this->dataIdentitas($anggota, $rombel, $semester, $massal)
        : null,
    ];
  }

  /** Teks terisi apa adanya, kosong menjadi strip seperti contoh. */
  private function teksAtauStrip($nilai): string
  {
    $teks = trim((string) ($nilai ?? ''));

    return $teks !== '' ? $teks : '-';
  }

  /** Tanggal Indonesia "18 Juli 2022" dari tanggal/cast apa pun. */
  private function tanggalIndonesia($tanggal): ?string
  {
    if (!$tanggal) {
      return null;
    }
    $t = $tanggal instanceof \DateTimeInterface
      ? $tanggal
      : \Illuminate\Support\Carbon::parse($tanggal);
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
      'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    return $t->format('j') . ' ' . $bulan[(int) $t->format('n')] . ' ' . $t->format('Y');
  }

  /**
   * Pas foto siswa sebagai data URI untuk dompdf (render
   * tanpa akses jarak jauh). Null bila foto belum ada atau
   * berkasnya hilang — templat menampilkan kotak Foto 3x4.
   */
  private function fotoSiswa($siswa): ?string
  {
    $path = $siswa?->photo;
    if (!$path || !Storage::disk('public')->exists($path)) {
      return null;
    }
    // Hanya jpeg/png yang pasti dirender dompdf; format
    // lain (webp sisa unggahan lama) tampil kotak foto.
    $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
      'png' => 'image/png',
      'jpg', 'jpeg' => 'image/jpeg',
      default => null,
    };
    if ($mime === null) {
      return null;
    }

    return 'data:' . $mime . ';base64,' . base64_encode(Storage::disk('public')->get($path));
  }

  /**
   * Data halaman sampul & Identitas Peserta Didik (contoh
   * foto pemilik 2026-12-15). Pendidikan sebelumnya dari
   * kolomnya sendiri, cadangan sekolah_asal registrasi
   * awal bila kosong; alamat wali dari kolomnya. Alamat
   * orang tua terurai dari wilayah alamat siswa
   * (satu-satunya alamat yang
   * tersimpan); wali yang sama dengan ayah/ibu dianggap
   * tidak ada wali tersendiri, tampil strip seperti contoh.
   */
  private function dataIdentitas(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester, ?array $massal = null): array
  {
    $siswa = $anggota->siswa;
    $detail = $rombel->sekolah?->detailTerbaru;
    $nis = $massal !== null
      ? ($massal['nis'][$anggota->siswa_id] ?? null)
      : SiswaRegistrasi::where('siswa_id', $anggota->siswa_id)
        ->orderByDesc('id')->value('nis');
    $registrasiAwal = $massal !== null
      ? ($massal['registrasiAwal'][$anggota->siswa_id] ?? null)
      : SiswaRegistrasi::where('siswa_id', $anggota->siswa_id)
        ->where('sekolah_id', $rombel->sekolah_id)
        ->orderBy('tanggal_diterima')->orderBy('id')
        ->first(['sekolah_asal', 'tanggal_diterima']);

    $tempatLahir = $this->teksAtauStrip($siswa?->tempat_lahir);
    $tanggalLahir = $this->tanggalIndonesia($siswa?->tgl_lahir);
    $tempatTanggalLahir = $tanggalLahir !== null && $tempatLahir !== '-'
      ? $tempatLahir . ', ' . $tanggalLahir
      : ($tanggalLahir ?? $tempatLahir);

    // Alamat peserta didik berlabel satu baris tanpa
    // jalan: Desa, Kec., nama kabupaten apa adanya
    // dari basis data (Siswa::alamatPesertaDidik).
    // Jalan dan rincian
    // wilayahnya tetap tampil per baris di Alamat
    // Orang Tua.
    $desa = $siswa?->village ? KopSekolah::judulNamaPublik($siswa->village->name) : null;
    $alamat = $siswa?->alamatPesertaDidik() ?? '';

    $kabupaten = $siswa?->regency
      ? KopSekolah::judulNamaPublik(preg_replace('/^(KABUPATEN|KOTA)\s+/i', '', $siswa->regency->name))
      : null;

    $namaWali = trim((string) ($siswa?->nama_wali ?? ''));
    $waliTersendiri = $namaWali !== ''
      && strcasecmp($namaWali, trim((string) ($siswa?->nama_ayah ?? ''))) !== 0
      && strcasecmp($namaWali, trim((string) ($siswa?->nama_ibu ?? ''))) !== 0;

    // Tanda tangan: desa sekolah, tanggal siswa diterima di
    // sekolah ini (contoh: Totorejo, 18 Juli 2022).
    $tempatTandaTangan = $detail?->village
      ? KopSekolah::judulNamaPublik($detail->village->name)
      : ($detail?->district ? KopSekolah::judulNamaPublik($detail->district->name) : null);
    $tanggalTandaTangan = $this->tanggalIndonesia($registrasiAwal?->tanggal_diterima);
    $tempatTanggalTandaTangan = collect([$tempatTandaTangan, $tanggalTandaTangan])
      ->filter()
      ->implode(', ');

    // "Kepala SDN 01 TOTO REJO": nama sekolah apa adanya
    // seperti tersimpan di data, tanpa huruf judul.
    $namaSekolahTandaTangan = trim((string) ($detail?->nama_sekolah ?? ''));

    return [
      'nama' => $this->teksAtauStrip($siswa?->nama_siswa),
      'nis' => $this->teksAtauStrip($nis),
      'nisn' => $this->teksAtauStrip($siswa?->nisn),
      'tempatLahir' => $tempatLahir,
      'tanggalLahir' => $tanggalLahir ?? '-',
      'tempatTanggalLahir' => $tempatTanggalLahir,
      'jenisKelamin' => $siswa?->jenis_kelamin === 'L' ? 'Laki-laki' : ($siswa?->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
      'agama' => $this->teksAtauStrip($siswa?->agama),
      'pendidikanSebelumnya' => $this->teksAtauStrip($siswa?->pendidikan_sebelumnya ?: $registrasiAwal?->sekolah_asal),
      'alamat' => $alamat !== '' ? $alamat : '-',
      'namaAyah' => $this->teksAtauStrip($siswa?->nama_ayah),
      'pekerjaanAyah' => $this->teksAtauStrip($siswa?->pekerjaan_ayah),
      'namaIbu' => $this->teksAtauStrip($siswa?->nama_ibu),
      'pekerjaanIbu' => $this->teksAtauStrip($siswa?->pekerjaan_ibu),
      'alamatJalan' => $this->teksAtauStrip($siswa?->alamat),
      'alamatDesa' => $this->teksAtauStrip($desa),
      'alamatKecamatan' => $this->teksAtauStrip($siswa?->district ? KopSekolah::judulNamaPublik($siswa->district->name) : null),
      'alamatKabupaten' => $this->teksAtauStrip($kabupaten),
      'alamatProvinsi' => $this->teksAtauStrip($siswa?->province ? KopSekolah::judulNamaPublik($siswa->province->name) : null),
      'namaWali' => $waliTersendiri ? $namaWali : '-',
      'pekerjaanWali' => $waliTersendiri ? $this->teksAtauStrip($siswa?->pekerjaan_wali) : '-',
      'alamatWali' => $waliTersendiri ? $this->teksAtauStrip($siswa?->alamat_wali) : '-',
      'noHp' => $this->teksAtauStrip($siswa?->no_hp),
      'foto' => $this->fotoSiswa($siswa),
      'tempatTanggalTandaTangan' => $tempatTanggalTandaTangan !== '' ? $tempatTanggalTandaTangan : '-',
      'kepalaSekolahLabel' => 'Kepala ' . ($namaSekolahTandaTangan !== '' ? $namaSekolahTandaTangan : '-'),
      'kepsekNama' => $this->teksAtauStrip($detail?->kepala_sekolah),
      'kepsekNip' => $this->teksAtauStrip($detail?->nip),
      'namaSekolah' => $this->teksAtauStrip($detail?->nama_sekolah),
      'alamatSekolah' => $this->teksAtauStrip($detail?->alamat_sekolah),
      'npsn' => $this->teksAtauStrip($rombel->sekolah?->npsn),
      'kelas' => $rombel->nama_rombel,
      'tahunPelajaran' => $this->teksAtauStrip($semester?->tahun_pelajaran),
    ];
  }

  /**
   * Jumlah halaman rapor SATU siswa, dihitung dengan render
   * terpisah memakai opsi yang sama persis dengan render
   * gabungan. Normalnya 2 halaman, tetapi isi yang panjang
   * (deskripsi capaian/kokurikuler, ekskul banyak) bisa
   * meluber, jadi batas tiap siswa tidak boleh ditebak tetap
   * 2. Instance Dompdf dibuat baru tiap siswa karena instance
   * dompdf tidak boleh dipakai ulang untuk dokumen lain.
   */
  private function hitungHalamanSiswa(array $data): int
  {
    $options = new Options();
    $options->set('isPhpEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'serif');
    $options->set('dpi', 150);

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml(view('templates.rapor-template.rapor-sd', [
      'daftar' => [$data],
      'halamanPerSiswa' => [],
    ])->render());
    $dompdf->setPaper('a4', 'portrait');
    $dompdf->render();

    return max(1, $dompdf->getCanvas()->get_page_count());
  }

  private function buatPdf(array $daftar, string $namaFile)
  {
    // Semua teks dibersihkan dari karakter di luar font
    // inti dompdf (apostrof lengkung Al-Qur’an dsb. tercetak
    // tanda tanya, laporan pemilik 2026-12-15). Hanya hasil
    // cetak yang dibersihkan, data tersimpan tidak diubah.
    $daftar = TeksCetak::rekursif($daftar);
    // Nomor halaman per siswa (keputusan pemilik 2026-12-14):
    // Cetak Semua tidak lagi melanjutkan nomor antar siswa.
    // Tiap siswa dihitung halamannya dulu, lalu templat
    // menerjemahkan nomor global dompdf menjadi nomor lokal
    // siswa itu. Cetak satu siswa tidak berubah sama sekali.
    $halamanPerSiswa = [];
    if (count($daftar) > 1) {
      foreach ($daftar as $data) {
        $halamanPerSiswa[] = $this->hitungHalamanSiswa($data);
      }
    }

    $pdf = Pdf::loadView('templates.rapor-template.rapor-sd', [
      'daftar' => $daftar,
      'halamanPerSiswa' => $halamanPerSiswa,
    ])
      ->setPaper('a4', 'portrait')
      ->setOptions([
        // Nomor halaman ditulis skrip PHP di templat.
        'isPhpEnabled' => true,
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled' => false,
        'defaultFont' => 'serif',
        'dpi' => 150,
      ]);

    return $pdf->stream($namaFile);
  }

  private function buatPdfView(string $view, array $daftar, string $namaFile)
  {
    // Pembersihan teks yang sama untuk sampul, identitas,
    // dan lembar P5.
    $daftar = TeksCetak::rekursif($daftar);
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

  /**
   * Anggota rombel yang siswanya masih aktif (registrasi
   * terakhir 'aktif' atau tanpa baris registrasi), terurut
   * nama. Siswa keluar/pindah/lulus tengah semester tidak
   * ditampilkan di halaman cetak dan tidak ikut Cetak Semua
   * (keputusan pemilik 2026-12-12); nilai tersimpannya tidak
   * dihapus.
   */
  private function anggotaAktif(Rombel $rombel)
  {
    return RombelAnggota::with(['siswa.village', 'siswa.district', 'siswa.regency', 'siswa.province', 'siswa.registrasiTerbaru'])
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

  /** Halaman cetak satu rombel: daftar siswa + tombol cetak per siswa/sampul/identitas/semua. */
  public function halamanCetak(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru.village', 'sekolah.detailTerbaru.district'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = $this->anggotaAktif($rombel);
    $p5Anggota = RaporP5Peserta::where('semester_id', $rombel->semester_id)
      ->whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->pluck('anggota_rombel_id')->all();

    // Penanda final per siswa untuk halaman cetak: berapa
    // nilai rapornya yang sudah FINAL dan yang masih Draf.
    $naStatus = [];
    foreach (RaporNilaiAkhir::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->whereNotNull('nilai_akhir')
      ->selectRaw('anggota_rombel_id, status, count(*) as jml')
      ->groupBy('anggota_rombel_id', 'status')->get() as $r) {
      $naStatus[$r->anggota_rombel_id][$r->status] = (int) $r->jml;
    }
    $sudahFinalisasi = $this->sudahFinalisasi($rombel);

    return view('content.rapor.kelas-cetak', compact('semester', 'rombel', 'anggota', 'p5Anggota', 'naStatus', 'sudahFinalisasi'));
  }

  /**
   * Lembar-lembar P5 satu siswa (satu lembar per projek) dari
   * data migrasi eRapor. Kosong bila siswa tak punya data P5
   * pada semester rombelnya.
   */
  private function lembarP5(RombelAnggota $anggota, Rombel $rombel, ?Semester $semester, ?array $massal = null): array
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
    $dasar = $this->dataRapor($anggota, $rombel, $semester, $massal, false);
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
        'npsn' => $dasar['npsn'],
        'kelas' => $dasar['kelas'],
        'fase' => $dasar['fase'],
        'tahunPelajaran' => $dasar['tahunPelajaran'],
        'draf' => $dasar['draf'] ?? false,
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
    $anggota = RombelAnggota::with(['siswa.village', 'siswa.district', 'siswa.regency', 'siswa.province', 'rombel.ptk', 'rombel.sekolah.detailTerbaru.village', 'rombel.sekolah.detailTerbaru.district'])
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
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru.village', 'sekolah.detailTerbaru.district'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = $this->anggotaAktif($rombel);
    $massal = $this->muatMassal($rombel, $anggota);
    $daftar = [];
    foreach ($anggota as $a) {
      foreach ($this->lembarP5($a, $rombel, $semester, $massal) as $lembar) {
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
    $anggota = RombelAnggota::with(['siswa.village', 'siswa.district', 'siswa.regency', 'siswa.province', 'rombel.ptk', 'rombel.sekolah.detailTerbaru.village', 'rombel.sekolah.detailTerbaru.district'])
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
    $anggota = RombelAnggota::with(['siswa.village', 'siswa.district', 'siswa.regency', 'siswa.province', 'rombel.ptk', 'rombel.sekolah.detailTerbaru.village', 'rombel.sekolah.detailTerbaru.district'])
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

  /**
   * Cetak lembar Identitas Peserta Didik seluruh rombel
   * dalam satu PDF (permintaan pemilik 2026-12-16): siswa
   * aktif terurut nama sama dengan daftar cetak, tiap siswa
   * tepat satu halaman tanpa nomor halaman. Data dimuat
   * massal khusus identitas; yang tersisa per siswa hanya
   * membaca berkas fotonya.
   */
  public function cetakIdentitasRombel(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru.village', 'sekolah.detailTerbaru.district'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = $this->anggotaAktif($rombel);
    if ($anggota->isEmpty()) {
      abort(404, 'Tidak ada siswa aktif pada rombel ini.');
    }

    $massal = $this->muatMassalIdentitas($rombel, $anggota);
    $daftar = [];
    foreach ($anggota as $a) {
      $daftar[] = $this->dataIdentitas($a, $rombel, $semester, $massal);
    }

    return $this->buatPdfView(
      'templates.rapor-template.identitas',
      $daftar,
      'identitas-rombel-' . $rombel->id . '.pdf'
    );
  }

  public function cetakSiswa(int $anggotaId)
  {
    $this->pastikanAkses();
    $anggota = RombelAnggota::with(['siswa.village', 'siswa.district', 'siswa.regency', 'siswa.province', 'rombel.ptk', 'rombel.sekolah.detailTerbaru.village', 'rombel.sekolah.detailTerbaru.district'])
      ->findOrFail($anggotaId);
    $rombel = $anggota->rombel;
    if (!$rombel || !$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $data = $this->dataRapor($anggota, $rombel, $semester);

    return $this->buatPdf([$data], 'rapor-' . $anggota->id . '.pdf');
  }

  /**
   * Lembar Penerimaan dan Pengembalian Rapor satu rombel
   * (permintaan pemilik 2026-12-15): daftar siswa aktif
   * untuk ditandatangani orang tua saat menerima dan saat
   * mengembalikan rapor, ditutup titimangsa + tanda tangan
   * wali kelas. Wewenang sama persis dengan cetak rapor
   * rombel ini.
   */
  public function cetakPenerimaanPengembalian(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru.village', 'sekolah.detailTerbaru.district'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $detail = $rombel->sekolah?->detailTerbaru;

    // Titimangsa: desa sekolah (cadangan kecamatan),
    // tanggal cetak hari ini.
    $tempat = $detail?->village
      ? KopSekolah::judulNamaPublik($detail->village->name)
      : ($detail?->district ? KopSekolah::judulNamaPublik($detail->district->name) : null);
    $titimangsa = collect([$tempat, $this->tanggalIndonesia(now())])
      ->filter()
      ->implode(', ');

    $data = [
      'namaSekolah' => $this->teksAtauStrip($detail?->nama_sekolah),
      'kelas' => $rombel->nama_rombel,
      'semester' => $this->teksAtauStrip($semester?->semester),
      'tahunPelajaran' => $this->teksAtauStrip($semester?->tahun_pelajaran),
      'siswa' => $this->anggotaAktif($rombel)
        ->map(fn ($a) => $this->teksAtauStrip($a->siswa?->nama_siswa))
        ->all(),
      'titimangsa' => $titimangsa !== '' ? $titimangsa : '-',
      'waliNama' => $this->namaBergelar($rombel->ptk),
      'waliNip' => trim((string) ($rombel->ptk?->nip ?? '')),
    ];

    return $this->buatPdfView(
      'templates.rapor-template.penerimaan-pengembalian',
      [$data],
      'penerimaan-pengembalian-rapor-' . $rombel->id . '.pdf'
    );
  }

  /**
   * Piagam Penghargaan tiga capaian teratas rombel
   * (permintaan pemilik 2026-12-16, contoh piagam manual
   * pemilik). Peringkat dihitung dari jumlah NA final yang
   * layak bagi siswa (PrestasiRapor) dan penerima selalu
   * tiga teratas, sama dengan daftar publik. Cetak hanya
   * sesudah wali kelas memfinalisasi (audit 2026-12-17):
   * sebelum itu peringkat masih dapat berubah dan QR
   * menunjuk halaman publik yang belum menampilkan rombel
   * ini. Penerima dibaca dari potret finalisasi, jadi
   * siswa lulus/keluar/pindah tidak mengubahnya. Narasinya
   * apresiasi capaian belajar, sejalan semangat Kurikulum
   * Merdeka: peringkat disebut sebagai keterangan
   * prestasi, tanpa bahasa juara/mengalahkan.
   */
  private function rombelPiagam(int $rombelId): Rombel
  {
    $this->pastikanAkses();
    $rombel = Rombel::with([
      'ptk',
      'sekolah.detailTerbaru.village',
      'sekolah.detailTerbaru.district',
      'sekolah.detailTerbaru.regency',
      'sekolah.webSekolah',
      'sekolah.asets',
    ])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak piagam rombel ini.');
    }

    return $rombel;
  }

  /** URL halaman publik siswa berprestasi semester rombel ini (tujuan QR). */
  private function urlPrestasiPublik(Rombel $rombel): string
  {
    $web = $rombel->sekolah?->webSekolah;
    if ($web && $web->tampilPublik()) {
      return route('web-sekolah.prestasi', $web->slug)
        . '?semester_id=' . $rombel->semester_id;
    }

    return route('prestasi-publik.sekolah', $rombel->sekolah_id)
      . '?semester_id=' . $rombel->semester_id;
  }

  /** QR halaman prestasi sebagai data URI, server-side. */
  private function qrPrestasi(string $url): ?string
  {
    try {
      $opsi = new QROptions([
        'outputInterface' => QRGdImagePNG::class,
        'eccLevel' => EccLevel::M,
        'scale' => 8,
        'imageTransparent' => false,
        'imageBase64' => true,
      ]);

      return (new QRCode($opsi))->render($url);
    } catch (\Throwable) {
      return null;
    }
  }

  /** Berkas gambar lokal sebagai data URI untuk dompdf. */
  private function gambarDataUri(?string $path): ?string
  {
    if (!$path || !is_file($path)) {
      return null;
    }
    $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
      'png' => 'image/png',
      'jpg', 'jpeg' => 'image/jpeg',
      default => null,
    };
    if ($mime === null) {
      return null;
    }

    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
  }

  /**
   * Ukuran tampil gambar (mm) yang muat di dalam kotak
   * maksimum dengan rasio asli dipertahankan. Dipakai
   * tanda tangan KS dan cap piagam: lebar tetap tanpa
   * batas tinggi membuat gambar berasio tinggi menjulang
   * menimpa kalimat piagam (laporan pemilik 2026-12-17).
   * Mengembalikan [lebar, tinggi] terformat satu desimal,
   * atau kotak maksimumnya bila ukuran gambar tak terbaca.
   */
  private function ukuranGambarMm(?string $path, float $maksLebar, float $maksTinggi): array
  {
    $ukuran = $path && is_file($path) ? @getimagesize($path) : false;
    if ($ukuran === false || $ukuran[0] <= 0 || $ukuran[1] <= 0) {
      return [number_format($maksLebar, 1, '.', ''), number_format($maksTinggi, 1, '.', '')];
    }
    $skala = min($maksLebar / $ukuran[0], $maksTinggi / $ukuran[1]);

    return [
      number_format($ukuran[0] * $skala, 1, '.', ''),
      number_format($ukuran[1] * $skala, 1, '.', ''),
    ];
  }

  /**
   * Tiga capaian teratas rombel dari Nilai Akhir final,
   * untuk pratinjau sebelum finalisasi (cetaknya diblokir
   * sampai final). Penerima piagam selalu tiga teratas
   * dan sama dengan daftar siswa berprestasi halaman
   * publik; tidak ada penggantian manual (keputusan
   * pemilik 2026-12-17) supaya piagam dan daftar publik
   * tidak berbeda. Sesudah finalisasi penerima dibaca
   * dari potret (PrestasiRapor::teratasFinal). Kosong
   * bila belum ada NA final.
   *
   * @return array<int, array{peringkat: int, siswa_id: ?int, nama: string, jumlah: ?float, mapel: int, anggota: ?RombelAnggota}>
   */
  private function tigaTeratasPiagam($peringkatSemua): array
  {
    $hasil = [];
    foreach ($peringkatSemua->filter(fn ($r) => $r['jumlah'] !== null)->take(3)->values() as $i => $r) {
      $hasil[] = [
        'peringkat' => $i + 1,
        'siswa_id' => $r['anggota']->siswa_id !== null ? (int) $r['anggota']->siswa_id : null,
        'nama' => (string) ($r['anggota']->siswa?->nama_siswa ?? '-'),
        'jumlah' => $r['jumlah'],
        'mapel' => $r['mapel'],
        'anggota' => $r['anggota'],
      ];
    }

    return $hasil;
  }

  /** Tanggal piagam dari permintaan, cadangan tanggal rapor/hari ini. */
  private function tanggalPiagam(Request $request, Rombel $rombel): Carbon
  {
    $teks = trim((string) $request->input('tanggal', ''));
    if ($teks !== '') {
      try {
        return Carbon::parse($teks)->startOfDay();
      } catch (\Throwable) {
        abort(422, 'Tanggal piagam tidak terbaca. Isi tanggal yang sah.');
      }
    }
    $pengaturan = RaporPengaturan::where('sekolah_id', $rombel->sekolah_id)
      ->where('semester_id', $rombel->semester_id)->first();

    return $pengaturan?->tanggal_rapor
      ? Carbon::parse($pengaturan->tanggal_rapor)->startOfDay()
      : now()->startOfDay();
  }

  /** Halaman pratinjau piagam: daftar tiga teratas, pilihan cetak, tanggal. */
  public function halamanPiagam(Request $request, int $rombelId)
  {
    $rombel = $this->rombelPiagam($rombelId);
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $peringkatSemua = PrestasiRapor::peringkatRombel($rombel);
    $sudahFinalisasi = $this->sudahFinalisasi($rombel);
    // Sesudah finalisasi penerima dibaca dari potret
    // finalisasi (sama dengan daftar publik, tidak berubah
    // oleh siswa lulus/keluar/pindah); sebelum finalisasi
    // daftar ini perkiraan dari nilai terkirim guru dan
    // tombol cetak nonaktif. Belum ada NA final: daftar
    // kosong, pratinjau tetap dibuka dengan peringatan.
    $teratas = $sudahFinalisasi
      ? PrestasiRapor::teratasFinal($rombel)->all()
      : $this->tigaTeratasPiagam($peringkatSemua);
    $tanggal = $this->tanggalPiagam($request, $rombel);
    $asetSekolah = $rombel->sekolah?->asets;
    $adaAset = function (string $tipe) use ($asetSekolah): bool {
      $path = $asetSekolah?->where('tipe', $tipe)->first()?->absolute_path;

      return $path !== null && is_file($path);
    };

    return view('content.rapor.piagam', [
      'rombel' => $rombel,
      'semester' => $semester,
      'peringkatSemua' => $peringkatSemua,
      'teratas' => $teratas,
      'tanggal' => $tanggal->format('Y-m-d'),
      'tanggalTeks' => $this->tanggalIndonesia($tanggal),
      'urlPublik' => $this->urlPrestasiPublik($rombel),
      'sudahFinalisasi' => $sudahFinalisasi,
      // Berkas bingkai bawaan hilang tidak boleh diam-diam
      // polos (audit 2026-12-17): pratinjau memperingatkan
      // dan server menolak cetak menyebut berkasnya.
      'adaBingkaiBawaan' => is_file(public_path('assets/img/piagam-bingkai-merah.png'))
        && is_file(public_path('assets/img/piagam-pembatas.png')),
      'pakaiTtdKs' => $request->boolean('pakai_ttd_ks'),
      'pakaiCap' => $request->boolean('pakai_cap'),
      'adaTtdKs' => $adaAset(SekolahLogo::TIPE_TTD_KS),
      'adaCap' => $adaAset(SekolahLogo::TIPE_STEMPEL),
      // Background piagam buatan sekolah (menu Logo): pilihan
      // hanya untuk cetakan ini, bawaan bingkai merah bawaan.
      'backgroundSekolah' => $request->input('background') === 'sekolah'
        && $adaAset(SekolahLogo::TIPE_BACKGROUND_PIAGAM),
      'adaBackground' => $adaAset(SekolahLogo::TIPE_BACKGROUND_PIAGAM),
      'formatJumlah' => fn ($j) => PrestasiRapor::formatJumlah($j),
    ]);
  }

  /** Cetak piagam tiga teratas (atau satu peringkat) A4 mendatar. */
  public function cetakPiagam(Request $request, int $rombelId)
  {
    $rombel = $this->rombelPiagam($rombelId);
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    // Cetak diblokir sebelum finalisasi wali kelas (audit
    // 2026-12-17): peringkat saat itu dihitung dari mapel
    // yang baru sebagian terkirim guru sehingga penerimanya
    // bisa salah, dan QR menunjuk halaman publik yang belum
    // menampilkan rombel ini.
    if (!$this->sudahFinalisasi($rombel)) {
      abort(422, 'Rombel ini belum difinalisasi wali kelas, jadi piagam belum dapat dicetak. Finalisasi dulu di Rapor Kelas, baru cetak piagamnya.');
    }
    // Penerima dari potret finalisasi: sama dengan daftar
    // publik dan tidak berubah oleh siswa lulus/keluar/
    // pindah sesudah finalisasi.
    $pilihan = PrestasiRapor::teratasFinal($rombel)->all();
    if ($pilihan === []) {
      abort(422, 'Belum ada nilai akhir final pada rombel ini, piagam belum dapat dicetak.');
    }

    $satuan = (int) $request->input('satuan', 0);
    if ($satuan > 0) {
      $pilihan = array_values(array_filter(
        $pilihan,
        fn ($r) => $r['peringkat'] === $satuan
      ));
      if ($pilihan === []) {
        abort(422, 'Peringkat ke-' . $satuan . ' belum mempunyai penerima piagam.');
      }
    }

    $tanggal = $this->tanggalPiagam($request, $rombel);
    $detail = $rombel->sekolah?->detailTerbaru;
    $pengaturan = RaporPengaturan::where('sekolah_id', $rombel->sekolah_id)
      ->where('semester_id', $rombel->semester_id)->first();
    $tempat = trim((string) ($pengaturan?->tempat ?? ''));
    if ($tempat === '') {
      $tempat = $detail?->village
        ? KopSekolah::judulNamaPublik($detail->village->name)
        : ($detail?->district ? KopSekolah::judulNamaPublik($detail->district->name) : '');
    }
    $titimangsa = collect([$tempat, $this->tanggalIndonesia($tanggal)])
      ->filter()
      ->implode(', ');

    $namaSekolah = $this->teksAtauStrip($detail?->nama_sekolah);
    $subSekolah = collect([
      $detail?->district ? 'Kec. ' . KopSekolah::judulNamaPublik($detail->district->name) : null,
      $detail?->regency ? KopSekolah::judulNamaPublik($detail->regency->name) : null,
    ])->filter()->implode(' ');
    $kelasLabel = trim((string) $rombel->nama_rombel);
    if (!preg_match('/^kelas\b/i', $kelasLabel)) {
      $kelasLabel = 'Kelas ' . $kelasLabel;
    }
    $semesterLabel = $this->teksAtauStrip($semester?->semester);
    $tahunPelajaran = $this->teksAtauStrip($semester?->tahun_pelajaran);

    // Susunan logo perintah pemilik 2026-12-16: kiri di
    // samping nama sekolah logo kabupaten (aset yang sama
    // dengan kop surat), kanan atas logo sekolah dan Tut
    // Wuri Handayani berdampingan. Bila logo kabupaten
    // belum diunggah, kiri memakai logo sekolah; bila itu
    // pun belum ada, TWH saja di kanan.
    $asetLogo = $rombel->sekolah?->asets
      ?->where('tipe', SekolahLogo::TIPE_LOGO_SEKOLAH)->first();
    $asetKabupaten = $rombel->sekolah?->asets
      ?->where('tipe', SekolahLogo::TIPE_LOGO_KABUPATEN)->first();
    $logoSekolah = $this->gambarDataUri($asetLogo?->absolute_path);
    $logoKabupaten = $this->gambarDataUri($asetKabupaten?->absolute_path);
    $logoTwh = $this->gambarDataUri(public_path('assets/img/logo-twh.png'));
    // Bingkai dan pembatas berupa gambar PNG dari aset
    // public: SVG inline tidak dirender dompdf di mesin
    // pemilik (hasil cetak polos, laporan 2026-12-16).
    // Background sendiri hanya mengganti bingkainya; isi
    // dan posisi teks tetap. Dipilih di pratinjau untuk
    // cetakan ini saja.
    if ($request->input('background') === 'sekolah') {
      $pathBackground = $rombel->sekolah?->asets
        ?->where('tipe', SekolahLogo::TIPE_BACKGROUND_PIAGAM)->first()?->absolute_path;
      $bingkai = $this->gambarDataUri($pathBackground);
      if ($bingkai === null) {
        abort(422, 'Background piagam sekolah belum diunggah. Unggah dulu di menu Logo, atau pilih Bingkai bawaan.');
      }
    } else {
      $bingkai = $this->gambarDataUri(public_path('assets/img/piagam-bingkai-merah.png'));
      if ($bingkai === null) {
        abort(422, 'Berkas bingkai bawaan piagam hilang (public/assets/img/piagam-bingkai-merah.png), jadi piagam tidak dicetak polos. Pasang paket pembaruan terbaru atau salin berkas itu ke folder tersebut, lalu cetak lagi.');
      }
    }
    $pembatas = $this->gambarDataUri(public_path('assets/img/piagam-pembatas.png'));
    if ($pembatas === null) {
      abort(422, 'Berkas pembatas piagam hilang (public/assets/img/piagam-pembatas.png), jadi piagam tidak dicetak tanpa pembatasnya. Pasang paket pembaruan terbaru atau salin berkas itu ke folder tersebut, lalu cetak lagi.');
    }
    $qr = $this->qrPrestasi($this->urlPrestasiPublik($rombel));
    // Pilihan cetakan ini saja (bawaan mati): tanda tangan
    // Kepala Sekolah dan cap sekolah dari aset logo sekolah
    // (tipe ttd_ks dan stempel, diunggah di menu Logo).
    $pathTtdKs = $rombel->sekolah?->asets
      ?->where('tipe', SekolahLogo::TIPE_TTD_KS)->first()?->absolute_path;
    $pathCap = $rombel->sekolah?->asets
      ?->where('tipe', SekolahLogo::TIPE_STEMPEL)->first()?->absolute_path;
    // Saklar menyala tetapi berkasnya hilang: tolak tegas
    // menyebut berkasnya, sama seperti background sekolah,
    // jangan diam-diam mencetak tanpa tanda tangan/cap
    // (audit 2026-12-17).
    $ttdKs = null;
    if ($request->boolean('pakai_ttd_ks')) {
      $ttdKs = $this->gambarDataUri($pathTtdKs);
      if ($ttdKs === null) {
        abort(422, 'Tanda tangan Kepala Sekolah dipilih tetapi berkas gambarnya hilang. Unggah ulang di menu Logo (Tanda Tangan Kepala Sekolah), atau matikan saklarnya.');
      }
    }
    $capSekolah = null;
    if ($request->boolean('pakai_cap')) {
      $capSekolah = $this->gambarDataUri($pathCap);
      if ($capSekolah === null) {
        abort(422, 'Cap sekolah dipilih tetapi berkas gambarnya hilang. Unggah ulang di menu Logo (Stempel Sekolah), atau matikan saklarnya.');
      }
    }
    // Pola posisi meniru kartu pelajar, ukuran diskalakan
    // ke ruang ttd piagam yang lebih besar (bukan disamakan
    // persis): di kartu pelajar blok ttd selebar 26 mm,
    // gambar ttd setinggi 12 mm menumpuk 4 mm (sepertiga
    // tingginya) ke nama, cap 18 mm (1,5 kali tinggi ttd)
    // di kiri dengan pusat 7 mm di kiri pusat blok dan
    // dasarnya sejajar dasar nama/NIP, ttd di depan cap.
    // Di piagam ruang ttd 20 mm (permintaan pemilik
    // 2026-12-17, ruang 30 mm terasa terlalu tinggi):
    // tinggi ttd tetap 30 mm (3 cm), lebar mengikuti
    // rasio dengan batas 70 mm supaya tidak melebar
    // berlebihan, menumpuk sepertiga tingginya (10 mm)
    // ke nama sehingga puncaknya tepat di bawah label
    // jabatan; cap 41 mm (4,1 cm) mengikuti rasio,
    // pusat 18 mm di kiri pusat kolom dan agak naik
    // (dasarnya 8 mm di bawah dasar ruang ttd), tegak
    // tanpa miring supaya kotak pembatasnya tetap
    // 41 mm — miring -8 derajat kotak pembatas gambar
    // 41 mm menjadi 46,3 mm di PDF editor. Ukuran
    // eksplisit dari rasio asli supaya dompdf tidak
    // menggambar selebar tetap dengan tinggi bebas.
    [$ttdKsLebar, $ttdKsTinggi] = $this->ukuranGambarMm($pathTtdKs, 70, 30);
    [$capLebar, $capTinggi] = $this->ukuranGambarMm($pathCap, 41, 41);
    $ttdKsGeser = number_format(-((float) $ttdKsLebar) / 2, 1, '.', '');
    // Tumpukan ke nama sepertiga tinggi gambar ttd,
    // mengikuti margin-bottom negatif kartu pelajar.
    $ttdKsBawah = number_format(-((float) $ttdKsTinggi) / 3, 1, '.', '');
    $capGeser = number_format(-18 - ((float) $capLebar) / 2, 1, '.', '');

    $siswaIds = collect($pilihan)->pluck('siswa_id')->filter()->all();
    $nisPerSiswa = [];
    foreach (SiswaRegistrasi::whereIn('siswa_id', $siswaIds)
      ->orderByDesc('id')->get(['siswa_id', 'nis']) as $r) {
      $nisPerSiswa[$r->siswa_id] ??= $r->nis;
    }
    $nisnPerSiswa = Siswa::whereIn('id', $siswaIds)->pluck('nisn', 'id')->all();

    $daftar = [];
    foreach ($pilihan as $r) {
      // Nama dari potret finalisasi, bukan data siswa
      // terkini, supaya sama dengan daftar publik.
      $nama = $this->teksAtauStrip($r['nama']);
      $jumlahTeks = PrestasiRapor::formatJumlah($r['jumlah']);
      $daftar[] = [
        'peringkat' => $r['peringkat'],
        'nama' => strtoupper($nama),
        'kelasNama' => mb_strlen($nama) > 34 ? 'nama-kecil' : (mb_strlen($nama) > 26 ? 'nama-sedang' : ''),
        'nis' => $this->teksAtauStrip($r['siswa_id'] !== null ? ($nisPerSiswa[$r['siswa_id']] ?? null) : null),
        'nisn' => $this->teksAtauStrip($r['siswa_id'] !== null ? ($nisnPerSiswa[$r['siswa_id']] ?? null) : null),
        // Potongan kalimat piagam, disusun templat sebagai
        // teks mengalir biasa dengan pemutusan baris
        // sesudah nama kelas dan wadah 210 mm (keputusan
        // pemilik 2026-12-17). Pembungkus tak-putus tidak
        // dipakai: NBSP dihapus TeksCetak::rekursif dan
        // pembungkus inline-block membuat baris berantakan.
        'semesterLabel' => $semesterLabel,
        'kelasLabel' => $kelasLabel,
        'tahunPelajaran' => $tahunPelajaran,
        'jumlahTeks' => $jumlahTeks,
        'namaSekolah' => $namaSekolah,
        'subSekolah' => $subSekolah,
        'titimangsa' => $titimangsa !== '' ? $titimangsa : '-',
        'kepsekNama' => $this->teksAtauStrip($detail?->kepala_sekolah),
        'kepsekNip' => $this->teksAtauStrip($detail?->nip),
        'waliNama' => $this->namaBergelar($rombel->ptk),
        'waliNip' => $this->teksAtauStrip($rombel->ptk?->nip),
        'logoKiri' => $logoKabupaten ?? $logoSekolah,
        'logoSekolah' => $logoKabupaten ? $logoSekolah : null,
        'logoTwh' => $logoTwh,
        'bingkai' => $bingkai,
        'pembatas' => $pembatas,
        'qr' => $qr,
        'ttdKs' => $ttdKs,
        'ttdKsLebar' => $ttdKsLebar,
        'ttdKsTinggi' => $ttdKsTinggi,
        'ttdKsGeser' => $ttdKsGeser,
        'ttdKsBawah' => $ttdKsBawah,
        'capSekolah' => $capSekolah,
        'capLebar' => $capLebar,
        'capTinggi' => $capTinggi,
        'capGeser' => $capGeser,
      ];
    }

    $pdf = Pdf::loadView('templates.rapor-template.piagam', [
      'daftar' => TeksCetak::rekursif($daftar),
    ])
      ->setPaper('a4', 'landscape')
      ->setOptions([
        'isHtml5ParserEnabled' => true,
        'isRemoteEnabled' => false,
        'defaultFont' => 'serif',
        'dpi' => 150,
      ]);

    return $pdf->stream('piagam-' . $rombel->id . '.pdf');
  }

  public function cetakRombel(int $rombelId)
  {
    $this->pastikanAkses();
    $rombel = Rombel::with(['ptk', 'sekolah.detailTerbaru.village', 'sekolah.detailTerbaru.district'])->findOrFail($rombelId);
    if (!$this->bolehCetak($rombel)) {
      abort(403, 'Anda tidak berhak mencetak rapor rombel ini.');
    }
    $semester = Semester::find($rombel->semester_id) ?? $this->semesterAktif();
    $anggota = $this->anggotaAktif($rombel);

    $massal = $this->muatMassal($rombel, $anggota);
    $daftar = [];
    foreach ($anggota as $a) {
      $daftar[] = $this->dataRapor($a, $rombel, $semester, $massal);
    }

    return $this->buatPdf($daftar, 'rapor-' . $rombel->id . '.pdf');
  }
}
