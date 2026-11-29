<?php

namespace App\Http\Controllers;

use App\Models\Kurikulum;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\SekolahDetail;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Support\DapodikExcelSiswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravolt\Indonesia\Models\City;
use Laravolt\Indonesia\Models\District;
use Laravolt\Indonesia\Models\Village;

/**
 * Sinkronisasi siswa dari unduhan Excel Dapodik ("Daftar Peserta Didik").
 *
 * Alur aman tiga langkah: unggah -> PRATINJAU (baru/berubah/sama/
 * konflik/tidak ditemukan, tidak menulis apa pun) -> TERAPKAN
 * (satu transaksi). Aturan sesuai rancangan sinkron Dapodik:
 *  - tangga cocok NISN -> NIK -> konflik (tidak pernah ditebak)
 *  - kolom kosong di file tidak menimpa kolom terisi di MySchool
 *  - kolom dilindungi tidak disentuh: photo, user_id, status,
 *    dapodik_id, dan NIS tersimpan (beda NIPD hanya diperingatkan)
 *  - siswa yang tidak ada di file hanya dilaporkan, tidak diubah
 *  - konflik identitas selalu dilewati pada v1
 */
class SiswaDapodikController extends Controller
{
  /** Label tampil untuk field yang dibandingkan/ditulis. */
  private const LABEL_FIELD = [
    'nama_siswa'     => 'Nama',
    'nisn'           => 'NISN',
    'nik'            => 'NIK',
    'jenis_kelamin'  => 'Jenis Kelamin',
    'tempat_lahir'   => 'Tempat Lahir',
    'tgl_lahir'      => 'Tanggal Lahir',
    'agama'          => 'Agama',
    'alamat'         => 'Alamat',
    'province_id'    => 'Provinsi',
    'regency_id'     => 'Kab/Kota',
    'district_id'    => 'Kecamatan',
    'village_id'     => 'Desa/Kelurahan',
    'disabilitas'    => 'Kebutuhan Khusus',
    'no_hp'          => 'No HP',
    'nama_ayah'      => 'Nama Ayah',
    'nik_ayah'       => 'NIK Ayah',
    'tahun_ayah'     => 'Tahun Lahir Ayah',
    'pekerjaan_ayah' => 'Pekerjaan Ayah',
    'nama_ibu'       => 'Nama Ibu',
    'nik_ibu'        => 'NIK Ibu',
    'tahun_ibu'      => 'Tahun Lahir Ibu',
    'pekerjaan_ibu'  => 'Pekerjaan Ibu',
    'nama_wali'      => 'Nama Wali',
    'nik_wali'       => 'NIK Wali',
    'tahun_wali'     => 'Tahun Lahir Wali',
    'pekerjaan_wali' => 'Pekerjaan Wali',
  ];

  // ─────────────────────────────────────────────────────────────────
  // HALAMAN UNGGAH
  // ─────────────────────────────────────────────────────────────────
  public function index()
  {
    return view('content.siswa.impor-dapodik', [
      'daftarSekolah' => $this->daftarSekolah(),
      'hasil'         => session('hasil_dapodik'),
    ]);
  }

  // ─────────────────────────────────────────────────────────────────
  // PRATINJAU: baca file, cocokkan, klasifikasikan (tanpa menulis)
  // ─────────────────────────────────────────────────────────────────
  public function pratinjau(Request $request)
  {
    $user    = Auth::user();
    $isAdmin = $user->hasRole('Admin');

    $request->validate([
      'file_excel' => 'required|file|mimes:xlsx,xls|max:5120',
      'sekolah_id' => $isAdmin ? 'required|exists:tabel_sekolah,id' : 'nullable',
    ]);

    $sekolahId  = $isAdmin ? $request->integer('sekolah_id') : $user->ptk?->sekolah_id;
    $semesterId = session('semester_id');

    if (!$sekolahId) {
      return back()->with('error', 'Sekolah tidak ditemukan untuk akun ini.');
    }
    if (!$semesterId) {
      return back()->with('error', 'Semester aktif belum dipilih. Pilih semester dulu di navbar.');
    }

    try {
      $records = DapodikExcelSiswa::baca($request->file('file_excel')->getRealPath());
    } catch (\InvalidArgumentException $e) {
      return back()->with('error', $e->getMessage());
    } catch (\Exception $e) {
      return back()->with('error', 'File tidak bisa dibaca: ' . $e->getMessage());
    }

    $hasil = $this->klasifikasi($records, $sekolahId, (int) $semesterId);

    $token = Str::random(40);
    Cache::put('dapodik-pratinjau-' . $token, [
      'sekolah_id'  => $sekolahId,
      'semester_id' => (int) $semesterId,
      'baris'       => $hasil['baris'],
      // Urutan nama rombel persis seperti urutan formulir pratinjau,
      // supaya indeks rombel_tujuan[] di langkah terapkan tidak geser.
      'rombel_urut' => array_map(fn($r) => $r['nama'], $hasil['rombel_file']),
    ], now()->addMinutes(60));

    $rombels = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->orderBy('tingkat')->orderBy('nama_rombel')
      ->get(['id', 'nama_rombel', 'tingkat']);

    // Kurikulum bawaan untuk rombel baru: yang paling banyak dipakai
    // rombel sekolah ini pada semester ini.
    $kurikulumBawaan = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->select('kurikulum_id', DB::raw('COUNT(*) as jml'))
      ->groupBy('kurikulum_id')->orderByDesc('jml')
      ->value('kurikulum_id');

    return view('content.siswa.impor-dapodik-pratinjau', [
      'token'            => $token,
      'ringkasan'        => $hasil['ringkasan'],
      'baris'            => $hasil['baris'],
      'tidakDitemukan'   => $hasil['tidak_ditemukan'],
      'daftarRombelFile' => $hasil['rombel_file'],
      'rombels'          => $rombels,
      'kurikulums'       => Kurikulum::orderBy('nama')->get(['id', 'nama']),
      'kurikulumBawaan'  => $kurikulumBawaan,
      'sekolahId'        => $sekolahId,
      'semesterId'       => (int) $semesterId,
    ]);
  }

  // ─────────────────────────────────────────────────────────────────
  // TERAPKAN: tulis hasil pratinjau dalam satu transaksi
  // ─────────────────────────────────────────────────────────────────
  public function terapkan(Request $request)
  {
    $request->validate([
      'token'          => 'required|string',
      'rombel_tujuan'  => 'array',
      'tingkat_baru'   => 'array',
      'kurikulum_id'   => 'nullable|exists:tabel_kurikulum,id',
    ]);

    $paket = Cache::get('dapodik-pratinjau-' . $request->token);
    if (!$paket) {
      return redirect()->route('siswa.impor-dapodik.index')
        ->with('error', 'Pratinjau sudah kedaluwarsa (lebih dari 60 menit). Silakan unggah ulang file-nya.');
    }

    $sekolahId  = $paket['sekolah_id'];
    $semesterId = $paket['semester_id'];
    $barisList  = $paket['baris'];

    $rombelSah = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->pluck('id')->map(fn($v) => (int) $v)->all();

    // Rombel baru wajib punya kurikulum (kolomnya tidak boleh kosong):
    // pakai pilihan user, cadangannya kurikulum pertama yang ada.
    $kurikulumId = $request->integer('kurikulum_id') ?: Kurikulum::orderBy('id')->value('id');
    if (in_array('baru', array_values($request->input('rombel_tujuan', [])), true) && !$kurikulumId) {
      return redirect()->route('siswa.impor-dapodik.index')
        ->with('error', 'Ada rombel baru yang diminta, tetapi belum ada data kurikulum sama sekali. Buat kurikulum dulu, lalu unggah ulang.');
    }

    $hasil = DB::transaction(function () use ($request, $barisList, $sekolahId, $semesterId, $rombelSah, $paket, $kurikulumId) {
      // ── Putuskan rombel tujuan untuk setiap nama rombel file ──
      // Urutan nama mengikuti rombel_urut dari paket pratinjau —
      // persis urutan baris formulir yang dilihat user.
      $petaRombel = []; // nama normal => rombel_id
      $namaUnik = $paket['rombel_urut'] ?? [];

      $pilihan  = array_values($request->input('rombel_tujuan', []));
      $tingkatBaru = array_values($request->input('tingkat_baru', []));

      foreach ($namaUnik as $i => $nama) {
        $tujuan = $pilihan[$i] ?? null;
        if ($tujuan === 'baru') {
          $rombel = Rombel::create([
            'nama_rombel'  => $nama,
            'tingkat'      => max(1, min(12, (int) ($tingkatBaru[$i] ?? 1))),
            'kurikulum_id' => $kurikulumId,
            'semester_id'  => $semesterId,
            'sekolah_id'   => $sekolahId,
          ]);
          $petaRombel[$this->kunciNama($nama)] = $rombel->id;
        } elseif ($tujuan !== null && in_array((int) $tujuan, $rombelSah, true)) {
          $petaRombel[$this->kunciNama($nama)] = (int) $tujuan;
        }
      }

      $semester = Semester::find($semesterId);
      $tglDiterima = $semester?->tanggal_mulai?->format('Y-m-d') ?? now()->format('Y-m-d');

      $rekap = ['baru' => 0, 'berubah' => 0, 'sama' => 0, 'dilewati' => 0, 'catatan' => []];

      foreach ($barisList as $b) {
        if ($b['status'] === 'konflik') {
          $rekap['dilewati']++;
          continue;
        }

        $targetRombelId = null;
        if ($b['rombel_nama']) {
          $targetRombelId = $petaRombel[$this->kunciNama($b['rombel_nama'])] ?? null;
        }

        if ($b['status'] === 'baru') {
          $siswa = Siswa::create(array_merge($b['perubahan'], ['status' => 'aktif']));

          $nis = $b['nipd'];
          if ($nis && SiswaRegistrasi::where('sekolah_id', $sekolahId)->where('nis', $nis)->exists()) {
            $rekap['catatan'][] = $b['nama'] . ': NIS ' . $nis . ' sudah dipakai siswa lain di sekolah ini, NIS dikosongkan.';
            $nis = null;
          }

          $tingkat = $targetRombelId
            ? (int) Rombel::where('id', $targetRombelId)->value('tingkat')
            : ($b['tingkat_tebakan'] ?? 1);

          SiswaRegistrasi::create([
            'siswa_id'          => $siswa->id,
            'sekolah_id'        => $sekolahId,
            'nis'               => $nis,
            'jenis_pendaftaran' => $b['sekolah_asal'] ? 'Pindahan' : 'Baru',
            'tingkat'           => $tingkat,
            'tanggal_diterima'  => $tglDiterima,
            'sekolah_asal'      => $b['sekolah_asal'],
            'status'            => 'aktif',
          ]);

          if ($targetRombelId) {
            RombelAnggota::create([
              'siswa_id'    => $siswa->id,
              'rombel_id'   => $targetRombelId,
              'semester_id' => $semesterId,
              'sekolah_id'  => $sekolahId,
            ]);
          }
          $rekap['baru']++;
          continue;
        }

        // ── Siswa lama: perbarui field yang berubah saja ──
        $siswa = Siswa::find($b['siswa_id']);
        if (!$siswa) {
          $rekap['dilewati']++;
          continue;
        }
        if (!empty($b['perubahan'])) {
          $siswa->update($b['perubahan']);
        }

        if ($b['rombel_aksi'] && $targetRombelId) {
          $anggota = RombelAnggota::where('siswa_id', $siswa->id)
            ->where('semester_id', $semesterId)
            ->where('sekolah_id', $sekolahId)
            ->first();
          if ($anggota) {
            $anggota->update(['rombel_id' => $targetRombelId]);
          } else {
            RombelAnggota::create([
              'siswa_id'    => $siswa->id,
              'rombel_id'   => $targetRombelId,
              'semester_id' => $semesterId,
              'sekolah_id'  => $sekolahId,
            ]);
          }
        }

        $rekap[$b['status'] === 'berubah' ? 'berubah' : 'sama']++;
      }

      return $rekap;
    });

    Cache::forget('dapodik-pratinjau-' . $request->token);

    return redirect()->route('siswa.impor-dapodik.index')
      ->with('hasil_dapodik', $hasil)
      ->with('success', 'Sinkronisasi Dapodik selesai diterapkan.');
  }

  // ═════════════════════════════════════════════════════════════════
  // KLASIFIKASI
  // ═════════════════════════════════════════════════════════════════

  /**
   * Cocokkan rekaman file ke database dan klasifikasikan tiap baris.
   * Murni membaca — tidak menulis apa pun.
   */
  private function klasifikasi(array $records, int $sekolahId, int $semesterId): array
  {
    // Registrasi terbaru per siswa di sekolah ini.
    $regPerSiswa = [];
    foreach (SiswaRegistrasi::where('sekolah_id', $sekolahId)->orderBy('id')->get() as $reg) {
      $regPerSiswa[$reg->siswa_id] = $reg;
    }
    $idSekolahIni = array_keys($regPerSiswa);

    // Peta identitas global (NISN & NIK unik di tabel_siswa).
    $petaNisn = Siswa::whereNotNull('nisn')->where('nisn', '!=', '')->pluck('id', 'nisn')->all();
    $petaNik  = Siswa::whereNotNull('nik')->where('nik', '!=', '')->pluck('id', 'nik')->all();

    $anggotaMap = RombelAnggota::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)->get()->keyBy('siswa_id');

    $rombelSemester = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)->get()->keyBy('id');

    $penyelesaiWilayah = $this->penyelesaiWilayah($sekolahId, $semesterId);

    $barisHasil = [];
    $rombelFile = [];
    $sudahCocok = [];
    $nisnTerlihat = [];
    $nikTerlihat  = [];

    foreach ($records as $r) {
      $status = null;
      $alasan = null;
      $siswaId = null;
      $perubahan = [];
      $perubahanTampil = [];
      $peringatan = null;
      $rombelAksi = null;
      $rombelDari = null;

      // Duplikat di dalam file sendiri.
      if ($r['nisn'] && isset($nisnTerlihat[$r['nisn']])) {
        $status = 'konflik';
        $alasan = 'NISN yang sama muncul lebih dari sekali di file ini.';
      }
      if (!$status && $r['nik'] && isset($nikTerlihat[$r['nik']])) {
        $status = 'konflik';
        $alasan = 'NIK yang sama muncul lebih dari sekali di file ini.';
      }
      if ($r['nisn']) {
        $nisnTerlihat[$r['nisn']] = true;
      }
      if ($r['nik']) {
        $nikTerlihat[$r['nik']] = true;
      }

      if (!$status && !$r['nisn'] && !$r['nik']) {
        $status = 'konflik';
        $alasan = 'Baris ini tidak punya NISN maupun NIK, jadi tidak bisa dicocokkan dengan aman.';
      }

      $idNisn = (!$status && $r['nisn']) ? ($petaNisn[$r['nisn']] ?? null) : null;
      $idNik  = (!$status && $r['nik']) ? ($petaNik[$r['nik']] ?? null) : null;

      if (!$status) {
        if ($idNisn && in_array($idNisn, $idSekolahIni, true)) {
          $siswaId = $idNisn;
          $siswa = Siswa::find($siswaId);
          if ($r['nik'] && $siswa->nik && $r['nik'] !== $siswa->nik) {
            $status = 'konflik';
            $alasan = 'NISN cocok dengan ' . $siswa->nama_siswa . ', tetapi NIK di file berbeda dengan NIK tersimpan. Dilewati demi keamanan — periksa manual di Dapodik/MySchool.';
            $siswaId = null;
          }
        } elseif ($idNisn) {
          $status = 'konflik';
          $alasan = 'NISN ini terdaftar sebagai siswa sekolah lain di MySchool. Dilewati.';
        } elseif ($idNik && in_array($idNik, $idSekolahIni, true)) {
          $siswaId = $idNik; // dicocokkan via NIK (NISN berubah/kosong)
        } elseif ($idNik) {
          $status = 'konflik';
          $alasan = 'NIK ini terdaftar sebagai siswa sekolah lain di MySchool. Dilewati.';
        }
      }

      if (!$status && $siswaId) {
        // ── Siswa lama: hitung perubahan field ──
        $siswa = Siswa::find($siswaId);
        $sudahCocok[$siswaId] = true;

        $fileFields = $this->fieldDariRekaman($r);
        // Kode wilayah dari nama kelurahan/kecamatan (best effort).
        $fileFields = array_merge($fileFields, $penyelesaiWilayah($r));

        // NISN berubah (pasangan ditemukan via NIK).
        if ($r['nisn'] && $siswa->nisn !== $r['nisn']) {
          $fileFields['nisn'] = $r['nisn'];
        }

        foreach ($fileFields as $kolom => $nilaiBaru) {
          if ($nilaiBaru === null || $nilaiBaru === '') {
            continue; // kolom kosong di file tidak menimpa
          }
          $nilaiLama = $siswa->getAttribute($kolom);
          if ($nilaiLama instanceof \DateTimeInterface) {
            $nilaiLama = $nilaiLama->format('Y-m-d');
          }
          $sama = is_numeric($nilaiBaru) && is_numeric($nilaiLama)
            ? (string) $nilaiBaru === (string) $nilaiLama
            : trim((string) $nilaiBaru) === trim((string) $nilaiLama);
          if (!$sama) {
            $perubahan[$kolom] = $nilaiBaru;
            $perubahanTampil[] = (self::LABEL_FIELD[$kolom] ?? $kolom) . ': '
              . ($nilaiLama === null || $nilaiLama === '' ? '(kosong)' : $nilaiLama)
              . ' → ' . $nilaiBaru;
          }
        }

        // NIS tersimpan dilindungi: beda NIPD hanya peringatan.
        $reg = $regPerSiswa[$siswaId] ?? null;
        if ($reg && $reg->nis && $r['nipd'] && $reg->nis !== $r['nipd']) {
          $peringatan = 'NIPD di file (' . $r['nipd'] . ') berbeda dengan NIS tersimpan (' . $reg->nis . '). NIS tidak diubah.';
        }

        // Rombel semester ini.
        $anggota = $anggotaMap->get($siswaId);
        $rombelDari = $anggota ? ($rombelSemester->get($anggota->rombel_id)?->nama_rombel) : null;
        if ($r['rombel_nama']) {
          if (!$anggota) {
            $rombelAksi = 'masuk';
          } elseif ($this->kunciNama($rombelDari ?? '') !== $this->kunciNama($r['rombel_nama'])) {
            $rombelAksi = 'pindah';
          }
        }

        $status = (!empty($perubahan) || $rombelAksi || $peringatan) ? 'berubah' : 'sama';
      }

      if (!$status) {
        // ── Siswa baru: cek field wajib ──
        $kurang = [];
        if (!$r['tgl_lahir']) {
          $kurang[] = 'tanggal lahir';
        }
        if (!$r['tempat_lahir']) {
          $kurang[] = 'tempat lahir';
        }
        if (!in_array($r['jenis_kelamin'], ['L', 'P'], true)) {
          $kurang[] = 'jenis kelamin';
        }
        if (!$r['agama']) {
          $kurang[] = 'agama';
        }
        if ($kurang) {
          $status = 'konflik';
          $alasan = 'Siswa baru tetapi data wajib kurang: ' . implode(', ', $kurang) . '. Dilewati.';
        } else {
          $status = 'baru';
          $perubahan = array_filter(
            array_merge(
              $this->fieldDariRekaman($r),
              $penyelesaiWilayah($r),
              ['nisn' => $r['nisn']]
            ),
            fn($v) => $v !== null && $v !== ''
          );
          $rombelAksi = $r['rombel_nama'] ? 'masuk' : null;
        }
      }

      // Kumpulkan kebutuhan rombel hanya dari baris non-konflik
      // (baris konflik tidak diterapkan, rombelnya tak perlu dipetakan).
      if ($r['rombel_nama'] && $status !== 'konflik') {
        $k = $this->kunciNama($r['rombel_nama']);
        if (!isset($rombelFile[$k])) {
          $cocok = null;
          foreach ($rombelSemester as $rb) {
            if ($this->kunciNama($rb->nama_rombel) === $k) {
              $cocok = $rb->id;
              break;
            }
          }
          $rombelFile[$k] = [
            'nama'          => $r['rombel_nama'],
            'jumlah'        => 0,
            'cocok_id'      => $cocok,
            'tingkat_tebakan' => $this->tebakTingkat($r['rombel_nama']),
          ];
        }
        $rombelFile[$k]['jumlah']++;
      }

      $barisHasil[] = [
        'baris'            => $r['baris'],
        'nama'             => $r['nama_siswa'],
        'nisn'             => $r['nisn'],
        'status'           => $status,
        'siswa_id'         => $siswaId,
        'alasan'           => $alasan,
        'peringatan'       => $peringatan,
        'perubahan'        => $perubahan,
        'perubahan_tampil' => $perubahanTampil,
        'rombel_nama'      => $r['rombel_nama'],
        'rombel_aksi'      => $rombelAksi,
        'rombel_dari'      => $rombelDari,
        'nipd'             => $r['nipd'],
        'sekolah_asal'     => $r['sekolah_asal'],
        'tingkat_tebakan'  => $this->tebakTingkat($r['rombel_nama'] ?? ''),
      ];
    }

    // Siswa aktif sekolah ini yang tidak muncul di file: laporan saja.
    $tidakDitemukan = [];
    foreach ($regPerSiswa as $sid => $reg) {
      if ($reg->status === 'aktif' && !isset($sudahCocok[$sid])) {
        $tidakDitemukan[] = [
          'nama' => Siswa::where('id', $sid)->value('nama_siswa'),
          'nis'  => $reg->nis,
        ];
      }
    }

    $ringkasan = ['baru' => 0, 'berubah' => 0, 'sama' => 0, 'konflik' => 0];
    foreach ($barisHasil as $b) {
      $ringkasan[$b['status']]++;
    }
    $ringkasan['total'] = count($barisHasil);
    $ringkasan['tidak_ditemukan'] = count($tidakDitemukan);

    return [
      'baris'           => $barisHasil,
      'ringkasan'       => $ringkasan,
      'tidak_ditemukan' => $tidakDitemukan,
      'rombel_file'     => array_values($rombelFile),
    ];
  }

...[truncated 17919 chars]
  /** Field tabel_siswa dari satu rekaman file (tanpa wilayah). */
  private function fieldDariRekaman(array $r): array
  {
    return [
      'nama_siswa'     => $r['nama_siswa'],
      'nik'            => $r['nik'],
      'jenis_kelamin'  => $r['jenis_kelamin'],
      'tempat_lahir'   => $r['tempat_lahir'],
      'tgl_lahir'      => $r['tgl_lahir'],
      'agama'          => $r['agama'],
      'alamat'         => $r['alamat'],
      'disabilitas'    => $r['disabilitas'],
      'no_hp'          => $r['no_hp'],
      'nama_ayah'      => $r['ayah']['nama'],
      'nik_ayah'       => $r['ayah']['nik'],
      'tahun_ayah'     => $r['ayah']['tahun'],
      'pekerjaan_ayah' => $r['ayah']['pekerjaan'],
      'nama_ibu'       => $r['ibu']['nama'],
      'nik_ibu'        => $r['ibu']['nik'],
      'tahun_ibu'      => $r['ibu']['tahun'],
      'pekerjaan_ibu'  => $r['ibu']['pekerjaan'],
      'nama_wali'      => $r['wali']['nama'],
      'nik_wali'       => $r['wali']['nik'],
      'tahun_wali'     => $r['wali']['tahun'],
      'pekerjaan_wali' => $r['wali']['pekerjaan'],
    ];
  }

  /**
   * Penyelesai kode wilayah Laravolt dari nama kecamatan/kelurahan
   * di file. Jangkarnya kabupaten sekolah (dari detail sekolah
   * semester ini). Gagal cocok = array kosong (teks alamat tetap
   * tersimpan lewat field alamat).
   */
  private function penyelesaiWilayah(int $sekolahId, int $semesterId): callable
  {
    $detail = SekolahDetail::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)->first();
    $regencyId = $detail?->regency_id;

    $districts = collect();
    if ($regencyId) {
      $districts = District::where('city_code', $regencyId)->get()
        ->keyBy(fn($d) => strtoupper(trim($d->name)));
    }
    $villageCache = [];

    return function (array $r) use ($districts, &$villageCache) {
      if (!$r['kecamatan'] || $districts->isEmpty()) {
        return [];
      }
      $district = $districts->get(strtoupper(trim($r['kecamatan'])));
      if (!$district) {
        return [];
      }
      $hasil = [
        'district_id' => $district->code,
        'regency_id'  => $district->city_code,
      ];
      $city = City::where('code', $district->city_code)->first();
      if ($city) {
        $hasil['province_id'] = $city->province_code;
      }
      if ($r['kelurahan']) {
        if (!isset($villageCache[$district->code])) {
          $villageCache[$district->code] = Village::where('district_code', $district->code)->get()
            ->keyBy(fn($v) => strtoupper(trim($v->name)));
        }
        $village = $villageCache[$district->code]->get(strtoupper(trim($r['kelurahan'])));
        if ($village) {
          $hasil['village_id'] = $village->code;
        }
      }
      return $hasil;
    };
  }

  /** Kunci pembanding nama rombel: huruf kecil, spasi tunggal. */
  private function kunciNama(string $nama): string
  {
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $nama)));
  }

  /** Tebakan tingkat dari nama rombel ("Kelas 2.A" -> 2). */
  private function tebakTingkat(?string $namaRombel): int
  {
    if ($namaRombel && preg_match('/\d+/', $namaRombel, $m)) {
      $n = (int) $m[0];
      if ($n >= 1 && $n <= 12) {
        return $n;
      }
    }
    return 1;
  }

  /** Daftar sekolah untuk pemilih Admin (label nama / NPSN). */
  private function daftarSekolah(): array
  {
    if (!Auth::user()->hasRole('Admin')) {
      return [];
    }
    return Sekolah::with('detailTerbaru')->orderBy('npsn')->get()
      ->map(fn($s) => [
        'id'    => $s->id,
        'label' => ($s->detailTerbaru?->nama_sekolah ?: 'Sekolah #' . $s->id) . ' (' . $s->npsn . ')',
      ])->all();
  }
}
