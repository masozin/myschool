<?php

namespace App\Http\Controllers;

use App\Models\Siswa;
use App\Models\Skl;
use Illuminate\Http\Request;

class ValidasiKelulusan extends Controller
{
  /**
   * Pesan gagal yang SAMA untuk semua sebab (NISN tidak ada,
   * tanggal lahir tidak cocok, dokumen belum terbit) supaya
   * penebak tidak bisa membedakan NISN mana yang terdaftar.
   */
  private const PESAN_GAGAL = 'Data tidak ditemukan. Periksa kembali NISN dan tanggal lahir siswa.';

  /**
   * Cari siswa dari pasangan NISN + tanggal lahir (dd/mm/yyyy).
   * Keduanya wajib cocok; satu saja salah = tidak ditemukan.
   * NISN snapshot dokumen terbit tetap diterima, tetapi tanggal
   * lahirnya tetap diperiksa terhadap siswa pemilik dokumen.
   */
  private function cariSiswa(Request $request, string $jenis): ?Siswa
  {
    $data = $request->validate([
      'nisn'          => ['required', 'string', 'regex:/^\d{10}$/'],
      'tanggal_lahir' => ['required', 'string', 'date_format:d/m/Y'],
    ]);

    $tglLahir = \Carbon\Carbon::createFromFormat('d/m/Y', $data['tanggal_lahir'])
      ->format('Y-m-d');

    $siswa = Siswa::where('nisn', $data['nisn'])->first();

    if (!$siswa) {
      $model = $jenis === 'skhu' ? \App\Models\Skhu::class : Skl::class;
      $status = $jenis === 'skhu' ? 'final' : 'disetujui';
      $siswa = $model::where('snapshot_nisn', $data['nisn'])
        ->where('status', $status)
        ->first()?->siswa;
    }

    if (!$siswa || !$siswa->tgl_lahir) {
      return null;
    }

    $tglSiswa = \Carbon\Carbon::parse($siswa->tgl_lahir)->format('Y-m-d');

    return hash_equals($tglSiswa, $tglLahir) ? $siswa : null;
  }

  private function gagal()
  {
    return response()->json([
      'status'  => 'not_found',
      'message' => self::PESAN_GAGAL,
    ], 404);
  }

  // ── Halaman publik pencarian ──────────────────────────────────────────────
  public function index()
  {
    return view('publik.skhu.cari', [
      'pageConfigs' => ['layout' => 'front'],
    ]);
  }

  // ── API: cari SKHU berdasarkan NISN + tanggal lahir ─────────────────────
  // POST /api/validasi-skhu {nisn, tanggal_lahir: dd/mm/yyyy}
  public function validasiSkhu(Request $request)
  {
    $siswa = $this->cariSiswa($request, 'skhu');

    if (!$siswa) {
      return $this->gagal();
    }

    // Ambil semua SKHU final siswa ini (semua jenjang)
    $skhuList = $siswa->skhu()
      ->with([
        'sekolah.detailTerbaru',
        'semester',
        'nilais',
      ])
      ->where('status', 'final')
      // tanggal_terbit sudah pindah ke tabel_skhu_konfigurasi
      // (dibaca lewat accessor di model); untuk urutan SQL pakai
      // waktu finalisasi dokumen
      ->orderByDesc('generated_at')
      ->orderByDesc('id')
      ->get();

    if ($skhuList->isEmpty()) {
      return $this->gagal();
    }

    // Format response
    $data = $skhuList->map(function ($skhu) {
      return [
        'id'                   => $skhu->id,
        'nomor_surat'          => $skhu->nomor_surat,
        'nomor_ujian'          => $skhu->nomor_ujian,
        'tanggal_mulai_ujian'  => $skhu->tanggal_mulai_ujian?->translatedFormat('d F Y'),
        'tanggal_selesai_ujian' => $skhu->tanggal_selesai_ujian?->translatedFormat('d F Y'),
        'tanggal_terbit'       => $skhu->tanggal_terbit?->translatedFormat('d F Y'),
        'tahun_pelajaran'      => $skhu->semester->tahun_pelajaran ?? '-',
        'sekolah'              => [
          'nama'         => $skhu->sekolah?->detailTerbaru?->nama_sekolah ?? '-',
          'npsn'         => $skhu->sekolah?->npsn ?? '-',
          'jenjang'      => $skhu->sekolah?->jenjang ?? '-',
          'kepala_sekolah' => $skhu->sekolah?->detailTerbaru->kepala_sekolah ?? '-',
        ],
        'nilai_rata_rata'      => $skhu->nilaiRataRata(),
        'nilai_per_kelompok'   => $this->formatNilai($skhu),
      ];
    });

    return response()->json([
      'status' => 'ok',
      'siswa'  => [
        'nama' => $siswa->nama_siswa,
        'nisn' => $siswa->nisn,
      ],
      'skhu_list' => $data,
    ]);
  }

  // ── Helper: format nilai per kelompok ────────────────────────────────────
  private function formatNilai($skhu): array
  {
    $result = [];

    // 1. Urutkan nilai berdasarkan 'urutan' dari MapelMapping
    $nilaiUrut = $skhu->nilais->sortBy(fn($n) => $n->mapelMapping?->urutan ?? 999);

    foreach ($nilaiUrut as $nilai) {
      // 2. Ambil kelompok mapel dari: mapelMapping -> masterMapel -> kelompok
      $namaKelompok = $nilai->mapelMapping?->kelompok?->nama
        ?? $nilai->mapelMapping?->masterMapel?->kelompok?->nama
        ?? 'Lainnya';

      $result[$namaKelompok][] = [
        'nama_mapel'     => $nilai->mapelMapping?->masterMapel?->nama ?? '-',
        'nama_mapel_sub' => $nilai->mapelMapping?->masterMapel?->nama_sub_mapel,
        'nilai'          => number_format($nilai->nilai, 2, '.', ''),
      ];
    }

    // 3. Konversi ke array terindeks untuk JSON
    $formatted = [];
    foreach ($result as $kelompok => $items) {
      $formatted[] = [
        'kelompok' => $kelompok,
        'mapels'   => $items,
      ];
    }

    return $formatted;
  }

  // POST /api/validasi-skl {nisn, tanggal_lahir: dd/mm/yyyy}
  public function validasiSkl(Request $request)
  {
    $siswa = $this->cariSiswa($request, 'skl');

    if (!$siswa) {
      return $this->gagal();
    }

    // Hanya SKL yang statusnya 'disetujui'
    $sklList = Skl::with([
      'sekolah.detailTerbaru',
      'semester',
      'nilais.mapelMapping.masterMapel.kelompok', 'nilais.mapelMapping.kelompok',
    ])
      ->where('siswa_id', $siswa->id)
      ->where('status', 'disetujui')
      // tanggal_terbit pada SKL kini dibaca dari konfigurasi
      // (accessor), bukan kolom tabel_skl — urutkan dari yang
      // terakhir diperbarui (persetujuan memperbarui baris)
      ->orderByDesc('updated_at')
      ->orderByDesc('id')
      ->get();

    if ($sklList->isEmpty()) {
      return $this->gagal();
    }

    // ── PENTING: key harus 'skl_list' agar cocok dengan frontend ───────────
    $data = $sklList->map(function ($skl) {
      return [
        'id'              => $skl->id,
        'nomor_skl'       => $skl->nomor_skl,
        'tanggal_terbit'  => $skl->tanggal_terbit?->translatedFormat('d F Y'),
        'tahun_pelajaran' => $skl->semester->tahun_pelajaran ?? '-',
        'sekolah'         => [
          'nama'           => $skl->sekolah?->detailTerbaru?->nama_sekolah ?? '-',
          'npsn'           => $skl->sekolah?->npsn ?? '-',
          'jenjang'        => $skl->sekolah?->jenjang ?? '-',
          'kepala_sekolah' => $skl->sekolah?->detailTerbaru?->kepala_sekolah ?? '-',
        ],
        'nilai_rata_rata'    => $skl->nilaiRataRata(),
        'nilai_per_kelompok' => $this->formatNilaiSkl($skl),
      ];
    });

    return response()->json([
      'status' => 'ok',
      'siswa'  => [
        'nama' => $siswa->nama_siswa,
        'nisn' => $siswa->nisn,
      ],
      'skl_list' => $data,
    ]);
  }

  // ── Helper: format nilai SKL per kelompok ──────────────────────────────────
  private function formatNilaiSkl($skl): array
  {
    $result = [];

    $nilaiUrut = $skl->nilais->sortBy(fn($n) => $n->mapelMapping?->urutan ?? 999);

    foreach ($nilaiUrut as $nilai) {
      $namaKelompok = $nilai->mapelMapping?->kelompok?->nama
        ?? $nilai->mapelMapping?->masterMapel?->kelompok?->nama
        ?? 'Lainnya';

      $result[$namaKelompok][] = [
        'nama_mapel'     => $nilai->mapelMapping?->masterMapel?->nama ?? '-',
        'nama_mapel_sub' => $nilai->mapelMapping?->masterMapel?->nama_sub_mapel,
        'nilai'          => $nilai->nilai_akhir !== null
          ? number_format($nilai->nilai_akhir, 2, '.', '')
          : null,
        'nilai_huruf'    => $nilai->nilai_huruf,
      ];
    }

    $formatted = [];
    foreach ($result as $kelompok => $items) {
      $formatted[] = [
        'kelompok' => $kelompok,
        'mapels'   => $items,
      ];
    }

    return $formatted;
  }
}
