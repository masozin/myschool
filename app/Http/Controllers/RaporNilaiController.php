<?php

namespace App\Http\Controllers;

use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporKktp;
use App\Models\RaporNilai;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPengaturan;
use App\Models\RaporTargetCapaian;
use App\Models\RaporTp;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Input Nilai Rapor (eRapor Fase 1B).
 *
 * Guru mengisi nilai untuk pengampu yang diampunya di semester
 * aktif: formatif per TP (catatan pemantauan, tidak masuk nilai
 * rapor), sumatif per target capaian, dan sumatif akhir (SAS).
 * Nilai akhir dihitung MURNI dari sumatif sesuai aturan Kurikulum
 * Merdeka; deskripsi capaian disusun otomatis dari target
 * terkuat/terlemah terhadap KKTP (pola printout rapor), lalu
 * boleh disunting guru. Baris yang sudah FINAL (dikunci wali
 * kelas/operator di tahap finalisasi) tidak dapat diubah di sini.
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

  /** Konteks bersama halaman kisi: pengampu + TP + anggota + nilai tersimpan. */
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

    // Target capaian untuk sumatif (Perbaikan #3): per mapel +
    // tingkat rombel ini + semester berjalan.
    $targets = RaporTargetCapaian::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('tingkat', $tingkat)
      ->where('semester_ke', $semesterKe)
      ->orderBy('urutan')->orderBy('id')
      ->get();

    $anggota = RombelAnggota::with('siswa')
      ->where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)
      ->get()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();

    // nilai[anggotaId]['F'][tpId] / ['S'][targetId] / ['S0'] (sumatif
    // lama tanpa target) / ['SA']
    $nilai = [];
    foreach (RaporNilai::where('pengampu_id', $pengampu->id)->get() as $n) {
      if ($n->jenis === 'formatif') {
        $nilai[$n->anggota_rombel_id]['F'][$n->tp_id] = $n->nilai;
      } elseif ($n->jenis === 'sumatif') {
        if ($n->target_id) {
          $nilai[$n->anggota_rombel_id]['S'][$n->target_id] = $n->nilai;
        } else {
          $nilai[$n->anggota_rombel_id]['S0'] = $n->nilai;
        }
      } else {
        $nilai[$n->anggota_rombel_id]['SA'] = $n->nilai;
      }
    }

    $akhir = [];
    foreach (RaporNilaiAkhir::where('mapel_master_id', $mapelMasterId)
      ->whereIn('anggota_rombel_id', $anggota->pluck('id'))->get() as $na) {
      $akhir[$na->anggota_rombel_id] = $na;
    }

    return [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets];
  }

  public function grid(int $pengampuId)
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'ptk', 'semester'])
      ->findOrFail($pengampuId);
    if (!$this->bolehLihat($pengampu)) {
      abort(403, 'Pengampu ini bukan milik Anda.');
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets] =
      $this->konteksKisi($pengampu);
    $adaSumatifUmum = collect($nilai)->contains(fn ($n) => isset($n['S0']));

    return view('content.rapor.nilai-grid', compact(
      'pengampu', 'semester', 'semesterKe', 'fase', 'tps', 'anggota', 'nilai', 'akhir', 'targets', 'adaSumatifUmum'
    ));
  }

  public function simpan(Request $request, int $pengampuId)
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['mapping', 'rombel'])->findOrFail($pengampuId);
    if (!$this->bolehLihat($pengampu)) {
      abort(403, 'Pengampu ini bukan milik Anda.');
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;

    $finalIds = RaporNilaiAkhir::where('mapel_master_id', $mapelMasterId)
      ->where('status', 'final')
      ->pluck('anggota_rombel_id')->all();

    $tersimpan = 0;
    $terkunci = 0;
    DB::transaction(function () use ($request, $pengampu, $finalIds, &$tersimpan, &$terkunci) {
      $anggotaMap = RombelAnggota::where('rombel_id', $pengampu->rombel_id)
        ->where('semester_id', $pengampu->semester_id)
        ->pluck('siswa_id', 'id');

      $upsert = function (int $anggotaId, string $jenis, ?int $tpId, $mentah, ?int $targetId = null) use (
        $pengampu, $anggotaMap, $finalIds, &$tersimpan, &$terkunci
      ) {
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
      };

      foreach ((array) $request->input('formatif', []) as $anggotaId => $perTp) {
        foreach ((array) $perTp as $tpId => $mentah) {
          $upsert((int) $anggotaId, 'formatif', (int) $tpId, $mentah);
        }
      }
      foreach ((array) $request->input('sumatif', []) as $anggotaId => $mentah) {
        $upsert((int) $anggotaId, 'sumatif', null, $mentah);
      }
      foreach ((array) $request->input('sumatif_target', []) as $anggotaId => $perTarget) {
        foreach ((array) $perTarget as $targetId => $mentah) {
          $upsert((int) $anggotaId, 'sumatif', null, $mentah, (int) $targetId);
        }
      }
      foreach ((array) $request->input('sumatif_akhir', []) as $anggotaId => $mentah) {
        $upsert((int) $anggotaId, 'sumatif_akhir', null, $mentah);
      }
    });

    $pesan = "Nilai tersimpan ({$tersimpan} sel).";
    if ($terkunci > 0) {
      $pesan .= " {$terkunci} sel dilewati karena nilai akhirnya sudah FINAL.";
    }

    return back()->with('success', $pesan);
  }

  /** Gabung daftar ringkasan menjadi rangkaian kalimat: "a, b, dan c". */
  private function gabungDaftar(array $items): string
  {
    if (count($items) <= 1) {
      return (string) ($items[0] ?? '');
    }
    $terakhir = array_pop($items);

    return implode(', ', $items) . ', dan ' . $terakhir;
  }

  /**
   * Susun deskripsi capaian dari nilai per TP (pola printout):
   * TP terkuat → "Menunjukkan penguasaan yang (sangat) baik dalam …",
   * TP terlemah/di bawah KKTP → "Perlu penguatan dalam …".
   */
  private function susunDeskripsi(array $rataPerTp, $tps, ?float $kktp, float $ambangSangatBaik): ?string
  {
    $berisi = [];
    foreach ($tps as $tp) {
      if (isset($rataPerTp[$tp->id])) {
        $berisi[] = ['tp' => $tp, 'nilai' => $rataPerTp[$tp->id]];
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
      // Batas per item (batas ketercapaian target capaian) didahulukan;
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

  public function hitung(Request $request, int $pengampuId)
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['rombel', 'mapping', 'semester'])->findOrFail($pengampuId);
    if (!$this->bolehLihat($pengampu)) {
      abort(403, 'Pengampu ini bukan milik Anda.');
    }
    [$semester, $semesterKe, $fase, $mapelMasterId, $tps, $anggota, $nilai, $akhir, $targets] =
      $this->konteksKisi($pengampu);

    $pengaturan = RaporPengaturan::where('sekolah_id', $pengampu->sekolah_id)
      ->where('semester_id', $pengampu->semester_id)->first();
    $ambang = (float) ($pengaturan?->ambang_sangat_baik ?? 90);
    $kktpRow = RaporKktp::where('sekolah_id', $pengampu->sekolah_id)
      ->where('mapel_master_id', $mapelMasterId)
      ->where('fase', $fase)
      ->where('semester_ke', $semesterKe)
      ->first();
    $kktp = $kktpRow ? (float) $kktpRow->kktp : null;
    $susunUlang = $request->boolean('susun_ulang');

    $terhitung = 0;
    DB::transaction(function () use (
      $pengampu, $anggota, $nilai, $tps, $targets, $mapelMasterId,
      $ambang, $kktp, $susunUlang, &$terhitung
    ) {
      foreach ($anggota as $a) {
        $perTp = [];
        foreach (($nilai[$a->id]['F'] ?? []) as $tpId => $v) {
          $perTp[$tpId] = (float) $v;
        }
        // Nilai akhir MURNI dari sumatif (keputusan sesuai aturan
        // Kurikulum Merdeka): rata-rata nilai per target capaian +
        // sumatif umum lama (bila ada) + sumatif akhir. Nilai
        // formatif TIDAK ikut dihitung — ia hanya catatan
        // pemantauan proses belajar.
        $perTarget = [];
        foreach (($nilai[$a->id]['S'] ?? []) as $targetId => $v) {
          $perTarget[$targetId] = (float) $v;
        }
        $sumatifBagian = array_values($perTarget);
        if (isset($nilai[$a->id]['S0'])) {
          $sumatifBagian[] = (float) $nilai[$a->id]['S0'];
        }
        if (isset($nilai[$a->id]['SA'])) {
          $sumatifBagian[] = (float) $nilai[$a->id]['SA'];
        }
        if ($sumatifBagian === []) {
          continue;
        }
        $na = (float) round(array_sum($sumatifBagian) / count($sumatifBagian));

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
        if ($susunUlang || empty($baris->deskripsi)) {
          // Deskripsi terutama dari capaian target (sumatif); bila
          // tidak ada nilai target, jatuh ke capaian TP (formatif).
          $baris->deskripsi = $perTarget !== []
            ? $this->susunDeskripsi($perTarget, $targets, $kktp, $ambang)
            : $this->susunDeskripsi($perTp, $tps, $kktp, $ambang);
        }
        $baris->save();
        $terhitung++;
      }
    });

    return back()->with('success', "Nilai akhir dihitung untuk {$terhitung} siswa, murni dari nilai sumatif per target capaian + sumatif akhir. Periksa & sunting deskripsinya di tabel Nilai Akhir di bawah kisi.");
  }

  /** Simpan suntingan nilai akhir & deskripsi (hanya baris berstatus draf). */
  public function simpanAkhir(Request $request, int $pengampuId)
  {
    $this->pastikanAkses();
    $pengampu = Pengampu::with(['mapping'])->findOrFail($pengampuId);
    if (!$this->bolehLihat($pengampu)) {
      abort(403, 'Pengampu ini bukan milik Anda.');
    }
    $mapelMasterId = $pengampu->mapping?->mapel_master_id;

    $tersimpan = 0;
    foreach ((array) $request->input('akhir', []) as $anggotaId => $isi) {
      $baris = RaporNilaiAkhir::where('anggota_rombel_id', (int) $anggotaId)
        ->where('mapel_master_id', $mapelMasterId)
        ->where('status', 'draf')
        ->first();
      if (!$baris) {
        continue;
      }
      $baris->nilai_akhir = ($isi['nilai'] ?? '') === '' ? null : max(0, min(100, (float) $isi['nilai']));
      $baris->deskripsi = ($isi['deskripsi'] ?? '') === '' ? null : $isi['deskripsi'];
      $baris->save();
      $tersimpan++;
    }

    return back()->with('success', "Nilai akhir & deskripsi tersimpan untuk {$tersimpan} siswa.");
  }
}
