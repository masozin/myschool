<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MapelDapodikRef;
use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Penerima sinkronisasi WebService Dapodik dari agen di komputer
 * sekolah (lihat proyek sinkron-dapodik). Otentikasi memakai token
 * agen yang sama dengan Kelola BOS (middleware bos.token): sekolah
 * tujuan ditentukan token, BUKAN isi kiriman.
 *
 * Satu kiriman berisi potret Dapodik untuk satu semester:
 *   {semester_dapodik: "20252", gtk: [...], peserta_didik: [...],
 *    rombel: [...]}  (rombel membawa anggota_rombel di dalamnya)
 *
 * Urutan proses dalam satu transaksi: adopsi PTK -> siswa ->
 * rombel + anggota. Aturan timpa meniru impor Excel Dapodik:
 * kolom kosong tidak menimpa, foto/status/akun/NIS dilindungi,
 * tidak ada yang dihapus. Perbedaan utamanya: jalur ini membawa
 * GUID Dapodik, jadi siswa/rombel/anggota/PTK yang cocok
 * "diadopsi" — dapodik_id-nya diisi — dan sinkron berikutnya
 * mencocokkan langsung via GUID.
 */
class DapodikSinkronController extends Controller
{
  /** Tes koneksi agen: kembalikan identitas sekolah token ini. */
  public function cek(Request $request): JsonResponse
  {
    $sekolahId = (int) $request->attributes->get('bos_sekolah_id');
    abort_unless($sekolahId, 401);

    $sekolah = \App\Models\Sekolah::with('detailTerbaru')->find($sekolahId);

    return response()->json([
      'ok'         => true,
      'sekolah_id' => $sekolahId,
      'npsn'       => $sekolah?->npsn,
      'nama'       => $sekolah?->detailTerbaru?->nama_sekolah,
      'layanan'    => 'sinkron-dapodik v1',
    ]);
  }

  /** Terima satu kiriman sinkron penuh dan terapkan. */
  public function sinkron(Request $request): JsonResponse
  {
    $sekolahId = (int) $request->attributes->get('bos_sekolah_id');
    abort_unless($sekolahId, 401);

    $data = $request->validate([
      'semester_dapodik' => 'required|string|size:5',
      'gtk'              => 'array',
      'peserta_didik'    => 'array',
      'rombel'           => 'array',
      'mapel'            => 'array',
      'pratinjau'        => 'sometimes|boolean',
    ]);
    $pratinjau = (bool) ($data['pratinjau'] ?? false);

    $semester = $this->semesterDariKodeDapodik($data['semester_dapodik']);
    if (!$semester) {
      return response()->json([
        'ok'      => false,
        'message' => 'Semester MySchool untuk kode Dapodik ' . $data['semester_dapodik'] . ' tidak ditemukan. Buat semester itu dulu di MySchool.',
      ], 422);
    }

    // Daftar mapel Dapodik adalah data referensi (bahan halaman
    // pemetaan), bukan data sinkron - disimpan dalam transaksinya
    // sendiri dan TETAP tersimpan walau mode pratinjau.
    $jmlRefMapel = $this->simpanRefMapel($data['mapel'] ?? [], $sekolahId);
    $this->tandaiMapelTerpakai($data['rombel'] ?? [], $sekolahId);

    // Mode pratinjau: proses yang sama persis, tetapi transaksi di-rollback
    // sehingga TIDAK ADA data yang tersimpan - agen hanya menerima rekap
    // hitungan (baru/diadopsi/diperbarui/tetap) untuk diperiksa dulu.
    DB::beginTransaction();
    try {
      $rekap = [
        'ptk_diadopsi'     => 0,
        'ptk_tak_cocok'    => 0,
        'siswa_baru'       => 0,
        'siswa_diadopsi'   => 0,
        'siswa_diperbarui' => 0,
        'siswa_tetap'      => 0,
        'siswa_menunggu'   => 0,
        'rombel_baru'      => 0,
        'rombel_menunggu'  => 0,
        'rombel_diadopsi'  => 0,
        'anggota_baru'     => 0,
        'anggota_diperbarui' => 0,
        'anggota_dilewati' => 0,
        'pengampu_diadopsi' => 0,
        'pengampu_tetap'   => 0,
        'pengampu_tak_cocok' => 0,
        'pengampu_dilewati' => 0,
        'mapel_kode_diadopsi' => 0,
        'catatan'          => [],
      ];

      // Rincian untuk panel penyelesaian di UI agen: entitas yang
      // tak cocok beserta kandidat pasangannya di MySchool, supaya
      // operator bisa memasangkan manual (endpoint /pasangkan).
      $rinci = ['ptk' => [], 'siswa' => [], 'rombel' => [], 'pengampu' => []];

      // Daftar sebaliknya: record MySchool yang tidak ada di data
      // Dapodik kiriman ini (diisi daftarSebaliknya() sesudah semua
      // lintasan — dari keadaan DB di dalam transaksi ini, jadi
      // adopsi barusan sudah terhitung tercakup).
      $sebaliknya = ['ptk' => [], 'siswa' => [], 'rombel' => []];

      $this->adopsiGtk($data['gtk'] ?? [], $sekolahId, $rekap, $rinci);
      $this->sinkronSiswa($data['peserta_didik'] ?? [], $sekolahId, $semester, $rekap, $rinci);
      $this->sinkronRombel($data['rombel'] ?? [], $sekolahId, $semester, $rekap, $rinci);
      $this->daftarSebaliknya($data, $sekolahId, $semester, $sebaliknya);
      $rekap['ptk_hanya_myschool'] = count($sebaliknya['ptk']);
      $rekap['siswa_hanya_myschool'] = count($sebaliknya['siswa']);
      $rekap['rombel_hanya_myschool'] = count($sebaliknya['rombel']);
      if (($rekap['pengampu_dilewati'] ?? 0) > 0) {
        $rekap['catatan'][] = $rekap['pengampu_dilewati']
          . ' pembelajaran Guru Kelas dilewati: bukan mapel di MySchool'
          . ' (tugas wali kelas tercatat lewat rombelnya).';
      }

      if ($pratinjau) {
        DB::rollBack();
      } else {
        DB::commit();
      }
    } catch (\Throwable $e) {
      DB::rollBack();
      throw $e;
    }

    $rekap['mapel_ref_diperbarui'] = $jmlRefMapel;

    return response()->json(['ok' => true, 'pratinjau' => $pratinjau, 'semester_id' => $semester->id, 'rekap' => $rekap, 'rinci' => $rinci, 'sebaliknya' => $sebaliknya]);
  }

  /**
   * DAFTAR SEBALIKNYA: PTK / siswa / rombel yang ada di MySchool
   * tetapi TIDAK ada di data Dapodik kiriman sinkron ini. Sifatnya
   * daftar informasi untuk operator (tab 'Hanya di MySchool' di UI
   * agen) — tidak ada tindakan apa pun dari daftar ini; sinkron
   * tidak pernah menghapus data.
   *
   * Dua status:
   *  - 'hilang': dapodik_id terisi tetapi GUID-nya tidak ada di
   *    kiriman — kemungkinan terhapus/berubah di Dapodik.
   *  - 'belum': dapodik_id kosong — belum pernah terhubung; bisa
   *    jadi memang data lokal yang sah (mis. PTK honorer yang
   *    belum masuk Dapodik).
   *
   * Dihitung dari keadaan DB di dalam transaksi sinkron (sesudah
   * semua lintasan), jadi record yang baru teradopsi pada sinkron
   * ini sudah terhitung tercakup — termasuk pada mode pratinjau.
   * Jenis yang kirimannya kosong dilewati seluruhnya, supaya
   * kiriman sebagian tidak memicu daftar palsu.
   */
  private function daftarSebaliknya(array $data, int $sekolahId, Semester $semester, array &$sebaliknya): void
  {
    // ── PTK sekolah ini ──
    $gtkGuid = [];
    foreach ($data['gtk'] ?? [] as $g) {
      $guid = $this->ambil($g, ['ptk_id']);
      if ($guid) {
        $gtkGuid[$guid] = true;
      }
    }
    if ($gtkGuid) {
      foreach (Ptk::where('sekolah_id', $sekolahId)->orderBy('nama_ptk')->get() as $p) {
        if ($p->dapodik_id && isset($gtkGuid[$p->dapodik_id])) {
          continue;
        }
        $sebaliknya['ptk'][] = [
          'label'  => $p->nama_ptk,
          'info'   => 'NIK ' . ($p->nik ?: '—') . ', NIP ' . ($p->nip ?: '—'),
          'status' => $p->dapodik_id ? 'hilang' : 'belum',
        ];
      }
    }

    // ── Siswa terdaftar di sekolah ini (registrasi terbarunya) ──
    $pdGuid = [];
    foreach ($data['peserta_didik'] ?? [] as $pd) {
      $guid = $this->ambil($pd, ['peserta_didik_id']);
      if ($guid) {
        $pdGuid[$guid] = true;
      }
    }
    if ($pdGuid) {
      $regPerSiswa = [];
      foreach (SiswaRegistrasi::where('sekolah_id', $sekolahId)->orderBy('id')->get() as $reg) {
        $regPerSiswa[$reg->siswa_id] = $reg;
      }
      $daftarSiswa = Siswa::whereIn('id', array_keys($regPerSiswa))
        ->orderBy('nama_siswa')->get();
      foreach ($daftarSiswa as $s) {
        if ($s->dapodik_id && isset($pdGuid[$s->dapodik_id])) {
          continue;
        }
        $info = 'NISN ' . ($s->nisn ?: '—');
        $statusReg = $regPerSiswa[$s->id]->status ?? null;
        if ($statusReg && $statusReg !== 'aktif') {
          $info .= ', registrasi: ' . $statusReg;
        }
        $sebaliknya['siswa'][] = [
          'label'  => $s->nama_siswa,
          'info'   => $info,
          'status' => $s->dapodik_id ? 'hilang' : 'belum',
        ];
      }
    }

    // ── Rombel sekolah ini pada semester sinkron (reguler saja,
    //    menyamai saringan lintasan rombel) ──
    $rbGuid = [];
    foreach ($data['rombel'] ?? [] as $rb) {
      $jenis = $this->ambil($rb, ['jenis_rombel_id', 'jenis_rombel']);
      if ($jenis !== null && (string) $jenis !== '1') {
        continue;
      }
      $guid = $this->ambil($rb, ['rombongan_belajar_id']);
      if ($guid) {
        $rbGuid[$guid] = true;
      }
    }
    if ($rbGuid) {
      $daftarRombel = Rombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->orderBy('nama_rombel')->get();
      foreach ($daftarRombel as $r) {
        if ($r->dapodik_id && isset($rbGuid[$r->dapodik_id])) {
          continue;
        }
        $sebaliknya['rombel'][] = [
          'label'  => $r->nama_rombel,
          'info'   => 'Tingkat ' . ($r->tingkat ?: '—'),
          'status' => $r->dapodik_id ? 'hilang' : 'belum',
        ];
      }
    }
  }

  /**
   * Terapkan keputusan operator dari panel penyelesaian UI agen.
   * Dua aksi per entitas:
   *  - 'pasang' (bawaan): operator memilih record MySchool untuk
   *    entitas Dapodik yang tak cocok otomatis. Menerapkan = mengisi
   *    dapodik_id record pilihan dengan GUID Dapodik — persis
   *    adopsi otomatis, hanya keputusannya dari operator. Pengaman:
   *    record yang sudah terikat GUID lain ditolak, dan GUID yang
   *    sudah dipakai record lain ditolak; tidak ada data yang
   *    dihapus/ditimpa selain dapodik_id yang masih kosong.
   *  - 'baru': buat record baru dari data Dapodik yang dikirim
   *    panel (bahan 'data' dari rincian sinkron). Isi pembuatannya
   *    sama dengan pembuatan otomatis yang lama; yang berubah
   *    hanya pemicunya — keputusan operator, bukan sinkron.
   */
  public function pasangkan(Request $request): JsonResponse
  {
    $sekolahId = (int) $request->attributes->get('bos_sekolah_id');
    abort_unless($sekolahId, 401);

    $data = $request->validate([
      'pasangan'               => 'required|array|min:1',
      'pasangan.*.jenis'       => 'required|in:ptk,siswa,rombel,pengampu',
      'pasangan.*.dapodik_id'  => 'required|string',
      'pasangan.*.aksi'        => 'sometimes|in:pasang,baru',
      'pasangan.*.target_id'   => 'sometimes|integer',
      'pasangan.*.data'        => 'sometimes|array',
    ]);

    $hasil = [];
    foreach ($data['pasangan'] as $p) {
      $jenis = $p['jenis'];
      $guid = $p['dapodik_id'];

      if (($p['aksi'] ?? 'pasang') === 'baru') {
        $hasil[] = $this->buatBaruDariPanel($jenis, $guid, $p['data'] ?? [], $sekolahId);
        continue;
      }

      $targetId = (int) ($p['target_id'] ?? 0);
      $baris = ['jenis' => $jenis, 'dapodik_id' => $guid, 'target_id' => $targetId];
      if (!$targetId) {
        $hasil[] = $baris + ['status' => 'gagal', 'pesan' => 'Record tujuan tidak dipilih.'];
        continue;
      }

      $model = match ($jenis) {
        'ptk'      => Ptk::where('sekolah_id', $sekolahId)->find($targetId),
        // Siswa tidak punya sekolah_id sendiri: kepemilikannya
        // lewat registrasi di sekolah token ini.
        'siswa'    => Siswa::whereHas('siswaRegistrasi', fn ($q) => $q->where('sekolah_id', $sekolahId))
          ->find($targetId),
        'rombel'   => Rombel::where('sekolah_id', $sekolahId)->find($targetId),
        'pengampu' => Pengampu::where('sekolah_id', $sekolahId)->find($targetId),
      };
      if (!$model) {
        $hasil[] = $baris + ['status' => 'gagal', 'pesan' => 'Record tujuan tidak ditemukan di sekolah ini.'];
        continue;
      }
      if ($model->dapodik_id && $model->dapodik_id !== $guid) {
        $hasil[] = $baris + ['status' => 'gagal', 'pesan' => 'Record tujuan sudah terikat data Dapodik lain.'];
        continue;
      }
      if ($model->dapodik_id === $guid) {
        $hasil[] = $baris + ['status' => 'ok', 'pesan' => 'Sudah terpasang sebelumnya.'];
        continue;
      }
      $kelas = $model::class;
      if ($kelas::where('dapodik_id', $guid)->where('id', '!=', $targetId)->exists()) {
        $hasil[] = $baris + ['status' => 'gagal', 'pesan' => 'Data Dapodik ini sudah terpasang ke record lain.'];
        continue;
      }
      $model->update(['dapodik_id' => $guid]);
      $hasil[] = $baris + ['status' => 'ok', 'pesan' => 'Terpasang.'];
    }

    return response()->json(['ok' => true, 'hasil' => $hasil]);
  }

  /**
   * Aksi 'baru' dari panel: buat record MySchool dari data Dapodik.
   * Idempoten — GUID yang sudah punya record dianggap selesai.
   * Kegagalan basis data (unik NIP/NISN dsb.) dilaporkan per item,
   * tidak menggagalkan item lain.
   */
  private function buatBaruDariPanel(string $jenis, string $guid, array $data, int $sekolahId): array
  {
    $baris = ['jenis' => $jenis, 'dapodik_id' => $guid, 'aksi' => 'baru'];

    try {
      if ($jenis === 'ptk') {
        if (Ptk::where('sekolah_id', $sekolahId)->where('dapodik_id', $guid)->exists()) {
          return $baris + ['status' => 'ok', 'pesan' => 'PTK ini sudah ada di MySchool.'];
        }
        if (Ptk::where('dapodik_id', $guid)->exists()) {
          return $baris + ['status' => 'gagal', 'pesan' => 'PTK ini terdaftar di sekolah lain — tidak dibuat ulang dari token sekolah ini.'];
        }
        $nama = trim((string) ($data['nama_ptk'] ?? ''));
        $jk = $data['jenis_kelamin'] ?? null;
        if ($nama === '') {
          return $baris + ['status' => 'gagal', 'pesan' => 'Nama PTK dari Dapodik kosong.'];
        }
        if (!in_array($jk, ['L', 'P'], true)) {
          return $baris + ['status' => 'gagal', 'pesan' => 'Jenis kelamin dari Dapodik tidak terbaca (L/P) — buat PTK ini manual di modul PTK.'];
        }
        $ptk = Ptk::create(array_filter([
          'dapodik_id'    => $guid,
          'nama_ptk'      => $nama,
          'nik'           => $data['nik'] ?? null,
          'nip'           => $data['nip'] ?? null,
          'tempat_lahir'  => $data['tempat_lahir'] ?? null,
          'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
          'jenis_kelamin' => $jk,
          'jabatan'       => $this->jabatanDariDapodik($data['jabatan'] ?? null),
          'sekolah_id'    => $sekolahId,
        ], fn ($v) => $v !== null && $v !== ''));
        return $baris + ['status' => 'ok', 'pesan' => 'PTK baru dibuat: ' . $ptk->nama_ptk . '. Atur jabatan/akunnya di modul PTK bila perlu.'];
      }

      if ($jenis === 'siswa') {
        $siswaAda = Siswa::where('dapodik_id', $guid)->first();
        if ($siswaAda) {
          $milikIni = SiswaRegistrasi::where('siswa_id', $siswaAda->id)
            ->where('sekolah_id', $sekolahId)->exists();
          return $milikIni
            ? $baris + ['status' => 'ok', 'pesan' => 'Siswa ini sudah ada di MySchool.']
            : $baris + ['status' => 'gagal', 'pesan' => 'Siswa ini terdaftar di sekolah lain — urus mutasinya dulu, tidak dibuat ulang dari token sekolah ini.'];
        }
        $f = is_array($data['siswa'] ?? null) ? $data['siswa'] : [];
        $kurang = [];
        if (empty($f['nama_siswa'])) {
          $kurang[] = 'nama';
        }
        if (empty($f['tgl_lahir'])) {
          $kurang[] = 'tanggal lahir';
        }
        if (empty($f['tempat_lahir'])) {
          $kurang[] = 'tempat lahir';
        }
        if (!in_array($f['jenis_kelamin'] ?? null, ['L', 'P'], true)) {
          $kurang[] = 'jenis kelamin';
        }
        if (empty($f['agama'])) {
          $kurang[] = 'agama';
        }
        if ($kurang) {
          return $baris + ['status' => 'gagal', 'pesan' => 'Data wajib siswa kurang (' . implode(', ', $kurang) . ') — tidak bisa dibuat baru.'];
        }
        $reg = is_array($data['registrasi'] ?? null) ? $data['registrasi'] : [];
        $siswaBaru = DB::transaction(function () use ($f, $reg, $guid, $sekolahId) {
          $siswa = Siswa::create(array_merge(
            array_filter($f, fn ($v) => $v !== null && $v !== ''),
            ['dapodik_id' => $guid, 'status' => 'aktif']
          ));
          SiswaRegistrasi::create([
            'siswa_id'          => $siswa->id,
            'sekolah_id'        => $sekolahId,
            'nis'               => $reg['nis'] ?? null,
            'jenis_pendaftaran' => $reg['jenis_pendaftaran'] ?? 'Baru',
            'tingkat'           => 1,
            'tanggal_diterima'  => $reg['tanggal_diterima'] ?? now()->format('Y-m-d'),
            'sekolah_asal'      => $reg['sekolah_asal'] ?? null,
            'status'            => 'aktif',
          ]);
          return $siswa;
        });
        return $baris + ['status' => 'ok', 'pesan' => 'Siswa baru dibuat: ' . $siswaBaru->nama_siswa . '. Keanggotaannya masuk pada sinkron berikutnya.'];
      }

      if ($jenis === 'rombel') {
        $semesterId = (int) ($data['semester_id'] ?? 0);
        if ($semesterId && Rombel::where('sekolah_id', $sekolahId)
          ->where('semester_id', $semesterId)->where('dapodik_id', $guid)->exists()) {
          return $baris + ['status' => 'ok', 'pesan' => 'Rombel ini sudah ada di MySchool.'];
        }
        if (Rombel::where('dapodik_id', $guid)->where('sekolah_id', '!=', $sekolahId)->exists()) {
          return $baris + ['status' => 'gagal', 'pesan' => 'Rombel ini milik sekolah lain — tidak dibuat ulang dari token sekolah ini.'];
        }
        $nama = trim((string) ($data['nama_rombel'] ?? ''));
        $kurikulumId = (int) ($data['kurikulum_id'] ?? 0);
        if ($nama === '' || !$semesterId || !Semester::find($semesterId)) {
          return $baris + ['status' => 'gagal', 'pesan' => 'Data rombel tidak lengkap (nama/semester) — sinkron ulang untuk menyegarkan daftar.'];
        }
        if (!$kurikulumId || !\App\Models\Kurikulum::find($kurikulumId)) {
          return $baris + ['status' => 'gagal', 'pesan' => 'Kurikulum bawaan tidak ditemukan — buat rombel ini manual di MySchool.'];
        }
        $rombel = Rombel::create([
          'dapodik_id'   => $guid,
          'nama_rombel'  => $nama,
          'tingkat'      => max(1, min(12, (int) ($data['tingkat'] ?? 1))),
          'kurikulum_id' => $kurikulumId,
          'semester_id'  => $semesterId,
          'sekolah_id'   => $sekolahId,
        ]);
        return $baris + ['status' => 'ok', 'pesan' => 'Rombel baru dibuat: ' . $rombel->nama_rombel . '. Anggota + pengampunya menyusul pada sinkron berikutnya.'];
      }
    } catch (\Throwable $e) {
      return $baris + ['status' => 'gagal', 'pesan' => 'Gagal membuat baru (kemungkinan data unik seperti NIP/NISN sudah dipakai record lain).'];
    }

    return $baris + ['status' => 'gagal', 'pesan' => 'Pengampu tidak dibuat dari panel — selesaikan pasangan PTK/mapelnya, lalu sinkron ulang.'];
  }

  // ─────────────────────────────────────────────────────────────────
  // GTK: adopsi dapodik_id saja (NIK -> NIP), tanpa membuat/menimpa
  // ─────────────────────────────────────────────────────────────────
  private function adopsiGtk(array $gtkList, int $sekolahId, array &$rekap, array &$rinci): void
  {
    // Kandidat pasangan manual: PTK sekolah ini yang belum punya
    // dapodik_id (dihitung sekali, dipakai semua baris tak cocok).
    $kandidatPtk = Ptk::where('sekolah_id', $sekolahId)->whereNull('dapodik_id')
      ->orderBy('nama_ptk')->get()
      ->map(fn ($p) => [
        'id'    => $p->id,
        'label' => $p->nama_ptk . ' (NIK ' . ($p->nik ?: '—') . ', lahir ' . ($p->tanggal_lahir?->format('Y-m-d') ?? '—') . ')',
      ])->all();

    foreach ($gtkList as $g) {
      $ptkIdDapodik = $this->ambil($g, ['ptk_id']);
      if (!$ptkIdDapodik) {
        continue;
      }
      $sudah = Ptk::where('sekolah_id', $sekolahId)->where('dapodik_id', $ptkIdDapodik)->exists();
      if ($sudah) {
        continue;
      }
      $ptk = null;
      $nik = $this->ambil($g, ['nik']);
      if ($nik) {
        $ptk = Ptk::where('sekolah_id', $sekolahId)->where('nik', $nik)->first();
      }
      if (!$ptk) {
        $nip = $this->ambil($g, ['nip']);
        if ($nip) {
          $ptk = Ptk::where('sekolah_id', $sekolahId)->where('nip', $nip)->first();
        }
      }
      if (!$ptk) {
        // Cadangan terakhir: nama + tanggal lahir persis (NIK/NIP di
        // MySchool sering belum terisi). Wajib tepat satu kandidat dan
        // tercatat di catatan agar bisa diaudit.
        $namaGtk = $this->ambil($g, ['nama', 'nama_ptk']);
        $tglGtk = $this->tanggalPd($this->ambil($g, ['tanggal_lahir']));
        if ($namaGtk && $tglGtk) {
          $kandidat = Ptk::where('sekolah_id', $sekolahId)
            ->whereNull('dapodik_id')
            ->whereRaw('LOWER(nama_ptk) = ?', [mb_strtolower(trim($namaGtk))])
            ->whereDate('tanggal_lahir', $tglGtk)
            ->get();
          if ($kandidat->count() === 1) {
            $ptk = $kandidat->first();
            $rekap['catatan'][] = 'PTK ' . $namaGtk
              . ' teradopsi lewat nama + tanggal lahir (NIK/NIP belum cocok).';
          }
        }
      }
      if ($ptk && !$ptk->dapodik_id) {
        $ptk->update(['dapodik_id' => $ptkIdDapodik]);
        $rekap['ptk_diadopsi']++;
      } elseif (!$ptk) {
        $rekap['ptk_tak_cocok']++;
        $namaGtk = $this->ambil($g, ['nama', 'nama_ptk']) ?? $ptkIdDapodik;
        $rekap['catatan'][] = 'PTK ' . $namaGtk
          . ' belum cocok dengan PTK mana pun di MySchool (NIK/NIP/nama+tanggal lahir).';
        $rinci['ptk'][] = [
          'dapodik_id' => $ptkIdDapodik,
          'label'      => $namaGtk,
          'info'       => 'NIK ' . ($this->ambil($g, ['nik']) ?? '—')
            . ', NIP ' . ($this->ambil($g, ['nip']) ?? '—')
            . ', lahir ' . ($this->tanggalPd($this->ambil($g, ['tanggal_lahir'])) ?? '—'),
          'status'     => 'tak_cocok',
          'kandidat'   => $kandidatPtk,
          // Bahan "Buat baru" dari panel: data GTK Dapodik yang
          // cukup untuk membuat record PTK (jabatan bawaan 'Guru',
          // dibetulkan operator di modul PTK bila perlu).
          'data'       => [
            'nama_ptk'      => $namaGtk,
            'nik'           => $this->ambil($g, ['nik']),
            'nip'           => $this->ambil($g, ['nip']),
            'tempat_lahir'  => $this->ambil($g, ['tempat_lahir']),
            'tanggal_lahir' => $this->tanggalPd($this->ambil($g, ['tanggal_lahir'])),
            'jenis_kelamin' => $this->ambil($g, ['jenis_kelamin']),
            'jabatan'       => $this->jabatanDariDapodik($this->ambil($g, ['jabatan', 'jenis_ptk'])),
          ],
        ];
      }
    }
  }

  // ─────────────────────────────────────────────────────────────────
  // SISWA: cocok GUID -> NISN -> NIK -> baru; adopsi + perbarui aman
  // ─────────────────────────────────────────────────────────────────
  private function sinkronSiswa(array $pdList, int $sekolahId, Semester $semester, array &$rekap, array &$rinci): void
  {
    // Registrasi terbaru per siswa di sekolah ini.
    $regPerSiswa = [];
    foreach (SiswaRegistrasi::where('sekolah_id', $sekolahId)->orderBy('id')->get() as $reg) {
      $regPerSiswa[$reg->siswa_id] = $reg;
    }

    // Kandidat pasangan manual: siswa terdaftar di sekolah ini
    // yang belum punya dapodik_id.
    $kandidatSiswa = Siswa::whereIn('id', array_keys($regPerSiswa))
      ->whereNull('dapodik_id')->orderBy('nama_siswa')->get()
      ->map(fn ($s) => [
        'id'    => $s->id,
        'label' => $s->nama_siswa . ' (NISN ' . ($s->nisn ?: '—') . ')',
      ])->all();

    foreach ($pdList as $pd) {
      $guid = $this->ambil($pd, ['peserta_didik_id']);
      if (!$guid) {
        continue;
      }

      $siswa = Siswa::where('dapodik_id', $guid)->first();
      $diadopsi = false;

      if (!$siswa) {
        $nisn = $this->ambil($pd, ['nisn']);
        if ($nisn) {
          $siswa = Siswa::where('nisn', $nisn)->first();
        }
      }
      if (!$siswa) {
        $nik = $this->ambil($pd, ['nik']);
        if ($nik) {
          $siswa = Siswa::where('nik', $nik)->first();
        }
      }

      $fields = $this->fieldSiswaDariPd($pd);

      if (!$siswa) {
        // ── Siswa baru ──
        $kurang = [];
        if (empty($fields['tgl_lahir'])) {
          $kurang[] = 'tanggal lahir';
        }
        if (empty($fields['tempat_lahir'])) {
          $kurang[] = 'tempat lahir';
        }
        if (!in_array($fields['jenis_kelamin'] ?? null, ['L', 'P'], true)) {
          $kurang[] = 'jenis kelamin';
        }
        if (empty($fields['agama'])) {
          $kurang[] = 'agama';
        }
        if ($kurang) {
          $rekap['catatan'][] = ($fields['nama_siswa'] ?? $guid) . ': siswa baru dilewati, data wajib kurang (' . implode(', ', $kurang) . ').';
          $rinci['siswa'][] = [
            'dapodik_id' => $guid,
            'label'      => $fields['nama_siswa'] ?? $guid,
            'info'       => 'Siswa baru — data wajib kurang: ' . implode(', ', $kurang)
              . '. Tidak bisa dibuat baru; pasangkan ke siswa yang sudah ada bila sebenarnya orang yang sama, atau lewati.',
            'status'     => 'kurang',
            'kandidat'   => $kandidatSiswa,
          ];
          continue;
        }

        // Model daftar penuh (keputusan operator 2026-12-01): siswa
        // baru TIDAK dibuat otomatis. Ia masuk daftar rinci sebagai
        // 'baru' beserta bahan pembuatannya; operator memilih Buat
        // baru / Pasangkan / Lewati di panel, dan pembuatannya
        // terjadi di endpoint /pasangkan (aksi 'baru') — isinya
        // persis pembuatan otomatis yang lama (record + registrasi).
        $nis = $this->ambil($pd, ['nipd']);
        if ($nis && SiswaRegistrasi::where('sekolah_id', $sekolahId)->where('nis', $nis)->exists()) {
          $nis = null;
        }
        $rekap['siswa_menunggu']++;
        $rinci['siswa'][] = [
          'dapodik_id' => $guid,
          'label'      => $fields['nama_siswa'] ?? $guid,
          'info'       => 'Siswa baru dari Dapodik — belum ada di MySchool (NISN '
            . ($fields['nisn'] ?? '—') . ').',
          'status'     => 'baru',
          'kandidat'   => $kandidatSiswa,
          'data'       => [
            'siswa'      => array_filter($fields, fn($v) => $v !== null && $v !== ''),
            'registrasi' => [
              'nis'               => $nis,
              'jenis_pendaftaran' => $this->ambil($pd, ['sekolah_asal']) ? 'Pindahan' : 'Baru',
              'sekolah_asal'      => $this->ambil($pd, ['sekolah_asal']),
              'tanggal_diterima'  => $semester->tanggal_mulai?->format('Y-m-d') ?? now()->format('Y-m-d'),
            ],
          ],
        ];
        continue;
      }

      // Siswa milik sekolah lain tidak disentuh sama sekali:
      // field tidak ditimpa dan GUID tidak diadopsi. Yang belum
      // punya registrasi di mana pun tetap diperbarui karena
      // NISN/NIK-nya memang unik global.
      $milikSekolahIni = isset($regPerSiswa[$siswa->id]);
      $punyaRegistrasi = SiswaRegistrasi::where('siswa_id', $siswa->id)->exists();
      if ($punyaRegistrasi && !$milikSekolahIni) {
        $rekap['catatan'][] = ($fields['nama_siswa'] ?? $guid)
          . ': terdaftar di sekolah lain, dilewati tanpa perubahan.';
        continue;
      }

      // ── Siswa lama: adopsi GUID bila belum ada ──
      if (!$siswa->dapodik_id) {
        $siswa->dapodik_id = $guid;
        $diadopsi = true;
      }

      $berubah = false;
      foreach ($fields as $kolom => $nilai) {
        if ($nilai === null || $nilai === '') {
          continue; // kosong tidak menimpa
        }
        $lama = $siswa->getAttribute($kolom);
        if ($lama instanceof \DateTimeInterface) {
          $lama = $lama->format('Y-m-d');
        }
        if (trim((string) $lama) !== trim((string) $nilai)) {
          $siswa->setAttribute($kolom, $nilai);
          $berubah = true;
        }
      }
      if ($berubah || $diadopsi) {
        $siswa->save();
      }

      if ($diadopsi) {
        $rekap['siswa_diadopsi']++;
      } elseif ($berubah) {
        $rekap['siswa_diperbarui']++;
      } else {
        $rekap['siswa_tetap']++;
      }
    }
  }

  // ─────────────────────────────────────────────────────────────────
  // ROMBEL + ANGGOTA: hanya rombel reguler; upsert per semester
  // ─────────────────────────────────────────────────────────────────
  private function sinkronRombel(array $rombelList, int $sekolahId, Semester $semester, array &$rekap, array &$rinci): void
  {
    $kurikulumBawaan = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->select('kurikulum_id', DB::raw('COUNT(*) as jml'))
      ->groupBy('kurikulum_id')->orderByDesc('jml')
      ->value('kurikulum_id')
      ?? \App\Models\Kurikulum::orderBy('id')->value('id');

    foreach ($rombelList as $rb) {
      // Hanya rombel reguler (jenis_rombel_id 1); ekskul/paket dll dilewati.
      $jenis = $this->ambil($rb, ['jenis_rombel_id', 'jenis_rombel']);
      if ($jenis !== null && (string) $jenis !== '1') {
        continue;
      }
      $guid = $this->ambil($rb, ['rombongan_belajar_id']);
      $nama = $this->ambil($rb, ['nama']);
      if (!$guid || !$nama) {
        continue;
      }
      $tingkat = (int) ($this->ambil($rb, ['tingkat_pendidikan_id', 'tingkat']) ?? 0);

      $statusRombel = 'tetap';
      $rombel = Rombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->where('dapodik_id', $guid)->first();
      if (!$rombel) {
        // Pencocokan nama berdasar MAKNA (tingkat + huruf cabang), bukan
        // ejaan: "Kelas 1.A" = "Kelas 1a" = "1A" = "Kelas I-A".
        $kunciNama = $this->kunciRombel($nama);
        $rombel = Rombel::where('sekolah_id', $sekolahId)
          ->where('semester_id', $semester->id)
          ->get()
          ->first(fn ($r) => $this->kunciRombel($r->nama_rombel) === $kunciNama);
        if ($rombel && !$rombel->dapodik_id) {
          $rombel->dapodik_id = $guid;
          $rombel->save();
          $rekap['rombel_diadopsi']++;
          $statusRombel = 'diadopsi';
        }
      }
      if (!$rombel) {
        if (!$kurikulumBawaan) {
          $rekap['catatan'][] = 'Rombel ' . $nama . ' dilewati: belum ada kurikulum di MySchool.';
          $rinci['rombel'][] = [
            'dapodik_id' => $guid,
            'label'      => $nama,
            'info'       => 'Tidak dibuat otomatis: belum ada kurikulum di MySchool. Pasangkan ke rombel yang sudah ada bila sebenarnya rombel yang sama.',
            'status'     => 'dilewati',
            'kandidat'   => Rombel::where('sekolah_id', $sekolahId)
              ->where('semester_id', $semester->id)->whereNull('dapodik_id')
              ->orderBy('nama_rombel')->get()
              ->map(fn ($r) => ['id' => $r->id, 'label' => $r->nama_rombel])->all(),
          ];
          continue;
        }
        // Model daftar penuh: rombel baru TIDAK dibuat otomatis —
        // masuk daftar sebagai 'baru' beserta bahan pembuatannya
        // (kurikulum bawaan sama seperti aturan lama). Anggota dan
        // pengampunya menyusul pada sinkron berikutnya sesudah
        // rombel dibuat lewat panel.
        $rekap['rombel_menunggu']++;
        $rinci['rombel'][] = [
          'dapodik_id' => $guid,
          'label'      => $nama,
          'info'       => 'Rombel baru dari Dapodik — belum ada di MySchool semester ini.',
          'status'     => 'baru',
          'kandidat'   => [],
          'data'       => [
            'nama_rombel'  => $nama,
            'tingkat'      => $tingkat >= 1 && $tingkat <= 12 ? $tingkat : 1,
            'kurikulum_id' => (int) $kurikulumBawaan,
            'semester_id'  => $semester->id,
          ],
        ];
        continue;
      }

      // Wali kelas dari PTK Dapodik bila PTK-nya sudah teradopsi.
      $waliBelum = false;
      $ptkGuid = $this->ambil($rb, ['ptk_id']);
      if ($ptkGuid) {
        $wali = Ptk::where('sekolah_id', $sekolahId)->where('dapodik_id', $ptkGuid)->first();
        if ($wali && (int) $rombel->ptk_id !== (int) $wali->id) {
          $rombel->update(['ptk_id' => $wali->id]);
        }
        $waliBelum = !$wali;
      }
      $rinci['rombel'][] = [
        'dapodik_id' => $guid,
        'label'      => $nama,
        'info'       => $waliBelum
          ? 'Wali kelasnya belum teradopsi dari Dapodik — selesaikan pasangannya di tab PTK, lalu sinkron ulang.'
          : '',
        'status'     => $statusRombel,
        'kandidat'   => [],
      ];

      // ── Anggota rombel ──
      $anggotaList = $rb['anggota_rombel'] ?? $rb['anggota'] ?? [];
      if (!is_array($anggotaList)) {
        continue;
      }
      foreach ($anggotaList as $ag) {
        $pdGuid = $this->ambil($ag, ['peserta_didik_id']);
        $agGuid = $this->ambil($ag, ['anggota_rombel_id']);
        if (!$pdGuid) {
          $rekap['anggota_dilewati']++;
          continue;
        }
        $siswa = Siswa::where('dapodik_id', $pdGuid)->first();
        if (!$siswa) {
          $rekap['anggota_dilewati']++;
          continue;
        }
        // Anggota hanya untuk siswa terdaftar di sekolah token
        // ini; siswa sekolah lain tidak ditarik masuk rombel.
        $terdaftarDiSini = SiswaRegistrasi::where('siswa_id', $siswa->id)
          ->where('sekolah_id', $sekolahId)->exists();
        if (!$terdaftarDiSini) {
          $rekap['anggota_dilewati']++;
          $rekap['catatan'][] = $siswa->nama_siswa
            . ': belum terdaftar di sekolah ini, keanggotaan rombel dilewati.';
          continue;
        }
        $anggota = RombelAnggota::where('siswa_id', $siswa->id)
          ->where('semester_id', $semester->id)
          ->where('sekolah_id', $sekolahId)
          ->first();
        if (!$anggota) {
          RombelAnggota::create([
            'dapodik_id'  => $agGuid,
            'siswa_id'    => $siswa->id,
            'rombel_id'   => $rombel->id,
            'semester_id' => $semester->id,
            'sekolah_id'  => $sekolahId,
          ]);
          $rekap['anggota_baru']++;
        } else {
          $ubah = [];
          if ((int) $anggota->rombel_id !== (int) $rombel->id) {
            $ubah['rombel_id'] = $rombel->id;
          }
          if ($agGuid && $anggota->dapodik_id !== $agGuid) {
            $ubah['dapodik_id'] = $agGuid;
          }
          if ($ubah) {
            $anggota->update($ubah);
            $rekap['anggota_diperbarui']++;
          }
        }
      }

      // ── Pembelajaran -> adopsi pengampu (Fase 2 agen) ──
      $pembelajaranList = $rb['pembelajaran'] ?? [];
      if (is_array($pembelajaranList)) {
        // Hitung pembelajaran per mapel di rombel ini: cadangan
        // adopsi beda guru hanya boleh jalan bila tepat satu
        // pembelajaran untuk rombel+mapel itu (tidak menebak
        // di antara dua pembelajaran guru berbeda).
        $jmlPbPerMapel = [];
        foreach ($pembelajaranList as $pbHitung) {
          if (is_array($pbHitung)) {
            $kodeHitung = (string) $this->ambil($pbHitung, ['mata_pelajaran_id']);
            $jmlPbPerMapel[$kodeHitung] = ($jmlPbPerMapel[$kodeHitung] ?? 0) + 1;
          }
        }
        foreach ($pembelajaranList as $pb) {
          if (is_array($pb)) {
            // Pembelajaran Guru Kelas (400200000): bukan pengampu,
            // tetapi GUID-nya disimpan di rombel sebagai
            // pembelajaran_id untuk kirim nilai mapel wali kelas.
            if ((string) $this->ambil($pb, ['mata_pelajaran_id']) === '400200000') {
              $gkPb = $this->ambil($pb, ['pembelajaran_id']);
              $gkPtk = $this->ambil($pb, ['ptk_id']);
              if ($gkPb && ($rombel->gk_pembelajaran_id !== $gkPb || $rombel->gk_ptk_id !== $gkPtk)) {
                $rombel->update(['gk_pembelajaran_id' => $gkPb, 'gk_ptk_id' => $gkPtk]);
              }
            }
            $kodePb = (string) $this->ambil($pb, ['mata_pelajaran_id']);
            $this->adopsiPembelajaran($pb, $rombel, $sekolahId, $semester, $rekap, $rinci, $jmlPbPerMapel[$kodePb] ?? 1);
          }
        }
      }
    }
  }

  /**
   * Simpan daftar mata pelajaran Dapodik (getMataPelajaran) sebagai
   * referensi pemetaan per sekolah. Upsert berdasar kode_dapodik;
   * mengembalikan jumlah baris yang diterima.
   */
  private function simpanRefMapel(array $mapelList, int $sekolahId): int
  {
    $jml = 0;
    DB::transaction(function () use ($mapelList, $sekolahId, &$jml) {
      foreach ($mapelList as $m) {
        if (!is_array($m)) {
          continue;
        }
        $kode = $this->ambil($m, ['mata_pelajaran_id']);
        $nama = $this->ambil($m, ['nama', 'nama_mata_pelajaran', 'mata_pelajaran_id_str']);
        if ($kode === null || !ctype_digit((string) $kode) || !$nama) {
          continue;
        }
        MapelDapodikRef::updateOrCreate(
          ['sekolah_id' => $sekolahId, 'kode_dapodik' => (int) $kode],
          ['nama' => $nama]
        );
        $jml++;
      }
    });

    return $jml;
  }

  /**
   * Tandai referensi mapel yang benar-benar muncul di pembelajaran
   * kiriman ini (katalog Dapodik ribuan baris; halaman pemetaan
   * menampilkan yang terpakai lebih dulu).
   */
  private function tandaiMapelTerpakai(array $rombelList, int $sekolahId): void
  {
    $kodeTerpakai = [];
    foreach ($rombelList as $rb) {
      if (!is_array($rb)) {
        continue;
      }
      foreach (($rb['pembelajaran'] ?? []) as $pb) {
        if (!is_array($pb)) {
          continue;
        }
        $kode = $this->ambil($pb, ['mata_pelajaran_id']);
        if ($kode !== null && ctype_digit((string) $kode)) {
          $kodeTerpakai[] = (int) $kode;
        }
      }
    }
    if (!$kodeTerpakai) {
      return;
    }
    MapelDapodikRef::where('sekolah_id', $sekolahId)
      ->whereIn('kode_dapodik', array_unique($kodeTerpakai))
      ->update(['dipakai' => true]);
  }

  /**
   * Adopsi satu pembelajaran Dapodik ke pengampu MySchool: pengampu
   * dicocokkan berdasar rombel + guru (GUID PTK teradopsi) + mapel
   * (kode Dapodik mata_pelajaran_id; cadangan nama mapel yang
   * cocok persis, TANPA menulis kode master — pemetaan kode
   * adalah keputusan Admin/operator). Hanya mengisi
   * dapodik_id pengampu - pengampu TIDAK dibuat otomatis dan
   * target_jam tidak diubah.
   *
   * Cadangan beda guru (keputusan pemilik 2026-12-20): bila tidak
   * ada pengampu berguru sama, tetapi rombel+mapel ini hanya punya
   * SATU pembelajaran di Dapodik dan hanya SATU pengampu di
   * MySchool yang belum terikat, pembelajaran itu diadopsi ke
   * pengampu tersebut walaupun gurunya berbeda — nilai lalu
   * tercatat di Dapodik di bawah pembelajaran guru Dapodik itu.
   * Bila pembelajarannya ada dua atau pengampunya ada dua, tidak
   * menebak: tetap tidak terhubung dan alasannya disebut.
   */
  private function adopsiPembelajaran(array $pb, Rombel $rombel, int $sekolahId, Semester $semester, array &$rekap, array &$rinci, int $jmlPbMapelIni = 1): void
  {
    $pbGuid = $this->ambil($pb, ['pembelajaran_id']);
    if (!$pbGuid) {
      return;
    }
    if (Pengampu::where('dapodik_id', $pbGuid)->exists()) {
      $rekap['pengampu_tetap']++;
      return;
    }
    $namaMapel = $this->ambil($pb, ['nama_mata_pelajaran', 'mata_pelajaran_id_str']) ?? '(tanpa nama)';

    // Pembelajaran "Guru Kelas SD/MI/SLB" (kode 400200000) bukan mata
    // pelajaran di MySchool - itu wadah tugas wali kelas di Dapodik.
    // Dilewati secara desain, diringkas satu catatan di akhir.
    if ((string) $this->ambil($pb, ['mata_pelajaran_id']) === '400200000') {
      $rekap['pengampu_dilewati']++;
      return;
    }

    // Kandidat pasangan manual untuk pengampu: pengampu di rombel
    // ini yang belum punya dapodik_id (label: mapel — guru).
    $kandidatPengampu = fn () => Pengampu::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semester->id)
      ->where('rombel_id', $rombel->id)
      ->whereNull('dapodik_id')
      ->with(['ptk', 'mapping.masterMapel'])
      ->get()
      ->map(fn ($p) => [
        'id'    => $p->id,
        'label' => ($p->mapping?->masterMapel?->nama ?? 'Mapel ?')
          . ' — ' . ($p->ptk?->nama_ptk ?? 'Guru ?'),
      ])->all();

    $ptkGuid = $this->ambil($pb, ['ptk_id']);
    $guru = $ptkGuid
      ? Ptk::where('sekolah_id', $sekolahId)->where('dapodik_id', $ptkGuid)->first()
      : null;
    // Guru pembelajaran belum teradopsi tidak lagi langsung
    // menggagalkan adopsi: cadangan beda guru di bawah tetap
    // bisa menghubungkan rombel+mapel yang tepat satu-satunya.

    $kodeDapodik = $this->ambil($pb, ['mata_pelajaran_id']);
    $master = null;
    if ($kodeDapodik !== null && ctype_digit((string) $kodeDapodik)) {
      $master = MapelMaster::where('kode_dapodik', (int) $kodeDapodik)
        ->where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId))
        ->first();
    }
    if (!$master) {
      $namaDicari = $this->ambil($pb, ['nama_mata_pelajaran', 'mata_pelajaran_id_str']);
      if ($namaDicari) {
        // Nama Dapodik memakai bentuk nasional ("...dan Budi Pekerti"),
        // master MySchool sering bentuk pendeknya - bandingkan sesudah
        // akhiran itu dibuang dari kedua sisi.
        $kunciNama = $this->normalNamaMapel($namaDicari);
        $master = MapelMaster::where(fn ($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId))
          ->get()
          ->first(fn ($m) => $this->normalNamaMapel($m->nama) === $kunciNama);
        if ($master && !$master->kode_dapodik) {
          // Token agen TIDAK menulis kode master (bersama maupun
          // lokal): pemetaan adalah keputusan Admin (master
          // bersama) / operator (mapel lokal) lewat halaman
          // pemetaan. Pengampu sekolah ini tetap boleh dihubungkan
          // ke pembelajarannya berdasar nama yang cocok persis.
          $rekap['catatan'][] = 'Mapel ' . $master->nama
            . ' cocok nama dengan Dapodik tetapi belum terpetakan kodenya'
            . ' — petakan lewat Data Master Mapel / Pemetaan Mapel Dapodik.';
        }
      }
    }
    if (!$master) {
      $rekap['pengampu_tak_cocok']++;
      $rekap['catatan'][] = 'Pembelajaran ' . $namaMapel . ' di ' . $rombel->nama_rombel
        . ' dilewati: mapelnya belum terpetakan ke master MySchool (kode Dapodik '
        . ($kodeDapodik ?? '?') . ').';
      $rinci['pengampu'][] = [
        'dapodik_id' => $pbGuid,
        'label'      => $namaMapel . ' @ ' . $rombel->nama_rombel,
        'info'       => 'Mapelnya belum terpetakan ke master MySchool (kode Dapodik '
          . ($kodeDapodik ?? '?') . ') — petakan dulu lewat menu Pemetaan Mapel Dapodik, lalu sinkron ulang. Tidak bisa dipasangkan dari sini.',
        'kandidat'   => [],
      ];
      return;
    }

    $kandidat = $guru
      ? Pengampu::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->where('rombel_id', $rombel->id)
        ->where('ptk_id', $guru->id)
        ->whereHas('mapping', fn ($q) => $q->where('mapel_master_id', $master->id))
        ->get()
      : collect();
    $bedaGuru = false;
    if ($kandidat->count() === 0) {
      // Cadangan beda guru: rombel+mapel tepat satu pembelajaran
      // dan tepat satu pengampu (guru siapa pun) di MySchool.
      $semuaPengampu = Pengampu::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id)
        ->where('rombel_id', $rombel->id)
        ->whereHas('mapping', fn ($q) => $q->where('mapel_master_id', $master->id))
        ->with('ptk')
        ->get();
      if ($jmlPbMapelIni === 1 && $semuaPengampu->count() === 1 && !$semuaPengampu->first()->dapodik_id) {
        $kandidat = $semuaPengampu;
        $bedaGuru = true;
      } else {
        $rekap['pengampu_tak_cocok']++;
        if ($jmlPbMapelIni > 1) {
          $alasan = 'ada ' . $jmlPbMapelIni . ' pembelajaran ' . $namaMapel
            . ' di rombel ini dengan guru berbeda — samakan dulu gurunya di Dapodik atau MySchool, atau pasangkan manual.';
        } elseif ($semuaPengampu->count() > 1) {
          $alasan = 'ada ' . $semuaPengampu->count() . ' pengampu ' . $namaMapel
            . ' di rombel ini di MySchool — pasangkan manual ke pengampu yang benar.';
        } elseif ($semuaPengampu->count() === 1) {
          $alasan = 'pengampunya sudah terikat pembelajaran Dapodik lain.';
        } elseif (!$guru) {
          $alasan = 'gurunya belum teradopsi dari Dapodik dan belum ada pengampu ' . $namaMapel
            . ' di rombel ini di MySchool — buat dulu pengampunya, lalu sinkron ulang.';
        } else {
          $alasan = 'belum ada pengampu ' . $namaMapel
            . ' di rombel ini di MySchool — buat dulu pengampunya, lalu sinkron ulang.';
        }
        $rekap['catatan'][] = 'Pembelajaran ' . $namaMapel . ' di ' . $rombel->nama_rombel
          . ' dilewati: ' . $alasan;
        $rinci['pengampu'][] = [
          'dapodik_id' => $pbGuid,
          'label'      => $namaMapel . ' @ ' . $rombel->nama_rombel,
          'info'       => ucfirst($alasan),
          'kandidat'   => $semuaPengampu->count() > 1 || $jmlPbMapelIni > 1 ? $kandidatPengampu() : [],
        ];
        return;
      }
    }
    if ($kandidat->count() !== 1) {
      $rekap['pengampu_tak_cocok']++;
      $rekap['catatan'][] = 'Pembelajaran ' . $namaMapel . ' di ' . $rombel->nama_rombel
        . ' dilewati: ditemukan ' . $kandidat->count() . ' pengampu yang cocok (perlu tepat 1).';
      $rinci['pengampu'][] = [
        'dapodik_id' => $pbGuid,
        'label'      => $namaMapel . ' @ ' . $rombel->nama_rombel,
        'info'       => 'Ditemukan ' . $kandidat->count() . ' pengampu yang cocok otomatis (perlu tepat 1). '
          . 'Pasangkan manual ke pengampu yang benar.',
        'kandidat'   => $kandidatPengampu(),
      ];
      return;
    }
    $pengampu = $kandidat->first();
    if ($pengampu->dapodik_id) {
      $rekap['pengampu_tak_cocok']++;
      $rekap['catatan'][] = 'Pembelajaran ' . $namaMapel . ' di ' . $rombel->nama_rombel
        . ' dilewati: pengampunya sudah terikat pembelajaran Dapodik lain.';
      $rinci['pengampu'][] = [
        'dapodik_id' => $pbGuid,
        'label'      => $namaMapel . ' @ ' . $rombel->nama_rombel,
        'info'       => 'Pengampu yang cocok sudah terikat pembelajaran Dapodik lain — periksa data pengampu di MySchool. Tidak bisa dipasangkan dari sini.',
        'kandidat'   => [],
      ];
      return;
    }
    $pengampu->update(['dapodik_id' => $pbGuid]);
    $rekap['pengampu_diadopsi']++;
    if ($bedaGuru) {
      $rekap['catatan'][] = 'Pembelajaran ' . $namaMapel . ' di ' . $rombel->nama_rombel
        . ' dihubungkan ke pengampu ' . ($pengampu->ptk?->nama_ptk ?? 'MySchool')
        . ' walaupun guru di Dapodik berbeda ('
        . ($guru?->nama_ptk ?? 'belum teradopsi') . '); nilai tercatat di bawah pembelajaran itu.';
    }
  }

  // ─────────────────────────────────────────────────────────────────
  // PEMETAAN FIELD peserta didik Dapodik -> tabel_siswa
  // ─────────────────────────────────────────────────────────────────
  private function fieldSiswaDariPd(array $pd): array
  {
    $alamat = $this->rantaiAlamatPd($pd);

    return [
      'nama_siswa'     => $this->ambil($pd, ['nama']),
      'nisn'           => $this->ambil($pd, ['nisn']),
      'nik'            => $this->ambil($pd, ['nik']),
      'jenis_kelamin'  => $this->ambil($pd, ['jenis_kelamin']),
      'tempat_lahir'   => $this->ambil($pd, ['tempat_lahir']),
      'tgl_lahir'      => $this->tanggalPd($this->ambil($pd, ['tanggal_lahir'])),
      'agama'          => $this->agamaPd($pd),
      'pendidikan_sebelumnya' => $this->ambil($pd, ['pendidikan_sebelumnya']),
      'alamat'         => $alamat,
      'disabilitas'    => $this->kebutuhanKhususPd($this->ambil($pd, ['kebutuhan_khusus'])),
      'no_hp'          => $this->ambil($pd, ['nomor_hp', 'hp', 'telepon', 'nomor_telepon', 'no_hp']),
      'nama_ayah'      => $this->ambil($pd, ['nama_ayah']),
      'nik_ayah'       => $this->ambil($pd, ['nik_ayah']),
      'tahun_ayah'     => $this->tahunPd($this->ambil($pd, ['tahun_lahir_ayah'])),
      'pekerjaan_ayah' => $this->pekerjaanPd($this->ambil($pd, ['pekerjaan_ayah'])),
      'nama_ibu'       => $this->ambil($pd, ['nama_ibu']),
      'nik_ibu'        => $this->ambil($pd, ['nik_ibu']),
      'tahun_ibu'      => $this->tahunPd($this->ambil($pd, ['tahun_lahir_ibu'])),
      'pekerjaan_ibu'  => $this->pekerjaanPd($this->ambil($pd, ['pekerjaan_ibu'])),
      'nama_wali'      => $this->ambil($pd, ['nama_wali']),
      'nik_wali'       => $this->ambil($pd, ['nik_wali']),
      'tahun_wali'     => $this->tahunPd($this->ambil($pd, ['tahun_lahir_wali'])),
      'pekerjaan_wali' => $this->pekerjaanPd($this->ambil($pd, ['pekerjaan_wali'])),
      'alamat_wali'    => $this->ambil($pd, ['alamat_wali']),
    ];
  }

  /** Nama mapel dinormalkan: huruf kecil, tanpa tanda baca, buang akhiran "dan Budi Pekerti". */
  private function normalNamaMapel(?string $nama): string
  {
    $n = mb_strtolower(trim((string) $nama));
    $n = str_replace([',', '.'], '', $n);
    $n = preg_replace('/\s+/', ' ', $n) ?? $n;

    return trim(preg_replace('/\s+dan budi pekerti$/', '', $n) ?? $n);
  }

  /**
   * Kunci makna nama rombel: tingkat (angka arab/romawi disetarakan) +
   * sisa huruf cabang. Gaya penulisan bebas - "Kelas 1.A", "kelas 1a",
   * "1A", "Kelas I - A", "Kelas 1-A" semua berkunci sama; "Kelas 5"
   * tetap berbeda dari "Kelas 5.B". Nama yang polanya tak terbaca
   * (tanpa angka tingkat) jatuh ke normalisasi ejaan dasar.
   */
  private function kunciRombel(?string $nama): string
  {
    $n = mb_strtolower(trim((string) $nama));
    $n = str_replace(['.', '-', '_', '/'], ' ', $n);
    $tokens = preg_split('/\s+/', $n, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $romawi = [
      'i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6,
      'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10, 'xi' => 11, 'xii' => 12,
    ];
    $tingkat = null;
    $sisa = [];
    foreach ($tokens as $t) {
      if ($t === 'kelas' || $t === 'rombel') {
        continue;
      }
      if ($tingkat === null && ctype_digit($t)) {
        $tingkat = (int) $t;
        continue;
      }
      if ($tingkat === null && isset($romawi[$t])) {
        $tingkat = $romawi[$t];
        continue;
      }
      if ($tingkat === null && preg_match('/^(\d+)([a-z]+)$/', $t, $m)) {
        $tingkat = (int) $m[1];
        $sisa[] = $m[2];
        continue;
      }
      if ($tingkat === null && preg_match('/^(xii|xi|x|ix|viii|vii|vi|iv|v|iii|ii|i)([a-z])$/', $t, $m)) {
        $tingkat = $romawi[$m[1]];
        $sisa[] = $m[2];
        continue;
      }
      $sisa[] = $t;
    }
    if ($tingkat === null) {
      return 'nama:' . (preg_replace('/[\s.\-_\/]+/', '', $n) ?? '');
    }

    return 't' . $tingkat . ':' . implode('', $sisa);
  }

  /**
   * Jabatan PTK dari kiriman sinkron dibatasi daftar sah. Nilai di
   * luar daftar — termasuk 'Admin' — menjadi 'Guru', agar token
   * agen sekolah tidak bisa menaikkan jabatan siapa pun menjadi
   * Admin. Akun login tidak dibuat sinkron; peran baru berlaku
   * sesudah Generate Akun yang dijaga kewenangannya.
   */
  private function jabatanDariDapodik($jabatan): string
  {
    $jabatan = trim((string) ($jabatan ?? ''));

    return in_array($jabatan, Ptk::JABATAN_SAH, true) ? $jabatan : 'Guru';
  }

  private function ambil(array $row, array $kunciList): ?string
  {
    foreach ($kunciList as $kunci) {
      if (isset($row[$kunci]) && $row[$kunci] !== '' && $row[$kunci] !== null) {
        $teks = trim((string) $row[$kunci]);
        if ($teks !== '' && !in_array(strtoupper($teks), ['#N/A', 'N/A', '?', '-'], true)) {
          return $teks;
        }
      }
    }
    return null;
  }

  private function tanggalPd(?string $teks): ?string
  {
    if (!$teks) {
      return null;
    }
    $teks = substr($teks, 0, 10);
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
      $d = \DateTime::createFromFormat($format, $teks);
      if ($d && $d->format($format) === $teks) {
        return $d->format('Y-m-d');
      }
    }
    return null;
  }

  private function tahunPd(?string $teks): ?int
  {
    if ($teks && preg_match('/(19|20)\d{2}/', $teks, $m)) {
      return (int) $m[0];
    }
    return null;
  }

  /** Agama: terima nama ("Islam") atau id referensi Dapodik (1..6). */
  private function agamaPd(array $pd): ?string
  {
    $nama = $this->ambil($pd, ['agama']);
    if ($nama && !is_numeric($nama)) {
      $peta = ['katholik' => 'Katolik', 'protestan' => 'Kristen', 'budha' => 'Buddha', 'konghucu' => 'Khonghucu'];
      return $peta[strtolower($nama)] ?? ucfirst(strtolower($nama));
    }
    $id = $this->ambil($pd, ['agama_id']);
    $dariId = [1 => 'Islam', 2 => 'Kristen', 3 => 'Katolik', 4 => 'Hindu', 5 => 'Buddha', 6 => 'Khonghucu'];
    if ($id && isset($dariId[(int) $id])) {
      return $dariId[(int) $id];
    }
    return $nama; // angka tak dikenal: biarkan apa adanya / null
  }

  /** Pekerjaan: hanya teks; id referensi angka dilewati (bukan nama). */
  private function pekerjaanPd(?string $teks): ?string
  {
    if ($teks === null || is_numeric($teks)) {
      return null;
    }
    return $teks;
  }

  private function kebutuhanKhususPd(?string $teks): ?string
  {
    if ($teks === null || is_numeric($teks)) {
      return null;
    }
    if (preg_match('/^[A-Z]\s*-\s*(.+)$/', $teks, $m)) {
      return trim($m[1]);
    }
    return $teks;
  }

  /** Rantai alamat dari potongan alamat Dapodik. */
  private function rantaiAlamatPd(array $pd): ?string
  {
    $bagian = [];
    $jalan = $this->ambil($pd, ['alamat_jalan', 'alamat']);
    if ($jalan) {
      $bagian[] = $jalan;
    }
    $rt = $this->ambil($pd, ['rt']);
    $rw = $this->ambil($pd, ['rw']);
    $rtRw = collect([$rt ? 'RT ' . $rt : null, $rw ? 'RW ' . $rw : null])->filter()->implode(' ');
    if ($rtRw !== '') {
      $bagian[] = $rtRw;
    }
    $dusun = $this->ambil($pd, ['nama_dusun', 'dusun']);
    if ($dusun) {
      $bagian[] = 'Dusun ' . $dusun;
    }
    $desa = $this->ambil($pd, ['desa_kelurahan', 'kelurahan']);
    if ($desa) {
      $bagian[] = $desa;
    }
    return empty($bagian) ? null : implode(', ', $bagian);
  }

  /**
   * Urai kode semester Dapodik "20252" -> semester MySchool:
   * 4 digit pertama = tahun awal tahun pelajaran, digit terakhir
   * 1 = Ganjil, 2 = Genap.
   */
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
}
