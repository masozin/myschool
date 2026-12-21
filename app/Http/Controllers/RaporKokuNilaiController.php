<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\JawabAjax;

use App\Models\AiPengaturan;
use App\Models\Ptk;
use App\Models\RaporKokuKegiatan;
use App\Models\RaporKokuKegiatanTarget;
use App\Models\RaporKokuKelompok;
use App\Models\RaporKokuNilai;
use App\Models\RaporKokuTema;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporProfilDimensi;
use App\Models\RombelAnggota;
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
  use JawabAjax;

  private function semesterAktif(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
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
    // Kelompok sekolah lain tidak dibuka walau data lama
    // menunjuk PTK ini sebagai koordinatornya.
    if (!$ptk || (int) $kelompok->sekolah_id !== (int) $ptk->sekolah_id) {
      abort(404);
    }
    if ((int) $kelompok->koordinator_ptk_id !== (int) $ptk->id) {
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
      ->with(['anggotaRombel.siswa', 'anggotaRombel.siswa.registrasiTerbaru'])
      ->get()
      ->map(fn ($ka) => $ka->anggotaRombel)
      ->filter()
      // Siswa yang sudah tidak aktif (registrasi terakhir bukan
      // 'aktif') tidak ditampilkan dan tidak dinilai lagi di
      // kelompok ini; nilai & deskripsi tersimpan tetap tercetak.
      ->reject(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;
        return $status !== null && $status !== 'aktif';
      })
      ->sortBy(fn ($a) => $a->siswa?->nama_siswa ?? '')
      ->values();
  }

  /**
   * Peta anggota (id => true) yang rombelnya SUDAH difinalisasi
   * wali kelas — isian kokurikuler mereka terkunci (aturan
   * pemilik 2026-12-03: sesudah finalisasi semua jalur isian
   * rapor terkunci; Buka Kunci wali kelas/Admin membukanya lagi).
   * Kelompok kokurikuler dapat lintas rombel, jadi kuncinya
   * per siswa, bukan per kelompok.
   */
  private function anggotaTerkunciFinalisasi($anggota): array
  {
    $final = RaporFinalisasiRombel::whereIn(
      'rombel_id',
      $anggota->pluck('rombel_id')->unique()->all()
    )->get();
    $setFinal = $final->map(fn ($x) => $x->rombel_id . ':' . $x->semester_id)->flip()->all();
    $terkunci = [];
    foreach ($anggota as $a) {
      if (isset($setFinal[$a->rombel_id . ':' . $a->semester_id])) {
        $terkunci[$a->id] = true;
      }
    }

    return $terkunci;
  }

  /**
   * Syarat hitung label jumlah anggota di daftar kelompok:
   * hanya siswa aktif (registrasi terakhir 'aktif' atau belum
   * punya registrasi sama sekali) — sama seperti saringan
   * anggotaKelompok(), supaya label sama dengan isi halaman
   * penilaiannya.
   */
  private function saringHitungAktif($q)
  {
    return $q->whereHas('anggotaRombel.siswa', fn ($q2) => $q2
      ->where(fn ($q3) => $q3->whereDoesntHave('registrasiTerbaru')
        ->orWhereHas('registrasiTerbaru', fn ($q4) => $q4->where('status', 'aktif'))));
  }

  public function index()
  {
    $semester = $this->semesterAktif();
    $ptk = $this->ptkSaya();
    $kelompoks = collect();
    if ($ptk && $semester) {
      $kelompoks = RaporKokuKelompok::withCount(['anggota' => fn ($q) => $this->saringHitungAktif($q)])
        ->withCount('kegiatan')
        ->where('sekolah_id', $ptk->sekolah_id)
        ->where('koordinator_ptk_id', $ptk->id)
        ->where('semester_id', $semester->id)
        ->orderBy('nama')->get();
    }

    // Semester lama (mis. hasil Migrasi eRapor) tidak punya
    // kelompok — tampilkan deskripsi kokurikuler tersimpan sebagai
    // daftar baca-saja supaya hasil semester itu tetap terperiksa.
    $narasiList = collect();
    if ($ptk && $kelompoks->isEmpty() && $semester) {
      // Daftar lama hanya sekolah guru ini.
      $narasi = RaporKokurikulerNarasi::with('siswa')
        ->where('sekolah_id', $ptk->sekolah_id)
        ->where('semester_id', $semester->id)->get();
      if ($narasi->isNotEmpty()) {
        $rombelPerSiswa = RombelAnggota::with('rombel')
          ->where('sekolah_id', $ptk->sekolah_id)
          ->where('semester_id', $semester->id)
          ->whereIn('siswa_id', $narasi->pluck('siswa_id')->all())
          ->get()->keyBy('siswa_id');
        $narasiList = $narasi->map(fn ($n) => [
          'siswa' => $n->siswa?->nama_siswa ?? '-',
          'rombel' => $rombelPerSiswa[$n->siswa_id]?->rombel?->nama_rombel ?? '-',
          'narasi' => $n->narasi,
        ])->sort(fn ($a, $b) => strcmp($a['rombel'], $b['rombel']) ?: strcmp($a['siswa'], $b['siswa']))
          ->values();
      }
    }

    return view('content.rapor.koku-nilai-index', compact('semester', 'ptk', 'kelompoks', 'narasiList'));
  }

  // ── Tema & Kegiatan ──────────────────────────────────────────


  /**
   * Kelompok terkunci untuk perubahan struktur (hapus kegiatan):
   * ada anggota dari rombel yang sudah difinalisasi pada
   * semester kelompok ini.
   */
  private function kelompokTerkunciStruktur(RaporKokuKelompok $kelompok): bool
  {
    $rombelIds = RombelAnggota::whereIn('id', $kelompok->anggota()->pluck('anggota_rombel_id')->all())
      ->pluck('rombel_id')->unique()->all();
    if ($rombelIds === []) {
      return false;
    }

    return RaporFinalisasiRombel::whereIn('rombel_id', $rombelIds)
      ->where('semester_id', $kelompok->semester_id)->exists();
  }

  public function kegiatan(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $temas = RaporKokuTema::where('sekolah_id', $kelompok->sekolah_id)
      ->orderBy('urutan')->orderBy('id')->get();
    $kegiatans = $kelompok->kegiatan()->with('tema')->withCount('target')->get();

    $kelompokTerkunci = $this->kelompokTerkunciStruktur($kelompok);

    return view('content.rapor.koku-kegiatan', compact('kelompok', 'temas', 'kegiatans', 'kelompokTerkunci'));
  }

  public function storeTema(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $data = $request->validate(['nama' => ['required', 'string', 'max:200']]);
    RaporKokuTema::create([
      'sekolah_id' => $kelompok->sekolah_id,
      'nama' => $data['nama'],
    ]);

    return $this->jawabAjax($request, true, 'Tema kokurikuler ditambahkan.');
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
      'tujuan' => ['nullable', 'string', 'max:500'],
    ]);
    if (!empty($data['tema_id'])) {
      RaporKokuTema::where('sekolah_id', $kelompok->sekolah_id)->findOrFail($data['tema_id']);
    }
    RaporKokuKegiatan::create([
      'kelompok_id' => $kelompok->id,
      'tema_id' => $data['tema_id'] ?: null,
      'nama' => $data['nama'],
      'tujuan' => isset($data['tujuan']) ? (TeksCapaian::bersihkanKalimat($data['tujuan']) ?: null) : null,
      'urutan' => (int) $kelompok->kegiatan()->max('urutan') + 1,
    ]);

    return $this->jawabAjax($request, true, 'Kegiatan ditambahkan. Lanjutkan dengan menetapkan target dimensinya.');
  }

  public function updateKegiatan(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $data = $request->validate([
      'nama' => ['required', 'string', 'max:250'],
      'tema_id' => ['nullable', 'integer'],
      'tujuan' => ['nullable', 'string', 'max:500'],
    ]);
    if (!empty($data['tema_id'])) {
      RaporKokuTema::where('sekolah_id', $kegiatan->kelompok->sekolah_id)->findOrFail($data['tema_id']);
    }
    $kegiatan->update([
      'tema_id' => $data['tema_id'] ?: null,
      'nama' => $data['nama'],
      'tujuan' => isset($data['tujuan']) ? (TeksCapaian::bersihkanKalimat($data['tujuan']) ?: null) : null,
    ]);

    return $this->jawabAjax($request, true, 'Kegiatan diperbarui.');
  }

  public function destroyKegiatan(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompok = $this->muatKelompok((int) $kegiatan->kelompok_id);
    if ($this->kelompokTerkunciStruktur($kelompok)) {
      return back()->with('error', 'Kegiatan ini tidak bisa dihapus: kelompoknya memiliki anggota dari rombel yang rapornya sudah difinalisasi, dan menghapus kegiatan akan menghapus nilai kokurikuler siswanya. Buka kunci finalisasi rombel terkait dulu bila memang harus dihapus.');
    }
    $anggotaBernilai = RaporKokuNilai::where('kegiatan_id', $kegiatan->id)
      ->pluck('anggota_rombel_id')->all();
    $kegiatan->delete();
    RaporKokurikulerNarasi::tandaiNilaiBerubah($anggotaBernilai, (int) $kelompok->semester_id);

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

    $kelompokTerkunci = $this->kelompokTerkunciStruktur($kelompok);

    return view('content.rapor.koku-target', compact('kelompok', 'kegiatan', 'dimensi', 'terpilih', 'kelompokTerkunci'));
  }

  public function simpanTarget(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompokTarget = $kegiatan->kelompok;
    if ($kelompokTarget && $this->kelompokTerkunciStruktur($kelompokTarget)) {
      return $this->jawabAjax($request, false, 'Target kegiatan ini tidak bisa diubah: ada rombel anggota kelompoknya yang sudah difinalisasi. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait lebih dulu.');
    }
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

    return $this->jawabAjax($request, true, 'Target dimensi kegiatan disimpan.');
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
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    return view('content.rapor.koku-nilai-grid', compact(
      'kelompok', 'kegiatan', 'anggota', 'targets', 'nilai', 'predikatList', 'terkunci'
    ));
  }

  public function simpanNilai(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $kelompok = $kegiatan->kelompok;
    $anggota = $this->anggotaKelompok($kelompok);
    $targetIds = $kegiatan->target()->pluck('subdimensi_id')->all();
    $isian = (array) $request->input('nilai', []);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    if ($anggota->isNotEmpty() && count($terkunci) >= $anggota->count()) {
      return $this->jawabAjax($request, false, 'Semua siswa pada kegiatan ini berasal dari rombel yang sudah difinalisasi — nilai kokurikuler tidak dapat diubah lagi.');
    }

    // Nilai lama per sel, untuk menandai deskripsi manual yang
    // nilainya benar-benar berubah (lencana 'Nilai Berubah').
    $nilaiLama = [];
    foreach (RaporKokuNilai::where('kegiatan_id', $kegiatan->id)->get() as $n) {
      $nilaiLama[$n->anggota_rombel_id][$n->subdimensi_id] = $n->predikat;
    }
    $berubah = [];
    DB::transaction(function () use ($kegiatan, $kelompok, $anggota, $targetIds, $isian, $terkunci, $nilaiLama, &$berubah) {
      foreach ($anggota as $a) {
        if (isset($terkunci[$a->id])) {
          continue;
        }
        foreach ($targetIds as $subId) {
          $p = $isian[$a->id][$subId] ?? '';
          $pBaru = in_array($p, RaporKokuNilai::PREDIKAT, true) ? $p : null;
          if (($nilaiLama[$a->id][$subId] ?? null) !== $pBaru) {
            $berubah[] = (int) $a->id;
          }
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

    $this->susunDeskripsiOtomatis($kelompok, $anggota, $terkunci);
    RaporKokurikulerNarasi::tandaiNilaiBerubah($berubah, (int) $kelompok->semester_id);

    $pesan = 'Nilai kokurikuler disimpan, deskripsi tersusun otomatis.';
    if ($terkunci !== []) {
      $pesan .= ' ' . count($terkunci) . ' siswa dilewati karena rombelnya sudah difinalisasi.';
    }

    return $this->jawabAjax($request, true, $pesan);
  }

  // ── IMPOR NILAI KOKURIKULER (Perbaikan #26, deskripsi #28) ───
  // Pola sama dengan Impor Nilai #23: unduh template per kegiatan,
  // isi predikat di Excel, unggah, periksa pratinjau per sel, lalu
  // terapkan. Sel kosong TIDAK mengubah data. Isian diterima: teks
  // predikat (Berkembang/Cakap/Mahir), angka 1/2/3, atau huruf B/C/M.
  // Kolom terakhir template (kode D) adalah deskripsi kokurikuler
  // per siswa — teksnya menulis narasi rapor siswa semester ini.

  /** Konteks impor: kelompok + anggota + target terurut + nilai tersimpan + narasi deskripsi tersimpan. */
  private function konteksImporKoku(RaporKokuKegiatan $kegiatan): array
  {
    $kelompok = $kegiatan->kelompok;
    $anggota = $this->anggotaKelompok($kelompok);
    $targets = $kegiatan->target()->with('subdimensi.dimensi')->get()
      ->sortBy(fn ($t) => ($t->subdimensi?->dimensi?->urutan ?? 99) * 100 + ($t->subdimensi?->urutan ?? 99))
      ->values();
    $nilai = [];
    foreach (RaporKokuNilai::where('kegiatan_id', $kegiatan->id)->get() as $n) {
      $nilai[$n->anggota_rombel_id][$n->subdimensi_id] = $n->predikat;
    }
    // Deskripsi kokurikuler per siswa (narasi semester ini) — kolom
    // tambahan impor sejak Perbaikan #28.
    $narasi = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $kelompok->semester_id)
      ->pluck('narasi', 'anggota_rombel_id')->all();

    return [$kelompok, $anggota, $targets, $nilai, $narasi];
  }

  /** Halaman impor nilai satu kegiatan (+ pratinjau dari sesi bila ada). */
  public function imporNilai(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    [$kelompok, $anggota, $targets, $nilai, $narasi] = $this->konteksImporKoku($kegiatan);
    $pratinjau = session("impor_koku_{$kegiatan->id}");

    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    return view('content.rapor.koku-nilai-impor', compact(
      'kelompok', 'kegiatan', 'anggota', 'targets', 'nilai', 'narasi', 'pratinjau', 'terkunci'
    ));
  }

  /** Unduh template Excel impor: satu kolom per subdimensi target, terisi predikat saat ini. */
  public function templateImporNilai(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    [$kelompok, $anggota, $targets, $nilai, $narasi] = $this->konteksImporKoku($kegiatan);

    $buku = new Spreadsheet();
    $sheet = $buku->getActiveSheet();
    $sheet->setTitle('Nilai Kokurikuler');
    $sheet->setCellValue('A1', 'No');
    $sheet->setCellValue('B1', 'NISN');
    $sheet->setCellValue('C1', 'Nama Siswa');
    $kolom = 4;
    foreach ($targets as $t) {
      $label = ($t->subdimensi?->dimensi?->nama ?? '') . ' — ' . ($t->subdimensi?->nama ?? '');
      $sheet->setCellValueByColumnAndRow($kolom, 1, \Illuminate\Support\Str::limit($label, 48));
      $sheet->setCellValueByColumnAndRow($kolom, 2, 'T' . $t->subdimensi_id);
      $kolom++;
    }
    // Kolom terakhir: deskripsi kokurikuler per siswa (kode D).
    $kolomDeskripsi = $kolom;
    $sheet->setCellValueByColumnAndRow($kolomDeskripsi, 1, 'Deskripsi Kokurikuler');
    $sheet->setCellValueByColumnAndRow($kolomDeskripsi, 2, 'D');
    $sheet->getColumnDimensionByColumn($kolomDeskripsi)->setWidth(70);

    $baris = 3;
    foreach ($anggota as $i => $a) {
      $sheet->setCellValueByColumnAndRow(1, $baris, $i + 1);
      $sheet->setCellValueExplicitByColumnAndRow(2, $baris, (string) ($a->siswa?->nisn ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
      $sheet->setCellValueByColumnAndRow(3, $baris, $a->siswa?->nama_siswa ?? '-');
      $kolom = 4;
      foreach ($targets as $t) {
        $v = $nilai[$a->id][$t->subdimensi_id] ?? null;
        if ($v !== null) {
          $sheet->setCellValueByColumnAndRow($kolom, $baris, $v);
        }
        $kolom++;
      }
      $teksNarasi = $narasi[$a->id] ?? null;
      if ($teksNarasi !== null && trim((string) $teksNarasi) !== '') {
        $sheet->setCellValueByColumnAndRow($kolomDeskripsi, $baris, $teksNarasi);
      }
      $baris++;
    }

    $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
    $sheet->getStyle('A2:' . $sheet->getHighestColumn() . '2')->getFont()->setSize(8)->getColor()->setRGB('999999');
    $sheet->getColumnDimension('B')->setWidth(16);
    $sheet->getColumnDimension('C')->setWidth(30);
    $sheet->freezePane('D3');

    $nama = 'template-koku-' . $kegiatan->id . '.xlsx';
    $path = storage_path('app/' . $nama);
    (new Xlsx($buku))->save($path);

    return response()->download($path, $nama)->deleteFileAfterSend(true);
  }

  /** Baca berkas unggahan menjadi pratinjau per sel (disimpan di sesi). */
  public function pratinjauImporNilai(Request $request, int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $request->validate(['file_excel' => 'required|file|mimes:xlsx,xls|max:5120']);
    [$kelompok, $anggota, $targets, $nilai, $narasi] = $this->konteksImporKoku($kegiatan);
    $targetIds = $targets->pluck('subdimensi_id')->map(fn ($id) => (int) $id)->all();

    try {
      $sheet = IOFactory::load($request->file('file_excel')->getRealPath())->getSheet(0);
    } catch (\Throwable $e) {
      return back()->with('error', 'Berkas tidak dapat dibaca sebagai Excel.');
    }

    // Peta kolom dari baris kode (baris 2): T{id} = subdimensi target
    // kegiatan ini, D = kolom deskripsi kokurikuler per siswa.
    $kolomPeta = [];
    $kolomDeskripsi = null;
    $kolomTerakhir = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
    for ($k = 4; $k <= $kolomTerakhir; $k++) {
      $kode = strtoupper(trim((string) $sheet->getCellByColumnAndRow($k, 2)->getValue()));
      if (preg_match('/^T(\d+)$/', $kode, $m) && in_array((int) $m[1], $targetIds, true)) {
        $kolomPeta[$k] = (int) $m[1];
      } elseif ($kode === 'D') {
        $kolomDeskripsi = $k;
      }
    }
    if ($kolomPeta === [] && $kolomDeskripsi === null) {
      return back()->with('error', 'Baris kode kolom (baris ke-2) tidak ditemukan. Gunakan template dari tombol Unduh Template dan jangan mengubah dua baris pertamanya.');
    }

    // Isian yang diterima → predikat resmi.
    $petaPredikat = [
      'berkembang' => 'Berkembang', 'cakap' => 'Cakap', 'mahir' => 'Mahir',
      '1' => 'Berkembang', '2' => 'Cakap', '3' => 'Mahir',
      'b' => 'Berkembang', 'c' => 'Cakap', 'm' => 'Mahir',
    ];

    $perNisn = [];
    $perNama = [];
    foreach ($anggota as $a) {
      if (($a->siswa?->nisn ?? '') !== '') {
        $perNisn[trim((string) $a->siswa->nisn)] = $a;
      }
      $perNama[strtolower(trim((string) ($a->siswa?->nama_siswa ?? '')))][] = $a;
    }

    $selSiap = [];
    $deskripsiSiap = [];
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
      $barisTampil = ['anggota_id' => $a->id, 'nama' => $a->siswa?->nama_siswa ?? '-', 'sel' => [], 'deskripsi' => ['status' => 'kosong', 'nilai' => null, 'lama' => $narasi[$a->id] ?? null]];
      foreach ($kolomPeta as $k => $subId) {
        $mentah = $sheet->getCellByColumnAndRow($k, $r)->getValue();
        $kunciSel = 'T' . $subId;
        if ($mentah === null || trim((string) $mentah) === '') {
          $barisTampil['sel'][$kunciSel] = ['status' => 'kosong', 'nilai' => null];
          continue;
        }
        $kunci = strtolower(trim((string) $mentah));
        if (is_numeric($mentah) && floor((float) $mentah) === (float) $mentah) {
          $kunci = (string) (int) $mentah;
        }
        $predikat = $petaPredikat[$kunci] ?? null;
        if ($predikat === null) {
          $barisTampil['sel'][$kunciSel] = ['status' => 'ralat', 'nilai' => $mentah];
          continue;
        }
        $lama = $nilai[$a->id][$subId] ?? null;
        $status = $lama === null ? 'baru' : ($lama === $predikat ? 'sama' : 'berubah');
        $barisTampil['sel'][$kunciSel] = ['status' => $status, 'nilai' => $predikat, 'lama' => $lama];
        $selSiap[$a->id][$subId] = $predikat;
      }
      if ($kolomDeskripsi !== null) {
        $teksDeskripsi = trim((string) ($sheet->getCellByColumnAndRow($kolomDeskripsi, $r)->getValue() ?? ''));
        if ($teksDeskripsi !== '') {
          $lamaNarasi = $narasi[$a->id] ?? null;
          $statusDeskripsi = ($lamaNarasi === null || trim((string) $lamaNarasi) === '')
            ? 'baru'
            : (trim((string) $lamaNarasi) === $teksDeskripsi ? 'sama' : 'berubah');
          $barisTampil['deskripsi'] = ['status' => $statusDeskripsi, 'nilai' => $teksDeskripsi, 'lama' => $lamaNarasi];
          $deskripsiSiap[$a->id] = $teksDeskripsi;
        }
      }
      $tampilan[] = $barisTampil;
    }

    session(["impor_koku_{$kegiatan->id}" => [
      'sel' => $selSiap,
      'deskripsi' => $deskripsiSiap,
      'tampilan' => $tampilan,
      'kolom' => array_values(array_map(fn ($subId) => 'T' . $subId, $kolomPeta)),
      'ada_deskripsi' => $kolomDeskripsi !== null,
      'tak_ditemukan' => $takDitemukan,
    ]]);

    return redirect()->route('rapor.koku.nilai.impor', $kegiatan->id)
      ->with('success', 'Pratinjau impor siap — periksa tabelnya, lalu tekan Terapkan Impor.');
  }

  /** Terapkan pratinjau impor dari sesi (penulisan yang sama dengan simpanNilai manual). */
  public function terapkanImporNilai(int $kegiatanId)
  {
    $kegiatan = $this->muatKegiatan($kegiatanId);
    $data = session("impor_koku_{$kegiatan->id}");
    if (!$data || (empty($data['sel']) && empty($data['deskripsi']))) {
      return back()->with('error', 'Tidak ada pratinjau impor yang siap diterapkan. Unggah berkasnya dulu.');
    }
    $kelompok = $kegiatan->kelompok;
    $anggota = $this->anggotaKelompok($kelompok)->keyBy('id');
    $targetIds = $kegiatan->target()->pluck('subdimensi_id')->map(fn ($id) => (int) $id)->all();
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    $nilaiLama = [];
    foreach (RaporKokuNilai::where('kegiatan_id', $kegiatan->id)->get() as $n) {
      $nilaiLama[$n->anggota_rombel_id][$n->subdimensi_id] = $n->predikat;
    }
    $berubah = [];
    $tersimpan = 0;
    $deskripsiTersimpan = 0;
    DB::transaction(function () use ($kegiatan, $kelompok, $data, $anggota, $targetIds, $terkunci, $nilaiLama, &$berubah, &$tersimpan, &$deskripsiTersimpan) {
      foreach (($data['sel'] ?? []) as $anggotaId => $perSub) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a || isset($terkunci[$a->id])) {
          continue;
        }
        foreach ($perSub as $subId => $predikat) {
          if (!in_array((int) $subId, $targetIds, true) || !in_array($predikat, RaporKokuNilai::PREDIKAT, true)) {
            continue;
          }
          if (($nilaiLama[$a->id][(int) $subId] ?? null) !== $predikat) {
            $berubah[] = (int) $a->id;
          }
          RaporKokuNilai::updateOrCreate(
            [
              'kegiatan_id' => $kegiatan->id,
              'anggota_rombel_id' => $a->id,
              'subdimensi_id' => (int) $subId,
            ],
            [
              'sekolah_id' => $kelompok->sekolah_id,
              'semester_id' => $kelompok->semester_id,
              'siswa_id' => $a->siswa_id,
              'predikat' => $predikat,
            ]
          );
          $tersimpan++;
        }
      }
      // Deskripsi kokurikuler (narasi per siswa semester ini) —
      // penulisan yang sama dengan simpanDeskripsi manual.
      foreach (($data['deskripsi'] ?? []) as $anggotaId => $teks) {
        $a = $anggota->get((int) $anggotaId);
        if (!$a || isset($terkunci[$a->id])) {
          continue;
        }
        $teks = TeksCapaian::bersihkanKalimat((string) $teks);
        RaporKokurikulerNarasi::updateOrCreate(
          ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
          [
            'sekolah_id' => $kelompok->sekolah_id,
            'siswa_id' => $a->siswa_id,
            'narasi' => $teks,
            'manual' => true,
            'nilai_berubah' => false,
          ]
        );
        $deskripsiTersimpan++;
      }
    });
    $this->susunDeskripsiOtomatis($kelompok, $anggota, $terkunci);
    // Deskripsi yang ikut diimpor adalah suntingan segar —
    // penandanya dibersihkan saat menulis, jadi hanya siswa
    // tanpa deskripsi impor yang ditandai.
    RaporKokurikulerNarasi::tandaiNilaiBerubah(
      array_diff($berubah, array_map('intval', array_keys($data['deskripsi'] ?? []))),
      (int) $kelompok->semester_id
    );
    session()->forget("impor_koku_{$kegiatan->id}");

    $pesan = "Impor nilai kokurikuler diterapkan ({$tersimpan} sel tersimpan";
    $pesan .= $deskripsiTersimpan > 0 ? ", {$deskripsiTersimpan} deskripsi tersimpan)." : ').';
    if ($terkunci !== []) {
      $pesan .= ' ' . count($terkunci) . ' siswa dilewati karena rombelnya sudah difinalisasi.';
    }

    return redirect()->route('rapor.koku.nilai.grid', $kegiatan->id)
      ->with('success', $pesan);
  }

  // ── Deskripsi kokurikuler ───────────────────────────────────

  public function deskripsi(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $barisNarasi = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $kelompok->semester_id)->get();
    $narasi = $barisNarasi->pluck('narasi', 'anggota_rombel_id')->all();
    $manual = $barisNarasi->where('manual', true)->pluck('anggota_rombel_id')->flip()->all();
    $nilaiBerubah = $barisNarasi->where('nilai_berubah', true)->pluck('anggota_rombel_id')->flip()->all();
    $kegiatans = $kelompok->kegiatan()->get();

    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    $aiAktif = AiPengaturan::ambil($kelompok->sekolah_id)?->siap() ?? false;

    return view('content.rapor.koku-deskripsi', compact('kelompok', 'anggota', 'narasi', 'manual', 'nilaiBerubah', 'kegiatans', 'terkunci', 'aiAktif'));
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

  /**
   * Susun ulang deskripsi otomatis (pola deskripsi capaian,
   * keputusan pemilik 2026-12-12): berjalan setiap nilai
   * disimpan/diterapkan; narasi suntingan manual koordinator
   * tidak ditimpa.
   */
  private function susunDeskripsiOtomatis($kelompok, $anggota, array $terkunci): int
  {
    $manual = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $kelompok->semester_id)
      ->where('manual', true)
      ->pluck('anggota_rombel_id')->flip()->all();
    $tersusun = 0;
    foreach ($anggota as $a) {
      if (isset($terkunci[$a->id]) || isset($manual[$a->id])) {
        continue;
      }
      $teks = $this->susunNarasi((int) $a->id, (int) $kelompok->semester_id);
      RaporKokurikulerNarasi::updateOrCreate(
        ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
        [
          'sekolah_id' => $kelompok->sekolah_id,
          'siswa_id' => $a->siswa_id,
          'narasi' => $teks,
          'manual' => false,
          'nilai_berubah' => false,
        ]
      );
      if ($teks !== null) {
        $tersusun++;
      }
    }

    return $tersusun;
  }

  public function generateDeskripsi(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    $tersusun = 0;
    DB::transaction(function () use ($kelompok, $anggota, $terkunci, &$tersusun) {
      foreach ($anggota as $a) {
        if (isset($terkunci[$a->id])) {
          continue;
        }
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
            'manual' => false,
            'nilai_berubah' => false,
          ]
        );
        $tersusun++;
      }
    });

    if ($tersusun === 0) {
      return back()->with('error', 'Belum ada nilai kokurikuler untuk disusun menjadi deskripsi. Isi nilai dulu.');
    }

    $pesan = "Deskripsi tersusun otomatis untuk {$tersusun} siswa. Periksa & sunting bila perlu, lalu Simpan.";
    if ($terkunci !== []) {
      $pesan .= ' ' . count($terkunci) . ' siswa dilewati karena rombelnya sudah difinalisasi.';
    }

    return back()->with('success', $pesan);
  }

  /** Reset deskripsi satu siswa ke susunan otomatis. */
  public function resetDeskripsiSatu(Request $request, int $kelompokId, int $anggotaId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $a = $anggota->firstWhere('id', $anggotaId);
    abort_if(!$a, 404);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    if (isset($terkunci[$a->id])) {
      return response()->json(['ok' => false, 'message' => 'Siswa ini berasal dari rombel yang sudah difinalisasi — deskripsinya terkunci.'], 422);
    }
    $teks = $this->susunNarasi((int) $a->id, (int) $kelompok->semester_id);
    RaporKokurikulerNarasi::updateOrCreate(
      ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
      [
        'sekolah_id' => $kelompok->sekolah_id,
        'siswa_id' => $a->siswa_id,
        'narasi' => $teks,
        'manual' => false,
        'nilai_berubah' => false,
      ]
    );

    return response()->json([
      'ok' => true,
      'message' => 'Deskripsi dikembalikan ke susunan otomatis.',
      'teks' => $teks ?? '',
    ]);
  }

  /** Simpan deskripsi satu siswa dari modal edit / Terapkan AI. */
  public function simpanDeskripsiSatu(Request $request, int $kelompokId, int $anggotaId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $a = $anggota->firstWhere('id', $anggotaId);
    abort_if(!$a, 404);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    if (isset($terkunci[$a->id])) {
      return response()->json(['ok' => false, 'message' => 'Siswa ini berasal dari rombel yang sudah difinalisasi — deskripsinya terkunci.'], 422);
    }
    $teks = TeksCapaian::bersihkanKalimat((string) $request->input('teks', ''));
    RaporKokurikulerNarasi::updateOrCreate(
      ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
      [
        'sekolah_id' => $kelompok->sekolah_id,
        'siswa_id' => $a->siswa_id,
        'narasi' => $teks === '' ? null : $teks,
        'manual' => $teks !== '',
        'nilai_berubah' => false,
      ]
    );

    return response()->json([
      'ok' => true,
      'message' => 'Deskripsi kokurikuler disimpan.',
      'teks' => $teks,
    ]);
  }

  private function aiSiap($kelompok)
  {
    $ai = AiPengaturan::ambil($kelompok->sekolah_id);

    return $ai && $ai->siap() ? $ai : null;
  }

  /** Rapikan deskripsi satu siswa dengan AI (draf, tidak menyimpan). */
  public function rapikanDeskripsiAi(Request $request, int $kelompokId, int $anggotaId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $a = $anggota->firstWhere('id', $anggotaId);
    abort_if(!$a, 404);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    if (isset($terkunci[$a->id])) {
      return response()->json(['ok' => false, 'pesan' => 'Siswa ini berasal dari rombel yang sudah difinalisasi — deskripsinya terkunci.'], 422);
    }
    $ai = $this->aiSiap($kelompok);
    if (!$ai) {
      return response()->json(['ok' => false, 'pesan' => 'AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator.'], 422);
    }
    $teks = TeksCapaian::bersihkanKalimat((string) $request->input('teks', ''));
    if ($teks === '') {
      return response()->json(['ok' => false, 'pesan' => 'Deskripsi masih kosong — tidak ada yang dirapikan.'], 422);
    }
    try {
      $hasil = GeminiAi::rapikanNarasiKoku($ai->kunci_api, $ai->model, $teks);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI siap — periksa, lalu klik Simpan Deskripsi.',
      'teks' => $hasil !== '' ? $hasil : $teks,
    ]);
  }

  /** Rapikan deskripsi seluruh anggota kelompok (draf modal). */
  public function rapikanDeskripsiAiSemua(int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $ai = $this->aiSiap($kelompok);
    if (!$ai) {
      return response()->json(['ok' => false, 'pesan' => 'AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator.'], 422);
    }
    $anggota = $this->anggotaKelompok($kelompok);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    $barisNarasi = RaporKokurikulerNarasi::whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $kelompok->semester_id)->get()->keyBy('anggota_rombel_id');
    $items = [];
    $dilewati = 0;
    foreach ($anggota as $a) {
      if (isset($terkunci[$a->id])) {
        $dilewati++;
        continue;
      }
      $teks = trim((string) ($barisNarasi[$a->id]->narasi ?? ''));
      if ($teks !== '') {
        $items[(int) $a->id] = $teks;
      }
    }
    if ($items === []) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak ada deskripsi yang perlu dirapikan.'], 422);
    }
    try {
      $hasil = GeminiAi::rapikanNarasiKokuBanyak($ai->kunci_api, $ai->model, $items);
    } catch (\Throwable $e) {
      return response()->json(['ok' => false, 'pesan' => $e->getMessage()], 422);
    }
    $namaPerAnggota = $anggota->mapWithKeys(fn ($a) => [$a->id => $a->siswa?->nama_siswa ?? '-']);
    $draf = [];
    foreach ($hasil as $anggotaId => $teks) {
      $draf[] = [
        'anggota_id' => $anggotaId,
        'nama' => $namaPerAnggota[$anggotaId] ?? '-',
        'teks' => $teks,
        'pernah_disunting' => (bool) ($barisNarasi[$anggotaId]->manual ?? false),
      ];
    }
    if ($draf === []) {
      return response()->json(['ok' => false, 'pesan' => 'AI tidak memberi hasil yang terbaca. Coba lagi.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => 'Draf AI untuk ' . count($draf) . ' siswa siap'
        . ($dilewati > 0 ? " ({$dilewati} dilewati karena rombel terfinalisasi)" : '')
        . '. Pilih yang ingin diterapkan.',
      'items' => $draf,
    ]);
  }

  /** Terapkan draf AI terpilih (items_json) sebagai manual. */
  public function simpanDeskripsiAiSemua(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $mentah = (string) $request->input('items_json', '');
    $items = json_decode($mentah, true);
    if (!is_array($items) || $items === []) {
      return response()->json(['ok' => false, 'pesan' =>
        'Daftar terpilih tidak terbaca (diterima ' . strlen($mentah) . ' karakter). Coba lagi.'], 422);
    }
    $anggota = $this->anggotaKelompok($kelompok)->keyBy('id');
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);
    $tersimpan = 0;
    $diterapkan = [];
    foreach ($items as $item) {
      $a = $anggota->get((int) ($item['anggota_id'] ?? 0));
      if (!$a || isset($terkunci[$a->id])) {
        continue;
      }
      $teks = TeksCapaian::bersihkanKalimat((string) ($item['teks'] ?? ''));
      if ($teks === '') {
        continue;
      }
      RaporKokurikulerNarasi::updateOrCreate(
        ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
        [
          'sekolah_id' => $kelompok->sekolah_id,
          'siswa_id' => $a->siswa_id,
          'narasi' => $teks,
          'manual' => true,
          'nilai_berubah' => false,
        ]
      );
      $tersimpan++;
      $diterapkan[] = ['anggota_id' => (int) $a->id, 'teks' => $teks];
    }
    if ($tersimpan === 0) {
      return response()->json(['ok' => false, 'pesan' => 'Tidak ada deskripsi yang diterapkan.'], 422);
    }

    return response()->json([
      'ok' => true,
      'pesan' => "Deskripsi {$tersimpan} siswa diterapkan dari draf AI.",
      'items' => $diterapkan,
    ]);
  }

  public function simpanDeskripsi(Request $request, int $kelompokId)
  {
    $kelompok = $this->muatKelompok($kelompokId);
    $anggota = $this->anggotaKelompok($kelompok);
    $isian = (array) $request->input('narasi', []);
    $terkunci = $this->anggotaTerkunciFinalisasi($anggota);

    foreach ($anggota as $a) {
      if (!array_key_exists($a->id, $isian) || isset($terkunci[$a->id])) {
        continue;
      }
      $teks = TeksCapaian::bersihkanKalimat((string) $isian[$a->id]);
      RaporKokurikulerNarasi::updateOrCreate(
        ['anggota_rombel_id' => $a->id, 'semester_id' => $kelompok->semester_id],
        [
          'sekolah_id' => $kelompok->sekolah_id,
          'siswa_id' => $a->siswa_id,
          'narasi' => $teks === '' ? null : $teks,
          'manual' => $teks !== '',
          'nilai_berubah' => false,
        ]
      );
    }

    $pesan = 'Deskripsi kokurikuler disimpan. Narasi ini yang tampil di rapor siswa.';
    if ($terkunci !== []) {
      $pesan .= ' ' . count($terkunci) . ' siswa dilewati karena rombelnya sudah difinalisasi.';
    }

    return $this->jawabAjax($request, true, $pesan);
  }
}
