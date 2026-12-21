<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\KonteksSekolah;
use App\Models\Kurikulum;
use App\Models\MapelMaster;
use App\Models\Pengampu;
use App\Models\Ptk;
use App\Models\RaporEkskul;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporKokurikulerNarasi;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporNilaiEkskul;
use App\Models\RaporP5Nilai;
use App\Models\RaporP5Peserta;
use App\Models\RaporP5Projek;
use App\Models\RaporPelengkap;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Support\EraporDump;
use App\Support\KonteksSekolah as Konteks;
use App\Support\EraporRsp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FASE 1E — Migrasi data eRapor lama.
 *
 * Mengimpor hasil rapor dari dump SQL aplikasi eRapor lama:
 * nilai akhir + deskripsi, kehadiran, catatan wali kelas,
 * kenaikan, narasi kokurikuler, dan nilai ekstrakurikuler.
 * Alur: unggah dump → pratinjau (termasuk pemetaan mapel) →
 * terapkan. Nilai yang sudah ada di MySchool TIDAK ditimpa;
 * isian pelengkap hanya mengisi kolom yang masih kosong.
 *
 * Jembatan pencocokan: siswa lewat dapodik_id (cadangan NISN),
 * mapel lewat kode_dapodik / pemetaan manual, semester lewat
 * tahun pelajaran + ganjil/genap, anggota lewat siswa+semester.
 *
 * FASE 1G — sumber kedua: berkas backup aplikasi eRapor SP
 * (.rsp, dibaca EraporRsp menjadi bentuk tabel yang sama).
 * Tahun-tahun lama di sumber SP bisa belum punya fondasi di
 * MySchool (semester/rombel/anggota), jadi jalur ini didahului
 * siapkanFondasi() yang membuat yang kurang dari data backup
 * itu sendiri (di pratinjau: di dalam transaksi yang dibatalkan).
 */
class RaporMigrasiController extends Controller
{
  use KonteksSekolah;

  private const PREDIKAT_EKSKUL = ['4' => 'SB', '3' => 'B', '2' => 'C', '1' => 'K'];

  /** Kode tingkat capaian P5 → angka 1–4 (ref_penilaian eRapor). */
  private const TINGKAT_P5 = ['MB' => 1, 'SB' => 2, 'BSH' => 3, 'SAB' => 4];

  public function index()
  {
    $adaSesi = session('migrasi_erapor_token') && $this->muatKerja((string) session('migrasi_erapor_token')) !== null;

    // Sekolah tujuan migrasi selalu konteks pengguna:
    // operator sekolahnya sendiri, Admin memilih di sini
    // (?sekolah_id= tersimpan di sesi admin_sekolah_id).
    $sekolahTujuan = $this->sekolahKonteksAktif();
    $daftarSekolah = $this->daftarSekolahKonteks();

    return view('content.rapor.migrasi', compact('adaSesi', 'sekolahTujuan', 'daftarSekolah'));
  }

  /**
   * Sekolah tujuan migrasi yang wajib ada. Mengembalikan
   * null + pesan bila Admin belum memilih; operator tanpa
   * PTK ditolak 403 oleh penjaga konteks.
   */
  private function sekolahTujuanId(): ?int
  {
    return $this->konteksSekolahAktifId();
  }

  /** Unggah dump .sql (eRapor AIO) atau backup .rsp (eRapor SP),
   * urai, simpan sebagai berkas kerja, lanjut pratinjau. */
  public function unggah(Request $request)
  {
    if ($this->sekolahTujuanId() === null) {
      return back()->with('error', 'Pilih sekolah tujuan migrasi terlebih dahulu.');
    }

    $request->validate([
      'berkas' => ['required', 'file', 'max:30720'],
    ], [
      'berkas.max' => 'Ukuran berkas melebihi 30 MB.',
    ]);
    $berkas = $request->file('berkas');
    $ext = strtolower($berkas->getClientOriginalExtension());
    if (!in_array($ext, ['sql', 'rsp'], true)) {
      return back()->with('error', 'Berkas harus berupa dump SQL eRapor (.sql) atau backup eRapor SP (.rsp).');
    }
    $sumber = $ext === 'rsp' ? 'rsp' : 'sql';

    $token = Str::random(24);
    $dir = $this->direktoriKerja();
    if (!is_dir($dir)) {
      mkdir($dir, 0775, true);
    }
    $pathBerkas = $dir . '/' . $token . '.' . $ext;
    $berkas->move($dir, $token . '.' . $ext);

    $hasil = $sumber === 'rsp' ? EraporRsp::baca($pathBerkas) : EraporDump::baca($pathBerkas);
    $kerja = $this->bangunKerja($hasil['tabel']);
    $kerja['sumber'] = $sumber;
    if ($kerja['nilai'] === [] && $kerja['hadir'] === [] && $kerja['catatan'] === [] && $kerja['p5_nilai'] === []) {
      @unlink($pathBerkas);
      return back()->with('error', 'Tidak ditemukan data rapor pada berkas ini. Pastikan berkas adalah dump database eRapor (phpMyAdmin) atau backup eRapor SP yang memuat tabel nilai akhir.');
    }
    file_put_contents($dir . '/' . $token . '.json', json_encode($kerja));
    session(['migrasi_erapor_token' => $token]);

    return redirect()->route('rapor.migrasi.pratinjau')
      ->with('success', 'Berkas terbaca: ' . number_format(count($kerja['nilai'])) . ' baris nilai akhir dari '
        . count(array_unique(array_column($kerja['nilai'], 'sem'))) . ' semester.');
  }

  /** Pratinjau hasil pencocokan + formulir pemetaan mapel. */
  public function pratinjau()
  {
    $token = (string) session('migrasi_erapor_token');
    $kerja = $token ? $this->muatKerja($token) : null;
    if ($kerja === null) {
      return redirect()->route('rapor.migrasi')->with('error', 'Tidak ada dump yang menunggu. Unggah dulu berkasnya.');
    }
    if ($this->sekolahTujuanId() === null) {
      return redirect()->route('rapor.migrasi')->with('error', 'Pilih sekolah tujuan migrasi terlebih dahulu.');
    }
    $saran = $this->saranMapel($kerja);
    $petaSaran = [];
    foreach ($saran as $kode => $s) {
      $petaSaran[(string) $kode] = (int) $s['master_id'];
    }
    // Sumber SP: angka pratinjau harus mencerminkan keadaan
    // SESUDAH fondasi disiapkan, jadi fondasi dibuat di dalam
    // transaksi yang kemudian DIBATALKAN — tidak ada yang
    // tersimpan dari pratinjau.
    $fondasiStat = null;
    if (($kerja['sumber'] ?? 'sql') === 'rsp' && !empty($kerja['fondasi']['anggota'] ?? [])) {
      DB::beginTransaction();
      try {
        $fondasiStat = $this->siapkanFondasi($kerja);
        $res = $this->resolusi($kerja, $petaSaran);
      } finally {
        DB::rollBack();
      }
    } else {
      $res = $this->resolusi($kerja, $petaSaran);
    }
    $masters = MapelMaster::orderBy('nama')->get();

    return view('content.rapor.migrasi-pratinjau', [
      'labelJenis' => [
        'nilai' => 'Nilai akhir + deskripsi', 'hadir' => 'Kehadiran', 'catatan' => 'Catatan wali kelas',
        'kenaikan' => 'Kenaikan kelas', 'koku' => 'Narasi kokurikuler', 'ekskul' => 'Ekstrakurikuler',
        'p5' => 'Nilai & catatan P5 (ditempel ke semester Genap)',
      ],
      'statistik' => $res['statistik'],
      'semester' => $res['semester'],
      'saran' => $saran,
      'masters' => $masters,
      'siswaTakDikenal' => $res['siswa_tak_dikenal'],
      'siswaTakDikenalTotal' => $res['siswa_tak_dikenal_total'],
      'siswaLuarSekolah' => $res['siswa_luar_sekolah'],
      'siswaLuarSekolahTotal' => $res['siswa_luar_sekolah_total'],
      'sekolahTujuan' => $this->sekolahKonteksAktif(),
      'mapelRef' => $kerja['mapel_ref'],
      'fondasi' => $fondasiStat,
    ]);
  }

  /** Terapkan migrasi sesuai pemetaan mapel yang dipilih. */
  public function terapkan(Request $request)
  {
    $token = (string) session('migrasi_erapor_token');
    $kerja = $token ? $this->muatKerja($token) : null;
    if ($kerja === null) {
      return redirect()->route('rapor.migrasi')->with('error', 'Sesi migrasi sudah berakhir. Unggah ulang berkasnya.');
    }
    if ($this->sekolahTujuanId() === null) {
      return redirect()->route('rapor.migrasi')->with('error', 'Pilih sekolah tujuan migrasi terlebih dahulu.');
    }
    $petaMapel = [];
    foreach ((array) $request->input('mapel', []) as $kode => $masterId) {
      $petaMapel[(string) $kode] = (int) $masterId;
    }
    $hasil = [
      'nilai_dibuat' => 0, 'nilai_diperbarui' => 0, 'nilai_sudah_ada' => 0,
      'hadir' => 0, 'catatan' => 0, 'kenaikan' => 0, 'koku' => 0, 'ekskul' => 0,
      'p5_peserta' => 0, 'p5_nilai' => 0,
      'dilewati_finalisasi' => 0,
      'kode_terisi' => [],
      'fondasi' => null,
    ];
    // Sumber SP: siapkan fondasi (semester/rombel/anggota) lebih
    // dulu dalam transaksinya sendiri — resolusi di bawah membaca
    // anggota dari basis data, jadi fondasi harus sudah tersimpan.
    // Idempoten: aman bila Terapkan diulang.
    if (($kerja['sumber'] ?? 'sql') === 'rsp' && !empty($kerja['fondasi']['anggota'] ?? [])) {
      $hasil['fondasi'] = DB::transaction(fn () => $this->siapkanFondasi($kerja));
    }
    $res = $this->resolusi($kerja, $petaMapel);

    foreach ($res['semester'] as $kodeSem => $infoSem) {
      // Kunci array PHP untuk string numerik berubah menjadi int —
      // samakan tipe dengan kolom 'sem' baris resolusi (string).
      $kodeSem = (string) $kodeSem;
      $semester = $infoSem['model'];
      if ($semester === null) {
        continue;
      }
      DB::transaction(function () use ($res, $kodeSem, $semester, &$hasil) {
        // Segel finalisasi (audit menyeluruh 2026-12-03): rombel
        // yang sudah difinalisasi untuk semester sasaran TIDAK
        // disentuh sama sekali oleh migrasi — lewati semua isian
        // untuk anggotanya dan hitung sebagai dilewati.
        $rombelFinalisasi = RaporFinalisasiRombel::where('semester_id', $semester->id)
          ->whereIn('rombel_id', Rombel::withoutGlobalScopes()
            ->where('sekolah_id', $this->sekolahTujuanId())->pluck('id')->all())
          ->pluck('rombel_id')->flip()->all();
        foreach ($res['nilai'] as $n) {
          if ($n['sem'] !== $kodeSem || $n['aksi'] === 'lewati' || $n['aksi'] === 'sudah_ada') {
            if ($n['sem'] === $kodeSem && $n['aksi'] === 'sudah_ada') {
              $hasil['nilai_sudah_ada']++;
            }
            continue;
          }
          $anggota = $n['anggota'];
          if (isset($rombelFinalisasi[$anggota->rombel_id])) {
            $hasil['dilewati_finalisasi']++;
            continue;
          }
          if ($n['aksi'] === 'perbarui') {
            $n['baris']->update([
              'nilai_akhir' => $n['nilai'],
              'deskripsi' => $n['deskripsi'],
              'deskripsi_manual' => true,
              'status' => 'final',
              'pengampu_id' => $n['baris']->pengampu_id ?? $n['pengampu'],
            ]);
            $hasil['nilai_diperbarui']++;
          } else {
            RaporNilaiAkhir::create([
              'sekolah_id' => $anggota->sekolah_id,
              'semester_id' => $semester->id,
              'anggota_rombel_id' => $anggota->id,
              'siswa_id' => $anggota->siswa_id,
              'mapel_master_id' => $n['master'],
              'pengampu_id' => $n['pengampu'],
              'nilai_akhir' => $n['nilai'],
              'deskripsi' => $n['deskripsi'],
              'deskripsi_manual' => true,
              'status' => 'final',
            ]);
            $hasil['nilai_dibuat']++;
          }
        }

        foreach ($res['pelengkap'] as $p) {
          if ($p['sem'] !== $kodeSem) {
            continue;
          }
          $anggota = $p['anggota'];
          if (isset($rombelFinalisasi[$anggota->rombel_id])) {
            $hasil['dilewati_finalisasi']++;
            continue;
          }
          $baris = RaporPelengkap::firstOrNew([
            'anggota_rombel_id' => $anggota->id,
            'semester_id' => $semester->id,
          ]);
          if (!$baris->exists) {
            $baris->sekolah_id = $anggota->sekolah_id;
            $baris->siswa_id = $anggota->siswa_id;
          }
          $berubah = false;
          if ($p['hadir'] !== null) {
            $terisi = false;
            foreach (['hadir_sakit' => 's', 'hadir_izin' => 'i', 'hadir_alpa' => 'a'] as $kolom => $kunci) {
              if ($baris->{$kolom} === null && $p['hadir'][$kunci] !== null) {
                $baris->{$kolom} = $p['hadir'][$kunci];
                $terisi = true;
              }
            }
            if ($terisi) {
              $hasil['hadir']++;
              $berubah = true;
            }
          }
          if ($p['catatan'] !== null && trim((string) $baris->catatan_wali) === '') {
            $baris->catatan_wali = $p['catatan'];
            $hasil['catatan']++;
            $berubah = true;
          }
          if ($p['kenaikan'] !== null && $baris->kenaikan_status === null) {
            $baris->kenaikan_status = $p['kenaikan'];
            $hasil['kenaikan']++;
            $berubah = true;
          }
          if ($berubah) {
            $baris->save();
          }
        }

        foreach ($res['koku'] as $k) {
          if ($k['sem'] !== $kodeSem) {
            continue;
          }
          $anggota = $k['anggota'];
          if (isset($rombelFinalisasi[$anggota->rombel_id])) {
            $hasil['dilewati_finalisasi']++;
            continue;
          }
          $baris = RaporKokurikulerNarasi::firstOrNew([
            'anggota_rombel_id' => $anggota->id,
            'semester_id' => $semester->id,
          ]);
          if (!$baris->exists) {
            $baris->sekolah_id = $anggota->sekolah_id;
            $baris->siswa_id = $anggota->siswa_id;
          }
          if (trim((string) $baris->narasi) === '') {
            $baris->narasi = $k['teks'];
            $baris->save();
            $hasil['koku']++;
          }
        }

        $masterEkskul = [];
        foreach ($res['ekskul'] as $e) {
          if ($e['sem'] !== $kodeSem) {
            continue;
          }
          $anggota = $e['anggota'];
          if (isset($rombelFinalisasi[$anggota->rombel_id])) {
            $hasil['dilewati_finalisasi']++;
            continue;
          }
          $kunciNama = $anggota->sekolah_id . '|' . $e['nama'];
          if (!isset($masterEkskul[$kunciNama])) {
            $masterEkskul[$kunciNama] = RaporEkskul::firstOrCreate(
              ['sekolah_id' => $anggota->sekolah_id, 'nama' => $e['nama']],
              ['aktif' => true]
            );
          }
          $ekskul = $masterEkskul[$kunciNama];
          $baris = RaporNilaiEkskul::firstOrNew([
            'anggota_rombel_id' => $anggota->id,
            'ekskul_id' => $ekskul->id,
            'semester_id' => $semester->id,
          ]);
          if (!$baris->exists) {
            $baris->sekolah_id = $anggota->sekolah_id;
            $baris->siswa_id = $anggota->siswa_id;
            $baris->kelas_ekskul_id = null;
          }
          $berubah = false;
          if ($baris->predikat === null && $e['predikat'] !== null) {
            $baris->predikat = $e['predikat'];
            $berubah = true;
          }
          if (trim((string) $baris->keterangan) === '' && $e['teks'] !== null) {
            $baris->keterangan = $e['teks'];
            $berubah = true;
          }
          if ($berubah || !$baris->exists) {
            $baris->save();
            $hasil['ekskul']++;
          }
        }

        foreach ($res['p5'] as $g) {
          if ($g['sem'] !== $kodeSem || $g['aksi'] === 'sudah_ada') {
            continue;
          }
          $anggota = $g['anggota'];
          if (isset($rombelFinalisasi[$anggota->rombel_id])) {
            $hasil['dilewati_finalisasi']++;
            continue;
          }
          $projek = RaporP5Projek::firstOrCreate(
            [
              'sekolah_id' => $anggota->sekolah_id, 'semester_id' => $semester->id,
              'nama' => $g['projek'], 'fase' => $g['fase'],
            ],
            ['deskripsi' => $g['projek_desk'] === '' ? null : $g['projek_desk']]
          );
          $peserta = RaporP5Peserta::create([
            'sekolah_id' => $anggota->sekolah_id,
            'semester_id' => $semester->id,
            'anggota_rombel_id' => $anggota->id,
            'siswa_id' => $anggota->siswa_id,
            'projek_id' => $projek->id,
            'catatan' => $g['catatan'],
          ]);
          $urut = 0;
          foreach ($g['baris'] as $b) {
            RaporP5Nilai::create([
              'peserta_id' => $peserta->id,
              'dimensi' => $b['dimensi'],
              'elemen' => $b['elemen'],
              'subelemen' => $b['subelemen'],
              'capaian' => $b['capaian'],
              'tingkat' => $b['tingkat'],
              'urutan' => ++$urut,
            ]);
          }
          $hasil['p5_peserta']++;
          $hasil['p5_nilai'] += count($g['baris']);
        }
      });
    }

    // Isi kode_dapodik master yang masih kosong bila pemetaannya
    // tunggal (satu kode → satu master, master tidak dipakai kode lain).
    // Kunci pemetaan 2026-12-21: master bersama hanya boleh diisi
    // Admin; Operator hanya master lokal sekolahnya sendiri.
    $bolehIsiKode = fn ($master) => Auth::user()->hasRole('Admin')
      || ($master->sekolah_id !== null
        && (int) $master->sekolah_id === (int) ($this->sekolahTujuanId() ?? 0));
    $targetPerMaster = [];
    foreach ($petaMapel as $kode => $masterId) {
      if ($masterId > 0) {
        $targetPerMaster[$masterId][] = (string) $kode;
      }
    }
    foreach ($targetPerMaster as $masterId => $kodes) {
      if (count($kodes) !== 1) {
        continue;
      }
      $master = MapelMaster::find($masterId);
      if ($master && $bolehIsiKode($master)
        && ($master->kode_dapodik === null || $master->kode_dapodik === '')) {
        $master->update(['kode_dapodik' => (int) $kodes[0]]);
        $hasil['kode_terisi'][] = $master->nama . ' ← ' . $kodes[0];
      }
    }

    // Cek jangkar khas dump AIO (Fase 1E) — tidak berlaku untuk SP.
    $hasil['jangkar'] = ($kerja['sumber'] ?? 'sql') === 'sql' ? $this->cekJangkar($petaMapel) : null;
    $this->hapusKerja($token);
    session()->forget('migrasi_erapor_token');

    return redirect()->route('rapor.migrasi')->with('hasil_migrasi', $hasil);
  }

  /** Batalkan sesi migrasi dan hapus berkas kerjanya. */
  public function batal()
  {
    $token = (string) session('migrasi_erapor_token');
    if ($token) {
      $this->hapusKerja($token);
      session()->forget('migrasi_erapor_token');
    }

    return redirect()->route('rapor.migrasi')->with('success', 'Sesi migrasi dibatalkan; berkas dump sudah dihapus.');
  }

  // ─────────────────────────────────────────────────────────────
  // Berkas kerja
  // ─────────────────────────────────────────────────────────────

  private function direktoriKerja(): string
  {
    return storage_path('app/migrasi-erapor');
  }

  private function muatKerja(string $token): ?array
  {
    if (!preg_match('/^[A-Za-z0-9]+$/', $token)) {
      return null;
    }
    $path = $this->direktoriKerja() . '/' . $token . '.json';
    if (!is_file($path)) {
      return null;
    }
    $data = json_decode((string) file_get_contents($path), true);

    return is_array($data) ? $data : null;
  }

  private function hapusKerja(string $token): void
  {
    if (!preg_match('/^[A-Za-z0-9]+$/', $token)) {
      return;
    }
    @unlink($this->direktoriKerja() . '/' . $token . '.sql');
    @unlink($this->direktoriKerja() . '/' . $token . '.rsp');
    @unlink($this->direktoriKerja() . '/' . $token . '.json');
  }

  /** Ubah hasil urai dump menjadi struktur kerja yang ringkas. */
  private function bangunKerja(array $tabel): array
  {
    // Rapikan kolom kunci dari sisa spasi pengurai.
    foreach ($tabel as $nama => $barisList) {
      foreach ($barisList as $i => $r) {
        foreach (['peserta_didik_id', 'anggota_rombel_id', 'rombongan_belajar_id', 'ptk_id', 'semester_id', 'mata_pelajaran_id', 'nisn', 'id_kelas_ekskul', 'id_ekskul_baru', 'id_ekskul', 'id_project', 'id_profil_projek', 'id_subelemen', 'id_capaian', 'id_elemen', 'id_dimensi'] as $k) {
          if (isset($r[$k]) && is_string($r[$k])) {
            $tabel[$nama][$i][$k] = trim($r[$k]);
          }
        }
      }
    }
    $kerja = [
      'siswa_ref' => [], 'mapel_ref' => [], 'ekskul_ref' => [], 'ekskul_kelas' => [],
      'nilai' => [], 'deskripsi' => [], 'hadir' => [], 'catatan' => [],
      'kenaikan' => [], 'koku' => [], 'ekskul' => [],
      'p5_nilai' => [], 'p5_catatan' => [],
      'fondasi' => ['kelas' => [], 'anggota' => []],
    ];
    foreach ($tabel['tabel_siswa'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) !== null) {
        $kerja['siswa_ref'][$r['peserta_didik_id']] = ['nisn' => $r['nisn'] ?? null, 'nama' => $r['nm_siswa'] ?? null];
      }
    }
    foreach ($tabel['ref_mapeldapo'] ?? [] as $r) {
      if (($r['mata_pelajaran_id'] ?? null) !== null) {
        $kerja['mapel_ref'][(string) $r['mata_pelajaran_id']] = $r['nm_mapel'] ?? null;
      }
    }
    foreach ($tabel['refekstra_kurikuler'] ?? [] as $r) {
      if (($r['id_ekskul'] ?? null) !== null) {
        $kerja['ekskul_ref'][(string) $r['id_ekskul']] = $r['nm_ekskul'] ?? null;
      }
    }
    foreach ($tabel['tabel_kelas_ekskul'] ?? [] as $r) {
      if (($r['id_kelas_ekskul'] ?? null) !== null) {
        $kerja['ekskul_kelas'][$r['id_kelas_ekskul']] = $r['nm_ekskul'] ?? null;
      }
    }
    foreach ($tabel['tabel_nilaiakhir'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null || ($r['nilai_peng'] ?? null) === null) {
        continue;
      }
      $kerja['nilai'][] = [
        'pd' => $r['peserta_didik_id'], 'angg' => $r['anggota_rombel_id'] ?? null,
        'mapel' => (string) ($r['mata_pelajaran_id'] ?? ''), 'sem' => (string) $r['semester_id'],
        'nilai' => (float) $r['nilai_peng'],
      ];
    }
    foreach ($tabel['tabel_deskripsi'] ?? [] as $r) {
      $teks = trim((string) ($r['deskripsi_peng_m'] ?? ''));
      if ($teks === '' || ($r['peserta_didik_id'] ?? null) === null) {
        continue;
      }
      $kunci = $r['peserta_didik_id'] . '|' . (string) ($r['mata_pelajaran_id'] ?? '') . '|' . (string) ($r['semester_id'] ?? '');
      $kerja['deskripsi'][$kunci][] = ['angg' => $r['anggota_rombel_id'] ?? null, 'teks' => $teks];
    }
    foreach ($tabel['tabel_kehadiran'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['hadir'][] = [
        'pd' => $r['peserta_didik_id'], 'angg' => $r['anggota_rombel_id'] ?? null, 'sem' => (string) $r['semester_id'],
        's' => $r['sakit'] !== null ? (int) $r['sakit'] : null,
        'i' => $r['izin'] !== null ? (int) $r['izin'] : null,
        'a' => $r['tanpa_keterangan'] !== null ? (int) $r['tanpa_keterangan'] : null,
      ];
    }
    foreach ($tabel['tabel_cat_wali'] ?? [] as $r) {
      $teks = trim((string) ($r['deskripsi'] ?? ''));
      if ($teks === '' || ($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['catatan'][] = ['pd' => $r['peserta_didik_id'], 'sem' => (string) $r['semester_id'], 'teks' => $teks];
    }
    foreach ($tabel['tabel_kenaikan'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['kenaikan'][] = [
        'pd' => $r['peserta_didik_id'], 'angg' => $r['anggota_rombel_id'] ?? null, 'sem' => (string) $r['semester_id'],
        'naik' => (int) ($r['kenaikan'] ?? 0), 'tingkat' => (int) ($r['tingkat'] ?? 0),
      ];
    }
    foreach ($tabel['projec_tabel_deskripsikurikuler'] ?? [] as $r) {
      $teks = trim((string) ($r['deskripsi'] ?? ''));
      if ($teks === '' || ($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['koku'][] = ['pd' => $r['peserta_didik_id'], 'sem' => (string) $r['semester_id'], 'teks' => $teks];
    }
    foreach ($tabel['tabel_nilai_ekstra'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $teks = trim((string) ($r['deskripsi'] ?? ''));
      $kerja['ekskul'][] = [
        'pd' => $r['peserta_didik_id'], 'angg' => $r['anggota_rombel_id'] ?? null, 'sem' => (string) $r['semester_id'],
        'pred' => self::PREDIKAT_EKSKUL[(string) ($r['nilai_ekstra'] ?? '')] ?? null,
        'teks' => $teks === '' ? null : $teks,
        'kelas' => $r['id_kelas_ekskul'] ?? null, 'ref' => isset($r['id_ekskul_baru']) ? (string) $r['id_ekskul_baru'] : null,
      ];
    }

    // ── P5: rangkai rantai projek → capaian → subelemen → elemen
    // → dimensi menjadi baris nilai siap impor. Data P5 eRapor
    // hanya bertanda tahun ajaran; lembarnya dibagikan bersama
    // rapor akhir tahun, jadi ditempel ke semester Genap.
    $p5Projek = [];
    foreach ($tabel['projec_profil_project'] ?? [] as $r) {
      if (($r['id_project'] ?? null) !== null) {
        $p5Projek[$r['id_project']] = [
          'nama' => trim((string) ($r['nama_project'] ?? '')),
          'deskripsi' => trim((string) ($r['deskripsi_project'] ?? '')),
          'fase' => trim((string) ($r['fase'] ?? '')),
        ];
      }
    }
    $p5Dimensi = [];
    foreach ($tabel['projec_profil_dimensi'] ?? [] as $r) {
      if (($r['id_dimensi'] ?? null) !== null) {
        $p5Dimensi[$r['id_dimensi']] = ['nama' => trim((string) ($r['nama_dimensi'] ?? '')), 'urut' => (int) ($r['urut'] ?? 99)];
      }
    }
    $p5Elemen = [];
    foreach ($tabel['projec_profil_elemen'] ?? [] as $r) {
      if (($r['id_elemen'] ?? null) !== null) {
        $p5Elemen[$r['id_elemen']] = ['nama' => trim((string) ($r['nama_elemen'] ?? '')), 'dim' => $r['id_dimensi'] ?? null];
      }
    }
    $p5Sub = [];
    foreach ($tabel['projec_profil_subelemen'] ?? [] as $r) {
      if (($r['id_subelemen'] ?? null) !== null) {
        $p5Sub[$r['id_subelemen']] = ['nama' => trim((string) ($r['nama_subelemen'] ?? '')), 'ele' => $r['id_elemen'] ?? null];
      }
    }
    $p5Capaian = [];
    foreach ($tabel['projec_profil_capaian'] ?? [] as $r) {
      if (($r['id_capaian'] ?? null) !== null) {
        $p5Capaian[$r['id_capaian']] = trim((string) ($r['nama_capaian'] ?? ''));
      }
    }
    $p5CapProf = [];
    foreach ($tabel['projec_project_capaianprofil'] ?? [] as $r) {
      if (($r['id_profil_projek'] ?? null) !== null) {
        $p5CapProf[$r['id_profil_projek']] = ['projek' => $r['id_project'] ?? null, 'sub' => $r['id_subelemen'] ?? null, 'cap' => $r['id_capaian'] ?? null];
      }
    }
    foreach ($tabel['projec_nilai_catatanprojek'] ?? [] as $r) {
      $teks = trim((string) ($r['deskripsi'] ?? ''));
      $projek = $p5Projek[$r['id_project'] ?? ''] ?? null;
      if ($teks === '' || $projek === null || ($r['peserta_didik_id'] ?? null) === null) {
        continue;
      }
      $kerja['p5_catatan'][$r['peserta_didik_id'] . '|' . $projek['nama']] = $teks;
    }
    foreach ($tabel['projec_nilai_profil_projek'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null) {
        continue;
      }
      $cp = $p5CapProf[$r['id_profil_projek'] ?? ''] ?? null;
      $projek = $cp !== null ? ($p5Projek[$cp['projek'] ?? ''] ?? null) : null;
      $sub = $cp !== null ? ($p5Sub[$cp['sub'] ?? ''] ?? null) : null;
      $ele = $sub !== null ? ($p5Elemen[$sub['ele'] ?? ''] ?? null) : null;
      $dim = $ele !== null ? ($p5Dimensi[$ele['dim'] ?? ''] ?? null) : null;
      $capaian = $cp !== null ? ($p5Capaian[$cp['cap'] ?? ''] ?? null) : null;
      if ($projek === null || $sub === null || $dim === null || $capaian === null || $capaian === '') {
        continue;
      }
      $tingkat = is_numeric($r['nilai_angka'] ?? null)
        ? (int) $r['nilai_angka']
        : (self::TINGKAT_P5[strtoupper(trim((string) ($r['nilai'] ?? '')))] ?? null);
      $th = substr(preg_replace('/[^0-9]/', '', (string) ($r['th_ajaran'] ?? '')), 0, 4);
      if ($tingkat === null || $th === '') {
        continue;
      }
      $kerja['p5_nilai'][] = [
        'pd' => $r['peserta_didik_id'], 'sem' => $th . '2',
        'projek' => $projek['nama'], 'projek_desk' => $projek['deskripsi'], 'fase' => $projek['fase'],
        'dimensi' => $dim['nama'], 'elemen' => $ele['nama'] ?? null, 'subelemen' => $sub['nama'],
        'capaian' => $capaian, 'tingkat' => $tingkat, 'urut_dim' => $dim['urut'],
      ];
    }

    // ── Fondasi (khusus sumber SP; dump SQL tidak membacanya) ──
    // Bahan membuat semester/rombel/anggota yang belum ada di
    // MySchool untuk tahun-tahun lama: daftar kelas + anggota
    // kelas dari backup itu sendiri.
    foreach ($tabel['tabel_kelas'] ?? [] as $r) {
      $guid = $r['rombongan_belajar_id'] ?? null;
      if ($guid === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['fondasi']['kelas'][$guid] = [
        'sem' => (string) $r['semester_id'],
        'nama' => trim((string) ($r['nm_kelas'] ?? '')),
        'tingkat' => (int) ($r['tingkat_pendidikan_id'] ?? 0),
        'jenis' => (string) ($r['jenis_rombel'] ?? ''),
        'ptk' => $r['ptk_id'] ?? null,
      ];
    }
    foreach ($tabel['tabel_anggotakelas'] ?? [] as $r) {
      if (($r['peserta_didik_id'] ?? null) === null || ($r['rombongan_belajar_id'] ?? null) === null || ($r['semester_id'] ?? null) === null) {
        continue;
      }
      $kerja['fondasi']['anggota'][] = [
        'sem' => (string) $r['semester_id'],
        'pd' => $r['peserta_didik_id'],
        'rombel' => $r['rombongan_belajar_id'],
        'angg' => $r['anggota_rombel_id'] ?? null,
      ];
    }

    return $kerja;
  }

  // ─────────────────────────────────────────────────────────────
  // Fondasi semester/rombel/anggota (khusus sumber SP)
  // ─────────────────────────────────────────────────────────────

  /**
   * Pastikan semester, rombel reguler, dan anggota rombel untuk
   * tahun-tahun di backup SP ada di MySchool; buat/adopsi yang
   * kurang dari data backup itu sendiri. Idempoten. Mengembalikan
   * hitungan yang dibuat/diadopsi. Di pratinjau fungsi ini
   * dijalankan di dalam transaksi yang dibatalkan, jadi angka
   * yang sama berarti "akan dibuat/diadopsi saat Terapkan".
   */
  private function siapkanFondasi(array $kerja): array
  {
    $stat = [
      'semester_dibuat' => 0, 'rombel_dibuat' => 0, 'rombel_diadopsi' => 0,
      'anggota_dibuat' => 0, 'anggota_diadopsi' => 0, 'siswa_tak_terhubung' => 0,
      'siswa_luar_sekolah' => 0,
    ];
    $kelas = $kerja['fondasi']['kelas'] ?? [];
    $anggotaList = $kerja['fondasi']['anggota'] ?? [];
    if ($kelas === [] || $anggotaList === []) {
      return $stat;
    }

    // Resolusi siswa: GUID Dapodik → cadangan NISN tunggal
    // (pola yang sama dengan resolusi()).
    $guids = [];
    foreach ($anggotaList as $a) {
      $guids[$a['pd']] = true;
    }
    $byGuid = Siswa::whereIn('dapodik_id', array_keys($guids))->get()->keyBy('dapodik_id');
    $siswaRes = [];
    $nisnPerlu = [];
    foreach (array_keys($guids) as $g) {
      if (isset($byGuid[$g])) {
        $siswaRes[$g] = $byGuid[$g];
        continue;
      }
      $nisn = trim((string) ($kerja['siswa_ref'][$g]['nisn'] ?? ''));
      if ($nisn !== '') {
        $nisnPerlu[$nisn][] = $g;
      } else {
        $siswaRes[$g] = null;
      }
    }
    if ($nisnPerlu !== []) {
      $byNisn = Siswa::whereIn('nisn', array_keys($nisnPerlu))->get()
        ->groupBy(fn ($s) => trim((string) $s->nisn));
      foreach ($nisnPerlu as $nisn => $gs) {
        $cand = $byNisn->get($nisn, collect());
        foreach ($gs as $g) {
          $siswaRes[$g] = $cand->count() === 1 ? $cand->first() : null;
        }
      }
    }
    // Sekolah tujuan SELALU konteks pengguna (operator
    // sekolahnya, Admin pilihan konteksnya) — tidak lagi
    // ditebak dari modus registrasi siswa di dump, yang
    // membuat dump sekolah lain mendarat di sekolah itu.
    $sekolahId = $this->sekolahTujuanId();
    if (!$sekolahId) {
      return $stat;
    }

    // Hanya siswa yang pernah terdaftar/beranggota di sekolah
    // tujuan yang fondasinya dibuat di sini; siswa dump
    // sekolah lain dilewati dan dihitung untuk pratinjau.
    foreach ($siswaRes as $g => $s) {
      if ($s === null) {
        $stat['siswa_tak_terhubung']++;
      } elseif (!Konteks::siswaPernahDiSekolah((int) $s->id, $sekolahId)) {
        $stat['siswa_luar_sekolah']++;
        $siswaRes[$g] = null;
      }
    }
    if (collect($siswaRes)->filter()->isEmpty()) {
      return $stat;
    }

    // Rombel/semester hanya dibuat untuk kelas yang punya
    // anggota lolos di sekolah tujuan.
    $kelasLolos = [];
    foreach ($anggotaList as $a) {
      if (($siswaRes[$a['pd']] ?? null) !== null) {
        $kelasLolos[$a['rombel']] = true;
      }
    }
    $kelas = array_intersect_key($kelas, $kelasLolos);
    $anggotaList = array_values(array_filter(
      $anggotaList,
      fn ($a) => ($siswaRes[$a['pd']] ?? null) !== null
    ));

    // Semester per kode Dapodik ('20232' → 2023/2024 Genap).
    $kodeSems = [];
    foreach ($anggotaList as $a) {
      $kodeSems[$a['sem']] = true;
    }
    foreach ($kelas as $k) {
      $kodeSems[$k['sem']] = true;
    }
    $semesterPer = [];
    foreach (array_keys($kodeSems) as $kode) {
      $kode = (string) $kode;
      $tahun = (int) substr($kode, 0, 4);
      $ke = substr($kode, 4, 1);
      $tp = $tahun . '/' . ($tahun + 1);
      $nama = $ke === '1' ? 'Ganjil' : 'Genap';
      $sem = Semester::where('tahun_pelajaran', $tp)->where('semester', $nama)->first();
      if ($sem === null) {
        $sem = Semester::create([
          'kode_semester' => substr($tp, 2, 2) . substr($tp, 7, 2) . $ke,
          'semester' => $nama,
          'tahun_pelajaran' => $tp,
          'is_active' => false,
        ]);
        $stat['semester_dibuat']++;
      }
      $semesterPer[$kode] = $sem;
    }

    // Rombel reguler (jenis '1') per GUID kelas: cocok GUID →
    // adopsi nama ternormalisasi → buat baru.
    $normal = fn (?string $n) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $n));
    $rombelPer = [];
    foreach ($kelas as $guid => $k) {
      if ($k['jenis'] !== '1') {
        continue;
      }
      $sem = $semesterPer[$k['sem']] ?? null;
      if ($sem === null) {
        continue;
      }
      $rombel = Rombel::where('sekolah_id', $sekolahId)->where('semester_id', $sem->id)
        ->where('dapodik_id', $guid)->first();
      if ($rombel === null) {
        $rombel = Rombel::where('sekolah_id', $sekolahId)->where('semester_id', $sem->id)
          ->whereNull('dapodik_id')->get()
          ->first(fn ($r) => $normal($r->nama_rombel) === $normal($k['nama']));
        if ($rombel !== null) {
          $rombel->update(['dapodik_id' => $guid]);
          $stat['rombel_diadopsi']++;
        }
      }
      if ($rombel === null) {
        $kurikulumId = Rombel::where('sekolah_id', $sekolahId)->where('semester_id', $sem->id)
          ->select('kurikulum_id', DB::raw('COUNT(*) as jml'))
          ->groupBy('kurikulum_id')->orderByDesc('jml')->value('kurikulum_id')
          ?? Kurikulum::orderBy('id')->value('id');
        if (!$kurikulumId) {
          continue;
        }
        $tingkat = $k['tingkat'];
        if ($tingkat < 1 || $tingkat > 12) {
          $tingkat = preg_match('/(\d{1,2})/', $k['nama'], $mm) ? (int) $mm[1] : 1;
          $tingkat = max(1, min(12, $tingkat));
        }
        $wali = $k['ptk']
          ? Ptk::where('sekolah_id', $sekolahId)->where('dapodik_id', $k['ptk'])->first()
          : null;
        $rombel = Rombel::create([
          'dapodik_id' => $guid,
          'nama_rombel' => $k['nama'] !== '' ? $k['nama'] : 'Rombel',
          'tingkat' => $tingkat,
          'kurikulum_id' => (int) $kurikulumId,
          'semester_id' => $sem->id,
          'sekolah_id' => $sekolahId,
          'ptk_id' => $wali?->id,
        ]);
        $stat['rombel_dibuat']++;
      }
      $rombelPer[$guid] = $rombel;
    }

    // Anggota: buat bila belum ada; adopsi GUID bila baris yang
    // ada masih kosong GUID-nya dan rombelnya sama. Baris yang
    // sudah ada di rombel lain tidak dipindahkan.
    foreach ($anggotaList as $a) {
      $rombel = $rombelPer[$a['rombel']] ?? null;
      $siswa = $siswaRes[$a['pd']] ?? null;
      $sem = $semesterPer[$a['sem']] ?? null;
      if ($rombel === null || $siswa === null || $sem === null) {
        continue;
      }
      $ada = RombelAnggota::where('siswa_id', $siswa->id)->where('semester_id', $sem->id)
        ->where('sekolah_id', $sekolahId)->first();
      if ($ada !== null) {
        if (!$ada->dapodik_id && $a['angg'] && (int) $ada->rombel_id === (int) $rombel->id) {
          $ada->update(['dapodik_id' => $a['angg']]);
          $stat['anggota_diadopsi']++;
        }
        continue;
      }
      RombelAnggota::create([
        'dapodik_id' => $a['angg'],
        'siswa_id' => $siswa->id,
        'rombel_id' => $rombel->id,
        'semester_id' => $sem->id,
        'sekolah_id' => $sekolahId,
      ]);
      $stat['anggota_dibuat']++;
    }

    return $stat;
  }

  // ─────────────────────────────────────────────────────────────
  // Pemetaan mapel
  // ─────────────────────────────────────────────────────────────

  /** Saran pemetaan kode mapel eRapor → master mapel MySchool. */
  private function saranMapel(array $kerja): array
  {
    $jumlah = [];
    foreach ($kerja['nilai'] as $r) {
      $jumlah[$r['mapel']] = ($jumlah[$r['mapel']] ?? 0) + 1;
    }
    $masters = MapelMaster::orderBy('nama')->get();
    $byKode = $masters
      ->filter(fn ($m) => $m->kode_dapodik !== null && $m->kode_dapodik !== '')
      ->keyBy(fn ($m) => (string) $m->kode_dapodik);
    $saran = [];
    foreach ($jumlah as $kode => $jml) {
      $kode = (string) $kode;
      $namaRef = $kerja['mapel_ref'][$kode] ?? null;
      $masterId = 0;
      $alasan = '';
      if (isset($byKode[$kode])) {
        $masterId = $byKode[$kode]->id;
        $alasan = 'kode_dapodik';
      } else {
        $normRef = $this->normalisasiNama($namaRef);
        if ($normRef !== '') {
          $pas = $masters->filter(fn ($m) => $this->normalisasiNama($m->nama) === $normRef);
          if ($pas->count() === 1) {
            $masterId = $pas->first()->id;
            $alasan = 'nama';
          } else {
            $meng = $masters->filter(function ($m) use ($normRef) {
              $nm = $this->normalisasiNama($m->nama);
              if ($nm === '' || min(strlen($nm), strlen($normRef)) < 10) {
                return false;
              }
              return str_contains($nm, $normRef) || str_contains($normRef, $nm);
            });
            if ($meng->count() === 1) {
              $masterId = $meng->first()->id;
              $alasan = 'mengandung';
            }
          }
        }
      }
      $saran[$kode] = ['nama_ref' => $namaRef, 'jumlah' => $jml, 'master_id' => $masterId, 'alasan' => $alasan];
    }

    return $saran;
  }

  private function normalisasiNama(?string $nama): string
  {
    $s = strtolower((string) $nama);
    $s = preg_replace('/\(.*?\)/', ' ', $s);
    $s = str_replace('dan budi pekerti', ' ', $s);
    $s = preg_replace('/[^a-z0-9 ]/', ' ', $s);

    return trim((string) preg_replace('/\s+/', ' ', $s));
  }

  // ─────────────────────────────────────────────────────────────
  // Resolusi pencocokan (dipakai pratinjau & terapkan)
  // ─────────────────────────────────────────────────────────────

  private function resolusi(array $kerja, array $petaMapel): array
  {
    $kodeSems = [];
    foreach (['nilai', 'hadir', 'catatan', 'kenaikan', 'koku', 'ekskul', 'p5_nilai'] as $jenis) {
      foreach ($kerja[$jenis] as $r) {
        $kodeSems[$r['sem']] = true;
      }
    }
    $semester = [];
    foreach (array_keys($kodeSems) as $kode) {
      $kode = (string) $kode;
      $tahun = (int) substr($kode, 0, 4);
      $ke = substr($kode, 4, 1);
      $tp = $tahun . '/' . ($tahun + 1);
      $semester[$kode] = [
        'model' => Semester::where('tahun_pelajaran', $tp)->where('semester', $ke === '1' ? 'Ganjil' : 'Genap')->first(),
        'label' => $tp . ' ' . ($ke === '1' ? 'Ganjil' : 'Genap'),
      ];
    }

    $guids = [];
    foreach (['nilai', 'hadir', 'catatan', 'kenaikan', 'koku', 'ekskul', 'p5_nilai'] as $jenis) {
      foreach ($kerja[$jenis] as $r) {
        $guids[$r['pd']] = true;
      }
    }
    $byGuid = Siswa::whereIn('dapodik_id', array_keys($guids))->get()->keyBy('dapodik_id');
    $siswaRes = [];
    $takDikenal = [];
    $nisnPerlu = [];
    foreach (array_keys($guids) as $g) {
      if (isset($byGuid[$g])) {
        $siswaRes[$g] = $byGuid[$g];
        continue;
      }
      $nisn = trim((string) ($kerja['siswa_ref'][$g]['nisn'] ?? ''));
      if ($nisn !== '') {
        $nisnPerlu[$nisn][] = $g;
      } else {
        $siswaRes[$g] = null;
        $takDikenal[] = $kerja['siswa_ref'][$g]['nama'] ?? $g;
      }
    }
    if ($nisnPerlu !== []) {
      $byNisn = Siswa::whereIn('nisn', array_keys($nisnPerlu))->get()
        ->groupBy(fn ($s) => trim((string) $s->nisn));
      foreach ($nisnPerlu as $nisn => $gs) {
        $cand = $byNisn->get($nisn, collect());
        foreach ($gs as $g) {
          if ($cand->count() === 1) {
            $siswaRes[$g] = $cand->first();
          } else {
            $siswaRes[$g] = null;
            $takDikenal[] = $kerja['siswa_ref'][$g]['nama'] ?? $g;
          }
        }
      }
    }

    // Sekolah tujuan konteks pengguna; siswa yang tidak
    // pernah terdaftar/beranggota di sekolah itu adalah
    // siswa dump sekolah lain — barisnya dilewati dan
    // dilaporkan terpisah di pratinjau. Alumni sekolah ini
    // yang kini di sekolah lain tetap lolos (pernah di sini).
    $sekolahTujuanId = (int) $this->sekolahTujuanId();
    $luarSekolah = [];
    foreach ($siswaRes as $g => $s) {
      if ($s !== null && !Konteks::siswaPernahDiSekolah((int) $s->id, $sekolahTujuanId)) {
        $luarSekolah[] = $kerja['siswa_ref'][$g]['nama'] ?? $s->nama_siswa ?? $g;
        $siswaRes[$g] = null;
      }
    }

    $siswaIds = [];
    foreach ($siswaRes as $s) {
      if ($s !== null) {
        $siswaIds[$s->id] = true;
      }
    }
    $anggotaIdx = [];
    $pengampuIdx = [];
    $existingNilai = [];
    $existingP5 = [];
    foreach ($semester as $info) {
      if ($info['model'] === null) {
        continue;
      }
      $semId = $info['model']->id;
      $anggotaIdx[$semId] = RombelAnggota::with(['rombel' => fn ($q) => $q->withoutGlobalScopes()])
        ->where('sekolah_id', $sekolahTujuanId)
        ->where('semester_id', $semId)->whereIn('siswa_id', array_keys($siswaIds))->get()
        ->groupBy('siswa_id');
      foreach (Pengampu::with('mapping')->where('sekolah_id', $sekolahTujuanId)->where('semester_id', $semId)->get() as $p) {
        $masterId = $p->mapping?->mapel_master_id;
        if ($masterId) {
          $pengampuIdx[$semId][$p->rombel_id . '|' . $masterId] ??= $p->id;
        }
      }
      foreach (RaporNilaiAkhir::where('sekolah_id', $sekolahTujuanId)->where('semester_id', $semId)->get() as $na) {
        $existingNilai[$semId][$na->anggota_rombel_id . '|' . $na->mapel_master_id] = $na;
      }
      foreach (RaporP5Peserta::with('projek')->where('sekolah_id', $sekolahTujuanId)->where('semester_id', $semId)->get() as $ps) {
        $existingP5[$semId][$ps->anggota_rombel_id . '|' . ($ps->projek?->nama ?? '') . '|' . ($ps->projek?->fase ?? '')] = true;
      }
    }
    $ambilAnggota = function (string $semKode, string $pd, ?string $anggGuid) use ($semester, $siswaRes, $anggotaIdx) {
      $siswa = $siswaRes[$pd] ?? null;
      $model = $semester[$semKode]['model'] ?? null;
      if ($siswa === null || $model === null) {
        return null;
      }
      $cand = $anggotaIdx[$model->id][$siswa->id] ?? collect();
      if ($anggGuid) {
        foreach ($cand as $a) {
          if ($a->dapodik_id === $anggGuid) {
            return $a;
          }
        }
      }

      return $cand->count() === 1 ? $cand->first() : null;
    };

    $statistik = [];
    $stat = function (string $jenis, string $sem, string $kolom) use (&$statistik) {
      $statistik[$jenis][$sem] ??= ['total' => 0, 'terhubung' => 0, 'sudah_ada' => 0, 'lewati' => 0];
      $statistik[$jenis][$sem][$kolom]++;
    };

    $nilaiRes = [];
    $kunciBatch = [];
    foreach ($kerja['nilai'] as $r) {
      $stat('nilai', $r['sem'], 'total');
      $masterId = (int) ($petaMapel[$r['mapel']] ?? 0);
      $anggota = $masterId > 0 ? $ambilAnggota($r['sem'], $r['pd'], $r['angg']) : null;
      if ($masterId <= 0 || $anggota === null) {
        $stat('nilai', $r['sem'], 'lewati');
        continue;
      }
      $semId = $semester[$r['sem']]['model']->id;
      // Dua baris sumber dapat mendarat di (anggota, master) yang
      // sama — mis. dua kode mapel dipetakan ke satu master, atau
      // siswa tercatat di dua rombel eRapor. Baris kedua dilewati
      // supaya tidak menabrak indeks unik rapor_na_unik dan
      // menggagalkan satu semester penuh.
      $kunciBaris = $semId . '|' . $anggota->id . '|' . $masterId;
      if (isset($kunciBatch[$kunciBaris])) {
        $stat('nilai', $r['sem'], 'lewati');
        continue;
      }
      $kunciBatch[$kunciBaris] = true;
      $existing = $existingNilai[$semId][$anggota->id . '|' . $masterId] ?? null;
      $aksi = 'buat';
      if ($existing !== null) {
        $aksi = ($existing->status === 'final' || $existing->nilai_akhir !== null) ? 'sudah_ada' : 'perbarui';
      }
      $stat('nilai', $r['sem'], $aksi === 'sudah_ada' ? 'sudah_ada' : 'terhubung');
      $teksDesk = null;
      foreach ($kerja['deskripsi'][$r['pd'] . '|' . $r['mapel'] . '|' . $r['sem']] ?? [] as $d) {
        if ($d['angg'] !== null && $d['angg'] === $r['angg']) {
          $teksDesk = $d['teks'];
          break;
        }
        $teksDesk ??= $d['teks'];
      }
      $nilaiRes[] = [
        'sem' => $r['sem'], 'anggota' => $anggota, 'master' => $masterId, 'nilai' => $r['nilai'],
        'deskripsi' => $teksDesk,
        'pengampu' => $pengampuIdx[$semId][$anggota->rombel_id . '|' . $masterId] ?? null,
        'aksi' => $aksi, 'baris' => $existing,
      ];
    }

    $pelengkapRes = [];
    foreach ($kerja['hadir'] as $r) {
      $stat('hadir', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], $r['angg']);
      if ($anggota === null) {
        $stat('hadir', $r['sem'], 'lewati');
        continue;
      }
      $stat('hadir', $r['sem'], 'terhubung');
      $k = $r['sem'] . '|' . $anggota->id;
      $pelengkapRes[$k] ??= ['sem' => $r['sem'], 'anggota' => $anggota, 'hadir' => null, 'catatan' => null, 'kenaikan' => null];
      $pelengkapRes[$k]['hadir'] = ['s' => $r['s'], 'i' => $r['i'], 'a' => $r['a']];
    }
    foreach ($kerja['catatan'] as $r) {
      $stat('catatan', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], null);
      if ($anggota === null) {
        $stat('catatan', $r['sem'], 'lewati');
        continue;
      }
      $stat('catatan', $r['sem'], 'terhubung');
      $k = $r['sem'] . '|' . $anggota->id;
      $pelengkapRes[$k] ??= ['sem' => $r['sem'], 'anggota' => $anggota, 'hadir' => null, 'catatan' => null, 'kenaikan' => null];
      $pelengkapRes[$k]['catatan'] = $r['teks'];
    }
    foreach ($kerja['kenaikan'] as $r) {
      $stat('kenaikan', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], $r['angg']);
      if ($anggota === null) {
        $stat('kenaikan', $r['sem'], 'lewati');
        continue;
      }
      $stat('kenaikan', $r['sem'], 'terhubung');
      $k = $r['sem'] . '|' . $anggota->id;
      $pelengkapRes[$k] ??= ['sem' => $r['sem'], 'anggota' => $anggota, 'hadir' => null, 'catatan' => null, 'kenaikan' => null];
      $kelasAkhir = $this->kelasAkhirUntuk($anggota->rombel);
      $pelengkapRes[$k]['kenaikan'] = $r['naik'] === 1
        ? ($kelasAkhir ? 'lulus' : 'naik')
        : ($kelasAkhir ? 'tidak_lulus' : 'tidak_naik');
    }

    $kokuRes = [];
    foreach ($kerja['koku'] as $r) {
      $stat('koku', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], null);
      if ($anggota === null) {
        $stat('koku', $r['sem'], 'lewati');
        continue;
      }
      $stat('koku', $r['sem'], 'terhubung');
      $kokuRes[] = ['sem' => $r['sem'], 'anggota' => $anggota, 'teks' => $r['teks']];
    }

    $ekskulRes = [];
    foreach ($kerja['ekskul'] as $r) {
      $stat('ekskul', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], $r['angg']);
      $nama = ($r['kelas'] !== null ? ($kerja['ekskul_kelas'][$r['kelas']] ?? null) : null)
        ?? ($r['ref'] !== null ? ($kerja['ekskul_ref'][$r['ref']] ?? null) : null);
      if ($anggota === null || $nama === null || trim((string) $nama) === '') {
        $stat('ekskul', $r['sem'], 'lewati');
        continue;
      }
      $stat('ekskul', $r['sem'], 'terhubung');
      $ekskulRes[] = ['sem' => $r['sem'], 'anggota' => $anggota, 'nama' => trim((string) $nama), 'predikat' => $r['pred'], 'teks' => $r['teks']];
    }

    // P5 dikelompokkan per (siswa, projek): satu peserta membawa
    // banyak baris capaian + satu Catatan Proses. Peserta yang
    // sudah ada di MySchool tidak ditimpa (aksi sudah_ada).
    $p5Grup = [];
    foreach ($kerja['p5_nilai'] as $r) {
      $stat('p5', $r['sem'], 'total');
      $anggota = $ambilAnggota($r['sem'], $r['pd'], null);
      if ($anggota === null) {
        $stat('p5', $r['sem'], 'lewati');
        continue;
      }
      $gk = $r['sem'] . '|' . $anggota->id . '|' . $r['projek'] . '|' . $r['fase'];
      if (!isset($p5Grup[$gk])) {
        $semId = $semester[$r['sem']]['model']->id;
        $p5Grup[$gk] = [
          'sem' => $r['sem'], 'anggota' => $anggota, 'projek' => $r['projek'],
          'projek_desk' => $r['projek_desk'], 'fase' => $r['fase'],
          'catatan' => $kerja['p5_catatan'][$r['pd'] . '|' . $r['projek']] ?? null,
          'aksi' => isset($existingP5[$semId][$anggota->id . '|' . $r['projek'] . '|' . $r['fase']]) ? 'sudah_ada' : 'buat',
          'baris' => [],
        ];
      }
      $p5Grup[$gk]['baris'][] = [
        'dimensi' => $r['dimensi'], 'elemen' => $r['elemen'], 'subelemen' => $r['subelemen'],
        'capaian' => $r['capaian'], 'tingkat' => $r['tingkat'], 'urut_dim' => $r['urut_dim'],
      ];
      $stat('p5', $r['sem'], $p5Grup[$gk]['aksi'] === 'sudah_ada' ? 'sudah_ada' : 'terhubung');
    }
    foreach ($p5Grup as &$g) {
      usort($g['baris'], fn ($a, $b) => [$a['urut_dim'], $a['subelemen']] <=> [$b['urut_dim'], $b['subelemen']]);
    }
    unset($g);

    return [
      'semester' => $semester,
      'statistik' => $statistik,
      'nilai' => $nilaiRes,
      'pelengkap' => array_values($pelengkapRes),
      'koku' => $kokuRes,
      'ekskul' => $ekskulRes,
      'p5' => array_values($p5Grup),
      'siswa_tak_dikenal' => array_slice(array_values(array_unique($takDikenal)), 0, 30),
      'siswa_tak_dikenal_total' => count(array_unique($takDikenal)),
      'siswa_luar_sekolah' => array_slice(array_values(array_unique($luarSekolah)), 0, 30),
      'siswa_luar_sekolah_total' => count(array_unique($luarSekolah)),
    ];
  }

  private function kelasAkhirUntuk($rombel): bool
  {
    if ($rombel === null) {
      return false;
    }
    $jenjang = strtoupper(trim((string) (Sekolah::find($rombel->sekolah_id)->jenjang ?? '')));
    $akhir = ['SD' => 6, 'MI' => 6, 'SMP' => 9, 'MTS' => 9, 'SMA' => 12, 'MA' => 12, 'SMK' => 12, 'MAK' => 12][$jenjang] ?? 6;

    return (int) $rombel->tingkat === $akhir;
  }

  /** Cek jangkar sesudah terapkan: nilai PAI Aisyah semester 2025/2026 Genap harus 85. */
  private function cekJangkar(array $petaMapel): ?string
  {
    $masterId = (int) ($petaMapel['100011070'] ?? 0);
    $siswa = Siswa::where('nama_siswa', 'like', '%Aisyah Noor Al Khummayro%')->first();
    if ($masterId <= 0 || $siswa === null) {
      return null;
    }
    $semester = Semester::where('tahun_pelajaran', '2025/2026')->where('semester', 'Genap')->first();
    if ($semester === null) {
      return null;
    }
    $anggota = RombelAnggota::where('siswa_id', $siswa->id)->where('sekolah_id', $this->sekolahTujuanId())->where('semester_id', $semester->id)->first();
    if ($anggota === null) {
      return 'Cek jangkar: anggota rombel Aisyah pada 2025/2026 Genap tidak ditemukan.';
    }
    $na = RaporNilaiAkhir::where('anggota_rombel_id', $anggota->id)->where('mapel_master_id', $masterId)->first();
    if ($na === null || $na->nilai_akhir === null) {
      return 'Cek jangkar: nilai Aisyah (PAI, 2025/2026 Genap) belum terbaca.';
    }
    $nilai = rtrim(rtrim(number_format((float) $na->nilai_akhir, 2, '.', ''), '0'), '.');

    return 'Cek jangkar: Aisyah Noor Al Khummayro — Pendidikan Agama — 2025/2026 Genap terbaca '
      . $nilai . ((float) $na->nilai_akhir === 85.0 ? ' ✓ sesuai rapor eRapor.' : ' (di eRapor: 85).');
  }
}
