<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\KonteksSekolah;
use App\Models\Siswa;
use App\Support\KonteksSekolah as Konteks;
use App\Models\Rombel;
use App\Models\Pengampu;
use App\Models\Semester;
use App\Models\RombelAnggota;
use App\Models\SiswaRegistrasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class RombelAnggotaController extends Controller
{

  use AuthorizesRequests, KonteksSekolah;
  // =========================================================================
  // LIHAT DAFTAR ANGGOTA ROMBEL
  // =========================================================================
  public function rombelAnggota($rombel_id)
  {
    $rombel = Rombel::with(['semester', 'ptk'])->findOrFail($rombel_id);
    $this->authorize('view', $rombel);

    // Satu baris keanggotaan berlaku untuk semester pada baris itu
    // sendiri: daftar anggota rombel adalah seluruh barisnya, sama
    // untuk semester aktif maupun semester lampau
    // Di semester aktif, daftar anggota adalah daftar rombel yang
    // sedang berjalan: siswa yang registrasinya sudah ditutup
    // (keluar/mutasi/lulus/meninggal) tidak ditampilkan lagi, sama
    // seperti di daftar siswa — baris keanggotaannya tetap
    // tersimpan sebagai catatan semester itu. Di semester lampau
    // daftarnya adalah daftar historis apa adanya.
    $barisAnggota = RombelAnggota::with('siswa.registrasiTerbaru')
      ->where('rombel_id', $rombel_id)
      ->when($rombel->semester?->is_active, fn($q) => $q->whereHas('siswa.registrasiTerbaru', fn($qr) => $qr->where('status', 'aktif')))
      ->get();

    // Jumlah nilai rapor per anggota: dipakai peringatan
    // keluarkan (nilai ikut terhapus) dan konfirmasi pindah
    // rombel (nilai ikut terbawa)
    $jumlahNilai = $this->jumlahNilaiPerAnggota($barisAnggota->pluck('id')->all());

    $anggota = $barisAnggota
      ->map(function ($item) use ($jumlahNilai) {
        return [
          'id'           => $item->id,
          'jumlah_nilai' => $jumlahNilai[$item->id] ?? 0,
          'siswa'      => [
            'id'           => $item->siswa->id,
            'nama_siswa'   => $item->siswa->nama_siswa,
            'jenis_kelamin' => $item->siswa->jenis_kelamin,
            'nisn'         => $item->siswa->nisn ?: '-',
            'nis'          => $item->siswa->registrasiTerbaru->nis  ?? '-',
          ],
        ];
      });

    return response()->json([
      'rombel'  => $rombel,
      'anggota' => $anggota,
    ]);
  }

  // =========================================================================
  // LIST SISWA YANG TERSEDIA UNTUK DIMASUKKAN KE ROMBEL
  // =========================================================================
  public function listSiswaTersedia($rombel_id)
  {
    $rombel           = Rombel::with('semester')->findOrFail($rombel_id);
    $semesterSekarang = $rombel->semester;
    $semesterAktiv    = session('semester_id');

    // Cek izin: hanya yang boleh kelola anggota rombel ini
    $this->authorize('manageMembers', $rombel);

    // Proteksi: tidak bisa cari siswa jika semester sudah tidak aktif
    if (!$semesterSekarang->is_active) {
      return response()->json([
        'message' => 'Semester sudah tidak aktif. Tidak dapat menambah siswa ke rombel.'
      ], 403);
    }

    $query = Siswa::query();

    // [A] Registrasi terbaru harus aktif & sekolahnya sama
    // SekolahScope di SiswaRegistrasi sudah memfilter sekolah otomatis,
    // tapi kita tetap eksplisit filter sekolah_id untuk keamanan
    $query->whereHas('registrasiTerbaru', function ($q) use ($rombel) {
      $q->where('sekolah_id', $rombel->sekolah_id)
        ->where('status', 'aktif');
    });

    // [B] Belum terdaftar di rombel manapun pada semester yang sama
    $query->whereDoesntHave('rombelAnggota', function ($q) use ($rombel, $semesterSekarang) {
      // Baris di sekolah LAIN pada semester yang sama (mutasi
      // masuk tengah semester) tidak menghalangi penempatan di sini
      $q->where('semester_id', $semesterSekarang->id)
        ->where('sekolah_id', $rombel->sekolah_id);
    });

    // [C] Kelayakan tingkat — sumber buktinya dibedakan:
    // - siswa yang BELUM PERNAH memiliki rombel dinilai dari
    //   tingkat pada registrasinya;
    // - siswa yang SUDAH PERNAH memiliki rombel dinilai dari
    //   keanggotaan terakhirnya SEBELUM semester ini: tingkatnya
    //   ditambah selisih tahun pelajaran sama dengan tingkat ini
    //   (naik kelas), atau tingkatnya sama (tinggal kelas).
    //   Tingkat registrasi TIDAK lagi dipakai untuk mereka —
    //   tingkat itu membeku pada saat siswa pertama diterima,
    //   sehingga pindahan yang masuk kelas 3 bertahun-tahun lalu
    //   akan selamanya lolos untuk kelas 3.
    // Penilaiannya di PHP karena "keanggotaan terakhir" mengikuti
    // urutan kronologis semester. Mengeluarkan siswa dari rombel
    // kini menghapus barisnya, jadi bukti yang dipakai adalah baris
    // terakhir yang masih tersisa (semester-semester sebelumnya).
    $semuaSemester = Semester::all()->keyBy('id');
    $kunciSemester = function ($sem) {
      if (!$sem) return 0;
      $k = Semester::kunciKronologis($sem);
      return $k[0] * 10 + $k[1];
    };
    $kunciTarget = $kunciSemester($semesterSekarang);
    $tahunTarget = (int) substr($semesterSekarang->tahun_pelajaran, 0, 4);

    $siswa = $query->with(['registrasiTerbaru', 'rombelAnggota.rombel.semester'])->get()
      ->filter(function ($s) use ($rombel, $semuaSemester, $kunciSemester, $kunciTarget, $tahunTarget) {
        $tingkatTarget = (int) $rombel->tingkat;

        // Keanggotaan terakhir sebelum semester target
        $terakhir = $s->rombelAnggota
          ->map(function ($a) use ($semuaSemester, $kunciSemester) {
            $a->semester_urut = $kunciSemester($a->rombel?->semester ?? $semuaSemester->get($a->semester_id));
            return $a;
          })
          ->filter(fn($a) => $a->semester_urut > 0 && $a->semester_urut < $kunciTarget)
          ->sortByDesc('semester_urut')
          ->first();

        // Sudah pernah memiliki rombel → nilai dari keanggotaan
        // terakhir SAJA (tingkat registrasi tidak dipakai lagi)
        if ($terakhir && $terakhir->rombel) {
          $semTerakhir = $terakhir->rombel->semester ?? $semuaSemester->get($terakhir->semester_id);
          $selisihTp   = $tahunTarget - (int) substr($semTerakhir->tahun_pelajaran, 0, 4);
          $tingkatLalu = (int) $terakhir->rombel->tingkat;

          // Tingkat acuan: perkiraan tingkat siswa saat ini.
          // Dipakai untuk kelayakan DAN ditampilkan di daftar,
          // agar operator tidak terkecoh tingkat lama registrasi
          $s->tingkat_acuan = $tingkatLalu + $selisihTp;

          // Layak bila perkiraan tingkatnya cocok (naik kelas),
          // atau tingkat terakhirnya sama (tinggal kelas)
          return $s->tingkat_acuan === $tingkatTarget
            || $tingkatLalu === $tingkatTarget;
        }

        // Belum pernah memiliki rombel sama sekali → gunakan
        // tingkat pada registrasi apa adanya (siswa baru /
        // pindahan yang baru diterima)
        $s->tingkat_acuan = $s->registrasiTerbaru?->tingkat !== null
          ? (int) $s->registrasiTerbaru->tingkat
          : null;

        return $s->tingkat_acuan !== null && $s->tingkat_acuan === $tingkatTarget;
      })
      // Daftar disajikan urut nama A–Z agar mudah dicari
      ->sortBy(fn($s) => mb_strtolower($s->nama_siswa))
      ->values();

    return response()->json([
      'rombel_target'  => $rombel,
      'semester_aktif' => $semesterSekarang,
      'siswa_tersedia' => $siswa
    ]);
  }

  // =========================================================================
  // TAMBAH SISWA KE ROMBEL
  // =========================================================================
  public function store(Request $request)
  {
    $request->validate([
      'rombel_id'   => 'required|exists:tabel_rombel,id',
      'siswa_ids'   => 'required|array',
      'siswa_ids.*' => 'exists:tabel_siswa,id',
    ]);

    $rombel   = Rombel::with('semester')->findOrFail($request->rombel_id);
    $semester = $rombel->semester;

    // Cek izin: hanya yang boleh kelola anggota rombel ini
    $this->authorize('manageMembers', $rombel);

    // Proteksi: tidak bisa menambah siswa jika semester sudah tidak aktif
    if (!$semester->is_active) {
      return response()->json([
        'message' => 'Semester sudah tidak aktif. Tidak dapat menambah siswa ke rombel.'
      ], 403);
    }

    // Siswa wajib terdaftar AKTIF di sekolah rombel ini
    // (registrasi terbaru globalnya di sekolah ini): siswa
    // sekolah lain tidak dimasukkan diam-diam — jalan sahnya
    // Mutasi Masuk lebih dulu di menu Data Siswa.
    $siswaIds = array_values(array_unique(array_map('intval', (array) $request->siswa_ids)));
    $tidakLayak = [];
    foreach ($siswaIds as $siswaId) {
      if (!Konteks::siswaAktifDiSekolah($siswaId, (int) $rombel->sekolah_id)) {
        $tidakLayak[] = Siswa::whereKey($siswaId)->value('nama_siswa') ?? ('#' . $siswaId);
      }
    }
    if ($tidakLayak !== []) {
      return response()->json([
        'message' => 'Siswa berikut tidak terdaftar aktif di sekolah ini, jadi tidak dimasukkan ke rombel: '
          . implode(', ', $tidakLayak)
          . '. Bila siswa pindahan dari sekolah lain, proses dulu lewat Mutasi Masuk di menu Data Siswa.',
      ], 422);
    }

    try {
      DB::beginTransaction();

      $dataToInsert = [];
      $skipped      = 0;
      $dipindah     = 0;

      foreach ($request->siswa_ids as $siswa_id) {
        // Satu baris per siswa per semester: bila siswa sudah punya
        // baris di semester ini pada rombel LAIN, baris semester itu
        // DIPINDAH ke rombel ini (di-update, bukan dibuatkan baris
        // kedua); bila sudah di rombel ini juga, lewati
        $barisAda = RombelAnggota::where('siswa_id', $siswa_id)
          ->where('semester_id', $semester->id)
          ->where('sekolah_id', $rombel->sekolah_id)
          ->first();

        if ($barisAda) {
          if ((int) $barisAda->rombel_id === (int) $request->rombel_id) {
            $skipped++;
          } else {
            $barisAda->update(['rombel_id' => $request->rombel_id]);
            $dipindah++;
          }
          continue;
        }

        $dataToInsert[] = [
          'siswa_id'    => $siswa_id,
          'rombel_id'   => $request->rombel_id,
          'semester_id' => $semester->id,
          'sekolah_id'  => $rombel->sekolah_id,
          'created_at'  => now(),
          'updated_at'  => now(),
        ];
      }

      if (!empty($dataToInsert)) {
        RombelAnggota::insert($dataToInsert);
      }

      DB::commit();

      $ringkasan = [];
      if (count($dataToInsert)) $ringkasan[] = count($dataToInsert) . ' siswa ditambahkan';
      if ($dipindah) $ringkasan[] = $dipindah . ' siswa dipindahkan dari rombel lain di semester ini';
      if ($skipped) $ringkasan[] = $skipped . ' siswa dilewati (sudah di rombel ini)';

      return response()->json([
        'message'  => 'Berhasil: ' . (implode(', ', $ringkasan) ?: 'tidak ada perubahan') . '.',
        'ditambah' => count($dataToInsert),
        'dipindah' => $dipindah,
        'dilewati' => $skipped,
      ]);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'message' => 'Gagal menyimpan data',
        'error'   => $e->getMessage()
      ], 500);
    }
  }

  // =========================================================================
  // JUMLAH NILAI RAPOR PER ANGGOTA
  // =========================================================================
  // Nilai melekat pada anggota_rombel_id dan ikut terhapus
  // (cascade) bila baris keanggotaan dihapus; sebaliknya nilai
  // ikut terbawa bila barisnya dipindah ke rombel lain.
  private function jumlahNilaiPerAnggota(array $anggotaIds): array
  {
    if (!$anggotaIds) {
      return [];
    }

    $jumlah = [];
    foreach (['rapor_nilai_akhir', 'rapor_nilai'] as $tabel) {
      $baris = DB::table($tabel)
        ->whereIn('anggota_rombel_id', $anggotaIds)
        ->groupBy('anggota_rombel_id')
        ->selectRaw('anggota_rombel_id, COUNT(*) AS jml')
        ->get();
      foreach ($baris as $b) {
        $jumlah[$b->anggota_rombel_id] = ($jumlah[$b->anggota_rombel_id] ?? 0) + (int) $b->jml;
      }
    }

    return $jumlah;
  }

  // =========================================================================
  // PINDAH ROMBEL (nilai ikut terbawa)
  // =========================================================================
  public function pindah(Request $request)
  {
    $request->validate([
      'rombel_asal_id'   => 'required|exists:tabel_rombel,id',
      'rombel_tujuan_id' => 'required|exists:tabel_rombel,id|different:rombel_asal_id',
      'anggota_ids'      => 'required|array|min:1',
      'anggota_ids.*'    => 'integer',
    ]);

    $asal   = Rombel::with('semester')->findOrFail($request->rombel_asal_id);
    $tujuan = Rombel::with('semester')->findOrFail($request->rombel_tujuan_id);

    $this->authorize('manageMembers', $asal);
    $this->authorize('manageMembers', $tujuan);

    if (!$asal->semester?->is_active) {
      return response()->json([
        'message' => 'Semester sudah tidak aktif. Data anggota rombel tidak dapat diubah.'
      ], 403);
    }

    // Tujuan wajib sekolah dan semester yang sama: baris
    // keanggotaan ini berlaku untuk semester itu saja
    if ((int) $tujuan->sekolah_id !== (int) $asal->sekolah_id
      || (int) $tujuan->semester_id !== (int) $asal->semester_id) {
      return response()->json([
        'message' => 'Rombel tujuan harus berada di sekolah dan semester yang sama.'
      ], 422);
    }

    // Tujuan wajib tingkat yang sama: pindah rombel adalah
    // pindah kelas sejajar, bukan naik/tinggal tingkat
    if ((int) $tujuan->tingkat !== (int) $asal->tingkat) {
      return response()->json([
        'message' => 'Rombel tujuan harus tingkat yang sama dengan rombel asal (tingkat ' . $asal->tingkat . ').'
      ], 422);
    }

    $anggota = RombelAnggota::where('rombel_id', $asal->id)
      ->whereIn('id', $request->anggota_ids)
      ->get();

    if ($anggota->isEmpty()) {
      return response()->json([
        'message' => 'Tidak ada siswa terpilih yang menjadi anggota rombel ini.'
      ], 422);
    }

    $jumlahNilai = array_sum($this->jumlahNilaiPerAnggota($anggota->pluck('id')->all()));
    $anggotaIds  = $anggota->pluck('id')->all();

    // Baris keanggotaan yang sama dipindah, bukan dihapus lalu
    // dibuat baru, sehingga seluruh nilai rapor yang melekat
    // padanya ikut terbawa ke rombel tujuan. Rincian nilainya
    // sekalian dialihkan ke pengampu mapel yang sama di rombel
    // tujuan agar tampil di kisi sumatif dan leger rincian guru
    // kelas baru; yang tidak ada padanannya tetap melekat pada
    // pengampu lama.
    $alihan = DB::transaction(function () use ($anggotaIds, $tujuan) {
      RombelAnggota::whereIn('id', $anggotaIds)
        ->update(['rombel_id' => $tujuan->id]);

      return $this->alihkanPengampuNilai($anggotaIds, $tujuan);
    });

    $pesanNilai = '';
    if ($jumlahNilai) {
      $pesanNilai = ' ' . $jumlahNilai . ' nilai rapor ikut terbawa';
      if ($alihan['dialihkan']) {
        $pesanNilai .= ', ' . $alihan['dialihkan'] . ' rincian dialihkan ke guru kelas tujuan';
      }
      if ($alihan['tetap']) {
        $pesanNilai .= ', ' . $alihan['tetap'] . ' rincian tetap pada guru lama karena tidak ada padanannya di kelas tujuan';
      }
      $pesanNilai .= '.';
    }

    return response()->json([
      'message'      => $anggota->count() . ' siswa dipindahkan dari ' . $asal->nama_rombel
        . ' ke ' . $tujuan->nama_rombel . '.' . $pesanNilai,
      'dipindah'     => $anggota->count(),
      'jumlah_nilai' => $jumlahNilai,
      'dialihkan'    => $alihan['dialihkan'],
      'tetap'        => $alihan['tetap'],
      'tujuan'       => $tujuan->nama_rombel,
    ]);
  }

  /**
   * Alihkan rincian nilai siswa yang baru pindah rombel ke
   * pengampu mapel yang sama di rombel tujuan.
   *
   * Padanan pengampu ditentukan master efektifnya (cabang
   * agama/seni pilihan guru bila ada, selain itu master
   * mapping), jadi cabang yang sama ikut teralihkan dan
   * cabang berbeda tidak tertukar. Rincian sumatif menunjuk
   * penilaian milik pengampu lama; penilaian itu dipetakan ke
   * penilaian pengampu tujuan yang target capaiannya sama
   * (target adalah bank bersama per mapel+tingkat, jadi
   * target_id yang sama berarti sel kisi yang setara). Bila
   * pengampu tujuan belum punya penilaian untuk target itu,
   * barisnya dibiarkan melekat pengampu lama — membuatkan
   * kolom penilaian baru untuk seluruh kelas tujuan bukan
   * keputusan yang boleh diambil diam-diam di sini.
   *
   * @return array{dialihkan:int, tetap:int} hitungan baris rapor_nilai
   */
  private function alihkanPengampuNilai(array $anggotaIds, Rombel $tujuan): array
  {
    $hasil = ['dialihkan' => 0, 'tetap' => 0];
    if (!$anggotaIds) {
      return $hasil;
    }

    // Pengampu rombel tujuan, dikunci master efektifnya
    $pengampuTujuan = [];
    foreach (Pengampu::with(['mapping.masterMapel', 'cabangMaster'])
      ->where('rombel_id', $tujuan->id)
      ->where('semester_id', $tujuan->semester_id)
      ->get() as $p) {
      $masterId = $p->masterEfektif()?->id;
      if ($masterId && !isset($pengampuTujuan[$masterId])) {
        $pengampuTujuan[$masterId] = $p;
      }
    }
    if (!$pengampuTujuan) {
      $hasil['tetap'] = DB::table('rapor_nilai')
        ->whereIn('anggota_rombel_id', $anggotaIds)
        ->where('semester_id', $tujuan->semester_id)
        ->count();

      return $hasil;
    }

    // Penilaian pengampu tujuan, dikunci pengampu + target
    // (atau teks target bebas bila penilaian tanpa target bank)
    $penilaianTujuan = [];
    foreach (DB::table('rapor_penilaian')
      ->whereIn('pengampu_id', collect($pengampuTujuan)->pluck('id')->all())
      ->orderBy('urutan')->orderBy('id')->get() as $pen) {
      $kunci = $pen->pengampu_id . '|' . ($pen->target_id ?? 'teks:' . trim((string) $pen->target_teks));
      $penilaianTujuan[$kunci] ??= $pen->id;
    }

    $nilai = DB::table('rapor_nilai')
      ->whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $tujuan->semester_id)
      ->get();
    if ($nilai->isEmpty()) {
      return $hasil;
    }

    // Master efektif pengampu lama tiap baris nilai
    $masterLama = [];
    foreach (Pengampu::with(['mapping.masterMapel', 'cabangMaster'])
      ->whereIn('id', $nilai->pluck('pengampu_id')->unique()->all())
      ->get() as $p) {
      $masterLama[$p->id] = $p->masterEfektif()?->id;
    }

    // Penilaian lama untuk memetakan target/teksnya
    $penilaianLama = DB::table('rapor_penilaian')
      ->whereIn('id', $nilai->pluck('penilaian_id')->filter()->unique()->all())
      ->get()->keyBy('id');

    foreach ($nilai as $baris) {
      $masterId = $masterLama[$baris->pengampu_id] ?? null;
      $tujuanP  = $masterId ? ($pengampuTujuan[$masterId] ?? null) : null;
      if (!$tujuanP) {
        $hasil['tetap']++;
        continue;
      }
      if ((int) $tujuanP->id === (int) $baris->pengampu_id) {
        continue; // sudah milik pengampu tujuan
      }

      $penilaianBaru = $baris->penilaian_id;
      if ($baris->penilaian_id) {
        $lama  = $penilaianLama[$baris->penilaian_id] ?? null;
        $kunci = $tujuanP->id . '|' . (($baris->target_id ?? $lama?->target_id)
          ?? 'teks:' . trim((string) $lama?->target_teks));
        $penilaianBaru = $penilaianTujuan[$kunci] ?? null;
        if (!$penilaianBaru) {
          $hasil['tetap']++;
          continue;
        }
      }

      // Sel tujuan sudah terisi (mis. siswa pernah di rombel
      // ini sebelumnya): jangan gandakan sel yang sama
      $bentrok = DB::table('rapor_nilai')
        ->where('anggota_rombel_id', $baris->anggota_rombel_id)
        ->where('pengampu_id', $tujuanP->id)
        ->where('jenis', $baris->jenis)
        ->where('id', '!=', $baris->id)
        ->when($penilaianBaru,
          fn($q) => $q->where('penilaian_id', $penilaianBaru),
          fn($q) => $q->whereNull('penilaian_id'))
        ->exists();
      if ($bentrok) {
        $hasil['tetap']++;
        continue;
      }

      DB::table('rapor_nilai')->where('id', $baris->id)->update([
        'pengampu_id'  => $tujuanP->id,
        'penilaian_id' => $penilaianBaru,
        'updated_at'   => now(),
      ]);

      // Tanda capaian manual pada sel yang sama ikut dialihkan,
      // kecuali sel tujuan sudah punya tandanya sendiri
      if ($baris->penilaian_id && $penilaianBaru) {
        $tanda = DB::table('rapor_tanda_capaian')
          ->where('anggota_rombel_id', $baris->anggota_rombel_id)
          ->where('pengampu_id', $baris->pengampu_id)
          ->where('penilaian_id', $baris->penilaian_id)
          ->first();
        $tandaBentrok = $tanda && DB::table('rapor_tanda_capaian')
          ->where('anggota_rombel_id', $baris->anggota_rombel_id)
          ->where('pengampu_id', $tujuanP->id)
          ->where('penilaian_id', $penilaianBaru)
          ->exists();
        if ($tanda && !$tandaBentrok) {
          DB::table('rapor_tanda_capaian')->where('id', $tanda->id)->update([
            'pengampu_id'  => $tujuanP->id,
            'penilaian_id' => $penilaianBaru,
            'updated_at'   => now(),
          ]);
        }
      }

      $hasil['dialihkan']++;
    }

    // Penunjuk pengampu pada nilai akhir mengikuti mapelnya;
    // nilai akhir dan deskripsinya sendiri tidak berubah
    foreach (DB::table('rapor_nilai_akhir')
      ->whereIn('anggota_rombel_id', $anggotaIds)
      ->where('semester_id', $tujuan->semester_id)
      ->get() as $na) {
      $tujuanP = $pengampuTujuan[$na->mapel_master_id] ?? null;
      if ($tujuanP && (int) $na->pengampu_id !== (int) $tujuanP->id) {
        DB::table('rapor_nilai_akhir')->where('id', $na->id)
          ->update(['pengampu_id' => $tujuanP->id, 'updated_at' => now()]);
      }
    }

    return $hasil;
  }

  // =========================================================================
  // KELUARKAN SISWA DARI ROMBEL
  // =========================================================================
  public function destroy(Request $request, $id)
  {
    $anggota = RombelAnggota::with(['siswa', 'rombel.semester'])->findOrFail($id);

    // Cek izin: hanya yang boleh kelola anggota rombel ini
    $this->authorize('manageMembers', $anggota->rombel);

    // Proteksi: tidak bisa mengeluarkan siswa jika semester sudah tidak aktif
    if (!$anggota->rombel->semester->is_active) {
      return response()->json([
        'message' => 'Semester sudah tidak aktif. Data anggota rombel tidak dapat diubah.'
      ], 403);
    }

    // Penjaga nilai: mengeluarkan siswa yang sudah punya nilai
    // rapor menghapus nilai itu permanen (cascade). Tanpa
    // konfirmasi khusus dari tampilan, penolakan ini yang
    // mencegah penghapusan diam-diam; jalan amannya Pindah
    // Rombel, yang membawa nilai ikut serta.
    $jumlahNilai = $this->jumlahNilaiPerAnggota([$anggota->id])[$anggota->id] ?? 0;
    if ($jumlahNilai > 0 && !$request->boolean('konfirmasi_hapus_nilai')) {
      return response()->json([
        'message'      => $anggota->siswa->nama_siswa . ' sudah memiliki ' . $jumlahNilai
          . ' nilai rapor semester ini. Mengeluarkannya akan menghapus nilai itu permanen. '
          . 'Bila siswa hanya berpindah kelas, gunakan Pindah Rombel agar nilainya ikut terbawa.',
        'jumlah_nilai' => $jumlahNilai,
      ], 422);
    }

    // Keanggotaan dihapus sungguhan: tanpa tanggal mulai/selesai,
    // mengeluarkan siswa berarti baris keanggotaannya di rombel ini
    // hilang. Jejak pindah rombel di tengah semester yang sama
    // memang tidak disimpan pada model ini.
    $namaSiswa  = $anggota->siswa->nama_siswa;
    $namaRombel = $anggota->rombel->nama_rombel;

    $anggota->delete();

    return response()->json([
      'message' => "Siswa {$namaSiswa} berhasil dikeluarkan dari rombel {$namaRombel}.",
      'siswa'   => $namaSiswa,
      'rombel'  => $namaRombel,
    ]);
  }

  // =========================================================================
  // KELUARKAN BANYAK SISWA DARI ROMBEL SEKALIGUS
  // =========================================================================
  public function destroyMassal(Request $request)
  {
    $request->validate([
      'rombel_id'     => 'required|exists:tabel_rombel,id',
      'anggota_ids'   => 'required|array|min:1',
      'anggota_ids.*' => 'integer',
    ]);

    $rombel = Rombel::with('semester')->findOrFail($request->rombel_id);

    // Cek izin: hanya yang boleh kelola anggota rombel ini
    $this->authorize('manageMembers', $rombel);

    // Proteksi: tidak bisa mengubah anggota jika semester sudah tidak aktif
    if (!$rombel->semester->is_active) {
      return response()->json([
        'message' => 'Semester sudah tidak aktif. Data anggota rombel tidak dapat diubah.'
      ], 403);
    }

    // Penjaga nilai yang sama dengan keluarkan satuan
    $anggotaIds = RombelAnggota::where('rombel_id', $rombel->id)
      ->whereIn('id', $request->anggota_ids)
      ->pluck('id')
      ->all();
    $jumlahNilai = array_sum($this->jumlahNilaiPerAnggota($anggotaIds));
    if ($jumlahNilai > 0 && !$request->boolean('konfirmasi_hapus_nilai')) {
      return response()->json([
        'message'      => 'Siswa terpilih sudah memiliki ' . $jumlahNilai
          . ' nilai rapor semester ini. Mengeluarkannya akan menghapus nilai itu permanen. '
          . 'Bila siswa hanya berpindah kelas, gunakan Pindah Rombel agar nilainya ikut terbawa.',
        'jumlah_nilai' => $jumlahNilai,
      ], 422);
    }

    // Hanya baris yang memang milik rombel ini yang dihapus
    $jumlah = RombelAnggota::where('rombel_id', $rombel->id)
      ->whereIn('id', $request->anggota_ids)
      ->delete();

    return response()->json([
      'message' => $jumlah . ' siswa berhasil dikeluarkan dari rombel ' . $rombel->nama_rombel . '.',
      'dihapus' => $jumlah,
    ]);
  }

  // =========================================================================
  // RIWAYAT PERPINDAHAN ROMBEL SISWA
  // =========================================================================
  public function riwayatSiswa($siswa_id)
  {
    // Hanya siswa milik sekolah konteks; sekolah asal tidak
    // lagi membuka riwayat siswa yang sudah pindah. Admin bebas.
    $this->pastikanSiswaKonteksSekolah((int) $siswa_id);

    // Pastikan siswa ada
    $siswa = Siswa::findOrFail($siswa_id);

    $semesterAktifId = Semester::where('is_active', true)->value('id');

    // Rombel riwayat bisa milik sekolah asal (siswa pindahan):
    // muat tanpa SekolahScope agar nama rombel lamanya tampil,
    // sesudah siswa dipastikan milik sekolah konteks di atas.
    $riwayat = RombelAnggota::with(['rombel' => fn($q) => $q->withoutGlobalScopes()->with('semester')])
      ->where('siswa_id', $siswa_id)
      ->get()
      // Urutan KRONOLOGIS semester (tahun pelajaran, lalu
      // Ganjil sebelum Genap) — BUKAN semester_id: id semester
      // mengikuti urutan pembuatannya di basis data, sehingga
      // semester lama yang dibuat belakangan (mis. saat mengimpor
      // riwayat) akan tampak acak bila diurutkan berdasar id
      ->sortBy(function ($item) {
        $sem = $item->rombel?->semester;
        if (!$sem) {
          return PHP_INT_MAX;
        }
        $k = Semester::kunciKronologis($sem);
        return $k[0] * 10 + $k[1];
      })
      ->values()
      ->map(function ($item) use ($semesterAktifId) {
        return [
          'id'         => $item->id,
          'rombel'     => $item->rombel?->nama_rombel ?? '-',
          'tingkat'    => $item->rombel?->tingkat,
          'semester'   => $item->rombel->semester
            ? $item->rombel->semester->tahun_pelajaran . ' - ' . $item->rombel->semester->semester
            : '-',
          'status'     => (int) $item->semester_id === (int) $semesterAktifId ? 'Aktif' : 'Selesai',
        ];
      });

    return response()->json([
      'siswa_id'   => $siswa_id,
      'nama_siswa' => $siswa->nama_siswa,
      'riwayat'    => $riwayat
    ]);
  }
}
