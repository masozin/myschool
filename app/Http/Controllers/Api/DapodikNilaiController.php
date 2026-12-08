<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pengampu;
use App\Models\RaporKirimDapodik;
use App\Models\RaporNilaiAkhir;
use App\Models\Rombel;
use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * ERAPOR Fase 2 — paket nilai rapor FINAL untuk dikirim agen ke
 * Dapodik (postMatevRapor + postNilai lewat WebService Dapodik).
 *
 * GET  /api/dapodik/nilai?semester_dapodik=20261&kkm=70
 *      → paket per pengampu yang siap kirim + daftar belum siap.
 * POST /api/dapodik/nilai/lapor
 *      → agen melaporkan hasil kirim per pengampu; statusnya
 *        disimpan di rapor_kirim_dapodik.
 *
 * Token sama dengan sinkron Dapodik (bos.token); sekolah tujuan
 * ditentukan token. id_evaluasi dibuat sekali per pengampu dan
 * disimpan, supaya kirim ulang memperbarui mata evaluasi yang
 * sama di Dapodik.
 */
class DapodikNilaiController extends Controller
{
  /** Huruf kognitif dari angka berdasar KKM (interval (100−KKM)/3). */
  private function huruf(float $nilai, float $kkm): string
  {
    $interval = (100.0 - $kkm) / 3.0;
    if ($nilai >= $kkm + 2 * $interval) {
      return 'A';
    }
    if ($nilai >= $kkm + $interval) {
      return 'B';
    }
    if ($nilai >= $kkm) {
      return 'C';
    }

    return 'D';
  }

  /** UUID deterministik dari teks (untuk nilai_id per siswa). */
  private function uuidDari(string $teks): string
  {
    $h = md5($teks);

    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3)
      . '-' . dechex(8 + (hexdec($h[16]) % 4)) . substr($h, 17, 3) . '-' . substr($h, 20, 12);
  }

  /**
   * pembelajaran_id untuk pengampu ini. Pengampu bermapel sendiri
   * (PAI, PJOK) memakai dapodik_id-nya. Mapel wali kelas di SD
   * tidak punya pembelajaran sendiri di Dapodik — semuanya
   * terangkum dalam pembelajaran Guru Kelas rombel — jadi bila
   * gurunya adalah guru kelas rombel itu, pakai GUID Guru Kelas
   * yang disimpan sinkron di rombel.
   */
  private function pembelajaranUntuk(Pengampu $pengampu, ?Rombel $rombel): ?string
  {
    if ($pengampu->dapodik_id) {
      return $pengampu->dapodik_id;
    }
    if (!$rombel || !$rombel->gk_pembelajaran_id) {
      return null;
    }
    $guruDapodik = $pengampu->ptk?->dapodik_id;
    if ($rombel->gk_ptk_id && $guruDapodik && $guruDapodik === $rombel->gk_ptk_id) {
      return $rombel->gk_pembelajaran_id;
    }
    if ((int) $pengampu->ptk_id === (int) $rombel->ptk_id) {
      return $rombel->gk_pembelajaran_id;
    }

    return null;
  }

  private function semesterDariKodeDapodik(string $kode): ?Semester
  {
    if (!preg_match('/^(\d{4})([12])$/', $kode, $m)) {
      return null;
    }
    $tahunPelajaran = $m[1] . '/' . ((int) $m[1] + 1);
    $nama = $m[2] === '1' ? 'Ganjil' : 'Genap';

    return Semester::where('tahun_pelajaran', $tahunPelajaran)
      ->where('semester', $nama)
      ->first();
  }

  /** Susun paket kirim nilai FINAL untuk satu semester Dapodik. */
  public function paket(Request $request): JsonResponse
  {
    $sekolahId = (int) $request->attributes->get('bos_sekolah_id');
    abort_unless($sekolahId, 401);

    $data = $request->validate([
      'semester_dapodik' => 'required|string|size:5',
      'kkm' => 'sometimes|numeric|min:0|max:100',
    ]);
    $semester = $this->semesterDariKodeDapodik($data['semester_dapodik']);
    if (!$semester) {
      return response()->json([
        'ok' => false,
        'message' => 'Semester MySchool untuk kode Dapodik ' . $data['semester_dapodik'] . ' tidak ditemukan.',
      ], 422);
    }
    $kodeSem = $data['semester_dapodik'];
    $semesterKe = (int) substr($kodeSem, 4, 1);

    $pengampuIds = RaporNilaiAkhir::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->where('status', 'final')
      ->whereNotNull('nilai_akhir')
      ->whereNotNull('pengampu_id')
      ->distinct()
      ->pluck('pengampu_id');

    $paket = [];
    $belumSiap = [];
    $totalNilai = 0;
    foreach (Pengampu::with(['rombel', 'ptk', 'cabangMaster'])->whereIn('id', $pengampuIds)->get() as $pengampu) {
      $barisNilai = RaporNilaiAkhir::with(['anggotaRombel', 'mapelMaster'])
        ->where('pengampu_id', $pengampu->id)
        ->where('semester_id', $semester->id)
        ->where('status', 'final')
        ->whereNotNull('nilai_akhir')
        ->get();
      if ($barisNilai->isEmpty()) {
        continue;
      }
      $master = $barisNilai->first()?->mapelMaster;
      // Cabang seni pilihan guru menentukan nama evaluasi &
      // mata_pelajaran_id yang dikirim (perintah pemilik
      // 2026-12-08); pembelajaran_id tidak berubah.
      $master = $pengampu->cabangMaster ?? $master;
      $rombel = $pengampu->rombel;
      $ringkas = [
        'pengampu_id' => $pengampu->id,
        'rombel' => $rombel?->nama_rombel ?? '-',
        'mapel' => $master?->nama ?? '-',
        'guru' => $pengampu->ptk?->nama_ptk ?? '-',
        'jumlah_final' => $barisNilai->count(),
      ];

      $pembelajaranId = $this->pembelajaranUntuk($pengampu, $rombel);
      $kurang = [];
      if (!$pembelajaranId) {
        $kurang[] = 'pembelajaran (dapodik_id pengampu / Guru Kelas rombel)';
      }
      if (!$rombel?->dapodik_id) {
        $kurang[] = 'dapodik_id rombel';
      }
      if (!$master?->kode_dapodik) {
        $kurang[] = 'kode_dapodik mapel';
      }
      if ($kurang !== []) {
        $belumSiap[] = $ringkas + ['kurang' => $kurang];
        continue;
      }

      $kirim = RaporKirimDapodik::firstOrCreate(
        ['pengampu_id' => $pengampu->id],
        [
          'sekolah_id' => $sekolahId,
          'semester_id' => $semester->id,
          'id_evaluasi' => (string) Str::uuid(),
        ]
      );
      if (isset($data['kkm'])) {
        $kkm = (float) $data['kkm'];
        if ((float) $kirim->kkm_kognitif !== $kkm) {
          $kirim->update(['kkm_kognitif' => $kkm]);
        }
      } else {
        $kkm = $kirim->kkm_kognitif !== null ? (float) $kirim->kkm_kognitif : 70.0;
      }

      $nilai = [];
      $dilewati = 0;
      foreach ($barisNilai as $na) {
        $anggotaGuid = $na->anggotaRombel?->dapodik_id;
        if (!$anggotaGuid) {
          $dilewati++;
          continue;
        }
        $angka = round((float) $na->nilai_akhir, 2);
        $ket = trim((string) ($na->deskripsi ?? ''));
        $nilai[] = [
          'nilai_id' => $this->uuidDari($kirim->id_evaluasi . '|' . $anggotaGuid),
          'id_evaluasi' => $kirim->id_evaluasi,
          'anggota_rombel_id' => $anggotaGuid,
          'nilai_kognitif_angka' => $angka,
          'nilai_kognitif_huruf' => $this->huruf($angka, $kkm),
          'ket_kognitif' => $ket === '' ? null : mb_substr($ket, 0, 300),
          'a_beku' => 1,
          'rapor_ke' => 1,
          'nama_siswa' => $na->anggotaRombel?->siswa?->nama_siswa ?? '',
        ];
      }
      $totalNilai += count($nilai);
      $paket[] = $ringkas + [
        'id_evaluasi' => $kirim->id_evaluasi,
        'nm_mata_evaluasi' => Str::limit((string) ($master?->nama ?? 'Rapor'), 50, ''),
        'kkm_kognitif' => $kkm,
        'rombongan_belajar_id' => $rombel->dapodik_id,
        'mata_pelajaran_id' => (int) $master->kode_dapodik,
        'pembelajaran_id' => $pembelajaranId,
        'semester_id' => $kodeSem,
        'semester_ke' => $semesterKe,
        'updater_id' => $pengampu->ptk?->dapodik_id ?: $rombel?->gk_ptk_id,
        'siswa_dilewati' => $dilewati,
        'nilai' => $nilai,
      ];
    }

    return response()->json([
      'ok' => true,
      'semester_dapodik' => $kodeSem,
      'semester_id' => $semester->id,
      'paket' => $paket,
      'belum_siap' => $belumSiap,
      'ringkasan' => [
        'pengampu_siap' => count($paket),
        'pengampu_belum_siap' => count($belumSiap),
        'total_nilai' => $totalNilai,
      ],
    ]);
  }

  /** Terima laporan hasil kirim dari agen per pengampu. */
  public function lapor(Request $request): JsonResponse
  {
    $sekolahId = (int) $request->attributes->get('bos_sekolah_id');
    abort_unless($sekolahId, 401);

    $data = $request->validate([
      'semester_dapodik' => 'required|string|size:5',
      'hasil' => 'required|array',
      'hasil.*.pengampu_id' => 'required|integer',
      'hasil.*.sukses' => 'required|boolean',
      'hasil.*.jumlah' => 'sometimes|integer|min:0',
      'hasil.*.pesan' => 'sometimes|nullable|string|max:1000',
    ]);

    $tercatat = 0;
    foreach ($data['hasil'] as $h) {
      $kirim = RaporKirimDapodik::where('sekolah_id', $sekolahId)
        ->where('pengampu_id', $h['pengampu_id'])
        ->first();
      if (!$kirim) {
        continue;
      }
      $kirim->update([
        'status' => $h['sukses'] ? 'terkirim' : 'gagal',
        'jumlah_terkirim' => $h['sukses'] ? (int) ($h['jumlah'] ?? 0) : $kirim->jumlah_terkirim,
        'pesan' => isset($h['pesan']) ? mb_substr((string) $h['pesan'], 0, 1000) : $kirim->pesan,
        'terakhir_kirim_at' => now(),
      ]);
      $tercatat++;
    }

    return response()->json(['ok' => true, 'tercatat' => $tercatat]);
  }
}
