<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporKktp;
use App\Models\RaporNilai;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPengaturan;
use App\Models\RaporPengaturanPengampu;
use App\Models\RaporPenilaian;
use App\Models\RaporTargetCapaian;
use App\Models\RaporTp;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
 * terkuat/terlemah terhadap batas/KKTP, boleh disunting guru.
 * Baris FINAL tidak dapat diubah.
 */
class RaporNilaiController extends Controller
{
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
    return Semester::where('is_active', true)->first()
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
    // Selalu hanya pengampu sendiri, apa pun peran lain yang melekat.
    return in_array($pengampu->ptk_id, $this->ptkSaya(), true);
  }

  private function muatPengampu(int $pengampuId): Pengampu
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'ptk', 'semester'])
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
      $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'ptk'])
        ->where('semester_id', $semester->id)
        ->whereIn('ptk_id', $this->ptkSaya())
        ->get()
        ->sortBy(fn ($p) => ($p->rombel?->nama_rombel ?? '') . ($p->mapping?->masterMapel?->nama ?? ''))
        ->values();
    }

    return view('content.rapor.nilai-index', compact('semester', 'pengampu'));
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

    $anggota = RombelAnggota::with('siswa')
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
   * pratinjau nilai akhir (gabungan rata keduanya).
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

  /** Simpan/hapus satu sel nilai; sel siswa FINAL dilewati. */
  private function upsertSel(
    Pengampu $pengampu, $anggotaMap, array $finalIds, int $anggotaId,
    string $jenis, ?int $tpId, ?int $targetId, ?int $penilaianId,
    $mentah, int &$tersimpan, int &$terkunci
  ): void {
    if (!isset($anggotaMap[$anggotaId])) {
      return;
    }
    if (in_array($anggotaId, $finalIds, true)) {
      $terkunci++;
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

  /** Halaman utama pengampu: PRATINJAU nilai (bukan tempat mengisi). */
  public function grid(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $ringkasan = [];
    foreach ($anggota as $a) {
      $ringkasan[$a->id] = $this->komponenSiswa($nilai[$a->id] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
    }

    return view('content.rapor.nilai-grid', compact(
      'pengampu', 'semester', 'semesterKe', 'fase', 'tps', 'anggota', 'nilai',
      'akhir', 'targets', 'penilaians', 'ringkasan', 'bobotSet'
    ));
  }

  public function gridSumatif(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    return view('content.rapor.nilai-sumatif', compact(
      'pengampu', 'semester', 'semesterKe', 'targets', 'penilaians', 'anggota', 'nilai'
    ));
  }

  public function simpanSumatif(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);
    $penilaians = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->get()->keyBy('id');

    $tersimpan = 0;
    $terkunci = 0;
    DB::transaction(function () use ($request, $pengampu, $finalIds, $penilaians, &$tersimpan, &$terkunci) {
      $anggotaMap = $this->anggotaMap($pengampu);
      foreach ((array) $request->input('nilai', []) as $anggotaId => $perPenilaian) {
        foreach ((array) $perPenilaian as $penilaianId => $mentah) {
          $p = $penilaians[(int) $penilaianId] ?? null;
          if (!$p) {
            continue;
          }
          $this->upsertSel($pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
            'sumatif', null, $p->target_id, (int) $penilaianId, $mentah, $tersimpan, $terkunci);
        }
      }
    });

    $pesan = "Nilai sumatif tersimpan ({$tersimpan} sel).";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} sel dilewati karena nilai akhirnya sudah FINAL.";
    }

    return back()->with('success', $pesan);
  }

  /**
   * Tambah satu penilaian sumatif: pilih target capaian yang ada,
   * atau buat target baru langsung dari modal yang sama.
   */
  public function storePenilaian(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $data = $request->validate([
      'target_id' => ['nullable', 'integer'],
      'target_baru_kode' => ['nullable', 'string', 'max:20'],
      'target_baru_teks' => ['nullable', 'string'],
      'batas' => ['nullable', 'numeric', 'min:0', 'max:100'],
      'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
    ]);

    $target = null;
    if (!empty($data['target_id'])) {
      $target = $targets->firstWhere('id', (int) $data['target_id']);
      if (!$target) {
        return back()->with('error', 'Target capaian yang dipilih tidak ditemukan untuk mapel/kelas/semester ini.');
      }
    } elseif (!empty($data['target_baru_teks'])) {
      $target = RaporTargetCapaian::create([
        'sekolah_id' => $pengampu->sekolah_id,
        'mapel_master_id' => $mapelMasterId,
        'tingkat' => (int) ($pengampu->rombel?->tingkat ?? 1),
        'semester_ke' => $semesterKe,
        'kode' => $data['target_baru_kode'] ?? null,
        'teks' => $data['target_baru_teks'],
        'urutan' => $targets->count(),
      ]);
    } else {
      return back()->with('error', 'Pilih target capaian dari daftar, atau isi teks target baru.');
    }

    RaporPenilaian::create([
      'sekolah_id' => $pengampu->sekolah_id,
      'semester_id' => $pengampu->semester_id,
      'pengampu_id' => $pengampu->id,
      'target_id' => $target->id,
      'target_teks' => $target->teks,
      'batas' => $data['batas'] ?? null,
      'bobot' => $data['bobot'],
      'urutan' => $penilaians->count(),
    ]);

    return back()->with('success', 'Penilaian sumatif ditambahkan. Kolom nilainya sudah muncul di tabel.');
  }

  public function updatePenilaian(Request $request, int $pengampuId, int $penilaianId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $penilaian = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->findOrFail($penilaianId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    $data = $request->validate([
      'target_id' => ['required', 'integer'],
      'batas' => ['nullable', 'numeric', 'min:0', 'max:100'],
      'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
    ]);
    $target = $targets->firstWhere('id', (int) $data['target_id']);
    if (!$target) {
      return back()->with('error', 'Target capaian yang dipilih tidak ditemukan untuk mapel/kelas/semester ini.');
    }
    $penilaian->update([
      'target_id' => $target->id,
      'target_teks' => $target->teks,
      'batas' => $data['batas'] ?? null,
      'bobot' => $data['bobot'],
    ]);

    return back()->with('success', 'Penilaian diperbarui.');
  }

  public function destroyPenilaian(int $pengampuId, int $penilaianId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $penilaian = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->findOrFail($penilaianId);
    DB::transaction(function () use ($penilaian) {
      RaporNilai::where('penilaian_id', $penilaian->id)->delete();
      $penilaian->delete();
    });

    return back()->with('success', 'Penilaian dan nilai-nilainya dihapus.');
  }

  public function gridSumatifAkhir(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    return view('content.rapor.nilai-sumatif-akhir', compact(
      'pengampu', 'semester', 'anggota', 'nilai'
    ));
  }

  public function simpanSumatifAkhir(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;
    $finalIds = $this->idFinal($mapelMasterId);

    $tersimpan = 0;
    $terkunci = 0;
    DB::transaction(function () use ($request, $pengampu, $finalIds, &$tersimpan, &$terkunci) {
      $anggotaMap = $this->anggotaMap($pengampu);
      foreach ((array) $request->input('sumatif_akhir', []) as $anggotaId => $mentah) {
        $this->upsertSel($pengampu, $anggotaMap, $finalIds, (int) $anggotaId,
          'sumatif_akhir', null, null, null, $mentah, $tersimpan, $terkunci);
      }
    });

    $pesan = "Nilai sumatif akhir tersimpan ({$tersimpan} sel).";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} sel dilewati karena nilai akhirnya sudah FINAL.";
    }

    return back()->with('success', $pesan);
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

  /** Ambang "sangat baik" + KKTP mapel dari pengaturan. */
  private function ambangDanKktp(Pengampu $pengampu, $mapelMasterId, string $fase, int $semesterKe): array
  {
    $pengaturan = RaporPengaturan::where('sekolah_id', $pengampu->sekolah_id)
      ->where('semester_id', $pengampu->semester_id)->first();
    $ambang = (float) ($pengaturan?->ambang_sangat_baik ?? 90);
    $kktpRow = RaporKktp::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('fase', $fase)
      ->where('semester_ke', $semesterKe)
      ->first();

    return [$ambang, $kktpRow ? (float) $kktpRow->kktp : null];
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
   * Tingkat deskripsi OTOMATIS dari ketercapaian nilai batas:
   * semua capaian mencapai batasnya (dan nilai akhir mencapai
   * ambang) → sangat baik; semua mencapai batas → baik; separuh
   * atau lebih mencapai → cukup; selain itu kurang. Tanpa capaian
   * ternilai, tingkat mengikuti nilai akhir terhadap ambang/KKTP.
   */
  private function tingkatOtomatis(array $n, $penilaians, $targets, ?float $kktp, float $ambang, ?float $na): string
  {
    [$skorItem, $items] = $this->itemCapaian($n, $penilaians, $targets);
    if ($items !== []) {
      $mencapai = 0;
      foreach ($items as $item) {
        $batas = $item->batas !== null ? (float) $item->batas : $kktp;
        if ($batas === null || $skorItem[$item->id] >= $batas) {
          $mencapai++;
        }
      }
      $total = count($items);
      if ($mencapai === $total) {
        return ($na !== null && $na >= $ambang) ? 'sangat_baik' : 'baik';
      }

      return ($mencapai * 2 >= $total) ? 'cukup' : 'kurang';
    }
    if ($na === null) {
      return 'baik';
    }
    if ($na >= $ambang) {
      return 'sangat_baik';
    }
    if ($kktp === null || $na >= $kktp) {
      return 'baik';
    }

    return $na >= 50 ? 'cukup' : 'kurang';
  }

  /**
   * Susun teks deskripsi mengikuti TINGKAT capaian terpilih:
   * sangat baik/baik/cukup memakai kalimat penguasaan atas capaian
   * terkuat; kurang menekankan penguatan atas capaian terlemah.
   * Kalimat "perlu penguatan" ditambah bila ada capaian di bawah
   * batasnya (atau terlemah) yang belum disebut.
   */
  private function susunDeskripsiTingkat(string $tingkat, array $skorItem, $items, ?float $kktp): ?string
  {
    $berisi = [];
    foreach ($items as $item) {
      if (isset($skorItem[$item->id])) {
        $berisi[] = ['tp' => $item, 'nilai' => $skorItem[$item->id]];
      }
    }
    if ($berisi === []) {
      return null;
    }
    usort($berisi, fn ($a, $b) => $b['nilai'] <=> $a['nilai']);
    $maks = $berisi[0]['nilai'];
    $min = $berisi[count($berisi) - 1]['nilai'];
    $terkuat = array_values(array_filter($berisi, fn ($b) => $b['nilai'] === $maks));
    $terlemah = array_values(array_filter($berisi, fn ($b) => $b['nilai'] === $min));
    $namaKuat = array_map(fn ($b) => $b['tp']->ringkasan, array_slice($terkuat, 0, 2));

    // Calon "perlu penguatan": capaian di bawah batas efektifnya;
    // bila tidak ada, capaian terlemah — selain yang sudah dipuji.
    $idKuat = array_map(fn ($b) => $b['tp']->id, $terkuat);
    $calon = [];
    foreach ($berisi as $b) {
      if (in_array($b['tp']->id, $idKuat, true)) {
        continue;
      }
      $batas = $b['tp']->batas ?? $kktp;
      if ($batas !== null && $b['nilai'] < (float) $batas) {
        $calon[] = $b;
      }
    }
    if ($calon === []) {
      foreach ($terlemah as $b) {
        if (!in_array($b['tp']->id, $idKuat, true)) {
          $calon[] = $b;
        }
      }
    }
    usort($calon, fn ($a, $b) => $a['nilai'] <=> $b['nilai']);
    $namaLemah = array_map(fn ($b) => $b['tp']->ringkasan, array_slice($calon, 0, 2));
    $kalimatKuatkan = $namaLemah !== []
      ? 'Perlu penguatan dalam ' . $this->gabungDaftar($namaLemah) . '.'
      : null;

    if ($tingkat === 'kurang') {
      $kalimat = ['Perlu penguatan dalam ' . $this->gabungDaftar(array_map(fn ($b) => $b['tp']->ringkasan, array_slice($terlemah, 0, 2))) . '.'];
      if (!in_array($terkuat[0]['tp']->id, array_map(fn ($b) => $b['tp']->id, $terlemah), true)) {
        $kalimat[] = 'Mulai menunjukkan perkembangan dalam ' . $terkuat[0]['tp']->ringkasan . '.';
      }

      return implode(' ', $kalimat);
    }

    $kata = match ($tingkat) {
      'sangat_baik' => 'sangat baik',
      'cukup' => 'cukup',
      default => 'baik',
    };
    $kalimat = ["Menunjukkan penguasaan yang {$kata} dalam " . $this->gabungDaftar($namaKuat) . '.'];
    if ($kalimatKuatkan !== null) {
      $kalimat[] = $kalimatKuatkan;
    }

    return implode(' ', $kalimat);
  }

  /**
   * Susun deskripsi capaian (pola printout): capaian terkuat →
   * "Menunjukkan penguasaan yang (sangat) baik dalam …", capaian
   * terlemah/di bawah batasnya → "Perlu penguatan dalam …".
   * Item dapat berupa TP, target, penilaian, atau objek sederhana
   * ber-atribut id/ringkasan/batas.
   */
  private function susunDeskripsi(array $skorPerItem, $items, ?float $kktp, float $ambangSangatBaik): ?string
  {
    $berisi = [];
    foreach ($items as $item) {
      if (isset($skorPerItem[$item->id])) {
        $berisi[] = ['tp' => $item, 'nilai' => $skorPerItem[$item->id]];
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
    $kata = $maks >= $ambangSangatBaik ? 'sangat baik' : 'baik';
    $kalimat[] = "Menunjukkan penguasaan yang {$kata} dalam " . $this->gabungDaftar($ringkasanKuat) . '.';

    $perlu = array_filter($berisi, function ($b) use ($min, $maks, $kktp) {
      if ($b['nilai'] === $maks) {
        return false; // capaian yang sama tidak dipuji sekaligus dikuatkan
      }
      // Batas per item (batas ketercapaian penilaian) didahulukan;
      // bila item tidak punya batas sendiri, pakai KKTP mapel.
      $batasItem = $b['tp']->batas ?? null;
      $batas = $batasItem !== null ? (float) $batasItem : $kktp;
      return $b['nilai'] === $min || ($batas !== null && $b['nilai'] < $batas);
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
    $data = $request->validate([
      'bobot_sumatif' => ['required', 'numeric', 'min:0', 'max:100'],
      'bobot_sumatif_akhir' => ['required', 'numeric', 'min:0', 'max:100'],
    ]);
    if ((float) $data['bobot_sumatif'] + (float) $data['bobot_sumatif_akhir'] <= 0) {
      return back()->with('error', 'Kedua bobot tidak boleh sama-sama nol.');
    }
    RaporPengaturanPengampu::updateOrCreate(
      ['pengampu_id' => $pengampu->id],
      $data
    );

    return back()->with('success', 'Bobot nilai disimpan: sumatif '
      . rtrim(rtrim(number_format((float) $data['bobot_sumatif'], 2, '.', ''), '0'), '.')
      . ' : sumatif akhir '
      . rtrim(rtrim(number_format((float) $data['bobot_sumatif_akhir'], 2, '.', ''), '0'), '.') . '.');
  }

  /** Halaman tersendiri: nilai akhir & deskripsi capaian. */
  public function gridDeskripsi(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    [$ambang, $kktp] = $this->ambangDanKktp($pengampu, $mapelMasterId, $fase, $semesterKe);
    $tingkatAuto = [];
    foreach ($anggota as $a) {
      $komp = $this->komponenSiswa($nilai[$a->id] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
      $tingkatAuto[$a->id] = $this->tingkatOtomatis(
        $nilai[$a->id] ?? [], $penilaians, $targets, $kktp, $ambang,
        $komp['na'] !== null ? (float) round($komp['na']) : null
      );
    }

    return view('content.rapor.nilai-deskripsi', compact(
      'pengampu', 'semester', 'semesterKe', 'fase', 'anggota', 'akhir', 'bobotSet', 'tingkatAuto'
    ));
  }

  /**
   * Tombol Kirim: kunci salinan nilai akhir pengampu ini —
   * semua baris draf menjadi FINAL (tidak dapat diubah lagi;
   * pembukaan kunci lewat Rapor Kelas oleh admin/operator).
   */
  public function kirim(int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    $terkirim = RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'draf')
      ->whereNotNull('nilai_akhir')
      ->update([
        'status' => 'final',
        'difinalkan_oleh' => Auth::id(),
        'difinalkan_pada' => now(),
      ]);

    if ($terkirim === 0) {
      return back()->with('error', 'Belum ada nilai akhir berstatus draf untuk dikirim. Hitung nilai akhir dulu.');
    }

    return back()->with('success', "Nilai terkirim & terkunci untuk {$terkirim} siswa. Nilai tidak dapat diubah lagi; pembukaan kunci lewat Rapor Kelas oleh admin/operator.");
  }

  public function hitung(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);

    [$ambang, $kktp] = $this->ambangDanKktp($pengampu, $mapelMasterId, $fase, $semesterKe);
    $susunUlang = $request->boolean('susun_ulang');

    $terhitung = 0;
    DB::transaction(function () use (
      $pengampu, $anggota, $nilai, $tps, $targets, $penilaians, $bobotSet, $mapelMasterId,
      $ambang, $kktp, $susunUlang, &$terhitung
    ) {
      foreach ($anggota as $a) {
        // Nilai akhir MURNI dari sumatif: rerata tertimbang bobot
        // penilaian digabung rata dengan sumatif akhir.
        $komp = $this->komponenSiswa($nilai[$a->id] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
        if ($komp['na'] === null) {
          continue;
        }
        $na = (float) round($komp['na']);

        $baris = RaporNilaiAkhir::firstOrNew([
          'anggota_rombel_id' => $a->id,
          'mapel_master_id' => $mapelMasterId,
        ]);
        if ($baris->status === 'final') {
          continue;
        }
        $baris->sekolah_id = $pengampu->sekolah_id;
        $baris->semester_id = $pengampu->semester_id;
        $baris->siswa_id = $a->siswa_id;
        $baris->pengampu_id = $pengampu->id;
        $baris->nilai_akhir = $na;
        // Tingkat deskripsi: pilihan manual guru dipertahankan;
        // selain itu dihitung otomatis dari ketercapaian batas.
        $tingkatLama = $baris->tingkat_deskripsi;
        if ($baris->deskripsi_manual && $tingkatLama) {
          $tingkat = $tingkatLama;
        } else {
          $tingkat = $this->tingkatOtomatis($nilai[$a->id] ?? [], $penilaians, $targets, $kktp, $ambang, $na);
          $baris->deskripsi_manual = false;
        }
        $baris->tingkat_deskripsi = $tingkat;
        if ($susunUlang || empty($baris->deskripsi) || $tingkat !== $tingkatLama) {
          [$skorItem, $items] = $this->itemCapaian($nilai[$a->id] ?? [], $penilaians, $targets);
          if ($skorItem !== []) {
            $baris->deskripsi = $this->susunDeskripsiTingkat($tingkat, $skorItem, $items, $kktp);
          } else {
            $perTp = [];
            foreach (($nilai[$a->id]['F'] ?? []) as $tpId => $v) {
              $perTp[$tpId] = (float) $v;
            }
            $baris->deskripsi = $this->susunDeskripsi($perTp, $tps, $kktp, $ambang);
          }
        }
        $baris->save();
        $terhitung++;
      }
    });

    return back()->with('success', "Nilai akhir dihitung untuk {$terhitung} siswa, murni dari nilai sumatif (tertimbang bobot penilaian) + sumatif akhir. Tingkat & deskripsinya dapat diatur di halaman Deskripsi & Nilai Akhir.");
  }

  /**
   * Simpan pengaturan deskripsi (halaman Deskripsi & Nilai Akhir):
   * pilihan tingkat radio + teks deskripsi. Nilai akhir TIDAK
   * diubah di sini. Mengubah tingkat menyusun ulang teks dari
   * tingkat baru; tingkat yang berbeda dari otomatis ditandai
   * manual agar tidak ditimpa hitung ulang.
   */
  public function simpanAkhir(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    [$ambang, $kktp] = $this->ambangDanKktp($pengampu, $mapelMasterId, $fase, $semesterKe);
    $tingkatSah = ['sangat_baik', 'baik', 'cukup', 'kurang'];

    $tersimpan = 0;
    foreach ((array) $request->input('akhir', []) as $anggotaId => $isi) {
      $baris = $akhir[(int) $anggotaId] ?? null;
      if (!$baris || $baris->status !== 'draf') {
        continue;
      }
      $komp = $this->komponenSiswa($nilai[(int) $anggotaId] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
      $auto = $this->tingkatOtomatis(
        $nilai[(int) $anggotaId] ?? [], $penilaians, $targets, $kktp, $ambang,
        $komp['na'] !== null ? (float) round($komp['na']) : null
      );
      $pilihan = $request->input("tingkat.{$anggotaId}");
      if (!in_array($pilihan, $tingkatSah, true)) {
        $pilihan = $baris->tingkat_deskripsi ?? $auto;
      }
      if ($pilihan !== $baris->tingkat_deskripsi) {
        // Tingkat berubah: susun ulang teks mengikuti tingkat baru
        // (bila penyusunan menghasilkan teks; selain itu pakai
        // teks kiriman apa adanya).
        [$skorItem, $items] = $this->itemCapaian($nilai[(int) $anggotaId] ?? [], $penilaians, $targets);
        $teksBaru = $skorItem !== []
          ? $this->susunDeskripsiTingkat($pilihan, $skorItem, $items, $kktp)
          : null;
        $baris->deskripsi = $teksBaru ?? (($isi['deskripsi'] ?? '') === '' ? null : $isi['deskripsi']);
      } else {
        $baris->deskripsi = ($isi['deskripsi'] ?? '') === '' ? null : $isi['deskripsi'];
      }
      $baris->tingkat_deskripsi = $pilihan;
      $baris->deskripsi_manual = $pilihan !== $auto;
      $baris->save();
      $tersimpan++;
    }

    return back()->with('success', "Pengaturan deskripsi tersimpan untuk {$tersimpan} siswa.");
  }

  /** Reset tingkat & deskripsi satu siswa kembali ke otomatis. */
  public function resetDeskripsi(Request $request, int $pengampuId)
  {
    $pengampu = $this->muatPengampu($pengampuId);
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets, $penilaians, $bobotSet] =
      $this->konteksKisi($pengampu);
    [$ambang, $kktp] = $this->ambangDanKktp($pengampu, $mapelMasterId, $fase, $semesterKe);

    $anggotaId = (int) $request->input('anggota_id');
    $baris = $akhir[$anggotaId] ?? null;
    if (!$baris) {
      return back()->with('error', 'Nilai akhir siswa ini belum ada. Tekan Hitung dulu.');
    }
    if ($baris->status !== 'draf') {
      return back()->with('error', 'Nilai siswa ini sudah FINAL dan tidak dapat direset.');
    }
    $komp = $this->komponenSiswa($nilai[$anggotaId] ?? [], $penilaians, $bobotSet['sumatif'], $bobotSet['sumatif_akhir']);
    $auto = $this->tingkatOtomatis(
      $nilai[$anggotaId] ?? [], $penilaians, $targets, $kktp, $ambang,
      $komp['na'] !== null ? (float) round($komp['na']) : null
    );
    [$skorItem, $items] = $this->itemCapaian($nilai[$anggotaId] ?? [], $penilaians, $targets);
    $baris->tingkat_deskripsi = $auto;
    $baris->deskripsi_manual = false;
    if ($skorItem !== []) {
      $baris->deskripsi = $this->susunDeskripsiTingkat($auto, $skorItem, $items, $kktp);
    }
    $baris->save();

    return back()->with('success', 'Tingkat & deskripsi siswa direset ke otomatis.');
  }

}
