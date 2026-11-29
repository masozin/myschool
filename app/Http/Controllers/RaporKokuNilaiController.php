<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\RaporKokuKegiatan;
use App\Models\RaporKokuKegiatanTarget;
use App\Models\RaporKokuKelompok;
use App\Models\RaporKokuNilai;
use App\Models\RaporKokuTema;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporProfilDimensi;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * ERAPOR — Nilai Kokurikuler (Koordinator Projek).
 *
 * Guru yang ditunjuk operator sebagai koordinator kelompok
 * mengisi sendiri: tema, kegiatan, target dimensi/subdimensi,
 * nilai capaian per subdimensi (Berkembang/Cakap/Mahir), dan
 * deskripsi kokurikuler. Deskripsi final ditulis ke tabel
 * rapor_kokurikuler_narasi — tabel yang sama yang dibaca Rapor
 * Kelas & cetak rapor — gabungan semua kelompok/kegiatan siswa
 * pada semester itu.
 */
class RaporKokuNilaiController extends Controller
{
  private function semesterAktif(): ?Semester
  {
    return Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  private function ptkSaya(): ?Ptk
  {
    return Ptk::where('user_id', Auth::id())->first();
  }

  /** Kelompok hanya dapat dibuka koordinatornya sendiri. */
  private function muatKelompok(int $id): RaporKokuKelompok
  {
    $ptk = $this->ptkSaya();
    $kelompok = RaporKokuKelompok::with('koordinator')->findOrFail($id);
    if (!$ptk || (int) $kelompok->koordinator_ptk_id !== (int) $ptk->id) {
      abort(403, 'Kelompok ini bukan kelompok yang Anda koordinir.');
    }

    return $kelompok;
  }

  private function muatKegiatan(int $kegiatanId): RaporKokuKegiatan
  {
    $kegiatan = RaporKokuKegiatan::with('kelompok')->findOrFail($kegiatanId);
    $this->muatKelompok((int) $kegiatan->kelompok_id);

    return $kegiatan;
  }

  /** Anggota kelompok terurut nama siswa. */
  private function anggotaKelompok(RaporKokuKelompok $kelompok)
  {
    return $kelompok->anggota()
      ->with('anggotaRombel.siswa')
      ->get()
      ->map(fn ($ka) => $ka->anggotaRombel)
      ->filter()
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
  }

  public function index()
  {
    $semester = $this->semesterAktif();
    $ptk = $this->ptkSaya();
    $kelompoks = collect();
    if ($ptk && $semester) {
      $kelompoks = RaporKokuKelompok::withCount('anggota')
        ->withCount('kegiatan')
        ->where('koordinator_ptk_id', $ptk->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();
    }

    return view('content.rapor.koku-nilai-index', compact('semester', 'ptk', 'kelompoks'));
  }

  // ── Tema & Kegiatan ──────────────────────────────────────────

  public function kegiatan(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $temas = RaporKokuTema::where('sekolah_id', $kelompok->sekolah_id)
      ->orderBy('urutan')->orderBy('id')->get();
    $kegiatans = $kelompok->kegiatan()->with('tema')->withCount('target')->get();

    return view('content.rapor.koku-kegiatan', compact('kelompok', 'temas', 'kegiatans'));
  }

  public function storeTema(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $data = $request->validate(['nama' => ['required', 'string', 'max:200']]);
    RaporKokuTema::create([
      'sekolah_id' => $kelompok->sekolah_id,
      'nama' => $data['nama'],
    ]);

    return back()->with('success', 'Tema kokurikuler ditambahkan.');
  }

  public function destroyTema(int $kelompokId, int $temaId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    RaporKokuTema::where('sekolah_id', $kelompok->sekolah_id)->findOrFail($temaId)->delete();

    return back()->with('success', 'Tema dihapus. Kegiatan yang memakai tema ini tidak ikut terhapus.');
  }

  public function storeKegiatan(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:250'],
      'tema_id' => ['nullable', 'integer'],
      'tujuan' => ['nullable', 'string'],
    ]);
    RaporKokuKegiatan::create([
      'kelompok_id' => $kelompok->id,
      'tema_id' => $data['tema_id'] ?: null,
      'nama' => $data['nama'],
      'tujuan' => $data['tujuan'] ?? null,
      'urutan' => (int) $kelompok->kegiatan()->max('urutan') + 1,
    ]);

    return back()->with('success', 'Kegiatan ditambahkan. Lanjutkan dengan menetapkan target dimensinya.');
  }

  public function updateKegiatan(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:250'],
      'tema_id' => ['nullable', 'integer'],
      'tujuan' => ['nullable', 'string'],
    ]);
    $kegiatan->update([
      'tema_id' => $data['tema_id'] ?: null,
      'nama' => $data['nama'],
      'tujuan' => $data['tujuan'] ?? null,
    ]);

    return back()->with('success', 'Kegiatan diperbarui.');
  }

  public function destroyKegiatan(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kegiatan->delete();

    return back()->with('success', 'Kegiatan dihapus beserta target & nilainya.');
  }

  // ── Target dimensi per kegiatan ─────────────────────────────

  public function target(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompok = $kegiatan->kelompok;
    $dimensi = RaporProfilDimensi::with(['subdimensi' => fn ($q) => $q->orderBy('urutan')->orderBy('id')])
      ->orderBy('urutan')->orderBy('id')->get();
    $terpilih = $kegiatan->target()->pluck('subdimensi_id')->all();

    return view('content.rapor.koku-target', compact('kelompok', 'kegiatan', 'dimensi', 'terpilih'));
  }

  public function simpanTarget(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $dipilih = array_map('intval', (array) $request->input('subdimensi_ids', []));

    DB::transaction(function () use ($kegiatan, $dipilih) {
      RaporKokuKegiatanTarget::where('kegiatan_id', $kegiatan->id)
        ->whereNotIn('subdimensi_id', $dipilih)->delete();
      foreach ($dipilih as $subId) {
        RaporKokuKegiatanTarget::firstOrCreate([
          'kegiatan_id' => $kegiatan->id,
          'subdimensi_id' => $subId,
        ]);
      }
    });

    return back()->with('success', 'Target dimensi kegiatan disimpan.');
  }

  // ── Input nilai per subdimensi ──────────────────────────────

  public function nilai(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompok = $kegiatan->kelompok;
    $anggota = $this->anggotaKelompok($kelompok);
    $targets = $kegiatan->target()->with('subdimensi.dimensi')->get()
      ->sortBy(fn ($t) => ($t->subdimensi?->dimensi?->urutan ?? 99) * 100 + ($t->subdimensi?->urutan ?? 99))
      ->values();

    $nilai = [];
    foreach (RaporKokuNilai::where('kegiatan_id', $kegiatan->id)->get() as $n) {
      $nilai[$n->anggota_rombel_id][$n->subdimensi_id] = $n->predikat;
    }
    $predikatList = RaporKokuNilai::PREDIKAT;

    return view('content.rapor.koku-nilai-grid', compact(
      'kelompok', 'kegiatan', 'anggota', 'targets', 'nilai', 'predikatList'
    ));
  }

  public function simpanNilai(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompok = $kegiatan->kelompok;
    $anggota = $this->anggotaKelompok($kelompok);
    $targetIds = $kegiatan->target()->pluck('subdimensi_id')->all();
    $isian = (array) $request->input('nilai', []);

    DB::transaction(function () use ($kegiatan, $kelompok, $anggota, $targetIds, $isian) {
      foreach ($anggota as $a) {
        foreach ($targetIds as $subId) {
          $p = $isian[$a->id][$subId] ?? '';
          if (!in_array($p, RaporKokuNilai::PREDIKAT, true)) {
            RaporKokuNilai::where('kegiatan_id', $kegiatan->id)
              ->where('anggota_rombel_id', $a->id)
              ->where('subdimensi_id', $subId)->delete();
            continue;
          }
          RaporKokuNilai::updateOrCreate(
            [
              'kegiatan_id' => $kegiatan->id,
              'anggota_rombel_id' => $a->id,
              'subdimensi_id' => $subId,
            ],
            [
              'sekolah_id' => $kelompok->sekolah_id,
              'semester_id' => $kelompok->semester_id,
              'siswa_id' => $a->siswa_id,
              'predikat' => $p,
            ]
          );
        }
      }
    });

    return back()->with('success', 'Nilai kokurikuler disimpan.');
  }

  // ── Deskripsi kokurikuler ───────────────────────────────────

  public function deskripsi(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $narasi = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $kelompok->semester_id)
      ->pluck('narasi', 'anggota_rombel_id')->all();
    $kegiatans = $kelompok->kegiatan()->get();

    return view('content.rapor.koku-deskripsi', compact('kelompok', 'anggota', 'narasi', 'kegiatans'));
  }

  /**
   * Susun narasi satu siswa dari SEMUA nilai kokurikulernya
   * semester ini (lintas kelompok & kegiatan), pola printout:
   * kalimat pembuka menyebut nama kegiatan, lalu per dimensi
   * "ananda {predikat} dalam subdimensi …". Bila satu subdimensi
   * dinilai di beberapa kegiatan, predikat tertinggi yang dipakai.
   */
  private function susunNarasi(int $anggotaId, int $semesterId): ?string
  {
    $nilai = RaporKokuNilai::with('subdimensi.dimensi')
      ->where('anggota_rombel_id', $anggotaId)
      ->where('semester_id', $semesterId)->get();
    if ($nilai->isEmpty()) {
      return null;
    }
    $namaKegiatan = RaporKokuKegiatan::whereIn('id', $nilai->pluck('kegiatan_id')->unique()->all())
      ->orderBy('urutan')->orderBy('id')->pluck('nama')->all();

    $peringkat = ['Berkembang' => 1, 'Cakap' => 2, 'Mahir' => 3];
    $terbaik = [];
    foreach ($nilai as $n) {
      $subId = $n->subdimensi_id;
      if (!isset($terbaik[$subId]) || ($peringkat[$n->predikat] ?? 0) > ($peringkat[$terbaik[$subId]->predikat] ?? 0)) {
        $terbaik[$subId] = $n;
      }
    }

    $kalimat = ['Pada semester ini, ananda menunjukkan capaian yang baik dalam penguatan profil lulusan, yang ditunjukkan melalui kegiatan kokurikuler '
      . implode(', ', $namaKegiatan) . '.'];
    $perDimensi = [];
    foreach ($terbaik as $n) {
      if ($n->subdimensi && $n->subdimensi->dimensi) {
        $perDimensi[$n->subdimensi->dimensi->id]['dimensi'] = $n->subdimensi->dimensi;
        $perDimensi[$n->subdimensi->dimensi->id]['subs'][] = $n;
      }
    }
    uasort($perDimensi, fn ($a, $b) => ($a['dimensi']->urutan ?? 99) <=> ($b['dimensi']->urutan ?? 99));
    foreach ($perDimensi as $grup) {
      usort($grup['subs'], fn ($a, $b) => ($a->subdimensi->urutan ?? 99) <=> ($b->subdimensi->urutan ?? 99));
      $bagian = array_map(
        fn ($n) => strtolower($n->predikat) . ' dalam subdimensi ' . lcfirst($n->subdimensi->nama),
        $grup['subs']
      );
      $gabung = count($bagian) === 1
        ? $bagian[0]
        : implode(', ', array_slice($bagian, 0, -1)) . ', ' . end($bagian);
      $kalimat[] = 'Pada dimensi ' . lcfirst($grup['dimensi']->nama) . ", ananda {$gabung}.";
    }

    return implode(' ', $kalimat);
  }

  public function generateDeskripsi(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);

    $tersusun = 0;
    DB::transaction(function () use ($kelompok, $anggota, &$tersusun) {
      foreach ($anggota as $a) {
        $teks = $this->susunNarasi((int) $a->id, (int) $kelompok->semester_id);
        if ($teks === null) {
          continue;
        }
        RaporKokurikulerNarasi::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
          [
            'sekolah_id' => $kelompok->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'narasi' => $teks,
          ]
        );
        $tersusun++;
      }
    });

    if ($tersusun === 0) {
      return back()->with('error', 'Belum ada nilai kokurikuler untuk disusun menjadi deskripsi. Isi nilai dulu.');
    }

    return back()->with('success', "Deskripsi tersusun otomatis untuk {$tersusun} siswa. Periksa & sunting bila perlu, lalu Simpan.");
  }

  public function simpanDeskripsi(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $isian = (array) $request->input('narasi', []);

    foreach ($anggota as $a) {
      if (!array_key_exists($a->id, $isian)) {
        continue;
      }
      $teks = trim((string) $isian[$a->id]);
      RaporKokurikulerNarasi::updateOrCreate(
        ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
        [
          'sekolah_id' => $kelompok->sekolah_id,
          'siswa_id' => $a->siswa_id,
          'narasi' => $teks === '' ? null : $teks,
        ]
      );
    }

    return back()->with('success', 'Deskripsi kokurikuler disimpan. Narasi ini yang tampil di rapor siswa.');
  }
}
