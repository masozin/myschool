<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MapelMapping;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\Siswa;
use App\Models\SiswaRegistrasi;
use App\Models\SekolahDetail;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Pengampu;
use App\Models\JadwalPelajaran;
use App\Models\JadwalPengaturan;
use App\Models\RaporKelasEkskul;
use App\Models\RaporKelasEkskulPeserta;
use App\Models\RaporKokuKelompok;
use App\Models\RaporKokuKelompokAnggota;
use App\Models\RaporPengaturan;
use App\Models\KalenderPendidikan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DataPeriodikController extends Controller
{
  /**
   * Menampilkan Form Salin Data.
   *
   * Pengguna memilih sendiri semester sumbernya (bawaan: semester
   * persis sebelum semester aktif) dan data apa saja yang disalin.
   * Semester sumber dibatasi hanya untuk semester sebelum semester
   * aktif: menyalin dari semester sesudahnya akan menutup
   * keanggotaan yang belum berjalan.
   */
  public function showCopyForm()
  {
    $user = Auth::user();

    if (!$user->ptk) {
      return redirect()->route('home')
        ->with('error', 'Halaman salin data periodik hanya untuk akun yang terhubung ke PTK (operator sekolah).');
    }

    $sekolahId        = $user->ptk->sekolah_id;
    $semesterSekarang = Semester::smtId();

    // Urutan kronologis semester: tahun awal tahun pelajaran,
    // lalu Ganjil sebelum Genap dalam tahun yang sama.
    $semuaSemester = Semester::all()
      ->sortBy(fn(Semester $s) => Semester::kunciKronologis($s))
      ->values();

    // Posisi semester aktif dalam urutan kronologis; semester
    // sesudahnya (termasuk yang aktif sendiri) bukan sumber salin.
    $posisiSekarang = $semuaSemester->search(
      fn(Semester $s) => (int) $s->id === (int) $semesterSekarang
    );
    if ($posisiSekarang === false) {
      $posisiSekarang = null;
    }

    $statusTarget = $semesterSekarang
      ? SekolahDetail::status($sekolahId, (int) $semesterSekarang)
      : ['hasDetail' => false, 'hasRombel' => false];

    $semesterAktifModel = $posisiSekarang !== null ? $semuaSemester[$posisiSekarang] : null;
    $tahunAktif   = $semesterAktifModel
      ? (int) substr((string) $semesterAktifModel->tahun_pelajaran, 0, 4)
      : null;
    $tingkatAkhir = $this->tingkatAkhirSekolah($sekolahId);

    // Kandidat semester sumber: semester sebelum semester aktif
    // yang punya detail sekolah atau rombel untuk sekolah ini.
    // Semester sesudah aktif tidak ditampilkan sama sekali.
    $sumber = [];

    foreach ($semuaSemester as $i => $smt) {
      if ($posisiSekarang !== null && $i >= $posisiSekarang) {
        continue;
      }

      // Jendela sumber: maksimal 1 tahun pelajaran di bawah semester
      // aktif — tahun pelajaran yang sama atau sebelumnya persis
      if ($tahunAktif !== null
        && (int) substr((string) $smt->tahun_pelajaran, 0, 4) < $tahunAktif - 1) {
        continue;
      }

      $detail = SekolahDetail::with(['province', 'regency', 'district', 'village'])
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', $smt->id)
        ->first();

      $rombels = Rombel::where('sekolah_id', $sekolahId)
        ->where('semester_id', $smt->id)
        ->orderBy('tingkat')
        ->orderBy('nama_rombel')
        ->get();

      if (!$detail && $rombels->isEmpty()) {
        continue;
      }

      $selisih = $tahunAktif !== null
        ? $tahunAktif - (int) substr((string) $smt->tahun_pelajaran, 0, 4)
        : 0;
      $naikKelas = $selisih > 0;

      $sumber[] = [
        'id'     => $smt->id,
        'label'  => $smt->tahun_pelajaran . ' — Semester ' . $smt->semester,
        'naik_kelas' => $naikKelas,
        'selisih' => $selisih,
        'detail' => $detail ? [
          'nama_sekolah'   => $detail->nama_sekolah,
          'kepala_sekolah' => $detail->kepala_sekolah,
          'nip'            => $detail->nip,
          'no_telp'        => $detail->no_telp,
          'alamat_sekolah' => $detail->alamat_sekolah,
          'wilayah'        => collect([
            $detail->village?->name,
            $detail->district?->name,
            $detail->regency?->name,
            $detail->province?->name,
          ])->filter()->implode(', '),
        ] : null,
        'rombel' => $rombels->map(function ($r) use ($naikKelas, $selisih, $tingkatAkhir) {
          $lulus = $naikKelas && $tingkatAkhir
            && (int) $r->tingkat + $selisih > $tingkatAkhir;
          return [
            'nama_rombel'    => $r->nama_rombel,
            'tingkat'        => $r->tingkat,
            'tingkat_baru'   => $naikKelas && !$lulus ? (int) $r->tingkat + $selisih : (int) $r->tingkat,
            'nama_baru'      => $naikKelas && !$lulus
              ? $this->namaNaikKelas($r->nama_rombel, (int) $r->tingkat, $selisih)
              : $r->nama_rombel,
            'lulus'          => (bool) $lulus,
            'jumlah_anggota' => $r->rombelAnggota()->whereHas('siswa.registrasiTerbaru', fn($q) => $q->where('status', 'aktif'))->count(),
          ];
        })->all(),
      ];
    }

    // Bawaan semester asal: semester persis sebelum semester aktif
    // (secara kronologis) yang punya data; bila tidak ada, kandidat
    // paling baru sebelum semester aktif yang punya data.
    $defaultAsalId = null;
    if ($posisiSekarang !== null && $posisiSekarang > 0) {
      $idSebelumnya = (int) $semuaSemester[$posisiSekarang - 1]->id;
      if (collect($sumber)->contains('id', $idSebelumnya)) {
        $defaultAsalId = $idSebelumnya;
      }
    }
    if (!$defaultAsalId && !empty($sumber)) {
      $defaultAsalId = $sumber[count($sumber) - 1]['id'];
    }

    return view('operator.copy_data_periodik', compact('sumber', 'defaultAsalId', 'statusTarget'));
  }

  /**
   * Eksekusi Salin Data dari Semester Pilihan Pengguna.
   *
   * Item yang disalin dipilih lewat checkbox `salin[]`:
   * detail (sekolah), rombel, anggota (siswa aktif di rombel sumber),
   * dan mapel (mapping tambahan milik sekolah).
   * Item yang sudah ada di semester tujuan dilewati, bukan ditimpa.
   */
  public function copyData(Request $request)
  {
    $request->validate([
      'semester_asal' => 'required|exists:tabel_semester,id',
      'salin'         => 'nullable|array',
      'salin.*'       => 'in:rombel,anggota,mapel,pengampu,jadwal,ekskul_koku,pengaturan_kaldik',
    ]);

    $user = Auth::user();

    if (!$user->ptk) {
      return back()->with('error', 'Akun Anda tidak terhubung ke PTK.');
    }

    $sekolahId        = $user->ptk->sekolah_id;
    $semesterSekarang = Semester::sessionSemesterId();
    $semesterLalu     = (int) $request->semester_asal;
    $pilihan          = $request->input('salin', []);

    if ($semesterLalu === $semesterSekarang) {
      return back()->with('error', 'Semester asal tidak boleh sama dengan semester aktif.');
    }

    // Anggota boleh disalin tanpa centang Rombel: anggota
    // disusulkan ke rombel padanan yang sudah ada di semester
    // tujuan (mis. rombel tersalin lebih dulu, anggotanya terlewat).

    $status         = SekolahDetail::status($sekolahId, $semesterSekarang);
    $semesterTarget = Semester::find($semesterSekarang);

    if ($semesterTarget && !$semesterTarget->is_active && !$semesterTarget->kunci_dibuka) {
      return back()->with('error', 'Semester tujuan terkunci — data tidak bisa disalin ke semester ini.');
    }

    // Penjaga sisi server (dropdown sudah menyaring, tapi request
    // bisa dibuat manual): sumber harus semester sebelum aktif.
    // Menyalin dari semester sesudah aktif akan menutup keanggotaan
    // siswa di semester yang belum berjalan.
    $semesterAsal = Semester::find($semesterLalu);
    if ($semesterAsal && $semesterTarget
      && Semester::kunciKronologis($semesterAsal) >= Semester::kunciKronologis($semesterTarget)) {
      return back()->with('error', 'Semester asal harus sebelum semester aktif. Semester yang sama dengan atau sesudah semester aktif tidak bisa dijadikan sumber salin.');
    }

    // Jendela sumber yang sama seperti di form: maksimal 1 tahun
    // pelajaran di bawah semester aktif
    $selisih = $semesterAsal && $semesterTarget
      ? (int) substr((string) $semesterTarget->tahun_pelajaran, 0, 4)
        - (int) substr((string) $semesterAsal->tahun_pelajaran, 0, 4)
      : 0;
    if ($selisih > 1) {
      return back()->with('error', 'Semester asal terlalu jauh: yang bisa disalin maksimal 1 tahun pelajaran di bawah semester aktif.');
    }

    // Nama kepala sekolah wajib diisi bila detail sekolah akan disalin
    if (!$status['hasDetail']) {
      $adaDetailSumber = SekolahDetail::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterLalu)
        ->exists();
      if ($adaDetailSumber) {
        $request->validate([
          'kepala_sekolah' => 'required|string|max:255',
        ], [
          'kepala_sekolah.required' => 'Nama kepala sekolah wajib diisi untuk detail sekolah semester ini.',
        ]);
      }
    }

    DB::beginTransaction();
    try {
      $hasil   = [];
      $catatan = [];

      // ── Detail sekolah: selalu disalin bila tujuan belum punya ────
      if ($status['hasDetail']) {
        $catatan[] = 'detail sekolah sudah ada di semester ini';
      } else {
        $oldDetail = SekolahDetail::where('sekolah_id', $sekolahId)
          ->where('semester_id', $semesterLalu)
          ->first();

        if (!$oldDetail) {
          $catatan[] = 'detail sekolah tidak ditemukan di semester asal';
        } else {
          $data = $oldDetail->toArray();
          unset($data['id'], $data['created_at'], $data['updated_at']);
          $data['sekolah_id']  = $sekolahId;
          $data['semester_id'] = $semesterSekarang;
          // Nama kepala sekolah mengikuti isian form (wajib diisi di form)
          $data['kepala_sekolah'] = $request->input('kepala_sekolah')
            ?: $oldDetail->kepala_sekolah;
          SekolahDetail::create($data);
          $hasil[] = 'detail sekolah';
        }
      }

      // ── Rombel ──────────────────────────────────────────────────────
      // Rombel yang belum ada tetap disalin walau sebagian sudah ada
      // di semester tujuan (mis. dibuat manual lebih dulu); yang
      // sudah ada dilewati, tidak ditimpa, dan tetap dipetakan agar
      // anggota/pengampu/jadwal bisa menempel padanya.
      $petaRombel  = []; // id rombel lama => id rombel baru/padanan
      $rombelLulus = []; // id rombel tingkat akhir yang tidak disalin
      if (in_array('rombel', $pilihan)) {
        $oldRombels = Rombel::where('sekolah_id', $sekolahId)
          ->where('semester_id', $semesterLalu)
          ->get();

        if ($oldRombels->isEmpty()) {
          $catatan[] = 'rombel tidak ditemukan di semester asal';
        } else {
          $naikKelas = $selisih > 0;
          $tingkatAkhirSumber = $naikKelas ? $this->tingkatAkhirSekolah($sekolahId) : null;
          $namaTakBerubah = [];
          $tersalinRombel = 0;
          $sudahAdaRombel = 0;
          $gandaRombel = 0;

          $rombelTujuan = Rombel::where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterSekarang)
            ->get();

          foreach ($oldRombels as $rombel) {
            if ($naikKelas && $tingkatAkhirSumber && (int) $rombel->tingkat + $selisih > $tingkatAkhirSumber) {
              $rombelLulus[] = $rombel->id;
              continue;
            }

            $tingkatBaru = $naikKelas ? (int) $rombel->tingkat + $selisih : (int) $rombel->tingkat;
            $namaBaru = $naikKelas
              ? $this->namaNaikKelas($rombel->nama_rombel, (int) $rombel->tingkat, $selisih)
              : $rombel->nama_rombel;

            $cocok = $rombelTujuan->filter(
              fn($r) => (int) $r->tingkat === $tingkatBaru && $r->nama_rombel === $namaBaru
            );
            if ($cocok->count() === 1) {
              $petaRombel[$rombel->id] = $cocok->first()->id;
              $sudahAdaRombel++;
              continue;
            }
            if ($cocok->count() > 1) {
              $gandaRombel++;
              continue;
            }

            $data = $rombel->toArray();
            unset($data['id'], $data['created_at'], $data['updated_at'], $data['deleted_at']);
            $data['sekolah_id']  = $sekolahId;
            $data['semester_id'] = $semesterSekarang;
            $data['tingkat']     = $tingkatBaru;
            $data['nama_rombel'] = $namaBaru;
            if ($naikKelas && $namaBaru === $rombel->nama_rombel) {
              $namaTakBerubah[] = $rombel->nama_rombel;
            }

            $baru = Rombel::create($data);
            $petaRombel[$rombel->id] = $baru->id;
            $rombelTujuan->push($baru);
            $tersalinRombel++;
          }

          if ($tersalinRombel) {
            $hasil[] = $tersalinRombel . ' rombel' . ($naikKelas ? ' (naik ' . $selisih . ' tingkat)' : '');
          }
          if ($sudahAdaRombel) {
            $catatan[] = $sudahAdaRombel . ' rombel sudah ada di semester ini (dilewati, tidak ditimpa)';
          }
          if ($gandaRombel) {
            $catatan[] = $gandaRombel . ' rombel dilewati (nama dan tingkatnya ganda di semester ini — rapikan dulu)';
          }
          if (!empty($rombelLulus)) {
            $catatan[] = count($rombelLulus) . ' rombel tingkat akhir tidak disalin (siswa lulus)';
          }
          if ($naikKelas && !$tingkatAkhirSumber) {
            $catatan[] = 'tingkat akhir jenjang ini tidak dikenal — semua rombel dinaikkan tanpa pengecualian kelas akhir';
          }
          if (!empty($namaTakBerubah)) {
            $catatan[] = 'nama rombel berikut tidak berubah otomatis (sesuaikan manual): ' . implode(', ', $namaTakBerubah);
          }
        }
      }

      // Peta padanan lengkap (baru dibuat + yang sudah ada) dipakai
      // anggota dan pilihan baru di bawah.
      $petaPadanan = $this->petaRombelPadanan($sekolahId, $semesterLalu, $semesterSekarang, $selisih, $petaRombel);

      // ── Anggota rombel (yang registrasinya masih aktif) ────
      // Anggota disusulkan ke rombel padanan yang sudah ada di
      // semester tujuan, jadi centang ini tetap berguna walau
      // rombelnya tersalin pada putaran sebelumnya. Yang sudah
      // menjadi anggota rombel padanannya dilewati; yang sudah
      // berada di rombel lain TIDAK dipindahkan, hanya dilaporkan.
      if (in_array('anggota', $pilihan)) {
        $rombelAsal = Rombel::where('sekolah_id', $sekolahId)
          ->where('semester_id', $semesterLalu)
          ->pluck('id');

        if ($rombelAsal->isEmpty()) {
          $catatan[] = 'anggota tidak disalin karena rombel tidak ditemukan di semester asal';
        } else {
          $tersalin = 0;
          $sudahAnggota = 0;
          $diRombelLain = 0;
          $tanpaPadanan = 0;

          foreach ($rombelAsal as $rombelLamaId) {
            $anggotaAktif = RombelAnggota::where('rombel_id', $rombelLamaId)
              ->whereHas('siswa.registrasiTerbaru', fn($q) => $q->where('sekolah_id', $sekolahId)->where('status', 'aktif'))
              ->get();

            $rombelBaruId = $petaPadanan[$rombelLamaId] ?? null;
            if (!$rombelBaruId) {
              $tanpaPadanan += $anggotaAktif->count();
              continue;
            }

            foreach ($anggotaAktif as $anggota) {
              $sudahAda = RombelAnggota::where('siswa_id', $anggota->siswa_id)
                ->where('semester_id', $semesterSekarang)
                ->where('sekolah_id', $sekolahId)
                ->first();

              if ($sudahAda) {
                if ((int) $sudahAda->rombel_id === (int) $rombelBaruId) {
                  $sudahAnggota++;
                } else {
                  $diRombelLain++;
                }
                continue;
              }

              RombelAnggota::create([
                'siswa_id'    => $anggota->siswa_id,
                'rombel_id'   => $rombelBaruId,
                'semester_id' => $semesterSekarang,
                'sekolah_id'  => $sekolahId,
              ]);

              $tersalin++;
            }
          }

          if ($tersalin) {
            $hasil[] = $tersalin . ' anggota rombel';
          }
          if ($sudahAnggota) {
            $catatan[] = $sudahAnggota . ' anggota dilewati (sudah menjadi anggota rombel padanannya)';
          }
          if ($diRombelLain) {
            $catatan[] = $diRombelLain . ' anggota dilewati (sudah berada di rombel lain semester ini — tidak dipindahkan)';
          }
          if ($tanpaPadanan) {
            $catatan[] = $tanpaPadanan . ' anggota dilewati (rombel padanannya tidak ada di semester ini — centang juga Rombel)';
          }
        }
      }

      // ── Mapping mapel tambahan ───────────────────────────────────
      // Mapel lokal sekolah disalin dari semester asal; yang sudah
      // berlaku di semester ini (sebagai pokok atau tambahan)
      // dilewati. Mapel pokok adalah urusan Admin (salin semester
      // di halaman mapping), tidak disalin di sini.
      if (in_array('mapel', $pilihan)) {
        $tambahanAsal = MapelMapping::where('sekolah_id', $sekolahId)
          ->where('jenis', 'tambahan')
          ->where('semester_id', $semesterLalu)
          ->orderBy('urutan')
          ->get();

        $tersalinMapel = 0;

        foreach ($tambahanAsal as $m) {
          $sudahAda = MapelMapping::where('mapel_master_id', $m->mapel_master_id)
            ->where('jenjang', $m->jenjang)
            ->where('tingkat', $m->tingkat)
            ->where('semester_id', $semesterSekarang)
            ->when($m->kurikulum_id !== null, fn($q) => $q->where(
              fn($q2) => $q2->whereNull('kurikulum_id')->orWhere('kurikulum_id', $m->kurikulum_id)
            ))
            ->where(function ($q) use ($sekolahId) {
              $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId);
            })
            ->exists();

          if ($sudahAda) {
            continue;
          }

          MapelMapping::create([
            'mapel_master_id'   => $m->mapel_master_id,
            'mapel_kelompok_id' => $m->mapel_kelompok_id,
            'jenjang'           => $m->jenjang,
            'tingkat'           => $m->tingkat,
            'semester_id'       => $semesterSekarang,
            'kurikulum_id'      => $m->kurikulum_id,
            'jenis'             => 'tambahan',
            'sekolah_id'        => $sekolahId,
            'urutan'            => $m->urutan,
            'is_aktif'          => $m->is_aktif,
          ]);
          $tersalinMapel++;
        }

        if ($tersalinMapel) {
          $hasil[] = $tersalinMapel . ' mapping mapel tambahan';
        } elseif ($tambahanAsal->isNotEmpty()) {
          $catatan[] = 'mapping mapel tambahan sudah lengkap di semester ini';
        }
      }


      // ── Pilihan baru: pengampu, jadwal, ekskul/kokurikuler,
      // pengaturan rapor & kaldik ────────────────────────────────
      // Urutan: rombel+anggota+mapel di atas sudah jalan, jadi
      // pengampu menempel rombel padanan dan mapping semester ini,
      // jadwal menempel pengampu padanan, peserta ekskul/anggota
      // kokurikuler menempel anggota rombel semester ini.
      $pilihanBaru = array_intersect($pilihan, ['pengampu', 'jadwal', 'ekskul_koku', 'pengaturan_kaldik']);
      if (!empty($pilihanBaru)) {
        $petaPengampu = [];

        if (in_array('pengampu', $pilihan)) {
          [$h, $c, $petaPengampu] = $this->salinPengampu($sekolahId, $semesterLalu, $semesterSekarang, $petaPadanan);
          if ($h) $hasil[] = $h;
          $catatan = array_merge($catatan, $c);
        }
        if (in_array('jadwal', $pilihan)) {
          [$h, $c] = $this->salinJadwal($sekolahId, $semesterLalu, $semesterSekarang, $petaPadanan, $petaPengampu);
          if ($h) $hasil[] = $h;
          $catatan = array_merge($catatan, $c);
        }
        if (in_array('ekskul_koku', $pilihan)) {
          [$h, $c] = $this->salinEkskulKoku($sekolahId, $semesterLalu, $semesterSekarang, $petaPadanan);
          if ($h) $hasil[] = $h;
          $catatan = array_merge($catatan, $c);
        }
        if (in_array('pengaturan_kaldik', $pilihan)) {
          [$h, $c] = $this->salinPengaturanKaldik($sekolahId, $semesterLalu, $semesterSekarang, $semesterAsal, $semesterTarget);
          if ($h) $hasil[] = $h;
          $catatan = array_merge($catatan, $c);
        }
      }

      // ── Kelulusan otomatis kelas akhir ────────────────────────────
      // Berjalan bersama penyalinan rombel pada salin lintas tahun
      // pelajaran — tidak tergantung centang anggota rombel. Siswa di
      // rombel sumber yang tingkatnya melewati tingkat akhir setelah
      // kenaikan diluluskan penuh seperti jalur registrasi(): registrasi
      // ditutup sebagai lulus per akhir semester sumber dan status
      // siswa disinkronkan. Keanggotaan rombel tidak disentuh.
      if ($selisih >= 1 && in_array('rombel', $pilihan)) {
        $tingkatAkhirLulus = $this->tingkatAkhirSekolah($sekolahId);

        if ($tingkatAkhirLulus) {
          $tanggalLulus = $semesterAsal?->tanggal_selesai?->format('Y-m-d')
            ?? now()->toDateString();

          $calonLulus = RombelAnggota::where('semester_id', $semesterLalu)
            ->whereHas('rombel', fn($q) => $q
              ->where('sekolah_id', $sekolahId)
              ->where('tingkat', '>', $tingkatAkhirLulus - $selisih))
            ->pluck('siswa_id')
            ->unique();

          $jumlahLulus = 0;
          foreach ($calonLulus as $siswaId) {
            $registrasi = SiswaRegistrasi::where('siswa_id', $siswaId)
              ->where('sekolah_id', $sekolahId)
              ->where('status', 'aktif')
              ->latest('id')
              ->first();

            if (!$registrasi) {
              continue;
            }

            $registrasi->update([
              'status'         => 'lulus',
              'tanggal_keluar' => $tanggalLulus,
              'alasan'         => 'Lulus otomatis saat salin data periodik',
            ]);

            Siswa::where('id', $siswaId)->update(['status' => 'lulus']);

            $jumlahLulus++;
          }

          if ($jumlahLulus) {
            $hasil[] = $jumlahLulus . ' siswa kelas akhir diluluskan otomatis';
          }
        } else {
          $catatan[] = 'kelulusan otomatis dilewati: tingkat akhir jenjang ini tidak dikenal';
        }
      }

      DB::commit();
    } catch (\Exception $e) {
      DB::rollBack();
      return back()->with('error', 'Gagal menyalin data: ' . $e->getMessage());
    }

    // Redirect dilakukan di luar try/catch: kegagalan menyusun redirect
    // tidak boleh dilaporkan seolah-olah penyalinan datanya yang gagal.
    if (empty($hasil)) {
      return back()->with('error', 'Tidak ada data yang disalin. ' . implode('; ', $catatan) . '.');
    }

    $pesan = 'Data berhasil disalin ke semester ini: ' . implode(', ', $hasil) . '.';
    if (!empty($catatan)) {
      $pesan .= ' Catatan: ' . implode('; ', $catatan) . '.';
    }

    return redirect()->route('home')->with('success', $pesan);
  }

  /**
   * Peta rombel semester asal ke rombel padanannya di semester
   * tujuan: hasil salin rombel yang baru dibuat lebih dulu, lalu
   * rombel tujuan yang sudah ada dengan tingkat dan nama yang
   * sama (sesudah penyesuaian naik kelas). Rombel tingkat akhir
   * lintas tahun tidak punya padanan.
   */
  private function petaRombelPadanan(int $sekolahId, int $semesterAsal, int $semesterTujuan, int $selisih, array $petaBaru): array
  {
    $peta = $petaBaru;
    $naikKelas = $selisih > 0;
    $tingkatAkhir = $naikKelas ? $this->tingkatAkhirSekolah($sekolahId) : null;

    $rombelTujuan = Rombel::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterTujuan)
      ->get();

    foreach (Rombel::where('sekolah_id', $sekolahId)->where('semester_id', $semesterAsal)->get() as $lama) {
      if (isset($peta[$lama->id])) {
        continue;
      }
      if ($naikKelas && $tingkatAkhir && (int) $lama->tingkat + $selisih > $tingkatAkhir) {
        continue;
      }
      $tingkatBaru = $naikKelas ? (int) $lama->tingkat + $selisih : (int) $lama->tingkat;
      $namaBaru = $naikKelas
        ? $this->namaNaikKelas($lama->nama_rombel, (int) $lama->tingkat, $selisih)
        : $lama->nama_rombel;

      $cocok = $rombelTujuan->filter(
        fn($r) => (int) $r->tingkat === $tingkatBaru && $r->nama_rombel === $namaBaru
      );
      if ($cocok->count() === 1) {
        $peta[$lama->id] = $cocok->first()->id;
      }
    }

    return $peta;
  }

  /** Mapping padanan di semester tujuan untuk satu pengampu asal. */
  private function mappingPadanan(Pengampu $pengampu, Rombel $rombelTujuan, int $sekolahId, int $semesterTujuan): ?MapelMapping
  {
    $asal = $pengampu->mapping;
    if (!$asal) {
      return null;
    }

    return MapelMapping::where('semester_id', $semesterTujuan)
      ->where('mapel_master_id', $asal->mapel_master_id)
      ->where('jenjang', $asal->jenjang)
      ->where('tingkat', $rombelTujuan->tingkat)
      ->where(fn($q) => $q->whereNull('sekolah_id')->orWhere('sekolah_id', $sekolahId))
      ->where(fn($q) => $q->whereNull('kurikulum_id')
        ->orWhere('kurikulum_id', $asal->kurikulum_id)
        ->orWhere('kurikulum_id', $rombelTujuan->kurikulum_id))
      ->orderByRaw('CASE WHEN sekolah_id IS NULL THEN 1 ELSE 0 END')
      ->orderByRaw('CASE WHEN kurikulum_id IS NULL THEN 1 ELSE 0 END')
      ->first();
  }

  /**
   * Salin pengampu: guru, mapel (lewat mapping padanan semester
   * tujuan), cabang terpilih, dan target jam ikut. dapodik_id
   * (pembelajaran Dapodik) TIDAK disalin — pembelajaran per
   * semester, dihubungkan lagi lewat sinkron. Pengampu yang
   * sudah ada di tujuan tidak ditimpa, tetapi tetap dipetakan
   * agar jadwal bisa menempel padanya.
   */
  private function salinPengampu(int $sekolahId, int $semesterAsal, int $semesterTujuan, array $petaRombel): array
  {
    $asal = Pengampu::with('mapping')
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAsal)
      ->get();

    if ($asal->isEmpty()) {
      return [null, ['pengampu tidak ditemukan di semester asal'], []];
    }

    $rombelTujuan = Rombel::whereIn('id', array_values($petaRombel))->get()->keyBy('id');
    $tersalin = 0;
    $sudahAda = 0;
    $tanpaRombel = 0;
    $tanpaMapping = 0;
    $peta = [];

    foreach ($asal as $pengampu) {
      $rombelBaruId = $petaRombel[$pengampu->rombel_id] ?? null;
      if (!$rombelBaruId || !$rombelTujuan->has($rombelBaruId)) {
        $tanpaRombel++;
        continue;
      }

      $mapping = $this->mappingPadanan($pengampu, $rombelTujuan[$rombelBaruId], $sekolahId, $semesterTujuan);
      if (!$mapping) {
        $tanpaMapping++;
        continue;
      }

      $ada = Pengampu::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterTujuan)
        ->where('rombel_id', $rombelBaruId)
        ->where('mapel_mapping_id', $mapping->id)
        ->first();

      if ($ada) {
        $sudahAda++;
        $peta[$pengampu->id] = $ada->id;
        continue;
      }

      $baru = Pengampu::create([
        'dapodik_id'        => null,
        'sekolah_id'        => $sekolahId,
        'semester_id'       => $semesterTujuan,
        'rombel_id'         => $rombelBaruId,
        'mapel_mapping_id'  => $mapping->id,
        'cabang_master_id'  => $pengampu->cabang_master_id,
        'cabang_terpilih_id' => $pengampu->cabang_terpilih_id,
        'ptk_id'            => $pengampu->ptk_id,
        'target_jam'        => $pengampu->target_jam,
      ]);
      $peta[$pengampu->id] = $baru->id;
      $tersalin++;
    }

    $catatan = [];
    if ($sudahAda) {
      $catatan[] = $sudahAda . ' pengampu sudah ada di semester ini (tidak ditimpa)';
    }
    if ($tanpaRombel) {
      $catatan[] = $tanpaRombel . ' pengampu dilewati (rombel padanannya tidak ada di semester ini)';
    }
    if ($tanpaMapping) {
      $catatan[] = $tanpaMapping . ' pengampu dilewati (mapping mapelnya belum ada di semester ini — salin mapping mapel pokok oleh Admin dan mapel tambahan lebih dulu)';
    }

    return [$tersalin ? $tersalin . ' pengampu' : null, $catatan, $peta];
  }

  /**
   * Salin jadwal beserta model jamnya. Model jam yang sudah ada
   * (nama dan rentang tingkat sama) dipakai lagi, tidak digandakan.
   * Kotak jadwal yang sudah terisi di tujuan dilewati.
   */
  private function salinJadwal(int $sekolahId, int $semesterAsal, int $semesterTujuan, array $petaRombel, array $petaPengampu): array
  {
    $catatan = [];

    // Model jam (pengaturan jadwal) lebih dulu
    $petaModel = [];
    $modelTersalin = 0;
    foreach (JadwalPengaturan::where('sekolah_id', $sekolahId)->where('semester_id', $semesterAsal)->get() as $model) {
      $ada = JadwalPengaturan::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterTujuan)
        ->where('nama', $model->nama)
        ->first();
      if ($ada) {
        $petaModel[$model->id] = $ada->id;
        continue;
      }
      $baru = $model->replicate();
      $baru->semester_id = $semesterTujuan;
      $baru->save();
      $petaModel[$model->id] = $baru->id;
      $modelTersalin++;
    }

    // Rombel tujuan menunjuk model padanannya bila belum menunjuk
    // model semester ini
    foreach ($petaRombel as $lamaId => $baruId) {
      $lama = Rombel::find($lamaId);
      $baru = Rombel::find($baruId);
      if (!$lama || !$baru || !$lama->jadwal_pengaturan_id || !isset($petaModel[$lama->jadwal_pengaturan_id])) {
        continue;
      }
      $modelSekarang = $baru->jadwal_pengaturan_id
        ? JadwalPengaturan::find($baru->jadwal_pengaturan_id)
        : null;
      if (!$modelSekarang || (int) $modelSekarang->semester_id !== $semesterTujuan) {
        $baru->update(['jadwal_pengaturan_id' => $petaModel[$lama->jadwal_pengaturan_id]]);
      }
    }

    $jadwalAsal = JadwalPelajaran::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAsal)
      ->get();

    if ($jadwalAsal->isEmpty() && !$modelTersalin) {
      return [null, ['jadwal tidak ditemukan di semester asal']];
    }

    $tersalin = 0;
    $bentrok = 0;
    $tanpaPadanan = 0;

    foreach ($jadwalAsal as $jadwal) {
      $rombelBaruId = $petaRombel[$jadwal->rombel_id] ?? null;
      if (!$rombelBaruId) {
        $tanpaPadanan++;
        continue;
      }

      $pengampuBaruId = null;
      if ($jadwal->pengampu_id) {
        $pengampuBaruId = $petaPengampu[$jadwal->pengampu_id] ?? null;
        if (!$pengampuBaruId) {
          // Pengampu tidak ikut disalin: cari padanannya yang
          // sudah ada di semester tujuan
          $pengampuAsal = Pengampu::with('mapping')->find($jadwal->pengampu_id);
          $rombelTujuan = Rombel::find($rombelBaruId);
          $mapping = ($pengampuAsal && $rombelTujuan)
            ? $this->mappingPadanan($pengampuAsal, $rombelTujuan, $sekolahId, $semesterTujuan)
            : null;
          $pengampuBaruId = $mapping
            ? Pengampu::where('sekolah_id', $sekolahId)
              ->where('semester_id', $semesterTujuan)
              ->where('rombel_id', $rombelBaruId)
              ->where('mapel_mapping_id', $mapping->id)
              ->value('id')
            : null;
        }
        if (!$pengampuBaruId) {
          $tanpaPadanan++;
          continue;
        }
      }

      $sudahAda = JadwalPelajaran::where('rombel_id', $rombelBaruId)
        ->where('semester_id', $semesterTujuan)
        ->where('hari', $jadwal->hari)
        ->where('jam_ke', $jadwal->jam_ke)
        ->exists();
      if ($sudahAda) {
        $bentrok++;
        continue;
      }

      JadwalPelajaran::create([
        'sekolah_id'    => $sekolahId,
        'semester_id'   => $semesterTujuan,
        'rombel_id'     => $rombelBaruId,
        'pengampu_id'   => $pengampuBaruId,
        'nama_kegiatan' => $jadwal->nama_kegiatan,
        'pembina_id'    => $jadwal->pembina_id,
        'hari'          => $jadwal->hari,
        'jam_ke'        => $jadwal->jam_ke,
      ]);
      $tersalin++;
    }

    if ($bentrok) {
      $catatan[] = $bentrok . ' kotak jadwal dilewati (sudah terisi di semester ini)';
    }
    if ($tanpaPadanan) {
      $catatan[] = $tanpaPadanan . ' kotak jadwal dilewati (rombel atau pengampu padanannya tidak ada — centang juga Pengampu)';
    }

    $hasil = [];
    if ($tersalin) {
      $hasil[] = $tersalin . ' kotak jadwal';
    }
    if ($modelTersalin) {
      $hasil[] = $modelTersalin . ' model jam jadwal';
    }

    return [$hasil ? implode(' dan ', $hasil) : null, $catatan];
  }

  /** Anggota rombel semester tujuan untuk satu siswa, bila ada. */
  private function anggotaTujuan(int $siswaId, int $sekolahId, int $semesterTujuan): ?int
  {
    return RombelAnggota::where('siswa_id', $siswaId)
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterTujuan)
      ->value('id');
  }

  /**
   * Salin kelas ekskul (pembina + peserta aktif) dan kelompok
   * kokurikuler (koordinator + anggota). Tema, dimensi,
   * kegiatan, nilai, dan deskripsi kokurikuler mulai baru.
   * Kelas/kelompok yang sudah ada dipakai lagi dan hanya
   * peserta/anggota yang belum ada yang ditambahkan.
   */
  private function salinEkskulKoku(int $sekolahId, int $semesterAsal, int $semesterTujuan, array $petaRombel): array
  {
    $hasil = [];
    $catatan = [];

    // ── Kelas ekskul ──
    $kelasAsal = RaporKelasEkskul::with('peserta.anggotaRombel')
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAsal)
      ->get();

    $kelasTersalin = 0;
    $pesertaTersalin = 0;
    $pesertaDilewati = 0;
    $kelasTanpaRombel = 0;

    foreach ($kelasAsal as $kelas) {
      $rombelBaruId = $petaRombel[$kelas->rombel_id] ?? null;
      if (!$rombelBaruId) {
        $kelasTanpaRombel++;
        continue;
      }

      $tujuan = RaporKelasEkskul::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterTujuan)
        ->where('rombel_id', $rombelBaruId)
        ->where('ekskul_id', $kelas->ekskul_id)
        ->where('nama', $kelas->nama)
        ->first();

      if (!$tujuan) {
        $tujuan = RaporKelasEkskul::create([
          'sekolah_id'     => $sekolahId,
          'semester_id'    => $semesterTujuan,
          'ekskul_id'      => $kelas->ekskul_id,
          'rombel_id'      => $rombelBaruId,
          'nama'           => $kelas->nama,
          'pembina_ptk_id' => $kelas->pembina_ptk_id,
          'sk'             => $kelas->sk,
          'jam_per_minggu' => $kelas->jam_per_minggu,
        ]);
        $kelasTersalin++;
      }

      foreach ($kelas->peserta as $peserta) {
        $siswaId = $peserta->anggotaRombel?->siswa_id;
        $anggotaBaruId = $siswaId ? $this->anggotaTujuan($siswaId, $sekolahId, $semesterTujuan) : null;
        if (!$anggotaBaruId) {
          $pesertaDilewati++;
          continue;
        }
        $ada = RaporKelasEkskulPeserta::where('kelas_ekskul_id', $tujuan->id)
          ->where('anggota_rombel_id', $anggotaBaruId)
          ->exists();
        if (!$ada) {
          RaporKelasEkskulPeserta::create([
            'kelas_ekskul_id'   => $tujuan->id,
            'anggota_rombel_id' => $anggotaBaruId,
          ]);
          $pesertaTersalin++;
        }
      }
    }

    if ($kelasTersalin) {
      $hasil[] = $kelasTersalin . ' kelas ekskul';
    }
    if ($pesertaTersalin) {
      $hasil[] = $pesertaTersalin . ' peserta ekskul';
    }
    if ($kelasAsal->isEmpty()) {
      $catatan[] = 'kelas ekskul tidak ditemukan di semester asal';
    }
    if ($kelasTanpaRombel) {
      $catatan[] = $kelasTanpaRombel . ' kelas ekskul dilewati (rombel padanannya tidak ada)';
    }
    if ($pesertaDilewati) {
      $catatan[] = $pesertaDilewati . ' peserta ekskul dilewati (belum menjadi anggota rombel semester ini)';
    }

    // ── Kelompok kokurikuler ──
    $kelompokAsal = RaporKokuKelompok::with('anggota.anggotaRombel')
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterAsal)
      ->get();

    $kelompokTersalin = 0;
    $anggotaTersalin = 0;
    $anggotaDilewati = 0;

    foreach ($kelompokAsal as $kelompok) {
      $tujuan = RaporKokuKelompok::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterTujuan)
        ->where('nama', $kelompok->nama)
        ->where('koordinator_ptk_id', $kelompok->koordinator_ptk_id)
        ->first();

      if (!$tujuan) {
        $tujuan = RaporKokuKelompok::create([
          'sekolah_id'         => $sekolahId,
          'semester_id'        => $semesterTujuan,
          'nama'               => $kelompok->nama,
          'koordinator_ptk_id' => $kelompok->koordinator_ptk_id,
        ]);
        $kelompokTersalin++;
      }

      foreach ($kelompok->anggota as $anggota) {
        $siswaId = $anggota->anggotaRombel?->siswa_id;
        $anggotaBaruId = $siswaId ? $this->anggotaTujuan($siswaId, $sekolahId, $semesterTujuan) : null;
        if (!$anggotaBaruId) {
          $anggotaDilewati++;
          continue;
        }
        $ada = RaporKokuKelompokAnggota::where('kelompok_id', $tujuan->id)
          ->where('anggota_rombel_id', $anggotaBaruId)
          ->exists();
        if (!$ada) {
          RaporKokuKelompokAnggota::create([
            'kelompok_id'       => $tujuan->id,
            'anggota_rombel_id' => $anggotaBaruId,
          ]);
          $anggotaTersalin++;
        }
      }
    }

    if ($kelompokTersalin) {
      $hasil[] = $kelompokTersalin . ' kelompok kokurikuler';
    }
    if ($anggotaTersalin) {
      $hasil[] = $anggotaTersalin . ' anggota kokurikuler';
    }
    if ($kelompokAsal->isEmpty()) {
      $catatan[] = 'kelompok kokurikuler tidak ditemukan di semester asal';
    }
    if ($anggotaDilewati) {
      $catatan[] = $anggotaDilewati . ' anggota kokurikuler dilewati (belum menjadi anggota rombel semester ini)';
    }

    return [$hasil ? implode(', ', $hasil) : null, $catatan];
  }

  /**
   * Salin pengaturan rapor (bobot, tempat, dan tanggal sebagai
   * titik awal — tanggalnya wajib disesuaikan operator) dan
   * periksa kaldik. Kaldik terikat tanggal: libur semester asal
   * tidak berlaku di semester tujuan, jadi yang disalin hanya
   * agenda khusus sekolah yang tanggalnya memang jatuh di
   * rentang semester tujuan; selain itu dilaporkan alasannya.
   */
  private function salinPengaturanKaldik(int $sekolahId, int $semesterAsal, int $semesterTujuan, ?Semester $asal, ?Semester $tujuan): array
  {
    $hasil = [];
    $catatan = [];

    $adaPengaturan = RaporPengaturan::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterTujuan)
      ->exists();
    if ($adaPengaturan) {
      $catatan[] = 'pengaturan rapor sudah ada di semester ini (tidak ditimpa)';
    } else {
      $lama = RaporPengaturan::where('sekolah_id', $sekolahId)
        ->where('semester_id', $semesterAsal)
        ->first();
      if (!$lama) {
        $catatan[] = 'pengaturan rapor tidak ditemukan di semester asal';
      } else {
        RaporPengaturan::create([
          'sekolah_id'     => $sekolahId,
          'semester_id'    => $semesterTujuan,
          'bobot_formatif' => $lama->bobot_formatif,
          'bobot_sumatif'  => $lama->bobot_sumatif,
          'tanggal_rapor'  => $lama->tanggal_rapor,
          'tempat'         => $lama->tempat,
        ]);
        $hasil[] = 'pengaturan rapor (tanggal rapornya sesuaikan dengan semester ini)';
      }
    }

    // Kaldik: agenda yang berlaku untuk sekolah ini di semester
    // tujuan (umum dari Admin + khusus sekolah)
    $mulai = $tujuan?->tanggal_mulai;
    $selesai = $tujuan?->tanggal_selesai;
    $kaldikTujuan = ($mulai && $selesai)
      ? KalenderPendidikan::untukSekolah($sekolahId)
        ->where('tahun_pelajaran', $tujuan->tahun_pelajaran)
        ->where('jenis_semester', $tujuan->semester)
        ->count()
      : 0;

    if ($kaldikTujuan > 0) {
      $catatan[] = 'kaldik semester ini sudah terisi (' . $kaldikTujuan . ' agenda) — tidak disalin ulang';
    } elseif ($mulai && $selesai) {
      // Agenda khusus sekolah bertanggal di rentang tujuan tetapi
      // masih berlabel semester asal: salin dengan label tujuan
      $calon = KalenderPendidikan::where('sekolah_id', $sekolahId)
        ->whereBetween('tanggal_mulai', [$mulai, $selesai])
        ->get();
      $tersalin = 0;
      foreach ($calon as $agenda) {
        if ($agenda->tahun_pelajaran === $tujuan->tahun_pelajaran
          && $agenda->jenis_semester === $tujuan->semester) {
          continue;
        }
        $baru = $agenda->replicate();
        $baru->tahun_pelajaran = $tujuan->tahun_pelajaran;
        $baru->jenis_semester = $tujuan->semester;
        $baru->save();
        $tersalin++;
      }
      if ($tersalin) {
        $hasil[] = $tersalin . ' agenda kaldik';
      } else {
        $catatan[] = 'kaldik tidak disalin: tanggal libur semester asal tidak berlaku di semester ini — isi kaldik semester ini dari menu Kalender Pendidikan';
      }
    } else {
      $catatan[] = 'kaldik tidak disalin: rentang tanggal semester ini belum terisi';
    }

    return [$hasil ? implode(', ', $hasil) : null, $catatan];
  }

  /**
   * Tingkat akhir per jenjang sekolah (peta yang sama seperti yang
   * dipakai modul SKHU): SD 6, SMP 9, SMA/SMK 12. Null bila jenjang
   * tidak dikenal — mode naik kelas lalu menaikkan semua rombel
   * tanpa pengecualian kelas akhir.
   */
  private function tingkatAkhirSekolah(int $sekolahId): ?int
  {
    $peta    = ['SD' => 6, 'SMP' => 9, 'SMA' => 12, 'SMK' => 12];
    $jenjang = strtoupper((string) (Sekolah::find($sekolahId)?->jenjang ?? ''));

    return $peta[$jenjang] ?? null;
  }

  /**
   * Sesuaikan nama rombel saat naik kelas: ganti angka tingkat yang
   * berdiri sebagai token tersendiri, mis. "Kelas 5A" -> "Kelas 6A",
   * "1.A" -> "2.A", "Kelas 10" -> "Kelas 11". Nama tanpa angka
   * tingkat yang jelas dikembalikan apa adanya.
   */
  private function namaNaikKelas(string $nama, int $tingkatLama, int $selisih = 1): string
  {
    $hasil = preg_replace(
      '/(?<!\d)' . $tingkatLama . '(?!\d)/',
      (string) ($tingkatLama + $selisih),
      $nama,
      1
    );

    return $hasil ?? $nama;
  }
}
