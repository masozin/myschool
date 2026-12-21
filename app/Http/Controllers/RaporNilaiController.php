<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;

use App\Models\AiPengaturan;
use App\Models\MapelMapping;
use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilai;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPelengkap;
use App\Models\RaporPengaturanPengampu;
use App\Models\RaporPenilaian;
use App\Models\RaporTandaCapaian;
use App\Models\RaporTargetCapaian;
use App\Models\RaporTp;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Support\GeminiAi;
use App\Support\TeksCapaian;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Input Nilai Rapor (eRapor Fase 1B, diperbarui Perbaikan #4).
 *
 * Halaman utama pengampu adalah PRATINJAU: nama, nilai sumatif,
 * nilai sumatif akhir, nilai rapor. Pengisian dilakukan di tiga
 * halaman terpisah: Formatif (per TP, hanya pemantauan — tidak
 * masuk nilai rapor), Sumatif (per PENILAIAN: tiap penilaian
 * menunjuk satu target capaian dan punya batas ketercapaian +
 * bobot sendiri, meniru tabel_sumatif_pas eRapor asli), dan
 * Sumatif Akhir. Nilai akhir MURNI dari sumatif sesuai aturan
 * Kurikulum Merdeka: rerata sumatif tertimbang bobot digabung
 * rata dengan sumatif akhir. Deskripsi disusun dari penilaian
 * terkuat/terlemah terhadap batas ketercapaian penilaiannya
 * sendiri (wajib diisi), boleh disunting guru.
 * Baris FINAL tidak dapat diubah.
 */
class RaporNilaiController extends Controller
{
  use JawabAjax;

  /**
   * Skala tingkat penguasaan (keputusan pemilik 2026-12-10):
   * ruang nilai DI ATAS batas ketercapaian satu penilaian
   * (100 - batas) dibagi 4 pita sama lebar — cukup, baik,
   * sangat baik, istimewa — sehingga setiap penilaian, berapa
   * pun batasnya, dapat mencapai tingkat tertinggi. Di bawah
   * batas tingkatnya "peningkatan" (perlu peningkatan). Guru
   * dapat menandai tingkat lain secara manual per sel lewat
   * dropdown di kisi sumatif; tanda manual selalu menang atas
   * hitungan skala ini.
   */
  private const KATA_TINGKAT = [
    'cukup' => 'cukup',
    'baik' => 'baik',
    'sangat_baik' => 'sangat baik',
    'istimewa' => 'istimewa',
  ];

  /** Urutan tingkat dari terendah ke tertinggi. */
  private const PERINGKAT_TINGKAT = [
    'peningkatan' => 0,
    'cukup' => 1,
    'baik' => 2,
    'sangat_baik' => 3,
    'istimewa' => 4,
  ];

  /** Tingkat hitungan satu nilai terhadap batasnya (skala di atas). */
  private function tingkatDariNilai(float $nilai, ?float $batas): string
  {
    if ($batas === null) {
      // Penilaian lama tanpa batas: tingkat tengah sebagai
      // pengaman (perilaku lama menyebutnya "baik").
      return 'baik';
    }
    if ($nilai < $batas) {
      return 'peningkatan';
    }
    $interval = (100.0 - $batas) / 4;
    if ($interval <= 0) {
      return 'istimewa';
    }
    $pita = (int) floor(($nilai - $batas) / $interval + 0.000000001);

    return ['cukup', 'baik', 'sangat_baik', 'istimewa'][max(0, min(3, $pita))];
  }

  private function pastikanAkses(): void
  {
    // Perbaikan Rapor #1: nilai hanya diisi guru pengampunya sendiri.
    // Admin/operator/wali kelas memantau lewat halaman Status Nilai.
    if (!Auth::user()->hasRole('Guru')) {
      abort(403, 'Halaman ini hanya untuk guru pengampu.');
    }
  }

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function semesterKe(?Semester $semester): int
  {
    return ($semester && $semester->semester === 'Genap') ? 2 : 1;
  }

  private function faseDariTingkat(int $tingkat): string
  {
    return match (true) {
      $tingkat <= 2 => 'A',
      $tingkat <= 4 => 'B',
      default => 'C',
    };
  }

  /** PTK yang terikat ke akun login (untuk peran Guru). */
  private function ptkSaya(): array
  {
    return Ptk::where('user_id', Auth::id())->pluck('id')->all();
  }

  private function bolehLihat(Pengampu $pengampu): bool
  {
    // Selalu hanya pengampu sendiri di sekolah sendiri, apa
    // pun peran lain yang melekat.
    $sekolahId = \App\Support\KonteksSekolah::sekolahIdPtk(Auth::user());

    return $sekolahId !== null
      && (int) $pengampu->sekolah_id === $sekolahId
      && in_array($pengampu->ptk_id, $this->ptkSaya(), true);
  }

  private function muatPengampu(int $pengampuId): Pengampu
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'cabangMaster', 'ptk', 'semester'])
      ->findOrFail($pengampuId);
    if (!$this->bolehLihat($pengampu)) {
      abort(403, 'Pengampu ini bukan milik Anda.');
    }

    return $pengampu;
  }

  public function index(Request $request)
  {
    $this->pastikanAkses();
    $semester = $this->semesterAktif();

    $pengampu = collect();
    if ($semester) {
      $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'cabangMaster', 'ptk'])
        ->where('semester_id', $semester->id)
        ->whereIn('ptk_id', $this->ptkSaya())
        ->get()
        ->sortBy(fn ($p) => ($p->rombel?->nama_rombel ?? '') . $p->namaMapelTampil())
        ->values();
    }

    // Progres per pengampu (Gelombang tampilan 1, 2026-12-03):
    // guru langsung melihat mana yang belum beres tanpa
    // membuka satu per satu. Dua query agregat untuk semua.
    $progres = [];
    if ($pengampu->isNotEmpty()) {
      $siswaPerRombel = [];
      foreach (RombelAnggota::whereIn('rombel_id', $pengampu->pluck('rombel_id')->unique()->all())
        ->where('semester_id', $semester->id)
        ->selectRaw('rombel_id, count(*) as jml')->groupBy('rombel_id')->get() as $r) {
        $siswaPerRombel[$r->rombel_id] = (int) $r->jml;
      }
      $naPerPengampu = [];
      foreach (RaporNilaiAkhir::whereIn('pengampu_id', $pengampu->pluck('id')->all())
        ->whereNotNull('nilai_akhir')
        ->selectRaw('pengampu_id, status, count(*) as jml')
        ->groupBy('pengampu_id', 'status')->get() as $r) {
        $naPerPengampu[$r->pengampu_id][$r->status] = (int) $r->jml;
      }
      // Sumatif akhir terisi per pengampu: nilai rapor SUDAH
      // bisa terbentuk dari sumatif saja, jadi status Lengkap
      // tidak boleh tercapai sebelum sumatif akhir terisi
      // untuk semua siswa (koreksi 2026-12-03).
      $saPerPengampu = [];
      foreach (RaporNilai::whereIn('pengampu_id', $pengampu->pluck('id')->all())
        ->where('jenis', 'sumatif_akhir')
        ->selectRaw('pengampu_id, count(distinct anggota_rombel_id) as jml')
        ->groupBy('pengampu_id')->get() as $r) {
        $saPerPengampu[$r->pengampu_id] = (int) $r->jml;
      }
      // Kelengkapan penilaian sumatif per pengampu (pengetatan
      // 2026-12-03): nilai rapor terbentuk dari penilaian yang
      // terisi SAJA, jadi status Lengkap juga mensyaratkan
      // SEMUA penilaian terisi untuk semua siswa yang tidak
      // terblokir agama — sel diharapkan = jumlah penilaian x
      // siswa tak terblokir, sel terisi = baris nilai sumatif
      // ber-penilaian pada pengampu itu (satu siswa maksimal
      // satu nilai per penilaian, jadi hitungan sel tidak bisa
      // menutupi sel kosong di tempat lain).
      $penilaianPerPengampu = [];
      foreach (RaporPenilaian::whereIn('pengampu_id', $pengampu->pluck('id')->all())
        ->selectRaw('pengampu_id, count(*) as jml')
        ->groupBy('pengampu_id')->get() as $r) {
        $penilaianPerPengampu[$r->pengampu_id] = (int) $r->jml;
      }
      $selPerPengampu = [];
      foreach (RaporNilai::whereIn('pengampu_id', $pengampu->pluck('id')->all())
        ->where('jenis', 'sumatif')->whereNotNull('penilaian_id')
        ->selectRaw('pengampu_id, count(*) as jml')
        ->groupBy('pengampu_id')->get() as $r) {
        $selPerPengampu[$r->pengampu_id] = (int) $r->jml;
      }
      $finalisasiPerRombel = RaporFinalisasiRombel::whereIn('rombel_id', $pengampu->pluck('rombel_id')->unique()->all())
        ->where('semester_id', $semester->id)->pluck('rombel_id')->flip()->all();
      $this->muatAnggotaBanyak($pengampu, (int) $semester->id);
      foreach ($pengampu as $p) {
        // Ambang status & progres dihitung dari siswa AKTIF saja:
        // siswa nonaktif tidak tampil di kisi dan tidak dinilai
        // lagi, jadi tidak boleh ikut menahan status 'Lengkap'.
        // Blokir agama dihitung di luar siswa nonaktif supaya
        // siswa yang memenuhi keduanya tidak terkurang dua kali.
        $nonAktif = $this->siswaNonAktif($p);
        $blokir = array_diff_key($this->blokirAgama($p), $nonAktif);
        $total = max(0, ($siswaPerRombel[$p->rombel_id] ?? 0) - count($nonAktif));
        // Ambang status memakai siswa yang BERHAK atas mapel ini
        // (aktif dikurangi terblokir agama), menyamai Status
        // Nilai: cabang agama yang tampil sendiri di kelas
        // campuran tidak akan pernah mencapai jumlah seluruh
        // siswa aktif, jadi statusnya tidak pernah Lengkap/
        // Dikirim walau semua selnya terisi (sapuan 2026-12-11).
        $berhak = max(0, $total - count($blokir));
        $na = $naPerPengampu[$p->id] ?? [];
        $draf = (int) ($na['draf'] ?? 0);
        $final = (int) ($na['final'] ?? 0);
        $terisi = $draf + $final;
        $saTerisi = $saPerPengampu[$p->id] ?? 0;
        $jmlPenilaian = $penilaianPerPengampu[$p->id] ?? 0;
        $selDiharapkan = $jmlPenilaian * max(0, $total - count($blokir));
        $penilaianLengkap = $jmlPenilaian > 0 && ($selPerPengampu[$p->id] ?? 0) >= $selDiharapkan;
        $status = 'Belum diisi';
        $kelas = 'bg-label-secondary';
        if ($berhak > 0 && $final >= $berhak) {
          $status = isset($finalisasiPerRombel[$p->rombel_id]) ? 'FINAL' : 'Dikirim';
          $kelas = 'bg-success';
        } elseif ($berhak > 0 && $terisi >= $berhak && $saTerisi >= $berhak && $penilaianLengkap) {
          $status = 'Lengkap, belum final';
          $kelas = 'bg-label-primary';
        } elseif ($berhak > 0 && $terisi >= $berhak && $jmlPenilaian > 0 && !$penilaianLengkap) {
          $status = 'Masih ada penilaian kosong';
          $kelas = 'bg-label-warning';
        } elseif ($berhak > 0 && $terisi >= $berhak && $saTerisi < $berhak) {
          $status = 'Nilai rapor terbentuk, SA belum lengkap';
          $kelas = 'bg-label-warning';
        } elseif ($berhak > 0 && $terisi >= $berhak) {
          $status = 'Lengkap, belum final';
          $kelas = 'bg-label-primary';
        } elseif ($terisi > 0) {
          $status = 'Sedang diisi';
          $kelas = 'bg-label-warning';
        }
        // Persentase progres berbasis SEL (permintaan pemilik
        // 2026-12-03): berapa dari seluruh sel isian nilai
        // (penilaian sumatif + sumatif akhir, untuk siswa yang
        // tidak terblokir agama) yang sudah ada nilainya.
        $selTotal = ($jmlPenilaian + 1) * max(0, $total - count($blokir));
        $selTerisi = ($selPerPengampu[$p->id] ?? 0) + $saTerisi;
        $progres[$p->id] = [
          'total' => $total, 'terisi' => $terisi,
          'sel_total' => $selTotal, 'sel_terisi' => $selTerisi,
          'persen' => $selTotal > 0 ? min(100, (int) round($selTerisi / $selTotal * 100)) : 0,
          'status' => $status, 'kelas' => $kelas,
          'bisa_kirim' => $draf > 0,
          'bisa_batal' => $final > 0 && !isset($finalisasiPerRombel[$p->rombel_id]),
        ];
      }
    }

    // Pilihan di pintu masuk (perintah pemilik 2026-12-09):
    // modal pemilih saat tombol Isi Nilai ditekan — agama
    // umum berkelas campuran memilih agama yang akan diisi;
    // seni gabungan memilih cabangnya. Keduanya hanya data
    // penunjuk; baris tanpa pilihan berjalan seperti biasa.
    $pilihanAgama = [];
    $pilihanSeni = [];
    foreach ($pengampu as $p) {
      if ($a = $this->pilihanAgamaKelas($p, $pengampu)) {
        $pilihanAgama[$p->id] = $a;
      }
      if ($s = $this->pilihanSeniPengampu($p, $pengampu)) {
        $pilihanSeni[$p->id] = $s;
      }
    }

    // Baris cabang seni yang sudah terjangkau lewat baris
    // induknya tidak ditampilkan terpisah (perintah pemilik
    // 2026-12-09): daftar cukup memuat baris induknya, dan
    // progres baris induk meminjam progres cabang tujuannya
    // supaya keadaan seni kelas itu terbaca dari satu baris.
    $sembunyi = [];
    foreach ($pilihanSeni as $indukId => $s) {
      $cabangPengampuId = $s['langsung_pengampu_id'] ?? null;
      if ($cabangPengampuId) {
        if (isset($progres[$cabangPengampuId])) {
          $progres[$indukId] = $progres[$cabangPengampuId];
        }
        $sembunyi[] = $cabangPengampuId;
      }
    }
    if ($sembunyi) {
      $pengampu = $pengampu
        ->reject(fn ($p) => in_array($p->id, $sembunyi, true))
        ->values();
    }

    // Baris cabang agama yang terjangkau lewat modal pada
    // baris induknya juga tidak ditampilkan terpisah
    // (perintah pemilik 2026-12-09): berbeda dengan seni,
    // modal pilihan agama TETAP muncul setiap kali Isi Nilai
    // ditekan — kelas campuran memang mengharuskan guru
    // memilih agama yang akan diisi — tetapi daftar cukup
    // memuat baris induknya. Progres baris induk = gabungan
    // seluruh cabang agama milik guru itu di rombel tersebut.
    // Induk warisan yang masih memegang nilai akhir sendiri
    // tidak diganggu: baris-barisnya tampil seperti biasa.
    $sembunyiAgama = [];
    foreach ($pilihanAgama as $indukId => $a) {
      if (!empty($naPerPengampu[$indukId])) {
        continue;
      }
      $cabangIds = [];
      foreach ($a['pilihan'] ?? [] as $pil) {
        if (!empty($pil['pengampu_id'])) {
          $cabangIds[] = (int) $pil['pengampu_id'];
        }
      }
      if ($cabangIds === []) {
        continue;
      }
      $totalLayak = 0;
      $terisiGab = 0;
      $finalGab = 0;
      $selTotalGab = 0;
      $selTerisiGab = 0;
      foreach ($cabangIds as $cid) {
        $cp = $pengampu->firstWhere('id', $cid);
        if (!$cp) {
          continue;
        }
        $dilewatiCabang = $this->siswaNonAktif($cp) + $this->blokirAgama($cp);
        $totalLayak += max(0, ($siswaPerRombel[$cp->rombel_id] ?? 0) - count($dilewatiCabang));
        $naC = $naPerPengampu[$cid] ?? [];
        $terisiGab += (int) ($naC['draf'] ?? 0) + (int) ($naC['final'] ?? 0);
        $finalGab += (int) ($naC['final'] ?? 0);
        $selTotalGab += $progres[$cid]['sel_total'] ?? 0;
        $selTerisiGab += $progres[$cid]['sel_terisi'] ?? 0;
        $sembunyiAgama[] = $cid;
      }
      if ($totalLayak > 0 || $selTotalGab > 0) {
        $indukPengampu = $pengampu->firstWhere('id', $indukId);
        if ($totalLayak > 0 && $finalGab >= $totalLayak) {
          $statusGab = isset($finalisasiPerRombel[$indukPengampu?->rombel_id]) ? 'FINAL' : 'Dikirim';
          $kelasGab = 'bg-success';
        } elseif ($totalLayak > 0 && $terisiGab >= $totalLayak && $selTerisiGab >= $selTotalGab) {
          $statusGab = 'Lengkap, belum final';
          $kelasGab = 'bg-label-primary';
        } elseif ($terisiGab > 0 || $selTerisiGab > 0) {
          $statusGab = 'Sedang diisi';
          $kelasGab = 'bg-label-warning';
        } else {
          $statusGab = 'Belum diisi';
          $kelasGab = 'bg-label-secondary';
        }
        $progres[$indukId] = [
          'total' => $totalLayak, 'terisi' => $terisiGab,
          'sel_total' => $selTotalGab, 'sel_terisi' => $selTerisiGab,
          'persen' => $selTotalGab > 0 ? min(100, (int) round($selTerisiGab / $selTotalGab * 100)) : 0,
          'status' => $statusGab, 'kelas' => $kelasGab,
        ];
      }
    }
    if ($sembunyiAgama) {
      $pengampu = $pengampu
        ->reject(fn ($p) => in_array($p->id, $sembunyiAgama, true))
        ->values();
    }

    return view('content.rapor.nilai-index', compact('semester', 'pengampu', 'progres', 'pilihanAgama', 'pilihanSeni'));
  }

  /** Konteks bersama semua halaman nilai satu pengampu. */
  private function konteksKisi(Pengampu $pengampu): array
  {
    $semester = $pengampu->semester;
    $semesterKe = $this->semesterKe($semester);
    $fase = $this->faseDariTingkat((int) ($pengampu->rombel?->tingkat ?? 1));
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;

    $tingkat = (int) ($pengampu->rombel?->tingkat ?? 1);
    $tps = RaporTp::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('fase', $fase)
      ->where('semester_ke', $semesterKe)
      // TP per tingkat: ambil TP tingkat rombel ini; TP lama tanpa
      // tingkat tetap berlaku untuk semua tingkat dalam fase.
      ->where(fn ($q) => $q->where('tingkat', $tingkat)->orWhereNull('tingkat'))
      ->orderBy('urutan')->orderBy('id')
      ->get();

    $targets = RaporTargetCapaian::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('tingkat', $tingkat)
      ->where('semester_ke', $semesterKe)
      ->orderBy('urutan')->orderBy('id')
      ->get();

    $penilaians = RaporPenilaian::with('target')
      ->where('pengampu_id', $pengampu->id)
      ->orderBy('urutan')->orderBy('id')
      ->get();

    $anggota = RombelAnggota::with(['siswa', 'siswa.registrasiTerbaru'])
      ->where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();

    // nilai[anggotaId]: 'F'[tpId] formatif, 'P'[penilaianId] sumatif
    // per penilaian, 'LEG'[targetId] sumatif per target model lama,
    // 'S0' sumatif umum lama, 'SA' sumatif akhir.
    $nilai = [];
    foreach (RaporNilai::where('pengampu_id', $pengampu->id)->get() as $n) {
      if ($n->jenis === 'formatif') {
        $nilai[$n->anggota_rombel_id]['F'][$n->tp_id] = $n->nilai;
      } elseif ($n->jenis === 'sumatif') {
        if ($n->penilaian_id) {
          $nilai[$n->anggota_rombel_id]['P'][$n->penilaian_id] = $n->nilai;
        } elseif ($n->target_id) {
          $nilai[$n->anggota_rombel_id]['LEG'][$n->target_id] = $n->nilai;
        } else {
          $nilai[$n->anggota_rombel_id]['S0'] = $n->nilai;
        }
      } else {
        $nilai[$n->anggota_rombel_id]['SA'] = $n->nilai;
      }
    }

    $bobotRow = RaporPengaturanPengampu::where('pengampu_id', $pengampu->id)->first();
    $bobotSet = [
      'sumatif' => (float) ($bobotRow?->bobot_sumatif ?? 1),
      'sumatif_akhir' => (float) ($bobotRow?->bobot_sumatif_akhir ?? 1),
    ];

    $akhir = [];
    foreach (RaporNilaiAkhir::where('mapel_master_id', $mapelMasterId)
      ->whereIn('anggota_rombel_id', $anggota->pluck('id'))->get() as $na) {
      $akhir[$na->anggota_rombel_id] = $na;
    }

    return [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet];
  }

  /**
   * Komponen nilai satu siswa: rerata sumatif TERTIMBANG bobot
   * penilaian (komponen lama berbobot 1), sumatif akhir, dan
   * pratinjau nilai rapor (gabungan rata keduanya).
   */
  private function komponenSiswa(array $n, $penilaians, float $bobotSumatif = 1, float $bobotSumatifAkhir = 1): array
  {
    $jumlah = 0.0;
    $bobotTotal = 0.0;
    $bobotMap = $penilaians->pluck('bobot', 'id');
    foreach (($n['P'] ?? []) as $penilaianId => $v) {
      $b = (float) ($bobotMap[$penilaianId] ?? 1);
      if ($b <= 0) {
        $b = 1;
      }
      $jumlah += (float) $v * $b;
      $bobotTotal += $b;
    }
    foreach (($n['LEG'] ?? []) as $v) {
      $jumlah += (float) $v;
      $bobotTotal += 1;
    }
    if (isset($n['S0'])) {
      $jumlah += (float) $n['S0'];
      $bobotTotal += 1;
    }
    $sumatif = $bobotTotal > 0 ? $jumlah / $bobotTotal : null;
    $sa = isset($n['SA']) ? (float) $n['SA'] : null;
    if ($sumatif !== null && $sa !== null) {
      $totalBobot = max(0.01, $bobotSumatif + $bobotSumatifAkhir);
      $na = ($bobotSumatif * $sumatif + $bobotSumatifAkhir * $sa) / $totalBobot;
    } elseif ($sumatif !== null) {
      $na = $sumatif;
    } else {
      $na = $sa;
    }

    return ['sumatif' => $sumatif, 'sa' => $sa, 'na' => $na];
  }

  private function idFinal($mapelMasterId): array
  {
    return RaporNilaiAkhir::where('mapel_master_id', $mapelMasterId)
      ->where('status', 'final')
      ->pluck('anggota_rombel_id')->all();
  }

  private function anggotaMap(Pengampu $pengampu)
  {
    return RombelAnggota::where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)
      ->pluck('siswa_id', 'id');
  }

  /** @var array<int, array<int, string>> cache siswa nonaktif per pengampu */
  private array $nonAktifCache = [];

  /** @var array<string, \Illuminate\Support\Collection> cache anggota per rombel+semester */
  private array $anggotaRombelCache = [];

  /**
   * Anggota satu rombel+semester (dengan siswa & registrasi
   * terbaru), dimuat sekali lalu dipakai bersama oleh
   * siswaNonAktif, blokirAgama, dan pilihanAgamaKelas —
   * sebelumnya ketiganya query rombel_anggota sendiri-sendiri
   * per pengampu (optimasi 2026-12-12, hasil sama persis).
   */
  private function anggotaRombel(Pengampu $pengampu)
  {
    $kunci = $pengampu->rombel_id . '|' . $pengampu->semester_id;
    if (!isset($this->anggotaRombelCache[$kunci])) {
      $this->anggotaRombelCache[$kunci] = RombelAnggota::with('siswa.registrasiTerbaru')
        ->where('rombel_id', $pengampu->rombel_id)
        ->where('semester_id', $pengampu->semester_id)
        ->get();
    }

    return $this->anggotaRombelCache[$kunci];
  }

  /** Muat anggota banyak rombel sekaligus (daftar pengampu). */
  private function muatAnggotaBanyak($pengampu, int $semesterId): void
  {
    $rombelIds = $pengampu->pluck('rombel_id')->unique()->all();
    if ($rombelIds === []) {
      return;
    }
    $semua = RombelAnggota::with('siswa.registrasiTerbaru')
      ->whereIn('rombel_id', $rombelIds)
      ->where('semester_id', $semesterId)
      ->get()
      ->groupBy('rombel_id');
    foreach ($rombelIds as $rombelId) {
      $this->anggotaRombelCache[$rombelId . '|' . $semesterId] =
        $semua->get($rombelId) ?? collect();
    }
  }

  /**
   * Siswa yang sudah TIDAK AKTIF di rombel ini: registrasi
   * terakhirnya bukan 'aktif' (keluar/pindah/lulus di tengah
   * semester). Baris keanggotaannya masih ada, tetapi ia bukan
   * lagi anggota kelas berjalan — disembunyikan dari halaman
   * input nilai dan dilewati penjaga Kirim serta Hitung, sama
   * seperti siswa terblokir agama dilewati pada jalurnya. Nilai
   * yang sudah terlanjur tersimpan TIDAK dihapus dan tetap
   * tercetak di rapor/leger. Siswa tanpa baris registrasi sama
   * sekali dianggap aktif: data registrasi yang belum lengkap
   * bukan alasan menyembunyikan siswa dari gurunya.
   * Mengembalikan [anggotaId => status].
   */
  private function siswaNonAktif(Pengampu $pengampu): array
  {
    if (isset($this->nonAktifCache[$pengampu->id])) {
      return $this->nonAktifCache[$pengampu->id];
    }
    $hasil = [];
    $anggota = $this->anggotaRombel($pengampu);
    foreach ($anggota as $a) {
      $status = $a->siswa?->registrasiTerbaru?->status;
      if ($status !== null && $status !== 'aktif') {
        $hasil[$a->id] = (string) $status;
      }
    }

    return $this->nonAktifCache[$pengampu->id] = $hasil;
  }

  /** Buang siswa nonaktif dari daftar anggota untuk tampilan kisi. */
  private function saringAnggotaAktif($anggota, Pengampu $pengampu)
  {
    $nonAktif = $this->siswaNonAktif($pengampu);
    if ($nonAktif === []) {
      return $anggota;
    }

    return $anggota->reject(fn ($a) => isset($nonAktif[$a->id]))->values();
  }

  // ── Penjaga agama (mapel grup induk AGAMA) ───────────────────
  // Mapel varian agama (Islam/Kristen/Katolik/dst.) hanya boleh
  // terisi untuk siswa beragama yang sama. Siswa yang agamanya
  // tidak dikenal TIDAK diblokir — data agama yang belum lengkap
  // bukan alasan mengunci nilai siapa pun.

  /** @var array<int, array<int, string>> cache blokir per pengampu */
  private array $blokirAgamaCache = [];

  /** Normalisasi nama agama: ejaan lama diseragamkan. */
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

  /**
   * Varian agama satu master (grup induk AGAMA), ternormalisasi;
   * null bila master bukan varian agama atau variannya tidak
   * dapat dikenali (penjaga tidak berlaku).
   */
  private function varianAgamaMaster($master): ?string
  {
    if ($master === null || ($master->grup_induk ?? null) !== 'AGAMA') {
      return null;
    }
    $varian = $this->normAgama($master->nama_sub_mapel ?? null);
    if ($varian !== null) {
      return $varian;
    }
    // Cadangan: tebak dari kode master (mis. AGM-KRISTEN).
    $kode = strtolower((string) ($master->kode ?? ''));
    foreach (['islam', 'kristen', 'katolik', 'katholik', 'hindu', 'buddha', 'budha', 'khonghucu', 'konghucu'] as $kata) {
      if (str_contains($kode, $kata)) {
        return $this->normAgama($kata);
      }
    }

    return null;
  }

  /**
   * Master ini induk agama (gabungan) yang tidak mewakili
   * satu agama: grup AGAMA, variannya kosong, dan tertanda
   * gabungan (atau berjangkar kode PABP).
   */
  private function indukAgamaMaster($master): bool
  {
    return $master && $master->indukAgama()
      && $this->varianAgamaMaster($master) === null;
  }

  /**
   * Pesan penolakan bila pengampu ini mapel induk payung
   * (keputusan pemilik 2026-12-09: induk MURNI payung, tidak
   * diisi nilai — nilai agama tinggal di mapel khusus masing-
   * masing siswa). Null bila pengampunya bukan induk payung.
   */
  private function galatIndukPayung(Pengampu $pengampu): ?string
  {
    $master = $pengampu->mapping?->masterMapel;
    if ($this->indukAgamaMaster($master)) {
      return 'mapel ini adalah mapel induk (payung) sehingga tidak diisi nilai. Nilai agama diisi pada mapel agama khusus masing-masing siswa — kembali ke daftar Input Nilai Rapor, lalu tekan Isi Nilai pada mapel induk ini untuk memilih agama yang akan diisi.';
    }
    if ($master && $master->indukSeni()) {
      return 'mapel ini adalah mapel induk (payung) sehingga tidak diisi nilai. Nilai seni diisi pada mapel cabang seni yang diajarkan di kelas ini — kembali ke daftar Input Nilai Rapor, lalu tekan Isi Nilai pada mapel induk ini untuk memilih cabang yang akan diisi.';
    }

    return null;
  }

  private function tolakBilaIndukPayung(Pengampu $pengampu, string $aksi): ?\Illuminate\Http\RedirectResponse
  {
    $galat = $this->galatIndukPayung($pengampu);
    if ($galat === null) {
      return null;
    }

    return back()->with('error', "Tidak bisa {$aksi}: {$galat}");
  }

  /**
   * Satu pilihan cabang pada modal pintu masuk: jalan menuju
   * pengampu cabang untuk guru ini — URL bila pengampunya
   * sudah ada, master_id untuk dibuatkan otomatis bila belum,
   * atau catatan bila jalannya tertutup (diampu guru lain).
   */
  private function pilihanCabangPengampu(Pengampu $sumber, MapelMaster $cabang, $pengampuSaya, ?int $jumlah = null, ?string $label = null): array
  {
    $label ??= trim($cabang->nama . ' ' . ($cabang->nama_sub_mapel ?? ''));
    $milikSaya = $pengampuSaya->first(fn ($x) => (int) $x->rombel_id === (int) $sumber->rombel_id
      && (int) ($x->mapping?->mapel_master_id) === (int) $cabang->id);
    if ($milikSaya) {
      return [
        'cabang_id' => (int) $cabang->id,
        'pengampu_id' => (int) $milikSaya->id,
        'label' => $label,
        'jumlah' => $jumlah,
        'url' => route('rapor.nilai.grid', $milikSaya->id),
        'master_id' => null,
        'catatan' => null,
      ];
    }
    $diampuLain = Pengampu::where('rombel_id', $sumber->rombel_id)
      ->where('semester_id', $sumber->semester_id)
      ->whereHas('mapping', fn ($q) => $q->where('mapel_master_id', $cabang->id))
      ->exists();

    return [
      'cabang_id' => (int) $cabang->id,
      'pengampu_id' => null,
      'label' => $label,
      'jumlah' => $jumlah,
      'url' => null,
      'master_id' => $diampuLain ? null : (int) $cabang->id,
      'catatan' => $diampuLain ? 'Sudah diampu guru lain di kelas ini' : null,
    ];
  }

  /**
   * Arahkan ke pengampu cabang milik guru yang sama: pakai
   * yang sudah ada, atau buatkan dari mapping yang berlaku
   * untuk tingkat kelas pengampu sumber. Dipakai pintu masuk
   * agama dan seni (keduanya payung sejak 2026-12-09).
   */
  private function arahkanKePengampuCabang(Pengampu $sumber, MapelMaster $target, string $sebutan)
  {
    $rombel = $sumber->rombel;
    $jenjang = (string) ($rombel?->sekolah?->jenjang ?? $sumber->sekolah?->jenjang ?? '');
    $mapping = MapelMapping::berlakuUntuk(
      (int) $sumber->sekolah_id,
      $jenjang,
      (int) ($rombel?->tingkat ?? 0),
      (int) $sumber->semester_id,
      $rombel?->kurikulum_id
    )->where('mapel_master_id', $target->id)->first();
    if (!$mapping) {
      return response()->json(['message' => 'Mapping untuk ' . lcfirst($sebutan) . ' belum tersedia di tingkat kelas tersebut. Minta operator sekolah menambahkannya lewat Mapping Mapel.'], 422);
    }

    $sudah = Pengampu::where('rombel_id', $sumber->rombel_id)
      ->where('semester_id', $sumber->semester_id)
      ->where('mapel_mapping_id', $mapping->id)
      ->first();
    if ($sudah && (int) $sudah->ptk_id !== (int) $sumber->ptk_id) {
      return response()->json(['message' => $sebutan . ' di kelas tersebut sudah diampu oleh guru lain.'], 422);
    }

    $tujuan = $sudah ?: Pengampu::create([
      'sekolah_id' => $sumber->sekolah_id,
      'semester_id' => $sumber->semester_id,
      'rombel_id' => $sumber->rombel_id,
      'mapel_mapping_id' => $mapping->id,
      'ptk_id' => $sumber->ptk_id,
    ]);

    return response()->json(['url' => route('rapor.nilai.grid', $tujuan->id)]);
  }

  /**
   * Pilihan agama di pintu masuk untuk pengampu agama UMUM
   * (perintah pemilik 2026-12-09): null bila mapelnya bukan
   * agama umum atau kelasnya tidak campuran. Isi: agama-agama
   * yang benar-benar ada di kelas (dengan jumlah siswa) dan
   * jalan masuknya — URL pengampu khusus milik guru ini bila
   * sudah ada, master_id untuk dibuatkan otomatis bila belum,
   * atau catatan bila jalannya tertutup.
   */
  private function pilihanAgamaKelas(Pengampu $pengampu, $pengampuSaya): ?array
  {
    $master = $pengampu->mapping?->masterMapel;
    if (!$this->indukAgamaMaster($master)) {
      return null;
    }

    $hitung = [];
    $anggota = $this->anggotaRombel($pengampu);
    foreach ($anggota as $a) {
      $agama = $this->normAgama($a->siswa?->agama);
      if ($agama !== null) {
        $hitung[$agama] = ($hitung[$agama] ?? 0) + 1;
      }
    }
    if (count($hitung) < 1) {
      return null;
    }
    arsort($hitung);

    $masterVarian = [];
    foreach (MapelMaster::where('is_aktif', true)
      ->where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $pengampu->sekolah_id))
      ->where(fn ($q) => $q->where('induk_id', $master->id)
        ->orWhere(fn ($q2) => $q2->whereNull('induk_id')->where('grup_induk', 'AGAMA')))
      ->get() as $m) {
      if ($m->is_gabungan) {
        continue;
      }
      $v = $this->varianAgamaMaster($m);
      if ($v !== null && !isset($masterVarian[$v])) {
        $masterVarian[$v] = $m;
      }
    }

    $pilihan = [];
    foreach ($hitung as $agama => $jumlah) {
      $m = $masterVarian[$agama] ?? null;
      if (!$m) {
        $pilihan[] = [
          'label' => 'Pendidikan Agama ' . ucfirst($agama),
          'jumlah' => $jumlah,
          'url' => null,
          'master_id' => null,
          'catatan' => 'Master mapel agama ini belum ada',
        ];
        continue;
      }
      $label = trim($m->nama . ' ' . ($m->nama_sub_mapel ?: ucfirst($agama)));
      $pilihan[] = $this->pilihanCabangPengampu($pengampu, $m, $pengampuSaya, $jumlah, $label);
    }

    $namaKelas = $pengampu->rombel?->nama_rombel ?? '-';
    $konteks = count($hitung) === 1
      ? 'Seluruh siswa Kelas ' . $namaKelas . ' yang terdata beragama ' . ucfirst(array_key_first($hitung))
        . '. Nilai agamanya diisi pada mapel khusus di bawah ini.'
      : 'Kelas ' . $namaKelas . ' berisi siswa dari ' . count($hitung)
        . ' agama. Pilih agama yang akan Anda isi nilainya.';

    return [
      'konteks' => $konteks,
      'pilihan' => $pilihan,
    ];
  }

  /**
   * Pilihan cabang seni di pintu masuk untuk pengampu master
   * gabungan Seni (perintah pemilik 2026-12-09, memindahkan
   * kartu pemilih dari halaman sumatif ke daftar pengampu):
   * null bila bukan master gabungan atau cabangnya kosong.
   */
  private function pilihanSeniPengampu(Pengampu $pengampu, $pengampuSaya): ?array
  {
    $master = $pengampu->mapping?->masterMapel;
    if (!$master || !$master->indukSeni()) {
      return null;
    }
    $cabang = $master->daftarCabang((int) $pengampu->sekolah_id);
    if ($cabang->isEmpty()) {
      return null;
    }

    $pilihan = $cabang
      ->map(fn ($c) => $this->pilihanCabangPengampu($pengampu, $c, $pengampuSaya))
      ->values()->all();

    // Cabang terpilih (perintah pemilik 2026-12-09): sesudah
    // guru memilih pertama kali, tombol Isi Nilai pada baris
    // induk langsung menuju pengampu cabang itu dan modal
    // tidak muncul lagi; mengganti lewat tombol Ganti. Baris
    // induk warisan yang masih memegang nilai akhir sendiri
    // tidak dialihkan — halaman nilainya tetap tujuannya.
    $terpilih = $pengampu->cabang_terpilih_id ? (int) $pengampu->cabang_terpilih_id : null;
    $langsung = null;
    $langsungPengampuId = null;
    if ($terpilih && !RaporNilaiAkhir::where('pengampu_id', $pengampu->id)->exists()) {
      foreach ($pilihan as $i => $pil) {
        if (($pil['cabang_id'] ?? null) === $terpilih) {
          $pilihan[$i]['terpilih'] = true;
          $langsung = $pil['url'] ?? null;
          $langsungPengampuId = $pil['pengampu_id'] ?? null;
        }
      }
    }

    return [
      'konteks' => 'Cabang seni apa yang diajarkan di kelas '
        . ($pengampu->rombel?->nama_rombel ?? '-') . '? Nilai diisi pada mapel cabang tersebut.',
      'pilihan' => $pilihan,
      'terpilih' => $terpilih,
      'langsung' => $langsung,
      'langsung_pengampu_id' => $langsungPengampuId,
    ];
  }

  /**
   * Peta anggota yang DIBLOKIR untuk pengampu ini:
   * [anggota_id => label agama siswa]. Kosong bila mapelnya
   * bukan varian agama. Dipakai view kisi (sel dinonaktifkan),
   * upsertSel (simpan ditolak), dan hitungSemua (dilewati).
   */
  private function blokirAgama(Pengampu $pengampu): array
  {
    if (isset($this->blokirAgamaCache[$pengampu->id])) {
      return $this->blokirAgamaCache[$pengampu->id];
    }
    $hasil = [];
    $varian = $this->varianAgamaMaster($pengampu->mapping?->masterMapel);
    if ($varian !== null) {
      $anggota = $this->anggotaRombel($pengampu);
      foreach ($anggota as $a) {
        $agamaSiswa = $this->normAgama($a->siswa?->agama ?? null);
        if ($agamaSiswa !== null && $agamaSiswa !== $varian) {
          $hasil[$a->id] = (string) ($a->siswa?->agama ?? '');
        }
      }
    }

    return $this->blokirAgamaCache[$pengampu->id] = $hasil;
  }

  /** Simpan/hapus satu sel nilai; sel siswa FINAL dilewati. */
  private function upsertSel(
    Pengampu $pengampu, $anggotaMap, array $finalIds, int $anggotaId,
    string $jenis, ?int $tpId, ?int $targetId, ?int $penilaianId,
    $mentah, int &$tersimpan, int &$terkunci, int &$terblokir
  ): void {
    if (!isset($anggotaMap[$anggotaId])) {
      return;
    }
    if (in_array($anggotaId, $finalIds, true)) {
      $terkunci++;
      return;
    }
    if (isset($this->blokirAgama($pengampu)[$anggotaId])) {
      $terblokir++;
      return;
    }
    $kunci = [
      'pengampu_id' => $pengampu->id,
      'anggota_rombel_id' => $anggotaId,
      'jenis' => $jenis,
      'tp_id' => $tpId,
      'target_id' => $targetId,
      'penilaian_id' => $penilaianId,
      'penilaian_ke' => 1,
    ];
    if ($mentah === null || $mentah === '') {
      RaporNilai::where($kunci)->delete();
      return;
    }
    RaporNilai::updateOrCreate($kunci, [
      'sekolah_id' => $pengampu->sekolah_id,
      'semester_id' => $pengampu->semester_id,
      'siswa_id' => $anggotaMap[$anggotaId],
      'nilai' => max(0, min(100, (float) $mentah)),
    ]);
    $tersimpan++;
  }

  /**
   * Peta tanda capaian manual satu pengampu:
   * [anggota_rombel_id][penilaian_id] => tingkat manual guru
   * ('peningkatan'|'cukup'|'baik'|'sangat_baik'|'istimewa').
   * Hanya sel yang diubah guru dari bawaan skala yang tercatat;
   * sel tanpa entri berarti mengikuti hitungan otomatis.
   */
  private function petaTanda(Pengampu $pengampu): array
  {
    $peta = [];
    foreach (RaporTandaCapaian::where('pengampu_id', $pengampu->id)->get() as $t) {
      // Nilai di luar 5 tingkat (mis. 'tercapai' dari rancangan
      // 2 pilihan sehari sebelumnya) diabaikan — sel itu
      // diperlakukan mengikuti otomatis.
      if (!isset(self::PERINGKAT_TINGKAT[$t->tanda])) {
        continue;
      }
      $peta[$t->anggota_rombel_id][$t->penilaian_id] = $t->tanda;
    }

    return $peta;
  }

  // ── SIMPAN MASSAL KISI (Optimalisasi A, 2026-12-02) ─────────
  // Jalur lama menyimpan tiap sel dengan updateOrCreate (2 query
  // per sel) lalu menghitung ulang sekelas. Jalur massal ini:
  // memuat nilai tersimpan sekali, melewati sel yang TIDAK
  // berubah, menghapus/menyisipkan dalam query massal, dan
  // mengembalikan daftar siswa yang berubah agar hitung ulang
  // hanya menyentuh mereka. Penjagaannya sama persis dengan
  // upsertSel (anggota sah, FINAL dilewati, agama diblokir);
  // upsertSel sendiri tetap dipakai jalur impor.

  /** Peta nilai tersimpan satu pengampu: kunci sel => baris. */
  private function petaNilaiTersimpan(Pengampu $pengampu): array
  {
    $peta = [];
    foreach (RaporNilai::where('pengampu_id', $pengampu->id)->get() as $n) {
      $kunci = implode('|', [$n->jenis, $n->anggota_rombel_id, $n->tp_id ?? 0, $n->target_id ?? 0, $n->penilaian_id ?? 0]);
      $peta[$kunci] = $n;
    }

    return $peta;
  }

  /** Keranjang kosong untuk satu putaran simpan massal. */
  private function keranjangBaru(Pengampu $pengampu): array
  {
    return [
      'peta' => $this->petaNilaiTersimpan($pengampu),
      'sisip' => [], 'ubah' => [], 'hapus' => [], 'berubah' => [],
    ];
  }

  /** Catat satu sel ke keranjang (tanpa query — lihat catatan di atas). */
  private function catatSelMassal(
    array &$keranjang, Pengampu $pengampu, $anggotaMap, array $finalIds, int $anggotaId,
    string $jenis, ?int $tpId, ?int $targetId, ?int $penilaianId,
    $mentah, int &$tersimpan, int &$terkunci, int &$terblokir
  ): void {
    if (!isset($anggotaMap[$anggotaId])) {
      return;
    }
    if (in_array($anggotaId, $finalIds, true)) {
      $terkunci++;
      return;
    }
    if (isset($this->blokirAgama($pengampu)[$anggotaId])) {
      $terblokir++;
      return;
    }
    $kunciSel = implode('|', [$jenis, $anggotaId, $tpId ?? 0, $targetId ?? 0, $penilaianId ?? 0]);
    $lama = $keranjang['peta'][$kunciSel] ?? null;
    if ($mentah === null || $mentah === '') {
      if ($lama && $lama->id !== null) {
        $keranjang['hapus'][] = $lama->id;
        $keranjang['berubah'][$anggotaId] = true;
        unset($keranjang['peta'][$kunciSel]);
      }
      return;
    }
    $nilaiBaru = max(0, min(100, (float) $mentah));
    if ($lama && (float) $lama->nilai === $nilaiBaru) {
      return; // tidak berubah — tidak ditulis ulang
    }
    if ($lama && $lama->id !== null) {
      $keranjang['ubah'][] = ['id' => $lama->id, 'nilai' => $nilaiBaru];
    } else {
      $keranjang['sisip'][] = [
        'sekolah_id' => $pengampu->sekolah_id,
        'semester_id' => $pengampu->semester_id,
        'pengampu_id' => $pengampu->id,
        'anggota_rombel_id' => $anggotaId,
        'siswa_id' => $anggotaMap[$anggotaId],
        'tp_id' => $tpId,
        'target_id' => $targetId,
        'penilaian_id' => $penilaianId,
        'jenis' => $jenis,
        'penilaian_ke' => 1,
        'nilai' => $nilaiBaru,
        'created_at' => now(),
        'updated_at' => now(),
      ];
      // Cerminkan ke peta: sel yang sama tidak tersisip dua kali.
      $keranjang['peta'][$kunciSel] = (object) ['id' => null, 'nilai' => $nilaiBaru];
    }
    $keranjang['berubah'][$anggotaId] = true;
    $tersimpan++;
  }

  /** Jalankan keranjang: hapus massal, sisip per potongan, ubah seperlunya. */
  private function eksekusiMassal(array $keranjang): void
  {
    if ($keranjang['hapus'] !== []) {
      RaporNilai::whereIn('id', $keranjang['hapus'])->delete();
    }
    foreach (array_chunk($keranjang['sisip'], 200) as $potongan) {
      RaporNilai::insert($potongan);
    }
    foreach ($keranjang['ubah'] as $u) {
      RaporNilai::where('id', $u['id'])->update(['nilai' => $u['nilai']]);
    }
  }

  // ── KONVERSI NILAI (interpolasi linier, 2026-12-03) ─────────
  // Menyesuaikan sebaran nilai satu kolom (satu penilaian atau
  // Sumatif Akhir) secara adil: rentang nilai saat ini dipetakan
  // linier ke rentang baru — urutan dan jarak relatif siswa
  // dipertahankan, hanya skalanya yang digeser/diregangkan.

  /** Nilai satu kolom konversi: [anggota_id => nilai]. */
  private function nilaiKolomKonversi(Pengampu $pengampu, string $target): array
  {
    $q = RaporNilai::where('pengampu_id', $pengampu->id);
    if ($target === 'sa') {
      $q->where('jenis', 'sumatif_akhir');
    } else {
      $q->where('jenis', 'sumatif')->where('penilaian_id', (int) $target);
    }
    $hasil = [];
    foreach ($q->get() as $n) {
      $hasil[$n->anggota_rombel_id] = (float) $n->nilai;
    }

    return $hasil;
  }

  /** Target konversi sah: 'sa' atau id penilaian milik pengampu ini. */
  private function targetKonversiSah(Pengampu $pengampu, string $target): bool
  {
    if ($target === 'sa') {
      return true;
    }
    if (!ctype_digit($target)) {
      return false;
    }

    return RaporPenilaian::where('pengampu_id', $pengampu->id)->where('id', (int) $target)->exists();
  }

  /** Rumus interpolasi linier satu nilai (dijepit 0–100). */
  private function nilaiKonversi(float $lama, float $bawahLama, float $atasLama, float $bawahBaru, float $atasBaru): float
  {
    if ($atasLama <= $bawahLama) {
      // Semua nilai sama — petakan ke tengah rentang baru.
      return round(($bawahBaru + $atasBaru) / 2, 2);
    }
    $baru = $bawahBaru + ($lama - $bawahLama) * ($atasBaru - $bawahBaru) / ($atasLama - $bawahLama);

    return max(0, min(100, round($baru, 2)));
  }

  /** Parameter konversi dari request. */
  private function parameterKonversi(Request $request): array
  {
    return [
      'target' => (string) $request->input('target', ''),
      'bawah_lama' => (float) $request->input('bawah_lama', 0),
      'atas_lama' => (float) $request->input('atas_lama', 0),
      'bawah_baru' => (float) $request->input('bawah_baru', 0),
      'atas_baru' => (float) $request->input('atas_baru', 0),
    ];
  }

  /** Pesan galat parameter konversi, atau null bila sah. */
  private function validasiKonversi(Pengampu $pengampu, array $par): ?string
  {
    if (!$this->targetKonversiSah($pengampu, $par['target'])) {
      return 'Kolom nilai yang dipilih tidak dikenal.';
    }
    foreach (['bawah_lama', 'atas_lama', 'bawah_baru', 'atas_baru'] as $k) {
      if ($par[$k] < 0 || $par[$k] > 100) {
        return 'Semua batas harus berada di antara 0 dan 100.';
      }
    }
    if ($par['atas_lama'] < $par['bawah_lama']) {
      return 'Nilai atas saat ini tidak boleh lebih kecil dari nilai bawah saat ini.';
    }
    if ($par['atas_baru'] < $par['bawah_baru']) {
      return 'Batas atas baru tidak boleh lebih kecil dari batas bawah baru.';
    }

    return null;
  }

  /** Data awal modal konversi: jumlah + nilai terendah/tertinggi kolom terpilih. */
  public function konversiData(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $target = (string) $request->input('target', '');
    if (!$this->targetKonversiSah($pengampu, $target)) {
      return response()->json(['ok' => false, 'pesan' => 'Kolom nilai tidak dikenal.'], 422);
    }
    $nilai = $this->nilaiKolomKonversi($pengampu, $target);
    if ($nilai === []) {
      return response()->json(['ok' => true, 'jumlah' => 0, 'min' => null, 'max' => null]);
    }

    return response()->json([
      'ok' => true, 'jumlah' => count($nilai),
      'min' => min($nilai), 'max' => max($nilai),
    ]);
  }

  /** Pratinjau konversi: nilai baru per siswa + nilai rapor sesudahnya. Tanpa menyimpan. */
  public function konversiPratinjau(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $par = $this->parameterKonversi($request);
    $galat = $this->validasiKonversi($pengampu, $par);
    if ($galat !== null) {
      return response()->json(['ok' => false, 'pesan' => $galat], 422);
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $finalIds = $this->idFinal($mapelMasterId);
    $blokir = $this->blokirAgama($pengampu);
    $kolom = $this->nilaiKolomKonversi($pengampu, $par['target']);

    $baris = [];
    foreach ($anggota as $a) {
      if (!isset($kolom[$a->id])) {
        continue;
      }
      $lama = $kolom[$a->id];
      $dilewati = in_array($a->id, $finalIds, true) ? 'Sudah dikirim'
        : (isset($blokir[$a->id]) ? 'Agama berbeda' : null);
      $baru = $dilewati !== null ? $lama
        : $this->nilaiKonversi($lama, $par['bawah_lama'], $par['atas_lama'], $par['bawah_baru'], $par['atas_baru']);
      $petaBaru = $nilai[$a->id] ?? [];
      if ($dilewati === null) {
        if ($par['target'] === 'sa') {
          $petaBaru['SA'] = $baru;
        } else {
          $petaBaru['P'][(int) $par['target']] = $baru;
        }
      }
      $kompBaru = $this->komponenSiswa($petaBaru, $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
      $baris[] = [
        'nama' => $a->siswa?->nama_siswa ?? '-',
        'lama' => $lama,
        'baru' => $baru,
        'na_lama' => isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null ? (float) $akhir[$a->id]->nilai_akhir : null,
        'na_baru' => $kompBaru['na'] !== null ? (float) round($kompBaru['na']) : null,
        'dilewati' => $dilewati,
      ];
    }

    return response()->json(['ok' => true, 'baris' => $baris]);
  }

  /** Terapkan konversi: hitung ulang dari parameter (bukan dari pratinjau) lalu simpan massal. */
  public function konversiTerapkan(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'mengonversi nilai')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'mengonversi nilai')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaStrukturTerkunci($pengampu, 'mengonversi nilai')) {
      return $tolak;
    }
    $par = $this->parameterKonversi($request);
    $galat = $this->validasiKonversi($pengampu, $par);
    if ($galat !== null) {
      return $this->jawabAjax($request, false, 'Konversi dibatalkan: ' . $galat);
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);
    $kolom = $this->nilaiKolomKonversi($pengampu, $par['target']);
    $penilaian = $par['target'] === 'sa' ? null
      : RaporPenilaian::where('pengampu_id', $pengampu->id)->find((int) $par['target']);

    $tersimpan = 0;
    $terkunci = 0;
    $terblokir = 0;
    $berubah = [];
    DB::transaction(function () use ($pengampu, $finalIds, $kolom, $par, $penilaian, &$tersimpan, &$terkunci, &$terblokir, &$berubah) {
      $anggotaMap = $this->anggotaMap($pengampu);
      $keranjang = $this->keranjangBaru($pengampu);
      foreach ($kolom as $anggotaId => $lama) {
        $baru = $this->nilaiKonversi($lama, $par['bawah_lama'], $par['atas_lama'], $par['bawah_baru'], $par['atas_baru']);
        if ($par['target'] === 'sa') {
          $this->catatSelMassal($keranjang, $pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif_akhir', null, null, null, $baru, $tersimpan, $terkunci, $terblokir);
        } else {
          $this->catatSelMassal($keranjang, $pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif', null, $penilaian?->target_id, (int) $par['target'], $baru, $tersimpan, $terkunci, $terblokir);
        }
      }
      $this->eksekusiMassal($keranjang);
      $berubah = array_keys($keranjang['berubah']);
    });

    if ($berubah !== []) {
      $this->hitungSemua($pengampu, $berubah);
    }

    $pesan = "Konversi nilai diterapkan: {$tersimpan} nilai diubah dan nilai rapornya dihitung ulang.";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} nilai dilewati karena sudah dikirim.";
    }
    if ($terblokir > 0) {
      $pesan .= " {$terblokir} nilai dilewati karena agama siswa berbeda.";
    }

    return $this->jawabAjax($request, true, $pesan);
  }

  /** Halaman utama pengampu: PRATINJAU nilai (bukan tempat mengisi). */
  public function grid(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $anggota = $this->saringAnggotaAktif($anggota, $pengampu);

    $ringkasan = [];
    foreach ($anggota as $a) {
      $ringkasan[$a->id] = $this->komponenSiswa($nilai[$a->id] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
    }

    // Penanda langkah kerja guru (Gelombang tampilan 1):
    // berapa siswa sudah terisi di tiap tahap.
    $langkah = ['sumatif' => 0, 'sa' => 0, 'na' => 0, 'final' => 0, 'total' => $anggota->count()];
    foreach ($anggota as $a) {
      if (!empty($nilai[$a->id]['P']) || !empty($nilai[$a->id]['LEG']) || isset($nilai[$a->id]['S0'])) {
        $langkah['sumatif']++;
      }
      if (isset($nilai[$a->id]['SA'])) {
        $langkah['sa']++;
      }
      if (isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null) {
        $langkah['na']++;
        if ($akhir[$a->id]->status === 'final') {
          $langkah['final']++;
        }
      }
    }

    // Kelengkapan sel penilaian (pengetatan 2026-12-03):
    // lencana Selesai langkah 1 tidak cukup dari "siswa punya
    // nilai sumatif apa pun" — semua penilaian harus terisi
    // untuk semua siswa yang tidak terblokir agama.
    $blokirGrid = $this->blokirAgama($pengampu);
    $selDiharapkan = 0;
    $selTerisi = 0;
    foreach ($anggota as $a) {
      if (isset($blokirGrid[$a->id])) {
        continue;
      }
      $selDiharapkan += $penilaians->count();
      $selTerisi += count($nilai[$a->id]['P'] ?? []);
    }
    $langkah['penilaian_lengkap'] = $penilaians->count() > 0 && $selTerisi >= $selDiharapkan;
    $langkah['sel_kosong'] = max(0, $selDiharapkan - $selTerisi);

    $sudahFinalisasi = RaporFinalisasiRombel::where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $semester->id)->exists();

    $pesanPayung = $this->galatIndukPayung($pengampu);

    // Peta deskripsi per siswa untuk modal sunting di
    // Pratinjau (penggabungan halaman Deskripsi ke Pratinjau,
    // keputusan pemilik 2026-12-10): teks tertinggi/terendah
    // + keadaan kunci barisnya. Baris lama yang deskripsinya
    // belum terpecah dua menampilkan teks gabungannya sebagai
    // capaian tertinggi.
    $deskMap = [];
    foreach ($anggota as $a) {
      $na = $akhir[$a->id] ?? null;
      if (!$na || $na->nilai_akhir === null) {
        continue;
      }
      $tinggi = $na->deskripsi_tertinggi;
      if ($tinggi === null && $na->deskripsi_terendah === null) {
        $tinggi = $na->deskripsi;
      }
      $deskMap[$a->id] = [
        'tertinggi' => $tinggi,
        'terendah' => $na->deskripsi_terendah,
        'manual' => (bool) $na->deskripsi_manual,
        'terkunci' => $na->status === 'final' || $sudahFinalisasi || (bool) $pesanPayung,
      ];
    }

    $aiAktif = AiPengaturan::ambil($pengampu->sekolah_id)?->siap() ?? false;

    return view('content.rapor.nilai-grid', compact(
      'pengampu', 'semester', 'semesterKe', 'fase', 'tps', 'anggota', 'nilai',
      'akhir', 'targets', 'penilaians', 'ringkasan', 'bobotSet', 'langkah', 'sudahFinalisasi', 'pesanPayung', 'deskMap', 'aiAktif'
    ));
  }

  public function gridSumatif(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $anggota = $this->saringAnggotaAktif($anggota, $pengampu);

    $blokirAgama = $this->blokirAgama($pengampu);

    $sudahFinalisasi = $this->rombelSudahFinalisasi($pengampu);

    $pesanPayung = $this->galatIndukPayung($pengampu);

    $tandaMap = $this->petaTanda($pengampu);

    // Tingkat otomatis tiap sel (dari nilai terhadap batas)
    // sebagai isi bawaan dropdown tingkat di kisi. Sel tanpa
    // nilai tingkatnya kosong ('') — dropdown menampilkan
    // tanda pisah sampai nilai diisi.
    $otomatisMap = [];
    foreach ($anggota as $a) {
      foreach ($penilaians as $p) {
        $v = $nilai[$a->id]['P'][$p->id] ?? null;
        $otomatisMap[$a->id][$p->id] = $v === null
          ? ''
          : $this->tingkatDariNilai((float) $v, $p->batas !== null ? (float) $p->batas : null);
      }
    }

    return view('content.rapor.nilai-sumatif', compact(
      'pengampu', 'semester', 'semesterKe', 'targets', 'penilaians', 'anggota', 'nilai', 'blokirAgama', 'akhir', 'sudahFinalisasi', 'pesanPayung', 'tandaMap', 'otomatisMap'
    ));
  }

  /**
   * Susun pesan hasil simpan kisi. Bila TIDAK ada satu pun sel
   * tersimpan karena semuanya dilewati (FINAL / beda agama),
   * pesannya adalah penolakan yang jelas — bukan kata
   * "tersimpan" yang membingungkan (dilaporkan pemilik
   * 2026-12-03). Mengembalikan [pesan, semuaDilewati].
   */
  private function pesanSimpanKisi(string $label, int $tersimpan, int $terkunci, int $terblokir): array
  {
    if ($tersimpan === 0 && ($terkunci + $terblokir) > 0) {
      $alasan = [];
      if ($terkunci > 0) {
        $alasan[] = "{$terkunci} sel karena nilai rapornya sudah dikirim";
      }
      if ($terblokir > 0) {
        $alasan[] = "{$terblokir} sel karena agama siswa berbeda dengan mapel ini";
      }
      $pesan = 'Tidak ada yang disimpan — semua sel dilewati: ' . implode('; ', $alasan) . '.';
      if ($terkunci > 0) {
        $pesan .= ' Untuk mengubah nilai yang sudah dikirim, batalkan kirim dulu di halaman Pratinjau (bagian Kirim Nilai Rapor) (selama rombel belum difinalisasi wali kelas).';
      }

      return [$pesan, true];
    }

    $pesan = "{$label} tersimpan ({$tersimpan} sel berubah). Nilai rapor & deskripsi diperbarui otomatis.";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} sel dilewati karena nilai rapornya sudah dikirim.";
    }
    if ($terblokir > 0) {
      $pesan .= " {$terblokir} sel dilewati karena agama siswa berbeda dengan mapel ini.";
    }

    return [$pesan, false];
  }

  public function simpanSumatif(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'menyimpan nilai sumatif')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'menyimpan nilai sumatif')) {
      return $tolak;
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);
    $penilaians = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->get()->keyBy('id');

    $tersimpan = 0;
    $terkunci = 0;
    $terblokir = 0;
    $berubah = [];
    $tandaBerubah = 0;
    $tandaBerubahIds = [];
    DB::transaction(function () use ($request, $pengampu, $finalIds, $penilaians, &$tersimpan, &$terkunci, &$terblokir, &$berubah, &$tandaBerubah, &$tandaBerubahIds) {
      $anggotaMap = $this->anggotaMap($pengampu);
      $keranjang = $this->keranjangBaru($pengampu);
      foreach ((array) $request->input('nilai', []) as $anggotaId => $perPenilaian) {
        foreach ((array) $perPenilaian as $penilaianId => $mentah) {
          $p = $penilaians[(int) $penilaianId] ?? null;
          if (!$p) {
            continue;
          }
          $this->catatSelMassal($keranjang, $pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif', null, $p->target_id, (int) $penilaianId, $mentah, $tersimpan, $terkunci, $terblokir);
        }
      }
      // Tanda tingkat manual: klien hanya mengirim sel yang
      // tandanya berubah dari simpanan. Nilai salah satu dari
      // 5 tingkat = tanda manual; nilai lain (termasuk string
      // kosong) = hapus tanda, kembali ke otomatis.
      // Penjaganya sama dengan sel nilai: anggota sah, siswa
      // FINAL dilewati, siswa beda agama dilewati.
      $blokirTanda = $this->blokirAgama($pengampu);
      $petaTandaAda = RaporTandaCapaian::where('pengampu_id', $pengampu->id)
        ->get()->keyBy(fn ($t) => $t->anggota_rombel_id . ':' . $t->penilaian_id);
      foreach ((array) $request->input('tanda', []) as $anggotaId => $perPenilaian) {
        foreach ((array) $perPenilaian as $penilaianId => $diinginkan) {
          $anggotaId = (int) $anggotaId;
          $penilaianId = (int) $penilaianId;
          if (!isset($anggotaMap[$anggotaId]) || !isset($penilaians[$penilaianId])) {
            continue;
          }
          if (in_array($anggotaId, $finalIds, true) || isset($blokirTanda[$anggotaId])) {
            continue;
          }
          $diinginkan = in_array($diinginkan, ['peningkatan', 'cukup', 'baik', 'sangat_baik', 'istimewa'], true) ? $diinginkan : null;
          $lama = $petaTandaAda[$anggotaId . ':' . $penilaianId] ?? null;
          if ($diinginkan === null) {
            if ($lama) {
              $lama->delete();
              $tandaBerubah++;
              $tandaBerubahIds[$anggotaId] = true;
            }
            continue;
          }
          if ($lama && $lama->tanda === $diinginkan) {
            continue;
          }
          RaporTandaCapaian::updateOrCreate(
            ['pengampu_id' => $pengampu->id, 'anggota_rombel_id' => $anggotaId, 'penilaian_id' => $penilaianId],
            ['sekolah_id' => $pengampu->sekolah_id, 'semester_id' => $pengampu->semester_id, 'siswa_id' => $anggotaMap[$anggotaId], 'tanda' => $diinginkan]
          );
          $tandaBerubah++;
          $tandaBerubahIds[$anggotaId] = true;
        }
      }
      $this->eksekusiMassal($keranjang);
      $berubah = array_keys($keranjang['berubah']);
    });

    // Siswa yang hanya berubah tandanya pun dihitung ulang
    // deskripsinya.
    if ($tandaBerubahIds !== []) {
      $berubah = array_values(array_unique(array_merge($berubah, array_keys($tandaBerubahIds))));
    }

    // Hitung ulang HANYA siswa yang selnya berubah.
    if ($berubah !== []) {
      $this->hitungSemua($pengampu, $berubah);
    }

    [$pesan, $semuaDilewati] = $this->pesanSimpanKisi('Nilai sumatif', $tersimpan, $terkunci, $terblokir);
    if ($tandaBerubah > 0) {
      $pesan .= " {$tandaBerubah} tanda capaian manual diperbarui.";
    }

    if ($request->ajax()) {
      // Sertakan NA terbaru siswa yang berubah agar kolom
      // Nilai Rapor di kisi langsung ter-update di tempat.
      $naBaru = [];
      if ($berubah !== []) {
        $naBaru = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
          ->whereIn('anggota_rombel_id', $berubah)
          ->pluck('nilai_akhir', 'anggota_rombel_id')->all();
      }

      return response()->json(['ok' => true, 'pesan' => $pesan, 'peringatan' => $semuaDilewati, 'na' => $naBaru]);
    }

    return back()->with($semuaDilewati ? 'error' : 'success', $pesan);
  }

  /**
   * Reset tanda capaian manual SATU sel kembali ke otomatis
   * (AJAX dari ikon reset pada kisi sumatif). Deskripsi siswa
   * itu langsung dihitung ulang dari nilai tersimpan.
   */
  public function resetTanda(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak bisa mengatur ulang tanda: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    $anggotaId = (int) $request->input('anggota_id');
    $penilaianId = (int) $request->input('penilaian_id');
    $anggotaMap = $this->anggotaMap($pengampu);
    if (!isset($anggotaMap[$anggotaId])) {
      return response()->json(['ok' => false, 'pesan' => 'Siswa tidak ditemukan pada pengampu ini.'], 422);
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    if (in_array($anggotaId, $this->idFinal($mapelMasterId), true)) {
      return response()->json(['ok' => false, 'pesan' => 'Nilai rapor siswa ini sudah dikirim dan terkunci — tandanya tidak dapat diatur ulang.'], 422);
    }
    $terhapus = RaporTandaCapaian::where('pengampu_id', $pengampu->id)
      ->where('anggota_rombel_id', $anggotaId)
      ->where('penilaian_id', $penilaianId)
      ->delete();
    if ($terhapus > 0) {
      $this->hitungSemua($pengampu, [$anggotaId]);
    }

    return response()->json(['ok' => true, 'pesan' => 'Tanda manual sel ini dihapus — kembali mengikuti hitungan otomatis.']);
  }

  /**
   * Reset SEMUA tanda capaian manual satu pengampu kembali ke
   * otomatis (AJAX dari tombol toolbar kisi sumatif). Tanda
   * milik siswa yang nilai rapornya sudah dikirim
   * DIPERTAHANKAN — menghapusnya akan mengubah dasar
   * deskripsi bila kirimnya kelak dibatalkan.
   */
  public function resetSemuaTanda(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak bisa mengatur ulang tanda: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);
    $terhapus = 0;
    $dipertahankan = 0;
    $terpengaruh = [];
    foreach (RaporTandaCapaian::where('pengampu_id', $pengampu->id)->get() as $t) {
      if (in_array($t->anggota_rombel_id, $finalIds, true)) {
        $dipertahankan++;
        continue;
      }
      $t->delete();
      $terhapus++;
      $terpengaruh[$t->anggota_rombel_id] = true;
    }
    if ($terpengaruh !== []) {
      $this->hitungSemua($pengampu, array_keys($terpengaruh));
    }
    $pesan = "{$terhapus} tanda capaian manual dihapus — semuanya kembali mengikuti hitungan otomatis.";
    if ($dipertahankan > 0) {
      $pesan .= " {$dipertahankan} tanda milik siswa yang sudah dikirim dipertahankan (terkunci).";
    }

    return response()->json(['ok' => true, 'pesan' => $pesan, 'terhapus' => $terhapus]);
  }

  /**
   * Tambah satu penilaian sumatif: pilih target capaian yang ada,
   * atau buat target baru langsung dari modal yang sama.
   */
  /**
   * Satu target capaian hanya untuk SATU penilaian sumatif per
   * pengampu/kelas (aturan pemilik 2026-12-03): true bila target
   * sudah dipakai penilaian lain pada pengampu yang sama.
   */
  private function targetSudahDipakai(Pengampu $pengampu, int $targetId, ?int $kecualiPenilaianId = null): bool
  {
    return RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->where('target_id', $targetId)
      ->when($kecualiPenilaianId, fn ($q) => $q->where('id', '!=', $kecualiPenilaianId))
      ->exists();
  }

  /**
   * Kunci struktur penilaian (perintah pemilik 2026-12-03): bila
   * pengampu sudah punya nilai rapor FINAL (sudah dikirim),
   * tambah/ubah/hapus penilaian dan ubah bobot DITOLAK — struktur
   * adalah dasar perhitungan nilai resmi; mengubahnya sesudah
   * kirim membuat dasar nilai terkunci tidak lagi utuh (hapus
   * penilaian bahkan menghapus nilai sumber siswa FINAL). Jalan
   * keluarnya: Batalkan Kirim dulu. Mengembalikan respons
   * penolakan, atau null bila struktur masih bebas diubah.
   */
  private function tolakBilaStrukturTerkunci(Pengampu $pengampu, string $aksi): ?\Illuminate\Http\RedirectResponse
  {
    $adaFinal = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')->exists();
    if (!$adaFinal) {
      return null;
    }

    return back()->with('error', "Tidak bisa {$aksi}: pengampu ini sudah dikirim (nilai rapornya terkunci) sehingga struktur penilaiannya dikunci. Batalkan kirim dulu di halaman Pratinjau (bagian Kirim Nilai Rapor) bila memang perlu mengubahnya (selama rombel belum difinalisasi wali kelas).");
  }

  /**
   * Penanda finalisasi rombel pengampu ini (segel wali kelas):
   * sesudah rombel difinalisasi, SELURUH jalur tulis pengampu
   * ditolak — termasuk pengampu yang dibuat sesudah finalisasi
   * atau siswa yang belum punya nilai rapor, yang lolos dari
   * penjaga FINAL per pengampu (audit menyeluruh 2026-12-03).
   */
  private function rombelSudahFinalisasi(Pengampu $pengampu): bool
  {
    return RaporFinalisasiRombel::where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)->exists();
  }

  private function tolakBilaRombelFinalisasi(Pengampu $pengampu, string $aksi): ?\Illuminate\Http\RedirectResponse
  {
    if (!$this->rombelSudahFinalisasi($pengampu)) {
      return null;
    }

    return back()->with('error', "Tidak bisa {$aksi}: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci. Minta wali kelas/Admin membuka kunci finalisasi lebih dulu bila memang perlu mengubahnya.");
  }

  public function storePenilaian(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'menambah penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'menambah penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaStrukturTerkunci($pengampu, 'menambah penilaian')) {
      return $tolak;
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $data = $request->validate([
      'target_id' => ['nullable', 'integer'],
      'batas' => ['required', 'numeric', 'min:0', 'max:100'],
      'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
    ]);

    $target = null;
    if (!empty($data['target_id'])) {
      $target = $targets->firstWhere('id', (int) $data['target_id']);
      if (!$target) {
        return $this->jawabAjax($request, false, 'Target capaian yang dipilih tidak ditemukan untuk mapel/kelas/semester ini.');
      }
      if ($this->targetSudahDipakai($pengampu, $target->id)) {
        return $this->jawabAjax($request, false, 'Target capaian ini sudah dipakai oleh penilaian sumatif lain di kelas ini. Satu target capaian hanya untuk satu penilaian sumatif per kelas.');
      }
    } else {
      return $this->jawabAjax($request, false, 'Pilih target capaian dari daftar. Bila targetnya belum ada, tambahkan dulu lewat tombol + di samping daftar target.');
    }

    RaporPenilaian::create([
      'sekolah_id' => $pengampu->sekolah_id,
      'semester_id' => $pengampu->semester_id,
      'pengampu_id' => $pengampu->id,
      'target_id' => $target->id,
      'target_teks' => $target->teks,
      'batas' => $data['batas'],
      'bobot' => $data['bobot'],
      'urutan' => $penilaians->count(),
    ]);

    return $this->jawabAjax($request, true, 'Penilaian sumatif ditambahkan. Kolom nilainya sudah muncul di tabel.');
  }

  /**
   * Tambah Target Capaian cepat dari modal Tambah
   * Penilaian (tombol + di samping dropdown): target
   * tersimpan ke bank mapel/tingkat/semester pengampu
   * ini, lalu dikembalikan sebagai JSON agar dropdown
   * bisa langsung menambah dan memilihnya tanpa muat
   * ulang halaman. Konteks diambil dari pengampu —
   * jalur yang sama seperti target baru lama di
   * storePenilaian.
   */
  /**
   * Guru memilih cabang seni untuk pengampunya (perintah
   * pemilik 2026-12-08). Mapping & jadwal tetap memakai
   * master gabungan; pilihan ini hanya menentukan nama yang
   * tercetak di rapor/leger dan kode Dapodik saat kirim
   * nilai. Terkunci bila rombel sudah difinalisasi atau
   * nilai pengampu ini sudah dikirim (batalkan kirim dulu).
   */
  public function aturCabang(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $master = $pengampu->mapping?->masterMapel;
    if (!$master || !$master->indukSeni()) {
      return response()->json(['message' => 'Mapel ini tidak memiliki pilihan cabang.'], 422);
    }
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['message' => 'Tidak bisa mengganti cabang: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci.'], 422);
    }
    $adaFinal = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')->exists();
    if ($adaFinal) {
      return response()->json(['message' => 'Tidak bisa mengganti cabang: nilai pengampu ini sudah dikirim. Batalkan kirim dulu bila memang perlu mengganti cabang.'], 422);
    }

    $data = $request->validate([
      'cabang_master_id' => ['nullable', 'integer'],
    ]);
    $cabangId = isset($data['cabang_master_id']) ? (int) $data['cabang_master_id'] : null;
    if ($cabangId !== null
      && !$master->daftarCabang((int) $pengampu->sekolah_id)->contains('id', $cabangId)) {
      return response()->json(['message' => 'Cabang yang dipilih tidak dikenal untuk mapel ini.'], 422);
    }

    $pengampu->update(['cabang_master_id' => $cabangId]);

    return response()->json([
      'message' => $cabangId !== null
        ? 'Cabang tersimpan. Nama mapel di rapor, leger, dan kirim nilai ke Dapodik kini memakai cabang ini.'
        : 'Pilihan cabang dikosongkan. Nama mapel kembali memakai nama umumnya.',
      'nama_mapel' => $pengampu->fresh()->namaMapelTampil(),
    ]);
  }

  /**
   * Buatkan pengampu khusus agama untuk guru yang sama dari
   * pintu masuk daftar pengampu (perintah pemilik 2026-12-09):
   * guru pengampu agama umum memilih agama yang akan diisi di
   * kelas campuran; pengampu khususnya dibuat otomatis dari
   * mapping yang berlaku untuk tingkat kelas itu.
   */
  public function buatPengampuAgama(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $masterUmum = $pengampu->mapping?->masterMapel;
    if (!$this->indukAgamaMaster($masterUmum)) {
      return response()->json(['message' => 'Pengampu ini bukan mapel agama umum.'], 422);
    }

    $data = $request->validate([
      'master_id' => ['required', 'integer'],
    ]);
    $target = MapelMaster::where('id', $data['master_id'])
      ->where('grup_induk', 'AGAMA')
      ->where('is_aktif', true)
      ->where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $pengampu->sekolah_id))
      ->first();
    if (!$target || $target->is_gabungan || $this->varianAgamaMaster($target) === null) {
      return response()->json(['message' => 'Mapel agama khusus yang dipilih tidak dikenal.'], 422);
    }

    return $this->arahkanKePengampuCabang($pengampu, $target, 'Mapel agama ini');
  }

  /**
   * Pasangan seni dari buatPengampuAgama (perintah pemilik
   * 2026-12-09: induk seni juga MURNI PAYUNG): guru pengampu
   * seni gabungan memilih cabang yang diajarkan di kelasnya;
   * pengampu cabangnya dibuatkan otomatis untuk guru yang
   * sama. Pilihan cabang label (cabang_master_id) tidak lagi
   * dipakai untuk nilai baru — nilai tinggal di master cabang.
   */
  public function buatPengampuSeni(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $masterInduk = $pengampu->mapping?->masterMapel;
    if (!$masterInduk || !$masterInduk->indukSeni()) {
      return response()->json(['message' => 'Pengampu ini bukan mapel seni gabungan.'], 422);
    }

    $data = $request->validate([
      'master_id' => ['required', 'integer'],
    ]);
    $target = $masterInduk->daftarCabang((int) $pengampu->sekolah_id)
      ->firstWhere('id', (int) $data['master_id']);
    if (!$target) {
      return response()->json(['message' => 'Mapel cabang seni yang dipilih tidak dikenal.'], 422);
    }

    $hasil = $this->arahkanKePengampuCabang($pengampu, $target, 'Mapel cabang ini');
    if ($hasil->getStatusCode() === 200) {
      // Ingat pilihan ini: tombol Isi Nilai pada baris induk
      // selanjutnya langsung menuju cabang tersebut.
      $pengampu->update(['cabang_terpilih_id' => $target->id]);
    }

    return $hasil;
  }

  /** Pesan penolakan bila kelola target pengampu ini terkunci, null bila bebas. */
  private function galatKunciTarget(Pengampu $pengampu, string $aksi): ?string
  {
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return "Tidak bisa {$aksi} target capaian: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci.";
    }
    $adaFinal = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')->exists();
    if ($adaFinal) {
      return "Tidak bisa {$aksi} target capaian: pengampu ini sudah dikirim sehingga struktur penilaiannya dikunci. Batalkan kirim dulu bila memang perlu.";
    }

    return null;
  }

  /** Daftar target bank pengampu ini untuk digambar ulang di halaman (JSON). */
  private function daftarTargetJson(Pengampu $pengampu): array
  {
    $konteks = $this->konteksKisi($pengampu);
    $targets = $konteks[8];
    $terpakai = $konteks[9]->pluck('target_id')->filter()
      ->map(fn ($v) => (int) $v)->values()->all();

    return $targets->map(fn ($t) => [
      'id' => (int) $t->id,
      'kode' => $t->kode,
      'teks' => $t->teks,
      'terpakai' => in_array((int) $t->id, $terpakai, true),
    ])->values()->all();
  }

  /** Target milik bank pengampu ini, null bila di luar cakupan banknya. */
  private function targetDariBank(Pengampu $pengampu, int $targetId): ?RaporTargetCapaian
  {
    return $this->konteksKisi($pengampu)[8]->firstWhere('id', $targetId);
  }

  public function storeTargetCepat(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($galat = $this->galatKunciTarget($pengampu, 'menambah')) {
      return response()->json(['message' => $galat], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['message' => 'Tidak bisa ' . $galat], 422);
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $data = $request->validate([
      'kode' => ['nullable', 'string', 'max:20'],
      'teks' => ['required', 'string', 'max:160'],
    ]);
    // Teks target lazimnya tempelan PDF/internet/AI: sapu
    // ganti baris, markdown, peluru daftar, dan kotoran
    // tempelan lain sebelum disimpan (2026-12-10).
    $teksBersih = TeksCapaian::bersihkan($data['teks']);
    if ($teksBersih === '') {
      return response()->json(['message' => 'Teks target kosong sesudah dibersihkan dari karakter tempelan. Tulis frasa targetnya.'], 422);
    }

    $target = RaporTargetCapaian::create([
      'sekolah_id' => $pengampu->sekolah_id,
      'mapel_master_id' => $mapelMasterId,
      'tingkat' => (int) ($pengampu->rombel?->tingkat ?? 1),
      'semester_ke' => $semesterKe,
      'kode' => $data['kode'] ?? null,
      'teks' => $teksBersih,
      'urutan' => $targets->count(),
    ]);

    return response()->json([
      'id' => $target->id,
      'kode' => $target->kode,
      'teks' => $target->teks,
      'targets' => $this->daftarTargetJson($pengampu),
    ]);
  }

  /**
   * Ubah teks/kode target dari modal Kelola Target di halaman
   * Input Nilai Sumatif (perintah pemilik 2026-12-09 — halaman
   * Target Capaian tersendiri dihapus, kelola target menyatu
   * dengan halaman input nilai).
   */
  public function updateTargetCepat(Request $request, int $pengampuId, int $targetId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($galat = $this->galatKunciTarget($pengampu, 'mengubah')) {
      return response()->json(['message' => $galat], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['message' => 'Tidak bisa ' . $galat], 422);
    }
    $target = $this->targetDariBank($pengampu, $targetId);
    if (!$target) {
      return response()->json(['message' => 'Target tidak ditemukan di bank mapel ini.'], 404);
    }

    $data = $request->validate([
      'kode' => ['nullable', 'string', 'max:20'],
      'teks' => ['required', 'string', 'max:160'],
    ]);
    // Sanitasi tempelan sama seperti saat target dibuat.
    $teksBersih = TeksCapaian::bersihkan($data['teks']);
    if ($teksBersih === '') {
      return response()->json(['message' => 'Teks target kosong sesudah dibersihkan dari karakter tempelan. Tulis frasa targetnya.'], 422);
    }
    $target->update([
      'kode' => $data['kode'] ?? null,
      'teks' => $teksBersih,
    ]);

    // Teks target adalah sumber frasa deskripsi (ringkasan
    // penilaian membaca teks bank): deskripsi tersimpan yang
    // memakai target ini menjadi basi begitu teksnya berubah,
    // jadi pengampu pemakainya dihitung ulang sekarang juga —
    // baris terkirim dan deskripsi manual tidak disentuh
    // hitungSemua; pengampu payung dan rombel terfinalisasi
    // dilewati. Penutupan celah terakhir ini yang membuat
    // tombol Hitung manual tidak lagi diperlukan (2026-12-10).
    $pengampuIds = RaporPenilaian::where('target_id', $target->id)->pluck('pengampu_id')->unique();
    foreach (Pengampu::whereIn('id', $pengampuIds)->get() as $pemakai) {
      if ($this->galatIndukPayung($pemakai) || $this->rombelSudahFinalisasi($pemakai)) {
        continue;
      }
      $this->hitungSemua($pemakai);
    }

    return response()->json([
      'message' => 'Target capaian diperbarui.',
      'targets' => $this->daftarTargetJson($pengampu),
    ]);
  }

  /**
   * Hapus target dari modal Kelola Target. Target yang sedang
   * dipakai penilaian mana pun tidak boleh dihapus — kolom
   * penilaian.target_id berjenis nullOnDelete, jadi menghapus
   * paksa akan mengosongkan target penilaian itu diam-diam.
   */
  public function destroyTargetCepat(int $pengampuId, int $targetId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($galat = $this->galatKunciTarget($pengampu, 'menghapus')) {
      return response()->json(['message' => $galat], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['message' => 'Tidak bisa ' . $galat], 422);
    }
    $target = $this->targetDariBank($pengampu, $targetId);
    if (!$target) {
      return response()->json(['message' => 'Target tidak ditemukan di bank mapel ini.'], 404);
    }
    if (RaporPenilaian::where('target_id', $target->id)->exists()) {
      return response()->json(['message' => 'Target ini masih dipakai oleh penilaian yang sudah dibuat, jadi tidak bisa dihapus. Hapus atau ganti penilaian pemakainya dulu.'], 422);
    }

    $target->delete();

    return response()->json([
      'message' => 'Target capaian dihapus.',
      'targets' => $this->daftarTargetJson($pengampu),
    ]);
  }

  /** Jumlah target per semester ke- untuk pilihan salin di modal Kelola Target. */
  public function salinInfoTarget(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId] = $this->konteksKisi($pengampu);
    $tingkat = (int) ($pengampu->rombel?->tingkat ?? 1);
    $jumlah = [];
    foreach ([1, 2] as $ke) {
      $jumlah[$ke] = RaporTargetCapaian::where('sekolah_id', $pengampu->sekolah_id)
        ->where('mapel_master_id', $mapelMasterId)
        ->where('tingkat', $tingkat)
        ->where('semester_ke', $ke)
        ->count();
    }

    return response()->json([
      'semester_ini' => $semesterKe,
      'jumlah' => $jumlah,
    ]);
  }

  /**
   * Salin target capaian dari semester lain untuk mapel +
   * tingkat pengampu ini — fitur salin halaman Target lama,
   * dihidupkan lagi di dalam modal Kelola Target (perintah
   * pemilik 2026-12-09). Tujuan selalu bank semester ini;
   * target yang teksnya sudah ada di tujuan dilewati.
   */
  public function salinTarget(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($galat = $this->galatKunciTarget($pengampu, 'menyalin')) {
      return response()->json(['message' => $galat], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['message' => 'Tidak bisa ' . $galat], 422);
    }
    $data = $request->validate([
      'semester_sumber' => ['required', 'integer', 'in:1,2'],
    ]);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets] =
      $this->konteksKisi($pengampu);
    $sumberKe = (int) $data['semester_sumber'];
    if ($sumberKe === $semesterKe) {
      return response()->json(['message' => 'Semester sumber sama dengan semester ini — pilih semester yang lain.'], 422);
    }
    $tingkat = (int) ($pengampu->rombel?->tingkat ?? 1);
    $sumber = RaporTargetCapaian::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('tingkat', $tingkat)
      ->where('semester_ke', $sumberKe)
      ->orderBy('urutan')->orderBy('id')
      ->get();
    if ($sumber->isEmpty()) {
      return response()->json(['message' => 'Bank target semester sumber masih kosong — belum ada yang bisa disalin.'], 422);
    }
    $teksAda = $targets->pluck('teks')->all();
    $urutan = $targets->count();
    $tersalin = 0;
    foreach ($sumber as $t) {
      if (in_array($t->teks, $teksAda, true)) {
        continue;
      }
      RaporTargetCapaian::create([
        'sekolah_id' => $pengampu->sekolah_id,
        'mapel_master_id' => $mapelMasterId,
        'tingkat' => $tingkat,
        'semester_ke' => $semesterKe,
        'kode' => $t->kode,
        'teks' => $t->teks,
        'urutan' => $urutan++,
      ]);
      $teksAda[] = $t->teks;
      $tersalin++;
    }

    return response()->json([
      'message' => $tersalin > 0
        ? "Berhasil menyalin {$tersalin} target capaian dari semester sumber."
        : 'Semua target dari semester sumber sudah ada di bank ini — tidak ada yang disalin.',
      'tersalin' => $tersalin,
      'dilewati' => $sumber->count() - $tersalin,
      'targets' => $this->daftarTargetJson($pengampu),
    ]);
  }

  public function updatePenilaian(Request $request, int $pengampuId, int $penilaianId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'mengubah penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'mengubah penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaStrukturTerkunci($pengampu, 'mengubah penilaian')) {
      return $tolak;
    }
    $penilaian = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->findOrFail($penilaianId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $data = $request->validate([
      'target_id' => ['required', 'integer'],
      'batas' => ['required', 'numeric', 'min:0', 'max:100'],
      'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
    ]);
    $target = $targets->firstWhere('id', (int) $data['target_id']);
    if (!$target) {
      return $this->jawabAjax($request, false, 'Target capaian yang dipilih tidak ditemukan untuk mapel/kelas/semester ini.');
    }
    if ($this->targetSudahDipakai($pengampu, $target->id, $penilaian->id)) {
      return $this->jawabAjax($request, false, 'Target capaian ini sudah dipakai oleh penilaian sumatif lain di kelas ini. Satu target capaian hanya untuk satu penilaian sumatif per kelas.');
    }
    $penilaian->update([
      'target_id' => $target->id,
      'target_teks' => $target->teks,
      'batas' => $data['batas'],
      'bobot' => $data['bobot'],
    ]);
    $this->hitungSemua($pengampu);

    return $this->jawabAjax($request, true, 'Penilaian diperbarui. Nilai akhir & deskripsi dihitung ulang.');
  }

  public function destroyPenilaian(int $pengampuId, int $penilaianId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'menghapus penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'menghapus penilaian')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaStrukturTerkunci($pengampu, 'menghapus penilaian')) {
      return $tolak;
    }
    $penilaian = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->findOrFail($penilaianId);
    DB::transaction(function () use ($penilaian) {
      RaporNilai::where('penilaian_id', $penilaian->id)->delete();
      $penilaian->delete();
    });
    $this->hitungSemua($pengampu);

    return back()->with('success', 'Penilaian dan nilai-nilainya dihapus. Nilai akhir & deskripsi dihitung ulang.');
  }

  public function gridSumatifAkhir(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $anggota = $this->saringAnggotaAktif($anggota, $pengampu);

    $blokirAgama = $this->blokirAgama($pengampu);

    $sudahFinalisasi = $this->rombelSudahFinalisasi($pengampu);

    return view('content.rapor.nilai-sumatif-akhir', compact(
      'pengampu', 'semester', 'anggota', 'nilai', 'blokirAgama', 'akhir', 'sudahFinalisasi'
    ));
  }

  public function simpanSumatifAkhir(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'menyimpan nilai sumatif akhir')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'menyimpan nilai sumatif akhir')) {
      return $tolak;
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);

    $tersimpan = 0;
    $terkunci = 0;
    $terblokir = 0;
    $berubah = [];
    DB::transaction(function () use ($request, $pengampu, $finalIds, &$tersimpan, &$terkunci, &$terblokir, &$berubah) {
      $anggotaMap = $this->anggotaMap($pengampu);
      $keranjang = $this->keranjangBaru($pengampu);
      foreach ((array) $request->input('sumatif_akhir', []) as $anggotaId => $mentah) {
        $this->catatSelMassal($keranjang, $pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
          'sumatif_akhir', null, null, null, $mentah, $tersimpan, $terkunci, $terblokir);
      }
      $this->eksekusiMassal($keranjang);
      $berubah = array_keys($keranjang['berubah']);
    });

    // Hitung ulang HANYA siswa yang selnya berubah.
    if ($berubah !== []) {
      $this->hitungSemua($pengampu, $berubah);
    }

    [$pesan, $semuaDilewati] = $this->pesanSimpanKisi('Nilai sumatif akhir', $tersimpan, $terkunci, $terblokir);

    if ($request->ajax()) {
      $naBaru = [];
      if ($berubah !== []) {
        $naBaru = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
          ->whereIn('anggota_rombel_id', $berubah)
          ->pluck('nilai_akhir', 'anggota_rombel_id')->all();
      }

      return response()->json(['ok' => true, 'pesan' => $pesan, 'peringatan' => $semuaDilewati, 'na' => $naBaru]);
    }

    return back()->with($semuaDilewati ? 'error' : 'success', $pesan);
  }

  // ── IMPOR NILAI (Perbaikan #23) ─────────────────────────────────
  // Guru mengisi nilai di Excel (template dari sistem), mengunggah,
  // memeriksa pratinjau per sel, lalu menerapkan. Sel kosong pada
  // berkas TIDAK mengubah data; siswa FINAL dilewati (upsertSel).


  /**
   * True bila impor nilai sudah tidak berguna sama sekali:
   * setiap siswa pengampu ini nilai rapornya FINAL atau
   * terblokir agama (perintah pemilik 2026-12-03 — tombol impor
   * harus terkunci seperti jalur isian lain, bukan membiarkan
   * guru melalui seluruh alur unggah untuk hasil kosong).
   */
  private function imporTerkunciPenuh($anggota, array $akhir, array $blokir): bool
  {
    if ($anggota->isEmpty()) {
      return false;
    }
    foreach ($anggota as $a) {
      if (isset($blokir[$a->id])) {
        continue;
      }
      if (($akhir[$a->id]->status ?? null) !== 'final') {
        return false;
      }
    }

    return true;
  }

  /** Halaman impor nilai satu pengampu (+ pratinjau dari sesi bila ada). */
  public function impor(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $pratinjau = session("impor_nilai_{$pengampu->id}");
    $semuaTerkunci = $this->imporTerkunciPenuh($anggota, $akhir, $this->blokirAgama($pengampu));
    $sudahFinalisasi = $this->rombelSudahFinalisasi($pengampu);

    return view('content.rapor.nilai-impor', compact(
      'pengampu', 'semester', 'penilaians', 'anggota', 'nilai', 'pratinjau', 'semuaTerkunci', 'sudahFinalisasi'
    ));
  }

  /** Unduh template Excel impor: kolom per penilaian + Sumatif Akhir, terisi nilai saat ini. */
  public function templateImpor(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $buku = new Spreadsheet();
    $sheet = $buku->getActiveSheet();
    $sheet->setTitle('Nilai');
    $sheet->setCellValue('A1', 'No');
    $sheet->setCellValue('B1', 'NISN');
    $sheet->setCellValue('C1', 'Nama Siswa');
    $kolom = 4;
    $kolomPenilaian = [];
    foreach ($penilaians as $p) {
      $label = ($p->target?->kode ?: 'Penilaian') . ' — ' . \Illuminate\Support\Str::limit($p->ringkasan, 40);
      $sheet->setCellValueByColumnAndRow($kolom, 1, $label);
      $sheet->setCellValueByColumnAndRow($kolom, 2, 'P' . $p->id);
      $kolomPenilaian[$kolom] = $p->id;
      $kolom++;
    }
    $sheet->setCellValueByColumnAndRow($kolom, 1, 'Sumatif Akhir');
    $sheet->setCellValueByColumnAndRow($kolom, 2, 'SA');
    $kolomSA = $kolom;

    $baris = 3;
    foreach ($anggota as $i => $a) {
      $sheet->setCellValueByColumnAndRow(1, $baris, $i + 1);
      $sheet->setCellValueExplicitByColumnAndRow(2, $baris, (string) ($a->siswa?->nisn ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $sheet->setCellValueByColumnAndRow(3, $baris, $a->siswa?->nama_siswa ?? '-');
      foreach ($kolomPenilaian as $k => $pid) {
        $v = $nilai[$a->id]['P'][$pid] ?? null;
        if ($v !== null) {
          $sheet->setCellValueByColumnAndRow($k, $baris, $v);
        }
      }
      $sa = $nilai[$a->id]['SA'] ?? null;
      if ($sa !== null) {
        $sheet->setCellValueByColumnAndRow($kolomSA, $baris, $sa);
      }
      $baris++;
    }

    $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
    $sheet->getStyle('A2:' . $sheet->getHighestColumn() . '2')->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getColumnDimension('B')->setWidth(16);
    $sheet->getColumnDimension('C')->setWidth(30);
    $sheet->freezePane('D3');

    $nama = 'template-nilai-' . $pengampu->id . '.xlsx';
    $path = storage_path('app/' . $nama);
    (new Xlsx($buku))->save($path);

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Baca berkas unggahan menjadi pratinjau per sel (disimpan di sesi). */
  public function pratinjauImpor(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'mengimpor nilai')) {
      return $tolak;
    }
    [$smt, $smtKe, $faseX, $mmId, $tpsX, $anggotaX, $nilaiX, $akhirX] = $this->konteksKisi($pengampu);
    if ($this->imporTerkunciPenuh($anggotaX, $akhirX, $this->blokirAgama($pengampu))) {
      return back()->with('error', 'Impor tidak bisa dilakukan: semua nilai rapor pengampu ini sudah dikirim (atau terblokir agama). Batalkan kirim dulu di halaman Pratinjau (bagian Kirim Nilai Rapor) bila memang perlu mengubah nilai.');
    }
    $request->validate(['file_excel' => 'required|file|mimes:xlsx,xls|max:5120']);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $finalIds = $this->idFinal($mapelMasterId);
    $penilaianById = $penilaians->keyBy('id');

    try {
      $sheet = IOFactory::load($request->file('file_excel')->getRealPath())->getSheet(0);
    } catch (\Throwable $e) {
      return back()->with('error', 'Berkas tidak dapat dibaca sebagai Excel.');
    }

    // Peta kolom dari baris kode (baris 2): P{id} = penilaian, SA = sumatif akhir.
    $kolomPeta = [];
    $kolomTerakhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
    for ($k = 4; $k <= $kolomTerakhir; $k++) {
      $kode = strtoupper(trim((string) $sheet->getCellByColumnAndRow($k, 2)->getValue()));
      if ($kode === 'SA') {
        $kolomPeta[$k] = ['tipe' => 'SA', 'id' => null];
      } elseif (preg_match('/^P(\d+)$/', $kode, $m) && $penilaianById->has((int) $m[1])) {
        $kolomPeta[$k] = ['tipe' => 'P', 'id' => (int) $m[1]];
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
      $terkunci = in_array($a->id, $finalIds, true);
      $barisTampil = ['anggota_id' => $a->id, 'nama' => $a->siswa?->nama_siswa ?? '-', 'terkunci' => $terkunci, 'sel' => []];
      foreach ($kolomPeta as $k => $peta) {
        $mentah = $sheet->getCellByColumnAndRow($k, $r)->getValue();
        $kunciSel = $peta['tipe'] === 'SA' ? 'SA' : ('P' . $peta['id']);
        if ($mentah === null || trim((string) $mentah) === '') {
          $barisTampil['sel'][$kunciSel] = ['status' => 'kosong', 'nilai' => null];
          continue;
        }
        if (!is_numeric($mentah) || (float) $mentah < 0 || (float) $mentah > 100) {
          $barisTampil['sel'][$kunciSel] = ['status' => 'ralat', 'nilai' => $mentah];
          continue;
        }
        $v = (float) $mentah;
        $lama = $peta['tipe'] === 'SA'
          ? ($nilai[$a->id]['SA'] ?? null)
          : ($nilai[$a->id]['P'][$peta['id']] ?? null);
        $status = $terkunci ? 'terkunci' : ($lama === null ? 'baru' : ((float) $lama === $v ? 'sama' : 'berubah'));
        $barisTampil['sel'][$kunciSel] = ['status' => $status, 'nilai' => $v, 'lama' => $lama];
        if (!$terkunci) {
          if ($peta['tipe'] === 'SA') {
            $selSiap[$a->id]['SA'] = $v;
          } else {
            $selSiap[$a->id]['P'][$peta['id']] = $v;
          }
        }
      }
      $tampilan[] = $barisTampil;
    }

    session(["impor_nilai_{$pengampu->id}" => [
      'sel' => $selSiap,
      'tampilan' => $tampilan,
      'kolom' => array_values(array_map(
        fn ($peta) => $peta['tipe'] === 'SA' ? 'SA' : ('P' . $peta['id']),
        $kolomPeta
      )),
      'tak_ditemukan' => $takDitemukan,
    ]]);

    return redirect()->route('rapor.nilai.impor', $pengampu->id)
      ->with('success', 'Pratinjau impor siap — periksa tabelnya, lalu tekan Terapkan Impor.');
  }

  /** Terapkan pratinjau impor dari sesi melalui upsertSel yang sama dengan input manual. */
  public function terapkanImpor(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'menerapkan impor nilai')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'menerapkan impor nilai')) {
      return $tolak;
    }
    $data = session("impor_nilai_{$pengampu->id}");
    if (!$data || empty($data['sel'])) {
      return back()->with('error', 'Tidak ada pratinjau impor yang siap diterapkan. Unggah berkasnya dulu.');
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);
    $penilaianById = RaporPenilaian::where('pengampu_id', $pengampu->id)->get()->keyBy('id');

    $tersimpan = 0;
    $terkunci = 0;
    $terblokir = 0;
    DB::transaction(function () use ($pengampu, $data, $finalIds, $penilaianById, &$tersimpan, &$terkunci, &$terblokir) {
      $anggotaMap = $this->anggotaMap($pengampu);
      foreach ($data['sel'] as $anggotaId => $perJenis) {
        foreach (($perJenis['P'] ?? []) as $pid => $v) {
          $p = $penilaianById[(int) $pid] ?? null;
          if (!$p) {
            continue;
          }
          $this->upsertSel($pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif', null, $p->target_id, (int) $pid, $v, $tersimpan, $terkunci, $terblokir);
        }
        if (isset($perJenis['SA'])) {
          $this->upsertSel($pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif_akhir', null, null, null, $perJenis['SA'], $tersimpan, $terkunci, $terblokir);
        }
      }
    });
    session()->forget("impor_nilai_{$pengampu->id}");
    $this->hitungSemua($pengampu);

    $pesan = "Impor nilai diterapkan ({$tersimpan} sel tersimpan). Nilai akhir & deskripsi diperbarui otomatis.";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} sel dilewati karena sudah dikirim.";
    }
    if ($terblokir > 0) {
      $pesan .= " {$terblokir} sel dilewati karena agama siswa berbeda dengan mapel ini.";
    }

    return redirect()->route('rapor.nilai.grid', $pengampu->id)->with('success', $pesan);
  }

  private function gabungDaftar(array $items): string
  {
    $items = array_values(array_filter($items, fn ($i) => $i !== null && $i !== ''));
    if ($items === []) {
      return '';
    }
    if (count($items) === 1) {
      return (string) $items[0];
    }
    $terakhir = array_pop($items);

    return implode(', ', $items) . ', dan ' . $terakhir;
  }

  /**
   * Daftar capaian ternilai satu siswa sebagai item deskripsi:
   * [peta skor, daftar item {id, ringkasan, batas}] dari penilaian
   * (kunci p*) dan komponen lama per target (kunci t*).
   */
  private function itemCapaian(array $n, $penilaians, $targets): array
  {
    $skorItem = [];
    $items = [];
    foreach (($n['P'] ?? []) as $penilaianId => $v) {
      $pn = $penilaians->firstWhere('id', (int) $penilaianId);
      if (!$pn) {
        continue;
      }
      $kunci = 'p' . $penilaianId;
      $skorItem[$kunci] = (float) $v;
      $items[] = (object) ['id' => $kunci, 'ringkasan' => $pn->ringkasan, 'batas' => $pn->batas];
    }
    foreach (($n['LEG'] ?? []) as $targetId => $v) {
      $t = $targets->firstWhere('id', (int) $targetId);
      if (!$t) {
        continue;
      }
      $kunci = 't' . $targetId;
      $skorItem[$kunci] = (float) $v;
      $items[] = (object) ['id' => $kunci, 'ringkasan' => $t->ringkasan, 'batas' => $t->batas];
    }

    return [$skorItem, $items];
  }

  /**
   * Susun SEPASANG deskripsi seperti di eRapor: [tertinggi,
   * terendah]. Setiap capaian dinilai terhadap BATAS
   * KETERCAPAIAN penilaiannya sendiri (kini wajib diisi;
   * penilaian lama yang terlanjur tanpa batas dinilai tingkat
   * tengah sebagai pengaman). TINGKAT efektif tiap capaian —
   * tanda manual guru bila ada, selain itu hitungan skala
   * tingkatDariNilai — menentukan kalimatnya: capaian dengan
   * tingkat tertinggi menjadi kalimat penguasaan dengan kata
   * tingkatnya ("Menunjukkan penguasaan yang sangat baik
   * dalam ..."), dan capaian bertingkat "peningkatan" menjadi
   * kalimat "Perlu penguatan dalam ...". Bila semua capaian
   * perlu peningkatan, yang terdekat ke batasnya disebut
   * "Mulai menunjukkan perkembangan".
   */
  private function susunPasanganDeskripsi(array $skorItem, $items, array $tanda = []): array
  {
    $berisi = [];
    foreach ($items as $item) {
      if (isset($skorItem[$item->id])) {
        $batasItem = $item->batas ?? null;
        $batas = $batasItem !== null ? (float) $batasItem : null;
        $nilai = (float) $skorItem[$item->id];
        $berisi[] = [
          'tp' => $item,
          'nilai' => $nilai,
          'batas' => $batas,
          'selisih' => $batas !== null ? $nilai - $batas : $nilai,
          'tanda' => $tanda[$item->id] ?? null,
        ];
      }
    }
    if ($berisi === []) {
      return [null, null];
    }
    // Urut: selisih terbesar dulu; seri diputus nilai mentah.
    usort($berisi, function ($a, $b) {
      if (abs($a['selisih'] - $b['selisih']) > 0.0001) {
        return $b['selisih'] <=> $a['selisih'];
      }

      return $b['nilai'] <=> $a['nilai'];
    });
    // Tingkat efektif tiap item (keputusan pemilik 2026-12-10):
    // tanda manual guru dari dropdown 5 tingkat bila ada,
    // selain itu tingkat hitungan skala dari nilai terhadap
    // batas item itu sendiri.
    foreach ($berisi as &$b) {
      $manual = $b['tanda'];
      $b['tingkat'] = ($manual !== null && isset(self::PERINGKAT_TINGKAT[$manual]))
        ? $manual
        : $this->tingkatDariNilai($b['nilai'], $b['batas']);
    }
    unset($b);

    // ── Capaian tertinggi: item dengan tingkat efektif
    // tertinggi (di luar "peningkatan"); kata kalimatnya
    // adalah kata tingkat itu sendiri.
    $kandidat = array_values(array_filter($berisi, fn ($b) => $b['tingkat'] !== 'peningkatan'));
    $idTertinggi = [];
    if ($kandidat === []) {
      // Semua capaian perlu peningkatan. Satu-satunya capaian
      // tidak dipuji sama sekali (perilaku lama); selain itu
      // yang terdekat ke batasnya disebut mulai berkembang.
      if (count($berisi) === 1) {
        $tertinggi = null;
      } else {
        $tertinggi = 'Mulai menunjukkan perkembangan dalam ' . $berisi[0]['tp']->ringkasan . '.';
        $selisihTop = $berisi[0]['selisih'];
        $idTertinggi = array_map(
          fn ($b) => $b['tp']->id,
          array_filter($berisi, fn ($b) => abs($b['selisih'] - $selisihTop) < 0.0001)
        );
      }
    } else {
      $peringkatTop = max(array_map(fn ($b) => self::PERINGKAT_TINGKAT[$b['tingkat']], $kandidat));
      $grupTop = array_values(array_filter(
        $kandidat,
        fn ($b) => self::PERINGKAT_TINGKAT[$b['tingkat']] === $peringkatTop
      ));
      $kata = self::KATA_TINGKAT[$grupTop[0]['tingkat']];
      $tertinggi = "Menunjukkan penguasaan yang {$kata} dalam "
        . $this->gabungDaftar(array_map(fn ($b) => $b['tp']->ringkasan, array_slice($grupTop, 0, 2))) . '.';
      $idTertinggi = array_map(fn ($b) => $b['tp']->id, $grupTop);
    }

    // ── Capaian perlu penguatan: item bertingkat
    // "peningkatan", terjauh dari batasnya lebih dulu, di
    // luar yang sudah menjadi capaian tertinggi.
    $grupRendah = array_values(array_filter(
      $berisi,
      fn ($b) => $b['tingkat'] === 'peningkatan' && !in_array($b['tp']->id, $idTertinggi, true)
    ));
    usort($grupRendah, fn ($a, $b) => $a['selisih'] <=> $b['selisih']);
    $terendah = $grupRendah !== []
      ? 'Perlu penguatan dalam ' . $this->gabungDaftar(array_map(fn ($b) => $b['tp']->ringkasan, array_slice($grupRendah, 0, 2))) . '.'
      : null;

    return [$tertinggi, $terendah];
  }

  /** Gabung pasangan deskripsi menjadi teks tunggal (untuk cetak). */
  private function gabungPasangan(?string $tertinggi, ?string $terendah): ?string
  {
    $bagian = array_values(array_filter(
      [trim((string) $tertinggi), trim((string) $terendah)],
      fn ($s) => $s !== ''
    ));

    return $bagian === [] ? null : implode(' ', $bagian);
  }

  /**
   * Susun deskripsi capaian (pola printout): capaian terkuat →
   * "Menunjukkan penguasaan yang (sangat) baik dalam …", capaian
   * terlemah/di bawah batasnya → "Perlu penguatan dalam …".
   * Item dapat berupa TP, target, penilaian, atau objek sederhana
   * ber-atribut id/ringkasan/batas.
   */
  private function susunDeskripsi(array $skorPerItem, $items): ?string
  {
    $berisi = [];
    foreach ($items as $item) {
      if (isset($skorPerItem[$item->id])) {
        $batasItem = $item->batas ?? null;
        $berisi[] = [
          'tp' => $item,
          'nilai' => $skorPerItem[$item->id],
          'batas' => $batasItem !== null ? (float) $batasItem : null,
        ];
      }
    }
    if ($berisi === []) {
      return null;
    }
    usort($berisi, fn ($a, $b) => $b['nilai'] <=> $a['nilai']);
    $maks = $berisi[0]['nilai'];
    $min = $berisi[count($berisi) - 1]['nilai'];

    $kalimat = [];
    $terkuat = array_filter($berisi, fn ($b) => $b['nilai'] === $maks);
    $ringkasanKuat = array_map(fn ($b) => $b['tp']->ringkasan, array_slice(array_values($terkuat), 0, 2));
    // Kata tingkat capaian terkuat dari skala tingkat
    // terhadap batasnya sendiri; tingkat "peningkatan"
    // (terkuat pun masih di bawah batas) disebut "baik"
    // seperti perilaku lama jalur warisan ini.
    $tingkatKuat = $this->tingkatDariNilai((float) $berisi[0]['nilai'], $berisi[0]['batas']);
    $kata = self::KATA_TINGKAT[$tingkatKuat] ?? 'baik';
    $kalimat[] = "Menunjukkan penguasaan yang {$kata} dalam " . $this->gabungDaftar($ringkasanKuat) . '.';

    $perlu = array_filter($berisi, function ($b) use ($min, $maks) {
      if ($b['nilai'] === $maks) {
        return false; // capaian yang sama tidak dipuji sekaligus dikuatkan
      }
      // Yang terlemah, atau yang berada di bawah batas ketercapaian
      // penilaiannya sendiri.
      return $b['nilai'] === $min || ($b['batas'] !== null && $b['nilai'] < $b['batas']);
    });
    if ($perlu !== []) {
      usort($perlu, fn ($a, $b) => $a['nilai'] <=> $b['nilai']);
      $ringkasanLemah = array_map(fn ($b) => $b['tp']->ringkasan, array_slice(array_values($perlu), 0, 2));
      $kalimat[] = 'Perlu penguatan dalam ' . $this->gabungDaftar($ringkasanLemah) . '.';
    }

    return implode(' ', $kalimat);
  }

  /** Atur Bobot: perbandingan nilai sumatif vs sumatif akhir. */
  public function simpanBobot(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'mengubah bobot')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'mengubah bobot')) {
      return $tolak;
    }
    if ($tolak = $this->tolakBilaStrukturTerkunci($pengampu, 'mengubah bobot')) {
      return $tolak;
    }
    $data = $request->validate([
      'bobot_sumatif' => ['required', 'numeric', 'min:0', 'max:100'],
      'bobot_sumatif_akhir' => ['required', 'numeric', 'min:0', 'max:100'],
    ]);
    if ((float) $data['bobot_sumatif'] + (float) $data['bobot_sumatif_akhir'] <= 0) {
      return $this->jawabAjax($request, false, 'Kedua bobot tidak boleh sama-sama nol.');
    }
    RaporPengaturanPengampu::updateOrCreate(
      ['pengampu_id' => $pengampu->id],
      $data
    );
    $this->hitungSemua($pengampu);

    return $this->jawabAjax($request, true, 'Bobot nilai disimpan & nilai rapor dihitung ulang: sumatif '
      . rtrim(rtrim(number_format((float) $data['bobot_sumatif'], 2, '.', ''), '0'), '.')
      . ' : sumatif akhir '
      . rtrim(rtrim(number_format((float) $data['bobot_sumatif_akhir'], 2, '.', ''), '0'), '.') . '.');
  }

  /**
   * Tombol Kirim: kunci salinan nilai rapor pengampu ini —
   * semua baris draf menjadi FINAL (tidak dapat diubah lagi;
   * pembukaan kunci lewat Rapor Kelas oleh admin/operator).
   */
  /** Jawaban Kirim/Batal: JSON untuk AJAX daftar pengampu. */
  private function jawabKirim(Request $request, bool $ok, string $pesan, ?array $status = null)
  {
    if ($request->expectsJson()) {
      return response()->json([
        'ok' => $ok,
        'message' => $pesan,
        'status' => $status['label'] ?? null,
        'kelas' => $status['kelas'] ?? null,
      ], $ok ? 200 : 422);
    }

    return back()->with($ok ? 'success' : 'error', $pesan);
  }

  public function kirim(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return $this->jawabKirim($request, false, 'Tidak bisa mengirim nilai: rombel ini sudah difinalisasi wali kelas sehingga seluruh isian rapornya terkunci. Minta wali kelas/Admin membuka kunci finalisasi lebih dulu bila memang perlu mengubahnya.');
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return $this->jawabKirim($request, false, "Tidak bisa mengirim nilai: {$galat}");
    }

    // Penjagaan kelengkapan (persetujuan pemilik 2026-12-03):
    // kirim DITOLAK selama masih ada isian wajib yang kosong —
    // sel penilaian sumatif atau sumatif akhir untuk siswa yang
    // tidak terblokir agama, atau siswa yang nilai rapornya
    // belum terbentuk. Pesan menyebut jumlah kekurangannya
    // supaya guru tahu persis yang harus dilengkapi.
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $blokir = $this->blokirAgama($pengampu);
    $nonAktif = $this->siswaNonAktif($pengampu);
    $selKosong = 0;
    $saKosong = 0;
    $nrKosong = 0;
    $deskKosong = 0;
    foreach ($anggota as $a) {
      if (isset($blokir[$a->id])) {
        continue;
      }
      if (isset($nonAktif[$a->id])) {
        continue;
      }
      $selKosong += max(0, $penilaians->count() - count($nilai[$a->id]['P'] ?? []));
      if (!isset($nilai[$a->id]['SA'])) {
        $saKosong++;
      }
      $na = $akhir[$a->id] ?? null;
      if (!$na || $na->nilai_akhir === null) {
        $nrKosong++;
      }
      // Deskripsi wajib (keputusan pemilik 2026-12-03): nilai
      // rapor dari sumatif akhir saja TIDAK punya deskripsi
      // capaian — rapor resmi tidak boleh tercetak dengan
      // deskripsi kosong, jadi kirim menolaknya. Jalan sahnya:
      // isi minimal satu penilaian sumatif (deskripsi tersusun
      // otomatis) atau tulis deskripsinya manual.
      // Kosong berarti KEDUANYA kosong: capaian terendah memang
      // sah kosong bila tidak ada TP yang perlu penguatan, dan
      // capaian tertinggi sah kosong bila satu-satunya TP perlu
      // peningkatan (galat 2026-12-12: kelas yang semua siswanya
      // tuntas ditolak kirim karena terendahnya kosong).
      if ($na && $na->nilai_akhir !== null
        && trim((string) $na->deskripsi_tertinggi) === ''
        && trim((string) $na->deskripsi_terendah) === '') {
        $deskKosong++;
      }
    }
    if ($selKosong > 0 || $saKosong > 0 || $nrKosong > 0 || $deskKosong > 0) {
      $kurang = [];
      if ($selKosong > 0) {
        $kurang[] = "{$selKosong} sel penilaian sumatif masih kosong";
      }
      if ($saKosong > 0) {
        $kurang[] = "sumatif akhir belum diisi untuk {$saKosong} siswa";
      }
      if ($nrKosong > 0) {
        $kurang[] = "nilai rapor belum terbentuk untuk {$nrKosong} siswa";
      }
      if ($deskKosong > 0) {
        $kurang[] = "deskripsi capaian masih kosong untuk {$deskKosong} siswa (isi minimal satu penilaian sumatif agar tersusun otomatis, atau tulis manual lewat tombol pensil di halaman Pratinjau)";
      }

      return $this->jawabKirim($request, false, 'Kirim ditolak — isian belum lengkap: ' . implode('; ', $kurang) . '. Lengkapi dulu, lalu kirim lagi.');
    }

    // Penanda terkirim guru (2026-12-13): dicatat terpisah dari
    // difinalkan_* agar Buka Kunci Finalisasi hanya melepas
    // segel wali dan tidak membatalkan Kirim ini.
    $terkirim = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'draf')
      ->whereNotNull('nilai_akhir')
      ->update([
        'status' => 'final',
        'difinalkan_oleh' => Auth::id(),
        'difinalkan_pada' => now(),
        'dikirim_guru_oleh' => Auth::id(),
        'dikirim_guru_pada' => now(),
      ]);

    if ($terkirim === 0) {
      $sudahAdaTerkirim = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
        ->where('status', 'final')->whereNotNull('nilai_akhir')->exists();
      if ($sudahAdaTerkirim) {
        return $this->jawabKirim($request, false, 'Semua nilai rapor pengampu ini sudah dikirim — tidak ada nilai draf yang tersisa untuk dikirim. Batalkan kirim dulu bila memang perlu mengirim ulang.');
      }

      return $this->jawabKirim($request, false, 'Belum ada nilai rapor berstatus draf untuk dikirim. Hitung nilai rapor dulu.');
    }

    // Baris yang sudah final sebelum penanda ini ada (mis. hasil
    // migrasi) ikut menjadi bagian kiriman pengampu ini.
    RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')
      ->whereNull('dikirim_guru_pada')
      ->update([
        'dikirim_guru_oleh' => Auth::id(),
        'dikirim_guru_pada' => now(),
      ]);

    return $this->jawabKirim($request, true, "Nilai terkirim & terkunci untuk {$terkirim} siswa. Selama rombel belum difinalisasi wali kelas, kirim ini masih dapat dibatalkan lewat tombol Batalkan Kirim di halaman ini.", ['label' => 'Dikirim', 'kelas' => 'bg-success']);
  }

  /**
   * Batalkan Kirim (aturan pemilik 2026-12-03): nilai yang
   * sudah dikirim guru masih boleh dibatalkan — FINAL kembali
   * menjadi draf — SELAMA rombel belum difinalisasi wali kelas
   * lewat Rapor Kelas. Sesudah finalisasi, satu-satunya jalan
   * adalah Buka Kunci oleh wali kelas/Admin.
   */
  public function batalKirim(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);

    $sudahFinalisasi = RaporFinalisasiRombel::where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)
      ->exists();
    if ($sudahFinalisasi) {
      return $this->jawabKirim($request, false, 'Kirim tidak dapat dibatalkan: rombel ini sudah difinalisasi oleh wali kelas. Minta wali kelas/Admin membuka kunci finalisasi lewat Rapor Kelas lebih dulu.');
    }

    $jml = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')
      ->update([
        'status' => 'draf',
        'difinalkan_oleh' => null,
        'difinalkan_pada' => null,
        'dikirim_guru_oleh' => null,
        'dikirim_guru_pada' => null,
      ]);

    if ($jml === 0) {
      return $this->jawabKirim($request, false, 'Belum ada nilai terkirim pada pengampu ini untuk dibatalkan.');
    }

    return $this->jawabKirim($request, true, "Kirim dibatalkan: {$jml} nilai rapor kembali berstatus draf dan dapat diubah lagi.", ['label' => 'Lengkap, belum final', 'kelas' => 'bg-label-primary']);
  }

  /**
   * Hitung ulang nilai rapor + susun ulang deskripsi semua
   * siswa pengampu ini dari nilai terbaru (Perbaikan #31:
   * berjalan OTOMATIS setiap nilai, bobot, atau batas berubah;
   * tombol Hitung hanya menjalankannya secara manual). Nilai
   * akhir MURNI dari sumatif: rerata tertimbang bobot penilaian
   * digabung rata dengan sumatif akhir. Baris FINAL tidak
   * disentuh. Deskripsi disusun ulang mengikuti nilai terbaru
   * HANYA bila belum pernah disunting guru (kolom
   * deskripsi_manual): deskripsi yang sudah disunting adalah
   * milik guru dan tidak ditimpa — tombol Reset per siswa
   * mengembalikannya ke susunan otomatis. Siswa yang seluruh
   * nilainya habis terhapus, nilai rapor & deskripsinya
   * dikosongkan kembali.
   */
  /**
   * Hitung ulang nilai rapor + deskripsi. Tanpa $hanyaAnggota
   * seluruh rombel dihitung (tombol Hitung, Kirim, impor);
   * dengan daftar id, hanya siswa itu (jalur simpan kisi —
   * Optimalisasi A) agar simpan tidak memproses sekelas.
   */
  private function hitungSemua(Pengampu $pengampu, ?array $hanyaAnggota = null): int
  {
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $blokir = $this->blokirAgama($pengampu);
    $nonAktif = $this->siswaNonAktif($pengampu);
    $tandaMap = $this->petaTanda($pengampu);
    $terhitung = 0;
    $nilaiBerubahIds = [];
    DB::transaction(function () use (
      $pengampu, $anggota, $nilai, $tps, $targets, $penilaians, $bobotSet, $mapelMasterId, $blokir, $nonAktif, $tandaMap, $hanyaAnggota, &$terhitung, &$nilaiBerubahIds
    ) {
      foreach ($anggota as $a) {
        if ($hanyaAnggota !== null && !in_array($a->id, $hanyaAnggota, true)) {
          continue;
        }
        // Siswa nonaktif dilewati seluruhnya: nilai rapornya
        // tidak dibentuk, tidak pula dikosongkan — yang sudah
        // tersimpan tetap apa adanya dan tetap tercetak.
        if (isset($nonAktif[$a->id])) {
          continue;
        }
        // Penjaga agama: siswa beda agama diperlakukan seperti
        // tanpa nilai — nilai rapornya tidak pernah terbentuk,
        // dan draf salah lama (belum FINAL) dikosongkan oleh
        // cabang na === null di bawah.
        $komp = isset($blokir[$a->id])
          ? ['na' => null]
          : $this->komponenSiswa($nilai[$a->id] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
        $baris = RaporNilaiAkhir::firstOrNew([
          'anggota_rombel_id' => $a->id,
          'mapel_master_id' => $mapelMasterId,
        ]);
        if ($baris->status === 'final') {
          continue;
        }
        if ($komp['na'] === null) {
          if ($baris->exists) {
            if ($baris->nilai_akhir !== null) {
              $nilaiBerubahIds[] = (int) $a->id;
            }
            $baris->nilai_akhir = null;
            $baris->deskripsi_tertinggi = null;
            $baris->deskripsi_terendah = null;
            $baris->deskripsi = null;
            $baris->deskripsi_manual = false;
            $baris->save();
          }
          continue;
        }
        $na = (float) round($komp['na']);
        if ($baris->nilai_akhir === null || (float) $baris->nilai_akhir !== $na) {
          $nilaiBerubahIds[] = (int) $a->id;
        }
        $baris->sekolah_id = $pengampu->sekolah_id;
        $baris->semester_id = $pengampu->semester_id;
        $baris->siswa_id = $a->siswa_id;
        $baris->pengampu_id = $pengampu->id;
        $baris->nilai_akhir = $na;
        if (!$baris->deskripsi_manual) {
          [$skorItem, $items] = $this->itemCapaian($nilai[$a->id] ?? [], $penilaians, $targets);
          if ($skorItem !== []) {
            $tandaSiswa = [];
            foreach (($tandaMap[$a->id] ?? []) as $penilaianId => $tanda) {
              $tandaSiswa['p' . $penilaianId] = $tanda;
            }
            [$baris->deskripsi_tertinggi, $baris->deskripsi_terendah] =
              $this->susunPasanganDeskripsi($skorItem, $items, $tandaSiswa);
          } else {
            $perTp = [];
            foreach (($nilai[$a->id]['F'] ?? []) as $tpId => $v) {
              $perTp[$tpId] = (float) $v;
            }
            $baris->deskripsi_tertinggi = $this->susunDeskripsi($perTp, $tps);
            $baris->deskripsi_terendah = null;
          }
          $baris->deskripsi = $this->gabungPasangan($baris->deskripsi_tertinggi, $baris->deskripsi_terendah);
        }
        $baris->save();
        $terhitung++;
      }
    });

    // Catatan wali hasil AI yang nilainya berubah sesudah
    // catatan dibuat ditandai 'Nilai Berubah' (pola koku).
    if ($nilaiBerubahIds !== []) {
      RaporPelengkap::tandaiCatatanNilaiBerubah($nilaiBerubahIds, (int) $pengampu->semester_id);
    }

    return $terhitung;
  }

  /**
   * Simpan deskripsi SATU siswa dari modal sunting di halaman
   * Pratinjau (AJAX; penggabungan halaman Deskripsi ke
   * Pratinjau, keputusan pemilik 2026-12-10): dua teks capaian
   * tertinggi & terendah apa adanya. Nilai akhir TIDAK diubah
   * di sini. Teks yang berubah menandai barisnya
   * deskripsi_manual agar tidak ditimpa hitung otomatis.
   * Menggantikan simpan massal halaman Deskripsi lama.
   */
  public function simpanDeskripsiSatu(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi wali kelas — deskripsi tidak dapat diubah lagi.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $anggotaId = (int) $request->input('anggota_id');
    $baris = $akhir[$anggotaId] ?? null;
    if (!$baris) {
      return response()->json(['ok' => false, 'pesan' => 'Nilai akhir siswa ini belum ada. Isi nilai sumatifnya dulu.'], 422);
    }
    if ($baris->status !== 'draf') {
      return response()->json(['ok' => false, 'pesan' => 'Nilai siswa ini sudah dikirim — deskripsinya terkunci.'], 422);
    }
    // Sanitasi tempelan: deskripsi manual tercetak apa adanya
    // di rapor, jadi sapu markdown/ganti baris/kotoran tempelan
    // lain; titik akhir kalimat dipertahankan.
    $teksTinggi = TeksCapaian::bersihkanKalimat((string) $request->input('tertinggi', ''));
    $teksRendah = TeksCapaian::bersihkanKalimat((string) $request->input('terendah', ''));
    $baruTinggi = $teksTinggi === '' ? null : $teksTinggi;
    $baruRendah = $teksRendah === '' ? null : $teksRendah;
    if ($baruTinggi !== $baris->deskripsi_tertinggi || $baruRendah !== $baris->deskripsi_terendah) {
      $baris->deskripsi_tertinggi = $baruTinggi;
      $baris->deskripsi_terendah = $baruRendah;
      $baris->deskripsi = $this->gabungPasangan($baris->deskripsi_tertinggi, $baris->deskripsi_terendah);
      // Baris ini kini "disunting": hitung otomatis tidak akan
      // menimpa deskripsinya lagi sampai guru me-reset-nya.
      $baris->deskripsi_manual = true;
      $baris->save();
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Deskripsi siswa tersimpan.',
      'tertinggi' => $baris->deskripsi_tertinggi,
      'terendah' => $baris->deskripsi_terendah,
      'manual' => (bool) $baris->deskripsi_manual,
    ]);
  }

  /**
   * Rapikan deskripsi satu siswa dengan AI sekolah ini
   * (keputusan pemilik 2026-12-12). Hasilnya hanya draf di
   * modal — guru membaca, boleh mengubah, lalu menyimpan
   * sendiri lewat simpanDeskripsiSatu. Nama siswa tidak
   * dikirim ke AI.
   */
  public function rapikanDeskripsiAi(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi wali kelas — deskripsi tidak dapat diubah lagi.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    $ai = AiPengaturan::ambil($pengampu->sekolah_id);
    if (!$ai || !$ai->siap()) {
      return response()->json(['ok' => false, 'pesan' => 'AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator.'], 422);
    }
    $tertinggi = TeksCapaian::bersihkanKalimat((string) $request->input('tertinggi', ''));
    $terendah = TeksCapaian::bersihkanKalimat((string) $request->input('terendah', ''));
    if ($tertinggi === '' && $terendah === '') {
      return response()->json(['ok' => false, 'pesan' => 'Deskripsi masih kosong — tidak ada yang dirapikan.'], 422);
    }
    $mapel = $pengampu->cabangMaster?->nama ?? $pengampu->mapping?->masterMapel?->nama ?? 'mata pelajaran ini';
    try {
      $hasil = GeminiAi::rapikanDeskripsi($ai->kunci_api, $ai->model, $mapel, $tertinggi, $terendah);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI siap — periksa, lalu klik Simpan Deskripsi.',
      'tertinggi' => $hasil['tertinggi'] !== '' ? $hasil['tertinggi'] : $tertinggi,
      'terendah' => $hasil['terendah'] !== '' ? $hasil['terendah'] : $terendah,
    ]);
  }

  /**
   * Rapikan deskripsi SELURUH siswa pengampu ini dengan AI
   * (keputusan pemilik 2026-12-12). Semua baris draf ikut,
   * termasuk yang sudah disunting guru; hasil tidak langsung
   * diterapkan — guru memilih di modal.
   */
  public function rapikanDeskripsiAiSemua(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi wali kelas — deskripsi tidak dapat diubah lagi.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    $ai = AiPengaturan::ambil($pengampu->sekolah_id);
    if (!$ai || !$ai->siap()) {
      return response()->json(['ok' => false, 'pesan' => 'AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator.'], 422);
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir] =
      $this->konteksKisi($pengampu);
    $items = [];
    $dilewati = 0;
    foreach ($akhir as $anggotaId => $baris) {
      if (!$baris || $baris->nilai_akhir === null) {
        continue;
      }
      if ($baris->status !== 'draf') {
        $dilewati++;
        continue;
      }
      $tinggi = trim((string) $baris->deskripsi_tertinggi);
      $rendah = trim((string) $baris->deskripsi_terendah);
      if ($tinggi === '' && $rendah === '') {
        $tinggi = trim((string) $baris->deskripsi);
      }
      if ($tinggi === '' && $rendah === '') {
        continue;
      }
      $items[(int) $anggotaId] = [$tinggi, $rendah];
    }
    if ($items === []) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak ada deskripsi draf yang perlu dirapikan (yang sudah dikirim dilewati).'], 422);
    }
    $mapel = $pengampu->cabangMaster?->nama ?? $pengampu->mapping?->masterMapel?->nama ?? 'mata pelajaran ini';
    try {
      $hasil = GeminiAi::rapikanBanyak($ai->kunci_api, $ai->model, $mapel, $items);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
    // Hasil TIDAK langsung diterapkan (keputusan pemilik
    // 2026-12-12): guru memilih di modal mana yang dipakai.
    $namaPerAnggota = $anggota->mapWithKeys(
      fn ($a) => [$a->id => $a->siswa?->nama_siswa ?? '-']
    );
    $draf = [];
    foreach ($hasil as $anggotaId => $pasangan) {
      if ($pasangan[0] === '' && $pasangan[1] === '') {
        continue;
      }
      $draf[] = [
        'anggota_id' => $anggotaId,
        'nama' => $namaPerAnggota[$anggotaId] ?? '-',
        'tertinggi' => $pasangan[0] !== '' ? $pasangan[0] : $items[$anggotaId][0],
        'terendah' => $pasangan[1] !== '' ? $pasangan[1] : $items[$anggotaId][1],
        'pernah_disunting' => (bool) ($akhir[$anggotaId]->deskripsi_manual ?? false),
      ];
    }
    if ($draf === []) {
      return response()->json(['ok' => false, 'pesan' => 'AI tidak memberi hasil yang terbaca. Coba lagi.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI untuk ' . count($draf) . ' siswa siap'
        . ($dilewati > 0 ? " ({$dilewati} dilewati karena sudah dikirim)" : '')
        . '. Pilih yang ingin diterapkan.',
      'items' => $draf,
    ]);
  }

  /** Terapkan draf AI terpilih dari modal rapikan semua. */
  public function simpanDeskripsiAiSemua(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    if ($this->rombelSudahFinalisasi($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi wali kelas — deskripsi tidak dapat diubah lagi.'], 422);
    }
    if ($galat = $this->galatIndukPayung($pengampu)) {
      return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
    }
    // Daftar terpilih dikirim sebagai JSON (FormData tidak
    // membawa array bersarang).
    $mentah = (string) $request->input('items_json', '');
    $items = json_decode($mentah, true);
    if (!is_array($items) || $items === []) {
      // Keterangan panjang yang diterima membantu membedakan
      // daftar kosong dari kiriman yang terpotong server.
      return response()->json(['ok' => false, 'pesan' =>
        'Daftar terpilih tidak terbaca (diterima ' . strlen($mentah) . ' karakter). Coba lagi.'], 422);
    }
    $data = ['items' => $items];
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir] =
      $this->konteksKisi($pengampu);
    $tersimpan = 0;
    foreach ($data['items'] as $item) {
      $baris = $akhir[(int) $item['anggota_id']] ?? null;
      if (!$baris || $baris->status !== 'draf') {
        continue;
      }
      $tinggi = TeksCapaian::bersihkanKalimat((string) ($item['tertinggi'] ?? ''));
      $rendah = TeksCapaian::bersihkanKalimat((string) ($item['terendah'] ?? ''));
      if ($tinggi === '' && $rendah === '') {
        continue;
      }
      $baris->deskripsi_tertinggi = $tinggi !== '' ? $tinggi : null;
      $baris->deskripsi_terendah = $rendah !== '' ? $rendah : null;
      $baris->deskripsi = $this->gabungPasangan($baris->deskripsi_tertinggi, $baris->deskripsi_terendah);
      $baris->deskripsi_manual = true;
      $baris->save();
      $tersimpan++;
    }
    if ($tersimpan === 0) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak ada deskripsi yang diterapkan.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => "Deskripsi {$tersimpan} siswa diterapkan dari draf AI.",
    ]);
  }

  /** Reset deskripsi satu siswa kembali ke otomatis (tanda suntingan dicabut). */
  public function resetDeskripsi(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    // Pemanggil AJAX (tombol reset di Pratinjau) menerima
    // jawaban JSON berisi teks hasil susunan ulang; pemanggil
    // biasa tetap dialihkan dengan pesan kilat.
    $ajax = $request->ajax() || $request->expectsJson();
    if ($ajax) {
      if ($this->rombelSudahFinalisasi($pengampu)) {
        return response()->json(['ok' => false, 'pesan' => 'Rombel ini sudah difinalisasi wali kelas — deskripsi tidak dapat diatur ulang.'], 422);
      }
      if ($galat = $this->galatIndukPayung($pengampu)) {
        return response()->json(['ok' => false, 'pesan' => ucfirst($galat)], 422);
      }
    } else {
      if ($tolak = $this->tolakBilaRombelFinalisasi($pengampu, 'mengatur ulang deskripsi')) {
        return $tolak;
      }
      if ($tolak = $this->tolakBilaIndukPayung($pengampu, 'mengatur ulang deskripsi')) {
        return $tolak;
      }
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    $anggotaId = (int) $request->input('anggota_id');
    $baris = $akhir[$anggotaId] ?? null;
    if (!$baris) {
      return $ajax
        ? response()->json(['ok' => false, 'pesan' => 'Nilai akhir siswa ini belum ada. Isi nilai sumatifnya dulu.'], 422)
        : back()->with('error', 'Nilai akhir siswa ini belum ada. Isi nilai sumatifnya dulu.');
    }
    if ($baris->status !== 'draf') {
      return $ajax
        ? response()->json(['ok' => false, 'pesan' => 'Nilai siswa ini sudah dikirim dan tidak dapat direset.'], 422)
        : back()->with('error', 'Nilai siswa ini sudah dikirim dan tidak dapat direset.');
    }
    $komp = $this->komponenSiswa($nilai[$anggotaId] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
    [$skorItem, $items] = $this->itemCapaian($nilai[$anggotaId] ?? [], $penilaians, $targets);
    if ($skorItem !== []) {
      $tandaSiswa = [];
      foreach (($this->petaTanda($pengampu)[$anggotaId] ?? []) as $penilaianId => $tanda) {
        $tandaSiswa['p' . $penilaianId] = $tanda;
      }
      [$baris->deskripsi_tertinggi, $baris->deskripsi_terendah] =
        $this->susunPasanganDeskripsi($skorItem, $items, $tandaSiswa);
      $baris->deskripsi = $this->gabungPasangan($baris->deskripsi_tertinggi, $baris->deskripsi_terendah);
    }
    $baris->deskripsi_manual = false;
    $baris->save();

    if ($ajax) {
      return response()->json([
        'ok' => true,
        'pesan' => 'Deskripsi siswa direset ke susunan otomatis.',
        'tertinggi' => $baris->deskripsi_tertinggi,
        'terendah' => $baris->deskripsi_terendah,
        'manual' => false,
      ]);
    }

    return back()->with('success', 'Deskripsi siswa direset ke susunan otomatis.');
  }

}
