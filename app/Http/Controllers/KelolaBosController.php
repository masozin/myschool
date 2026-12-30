<?php

namespace App\Http\Controllers;

use App\Exports\BkuExport;
use App\Exports\SpjDokumenExport;
use App\Exports\SpjDocxExporter;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\BosAnggaran;
use App\Models\BosDokumenBarangNomor;
use App\Models\BosKasNota;
use App\Models\BosKasUmum;
use App\Models\BosNamaAlias;
use App\Models\BosRapbs;
use App\Models\BosRapbsPeriode;
use App\Models\BosRefAcuanBarang;
use App\Models\BosRefBku;
use App\Models\BosRefKode;
use App\Models\BosRefRekening;
use App\Models\BosSinkronLog;
use App\Models\BosSinkronToken;
use App\Models\BosSpjBukti;
use App\Models\BosSpjGrup;
use App\Models\BosSpjGrupAnggota;
use App\Models\BosSpjGrupManual;
use App\Models\BosSpjNamaBaris;
use App\Models\BosSpjNomor;
use App\Models\BosSpjPenerima;
use App\Models\BosSpjRekonPajak;
use App\Models\Penerima;
use App\Models\Ptk;
use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\SekolahLogo;
use App\Support\DaftarBank;
use App\Support\KompresGambar;
use App\Support\KopSekolah;
use App\Support\Terbilang;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Kelola BOS (fitur: kelola-bos) — tampilan read-only cermin
 * data ARKAS. Halaman: Kertas Kerja (bos_rapbs, dengan
 * pemilih versi RKAS serta — Fase 1.6 — jadwal bulanan dari
 * bos_rapbs_periode dan status realisasi BKU per baris), BKU
 * (bos_kas_umum), Perbandingan Versi (selisih dua versi
 * kertas kerja — lembar kerja pergeseran), dan Referensi
 * kode (barang/kegiatan/rekening). Cermin TIDAK diubah
 * dari sini; ia datang dari agen sinkron di laptop ARKAS.
 * Satu-satunya penulisan adalah nama alias (Fase 1.7) —
 * lapisan kerja milik pengguna, terpisah dari cermin.
 * Fase 1.12 menambah satu penulisan lagi yang juga
 * lapisan kerja: pembuatan token agen sinkron dari web
 * (sebelumnya hanya lewat perintah `bos:token`).
 * Fase 1.10: Referensi Kegiatan dibatasi ke jenjang
 * sekolah (dari pemakaian rapbs, cadangan jenjang
 * tabel_sekolah) dan halaman-halaman dibuka dengan
 * bawaan tahun berjalan + BOS Reguler + versi terakhir
 * disetujui bila parameternya tidak dikirim.
 *
 * Operator Sekolah, Kepala Sekolah & Bendahara (hanya
 * membaca) melihat sekolahnya; Admin memantau lewat
 * pemilih sekolah (pola Surat Keluar).
 */
class KelolaBosController extends Controller
{
  /** Nama bulan untuk pemilih jadwal (id_periode ARKAS 81–92). */
  private const NAMA_BULAN = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
  ];

  /** Jenis BKU belanja (Kas Keluar dkk.) untuk realisasi. */
  private const JENIS_BELANJA = [4, 15, 24, 35];

  /**
   * Pemetaan jenis BKU (id_ref_bku ARKAS) untuk kartu dana di halaman
   * BKU: id => tanda (+1 menambah, -1 mengurangi). Kolom saldo di cermin
   * BKU tidak bertanda, jadi arah tiap jenis ditetapkan di sini — sudah
   * diuji terhadap saldo bawaan antarbulan ARKAS (data 2024–2026 cocok
   * di semua bulan). Ubah di sini bila ada jenis baru.
   *
   * Tunai : 9 Saldo Awal Tunai (+), 12 Pergeseran Tunai (+),
   *         4 Kas Keluar (−)
   * Bank  : 8 Saldo Awal Bank (+), 2 Terima Dana BOS (+), 6 Bunga Bank (+),
   *         7 Pajak Bunga (−), 3 Tarik Tunai (−),
   *         15 Kas Keluar Non Tunai (−)
   *
   * Penting: "Saldo Awal" (8/9) bukan saldo awal tahun, melainkan saldo
   * penutup bulan sebelumnya yang dibawa ARKAS ke tiap bulan, per
   * anggaran (sumber dana). Menjumlahkannya lintas bulan salah; yang
   * dipakai hanya baris saldo awal TERAKHIR tiap anggaran, ditambah
   * transaksi sesudahnya (lihat hitungKartuDana).
   *
   * Pajak : jenis 10 Pajak Belanja Terima — hanya ditampilkan sebagai
   *         jumlah pajak, tidak ikut menghitung dana.
   */
  private const DANA_TUNAI = [9 => 1, 12 => 1, 4 => -1];
  private const DANA_BANK = [8 => 1, 2 => 1, 6 => 1, 7 => -1, 3 => -1, 15 => -1];
  private const JENIS_PAJAK = 10;

  /**
   * Lampiran bukti per grup BKU: paling banyak 10 berkas.
   * Yang tersimpan di hosting satu berkas maks 1 MB
   * (MAKS_SIMPAN_BUKTI_KB). Foto JPG/PNG dikecilkan
   * JavaScript sebelum dikirim; yang datang ke server
   * diterima sampai 10 MB (MAKS_TERIMA_FOTO_BUKTI_KB,
   * sama seperti unggah foto siswa/PTK) dan dikecilkan
   * lagi di sini sebagai pengaman sampai tersimpan maks
   * 1 MB; PDF diterima apa adanya maks 1 MB.
   */
  private const MAKS_BUKTI_PER_GRUP = 10;
  private const MAKS_SIMPAN_BUKTI_KB = 1024;
  private const MAKS_TERIMA_FOTO_BUKTI_KB = 10240;
  /** Jenis yang dikenal tetapi tidak memengaruhi saldo kas (pajak terima/setor). */
  private const DANA_DIABAIKAN = [10, 11];

  /** Konteks sekolah aktif (pola yang sama dengan Surat Keluar). */
  private function sekolahKonteksIdNullable(): ?int
  {
    $user = Auth::user();

    if ($user->hasRole('Admin')) {
      if (request()->filled('sekolah_id')) {
        session(['admin_sekolah_id' => request()->integer('sekolah_id')]);
      }

      $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;

      if (!$sekolahId && Sekolah::count() === 1) {
        $sekolahId = Sekolah::value('id');
      }

      return $sekolahId ? (int) $sekolahId : null;
    }

    return $user->ptk?->sekolah_id ? (int) $user->ptk->sekolah_id : null;
  }

  private function konteksUmum(Request $request): array
  {
    $user = Auth::user();
    $sekolahId = $this->sekolahKonteksIdNullable();

    return [
      'sekolahId' => $sekolahId,
      'daftarSekolah' => $user->hasRole('Admin')
        ? Sekolah::with('detailTerbaru')->orderBy('id')->get()
        : collect(),
      'sekolah' => $sekolahId ? Sekolah::with('detailTerbaru')->find($sekolahId) : null,
      'sinkronTerakhir' => $sekolahId ? BosSinkronLog::terakhirUntuk($sekolahId) : null,
    ];
  }

  /** Arah urutan yang aman dari request. */
  private function arah(Request $request): string
  {
    return strtolower((string) $request->input('dir')) === 'asc' ? 'asc' : 'desc';
  }

  // ── Nama alias (Fase 1.7, lapisan kerja) ──────────────
  //
  // Alias adalah nama pendek buatan pengguna untuk nama
  // asli ARKAS yang panjang. Peta alias untuk nama-nama di
  // satu halaman diambil dengan SATU query (whereIn atas
  // nama yang tampil), bukan query per baris.

  /** @return array<string, string> peta nama_sumber => alias */
  private function petaAlias(int $sekolahId, $daftarNama): array
  {
    $nama = collect($daftarNama)
      ->filter(fn($n) => is_string($n) && $n !== '')
      ->unique()
      ->values();
    if ($nama->isEmpty()) {
      return [];
    }
    return BosNamaAlias::where('sekolah_id', $sekolahId)
      ->whereIn('nama_sumber', $nama)
      ->pluck('alias', 'nama_sumber')
      ->all();
  }

  /**
   * Peta nama uraian BKU per baris: nama khusus yang
   * diedit dari BKU untuk SATU baris (item) itu saja —
   * lapisan nama paling spesifik, di atas alias teks.
   *
   * @return array<int, string> peta bos_kas_umum_id => nama
   */
  private function petaNamaBaris(int $sekolahId, $daftarId): array
  {
    $ids = collect($daftarId)->filter()->unique()->values();
    if ($ids->isEmpty()) {
      return [];
    }
    return BosSpjNamaBaris::where('sekolah_id', $sekolahId)
      ->whereIn('bos_kas_umum_id', $ids)
      ->pluck('nama', 'bos_kas_umum_id')
      ->all();
  }

  /** Alias hanya boleh ditulis Admin & Operator Sekolah. */
  private function bisaTulisAlias(): bool
  {
    return Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah']);
  }

  /**
   * Status SPJ (selesai / belum) boleh diubah Admin,
   * Operator Sekolah & Bendahara — Bendahara adalah
   * pengelola dana BOS yang menandai penyelesaian.
   * Penulisan lain (penerima, kategori, nomor VA,
   * nama tampilan) tetap hanya Admin & Operator
   * Sekolah lewat bisaTulisAlias().
   */
  private function bisaUbahStatus(): bool
  {
    return Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah', 'Bendahara']);
  }

  /**
   * Simpan / hapus alias. Alias terisi → updateOrCreate;
   * alias kosong → baris dihapus (tampilan kembali ke
   * nama asli dari ARKAS).
   */
  public function simpanAlias(Request $request)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return back()->with('error', 'Konteks sekolah belum dipilih — alias tidak disimpan.');
    }

    $data = $request->validate([
      'nama_sumber' => ['required', 'string', 'max:500'],
      'alias' => ['nullable', 'string', 'max:255'],
    ]);

    $alias = trim((string) ($data['alias'] ?? ''));
    if ($alias === '') {
      BosNamaAlias::where('sekolah_id', $sekolahId)
        ->where('nama_sumber', $data['nama_sumber'])
        ->delete();
      return back()->with('success', 'Alias dihapus — nama asli dari ARKAS ditampilkan lagi.');
    }

    BosNamaAlias::updateOrCreate(
      ['sekolah_id' => $sekolahId, 'nama_sumber' => $data['nama_sumber']],
      ['alias' => $alias]
    );
    return back()->with('success', 'Alias "' . $alias . '" disimpan.');
  }

  private function daftarTahun(int $sekolahId): array
  {
    return BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->distinct()
      ->orderByDesc('tahun_anggaran')
      ->pluck('tahun_anggaran')
      ->map(fn($t) => (int) $t)
      ->all();
  }

  private function daftarSumberDana(int $sekolahId)
  {
    return BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->select('id_ref_sumber_dana', 'nama_sumber_dana')
      ->distinct()
      ->orderBy('nama_sumber_dana')
      ->get();
  }

  // ── Bawaan halaman (Fase 1.10) ──────────────────────
  //
  // Halaman Kelola BOS dibuka dengan pilihan yang paling
  // sering dipakai: tahun berjalan dan — untuk Kertas
  // Kerja & Perbandingan — BOS Reguler serta versi
  // terakhir disetujui. Bawaan hanya berlaku bila
  // parameternya TIDAK dikirim sama sekali; pilihan
  // eksplisit pengguna (termasuk memilih "semua" yang
  // mengirim parameter kosong) selalu menang.

  /** Tahun bawaan dari daftar tahun yang tersedia. */
  private function tahunBawaan(array $daftarTahun): ?int
  {
    if (!$daftarTahun) {
      return null;
    }
    $tahunIni = (int) now()->format('Y');
    return in_array($tahunIni, $daftarTahun, true) ? $tahunIni : max($daftarTahun);
  }

  /**
   * Tahun efektif sebuah halaman: nilai parameter bila
   * diisi; null (semua tahun) bila parameter dikirim
   * kosong secara eksplisit; bawaan bila parameter
   * tidak dikirim sama sekali.
   */
  private function tahunEfektif(Request $request, array $daftarTahun): ?int
  {
    if ($request->filled('tahun')) {
      return $request->integer('tahun');
    }
    if ($request->has('tahun')) {
      return null;
    }
    return $this->tahunBawaan($daftarTahun);
  }

  /**
   * Sumber dana bawaan untuk satu tahun dari kelompok
   * versi: BOS Reguler (id_ref_sumber_dana 1) bila ada,
   * selain itu sumber pertama yang tersedia tahun itu.
   */
  private function sumberBawaan(array $kelompok, ?int $tahun): ?int
  {
    $ada = [];
    foreach ($kelompok as $k) {
      if ($tahun !== null && $k['tahun'] !== $tahun) {
        continue;
      }
      $ada[] = $k['sumber'];
    }
    if (!$ada) {
      return null;
    }
    return in_array(1, $ada, true) ? 1 : $ada[0];
  }

  // ── Jenjang sekolah (Fase 1.10) ─────────────────────
  //
  // bentuk_pendidikan_id sekolah ini, untuk membatasi
  // Referensi Kegiatan ke jenjangnya sendiri. Urutan
  // penurunan:
  //  1. Dari pemakaian nyata: varian ref_kode yang
  //     benar-benar dipakai baris rapbs sekolah ini —
  //     varian dibedakan lewat tahun anggaran baris
  //     (id_ref_tahun_anggaran) dan sumber dana
  //     anggarannya; bentuk yang paling banyak dipakai
  //     menang. Ini bukti terkuat.
  //  2. Cadangan: tabel_sekolah.jenjang dipetakan ke id
  //     bentuk ARKAS — hanya pasangan yang terbukti dari
  //     data ('SD' → 5). Jenjang lain sengaja TIDAK
  //     dipetakan: ARKAS tidak menyediakan tabel padanan
  //     dan id bentuknya belum terverifikasi.
  //  3. Keduanya kosong → null (tanpa pembatasan).

  private function bentukSekolah(int $sekolahId): ?int
  {
    $baris = BosRefKode::query()
      ->from('bos_ref_kode as rk')
      ->join('bos_rapbs as rp', function ($j) {
        $j->on('rp.id_ref_kode', '=', 'rk.id_ref_kode')
          ->on('rp.id_ref_tahun_anggaran', '=', 'rk.tahun');
      })
      ->join('bos_anggaran as ag', function ($j) {
        $j->on('ag.id_arkas', '=', 'rp.id_anggaran_arkas')
          ->on('ag.sekolah_id', '=', 'rp.sekolah_id')
          ->on('ag.id_ref_sumber_dana', '=', 'rk.sumber_dana_id');
      })
      ->where('rp.sekolah_id', $sekolahId)
      ->where('rp.soft_delete', false)
      ->whereNotNull('rk.bentuk_pendidikan_id')
      ->selectRaw('rk.bentuk_pendidikan_id as bentuk, COUNT(*) as terpakai')
      ->groupBy('rk.bentuk_pendidikan_id')
      ->orderByDesc('terpakai')
      ->first();
    if ($baris) {
      return (int) $baris->bentuk;
    }

    $jenjang = strtoupper(trim((string) (Sekolah::find($sekolahId)?->jenjang ?? '')));
    return ['SD' => 5][$jenjang] ?? null;
  }

  // ── Lingkup referensi (Fase 1.11) ───────────────────
  //
  // Halaman referensi dibatasi ke yang benar-benar bisa
  // dibelanjakan sekolah ini: kegiatan menurut jenjang
  // (Fase 1.10) DAN sumber dananya; barang & rekening
  // menurut rekening yang pernah dipakai kertas
  // kerjanya. Cermin tetap lengkap — semua ini murni
  // saringan tampil, dan selalu ada jalan melepasnya
  // (?semua=1).

  /**
   * Sumber dana yang dimiliki sekolah ini: sumber dari
   * anggarannya pada tahun terpilih; bila tahun itu
   * tidak punya anggaran, sumber dari semua tahun.
   * Hasil kosong berarti tanpa pembatasan sumber.
   */
  private function sumberSekolah(int $sekolahId, ?int $tahun): array
  {
    $ambil = fn(?int $th) => BosAnggaran::where('sekolah_id', $sekolahId)
      ->when($th !== null, fn($x) => $x->where('tahun_anggaran', $th))
      ->distinct()->pluck('id_ref_sumber_dana')
      ->map(fn($s) => (int) $s)->all();
    $sumber = $tahun !== null ? $ambil($tahun) : [];
    return $sumber ?: $ambil(null);
  }

  /**
   * Kode rekening yang pernah dipakai baris kertas
   * kerja sekolah ini, semua tahun. Baris ter-soft-
   * delete ikut dihitung: pada cermin ARKAS, soft-
   * delete di rapbs umumnya menandai salinan versi
   * yang tergantikan — rekeningnya tetap pernah resmi
   * dianggarkan sekolah ini. Hasil kosong berarti
   * tanpa pembatasan rekening.
   */
  private function rekeningTerpakai(int $sekolahId): array
  {
    return BosRapbs::where('sekolah_id', $sekolahId)
      ->whereNotNull('kode_rekening')
      ->distinct()->pluck('kode_rekening')->all();
  }

  // ── Versi kertas kerja ─────────────────────────────────
  //
  // Di ARKAS, setiap revisi RKAS adalah salinan utuh kertas
  // kerja dalam baris anggaran tersendiri. Versi-versi per
  // (tahun, sumber dana) diurutkan menurut tanggal buat
  // ARKAS (arkas_create_date, cadangan is_revisi) dan
  // dilabeli berurutan: RKAS Awal, Revisi 1, Revisi 2, ...

  /** @return array<string, array{tahun:int, sumber:int, nama_sumber:?string, versi:\Illuminate\Support\Collection}> */
  private function kelompokVersi(int $sekolahId): array
  {
    $semua = BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->orderBy('tahun_anggaran')
      ->orderBy('id_ref_sumber_dana')
      ->orderByRaw('CASE WHEN arkas_create_date IS NULL THEN 1 ELSE 0 END')
      ->orderBy('arkas_create_date')
      ->orderBy('is_revisi')
      ->orderBy('id')
      ->get();

    $kelompok = [];
    foreach ($semua as $a) {
      $kunci = $a->tahun_anggaran . '|' . $a->id_ref_sumber_dana;
      if (!isset($kelompok[$kunci])) {
        $kelompok[$kunci] = [
          'tahun' => (int) $a->tahun_anggaran,
          'sumber' => (int) $a->id_ref_sumber_dana,
          'nama_sumber' => $a->nama_sumber_dana,
          'versi' => collect(),
        ];
      }
      $kelompok[$kunci]['versi']->push($a);
    }
    foreach ($kelompok as $k) {
      foreach ($k['versi'] as $i => $a) {
        $a->label_versi = $i === 0 ? 'RKAS Awal' : 'Revisi ' . $i;
      }
    }
    return $kelompok;
  }

  /**
   * Tentukan id_arkas anggaran yang dipakai untuk cakupan
   * (tahun, sumber dana). $versiParam: null/kosong = bawaan
   * (versi disetujui terakhir per kelompok, cadangan versi
   * terakhir), 'semua' = semua versi, selain itu id_arkas
   * satu versi tertentu (kelompok lain tetap bawaan).
   *
   * @return string[]
   */
  private function pilihVersiIds(array $kelompok, ?int $tahun, ?int $sumber, ?string $versiParam): array
  {
    $ids = [];
    foreach ($kelompok as $k) {
      if ($tahun !== null && $k['tahun'] !== $tahun) {
        continue;
      }
      if ($sumber !== null && $k['sumber'] !== $sumber) {
        continue;
      }
      $daftar = $k['versi'];
      if ($versiParam === 'semua') {
        foreach ($daftar as $a) {
          $ids[] = $a->id_arkas;
        }
        continue;
      }
      if ($versiParam) {
        $cocok = $daftar->firstWhere('id_arkas', $versiParam);
        if ($cocok) {
          $ids[] = $cocok->id_arkas;
          continue;
        }
      }
      $disetujui = $daftar->filter(fn($a) => (int) $a->is_approve === 1)->last();
      $pilih = $disetujui ?: $daftar->last();
      if ($pilih) {
        $ids[] = $pilih->id_arkas;
      }
    }
    return $ids;
  }

  /** Pilihan untuk select Versi (kelompok dalam cakupan tahun/sumber). */
  private function pilihanVersi(array $kelompok, ?int $tahun, ?int $sumber): array
  {
    $pilihan = [];
    foreach ($kelompok as $k) {
      if ($tahun !== null && $k['tahun'] !== $tahun) {
        continue;
      }
      if ($sumber !== null && $k['sumber'] !== $sumber) {
        continue;
      }
      foreach ($k['versi'] as $a) {
        $pilihan[] = [
          'id_arkas' => $a->id_arkas,
          'label' => $k['tahun'] . ' · ' . ($k['nama_sumber'] ?? 'Sumber #' . $k['sumber'])
            . ' — ' . $a->label_versi,
          'disetujui' => (int) $a->is_approve === 1,
        ];
      }
    }
    return $pilihan;
  }

  // ── Kertas Kerja ─────────────────────────────────────────

  public function kertasKerja(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    if (!$sekolahId) {
      return view('content.kelola-bos.kertas-kerja', $konteks + [
        'baris' => null,
        'totalJumlah' => 0,
        'ringkasan' => collect(),
        'daftarTahun' => [],
        'daftarSumberDana' => collect(),
        'daftarKegiatan' => collect(),
        'daftarVersi' => [],
        'daftarBulan' => self::NAMA_BULAN,
        'bulan' => (int) now()->format('n'),
        'bulanPotong' => (int) now()->format('n'),
        'tahunAcuan' => (int) now()->format('Y'),
        'tampilan' => 'posisi',
        'totalRencana' => 0,
        'statusFilter' => '',
        'kartu' => ['terjadwal' => 0.0, 'realisasi' => 0.0, 'sisa' => 0.0, 'bisa' => 0.0],
        'tanpaPasangan' => ['jumlah' => 0.0, 'kelompok' => 0, 'rincian' => []],
        'urut' => 'kegiatan',
        'arah' => 'asc',
        'petaAlias' => [],
        'bisaTulisAlias' => false,
        'tahunTerpilih' => null,
        'sumberTerpilih' => null,
      ]);
    }

    // Bawaan Fase 1.10: tanpa parameter tahun → tahun
    // berjalan (cadangan tahun terbesar yang ada); tanpa
    // parameter sumber dana → BOS Reguler bila ada pada
    // tahun efektif. Parameter yang dikirim kosong secara
    // eksplisit ("semua") tetap dihormati.
    $daftarTahun = $this->daftarTahun($sekolahId);
    $tahunReq = $this->tahunEfektif($request, $daftarTahun);
    $kelompok = $this->kelompokVersi($sekolahId);
    $sumberReq = $request->filled('sumber_dana')
      ? $request->integer('sumber_dana')
      : ($request->has('sumber_dana') ? null : $this->sumberBawaan($kelompok, $tahunReq));
    $versiParam = $request->filled('versi') ? (string) $request->input('versi') : null;

    // ── Tiga tampilan Kertas Kerja (Fase 1.8) ──
    // Halaman ini punya tiga tampilan:
    //  - posisi  : "Posisi s.d. Bulan Ini" — semantik
    //    kumulatif Fase 1.6, tetapi titik potong bulannya
    //    OTOMATIS: tahun berjalan → bulan ini, tahun
    //    lampau → Desember, tahun depan → belum ada
    //    bulan berjalan (potong 0). Tanpa pemilih bulan.
    //  - belanja : "Bisa Dibelanjakan" — agregat kumulatif
    //    yang sama dengan titik potong yang sama, tetapi
    //    hanya baris yang masih punya sisa untuk
    //    dibelanjakan (jadwal kumulatif > 0 dan sisa > 0),
    //    termasuk tunggakan bulan-bulan lalu yang belum
    //    masuk BKU.
    //  - rencana : "Rencana Bulanan" — satu-satunya
    //    tampilan berpemilih bulan: rencana anggaran bulan
    //    pilihan (bulan depan, bulan-bulan berikutnya,
    //    maupun bulan yang sudah lewat) dengan tanda
    //    sudah/belum dibelanjakan per baris.
    $tampilan = in_array($request->input('tampilan'), ['posisi', 'belanja', 'rencana'], true)
      ? (string) $request->input('tampilan')
      : 'posisi';

    $tahunIni = (int) now()->format('Y');
    $tahunAcuan = $tahunReq ?? $tahunIni;
    $bulanPotong = $tahunAcuan === $tahunIni
      ? (int) now()->format('n')
      : ($tahunAcuan < $tahunIni ? 12 : 0);

    if ($tampilan === 'rencana') {
      $bulanBawaan = $tahunAcuan === $tahunIni
        ? min((int) now()->format('n') + 1, 12)
        : 1;
      $bulan = $request->filled('bulan')
        ? max(1, min(12, $request->integer('bulan')))
        : $bulanBawaan;
    } else {
      $bulan = $bulanPotong;
    }

    $statusFilter = in_array($request->input('status'), ['sudah', 'sebagian', 'belum', 'belum_terjadwal'], true)
      ? (string) $request->input('status')
      : '';
    if ($tampilan === 'belanja') {
      // Pada tampilan belanja status tersirat dari
      // saringannya sendiri (masih ada sisa) — saringan
      // status disembunyikan dan tidak diterapkan.
      $statusFilter = '';
    }

    $idsUtama = $this->pilihVersiIds($kelompok, $tahunReq, $sumberReq, $versiParam);
    // Ringkasan per sumber dana tidak ikut saringan sumber
    // dana, tetapi mengikuti pilihan versi & tahun.
    $idsRingkasan = $this->pilihVersiIds($kelompok, $tahunReq, null, $versiParam);

    // ref_kode ARKAS punya banyak varian per (id, tahun)
    // untuk sumber dana/bentuk pendidikan berbeda; uraian
    // & id_kode-nya sama, jadi join memakai subquery
    // distinct agar baris rapbs tidak berlipat.
    $refKodeDistinct = BosRefKode::query()
      ->select('id_ref_kode', 'tahun')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('id_ref_kode', 'tahun');

    $dasar = fn() => BosRapbs::query()
      ->from('bos_rapbs')
      ->join('bos_anggaran', function ($j) {
        $j->on('bos_anggaran.id_arkas', '=', 'bos_rapbs.id_anggaran_arkas')
          ->on('bos_anggaran.sekolah_id', '=', 'bos_rapbs.sekolah_id');
      })
      ->leftJoinSub($refKodeDistinct, 'bos_ref_kode', function ($j) {
        $j->on('bos_ref_kode.id_ref_kode', '=', 'bos_rapbs.id_ref_kode')
          ->on('bos_ref_kode.tahun', '=', 'bos_rapbs.id_ref_tahun_anggaran');
      })
      ->leftJoin('bos_ref_rekening', function ($j) {
        $j->on('bos_ref_rekening.kode_rekening', '=', 'bos_rapbs.kode_rekening')
          ->on('bos_ref_rekening.tahun', '=', 'bos_rapbs.id_ref_tahun_anggaran');
      })
      ->where('bos_rapbs.sekolah_id', $sekolahId)
      ->where('bos_rapbs.soft_delete', false);

    $saring = function ($q, array $idsVersi) use ($request) {
      $q->whereIn('bos_rapbs.id_anggaran_arkas', $idsVersi ?: ['__tidak_ada__'])
        ->when($request->filled('kegiatan'), fn($x) => $x->where('bos_rapbs.id_ref_kode', $request->input('kegiatan')))
        ->when($request->filled('cari'), function ($x) use ($request) {
          $cari = '%' . $request->input('cari') . '%';
          $x->where(function ($y) use ($cari) {
            $y->where('bos_rapbs.uraian', 'like', $cari)
              ->orWhere('bos_rapbs.kode_rekening', 'like', $cari)
              ->orWhere('bos_ref_rekening.nama_rekening', 'like', $cari)
              ->orWhere('bos_ref_kode.uraian_kode', 'like', $cari);
          });
        });
      return $q;
    };

    // ── Jadwal & realisasi lintas versi ──
    // Jadwal dari versi terpilih; realisasi BKU dijumlah
    // lintas versi dalam tahun+sumber yang sama lalu
    // dipasangkan berkunci kegiatan+rekening+uraian, karena
    // pembayaran menempel versi yang aktif saat dicatat.
    // Baris kembar digabung satu baris tampil. Rincian
    // definisinya di dataKertasKerjaLintasVersi().
    if ($tampilan === 'rencana') {
      $periodeDari = 80 + $bulan;
      $periodeSampai = 80 + $bulan;
    } else {
      $periodeDari = 81;
      $periodeSampai = 80 + $bulanPotong;
    }

    $dataLintas = $this->dataKertasKerjaLintasVersi(
      $sekolahId,
      $idsUtama,
      $periodeDari,
      $periodeSampai,
      $request->filled('kegiatan') ? (string) $request->input('kegiatan') : null,
      $request->filled('cari') ? (string) $request->input('cari') : null,
      $tampilan === 'rencana'
    );
    $totalJumlah = $dataLintas['totalJumlah'];
    $tanpaPasangan = $dataLintas['tanpaPasangan'];

    // Kartu Terjadwal & Realisasi menjumlah seluruh
    // cakupan saringan (termasuk realisasi tanpa pasangan
    // di versi terpilih) agar bisa direkonsiliasi dengan
    // Total Anggaran dan BKU. Kartu Bisa Dibelanjakan
    // adalah sisa baris yang belum terpenuhi; Sisa pada
    // tampilan lain adalah Terjadwal - Realisasi.
    $kartu = $dataLintas['kartu'];
    if ($tampilan === 'belanja') {
      $kartu['sisa'] = $kartu['bisa'];
    }

    // Ringkasan per sumber dana: saringan yang sama kecuali
    // saringan sumber dana itu sendiri.
    $ringkasan = $saring($dasar(), $idsRingkasan)
      ->groupBy('bos_anggaran.id_ref_sumber_dana', 'bos_anggaran.nama_sumber_dana')
      ->selectRaw('bos_anggaran.id_ref_sumber_dana, bos_anggaran.nama_sumber_dana, COUNT(*) as baris, SUM(bos_rapbs.jumlah) as total')
      ->orderBy('bos_anggaran.nama_sumber_dana')
      ->get();

    $kolomUrut = [
      'kegiatan' => 'bos_ref_kode.uraian_kode',
      'rekening' => 'bos_rapbs.kode_rekening',
      'uraian' => 'bos_rapbs.uraian',
      'volume' => 'bos_rapbs.volume',
      'harga' => 'bos_rapbs.harga_satuan',
      'jumlah' => 'bos_rapbs.jumlah',
      'jadwal' => 'jadwal',
      'realisasi' => 'realisasi',
      'sisa' => 'sisa',
      'tertua' => 'tertua_periode',
    ];
    $urut = $kolomUrut[$request->input('urut')] ?? null;
    $urutKunci = $urut ? $request->input('urut') : 'kegiatan';
    $arah = $this->arah($request);

    // Saring tampilan/status dan urutkan kelompok baris
    // gabungan, lalu paginasi manual 25 per halaman.
    $barisTampil = $dataLintas['baris']
      ->when($tampilan === 'belanja', fn($c) => $c->filter(fn($b) => $b->jadwal > 0 && $b->sisa > 0))
      ->when($tampilan === 'rencana', fn($c) => $c->filter(fn($b) => $b->jadwal_ada))
      ->when($statusFilter !== '', fn($c) => $c->filter(fn($b) => $b->status_kelas === $statusFilter))
      ->values()
      ->all();

    $kolomNilai = [
      'kegiatan' => fn($b) => $b->nama_kegiatan ?? '',
      'rekening' => fn($b) => $b->kode_rekening ?? '',
      'uraian' => fn($b) => $b->uraian ?? '',
      'volume' => fn($b) => (float) $b->volume,
      'harga' => fn($b) => (float) $b->harga_satuan,
      'jumlah' => fn($b) => (float) $b->jumlah,
      'jadwal' => fn($b) => (float) $b->jadwal,
      'realisasi' => fn($b) => (float) $b->realisasi,
      'sisa' => fn($b) => (float) $b->sisa,
      'tertua' => fn($b) => $b->tertua_periode ?? 999,
    ];
    usort($barisTampil, function ($a, $b) use ($tampilan, $urut, $urutKunci, $arah, $kolomNilai) {
      if ($tampilan === 'belanja' && !$urut) {
        $banding = (($a->tertua_periode ?? 999) <=> ($b->tertua_periode ?? 999))
          ?: strcasecmp((string) $a->uraian, (string) $b->uraian);
      } else {
        $nilaiA = $kolomNilai[$urutKunci]($a);
        $nilaiB = $kolomNilai[$urutKunci]($b);
        $banding = is_string($nilaiA)
          ? strcasecmp($nilaiA, (string) $nilaiB)
          : ($nilaiA <=> $nilaiB);
        if ($arah === 'desc') {
          $banding = -$banding;
        }
      }
      return $banding
        ?: strcasecmp((string) $a->kode_rekening, (string) $b->kode_rekening)
        ?: ((int) $a->urutan <=> (int) $b->urutan)
        ?: strcasecmp((string) $a->uraian, (string) $b->uraian);
    });

    $halaman = max(1, $request->integer('page', 1));
    $baris = new LengthAwarePaginator(
      array_slice($barisTampil, ($halaman - 1) * 25, 25),
      count($barisTampil),
      25,
      $halaman,
      ['path' => url('/kelola-bos/kertas-kerja'), 'query' => $request->query()]
    );

    $daftarKegiatan = BosRefKode::query()
      ->whereNotNull('id_ref_kode')
      ->whereIn('id_ref_kode', function ($q) use ($sekolahId) {
        $q->select('id_ref_kode')->from('bos_rapbs')
          ->where('sekolah_id', $sekolahId)->distinct();
      })
      ->select('id_ref_kode')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('id_ref_kode')
      ->orderBy('uraian_kode')
      ->get();

    return view('content.kelola-bos.kertas-kerja', $konteks + [
      'baris' => $baris,
      'totalJumlah' => $totalJumlah,
      'ringkasan' => $ringkasan,
      'daftarTahun' => $daftarTahun,
      'tahunTerpilih' => $tahunReq,
      'sumberTerpilih' => $sumberReq,
      'daftarSumberDana' => $this->daftarSumberDana($sekolahId),
      'daftarKegiatan' => $daftarKegiatan,
      'daftarVersi' => $this->pilihanVersi($kelompok, $tahunReq, $sumberReq),
      'daftarBulan' => self::NAMA_BULAN,
      'bulan' => $bulan,
      'bulanPotong' => $bulanPotong,
      'tahunAcuan' => $tahunAcuan,
      'tampilan' => $tampilan,
      'totalRencana' => $tampilan === 'rencana' ? $kartu['terjadwal'] : 0,
      'statusFilter' => $statusFilter,
      'kartu' => $kartu,
      'tanpaPasangan' => $tanpaPasangan,
      'urut' => $urutKunci,
      'arah' => $arah,
      'petaAlias' => $this->petaAlias($sekolahId, $baris->getCollection()->pluck('uraian')),
      'bisaTulisAlias' => $this->bisaTulisAlias(),
    ]);
  }

  /**
   * Kunci pasangan baris kertas kerja lintas versi RKAS:
   * kegiatan + rekening + uraian persis, kunci yang sama
   * dengan Perbandingan Versi (tanpa normalisasi teks).
   */
  private function kunciBarisBos($idRefKode, $kodeRekening, $uraian): string
  {
    return json_encode([(string) $idRefKode, (string) $kodeRekening, (string) $uraian]);
  }

  /**
   * Baris kertas kerja versi terpilih dengan realisasi BKU
   * LINTAS VERSI: pembayaran di ARKAS menempel baris periode
   * versi yang aktif saat belanja dicatat, jadi sesudah RKAS
   * direvisi realisasi lama tidak lagi menempel baris versi
   * terpilih dan tabel tampak belum dibelanjakan. Realisasi
   * karena itu dijumlah dari semua versi dalam sekolah +
   * tahun + sumber dana yang sama, lalu dipasangkan ke baris
   * versi terpilih berkunci kegiatan+rekening+uraian.
   *
   * Baris kembar (kunci sama persis dalam versi terpilih)
   * digabung jadi satu baris tampil: jumlah, jadwal,
   * realisasi, dan sisa dijumlah, diberi penanda
   * jumlah_baris_gabungan. Angkanya pasti, tidak ada
   * pembagian realisasi yang dikarang.
   *
   * Realisasi yang kuncinya tidak ada di versi terpilih
   * tidak hilang: dikembalikan sebagai tanpaPasangan dan
   * tetap ikut kartu Realisasi, supaya kartu bisa
   * direkonsiliasi dengan BKU.
   *
   * Bila satu (tahun, sumber) memilih lebih dari satu versi
   * sekaligus (pilihan "Semua versi"), penggabungan dan
   * pemasangan hanya di dalam versi masing-masing, agar
   * realisasi tidak terhitung berlipat di tiap versi.
   *
   * $periodeDari/$periodeSampai: rentang id_periode jadwal
   * (81-92 = Januari-Desember). Pada tampilan rencana
   * keduanya bulan pilihan dan realisasi hanya pembayaran
   * yang menempel jadwal bulan itu; selain itu realisasi
   * seluruh pembayaran baris berkunci sama.
   */
  private function dataKertasKerjaLintasVersi(
    int $sekolahId,
    array $idsVersi,
    int $periodeDari,
    int $periodeSampai,
    ?string $kegiatan,
    ?string $cari,
    bool $rencana,
    ?int $periodeBulanIni = null
  ): array {
    $kosong = [
      'baris' => collect(),
      'totalJumlah' => 0.0,
      'kartu' => ['terjadwal' => 0.0, 'realisasi' => 0.0, 'sisa' => 0.0, 'bisa' => 0.0],
      'jadwalBulanIni' => 0.0,
      'tanpaPasangan' => ['jumlah' => 0.0, 'kelompok' => 0, 'rincian' => []],
    ];
    if (!$idsVersi) {
      return $kosong;
    }

    $anggaranTerpilih = BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_arkas', $idsVersi)
      ->get()
      ->keyBy('id_arkas');
    if ($anggaranTerpilih->isEmpty()) {
      return $kosong;
    }

    // Pasangan (tahun, sumber) cakupan dan banyaknya versi
    // terpilih per pasangan.
    $pasangan = [];
    foreach ($anggaranTerpilih as $a) {
      $kunciPasangan = (int) $a->tahun_anggaran . '|' . (int) $a->id_ref_sumber_dana;
      if (!isset($pasangan[$kunciPasangan])) {
        $pasangan[$kunciPasangan] = [
          'tahun' => (int) $a->tahun_anggaran,
          'sumber' => (int) $a->id_ref_sumber_dana,
          'versi' => 0,
        ];
      }
      $pasangan[$kunciPasangan]['versi']++;
    }
    $daftarTahunScope = array_values(array_unique(array_column($pasangan, 'tahun')));
    $daftarSumberScope = array_values(array_unique(array_column($pasangan, 'sumber')));

    $kunciGrup = function (int $tahun, int $sumber, string $idAnggaran, $idRefKode, $kodeRekening, $uraian) use ($pasangan) {
      $kunciPasangan = $tahun . '|' . $sumber;
      $versiPart = ($pasangan[$kunciPasangan]['versi'] ?? 1) > 1 ? $idAnggaran : '';
      return $kunciPasangan . '|' . $versiPart . '|'
        . $this->kunciBarisBos($idRefKode, $kodeRekening, $uraian);
    };

    // Nama kegiatan & rekening untuk saringan pencarian
    // realisasi (baris versi terpilih mengambilnya lewat join).
    $petaKegiatan = [];
    foreach (BosRefKode::whereIn('tahun', $daftarTahunScope)
      ->whereNotNull('id_ref_kode')
      ->select('tahun', 'id_ref_kode')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('tahun', 'id_ref_kode')
      ->get() as $rk) {
      $petaKegiatan[(int) $rk->tahun . '|' . $rk->id_ref_kode] = $rk;
    }
    $petaRekening = [];
    foreach (BosRefRekening::whereIn('tahun', $daftarTahunScope)
      ->select('tahun', 'kode_rekening', 'nama_rekening')
      ->get() as $rr) {
      $petaRekening[(int) $rr->tahun . '|' . $rr->kode_rekening] = $rr->nama_rekening;
    }
    $cocokCari = function ($uraian, $kodeRekening, $namaRekening, $namaKegiatan, $kodeKegiatan) use ($cari) {
      if ($cari === null || $cari === '') {
        return true;
      }
      foreach ([$uraian, $kodeRekening, $namaRekening, $namaKegiatan, $kodeKegiatan] as $teks) {
        if ($teks !== null && stripos((string) $teks, $cari) !== false) {
          return true;
        }
      }
      return false;
    };

    // Baris versi terpilih.
    $refKodeDistinct = BosRefKode::query()
      ->select('id_ref_kode', 'tahun')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('id_ref_kode', 'tahun');
    $barisMentah = BosRapbs::query()
      ->from('bos_rapbs')
      ->join('bos_anggaran', function ($j) {
        $j->on('bos_anggaran.id_arkas', '=', 'bos_rapbs.id_anggaran_arkas')
          ->on('bos_anggaran.sekolah_id', '=', 'bos_rapbs.sekolah_id');
      })
      ->leftJoinSub($refKodeDistinct, 'bos_ref_kode', function ($j) {
        $j->on('bos_ref_kode.id_ref_kode', '=', 'bos_rapbs.id_ref_kode')
          ->on('bos_ref_kode.tahun', '=', 'bos_rapbs.id_ref_tahun_anggaran');
      })
      ->leftJoin('bos_ref_rekening', function ($j) {
        $j->on('bos_ref_rekening.kode_rekening', '=', 'bos_rapbs.kode_rekening')
          ->on('bos_ref_rekening.tahun', '=', 'bos_rapbs.id_ref_tahun_anggaran');
      })
      ->where('bos_rapbs.sekolah_id', $sekolahId)
      ->where('bos_rapbs.soft_delete', false)
      ->whereIn('bos_rapbs.id_anggaran_arkas', $idsVersi)
      ->when($kegiatan !== null && $kegiatan !== '', fn($x) => $x->where('bos_rapbs.id_ref_kode', $kegiatan))
      ->when($cari !== null && $cari !== '', function ($x) use ($cari) {
        $pola = '%' . $cari . '%';
        $x->where(function ($y) use ($pola) {
          $y->where('bos_rapbs.uraian', 'like', $pola)
            ->orWhere('bos_rapbs.kode_rekening', 'like', $pola)
            ->orWhere('bos_ref_rekening.nama_rekening', 'like', $pola)
            ->orWhere('bos_ref_kode.uraian_kode', 'like', $pola);
        });
      })
      ->select([
        'bos_rapbs.*',
        'bos_anggaran.tahun_anggaran',
        'bos_anggaran.id_ref_sumber_dana',
        'bos_anggaran.nama_sumber_dana',
        'bos_ref_kode.id_kode as kode_kegiatan',
        'bos_ref_kode.uraian_kode as nama_kegiatan',
      ])
      ->selectRaw('bos_ref_rekening.nama_rekening as nama_rekening')
      ->get();

    // Gabungkan baris kembar.
    $grup = [];
    $kunciDariRapbs = [];
    foreach ($barisMentah as $r) {
      $kunci = $kunciGrup(
        (int) $r->tahun_anggaran,
        (int) $r->id_ref_sumber_dana,
        (string) $r->id_anggaran_arkas,
        $r->id_ref_kode,
        $r->kode_rekening,
        $r->uraian
      );
      $kunciDariRapbs[(string) $r->id_arkas] = $kunci;
      if (!isset($grup[$kunci])) {
        $b = clone $r;
        $b->jumlah = 0.0;
        $b->volume = 0.0;
        $b->jadwal = 0.0;
        $b->jadwal_ada = false;
        $b->jadwal_bulan_ini = 0.0;
        $b->realisasi = 0.0;
        $b->realisasi_terakhir = null;
        $b->jumlah_baris_gabungan = 0;
        $b->satuan_campuran = false;
        $grup[$kunci] = ['baris' => $b, 'satuan' => []];
      }
      $b = $grup[$kunci]['baris'];
      $b->jumlah += (float) $r->jumlah;
      $b->volume += (float) $r->volume;
      if ($r->satuan !== null && $r->satuan !== '') {
        $grup[$kunci]['satuan'][(string) $r->satuan] = true;
      }
      if ((int) $r->urutan < (int) $b->urutan) {
        $b->urutan = $r->urutan;
      }
      $b->jumlah_baris_gabungan++;
    }
    foreach ($grup as $kunci => $g) {
      $b = $g['baris'];
      $daftarSatuan = array_keys($g['satuan']);
      $b->satuan_campuran = count($daftarSatuan) > 1;
      $b->satuan = $daftarSatuan ? implode(' / ', $daftarSatuan) : $b->satuan;
      // Harga gabungan = rata-rata tertimbang volume.
      if (!$b->satuan_campuran && (float) $b->volume > 0) {
        $b->harga_satuan = $b->jumlah / (float) $b->volume;
      }
    }

    // Jadwal versi terpilih per kelompok dan per bulan.
    // Query setahun penuh (81-92) supaya kolom Rincian Bulan
    // menampilkan semua bulan terjadwal baris itu di semua
    // tampilan, termasuk bulan di luar rentang tampilan
    // (mis. saringan Oktober pada Rencana Bulanan); akumulasi
    // jadwal dan jadwal_ada tetap hanya rentang tampilan.
    // Kolom v1-v4 bos_rapbs tidak dipakai: ARKAS hanya
    // mengisi v1 dengan volume total, v2-v4 selalu kosong,
    // sehingga rincian tahap lama selalu tampil T1.
    $jadwalBulan = [];
    $rincianBulanRupiah = [];
    if ($kunciDariRapbs) {
      $jadwalMentah = BosRapbsPeriode::query()
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->whereIn('id_rapbs_arkas', array_keys($kunciDariRapbs))
        ->whereBetween('id_periode', [81, 92])
        ->select('id_rapbs_arkas', 'id_periode')
        ->selectRaw('SUM(jumlah) as jadwal')
        ->groupBy('id_rapbs_arkas', 'id_periode')
        ->get();
      foreach ($jadwalMentah as $j) {
        $kunci = $kunciDariRapbs[(string) $j->id_rapbs_arkas] ?? null;
        if ($kunci === null || !isset($grup[$kunci])) {
          continue;
        }
        $periode = (int) $j->id_periode;
        $rincianBulanRupiah[$kunci][$periode] =
          ($rincianBulanRupiah[$kunci][$periode] ?? 0.0) + (float) $j->jadwal;
        if ($periode < $periodeDari || $periode > $periodeSampai) {
          continue;
        }
        $b = $grup[$kunci]['baris'];
        $b->jadwal += (float) $j->jadwal;
        $b->jadwal_ada = true;
        if ($periodeBulanIni !== null && $periode === $periodeBulanIni) {
          $b->jadwal_bulan_ini += (float) $j->jadwal;
        }
        $jadwalBulan[$kunci][$periode] =
          ($jadwalBulan[$kunci][$periode] ?? 0.0) + (float) $j->jadwal;
      }
    }

    // Realisasi BKU lintas versi dalam pasangan cakupan.
    $realisasiBulan = [];
    $tanpaPasangan = [];
    $realisasiMentah = BosKasUmum::query()
      ->from('bos_kas_umum as bku')
      ->join('bos_rapbs_periode as per', function ($j) {
        $j->on('per.id_arkas', '=', 'bku.id_rapbs_periode')
          ->on('per.sekolah_id', '=', 'bku.sekolah_id');
      })
      ->join('bos_rapbs as rp', function ($j) {
        $j->on('rp.id_arkas', '=', 'per.id_rapbs_arkas')
          ->on('rp.sekolah_id', '=', 'per.sekolah_id');
      })
      ->join('bos_anggaran as ag', function ($j) {
        $j->on('ag.id_arkas', '=', 'rp.id_anggaran_arkas')
          ->on('ag.sekolah_id', '=', 'rp.sekolah_id');
      })
      ->where('bku.sekolah_id', $sekolahId)
      ->where('bku.soft_delete', false)
      ->whereIn('bku.id_ref_bku', self::JENIS_BELANJA)
      ->whereNotNull('bku.id_rapbs_periode')
      ->whereIn('ag.tahun_anggaran', $daftarTahunScope)
      ->whereIn('ag.id_ref_sumber_dana', $daftarSumberScope)
      ->when($kegiatan !== null && $kegiatan !== '', fn($x) => $x->where('rp.id_ref_kode', $kegiatan))
      ->select([
        'ag.tahun_anggaran',
        'ag.id_ref_sumber_dana',
        'rp.id_anggaran_arkas',
        'rp.id_ref_kode',
        'rp.kode_rekening',
        'rp.uraian',
        'per.id_periode',
      ])
      ->selectRaw('SUM(bku.saldo) as realisasi, MAX(bku.tanggal_transaksi) as realisasi_terakhir, COUNT(*) as jumlah_bku')
      ->groupBy(
        'ag.tahun_anggaran',
        'ag.id_ref_sumber_dana',
        'rp.id_anggaran_arkas',
        'rp.id_ref_kode',
        'rp.kode_rekening',
        'rp.uraian',
        'per.id_periode'
      )
      ->get();

    foreach ($realisasiMentah as $rea) {
      $tahun = (int) $rea->tahun_anggaran;
      $sumber = (int) $rea->id_ref_sumber_dana;
      if (!isset($pasangan[$tahun . '|' . $sumber])) {
        continue;
      }
      if ($rencana && (int) $rea->id_periode !== $periodeSampai) {
        continue;
      }
      $refKegiatan = $petaKegiatan[$tahun . '|' . $rea->id_ref_kode] ?? null;
      $namaRekening = $petaRekening[$tahun . '|' . $rea->kode_rekening] ?? null;
      if (!$cocokCari(
        $rea->uraian,
        $rea->kode_rekening,
        $namaRekening,
        $refKegiatan->uraian_kode ?? null,
        $refKegiatan->id_kode ?? null
      )) {
        continue;
      }
      $kunci = $kunciGrup(
        $tahun,
        $sumber,
        (string) $rea->id_anggaran_arkas,
        $rea->id_ref_kode,
        $rea->kode_rekening,
        $rea->uraian
      );
      if (isset($grup[$kunci])) {
        $b = $grup[$kunci]['baris'];
        $b->realisasi += (float) $rea->realisasi;
        if ($rea->realisasi_terakhir
          && ($b->realisasi_terakhir === null || $rea->realisasi_terakhir > $b->realisasi_terakhir)) {
          $b->realisasi_terakhir = $rea->realisasi_terakhir;
        }
        $realisasiBulan[$kunci][(int) $rea->id_periode] =
          ($realisasiBulan[$kunci][(int) $rea->id_periode] ?? 0.0) + (float) $rea->realisasi;
      } else {
        if (!isset($tanpaPasangan[$kunci])) {
          $tanpaPasangan[$kunci] = [
            'uraian' => $rea->uraian,
            'kode_rekening' => $rea->kode_rekening,
            'nama_rekening' => $namaRekening,
            'kode_kegiatan' => $refKegiatan->id_kode ?? null,
            'nama_kegiatan' => $refKegiatan->uraian_kode ?? null,
            'jumlah' => 0.0,
            'jumlah_bku' => 0,
          ];
        }
        $tanpaPasangan[$kunci]['jumlah'] += (float) $rea->realisasi;
        $tanpaPasangan[$kunci]['jumlah_bku'] += (int) $rea->jumlah_bku;
      }
    }

    // Sisa, status, dan bulan jadwal tertua belum lunas.
    $totalJumlah = 0.0;
    $terjadwal = 0.0;
    $realisasiBerpasangan = 0.0;
    $bisa = 0.0;
    $jadwalBulanIni = 0.0;
    $barisHasil = [];
    foreach ($grup as $kunci => $g) {
      $b = $g['baris'];
      $b->sisa = $b->jadwal - $b->realisasi;
      $b->status_kelas = match (true) {
        $b->jadwal > 0 && $b->realisasi >= $b->jadwal => 'sudah',
        $b->realisasi > 0 && $b->realisasi < $b->jadwal => 'sebagian',
        $b->realisasi == 0 && $b->jadwal > 0 => 'belum',
        default => 'belum_terjadwal',
      };
      $b->tertua_periode = null;
      if (!$rencana) {
        for ($periode = 81; $periode <= $periodeSampai; $periode++) {
          $jadwalBulanIniGrup = $jadwalBulan[$kunci][$periode] ?? 0.0;
          $realisasiBulanIniGrup = $realisasiBulan[$kunci][$periode] ?? 0.0;
          if ($jadwalBulanIniGrup > 0 && $realisasiBulanIniGrup < $jadwalBulanIniGrup) {
            $b->tertua_periode = $periode;
            break;
          }
        }
      }
      // Rincian Bulan: angka bulan terjadwal urut 1-12
      // (bentuk "1: 5 · 10: 5" = bulan: volume),
      // dengan volume bulan itu (rupiah jadwal dibagi harga
      // satuan). Volume hanya ditampilkan bila bersih untuk
      // semua bulan baris ini (hasil bagi pas sampai dua
      // desimal, satuan tidak campuran, harga satuan ada);
      // bila tidak, semua bulan baris ini tampil rupiahnya
      // apa adanya agar tidak mengarang volume. Baris tanpa
      // jadwal tampil "-".
      $b->rincian_bulan = '-';
      $perBulan = array_filter(
        $rincianBulanRupiah[$kunci] ?? [],
        fn($rupiah) => $rupiah != 0.0
      );
      if ($perBulan) {
        ksort($perBulan);
        $harga = (float) $b->harga_satuan;
        $volumeBersih = empty($b->satuan_campuran) && $harga > 0;
        if ($volumeBersih) {
          foreach ($perBulan as $rupiah) {
            $volumeBulan = $rupiah / $harga;
            if (abs($volumeBulan - round($volumeBulan, 2)) > 0.000001) {
              $volumeBersih = false;
              break;
            }
          }
        }
        $potongan = [];
        foreach ($perBulan as $periode => $rupiah) {
          if ($volumeBersih) {
            $volumeBulan = round($rupiah / $harga, 2);
            $angka = $volumeBulan == (int) $volumeBulan
              ? (string) (int) $volumeBulan
              : rtrim(rtrim(number_format($volumeBulan, 2, ',', '.'), '0'), ',');
          } else {
            $angka = 'Rp' . number_format($rupiah, 0, ',', '.');
          }
          $potongan[] = ($periode - 80) . ': ' . $angka;
        }
        $b->rincian_bulan = implode(' · ', $potongan);
      }
      $totalJumlah += $b->jumlah;
      $terjadwal += $b->jadwal;
      $realisasiBerpasangan += $b->realisasi;
      $jadwalBulanIni += $b->jadwal_bulan_ini;
      if ($b->jadwal > 0 && $b->sisa > 0) {
        $bisa += $b->sisa;
      }
      $barisHasil[] = $b;
    }

    $rincianTanpaPasangan = array_values($tanpaPasangan);
    usort($rincianTanpaPasangan, fn($a, $b) => $b['jumlah'] <=> $a['jumlah']);
    $jumlahTanpaPasangan = array_sum(array_column($rincianTanpaPasangan, 'jumlah'));
    $realisasiTotal = $realisasiBerpasangan + $jumlahTanpaPasangan;

    return [
      'baris' => collect($barisHasil),
      'totalJumlah' => $totalJumlah,
      'kartu' => [
        'terjadwal' => $terjadwal,
        'realisasi' => $realisasiTotal,
        'sisa' => $terjadwal - $realisasiTotal,
        'bisa' => $bisa,
      ],
      'jadwalBulanIni' => $jadwalBulanIni,
      'tanpaPasangan' => [
        'jumlah' => $jumlahTanpaPasangan,
        'kelompok' => count($rincianTanpaPasangan),
        'rincian' => $rincianTanpaPasangan,
      ],
    ];
  }

  // ── Perbandingan Versi ───────────────────────────────────

  public function perbandingan(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    $kosong = [
      'hasil' => null,
      'daftarTahun' => $sekolahId ? $this->daftarTahun($sekolahId) : [],
      'daftarSumberDana' => $sekolahId ? $this->daftarSumberDana($sekolahId) : collect(),
      'daftarVersi' => [],
      'tahunTerpilih' => null,
      'sumberTerpilih' => null,
      'versiATerpilih' => '',
      'versiBTerpilih' => '',
    ];
    if (!$sekolahId) {
      return view('content.kelola-bos.perbandingan', $konteks + $kosong);
    }

    // Bawaan Fase 1.10 sama seperti Kertas Kerja: tahun
    // berjalan & BOS Reguler bila parameternya tidak
    // dikirim sama sekali.
    $tahunReq = $this->tahunEfektif($request, $kosong['daftarTahun']);
    $kelompok = $this->kelompokVersi($sekolahId);
    $sumberReq = $request->filled('sumber_dana')
      ? $request->integer('sumber_dana')
      : ($request->has('sumber_dana') ? null : $this->sumberBawaan($kelompok, $tahunReq));
    $kosong['daftarVersi'] = $this->pilihanVersi($kelompok, $tahunReq, $sumberReq);
    $kosong['tahunTerpilih'] = $tahunReq;
    $kosong['sumberTerpilih'] = $sumberReq;

    // Bawaan versi (Fase 1.10): A = versi disetujui
    // terakhir pada (tahun, sumber) efektif; B = versi
    // terbaru yang berbeda dari A — memunculkan draf
    // yang sedang dikerjakan (mis. Revisi 3) — cadangan
    // versi sebelum A, terakhir A itu sendiri. Bawaan
    // hanya bila parameternya tidak dikirim sama sekali.
    $grupScope = null;
    foreach ($kelompok as $k) {
      if (($tahunReq === null || $k['tahun'] === $tahunReq)
        && ($sumberReq === null || $k['sumber'] === $sumberReq)) {
        $grupScope = $k;
        break;
      }
    }
    if ($request->has('versi_a')) {
      $idA = (string) $request->input('versi_a', '');
    } else {
      $idA = '';
      if ($grupScope) {
        $disetujui = $grupScope['versi']->filter(fn($a) => (int) $a->is_approve === 1)->last();
        $pilihA = $disetujui ?: $grupScope['versi']->last();
        $idA = $pilihA ? (string) $pilihA->id_arkas : '';
      }
    }
    if ($request->has('versi_b')) {
      $idB = (string) $request->input('versi_b', '');
    } else {
      // Kelompok pemilik A (bisa berbeda dari kelompok
      // cakupan bila A dipilih eksplisit).
      $grupB = $grupScope;
      foreach ($kelompok as $k) {
        if ($k['versi']->contains(fn($a) => (string) $a->id_arkas === $idA)) {
          $grupB = $k;
          break;
        }
      }
      $idB = '';
      if ($grupB) {
        $daftar = $grupB['versi'];
        $terbaru = $daftar->last();
        if ($terbaru && (string) $terbaru->id_arkas !== $idA) {
          $idB = (string) $terbaru->id_arkas;
        } else {
          $idx = $daftar->search(fn($a) => (string) $a->id_arkas === $idA);
          $idB = ($idx !== false && $idx > 0)
            ? (string) $daftar[$idx - 1]->id_arkas
            : $idA;
        }
      }
    }
    $kosong['versiATerpilih'] = $idA;
    $kosong['versiBTerpilih'] = $idB;
    if (!$idA || !$idB || $idA === $idB) {
      return view('content.kelola-bos.perbandingan', $konteks + $kosong);
    }

    $versiA = BosAnggaran::where('sekolah_id', $sekolahId)->where('id_arkas', $idA)->first();
    $versiB = BosAnggaran::where('sekolah_id', $sekolahId)->where('id_arkas', $idB)->first();
    if (!$versiA || !$versiB) {
      return view('content.kelola-bos.perbandingan', $konteks + $kosong);
    }
    // Label versi dari kelompoknya masing-masing.
    foreach ($kelompok as $k) {
      foreach ($k['versi'] as $a) {
        if ($a->id_arkas === $idA) {
          $versiA->label_versi = $a->label_versi;
        }
        if ($a->id_arkas === $idB) {
          $versiB->label_versi = $a->label_versi;
        }
      }
    }

    $agregat = function (string $idArkas) use ($sekolahId) {
      return BosRapbs::where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->where('id_anggaran_arkas', $idArkas)
        ->groupBy('id_ref_kode', 'kode_rekening', 'uraian')
        ->selectRaw('id_ref_kode, kode_rekening, uraian, SUM(volume) as volume, SUM(jumlah) as jumlah, COUNT(*) as baris')
        ->get()
        ->keyBy(fn($r) => $r->id_ref_kode . '|' . $r->kode_rekening . '|' . $r->uraian);
    };
    $aggA = $agregat($idA);
    $aggB = $agregat($idB);

    $tahunBanding = (int) $versiA->tahun_anggaran;
    $petaKegiatan = BosRefKode::where('tahun', $tahunBanding)
      ->whereNotNull('id_ref_kode')
      ->select('id_ref_kode')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('id_ref_kode')
      ->get()
      ->keyBy('id_ref_kode');
    $petaRekening = BosRefRekening::where('tahun', $tahunBanding)
      ->pluck('nama_rekening', 'kode_rekening');

    $hitung = ['berubah' => 0, 'baru' => 0, 'hilang' => 0, 'tetap' => 0];
    $perKegiatan = [];
    foreach ($aggA->keys()->merge($aggB->keys())->unique() as $kunci) {
      $a = $aggA->get($kunci);
      $b = $aggB->get($kunci);
      $acuan = $a ?: $b;
      $volA = $a ? (float) $a->volume : 0.0;
      $volB = $b ? (float) $b->volume : 0.0;
      $jumA = $a ? (float) $a->jumlah : 0.0;
      $jumB = $b ? (float) $b->jumlah : 0.0;
      $kelas = match (true) {
        $a === null => 'baru',
        $b === null => 'hilang',
        $volA !== $volB || $jumA !== $jumB => 'berubah',
        default => 'tetap',
      };
      $hitung[$kelas]++;

      $idKegiatan = (string) $acuan->id_ref_kode;
      if (!isset($perKegiatan[$idKegiatan])) {
        $perKegiatan[$idKegiatan] = [
          'id_kode' => $petaKegiatan->get($idKegiatan)->id_kode ?? '',
          'uraian_kode' => $petaKegiatan->get($idKegiatan)->uraian_kode ?? 'Kegiatan lain-lain',
          'totalA' => 0.0,
          'totalB' => 0.0,
          'baris' => [],
        ];
      }
      $perKegiatan[$idKegiatan]['totalA'] += $jumA;
      $perKegiatan[$idKegiatan]['totalB'] += $jumB;
      if ($kelas !== 'tetap') {
        $perKegiatan[$idKegiatan]['baris'][] = [
          'uraian' => $acuan->uraian,
          'kode_rekening' => $acuan->kode_rekening,
          'nama_rekening' => $petaRekening->get($acuan->kode_rekening),
          'volume_a' => $volA,
          'volume_b' => $volB,
          'jumlah_a' => $jumA,
          'jumlah_b' => $jumB,
          'selisih' => $jumB - $jumA,
          'kelas' => $kelas,
        ];
      }
    }
    // Urutkan kegiatan menurut nama; baris di dalamnya menurut uraian.
    $perKegiatan = collect($perKegiatan)
      ->sortBy('uraian_kode')
      ->map(function ($k) {
        $k['baris'] = collect($k['baris'])->sortBy('uraian')->values()->all();
        return $k;
      })
      ->values()
      ->all();

    $totalA = (float) $aggA->sum('jumlah');
    $totalB = (float) $aggB->sum('jumlah');

    $kosong['hasil'] = [
      'versiA' => $versiA,
      'versiB' => $versiB,
      'totalA' => $totalA,
      'totalB' => $totalB,
      'selisih' => $totalB - $totalA,
      'hitung' => $hitung,
      'perKegiatan' => $perKegiatan,
    ];
    return view('content.kelola-bos.perbandingan', $konteks + $kosong);
  }

  // ── Referensi: Kode Barang ───────────────────────────────

  public function referensiBarang(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    if (!$sekolahId) {
      return view('content.kelola-bos.referensi-barang', $konteks + [
        'baris' => null,
        'daftarTahun' => [],
        'daftarBlok' => [],
        'daftarRekening' => [],
        'urut' => 'nama',
        'arah' => 'asc',
        'petaAlias' => [],
        'bisaTulisAlias' => false,
        'tahunTerpilih' => null,
        'terbatasRekening' => false,
        'bisaDibatasiRekening' => false,
      ]);
    }

    $kolomUrut = ['nama' => 'nama_barang', 'harga' => 'harga_barang'];
    $urutReq = $request->input('urut');
    $urutKunci = isset($kolomUrut[$urutReq]) ? $urutReq : 'nama';
    $arah = $this->arah($request);

    $daftarTahun = BosRefAcuanBarang::query()
      ->distinct()->orderByDesc('tahun')->pluck('tahun')->map(fn($t) => (int) $t)->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);

    // Pembatasan rekening (Fase 1.11): secara bawaan
    // hanya barang pada rekening yang pernah dipakai
    // kertas kerja sekolah ini yang tampil — katalog
    // SSH nasional memuat barang semua sektor (sapi,
    // perahu, bioflok) yang tidak pernah bisa
    // dibelanjakan sekolah. ?semua=1 menonaktifkannya.
    $rekeningTerpakai = $this->rekeningTerpakai($sekolahId);
    $terbatasRekening = $rekeningTerpakai !== [] && $request->input('semua') !== '1';

    // Daftar rekening untuk saringan: hanya rekening
    // yang benar-benar punya barang di katalog pada
    // cakupan saat ini (dibatasi rekening sekolah,
    // tahun, DAN kata pencarian bila ada — jadi sesudah
    // mencari, daftar rekeningnya menyempit ke rekening
    // yang punya barang cocok saja), lengkap dengan
    // nama rekeningnya.
    // Mode pencarian nama (2 sasaran × 2 cara) +
    // kata pengecualian; pilihan tak dikenal jatuh ke
    // bawaan berawalan kata pada nama barang.
    $modeCari = (string) $request->input('mode', 'kata-barang');
    if (!in_array($modeCari, ['kata-barang', 'substring-barang', 'kata-lengkap', 'substring-lengkap'], true)) {
      $modeCari = 'kata-barang';
    }
    $tanpaCari = $request->input('tanpa');
    $adaCari = $request->filled('cari') || $request->filled('tanpa');


    $kodeRekeningAda = BosRefAcuanBarang::query()
      ->when($terbatasRekening, fn($x) => $x->whereIn('kode_rekening', $rekeningTerpakai))
      ->when($tahunEfektif !== null, fn($x) => $x->where('tahun', $tahunEfektif))
      ->when($adaCari, function ($x) use ($request, $modeCari, $tanpaCari) {
        $this->terapkanCariBarang($x, $request->input('cari'), $modeCari, $tanpaCari);
      })
      ->distinct()->orderBy('kode_rekening')->pluck('kode_rekening')
      ->filter()->values()->all();
    // Rekening yang sedang dipilih tetap ditampilkan
    // di daftar walau sedang tidak punya hasil, agar
    // pilihan pengguna tidak hilang dari tampilan.
    $rekeningDipilih = $request->input('rekening');
    if ($rekeningDipilih && !in_array($rekeningDipilih, $kodeRekeningAda, true)) {
      $kodeRekeningAda[] = $rekeningDipilih;
      sort($kodeRekeningAda);
    }
    $petaNamaRekening = BosRefRekening::whereIn('kode_rekening', $kodeRekeningAda)
      ->pluck('nama_rekening', 'kode_rekening')->all();
    $daftarRekening = collect($kodeRekeningAda)
      ->map(fn($kode) => ['kode' => $kode, 'nama' => $petaNamaRekening[$kode] ?? null])
      ->all();

    $kueri = BosRefAcuanBarang::query()
      ->when($terbatasRekening, fn($x) => $x->whereIn('kode_rekening', $rekeningTerpakai))
      ->when($tahunEfektif !== null, fn($x) => $x->where('tahun', $tahunEfektif))
      ->when($request->filled('blok'), fn($x) => $x->where('blok_id', 'like', $request->input('blok') . '%'))
      ->when($request->filled('rekening'), fn($x) => $x->where('kode_rekening', $request->input('rekening')))
      ->when($adaCari, function ($x) use ($request, $modeCari, $tanpaCari) {
        $this->terapkanCariBarang($x, $request->input('cari'), $modeCari, $tanpaCari);
      });

    // Urutan Nama menurut NAMA BARANG ASLI (potongan
    // terakhir nama gabungan ARKAS), bukan menurut
    // awalan kelompok "Belanja ..." yang sama semua —
    // SUBSTRING_INDEX hanya ada di MySQL/MariaDB,
    // mesin lain jatuh ke nama penuh.
    if ($urutKunci === 'nama'
      && in_array(\Illuminate\Support\Facades\DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
      $kueri->orderByRaw("SUBSTRING_INDEX(nama_barang, '-', -1) {$arah}")
        ->orderBy('nama_barang');
    } else {
      $kueri->orderBy($kolomUrut[$urutKunci], $arah)
        ->orderBy('nama_barang');
    }

    $baris = $kueri->paginate(25)->withQueryString();

    // Pecah tampilan per baris: nama gabungan ARKAS
    // "Kelompok-Sub-Nama Barang" ditampilkan sebagai
    // nama barang (potongan terakhir) + jalur kelompok;
    // kode barang gabungan dipecah kepala + ekor (ekor
    // = kode rekening tanpa titik). Kata pencarian
    // disorot dengan <mark> pada nama barang & kode.
    // Kolom Kode Kegiatan: kegiatan yang benar-benar
    // pernah dipakai membelanjakan barang ini di kertas
    // kerja (semua sekolah pada basis data ini) —
    // pertama menurut barang persisnya (id_barang),
    // cadangannya menurut rekening barang itu; yang
    // ditampilkan yang paling sering dipakai. Kode
    // hanya dipakai bila kode itu ada di daftar
    // kegiatan tahun katalog barangnya, karena makna
    // kode kegiatan bisa bergeser antar tahun; nama
    // kegiatannya diambil dari tahun yang sama.
    $halamanIni = $baris->getCollection();
    $hitungPasangan = function (string $kolom, array $nilai) {
      if ($nilai === []) {
        return collect();
      }
      return BosRapbs::query()
        ->join('bos_ref_kode', 'bos_ref_kode.id_ref_kode', '=', 'bos_rapbs.id_ref_kode')
        ->whereIn('bos_rapbs.' . $kolom, $nilai)
        ->groupBy('bos_rapbs.' . $kolom, 'bos_ref_kode.id_kode')
        ->selectRaw('bos_rapbs.' . $kolom . ' as kunci, bos_ref_kode.id_kode as kode_kegiatan, COUNT(*) as jumlah')
        ->orderByDesc('jumlah')
        ->get()
        ->groupBy('kunci');
    };
    $pasanganBarang = $hitungPasangan('id_barang', $halamanIni->pluck('id_barang')->filter()->unique()->all());
    $pasanganRekening = $hitungPasangan('kode_rekening', $halamanIni->pluck('kode_rekening')->filter()->unique()->all());
    $kodeKandidat = collect($pasanganBarang)->flatten()
      ->merge(collect($pasanganRekening)->flatten())
      ->pluck('kode_kegiatan')->unique()->all();
    $namaKegiatan = [];
    $tahunHalaman = $halamanIni->pluck('tahun')->filter()->unique()->all();
    if ($kodeKandidat !== [] && $tahunHalaman !== []) {
      foreach (BosRefKode::whereIn('id_kode', $kodeKandidat)->whereIn('tahun', $tahunHalaman)->get(['id_kode', 'uraian_kode', 'tahun']) as $rk) {
        $namaKegiatan[(int) $rk->tahun][$rk->id_kode] = $rk->uraian_kode;
      }
    }
    $namaRekeningTahun = [];
    foreach (BosRefRekening::whereIn('kode_rekening', $halamanIni->pluck('kode_rekening')->filter()->unique()->all())->get(['kode_rekening', 'nama_rekening', 'tahun']) as $rr) {
      $namaRekeningTahun[$rr->kode_rekening][(int) $rr->tahun] = $rr->nama_rekening;
    }

    $cari = $request->input('cari');
    foreach ($baris->getCollection() as $b) {
      $nama = (string) ($b->nama_barang ?? '');
      $pos = strrpos($nama, '-');
      $tampil = $pos !== false ? trim(substr($nama, $pos + 1)) : $nama;
      $jalur = $pos !== false ? trim(substr($nama, 0, $pos)) : null;
      if ($tampil === '') {
        $tampil = $nama;
        $jalur = null;
      }
      $b->nama_tampil_html = $this->sorotTeks($tampil !== '' ? $tampil : '-', $cari);
      // Jalur kelompok hanya disorot pada mode nama
      // lengkap (di sana jalur memang dasar pencocokan);
      // pada mode nama barang menyorotnya — mis. "Bel"
      // pada "Belanja" — akan menyesatkan.
      $b->jalur_html = $jalur
        ? (str_ends_with($modeCari, 'lengkap') ? $this->sorotTeks($jalur, $cari) : e($jalur))
        : null;

      $b->rekening_html = $this->sorotTeks((string) ($b->kode_rekening ?? '-'), $cari);
      $perKode = $namaRekeningTahun[$b->kode_rekening] ?? [];
      $b->nama_rekening = $perKode[(int) $b->tahun] ?? ($perKode === [] ? null : end($perKode));
      // Sah di ARKAS hanya bila kode rekeningnya ada di
      // daftar rekening (ref_rekening) pada tahun
      // katalog barang itu sendiri; katalog nasional
      // memuat kode dari bagan yang lebih luas.
      $b->rekening_ada = isset($perKode[(int) $b->tahun]);
      $kegiatanTerpilih = null;
      foreach ([$pasanganBarang->get($b->id_barang), $pasanganRekening->get($b->kode_rekening)] as $daftarPasangan) {
        if (!$daftarPasangan) {
          continue;
        }
        foreach ($daftarPasangan as $pasangan) {
          if (isset($namaKegiatan[(int) $b->tahun][$pasangan->kode_kegiatan])) {
            $kegiatanTerpilih = $pasangan;
            break 2;
          }
        }
      }
      $b->kegiatan_kode = $kegiatanTerpilih?->kode_kegiatan;
      $b->kegiatan_nama = $kegiatanTerpilih
        ? ($namaKegiatan[(int) $b->tahun][$kegiatanTerpilih->kode_kegiatan] ?? null) : null;
      $b->kegiatan_jumlah = $kegiatanTerpilih?->jumlah;
    }

    return view('content.kelola-bos.referensi-barang', $konteks + [
      'baris' => $baris,
      'daftarTahun' => $daftarTahun,
      'tahunTerpilih' => $tahunEfektif,
      'daftarBlok' => BosRefAcuanBarang::query()
        ->distinct()->orderBy('blok_id')->pluck('blok_id')->all(),
      'daftarRekening' => $daftarRekening,
      'urut' => $urutKunci,
      'arah' => $arah,
      'petaAlias' => [],
      'bisaTulisAlias' => $this->bisaTulisAlias(),
      'terbatasRekening' => $terbatasRekening,
      'bisaDibatasiRekening' => $rekeningTerpakai !== [],
    ]);
  }

  /**
   * Saringan pencarian Referensi Barang, mengikuti
   * mode yang dipilih pengguna (bawaan kata-barang):
   *
   * Sasaran nama ada dua: NAMA BARANG ASLI (potongan
   * terakhir nama gabungan ARKAS sesudah "-" terakhir)
   * atau NAMA LENGKAP (termasuk jalur kelompoknya).
   * Cara mencocokkan ada dua: BERAWALAN KATA (sebuah
   * kata pencarian cocok bila ada kata di sasaran yang
   * diawali kata itu — "bel" menemukan "Bel..." tetapi
   * tidak menyeret "Pembelian") atau MENGANDUNG (kata
   * boleh muncul di mana saja di sasaran). Beberapa
   * kata dipisah spasi harus cocok semuanya.
   *
   * Kode barang & kode rekening selalu dicocokkan
   * sebagai substring apa adanya, di semua mode.
   * Isian $tanpa mengecualikan baris yang sasarannya
   * mengandung kata itu ("mengandung ini tapi tidak
   * mengandung ini").
   *
   * SUBSTRING_INDEX hanya ada di MySQL/MariaDB; di
   * mesin lain sasaran nama barang jatuh ke nama
   * lengkap.
   *
   * Kode khusus per kata pada isian pencarian:
   *   "kata" / "dua kata" = kata/frasa utuh berdiri
   *     sendiri; kata* = ada kata berawalan kata itu;
   *     *kata = ada kata berakhiran kata itu;
   *     *kata* = mengandung kata itu di mana saja;
   *     #kata = kecualikan (setara isian $tanpa);
   *     # menerima pola juga: #kata* = tidak ada
   *     kata berawalan kata itu, #"kata" = tanpa
   *     kata utuh itu. Tanda * di tengah (kata*akhir)
   *     berarti SATU kata yang berawalan kata dan
   *     berakhiran akhir. Semua istilah positif
   *     harus cocok sekaligus (DAN), pengecualian
   *     menyaring hasil akhirnya.
   *   Kata biasa mengikuti mode di atas. Untuk kode
   *   utuh/awalan/akhiran, tanda pisah pada sasaran
   *   (-, /, kurung) diseragamkan menjadi spasi dan
   *   sasaran diapit spasi sebelum dicocokkan.
   */
  private function terapkanCariBarang($kueri, mixed $cari, string $mode = 'kata-barang', mixed $tanpa = null): void
  {
    $cari = trim((string) ($cari ?? ''));
    $tanpa = trim((string) ($tanpa ?? ''));
    if ($cari === '' && $tanpa === '') {
      return;
    }
    $mysql = in_array(
      \Illuminate\Support\Facades\DB::connection()->getDriverName(),
      ['mysql', 'mariadb'],
      true
    );
    $sasaran = str_ends_with($mode, 'lengkap') || !$mysql
      ? 'nama_barang'
      : "SUBSTRING_INDEX(nama_barang, '-', -1)";
    $modeKata = str_starts_with($mode, 'kata');
    $esc = fn(string $teks) => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $teks);

    $polaGlob = function (string $token) use ($esc): string {
      return '% ' . implode('%', array_map($esc, explode('*', $token))) . ' %';
    };
    preg_match_all('/(#)?"([^"]+)"|(\S+)/u', $cari, $cocok, PREG_SET_ORDER);
    $istilah = [];
    $kecualiMentah = [];
    $kecualiPola = [];
    if ($tanpa !== '') {
      $kecualiMentah[] = $tanpa;
    }
    foreach ($cocok as $c) {
      $negasi = ($c[1] ?? '') === '#';
      if (($c[2] ?? '') !== '') {
        if ($negasi) {
          $kecualiPola[] = '% ' . $esc($c[2]) . ' %';
        } else {
          $istilah[] = ['utuh', $c[2]];
        }
        continue;
      }
      $token = $c[3] ?? '';
      if ($token === '') {
        continue;
      }
      if (!$negasi && str_starts_with($token, '#') && strlen($token) > 1) {
        $negasi = true;
        $token = substr($token, 1);
      }
      if ($token === '') {
        continue;
      }
      if ($negasi) {
        if (str_contains($token, '*')) {
          $kecualiPola[] = $polaGlob($token);
        } else {
          $kecualiMentah[] = $token;
        }
        continue;
      }
      $diAwal = str_starts_with($token, '*');
      $diAkhir = str_ends_with($token, '*') && strlen($token) > 1;
      $inti = trim($token, '*');
      if ($inti === '') {
        continue;
      }
      if (str_contains($inti, '*')) {
        $istilah[] = ['glob', $token];
      } elseif ($diAwal && $diAkhir) {
        $istilah[] = ['mengandung', $inti];
      } elseif ($diAwal) {
        $istilah[] = ['akhiran', $inti];
      } elseif ($diAkhir) {
        $istilah[] = ['awalan', $inti];
      } else {
        $istilah[] = ['biasa', $token];
      }
    }
    $norm = "CONCAT(' ', REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$sasaran}, '-', ' '), '/', ' '), '(', ' '), ')', ' '), '[', ' '), ']', ' '), ' ')";
    foreach ($kecualiMentah as $kataKecuali) {
      $kueri->whereRaw("{$sasaran} NOT LIKE ?", ['%' . $esc($kataKecuali) . '%']);
    }
    foreach ($kecualiPola as $polaKecuali) {
      $kueri->whereRaw("{$norm} NOT LIKE ?", [$polaKecuali]);
    }
    if ($istilah === []) {
      return;
    }

    $kueri->where(function ($y) use ($cari, $istilah, $sasaran, $norm, $modeKata, $esc, $polaGlob) {
      $y->where('id_barang', 'like', '%' . $cari . '%')
        ->orWhere('kode_rekening', 'like', '%' . $cari . '%')
        ->orWhere(function ($z) use ($istilah, $sasaran, $norm, $modeKata, $esc, $polaGlob) {
          foreach ($istilah as [$jenis, $kata]) {
            $e = $esc($kata);
            if ($jenis === 'utuh') {
              $z->whereRaw("{$norm} LIKE ?", ['% ' . $e . ' %']);
            } elseif ($jenis === 'awalan') {
              $z->whereRaw("{$norm} LIKE ?", ['% ' . $e . '%']);
            } elseif ($jenis === 'akhiran') {
              $z->whereRaw("{$norm} LIKE ?", ['%' . $e . ' %']);
            } elseif ($jenis === 'glob') {
              $z->whereRaw("{$norm} LIKE ?", [$polaGlob($kata)]);
            } elseif ($jenis === 'mengandung') {
              $z->whereRaw("{$sasaran} LIKE ?", ['%' . $e . '%']);
            } elseif (!$modeKata) {
              $z->whereRaw("{$sasaran} LIKE ?", ['%' . $e . '%']);
            } else {
              $z->where(function ($w) use ($e, $sasaran) {
                $w->whereRaw("{$sasaran} LIKE ?", [$e . '%'])
                  ->orWhereRaw("{$sasaran} LIKE ?", ['% ' . $e . '%'])
                  ->orWhereRaw("{$sasaran} LIKE ?", ['%/' . $e . '%'])
                  ->orWhereRaw("{$sasaran} LIKE ?", ['%(' . $e . '%'])
                  ->orWhereRaw("{$sasaran} LIKE ?", ['%-' . $e . '%']);
              });
            }
          }
        });
    });
  }

  /**
   * Bungkus potongan teks yang cocok dengan kata
   * pencarian memakai <mark>, aman dari suntikan HTML:
   * teks dipecah lebih dulu pada kecocokannya, lalu
   * setiap potongan di-escape terpisah. Tanpa kata
   * pencarian hasilnya teks ter-escape biasa.
   */
  private function sorotTeks(string $teks, mixed $cari): string
  {
    $cari = trim((string) ($cari ?? ''));
    if ($cari === '') {
      return e($teks);
    }
    $bagian = preg_split(
      '/(' . preg_quote($cari, '/') . ')/iu',
      $teks,
      -1,
      PREG_SPLIT_DELIM_CAPTURE
    );
    $html = '';
    foreach ($bagian ?: [] as $i => $potong) {
      $html .= $i % 2 === 1
        ? '<mark>' . e($potong) . '</mark>'
        : e($potong);
    }

    return $html;
  }

  // ── Referensi: Kode Kegiatan ─────────────────────────────

  public function referensiKegiatan(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    if (!$sekolahId) {
      return view('content.kelola-bos.referensi-kegiatan', $konteks + [
        'baris' => null,
        'daftarTahun' => [],
        'tahunTerpilih' => null,
        'bentukSekolah' => null,
        'terbatasJenjang' => false,
        'terbatasLingkup' => false,
        'bisaDibatasi' => false,
      ]);
    }

    $daftarTahun = BosRefKode::query()
      ->distinct()->orderByDesc('tahun')->pluck('tahun')->map(fn($t) => (int) $t)->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);

    // Pembatasan jenjang (Fase 1.10) + sumber dana
    // (Fase 1.11): secara bawaan hanya varian bentuk
    // pendidikan sekolah ini DAN sumber dana yang
    // dimiliki sekolah ini (dari anggarannya) yang
    // tampil — kode milik jenjang lain, program Banpem
    // khusus, atau sumber dana yang tidak dimiliki
    // sekolah tidak lagi mengotori daftar. ?semua=1
    // menonaktifkan keduanya (?jenjang=semua tetap
    // diterima sebagai aliasnya). Cermin sendiri tetap
    // lengkap; ini murni saringan tampil.
    $bentuk = $this->bentukSekolah($sekolahId);
    $sumberSet = $this->sumberSekolah($sekolahId, $tahunEfektif);
    $tampilkanSemua = $request->input('semua') === '1' || $request->input('jenjang') === 'semua';
    $terbatasJenjang = $bentuk !== null && !$tampilkanSemua;
    $terbatasSumber = $sumberSet !== [] && !$tampilkanSemua;

    // ref_kode tersimpan per varian (sumber dana/bentuk);
    // untuk referensi cukup tampilkan baris unik per
    // (id_kode, uraian, level, tahun). Saringan bentuk
    // & sumber diterapkan SEBELUM pengelompokan agar
    // kelompok menyusut ke varian sekolah ini.
    $baris = BosRefKode::query()
      ->whereNotNull('id_kode')
      ->when($terbatasJenjang, fn($x) => $x->where('bentuk_pendidikan_id', $bentuk))
      ->when($terbatasSumber, fn($x) => $x->whereIn('sumber_dana_id', $sumberSet))
      ->when($tahunEfektif !== null, fn($x) => $x->where('tahun', $tahunEfektif))
      ->when($request->filled('cari'), function ($x) use ($request) {
        $cari = '%' . $request->input('cari') . '%';
        $x->where(function ($y) use ($cari) {
          $y->where('uraian_kode', 'like', $cari)
            ->orWhere('id_kode', 'like', $cari);
        });
      })
      ->select('id_kode', 'uraian_kode', 'id_level_kode', 'tahun')
      ->groupBy('id_kode', 'uraian_kode', 'id_level_kode', 'tahun')
      ->orderBy('tahun')
      ->orderBy('id_kode')
      ->paginate(25)
      ->withQueryString();

    return view('content.kelola-bos.referensi-kegiatan', $konteks + [
      'baris' => $baris,
      'daftarTahun' => $daftarTahun,
      'tahunTerpilih' => $tahunEfektif,
      'bentukSekolah' => $bentuk,
      'terbatasJenjang' => $terbatasJenjang,
      'terbatasLingkup' => $terbatasJenjang || $terbatasSumber,
      'bisaDibatasi' => $bentuk !== null || $sumberSet !== [],
    ]);
  }

  // ── Referensi: Kode Rekening ─────────────────────────────

  public function referensiRekening(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    if (!$sekolahId) {
      return view('content.kelola-bos.referensi-rekening', $konteks + [
        'baris' => null,
        'daftarTahun' => [],
        'tahunTerpilih' => null,
        'terbatasRekening' => false,
        'bisaDibatasiRekening' => false,
      ]);
    }

    $daftarTahun = BosRefRekening::query()
      ->distinct()->orderByDesc('tahun')->pluck('tahun')->map(fn($t) => (int) $t)->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);

    // Pembatasan rekening (Fase 1.11): sama seperti
    // Referensi Barang — secara bawaan hanya rekening
    // yang pernah dipakai kertas kerja sekolah ini.
    // ?semua=1 menonaktifkannya.
    $rekeningTerpakai = $this->rekeningTerpakai($sekolahId);
    $terbatasRekening = $rekeningTerpakai !== [] && $request->input('semua') !== '1';

    $baris = BosRefRekening::query()
      ->when($terbatasRekening, fn($x) => $x->whereIn('kode_rekening', $rekeningTerpakai))
      ->when($tahunEfektif !== null, fn($x) => $x->where('tahun', $tahunEfektif))
      ->when($request->filled('cari'), function ($x) use ($request) {
        $cari = '%' . $request->input('cari') . '%';
        $x->where(function ($y) use ($cari) {
          $y->where('kode_rekening', 'like', $cari)
            ->orWhere('nama_rekening', 'like', $cari);
        });
      })
      ->orderBy('kode_rekening')
      ->orderBy('tahun')
      ->paginate(25)
      ->withQueryString();

    return view('content.kelola-bos.referensi-rekening', $konteks + [
      'baris' => $baris,
      'daftarTahun' => $daftarTahun,
      'tahunTerpilih' => $tahunEfektif,
      'terbatasRekening' => $terbatasRekening,
      'bisaDibatasiRekening' => $rekeningTerpakai !== [],
    ]);
  }

  // ── Kartu dana & anggaran (halaman BKU) ─────────────────

  /**
   * Ringkasan dana dari jumlah saldo per jenis BKU
   * ($perJenis: [id_ref_bku => ['jml' => int, 'total' => float]]) yang
   * sudah dibatasi pada saldo awal terakhir + transaksi sesudahnya.
   * Dana tersedia = tunai + non tunai (bank). Jenis di luar pemetaan
   * tidak ikut dihitung dan dilaporkan lewat 'takDikenal'.
   */
  private function ringkasDana(array $perJenis, float $pajak): array
  {
    $jumlahkan = function (array $peta) use ($perJenis): float {
      $hasil = 0.0;
      foreach ($peta as $idJenis => $tanda) {
        $hasil += $tanda * ($perJenis[$idJenis]['total'] ?? 0.0);
      }
      return $hasil;
    };

    $tunai = $jumlahkan(self::DANA_TUNAI);
    $bank = $jumlahkan(self::DANA_BANK);

    $dikenal = array_merge(array_keys(self::DANA_TUNAI), array_keys(self::DANA_BANK), self::DANA_DIABAIKAN);
    $takDikenal = ['jml' => 0, 'ids' => []];
    foreach ($perJenis as $idJenis => $d) {
      if (!in_array($idJenis, $dikenal, true) && $d['jml'] > 0) {
        $takDikenal['jml'] += $d['jml'];
        $takDikenal['ids'][] = $idJenis;
      }
    }

    return [
      'tersedia' => $tunai + $bank,
      'tunai' => $tunai,
      'bank' => $bank,
      'pajak' => $pajak,
      'takDikenal' => $takDikenal,
    ];
  }

  /**
   * Kartu dana: posisi pada akhir bulan $bulanSampai tahun $tahun (atau
   * akhir tahun bila bulan tidak dipilih). Tidak ikut saringan jenis,
   * rekening, atau pencarian — ini posisi, bukan daftar.
   *
   * Cara hitung: untuk TIAP anggaran (sumber dana punya rantai saldo
   * sendiri), ambil baris Saldo Awal Bank/Tunai terakhir sebelum batas,
   * lalu jumlahkan baris itu dan seluruh transaksi sesudahnya sampai
   * batas. Saldo awal ARKAS adalah saldo penutup bulan sebelumnya, jadi
   * hasilnya sama dengan saldo penutup bulan yang bersangkutan.
   *
   * Pajak: jumlah Pajak Belanja Terima sejak 1 Januari sampai batas,
   * dikurangi pajak yang melekat pada nota beli di SIPLah (pajaknya
   * diselesaikan marketplace, tidak dipegang sekolah).
   */
  private function hitungKartuDana(int $sekolahId, ?int $tahun, ?int $bulanSampai): array
  {
    $bulanSampai = ($bulanSampai !== null && $bulanSampai >= 1 && $bulanSampai <= 12) ? $bulanSampai : null;
    $perJenis = [];
    $pajak = 0.0;

    if ($tahun !== null) {
      $awalTahun = \Carbon\Carbon::create($tahun, 1, 1)->startOfDay();
      $sebelum = \Carbon\Carbon::create($tahun, $bulanSampai ?? 12, 1)->addMonth()->startOfMonth();
      $batas = $sebelum->format('Y-m-d H:i:s');

      $sql = <<<SQL
        SELECT k.id_ref_bku, COUNT(*) AS jml, SUM(k.saldo) AS total
        FROM bos_kas_umum k
        WHERE k.sekolah_id = ?
          AND k.soft_delete = 0
          AND k.tanggal_transaksi < ?
          AND k.tanggal_transaksi >= COALESCE((
            SELECT MAX(s.tanggal_transaksi)
            FROM bos_kas_umum s
            WHERE s.sekolah_id = k.sekolah_id
              AND s.soft_delete = 0
              AND s.id_ref_bku IN (8, 9)
              AND s.id_anggaran_arkas = k.id_anggaran_arkas
              AND s.tanggal_transaksi < ?
          ), '1900-01-01 00:00:00')
        GROUP BY k.id_ref_bku
        SQL;

      foreach (\Illuminate\Support\Facades\DB::select($sql, [$sekolahId, $batas, $batas]) as $b) {
        $perJenis[(int) $b->id_ref_bku] = ['jml' => (int) $b->jml, 'total' => (float) $b->total];
      }

      $pajak = (float) BosKasUmum::query()
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->where('id_ref_bku', self::JENIS_PAJAK)
        ->where('tanggal_transaksi', '>=', $awalTahun)
        ->where('tanggal_transaksi', '<', $sebelum)
        ->sum('saldo');

      // Pajak belanja SIPLah tidak dipegang sekolah
      // (diselesaikan marketplace lewat pembayaran VA),
      // jadi dikeluarkan dari kartu jumlah pajak: baris
      // pajak yang notanya bertanda beli di SIPLah.
      $pajakSiplah = (float) BosKasUmum::query()
        ->join('bos_kas_nota', function ($j) {
          $j->on('bos_kas_nota.id_arkas', '=', 'bos_kas_umum.id_kas_nota')
            ->on('bos_kas_nota.sekolah_id', '=', 'bos_kas_umum.sekolah_id');
        })
        ->where('bos_kas_umum.sekolah_id', $sekolahId)
        ->where('bos_kas_umum.soft_delete', false)
        ->where('bos_kas_umum.id_ref_bku', self::JENIS_PAJAK)
        ->where('bos_kas_umum.tanggal_transaksi', '>=', $awalTahun)
        ->where('bos_kas_umum.tanggal_transaksi', '<', $sebelum)
        ->where('bos_kas_nota.soft_delete', false)
        ->where('bos_kas_nota.is_beli_di_siplah', true)
        ->sum('bos_kas_umum.saldo');

      $pajak = max(0.0, $pajak - $pajakSiplah);

      // Pajak yang ditambahkan sendiri di formulir
      // penerima dan belum tercatat sebagai baris
      // pajak BKU juga tanggungan sekolah, jadi ikut
      // kartu ini. Yang ditambah hanya kelebihannya
      // di atas pajak BKU non-SIPLah grup yang sama
      // (lihat grupPajakBelanja), supaya pajak yang
      // sudah tercatat di BKU tidak dihitung dua kali
      // dan pajak SIPLah tetap tidak ikut.
      $pajak += $this->kelebihanPajakPenerima(
        $sekolahId,
        null,
        $awalTahun->format('Y-m-d H:i:s'),
        $batas
      );
    }

    return ['tahun' => $tahun, 'bulan' => $bulanSampai] + $this->ringkasDana($perJenis, $pajak);
  }

  /**
   * Kartu anggaran s.d. bulan berjalan — definisi yang sama dengan
   * Kertas Kerja (titik potong bulan otomatis, versi RKAS disetujui
   * terakhir), tetapi mencakup semua sumber dana karena halaman BKU
   * tidak per sumber dana.
   *  - bisa      : jumlah sisa jadwal baris yang masih bersisa
   *                (kartu "Bisa Dibelanjakan" Kertas Kerja)
   *  - sudah     : realisasi BKU belanja lintas versi cakupan itu
   *  - bulanIni  : jadwal bulan titik potong saja
   *  - terjadwal : jadwal kumulatif Januari s.d. bulan titik potong
   */
  private function hitungKartuAnggaran(int $sekolahId, ?int $tahun, ?int $bulanPilih = null): array
  {
    $tahunIni = (int) now()->format('Y');
    $tahunAcuan = $tahun ?? $tahunIni;
    // Bulan terpilih di saringan menjadi titik potong (sama
    // seperti kartu dana); tanpa pilihan, titik potong mengikuti
    // kalender: bulan berjalan untuk tahun ini, Desember untuk
    // tahun lampau, kosong untuk tahun depan.
    $bulanPotong = $bulanPilih !== null
      ? max(1, min(12, $bulanPilih))
      : ($tahunAcuan === $tahunIni
        ? (int) now()->format('n')
        : ($tahunAcuan < $tahunIni ? 12 : 0));

    $hasil = [
      'tahun' => $tahunAcuan,
      'bulan' => $bulanPotong,
      'bulanDipilih' => $bulanPilih !== null,
      'ada' => false,
      'terjadwal' => 0.0,
      'bisa' => 0.0,
      'sudah' => 0.0,
      'bulanIni' => 0.0,
      'tanpaPasangan' => 0.0,
    ];

    if ($bulanPotong < 1) {
      return $hasil;
    }

    $ids = $this->pilihVersiIds($this->kelompokVersi($sekolahId), $tahunAcuan, null, null);
    if (!$ids) {
      return $hasil;
    }

    $periodeIni = 80 + $bulanPotong; // id_periode 81-92 = Januari-Desember

    // Realisasi lintas versi yang sama dengan Kertas Kerja:
    // pembayaran versi lama dipasangkan ke baris versi
    // disetujui terakhir berkunci kegiatan+rekening+uraian.
    $dataLintas = $this->dataKertasKerjaLintasVersi(
      $sekolahId,
      $ids,
      81,
      $periodeIni,
      null,
      null,
      false,
      $periodeIni
    );

    return [
      'ada' => true,
      'terjadwal' => $dataLintas['kartu']['terjadwal'],
      'bisa' => $dataLintas['kartu']['bisa'],
      'sudah' => $dataLintas['kartu']['realisasi'],
      'bulanIni' => $dataLintas['jadwalBulanIni'],
      'tanpaPasangan' => $dataLintas['tanpaPasangan']['jumlah'],
    ] + $hasil;
  }

  // ── BKU ──────────────────────────────────────────────────

  /**
   * Tahap & bulan saringan BKU ternormalisasi:
   * tahap hanya 1/2 (I = Januari–Juni, II =
   * Juli–Desember, pengertian yang sama dengan
   * SPJ BOS), bulan hanya 1–12, dan bulan di luar
   * tahap terpilih direset (diabaikan) agar daftar
   * tidak kosong karena kombinasi yang mustahil.
   *
   * @return array{0: ?int, 1: ?int} [tahap, bulan]
   */
  private function tahapBulanSaringan(Request $request): array
  {
    $tahap = in_array($request->integer('tahap'), [1, 2], true)
      ? $request->integer('tahap')
      : null;
    $bulan = $request->integer('bulan');
    $bulan = $bulan >= 1 && $bulan <= 12 ? $bulan : null;
    if ($tahap !== null && $bulan !== null) {
      $awal = $tahap === 1 ? 1 : 7;
      if ($bulan < $awal || $bulan > $awal + 5) {
        $bulan = null;
      }
    }

    return [$tahap, $bulan];
  }

  /** Terapkan saringan tahap + bulan ke query BKU. */
  private function saringTahapBulan($q, ?int $tahap, ?int $bulan)
  {
    if ($tahap !== null) {
      $awal = $tahap === 1 ? 1 : 7;
      $q->whereMonth('bos_kas_umum.tanggal_transaksi', '>=', $awal)
        ->whereMonth('bos_kas_umum.tanggal_transaksi', '<=', $awal + 5);
    }
    if ($bulan !== null) {
      $q->whereMonth('bos_kas_umum.tanggal_transaksi', $bulan);
    }

    return $q;
  }

  public function bku(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    if (!$sekolahId) {
      return view('content.kelola-bos.bku', $konteks + [
        'baris' => null,
        'totalNominal' => 0,
        'totalAnggaran' => 0,
        'tahunAnggaran' => (int) now()->format('Y'),
        'sumberTerpilih' => null,
        'namaSumberTerpilih' => null,
        'daftarSumberDana' => collect(),
        'daftarTahun' => [],
        'urut' => 'tanggal',
        'arah' => 'asc',
        'petaAlias' => [],
        'petaNamaBaris' => [],
        'bisaTulisAlias' => false,
        'bisaTulisPenerima' => false,
        'bisaUbahStatus' => false,
        'jumlahPenerima' => [],
        'jumlahBukti' => [],
        'namaPenerima' => [],
        'metaGrup' => [],
        'kunciPerBaris' => [],
        'barisTampil' => [],
        'pajakGrup' => [],
        'tahunTerpilih' => null,
        'tahapTerpilih' => null,
        'bulanTerpilih' => null,
      ]);
    }

    // Bawaan buka halaman: langsung tersaring bulan
    // berjalan. Hanya untuk kunjungan polos — bukan
    // muatan AJAX (permintaan AJAX selalu membawa
    // pilihan formulir apa adanya, termasuk "Semua
    // bulan") dan bukan kunjungan berparameter lain
    // (tautan hasil saringan menghormati isinya).
    // Digabung ke request agar pilihan bulan tampil
    // di formulir dan terbawa tautan halaman.
    if (!$request->ajax()
      && !$request->hasAny(['bulan', 'tahap', 'tahun', 'sumber_dana', 'cari', 'urut', 'dir', 'page'])) {
      $request->merge(['bulan' => (int) now()->format('n')]);
    }

    $dasar = fn() => BosKasUmum::query()
      ->from('bos_kas_umum')
      ->leftJoin('bos_ref_bku', function ($j) {
        $j->on('bos_ref_bku.id_ref_bku', '=', 'bos_kas_umum.id_ref_bku');
      })
      ->leftJoin('bos_kas_nota', function ($j) {
        $j->on('bos_kas_nota.id_arkas', '=', 'bos_kas_umum.id_kas_nota')
          ->on('bos_kas_nota.sekolah_id', '=', 'bos_kas_umum.sekolah_id');
      })
      ->where('bos_kas_umum.sekolah_id', $sekolahId)
      ->where('bos_kas_umum.soft_delete', false);

    // Bawaan tahun (Fase 1.10): tahun berjalan bila ada
    // transaksi tahun itu, selain itu tahun terbesar.
    $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
    $daftarTahun = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->selectRaw(($driver === 'mysql'
        ? 'YEAR(tanggal_transaksi)'
        : "CAST(strftime('%Y', tanggal_transaksi) AS INTEGER)") . ' as tahun')
      ->distinct()
      ->orderByDesc('tahun')
      ->pluck('tahun')
      ->map(fn($t) => (int) $t)
      ->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);

    // Sumber dana terpilih dihitung SEBELUM saringan
    // baris: sumber kini ikut menyaring baris tabel
    // (sebelumnya hanya menggerakkan angka total
    // anggaran di kepala halaman, sehingga terasa
    // tidak bekerja). Pola pilihannya: parameter
    // tidak dikirim = bawaan (BOS Reguler bila ada);
    // dikirim 0 = semua sumber dana (nilai 0 dipakai
    // karena pengirim AJAX membuang nilai kosong —
    // "" tidak bisa membedakan "semua" dari "tidak
    // memilih"); selain itu id sumbernya.
    $tahunAnggaran = $tahunEfektif ?? (int) now()->format('Y');
    $kelompok = $this->kelompokVersi($sekolahId);
    $sumberTerpilih = $request->has('sumber_dana')
      ? ($request->integer('sumber_dana') > 0 ? $request->integer('sumber_dana') : null)
      : $this->sumberBawaan($kelompok, $tahunAnggaran);

    [$tahapTerpilih, $bulanTerpilih] = $this->tahapBulanSaringan($request);

    $saring = function ($q) use ($request, $tahunEfektif, $sekolahId, $sumberTerpilih, $tahapTerpilih, $bulanTerpilih) {
      $q->when($tahunEfektif !== null, fn($x) => $x->whereYear('bos_kas_umum.tanggal_transaksi', $tahunEfektif));
      $this->saringTahapBulan($q, $tahapTerpilih, $bulanTerpilih);
      $q
        // Tabel BKU adalah daftar kerja SPJ: hanya
        // transaksi belanja yang tampil — baris lain
        // (terima dana, saldo awal, pajak, tarik
        // tunai, ...) mengaburkan daftar. Saringan
        // jenis sudah dihapus dari formulir.
        ->whereIn('bos_kas_umum.id_ref_bku', self::JENIS_BELANJA)
        // Sumber dana menyaring baris lewat anggaran
        // asal baris (id_anggaran_arkas menunjuk
        // bos_anggaran yang membawa sumbernya).
        ->when($sumberTerpilih !== null, function ($x) use ($sekolahId, $sumberTerpilih) {
          $x->whereIn('bos_kas_umum.id_anggaran_arkas', function ($sub) use ($sekolahId, $sumberTerpilih) {
            $sub->select('id_arkas')->from('bos_anggaran')
              ->where('sekolah_id', $sekolahId)
              ->where('soft_delete', false)
              ->where('id_ref_sumber_dana', $sumberTerpilih);
          });
        })
        ->when($request->filled('cari'), function ($x) use ($request) {
          $cari = '%' . $request->input('cari') . '%';
          $x->where(function ($y) use ($cari) {
            $y->where('bos_kas_umum.uraian', 'like', $cari)
              ->orWhere('bos_kas_umum.no_bukti', 'like', $cari)
              ->orWhere('bos_kas_nota.nama_toko', 'like', $cari);
          });
        });
      return $q;
    };

    $totalNominal = (float) $saring($dasar())->sum('bos_kas_umum.saldo');

    // Angka kepala halaman: total anggaran tahun berjalan
    // (tahun efektif halaman; "semua tahun" = tahun kalender
    // berjalan) untuk sumber dana terpilih — menggantikan
    // total nominal saringan yang menjumlah semua jenis BKU
    // sekaligus sehingga uang yang sama terhitung berulang.
    // Totalnya jumlah baris RAPBS versi disetujui terakhir,
    // definisi yang sama dengan ringkasan Kertas Kerja.
    $idsAnggaran = $this->pilihVersiIds($kelompok, $tahunAnggaran, $sumberTerpilih, null);
    $totalAnggaran = $idsAnggaran
      ? (float) BosRapbs::where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->whereIn('id_anggaran_arkas', $idsAnggaran)
        ->sum('jumlah')
      : 0.0;
    $namaSumberTerpilih = null;
    if ($sumberTerpilih !== null) {
      foreach ($kelompok as $k) {
        if ($k['tahun'] === $tahunAnggaran && $k['sumber'] === $sumberTerpilih) {
          $namaSumberTerpilih = $k['nama_sumber'];
          break;
        }
      }
      $namaSumberTerpilih ??= 'Sumber dana #' . $sumberTerpilih;
    }

    // Kartu dana & anggaran di atas tabel (tidak ikut saringan
    // jenis/rekening/pencarian). Saat "Semua tahun" dipilih, kartu dana
    // memakai tahun terbaru karena saldo awal dicatat per tahun.
    $tahunDana = $tahunEfektif ?? ($daftarTahun[0] ?? null);
    // Posisi kartu mengikuti saringan waktu: bulan
    // terpilih = akhir bulan itu; tahap tanpa bulan
    // = akhir tahap itu (Juni/Desember); tanpa
    // keduanya = posisi terakhir seperti sebelumnya.
    $bulanPosisi = $bulanTerpilih ?? ($tahapTerpilih !== null ? $tahapTerpilih * 6 : null);
    $kartuDana = $this->hitungKartuDana($sekolahId, $tahunDana, $bulanPosisi);
    $kartuAnggaran = $this->hitungKartuAnggaran($sekolahId, $tahunEfektif, $bulanPosisi);

    $kolomUrut = [
      'tanggal' => 'bos_kas_umum.tanggal_transaksi',
      'bukti' => 'bos_kas_umum.no_bukti',
      'uraian' => 'bos_kas_umum.uraian',
      'rekening' => 'bos_kas_umum.kode_rekening',
      'nominal' => 'bos_kas_umum.saldo',
    ];
    $urut = $kolomUrut[$request->input('urut')] ?? null;
    $urutKunci = $urut ? $request->input('urut') : 'tanggal';
    $arah = $this->arah($request);

    // Jumlah baris per halaman dari pemilih di halaman
    // BKU (permintaan pemilik 2026-12-05); nilai di luar
    // daftar pilihan kembali ke bawaan 25.
    $perHalaman = in_array($request->integer('per_page'), [25, 50, 100, 200], true)
      ? $request->integer('per_page')
      : 25;

    // Bawaan halaman (pengguna belum memilih urutan apa
    // pun): kronologis menaik seperti buku kas — tanggal
    // naik, seri tanggal sama menurut id naik (keputusan
    // pemilik 2026-12-02). Bawaan lama tanggal menurun +
    // id menurun terasa acak: id cermin adalah urutan
    // masuk sinkron, bukan urutan catat di BKU.
    $bawaanKronologis = !$request->has('urut') && !$request->has('dir');
    if ($bawaanKronologis) {
      $arah = 'asc';
    }

    // Nama rekening dipilih per tahun transaksi lewat subquery
    // (satu kode rekening punya nama per tahun di ref ARKAS).
    $tahunTransaksi = $driver === 'mysql'
      ? 'YEAR(bos_kas_umum.tanggal_transaksi)'
      : "CAST(strftime('%Y', bos_kas_umum.tanggal_transaksi) AS INTEGER)";

    $baris = $saring($dasar())
      ->select([
        'bos_kas_umum.*',
        'bos_ref_bku.nama_bku',
        'bos_ref_bku.kode_bku',
        'bos_kas_nota.nama_toko',
        // Penanda SIPLah per baris untuk lencana di kolom
        // Toko/Penerima — diambil dari join nota yang sudah
        // ada (relasi nota() tidak bisa di-eager-load di
        // sini: ia menyaring sekolah dari $this model).
        'bos_kas_nota.is_beli_di_siplah',
      ])
      // Nama rekening: varian tahun transaksi diutamakan
      // lewat ORDER BY, BUKAN disaring kaku — sebagian
      // kode tidak punya varian ref_rekening untuk tahun
      // transaksinya (pola yang sama dengan celah tahun
      // ref_kode pada kode kegiatan), dan saringan kaku
      // membuat title nama rekening kosong saat disorot.
      ->selectRaw("(SELECT nama_rekening FROM bos_ref_rekening r
        WHERE r.kode_rekening = bos_kas_umum.kode_rekening
        ORDER BY (r.tahun = {$tahunTransaksi}) DESC
        LIMIT 1) as nama_rekening")
      ->orderBy($urut ?? 'bos_kas_umum.tanggal_transaksi', $arah)
      ->orderBy('bos_kas_umum.id', $urut ? 'desc' : $arah)
      ->paginate($perHalaman)
      ->withQueryString();

    // Jumlah penerima SPJ (Fase 2) per baris belanja di
    // halaman ini — satu query hitung berkelompok menurut
    // kunci grup kwitansi, lalu dipetakan ke id baris.
    $jumlahPenerima = [];
    $kunciPerBaris = [];
    // Keanggotaan grup manual (gabung/pecah nota) menimpa
    // pengelompokan bawaan ARKAS — peta dibangun sekali
    // untuk seluruh baris halaman ini.
    $petaManual = $this->petaGrupManual($sekolahId, $baris->getCollection()->pluck('id')->all());
    foreach ($baris as $b) {
      if (in_array((int) $b->id_ref_bku, self::JENIS_BELANJA, true)) {
        $kunciPerBaris[$b->id] = $this->kunciGrupKwitansi($b, $petaManual);
      }
    }
    if ($kunciPerBaris) {
      $hitung = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->selectRaw('grup_kunci, COUNT(*) as jml')
        ->groupBy('grup_kunci')
        ->pluck('jml', 'grup_kunci');
      foreach ($kunciPerBaris as $barisId => $kunci) {
        $jumlahPenerima[$barisId] = (int) ($hitung[$kunci] ?? 0);
      }
    }

    // Jumlah berkas bukti lampiran per baris belanja —
    // pola yang sama: satu query hitung berkelompok
    // menurut kunci grup, dipetakan ke id baris, untuk
    // tanda Bukti di kolom Toko/Penerima.
    $jumlahBukti = [];
    if ($kunciPerBaris) {
      $hitungBukti = BosSpjBukti::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->selectRaw('grup_kunci, COUNT(*) as jml')
        ->groupBy('grup_kunci')
        ->pluck('jml', 'grup_kunci');
      foreach ($kunciPerBaris as $barisId => $kunci) {
        $jumlahBukti[$barisId] = (int) ($hitungBukti[$kunci] ?? 0);
      }
    }

    // Nama penerima SPJ per baris belanja — pola yang
    // sama: satu query menurut kunci grup, nama
    // dikelompokkan per grup lalu dipetakan ke id
    // baris. Ditampilkan di kolom Toko/Penerima
    // menggantikan nama toko bila grup sudah punya
    // penerima. Baris tanpa penerima tidak masuk peta.
    $namaPenerima = [];
    if ($kunciPerBaris) {
      $daftarNama = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->orderBy('urutan')
        ->orderBy('id')
        ->get(['grup_kunci', 'nama']);
      $namaPerGrup = [];
      foreach ($daftarNama as $p) {
        $namaPerGrup[$p->grup_kunci][] = $p->nama;
      }
      foreach ($kunciPerBaris as $barisId => $kunci) {
        if (!empty($namaPerGrup[$kunci])) {
          $namaPenerima[$barisId] = $namaPerGrup[$kunci];
        }
      }
    }

    // Statistik penerima per kunci grup (jumlah total &
    // jumlah yang sudah selesai) untuk status tampil —
    // satu query teragregasi atas kunci-kunci halaman
    // ini, pola yang sama dengan pemuatan nama penerima
    // di atas.
    $statistikPenerima = [];
    $kunciHalaman = collect($kunciPerBaris)->unique()->values();
    if ($kunciHalaman->isNotEmpty()) {
      $statistikPenerima = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', $kunciHalaman)
        ->selectRaw('grup_kunci, COUNT(*) AS jml_penerima, SUM(CASE WHEN selesai THEN 1 ELSE 0 END) AS jumlah_selesai, SUM(CASE WHEN jenis = \'orang\' THEN 1 ELSE 0 END) AS jumlah_orang')
        ->groupBy('grup_kunci')
        ->get()
        ->mapWithKeys(fn($r) => [$r->grup_kunci => [
          // Alias TIDAK boleh 'jumlah': model BosSpjPenerima
          // punya accessor getJumlahAttribute (volume x
          // satuan) yang menimpa atribut hasil agregat,
          // sehingga jumlah terbaca 0 dan status tampil
          // grup selalu jatuh ke status meta.
          'jumlah' => (int) $r->jml_penerima,
          'jumlah_selesai' => (int) $r->jumlah_selesai,
          'jumlah_orang' => (int) $r->jumlah_orang,
        ]])
        ->all();
    }

    // Meta grup SPJ (status, nomor VA, kategori) untuk
    // lencana di kolom Toko/Penerima — pola yang sama:
    // satu query menurut kunci grup, dipetakan ke id
    // baris. SETIAP baris belanja kini mendapat entri:
    // baris tanpa meta memakai bawaan status 'belum' &
    // VA kosong, dan kategori efektif = override manual
    // (kolom kategori) bila terisi, selain itu hasil
    // deteksi dari kode rekening baris-baris grup yang
    // tampil di halaman ini.
    // Status tampil: grup berpenerima diturunkan dari
    // penanda selesai penerimanya (lihat
    // statusTampilGrup), grup tanpa penerima mengikuti
    // status meta.
    $metaGrup = [];
    if ($kunciPerBaris) {
      $daftarMeta = BosSpjGrup::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->get()
        ->keyBy('grup_kunci');
      $grupPerKunci = [];
      foreach ($baris as $b) {
        $kunciBaris = $kunciPerBaris[$b->id] ?? null;
        if ($kunciBaris !== null) {
          $grupPerKunci[$kunciBaris][] = $b;
        }
      }
      foreach ($kunciPerBaris as $barisId => $kunci) {
        $meta = $daftarMeta->get($kunci);
        $stat = $statistikPenerima[$kunci] ?? null;
        if ($stat && $stat['jumlah'] > 0) {
          $statusTampil = $stat['jumlah_selesai'] >= $stat['jumlah']
            ? 'selesai'
            : ($stat['jumlah_selesai'] > 0 ? 'sebagian' : 'belum');
        } else {
          $statusTampil = ($meta->status ?? 'belum') === 'selesai' ? 'selesai' : 'belum';
        }
        $metaGrup[$barisId] = [
          'status' => $meta->status ?? 'belum',
          'status_tampil' => $statusTampil,
          'nama' => $meta->nama ?? null,
          'nomor_va' => $meta->nomor_va ?? null,
          'kategori' => $this->kategoriGrup($grupPerKunci[$kunci] ?? [], $meta)['efektif'],
          'jumlah_penerima_orang' => (int) ($stat['jumlah_orang'] ?? 0),
        ];
      }
    }

    // Daftar tampil tabel: baris belanja yang satu grup SPJ
    // (per nota / nomor bukti, atau grup manual) diringkas
    // jadi SATU item pada posisi anggota pertamanya di
    // halaman ini bila grupnya berisi lebih dari satu baris;
    // rincian anggotanya dibuka lewat modal isi grup. Grup
    // satu baris dan baris non-belanja tampil seperti biasa.
    // Item grup membawa data ringkas seluruh grup (semua
    // anggota dari basis data, bukan hanya yang tampil di
    // halaman ini).
    $barisTampil = [];
    $grupDiHalaman = []; // kunci => daftar anggota grup (null bila grup satu baris)
    $kunciTampil = [];
    foreach ($baris as $b) {
      $kunciB = $kunciPerBaris[$b->id] ?? null;
      if ($kunciB === null) {
        $barisTampil[] = ['tipe' => 'baris', 'b' => $b, 'gm' => null, 'grup' => null];
        continue;
      }
      if (isset($kunciTampil[$kunciB])) {
        continue;
      }
      $kunciTampil[$kunciB] = true;
      if (!array_key_exists($kunciB, $grupDiHalaman)) {
        $anggotaGrup = $this->barisGrupKwitansi($sekolahId, $b, $kunciB);
        // Grup manual selalu diringkas (aliasnya harus
        // tampil walau anggotanya tinggal satu baris, mis.
        // bagian pecahan berisi satu baris); grup bawaan
        // ARKAS hanya diringkas bila anggotanya banyak.
        $grupDiHalaman[$kunciB] = (count($anggotaGrup) > 1 || str_starts_with($kunciB, 'manual:'))
          ? $anggotaGrup
          : null;
      }
      $anggota = $grupDiHalaman[$kunciB];
      if ($anggota === null) {
        $barisTampil[] = ['tipe' => 'baris', 'b' => $b, 'gm' => null, 'grup' => null];
        continue;
      }
      // Data ringkas grup multi-baris; khusus grup manual
      // ditambah identitas aliasnya (nama & jenis).
      $gm = null;
      if (str_starts_with($kunciB, 'manual:')) {
        $gid = (int) substr($kunciB, 7);
        $record = BosSpjGrupManual::where('sekolah_id', $sekolahId)->find($gid);
        $kunciAsal = collect($anggota)->map(fn($r) => $this->kunciGrupKwitansi($r))->unique();
        $gm = [
          'id' => $gid,
          'nama' => $record?->nama,
          'jenis' => $kunciAsal->count() > 1 ? 'gabungan' : 'pecahan',
        ];
      }
      $barisTampil[] = [
        'tipe' => 'grup',
        'b' => $b,
        'gm' => $gm,
        'grup' => [
          'kunci' => $kunciB,
          'anggota' => $anggota,
          'total' => array_sum(array_map(fn($r) => (float) $r->saldo, $anggota)),
        ],
      ];
    }

    // Nominal pajak per grup untuk kolom Pajak: baris
    // Pajak Belanja Terima yang notanya termasuk grup
    // ini, dijumlah per label pajaknya (PPN / PPh 21 /
    // dan seterusnya dari labelPajak()). Nota yang
    // dipecah beberapa grup manual pajaknya dibagi
    // sebanding belanja tiap grup dari nota itu (lihat
    // pajakPerGrupDariNota), jadi grup Juli dan Agustus
    // dari satu nota masing-masing membawa pajaknya.
    $notaIdsPajak = [];
    foreach ($baris as $b) {
      if (!empty($b->id_kas_nota)) {
        $notaIdsPajak[] = $b->id_kas_nota;
      }
    }
    foreach ($barisTampil as $item) {
      foreach ($item['grup']['anggota'] ?? [] as $r) {
        if (!empty($r->id_kas_nota)) {
          $notaIdsPajak[] = $r->id_kas_nota;
        }
      }
    }
    $pajakPerKunci = $this->pajakPerGrupDariNota($sekolahId, $notaIdsPajak);
    $pajakGrup = [];
    foreach ($baris as $b) {
      $kunciB = $kunciPerBaris[$b->id] ?? null;
      if ($kunciB && !empty($pajakPerKunci[$kunciB])) {
        $pajakGrup[$b->id] = collect($pajakPerKunci[$kunciB])
          ->map(fn($jml, $label) => ['label' => $label, 'jumlah' => $jml])
          ->values()
          ->all();
      }
    }

    // Kode & nama kegiatan per baris untuk kolom
    // Rekening — query-nya di petaKegiatanPerBaris()
    // (dipakai bersama modal isi grup).
    // Id baris halaman diambil lewat getCollection():
    // collect() atas paginator menghasilkan metadata
    // halamannya (current_page, total, ...), BUKAN
    // baris-barisnya — pola yang sama seperti pemakaian
    // petaGrupManual di method ini.
    $idsKegiatan = $baris->getCollection()->pluck('id')->all();
    foreach ($barisTampil as $itemTampil) {
      if (($itemTampil['tipe'] ?? '') === 'grup') {
        foreach ($itemTampil['grup']['anggota'] ?? [] as $anggotaTampil) {
          $idsKegiatan[] = $anggotaTampil->id;
        }
      }
    }
    $idsKegiatan = array_values(array_unique($idsKegiatan));
    $kegiatanPerBaris = $this->petaKegiatanPerBaris($sekolahId, $idsKegiatan);

    return view('content.kelola-bos.bku', $konteks + [
      'baris' => $baris,
      'totalNominal' => $totalNominal,
      'totalAnggaran' => $totalAnggaran,
      'tahunAnggaran' => $tahunAnggaran,
      'sumberTerpilih' => $sumberTerpilih,
      'namaSumberTerpilih' => $namaSumberTerpilih,
      'daftarSumberDana' => $this->daftarSumberDana($sekolahId),
      'kartuDana' => $kartuDana,
      'kartuAnggaran' => $kartuAnggaran,
      'daftarTahun' => $daftarTahun,
      'tahunTerpilih' => $tahunEfektif,
      'tahapTerpilih' => $tahapTerpilih,
      'bulanTerpilih' => $bulanTerpilih,
      'urut' => $urutKunci,
      'arah' => $arah,
      'petaAlias' => $this->petaAlias($sekolahId, $baris->getCollection()->pluck('uraian')),
      'petaNamaBaris' => $this->petaNamaBaris($sekolahId, $baris->getCollection()->pluck('id')),
      'bisaTulisAlias' => $this->bisaTulisAlias(),
      'bisaTulisPenerima' => $this->bisaTulisAlias(),
      'bisaUbahStatus' => $this->bisaUbahStatus(),
      'jumlahPenerima' => $jumlahPenerima,
      'jumlahBukti' => $jumlahBukti,
      'namaPenerima' => $namaPenerima,
      'metaGrup' => $metaGrup,
      'kunciPerBaris' => $kunciPerBaris,
      'barisTampil' => $barisTampil,
      'pajakGrup' => $pajakGrup,
      'kegiatanPerBaris' => $kegiatanPerBaris,
    ]);
  }

  // ── SPJ Kwitansi (Fase 1) ─────────────────────────────
  //
  // Kwitansi SPJ dibuat dari baris belanja BKU, digabung
  // per nota / nomor bukti (disetujui user 2026-11-26):
  // satu nota ARKAS adalah satu pembayaran ke satu toko,
  // jadi satu kwitansi per nota — baris-baris barangnya
  // menjadi rincian di badan kwitansi. Nomor urut
  // kwitansi adalah posisi grup dalam tahun transaksinya
  // (deterministik, tanpa tabel penyimpanan).

  /** Memo penandatangan per sekolah selama satu request. */
  private array $memoPenandatangan = [];
  private array $memoNomorKwitansi = [];

  /** Peta baris → kunci grup manual ('manual:{id}') untuk sekumpulan id baris. */
  private function petaGrupManual(int $sekolahId, array $barisIds): array
  {
    if (!$barisIds) {
      return [];
    }

    return BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
      ->whereIn('bos_kas_umum_id', $barisIds)
      ->pluck('grup_manual_id', 'bos_kas_umum_id')
      ->map(fn($g) => 'manual:' . $g)
      ->all();
  }

  /** Kunci grup efektif satu baris: grup manual menang atas pengelompokan ARKAS. */
  private function kunciGrupEfektif(int $sekolahId, BosKasUmum $b): string
  {
    $peta = $this->petaGrupManual($sekolahId, [$b->id]);

    return $peta[$b->id] ?? $this->kunciGrupKwitansi($b);
  }

  /**
   * Baris-baris satu grup kwitansi menurut kunci efektif,
   * urut tanggal lalu id. Untuk kunci bawaan ARKAS
   * (nota/bukti), baris yang sedang menjadi anggota grup
   * manual TIDAK ikut — pengelompokan efektif mereka
   * adalah grup manualnya, konsisten dengan grupKwitansi()
   * yang mengelompokkan koleksi menurut kunci efektif
   * per baris.
   */
  private function barisGrupKwitansi(int $sekolahId, BosKasUmum $baris, string $kunci): array
  {
    $q = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA);
    if (str_starts_with($kunci, 'manual:')) {
      $grupId = (int) substr($kunci, 7);
      $ids = BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
        ->where('grup_manual_id', $grupId)
        ->pluck('bos_kas_umum_id');
      $q->whereIn('id', $ids);
    } elseif (str_starts_with($kunci, 'nota:')) {
      $q->where('id_kas_nota', $baris->id_kas_nota)
        ->whereNotIn('id', BosSpjGrupAnggota::where('sekolah_id', $sekolahId)->select('bos_kas_umum_id'));
    } elseif (str_starts_with($kunci, 'bukti:')) {
      $q->whereNull('id_kas_nota')
        ->where('no_bukti', $baris->no_bukti)
        ->whereDate('tanggal_transaksi', $baris->tanggal_transaksi)
        ->whereNotIn('id', BosSpjGrupAnggota::where('sekolah_id', $sekolahId)->select('bos_kas_umum_id'));
    } else {
      $q->where('id', $baris->id);
    }

    return $q->orderBy('tanggal_transaksi')->orderBy('id')->get()->all();
  }

  /**
   * Kunci pengelompokan kwitansi untuk satu baris BKU.
   * Bila peta grup manual diberikan dan baris ini anggota
   * grup manual, kunci manual yang berlaku; selain itu
   * pengelompokan bawaan ARKAS (nota → bukti → baris).
   */
  private function kunciGrupKwitansi(BosKasUmum $b, ?array $petaManual = null): string
  {
    if ($petaManual !== null && isset($petaManual[$b->id])) {
      return $petaManual[$b->id];
    }

    if (!empty($b->id_kas_nota)) {
      return 'nota:' . $b->id_kas_nota;
    }

    $noBukti = trim((string) ($b->no_bukti ?? ''));
    if ($noBukti !== '') {
      return 'bukti:' . $noBukti . '|' . ($b->tanggal_transaksi?->format('Y-m-d') ?? '');
    }

    return 'baris:' . $b->id;
  }

  /**
   * Bagi pajak satu nota ke grup-grup yang memuat baris
   * belanja nota itu, sebanding besar belanja tiap grup
   * dari nota tersebut (bobot per kunci grup). Satu nota
   * yang dipecah grup manual (mis. honor Juli dan
   * Agustus) pajaknya ikut terpecah mengikuti belanjanya,
   * tidak lagi tergabung seluruhnya ke satu grup.
   *
   * Jumlah bagian persis sama dengan total pajak nota:
   * bagian dihitung rupiah bulat, sisa pembulatan
   * dibagikan satu rupiah ke grup dengan sisa pecahan
   * terbesar (seri: bobot terbesar, lalu kunci terkecil)
   * agar tidak ada rupiah hilang atau bertambah. Grup
   * tunggal menerima total apa adanya tanpa pembulatan,
   * jadi angka grup tanpa pecahan tidak berubah.
   *
   * Bobot nol atau negatif tidak ikut menanggung pajak
   * selama ada grup berbobot positif. Bila semua bobot
   * nol atau negatif, pajak dibagi rata ke semua grup
   * agar tidak membagi nol dan totalnya tetap utuh.
   *
   * @param array<string, float> $bobotPerKunci
   * @return array<string, float>
   */
  private function bagiPajakNota(float $total, array $bobotPerKunci): array
  {
    if (!$bobotPerKunci) {
      return [];
    }
    if (count($bobotPerKunci) === 1) {
      return [array_key_first($bobotPerKunci) => $total];
    }

    $bobot = [];
    foreach ($bobotPerKunci as $kunci => $nilai) {
      $bobot[$kunci] = max(0.0, (float) $nilai);
    }
    $jumlahBobot = array_sum($bobot);
    if ($jumlahBobot <= 0.0) {
      $bobot = array_fill_keys(array_keys($bobot), 1.0);
      $jumlahBobot = (float) count($bobot);
    }

    $tanda = $total < 0 ? -1 : 1;
    $totalRupiah = (int) round(abs($total));
    $bagian = [];
    $sisaPecahan = [];
    $terbagi = 0;
    foreach ($bobot as $kunci => $nilai) {
      $persis = $totalRupiah * $nilai / $jumlahBobot;
      $bulat = (int) floor($persis);
      $bagian[$kunci] = $bulat;
      $sisaPecahan[$kunci] = $persis - $bulat;
      $terbagi += $bulat;
    }
    $sisa = $totalRupiah - $terbagi;
    if ($sisa > 0) {
      $urutan = array_keys($bobot);
      usort($urutan, function ($a, $b) use ($sisaPecahan, $bobot) {
        $banding = $sisaPecahan[$b] <=> $sisaPecahan[$a];
        if ($banding !== 0) {
          return $banding;
        }
        $banding = $bobot[$b] <=> $bobot[$a];

        return $banding !== 0 ? $banding : strcmp((string) $a, (string) $b);
      });
      foreach ($urutan as $kunci) {
        if ($sisa <= 0) {
          break;
        }
        $bagian[$kunci]++;
        $sisa--;
      }
    }

    foreach ($bagian as $kunci => $nilai) {
      $bagian[$kunci] = (float) ($tanda * $nilai);
    }

    return $bagian;
  }

  /**
   * Bobot belanja per nota per kunci grup efektif, dari
   * SELURUH baris belanja nota-nota itu di sekolah ini
   * (bukan hanya baris yang tampil atau tersaring), agar
   * bagian pajak satu grup tetap sama di halaman BKU,
   * Excel BKU, dan formulir penerima walau grup
   * saudaranya tidak tampil. Grup gabungan beberapa nota
   * muncul di tiap notanya dengan bobot belanjanya dari
   * nota tersebut.
   *
   * @return array<string, array<string, float>>
   */
  private function bobotBelanjaPerNota(int $sekolahId, array $notaIds): array
  {
    $notaIds = array_values(array_unique(array_filter($notaIds)));
    if (!$notaIds) {
      return [];
    }
    $belanja = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->whereIn('id_kas_nota', $notaIds)
      ->orderBy('id')
      ->get(['id', 'id_kas_nota', 'no_bukti', 'tanggal_transaksi', 'saldo']);
    $petaManual = $this->petaGrupManual($sekolahId, $belanja->pluck('id')->all());
    $bobot = [];
    foreach ($belanja as $b) {
      $kunci = $this->kunciGrupKwitansi($b, $petaManual);
      $bobot[$b->id_kas_nota][$kunci] = ($bobot[$b->id_kas_nota][$kunci] ?? 0.0)
        + max(0.0, (float) $b->saldo);
    }

    return $bobot;
  }

  /**
   * Pajak per kunci grup menurut label pajaknya, untuk
   * kolom Pajak BKU dan Excel BKU: baris Pajak Belanja
   * Terima diagregat per nota per label, lalu dibagi ke
   * grup-grup nota itu sebanding belanjanya (lihat
   * bagiPajakNota). Jenis pajak tetap per label sesudah
   * dibagi.
   *
   * @return array<string, array<string, float>>
   */
  private function pajakPerGrupDariNota(int $sekolahId, array $notaIds): array
  {
    $notaIds = array_values(array_unique(array_filter($notaIds)));
    if (!$notaIds) {
      return [];
    }
    $bobotPerNota = $this->bobotBelanjaPerNota($sekolahId, $notaIds);
    $pajakPerNotaLabel = [];
    $barisPajak = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->where('id_ref_bku', self::JENIS_PAJAK)
      ->whereIn('id_kas_nota', $notaIds)
      ->get();
    foreach ($barisPajak as $rp) {
      $label = $rp->labelPajak() ?: 'Pajak';
      $pajakPerNotaLabel[$rp->id_kas_nota][$label] =
        ($pajakPerNotaLabel[$rp->id_kas_nota][$label] ?? 0.0) + (float) $rp->saldo;
    }

    $pajakPerKunci = [];
    foreach ($pajakPerNotaLabel as $notaId => $perLabel) {
      $bobot = $bobotPerNota[$notaId] ?? [];
      if (!$bobot) {
        continue;
      }
      foreach ($perLabel as $label => $total) {
        foreach ($this->bagiPajakNota($total, $bobot) as $kunci => $bagian) {
          if ($bagian == 0.0) {
            continue;
          }
          $pajakPerKunci[$kunci][$label] = ($pajakPerKunci[$kunci][$label] ?? 0.0) + $bagian;
        }
      }
    }

    return $pajakPerKunci;
  }

  /**
   * Kelompokkan baris-baris menjadi grup kwitansi. Hanya
   * baris belanja (JENIS_BELANJA) yang belum terhapus.
   *
   * @return array<string, BosKasUmum[]>
   */
  private function grupKwitansi($baris, ?array $petaManual = null): array
  {
    $grup = [];
    foreach ($baris as $b) {
      if ($b->soft_delete) {
        continue;
      }
      if (!in_array((int) $b->id_ref_bku, self::JENIS_BELANJA, true)) {
        continue;
      }
      $grup[$this->kunciGrupKwitansi($b, $petaManual)][] = $b;
    }

    return $grup;
  }

  /** Urutkan grup menurut tanggal transaksi paling awal grup, lalu id baris terkecil grup. */
  private function urutkanGrupKwitansi(array $grup): array
  {
    $meta = fn(array $rows) => [
      collect($rows)->map(fn($r) => $r->tanggal_transaksi?->getTimestamp() ?? 0)->min(),
      collect($rows)->min('id'),
    ];
    uasort($grup, fn($a, $b) => $meta($a) <=> $meta($b));

    return $grup;
  }

  /** Posisi grup (1-based) di antara semua grup belanja sekolah pada tahun itu. */
  private function nomorUrutKwitansi(int $sekolahId, string $kunciGrup, int $tahun): int
  {
    return $this->petaNomorKwitansiTahun($sekolahId, $tahun)[$kunciGrup] ?? 0;
  }

  /**
   * Peta nomor urut kwitansi satu tahun kalender:
   * kunci grup => nomor (posisi grup dalam urutan
   * kronologis seluruh grup belanja tahun itu).
   * Dihitung SEKALI per (sekolah, tahun) lalu disimpan
   * di memo — cetak massal dulu memanggil
   * nomorUrutKwitansi per grup sehingga seluruh baris
   * setahun ditanya & dikelompokkan ulang ratusan kali
   * sampai melewati batas waktu PHP di hosting.
   *
   * @return array<string, int>
   */
  private function petaNomorKwitansiTahun(int $sekolahId, int $tahun): array
  {
    $kunciMemo = $sekolahId . '|' . $tahun;
    if (isset($this->memoNomorKwitansi[$kunciMemo])) {
      return $this->memoNomorKwitansi[$kunciMemo];
    }

    $baris = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->whereYear('tanggal_transaksi', $tahun)
      ->orderBy('tanggal_transaksi')
      ->orderBy('id')
      ->get();

    $peta = $this->petaGrupManual($sekolahId, $baris->pluck('id')->all());
    $grup = $this->urutkanGrupKwitansi($this->grupKwitansi($baris, $peta));

    $hasil = [];
    $no = 1;
    foreach (array_keys($grup) as $kunciGrup) {
      $hasil[(string) $kunciGrup] = $no++;
    }

    return $this->memoNomorKwitansi[$kunciMemo] = $hasil;
  }

  /**
   * Penandatangan kwitansi: Kepala Sekolah dari detail
   * sekolah (cadangan PTK ber-jabatan Kepala Sekolah) dan
   * Bendahara dari PTK (jabatan atau peran tambahan).
   *
   * @return array{kepala: array{nama: ?string, nip: ?string}, bendahara: array{nama: ?string, nip: ?string}}
   */
  private function penandatangan(int $sekolahId, $sekolah): array
  {
    if (isset($this->memoPenandatangan[$sekolahId])) {
      return $this->memoPenandatangan[$sekolahId];
    }

    $kepala = ['nama' => null, 'nip' => null];
    $detail = $sekolah?->detailTerbaru;
    if ($detail && trim((string) $detail->kepala_sekolah) !== '') {
      $kepala = ['nama' => $detail->kepala_sekolah, 'nip' => $detail->nip];
    } else {
      $ptkKepala = Ptk::where('sekolah_id', $sekolahId)
        ->where('jabatan', 'Kepala Sekolah')
        ->where('status', 'aktif')
        ->first();
      if ($ptkKepala) {
        $kepala = ['nama' => $ptkKepala->nama_lengkap, 'nip' => $ptkKepala->nip];
      }
    }

    $bendahara = ['nama' => null, 'nip' => null];
    $ptkBendahara = Ptk::where('sekolah_id', $sekolahId)
      ->where('status', 'aktif')
      ->where(function ($q) {
        $q->where('jabatan', 'Bendahara')
          ->orWhereJsonContains('peran_tambahan', 'Bendahara');
      })
      ->first();
    if ($ptkBendahara) {
      $bendahara = ['nama' => $ptkBendahara->nama_lengkap, 'nip' => $ptkBendahara->nip];
    }

    return $this->memoPenandatangan[$sekolahId] = [
      'kepala' => $kepala,
      'bendahara' => $bendahara,
    ];
  }

  /** Susun data satu kwitansi dari grup barisnya. */
  private function dataKwitansi(int $sekolahId, array $grup, int $nomorUrut): array
  {
    $grup = array_values($grup);
    $pertama = $grup[0];

    // Grup manual: nama aliasnya menjadi uraian
    // pembayaran kwitansi (menggantikan uraian baris /
    // teks generik) — keanggotaan cukup dicek dari baris
    // pertama karena seluruh grup berbagi kunci yang sama.
    $grupManual = null;
    $anggotaManual = BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
      ->where('bos_kas_umum_id', $pertama->id)
      ->first();
    if ($anggotaManual) {
      $grupManual = BosSpjGrupManual::where('sekolah_id', $sekolahId)
        ->find($anggotaManual->grup_manual_id);
    }

    // Nama tampilan per grup (meta SPJ): menggantikan
    // uraian kwitansi khusus grup ini bila diisi —
    // di bawah nama grup manual, di atas uraian asli.
    $namaTampilGrup = null;
    if (!$grupManual) {
      $metaNama = BosSpjGrup::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $this->kunciGrupKwitansi($pertama))
        ->first();
      $namaTampilGrup = $metaNama?->nama ?: null;
    }

    // Alias teks sebagai cadangan nama dokumen —
    // rantai nama yang sama dengan tampilan BKU
    // (keputusan user 2026-11-28): nama grup manual /
    // nama tampilan grup, lalu alias teks uraian baris
    // pertama, terakhir uraian asli / teks generik.
    // Peta yang sama dipakai untuk nama rincian per
    // item (alias ?? uraian asli per teks).
    $petaAliasKw = $this->petaAlias($sekolahId, collect($grup)->pluck('uraian'));
    $aliasGrup = (!$grupManual && !$namaTampilGrup)
      ? ($petaAliasKw[$pertama->uraian] ?? null)
      : null;

    // Nama uraian BKU per baris (nama khusus item itu
    // sendiri, diedit dari BKU): lapisan paling
    // spesifik untuk rincian per item, dan untuk
    // uraian kwitansi grup berisi satu baris.
    $petaNamaBarisKw = $this->petaNamaBaris($sekolahId, collect($grup)->pluck('id'));

    $nota = null;
    if (!empty($pertama->id_kas_nota)) {
      $nota = BosKasNota::where('id_arkas', $pertama->id_kas_nota)
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->first();
    }

    $total = array_sum(array_map(fn($b) => (float) $b->saldo, $grup));

    $rekeningUnik = collect($grup)->pluck('kode_rekening')->filter()->unique()->values();
    $kodeRekening = $rekeningUnik->count() === 1
      ? $rekeningUnik->first()
      : ($nota->kode_rekening ?? null);

    // Uraian cadangan grup banyak baris yang tidak punya
    // nama apa pun (bukan grup manual, tanpa nama tampilan
    // grup, tanpa alias): pakai nama rekening grupnya —
    // "Pembayaran <nama rekening>" — menggantikan teks
    // generik (keputusan pemilik 2026-12-02). Nama rekening
    // dari cermin ref_rekening global, varian tahun
    // transaksi diutamakan (pola yang sama dengan nama
    // rekening di daftar BKU).
    $uraianCadanganGrup = 'Pembayaran belanja barang/jasa';
    if (count($grup) > 1 && !$grupManual && !$namaTampilGrup
      && !$aliasGrup && $kodeRekening) {
      $tahunGrup = $pertama->tanggal_transaksi
        ? (int) \Carbon\Carbon::parse($pertama->tanggal_transaksi)->format('Y')
        : (int) now()->format('Y');
      $namaRekeningGrup = BosRefRekening::where('kode_rekening', $kodeRekening)
        ->orderByRaw('(tahun = ?) DESC', [$tahunGrup])
        ->value('nama_rekening');
      if ($namaRekeningGrup) {
        $uraianCadanganGrup = 'Pembayaran ' . $namaRekeningGrup;
      }
    }

    $fmtVolume = function ($v) {
      if ($v === null) {
        return null;
      }
      $s = number_format((float) $v, 2, ',', '.');
      return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    };

    $tanggal = $nota->tanggal_nota ?? $pertama->tanggal_transaksi;
    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);

    return [
      'nomor' => str_pad((string) $nomorUrut, 3, '0', STR_PAD_LEFT),
      'no_bukti' => $nota->no_bukti ?? ($pertama->no_bukti ?? null),
      'kode_rekening' => $kodeRekening,
      'uraian' => $grupManual
        ? $grupManual->nama
        : (count($grup) === 1
          ? ($petaNamaBarisKw[$pertama->id] ?? $namaTampilGrup ?? $aliasGrup ?? $pertama->uraian)
          : ($namaTampilGrup ?? $aliasGrup
            ?? $uraianCadanganGrup)),
      'grup_manual' => (bool) $grupManual,
      'nama_alias' => $grupManual?->nama,
      'nama_grup' => $namaTampilGrup,
      'alias' => $aliasGrup,
      'rincian' => array_map(fn($b) => [
        'uraian' => $petaNamaBarisKw[$b->id] ?? $petaAliasKw[$b->uraian] ?? $b->uraian,
        'kode_rekening' => $b->kode_rekening,
        'volume' => $fmtVolume($b->volume),
        'saldo' => (float) $b->saldo,
      ], $grup),
      'total' => $total,
      'terbilang' => Terbilang::rupiah($total),
      'tanggal' => $tanggal?->format('d-m-Y'),
      'penerima' => $nota->nama_toko ?? null,
      'ttd' => $this->penandatangan($sekolahId, $sekolah),
    ];
  }

  /**
   * Daftar kwitansi untuk satu grup: SELALU tepat satu
   * kwitansi per grup (keputusan pemilik 2026-12-05),
   * berapa pun jumlah penerima SPJ-nya — rincian per
   * orang tampil di Daftar Penerima SPJ, bukan sebagai
   * kwitansi terpisah bernomor akhiran. Nama
   * penandatangan kwitansi mengikuti penerima PERTAMA
   * pada daftar penerima grup (keputusan pemilik
   * 2026-12-05; untuk jenis toko: nama pemilik tokonya
   * bila terisi); grup tanpa penerima mengikuti bawaan
   * dataKwitansi (nama toko pada nota).
   */
  /**
   * Cari induk penerima TOKO sekolah ini yang namanya
   * sama persis (abaikan huruf besar/kecil dan spasi
   * tepi) dengan nama yang diberikan — jalan penghubung
   * untuk snapshot toko tanpa tautan penerima_id dan
   * untuk grup yang belum punya penerima (nama tampil
   * masih nama toko dari nota ARKAS).
   */
  private function indukTokoDariNama(int $sekolahId, ?string $nama): ?Penerima
  {
    $target = mb_strtolower(trim((string) $nama));
    if ($target === '') {
      return null;
    }

    return Penerima::where('sekolah_id', $sekolahId)
      ->where('jenis', 'toko')
      ->get()
      ->first(fn($m) => mb_strtolower(trim((string) $m->nama)) === $target);
  }

  private function daftarKwitansiGrup(int $sekolahId, string $kunci, array $grup, int $nomorUrut): array
  {
    $grup = array_values($grup);
    $dasar = $this->dataKwitansi($sekolahId, $grup, $nomorUrut);

    $penerima = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('urutan')
      ->orderBy('id')
      ->get();

    if ($penerima->isNotEmpty()) {
      $p = $penerima->first();
      $nama = $p->nama;
      $induk = null;
      if ($p->penerima_id) {
        // Jenis efektif dibaca dari snapshot ATAU induk
        // tertaut: snapshot lama dari alur tambah-dari-
        // induk tersimpan sebagai 'orang' karena jenis
        // induk dulu tidak ikut tersalin, jadi nama
        // pemilik tidak pernah terambil.
        $induk = Penerima::where('sekolah_id', $sekolahId)
          ->where('id', $p->penerima_id)
          ->first();
      } elseif ($p->jenis === 'toko') {
        // Snapshot toko tanpa tautan (ketikan manual /
        // dari nama toko nota): cari induk toko sekolah
        // ini yang namanya sama persis.
        $induk = $this->indukTokoDariNama($sekolahId, $p->nama);
      }
      $adalahToko = $p->jenis === 'toko'
        || ($induk && $induk->jenis === 'toko');
      if ($adalahToko && $induk && !empty($induk->pemilik)) {
        $nama = $induk->pemilik;
      }
      $dasar['penerima'] = $nama;
    } elseif (!empty($dasar['penerima'])) {
      // Grup tanpa penerima sama sekali: nama tampil
      // berasal dari nama toko pada nota ARKAS — bila
      // toko itu ada di induk penerima sekolah ini,
      // tampilkan nama pemiliknya.
      $induk = $this->indukTokoDariNama($sekolahId, (string) $dasar['penerima']);
      if ($induk && !empty($induk->pemilik)) {
        $dasar['penerima'] = $induk->pemilik;
      }
    }

    return [$dasar];
  }

  /**
   * Susun data Tanda Terima satu grup non-barang: daftar
   * penerima jenis 'orang' saja (baris toko tidak ikut —
   * Tanda Terima untuk pembayaran ke orang). Judul
   * kegiatan mengikuti rantai nama dataKwitansi: nama
   * grup manual / nama tampilan grup, lalu alias teks,
   * terakhir uraian asli. Kolom identitas memakai
   * NPWP (meniru contoh resmi); identitas yang kosong
   * pada snapshot dipulihkan dari PTK / induk
   * penerima tertaut saat dokumen disusun.
   */
  /**
   * Nama orang berhuruf proper (huruf judul) kecuali
   * gelar di belakang koma, yang dipertahankan apa
   * adanya: "AHMAD KHOZIN, S.Pd" menjadi "Ahmad
   * Khozin, S.Pd". Tanpa koma, seluruh nama
   * dihurufjudulkan.
   */
  private function namaProper(string $nama): string
  {
    $nama = trim($nama);
    if ($nama === '') {
      return $nama;
    }
    $koma = strpos($nama, ',');
    $kepala = $koma === false ? $nama : substr($nama, 0, $koma);
    $ekor = $koma === false ? '' : substr($nama, $koma);

    return mb_convert_case(mb_strtolower($kepala), MB_CASE_TITLE, 'UTF-8') . $ekor;
  }

  private function dataTandaTerima(int $sekolahId, string $kunci, array $grup): array
  {
    $grup = array_values($grup);
    $dasar = $this->dataKwitansi($sekolahId, $grup, 0);

    $judul = !empty($dasar['grup_manual'])
      ? $dasar['uraian']
      : (count($grup) === 1 ? $dasar['uraian'] : $grup[0]->uraian);

    $penerima = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->where('jenis', 'orang')
      ->orderBy('urutan')
      ->orderBy('id')
      ->get();

    $fmtVolume = function ($v) {
      if ($v === null) {
        return null;
      }
      $s = number_format((float) $v, 2, ',', '.');
      return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    };

    $baris = $penerima->map(function ($p) use ($fmtVolume) {
      // Pulihkan identitas dari sumbernya bila snapshot
      // kosong (snapshot lama dibuat sebelum datanya
      // terisi di PTK / induk penerima): pangkat,
      // NPWP, dan NIK dibaca dari sumber yang tertaut.
      $pangkat = $p->pangkat_gol;
      $npwp = $p->npwp;
      $nik = $p->nik;
      if ((!$pangkat || !$npwp || !$nik) && $p->ptk_id) {
        $ptk = Ptk::find($p->ptk_id);
        if ($ptk) {
          $pangkat = $pangkat ?: $ptk->pangkat_golongan;
          $npwp = $npwp ?: $ptk->npwp;
          $nik = $nik ?: $ptk->nik;
        }
      }
      if ((!$pangkat || !$npwp || !$nik) && $p->penerima_id) {
        $induk = Penerima::find($p->penerima_id);
        if ($induk) {
          $pangkat = $pangkat ?: $induk->pangkat_gol;
          $npwp = $npwp ?: $induk->npwp;
          $nik = $nik ?: $induk->nik;
        }
      }

      return [
        'nama' => $this->namaProper((string) $p->nama),
        'pangkat_gol' => $pangkat,
        // Kolom NPWP: bila NPWP kosong, tampilkan NIK
        // (bagi orang pribadi NIK berlaku sebagai
        // NPWP) agar kolom identitas tidak kosong.
        'npwp' => $npwp ?: $nik,
        'nik' => $nik,
        'volume' => $fmtVolume((float) $p->volume),
        'satuan' => (float) $p->satuan,
        'jumlah' => $p->jumlah,
        'pph' => $p->pph,
        'diterima' => $p->diterima,
      ];
    })->all();

    // Nama penandatangan juga berhuruf proper
    // (kecuali gelar) pada dokumen ini.
    $ttd = $dasar['ttd'];
    foreach (['kepala', 'bendahara'] as $peranTtd) {
      if (!empty($ttd[$peranTtd]['nama'])) {
        $ttd[$peranTtd]['nama'] = $this->namaProper((string) $ttd[$peranTtd]['nama']);
      }
    }

    // Kop surat dari susunan bersama KopSekolah
    // (gambar kop landscape bila ada, kop teks
    // pemerintah sebagai cadangan di view).
    $sekolahKop = Sekolah::with('detailTerbaru')->find($sekolahId);
    $kopData = $sekolahKop
      ? KopSekolah::data($sekolahKop, SekolahLogo::TIPE_KOP_LANDSCAPE)
      : [];

    return [
      'kegiatan' => $judul,
      'kop' => $kopData['kop'] ?? null,
      'logo_pemda' => $kopData['logo_pemda'] ?? null,
      'kop_pemerintah' => $kopData['kop_pemerintah'] ?? null,
      'nama_sekolah' => $kopData['nama_sekolah'] ?? null,
      'npsn' => $kopData['npsn'] ?? null,
      'akreditasi' => $kopData['akreditasi'] ?? null,
      'alamat_kop' => $kopData['alamat_kop'] ?? null,
      'email' => $kopData['email'] ?? null,
      'no_bukti' => $dasar['no_bukti'],
      'kode_rekening' => $dasar['kode_rekening'],
      'tanggal' => collect($grup)->max('tanggal_transaksi'),
      'baris' => $baris,
      'total_jumlah' => array_sum(array_column($baris, 'jumlah')),
      'total_pph' => array_sum(array_column($baris, 'pph')),
      'total_diterima' => array_sum(array_column($baris, 'diterima')),
      'ttd' => $ttd,
    ];
  }

  /**
   * Deteksi kategori non-barang dari kode rekening
   * (struktur kode rekening belanja daerah yang dipakai
   * ARKAS). Non-barang = pembayaran ke ORANG (sasaran
   * dokumen Tanda Terima), bukan pembelian barang dari
   * toko. Aturannya, menurut segmen kode yang dipisah
   * titik:
   * - 5.1.01...    Belanja Pegawai (honorarium &
   *                tambahan penghasilan) → non-barang.
   *                Contoh: 5.1.01.02.01.0001.
   * - 5.1.02.04... Belanja Perjalanan Dinas (transport
   *                orang) → non-barang.
   *                Contoh: 5.1.02.04.01.0003.
   * - 5.1.02.02.01... Belanja Jasa Kantor rincian
   *                honorarium (narasumber / moderator /
   *                panitia) & belanja jasa tenaga
   *                (administrasi, pendidikan,
   *                kebersihan, keamanan, ahli, dst)
   *                → non-barang. Contoh:
   *                5.1.02.02.01.0003, 5.1.02.02.01.0026.
   * Di luar itu barang: mis. 5.1.02.01.01.0024 (belanja
   * barang pakai habis / ATK) dan 5.2... (belanja
   * modal). Kode kosong / tak dikenal → barang.
   * Hasil deteksi bisa diganti manual per grup lewat
   * kolom kategori di bos_spj_grup (null = otomatis).
   */
  private function deteksiNonBarang(?string $kodeRekening): bool
  {
    if (!$kodeRekening) {
      return false;
    }
    $s = explode('.', trim($kodeRekening));
    if (($s[0] ?? '') !== '5' || ($s[1] ?? '') !== '1') {
      return false;
    }
    // Belanja Pegawai (5.1.01...): honorarium & tambahan penghasilan.
    if (($s[2] ?? '') === '01') {
      return true;
    }
    // Belanja Perjalanan Dinas (5.1.02.04...): transport orang.
    if (($s[2] ?? '') === '02' && ($s[3] ?? '') === '04') {
      return true;
    }
    // Belanja Jasa Kantor (5.1.02.02.01...): honorarium narasumber/
    // moderator/panitia & belanja jasa tenaga (administrasi,
    // pendidikan, kebersihan, keamanan, ahli, dst) — pembayaran
    // ke orang, bukan pembelian barang dari toko.
    if (($s[2] ?? '') === '02' && ($s[3] ?? '') === '02' && ($s[4] ?? '') === '01') {
      return true;
    }
    return false;
  }

  /** Grup dianggap non-barang bila SALAH SATU barisnya terdeteksi non-barang. */
  private function deteksiNonBarangGrup(array $grup): bool
  {
    foreach ($grup as $b) {
      if ($this->deteksiNonBarang($b->kode_rekening ?? null)) {
        return true;
      }
    }
    return false;
  }

  /**
   * Kategori grup SPJ: 'barang' | 'barang_konsumsi' |
   * 'non_barang'. Deteksi otomatis hanya membedakan
   * non-barang (dari kode rekening) vs barang;
   * 'barang_konsumsi' hanya lewat pilihan manual.
   * Override manual tersimpan di bos_spj_grup.kategori
   * (null = ikut deteksi).
   *
   * @return array{deteksi: string, manual: ?string, efektif: string}
   */
  private function kategoriGrup(array $grup, ?BosSpjGrup $meta): array
  {
    $deteksi = $this->deteksiNonBarangGrup($grup) ? 'non_barang' : 'barang';
    $manual = $meta?->kategori;
    return [
      'deteksi' => $deteksi,
      'manual' => $manual,
      'efektif' => $manual ?? $deteksi,
    ];
  }

  /** Cetak kwitansi untuk grup nota/bukti dari satu baris BKU. */
  public function cetakKwitansi(Request $request, int $id)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }

    $baris = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->first();
    if (!$baris) {
      abort(404);
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);

    $tahun = (int) ($baris->tanggal_transaksi?->format('Y') ?? now()->format('Y'));
    $nomor = $this->nomorUrutKwitansi($sekolahId, $kunci, $tahun);
    $daftar = $this->daftarKwitansiGrup($sekolahId, $kunci, $grup, $nomor);

    return Pdf::loadView('content.kelola-bos.kwitansi-pdf', [
      'daftarKwitansi' => $daftar,
      'sekolah' => $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId),
    ])->setPaper('a4', 'portrait')
      ->stream('kwitansi-' . ($daftar[0]['no_bukti'] ?? $id) . '.pdf');
  }

  /**
   * Cetak Tanda Terima untuk satu grup BKU — hanya grup
   * berkategori efektif non-barang yang punya minimal
   * satu penerima jenis 'orang'; selain itu 404.
   */
  public function cetakTandaTerima(Request $request, int $id)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }

    $baris = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->first();
    if (!$baris) {
      abort(404);
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);

    $meta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if ($this->kategoriGrup($grup, $meta)['efektif'] !== 'non_barang') {
      abort(404);
    }

    $data = $this->dataTandaTerima($sekolahId, $kunci, $grup);
    if (empty($data['baris'])) {
      abort(404);
    }

    return Pdf::loadView('content.kelola-bos.tanda-terima-pdf', [
      'daftarTandaTerima' => [$data],
      'sekolah' => $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId),
    ])->setPaper('a4', 'landscape')
      ->stream('tanda-terima-' . ($data['no_bukti'] ?? $id) . '.pdf');
  }

  /**
   * Susun data Dokumen Pembelian Barang satu grup
   * (mengikuti contoh file "Dokumen Pembelian Barang"
   * sekolah): Surat Pesanan, Berita Acara Negosiasi,
   * dan Berita Acara Serah Terima. (Berita Acara
   * Pendistribusian Barang belum dibuat — keputusan
   * pengguna 2026-11-29.)
   * - Barang dari item grup: nama mengikuti rantai nama
   *   tampilan kwitansi; harga satuan diturunkan dari
   *   nominal / volume (kas_umum ARKAS tidak menyimpannya).
   *   Satuan teks (rim/pak/dll) juga tidak ada di kas_umum —
   *   ia tinggal di kertas kerja: diambil dari jadwal
   *   bos_rapbs_periode baris itu (cadangan: satuan
   *   bos_rapbs induknya), rantai yang sama seperti kode
   *   kegiatan. Baris tanpa tautan jadwal tampil tanpa
   *   satuan.
   * - Harga Penawaran = Harga Negosiasi = harga BKU.
   * - Identitas toko: nama dari nota; pemilik, alamat,
   *   dan no. HP dari induk Penerima jenis toko yang
   *   terhubung ke penerima tersimpan grup (snapshot
   *   penerima grup tidak menyimpan ketiganya).
   * - PPN dari jumlah PPN penerima tersimpan grup.
   */
  private function dataDokumenBarang(
    int $sekolahId,
    string $kunci,
    array $grup,
    ?string $nomorPesanan,
    ?string $nomorBast
  ): array {
    $grup = array_values($grup);
    $dasar = $this->dataKwitansi($sekolahId, $grup, 0);
    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);
    $detail = $sekolah?->detailTerbaru;

    $fmtVolume = function ($v) {
      if ($v === null) {
        return null;
      }
      $s = number_format((float) $v, 2, ',', '.');
      return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    };

    // Satuan per baris dari jadwal kertas kerjanya.
    $idPeriodeGrup = collect($grup)->pluck('id_rapbs_periode')
      ->filter()->unique()->values();
    $periodeGrup = $idPeriodeGrup->isEmpty() ? collect()
      : BosRapbsPeriode::where('sekolah_id', $sekolahId)
        ->whereIn('id_arkas', $idPeriodeGrup)
        ->where('soft_delete', false)
        ->get(['id_arkas', 'id_rapbs_arkas', 'satuan'])
        ->keyBy('id_arkas');
    $idRapbsKurang = $periodeGrup
      ->filter(fn($p) => !$p->satuan)
      ->pluck('id_rapbs_arkas')->filter()->unique()->values();
    $petaSatuanRapbs = $idRapbsKurang->isEmpty() ? collect()
      : BosRapbs::where('sekolah_id', $sekolahId)
        ->whereIn('id_arkas', $idRapbsKurang)
        ->where('soft_delete', false)
        ->pluck('satuan', 'id_arkas');
    $satuanBaris = function ($b) use ($periodeGrup, $petaSatuanRapbs) {
      $p = $b->id_rapbs_periode
        ? $periodeGrup->get($b->id_rapbs_periode)
        : null;
      if (!$p) {
        return null;
      }
      return $p->satuan ?: ($petaSatuanRapbs[$p->id_rapbs_arkas] ?? null);
    };

    $barang = [];
    foreach ($grup as $i => $b) {
      $volume = (float) ($b->volume ?? 0);
      $jumlah = (float) $b->saldo;
      $satuan = $satuanBaris($b);
      $barang[] = [
        'nama' => $dasar['rincian'][$i]['uraian'] ?? $b->uraian,
        'volume' => $volume,
        'volume_fmt' => $fmtVolume($volume),
        'satuan' => $satuan,
        'banyaknya' => trim(($fmtVolume($volume) ?? '') . ' ' . ($satuan ?? '')),
        'harga_satuan' => $volume > 0 ? round($jumlah / $volume, 2) : 0.0,
        'jumlah' => $jumlah,
      ];
    }

    $penerimaGrup = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('urutan')
      ->orderBy('id')
      ->get();
    $ppn = (float) $penerimaGrup->sum('ppn_rp');

    $toko = [
      'nama' => $dasar['penerima'],
      'pemilik' => null,
      'alamat' => null,
      'no_hp' => null,
    ];
    $penerimaToko = $penerimaGrup->firstWhere('jenis', 'toko');
    $indukToko = null;
    if ($penerimaToko && $penerimaToko->penerima_id) {
      $indukToko = Penerima::where('sekolah_id', $sekolahId)->find($penerimaToko->penerima_id);
    }
    if (!$penerimaToko) {
      // Snapshot lama dari alur tambah-dari-induk bisa
      // tersimpan sebagai 'orang' — kenali toko dari
      // jenis induk tertautnya.
      foreach ($penerimaGrup as $p) {
        if (!$p->penerima_id) {
          continue;
        }
        $induk = Penerima::where('sekolah_id', $sekolahId)->find($p->penerima_id);
        if ($induk && $induk->jenis === 'toko') {
          $penerimaToko = $p;
          $indukToko = $induk;
          break;
        }
      }
    }
    if ($penerimaToko) {
      $toko['nama'] = $toko['nama'] ?: $penerimaToko->nama;
      if ($indukToko) {
        $toko['pemilik'] = $indukToko->pemilik;
        $toko['alamat'] = $indukToko->alamat;
        $toko['no_hp'] = $indukToko->no_hp;
      }
    } elseif (!empty($toko['nama'])) {
      // Grup belum punya penerima toko: cocokkan nama
      // toko nota ke induk penerima agar kepala dokumen
      // tetap memuat pemilik, alamat & no. HP toko.
      $induk = $this->indukTokoDariNama($sekolahId, (string) $toko['nama']);
      if ($induk) {
        $toko['pemilik'] = $induk->pemilik;
        $toko['alamat'] = $induk->alamat;
        $toko['no_hp'] = $induk->no_hp;
      }
    }

    $anggaran = BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('id_arkas', $grup[0]->id_anggaran_arkas)
      ->where('soft_delete', false)
      ->first();

    $tanggalPesanan = collect($grup)->min('tanggal_transaksi');
    $tanggalBa = collect($grup)->max('tanggal_transaksi');
    $eja = fn($n) => str_replace(' Rupiah', '', Terbilang::rupiah((int) $n));
    $namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $kalimatTanggal = function ($tanggal) use ($eja, $namaHari, $namaBulan) {
      if (!$tanggal) {
        return 'hari .......... tanggal .......... bulan .......... tahun ..........';
      }
      $t = \Carbon\Carbon::parse($tanggal);
      return 'hari ' . $namaHari[$t->dayOfWeek]
        . ' tanggal ' . $eja($t->format('j'))
        . ' bulan ' . $namaBulan[(int) $t->format('n')]
        . ' tahun ' . $eja($t->format('Y'));
    };

    $namaKab = $detail?->regency?->name;
    $metaDesa = $detail?->village?->meta;
    $kopData = KopSekolah::data($sekolah, SekolahLogo::TIPE_KOP_POTRAIT);

    return [
      'sekolah' => $sekolah,
      'detail' => $detail,
      'kop' => $kopData['kop'],
      'logo_pemda' => $kopData['logo_pemda'],
      'kop_pemerintah' => $kopData['kop_pemerintah'],
      'npsn' => $kopData['npsn'],
      'akreditasi' => $kopData['akreditasi'],
      'email' => $kopData['email'],
      'alamat_kop' => $kopData['alamat_kop'],
      'nama_sekolah' => $detail->nama_sekolah ?? 'Sekolah #' . $sekolahId,
      'alamat_sekolah' => trim(implode(' ', array_filter([
        $detail?->alamat_sekolah,
        $detail?->village ? 'Desa ' . \App\Support\KopSekolah::judulNamaPublik($detail->village->name) : null,
        $detail?->district ? 'Kec. ' . \App\Support\KopSekolah::judulNamaPublik($detail->district->name) : null,
        $namaKab ? \App\Support\KopSekolah::judulNamaPublik($namaKab) : null,
      ]))),
      'tempat' => Str::title(strtolower((string) ($detail?->village?->name ?? $detail?->district?->name ?? ''))),
      'ttd' => $dasar['ttd'],
      'no_bukti' => $dasar['no_bukti'],
      'no_nota' => $this->nomorNotaGrup($sekolahId, $grup) ?: $dasar['no_bukti'],
      // Alamat ringkas kepala nota (keputusan pemilik
      // 2026-12-02): cukup nama desa + kecamatan dari
      // wilayah detail sekolah; cadangan alamat jalan
      // bila wilayah belum diisi.
      'alamat_nota' => collect([
        $detail?->village?->name,
        $detail?->district?->name ? 'Kec. ' . $detail->district->name : null,
      ])->filter()->implode(', ') ?: trim((string) ($detail?->alamat_sekolah ?? '')),
      'tanggal_nota' => $dasar['tanggal'],
      'barang' => $barang,
      'total' => (float) $dasar['total'],
      'ppn' => $ppn,
      'toko' => $toko,
      'nama_sumber' => $anggaran?->nama_sumber_dana,
      'tahun' => $tanggalPesanan ? (int) \Carbon\Carbon::parse($tanggalPesanan)->format('Y') : (int) now()->format('Y'),
      'tanggal_pesanan' => $tanggalPesanan,
      'tanggal_ba' => $tanggalBa,
      'kalimat_tanggal_ba' => $kalimatTanggal($tanggalBa),
      'nomor_pesanan' => $nomorPesanan ?: null,
      'nomor_bast' => $nomorBast ?: null,
    ];
  }

  /** Nomor nota ARKAS satu grup (no_nota di kas_umum_nota
   *  baris pertamanya); null bila grupnya tanpa nota atau
   *  nomornya memang kosong di ARKAS. */
  private function nomorNotaGrup(int $sekolahId, array $grup): ?string
  {
    $idNota = $grup[0]->id_kas_nota ?? null;
    if (!$idNota) {
      return null;
    }
    $nota = BosKasNota::where('id_arkas', $idNota)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->first();

    return $nota?->no_nota ?: null;
  }

  /**
   * Konteks grup untuk Dokumen Pembelian Barang dari
   * satu baris BKU perwakilan: sekolah, kunci grup, dan
   * baris-baris grupnya. Null bila barisnya bukan belanja
   * sekolah aktif atau grupnya berkategori non-barang
   * (dokumen barang hanya untuk grup barang).
   *
   * @return array{sekolahId: int, kunci: string, grup: array}|null
   */
  private function konteksDokumenBarang(Request $request, int $id): ?array
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      return null;
    }

    $baris = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->first();
    if (!$baris) {
      return null;
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);

    $meta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if ($this->kategoriGrup($grup, $meta)['efektif'] === 'non_barang') {
      return null;
    }

    return ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grup];
  }

  /**
   * Nomor dokumen barang yang sudah diterbitkan resmi
   * untuk grup ini (jenis => nomor). Pemetaan yang
   * suratnya sudah dibatalkan dari agenda Surat Keluar
   * tidak lagi dihormati, agar dokumennya bisa
   * diterbitkan ulang.
   *
   * @return array<string, string>
   */
  private function petaNomorDokumenBarang(int $sekolahId, string $kunci): array
  {
    return BosDokumenBarangNomor::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->whereHas('suratKeluar', fn($q) => $q->where('status', 'terbit'))
      ->pluck('nomor_surat', 'jenis')
      ->all();
  }

  /**
   * Tanggal surat penerbitan satu jenis dokumen barang:
   * Pesanan mengikuti tanggal transaksi pertama grup,
   * BAST tanggal transaksi terakhir grup — sama dengan
   * tanggal yang tercetak di dokumennya, agar pola
   * bulan romawi pratinjau Generate sama persis dengan
   * nomor terbitnya.
   */
  private function tanggalSuratDokumenBarang(array $grup, string $jenis): \Carbon\Carbon
  {
    $tanggal = $jenis === 'pesanan'
      ? collect($grup)->min('tanggal_transaksi')
      : collect($grup)->max('tanggal_transaksi');

    return $tanggal ? \Carbon\Carbon::parse($tanggal) : now();
  }

  /**
   * Cetak Dokumen Pembelian Barang untuk satu grup BKU
   * berkategori barang: jenis pesanan | negosiasi | bast
   * | nota | paket (keempatnya dalam satu PDF). Nota
   * adalah nota kontan dari toko berisi rincian barang
   * (Banyaknya + satuan, nama, harga satuan, jumlah) —
   * rincian yang sejak 2026-12-02 tidak lagi dicetak di
   * badan kwitansi.
   * Nomor Pesanan & nomor BAST dari parameter
   * nomor_pesanan & nomor_bast (kosong = bertitik di
   * dokumen); nomor yang sudah diterbitkan resmi lewat
   * Terapkan selalu menang atas parameter.
   */
  public function cetakDokumenBarang(Request $request, int $id, string $jenis)
  {
    if (!in_array($jenis, ['pesanan', 'negosiasi', 'bast', 'nota', 'paket'], true)) {
      abort(404);
    }
    $k = $this->konteksDokumenBarang($request, $id);
    if (!$k) {
      abort(404);
    }

    $tersimpan = $this->petaNomorDokumenBarang($k['sekolahId'], $k['kunci']);
    $data = $this->dataDokumenBarang(
      $k['sekolahId'],
      $k['kunci'],
      $k['grup'],
      $tersimpan['pesanan'] ?? (trim((string) $request->query('nomor_pesanan', '')) ?: null),
      $tersimpan['bast'] ?? (trim((string) $request->query('nomor_bast', '')) ?: null)
    );

    // Nota kontan dicetak di kertas A5 portrait (bentuk
    // buku nota); jenis lain — termasuk Paket — tetap A4
    // portrait (satu PDF hanya bisa satu ukuran kertas,
    // jadi nota di dalam Paket ikut A4).
    $pdf = Pdf::loadView('content.kelola-bos.dokumen-barang-pdf', [
      'd' => $data,
      'jenis' => $jenis,
    ]);
    if ($jenis === 'nota') {
      $pdf->setPaper('a5', 'portrait');
    } else {
      $pdf->setPaper('a4', 'portrait');
    }

    return $pdf->stream('dokumen-barang-' . $jenis . '-' . ($data['no_bukti'] ?? $id) . '.pdf');
  }

  /**
   * Keadaan nomor resmi kedua dokumen barang untuk
   * modal di BKU: apakah fitur surat keluar aktif, dan
   * nomor mana yang sudah terbit & terkunci.
   */
  public function dokumenBarangNomorStatus(Request $request, int $id)
  {
    $k = $this->konteksDokumenBarang($request, $id);
    if (!$k) {
      abort(404);
    }
    $sekolah = Sekolah::find($k['sekolahId']);
    $tersimpan = $this->petaNomorDokumenBarang($k['sekolahId'], $k['kunci']);

    $perJenis = fn(string $jenis) => [
      'nomor' => $tersimpan[$jenis] ?? null,
      'terkunci' => isset($tersimpan[$jenis]),
    ];

    return response()->json([
      'nomor_aktif' => (bool) ($sekolah?->hasFitur('surat-keluar')),
      'pesanan' => $perJenis('pesanan'),
      'bast' => $perJenis('bast'),
    ]);
  }

  /**
   * Pratinjau nomor surat berikutnya (kategori 900
   * Keuangan) untuk satu dokumen barang grup ini —
   * tombol Generate di modal. Hanya pratinjau: nomor
   * resmi tidak terpakai sampai Terapkan. Dokumen yang
   * sudah terbit mengembalikan nomor terkuncinya.
   */
  public function dokumenBarangNomorBerikutnya(Request $request, int $id)
  {
    $jenis = (string) $request->query('jenis', '');
    if (!in_array($jenis, ['pesanan', 'bast'], true)) {
      abort(422);
    }
    $k = $this->konteksDokumenBarang($request, $id);
    if (!$k) {
      abort(404);
    }
    $sekolah = Sekolah::find($k['sekolahId']);
    if (!$sekolah || !$sekolah->hasFitur('surat-keluar')) {
      abort(404);
    }

    $tersimpan = $this->petaNomorDokumenBarang($k['sekolahId'], $k['kunci']);
    if (isset($tersimpan[$jenis])) {
      return response()->json(['nomor' => $tersimpan[$jenis], 'terkunci' => true]);
    }

    \App\Support\NomorSurat::pastikanKategoriBawaan($k['sekolahId']);
    $kategori = \App\Models\SuratKategori::where('sekolah_id', $k['sekolahId'])
      ->where('kode', '900')
      ->first();
    $tanggalSurat = $this->tanggalSuratDokumenBarang($k['grup'], $jenis);

    return response()->json([
      'nomor' => \App\Support\NomorSurat::contohBerikutnya($k['sekolahId'], $kategori, $tanggalSurat),
    ]);
  }

  /**
   * Terapkan nomor dokumen barang: pola yang sama
   * dengan Terapkan SPJ BOS. Nomor hasil Generate
   * dikirim ke sini dan diperiksa di dalam transaksi
   * dengan baris pengaturan terkunci terhadap nomor
   * resmi berikutnya saat ini: sama → diterbitkan
   * sebagai SuratKeluar bersumber 'dokumen-barang'
   * (kategori 900) beserta pemetaannya dan terkunci;
   * berubah → ditolak dengan nomor terbaru. Memanggil
   * ulang untuk dokumen yang sudah terbit
   * mengembalikan nomor yang sama.
   */
  public function dokumenBarangNomorTerapkan(Request $request, int $id)
  {
    $jenis = (string) $request->input('jenis', '');
    $nomorKirim = trim((string) $request->input('nomor', ''));
    if (!in_array($jenis, ['pesanan', 'bast'], true)) {
      abort(422);
    }
    $k = $this->konteksDokumenBarang($request, $id);
    if (!$k) {
      abort(404);
    }
    $sekolah = Sekolah::find($k['sekolahId']);
    if (!$sekolah || !$sekolah->hasFitur('surat-keluar')) {
      abort(404);
    }

    $tersimpan = $this->petaNomorDokumenBarang($k['sekolahId'], $k['kunci']);
    if (isset($tersimpan[$jenis])) {
      return response()->json(['nomor' => $tersimpan[$jenis], 'terkunci' => true]);
    }
    if ($nomorKirim === '') {
      return response()->json(['message' => 'Generate dulu sebelum menerapkan nomor.'], 422);
    }

    $sekolahId = $k['sekolahId'];
    $dasar = $this->dataKwitansi($sekolahId, $k['grup'], 0);
    $labelToko = $dasar['penerima'] ?? ($dasar['no_bukti'] ?? 'Penyedia barang');
    [$perihal, $tujuan] = $jenis === 'pesanan'
      ? ['Pemesanan Barang — ' . $labelToko, $labelToko]
      : ['Berita Acara Serah Terima Barang — ' . $labelToko, $labelToko];
    $tanggalSurat = $this->tanggalSuratDokumenBarang($k['grup'], $jenis);

    $hasil = \Illuminate\Support\Facades\DB::transaction(
      function () use ($k, $jenis, $sekolahId, $perihal, $tujuan, $tanggalSurat, $nomorKirim) {
        // Kunci baris pengaturan sekolah: penghitung tidak
        // boleh bergerak di antara pemeriksaan & penerbitan.
        \App\Models\SuratPengaturan::untukSekolah($sekolahId);
        \App\Models\SuratPengaturan::where('sekolah_id', $sekolahId)
          ->lockForUpdate()
          ->first();
        \App\Support\NomorSurat::pastikanKategoriBawaan($sekolahId);
        $kategori = \App\Models\SuratKategori::where('sekolah_id', $sekolahId)
          ->where('kode', '900')
          ->first();

        $diharapkan = \App\Support\NomorSurat::contohBerikutnya($sekolahId, $kategori, $tanggalSurat);
        if ($nomorKirim !== $diharapkan) {
          return ['sesuai' => false, 'nomor_baru' => $diharapkan];
        }

        // Pemetaan lama yang suratnya sudah dibatalkan
        // dibuang agar grup ini bebas diterbitkan ulang.
        BosDokumenBarangNomor::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $k['kunci'])
          ->where('jenis', $jenis)
          ->delete();

        $pemetaan = BosDokumenBarangNomor::create([
          'sekolah_id' => $sekolahId,
          'grup_kunci' => $k['kunci'],
          'jenis' => $jenis,
        ]);

        $surat = \App\Models\SuratKeluar::create([
          'sekolah_id' => $sekolahId,
          'kategori_id' => $kategori?->id,
          'tanggal_surat' => $tanggalSurat,
          'tujuan' => $tujuan,
          'perihal' => $perihal,
          'isi_ringkas' => 'Diterbitkan dari Dokumen Pembelian Barang (Kelola BOS).',
          'sifat' => 'Biasa',
          'status' => 'draft',
          'dibuat_oleh' => Auth::id(),
          'sumber' => 'dokumen-barang',
          'sumber_id' => $pemetaan->id,
        ]);
        $surat = \App\Support\NomorSurat::terbitkan($surat);

        $pemetaan->update([
          'surat_keluar_id' => $surat->id,
          'nomor_surat' => $surat->nomor_surat,
        ]);

        return ['sesuai' => true, 'nomor' => $surat->nomor_surat];
      }
    );

    if (!$hasil['sesuai']) {
      return response()->json([
        'message' => 'Nomor sudah berubah — ada surat lain yang terbit lebih dulu.',
        'nomor_baru' => $hasil['nomor_baru'],
      ], 422);
    }

    return response()->json(['nomor' => $hasil['nomor'], 'terkunci' => true]);
  }

  /**
   * Kumpulkan grup kwitansi massal dari saringan
   * halaman BKU (tahun, tahap/bulan, sumber dana,
   * pencarian) — dipakai bersama oleh cetak massal
   * kwitansi, tanda terima, dan nota agar cakupannya
   * selalu sama.
   *
   * @return array<string, array> peta kunci grup =>
   *         baris-barisnya, terurut kronologis.
   */
  private function kumpulkanGrupMassal(Request $request, int $sekolahId): array
  {
    // Saringan sama seperti bku(), selalu dibatasi jenis belanja.
    $dasar = fn() => BosKasUmum::query()
      ->from('bos_kas_umum')
      ->leftJoin('bos_ref_bku', function ($j) {
        $j->on('bos_ref_bku.id_ref_bku', '=', 'bos_kas_umum.id_ref_bku');
      })
      ->leftJoin('bos_kas_nota', function ($j) {
        $j->on('bos_kas_nota.id_arkas', '=', 'bos_kas_umum.id_kas_nota')
          ->on('bos_kas_nota.sekolah_id', '=', 'bos_kas_umum.sekolah_id');
      })
      ->where('bos_kas_umum.sekolah_id', $sekolahId)
      ->where('bos_kas_umum.soft_delete', false);

    $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
    $daftarTahun = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->selectRaw(($driver === 'mysql'
        ? 'YEAR(tanggal_transaksi)'
        : "CAST(strftime('%Y', tanggal_transaksi) AS INTEGER)") . ' as tahun')
      ->distinct()
      ->orderByDesc('tahun')
      ->pluck('tahun')
      ->map(fn($t) => (int) $t)
      ->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);

    // Sumber dana mengikuti pilihan di halaman BKU
    // (pola yang sama dengan bku(): tidak dikirim =
    // bawaan BOS Reguler; 0 = semua sumber).
    $kelompokMassal = $this->kelompokVersi($sekolahId);
    $sumberMassal = $request->has('sumber_dana')
      ? ($request->integer('sumber_dana') > 0 ? $request->integer('sumber_dana') : null)
      : $this->sumberBawaan($kelompokMassal, $tahunEfektif ?? (int) now()->format('Y'));

    $saring = function ($q) use ($request, $tahunEfektif, $sekolahId, $sumberMassal) {
      $q->when($tahunEfektif !== null, fn($x) => $x->whereYear('bos_kas_umum.tanggal_transaksi', $tahunEfektif))
        ->when(true, function ($x) use ($request) {
          // Tahap + bulan di dalam tahap itu sama-sama
          // berlaku (saringan halaman BKU / modal
          // cakupan); bulan di luar tahap direset.
          [$tahapSaring, $bulanSaring] = $this->tahapBulanSaringan($request);
          $this->saringTahapBulan($x, $tahapSaring, $bulanSaring);
        })
        ->when($sumberMassal !== null, function ($x) use ($sekolahId, $sumberMassal) {
          $x->whereIn('bos_kas_umum.id_anggaran_arkas', function ($sub) use ($sekolahId, $sumberMassal) {
            $sub->select('id_arkas')->from('bos_anggaran')
              ->where('sekolah_id', $sekolahId)
              ->where('soft_delete', false)
              ->where('id_ref_sumber_dana', $sumberMassal);
          });
        })
        ->when($request->filled('cari'), function ($x) use ($request) {
          $cari = '%' . $request->input('cari') . '%';
          $x->where(function ($y) use ($cari) {
            $y->where('bos_kas_umum.uraian', 'like', $cari)
              ->orWhere('bos_kas_umum.no_bukti', 'like', $cari)
              ->orWhere('bos_kas_nota.nama_toko', 'like', $cari);
          });
        });
      return $q;
    };

    $baris = $saring($dasar())
      ->whereIn('bos_kas_umum.id_ref_bku', self::JENIS_BELANJA)
      ->select('bos_kas_umum.*')
      ->orderBy('bos_kas_umum.tanggal_transaksi')
      ->orderBy('bos_kas_umum.id')
      ->get();

    $peta = $this->petaGrupManual($sekolahId, $baris->pluck('id')->all());
    $grup = $this->urutkanGrupKwitansi($this->grupKwitansi($baris, $peta));
    return $grup;
  }

  /** Cetak kwitansi semua transaksi belanja sesuai saringan halaman BKU. */
  public function cetakKwitansiMassal(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }

    // Cetak massal bisa memuat ratusan kwitansi dalam
    // satu PDF — beri waktu lebih dari batas bawaan
    // 30 detik agar tidak terputus di tengah render.
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftarKwitansi = $this->daftarKwitansiMassal($request, $sekolahId);

    if (!$daftarKwitansi) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada transaksi belanja pada saringan ini.');
    }

    return Pdf::loadView('content.kelola-bos.kwitansi-pdf', [
      'daftarKwitansi' => $daftarKwitansi,
      'sekolah' => $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId),
    ])->setPaper('a4', 'portrait')
      ->stream('kwitansi-massal.pdf');
  }

  /**
   * Cetak massal TANDA TERIMA satu PDF untuk cakupan
   * saringan halaman BKU (semua / per tahap / per
   * bulan — modal yang sama dengan Cetak Kwitansi).
   * Hanya grup NON-BARANG yang punya penerima orang
   * yang ikut — syarat yang sama dengan cetak per grup;
   * grup lain dilewati diam-diam.
   */
  public function cetakTandaTerimaMassal(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftar = $this->daftarTandaTerimaMassal($request, $sekolahId);

    if (!$daftar) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada Tanda Terima pada saringan ini — Tanda Terima hanya untuk grup non-barang (pembayaran ke orang) yang sudah punya penerima.');
    }

    return Pdf::loadView('content.kelola-bos.tanda-terima-pdf', [
      'daftarTandaTerima' => $daftar,
      'sekolah' => $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId),
    ])->setPaper('a4', 'landscape')
      ->stream('tanda-terima-massal.pdf');
  }

  /**
   * Cetak massal NOTA KONTAN satu PDF untuk cakupan
   * saringan halaman BKU (modal yang sama dengan Cetak
   * Kwitansi). Hanya grup belanja BARANG yang ikut —
   * syarat yang sama dengan Dokumen Pembelian Barang
   * per grup; grup non-barang dilewati diam-diam.
   * Kertas A5 portrait seperti nota satuan.
   */
  public function cetakNotaMassal(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftar = $this->daftarNotaMassal($request, $sekolahId);

    if (!$daftar) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada Nota pada saringan ini — Nota hanya untuk grup belanja barang.');
    }

    return Pdf::loadView('content.kelola-bos.dokumen-barang-pdf', [
      'daftarD' => $daftar,
      'jenis' => 'nota-massal',
    ])->setPaper('a5', 'portrait')
      ->stream('nota-massal.pdf');
  }

  /** Daftar kwitansi massal dari saringan halaman BKU. */
  private function daftarKwitansiMassal(Request $request, int $sekolahId): array
  {
    $grup = $this->kumpulkanGrupMassal($request, $sekolahId);
    $daftarKwitansi = [];
    foreach ($grup as $kunci => $rows) {
      $tahunGrup = (int) (collect($rows)->map(fn($r) => $r->tanggal_transaksi?->format('Y'))->filter()->min()
        ?? now()->format('Y'));
      $nomor = $this->nomorUrutKwitansi($sekolahId, (string) $kunci, $tahunGrup);
      $daftarKwitansi = array_merge($daftarKwitansi, $this->daftarKwitansiGrup($sekolahId, (string) $kunci, $rows, $nomor));
    }

    return $daftarKwitansi;
  }

  /** Daftar Tanda Terima massal (grup non-barang berpenerima orang saja). */
  private function daftarTandaTerimaMassal(Request $request, int $sekolahId): array
  {
    $grup = $this->kumpulkanGrupMassal($request, $sekolahId);
    $daftarMeta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', array_keys($grup))
      ->get()
      ->keyBy('grup_kunci');

    $daftar = [];
    foreach ($grup as $kunci => $rows) {
      if ($this->kategoriGrup($rows, $daftarMeta->get($kunci))['efektif'] !== 'non_barang') {
        continue;
      }
      $data = $this->dataTandaTerima($sekolahId, (string) $kunci, $rows);
      if (empty($data['baris'])) {
        continue;
      }
      $daftar[] = $data;
    }

    return $daftar;
  }

  /** Daftar Nota massal (grup belanja barang saja). */
  private function daftarNotaMassal(Request $request, int $sekolahId): array
  {
    $grup = $this->kumpulkanGrupMassal($request, $sekolahId);
    $daftarMeta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', array_keys($grup))
      ->get()
      ->keyBy('grup_kunci');

    $daftar = [];
    foreach ($grup as $kunci => $rows) {
      if ($this->kategoriGrup($rows, $daftarMeta->get($kunci))['efektif'] === 'non_barang') {
        continue;
      }
      $daftar[] = $this->dataDokumenBarang($sekolahId, (string) $kunci, $rows, null, null);
    }

    return $daftar;
  }

  // ── Unduh Word (.docx) ──────────────────────────────
  //
  // Pendamping versi PDF untuk kwitansi, tanda terima,
  // dan nota — data dari susunan yang sama, berkas
  // dibangun SpjDocxExporter (PhpWord) agar bisa
  // diedit lagi di Microsoft Word.

  /** Unduh Word kwitansi satu grup. */
  public function kwitansiDocx(Request $request, int $id)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }

    $baris = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->first();
    if (!$baris) {
      abort(404);
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);
    $tahun = (int) ($baris->tanggal_transaksi?->format('Y') ?? now()->format('Y'));
    $nomor = $this->nomorUrutKwitansi($sekolahId, $kunci, $tahun);
    $daftar = $this->daftarKwitansiGrup($sekolahId, $kunci, $grup, $nomor);

    $sekolah = $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId);
    $rel = (new SpjDocxExporter($sekolah))
      ->kwitansi($daftar, 'kwitansi-' . ($daftar[0]['no_bukti'] ?? $id) . '.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /** Unduh Word kwitansi massal sesuai saringan BKU. */
  public function kwitansiMassalDocx(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftar = $this->daftarKwitansiMassal($request, $sekolahId);
    if (!$daftar) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada transaksi belanja pada saringan ini.');
    }

    $sekolah = $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId);
    $rel = (new SpjDocxExporter($sekolah))->kwitansi($daftar, 'kwitansi-massal.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /** Unduh Word Tanda Terima satu grup non-barang. */
  public function tandaTerimaDocx(Request $request, int $id)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }

    $baris = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->first();
    if (!$baris) {
      abort(404);
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);
    $meta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if ($this->kategoriGrup($grup, $meta)['efektif'] !== 'non_barang') {
      abort(404);
    }

    $data = $this->dataTandaTerima($sekolahId, $kunci, $grup);
    if (empty($data['baris'])) {
      abort(404);
    }

    $sekolah = $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId);
    $rel = (new SpjDocxExporter($sekolah))
      ->tandaTerima([$data], 'tanda-terima-' . ($data['no_bukti'] ?? $id) . '.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /** Unduh Word Tanda Terima massal sesuai saringan BKU. */
  public function tandaTerimaMassalDocx(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftar = $this->daftarTandaTerimaMassal($request, $sekolahId);
    if (!$daftar) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada Tanda Terima pada saringan ini — Tanda Terima hanya untuk grup non-barang (pembayaran ke orang) yang sudah punya penerima.');
    }

    $sekolah = $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId);
    $rel = (new SpjDocxExporter($sekolah))->tandaTerima($daftar, 'tanda-terima-massal.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /** Unduh Word Nota Kontan satu grup belanja barang. */
  public function notaDocx(Request $request, int $id)
  {
    $k = $this->konteksDokumenBarang($request, $id);
    if (!$k) {
      abort(404);
    }

    $tersimpan = $this->petaNomorDokumenBarang($k['sekolahId'], $k['kunci']);
    $data = $this->dataDokumenBarang(
      $k['sekolahId'],
      $k['kunci'],
      $k['grup'],
      $tersimpan['pesanan'] ?? null,
      $tersimpan['bast'] ?? null
    );

    $sekolah = Sekolah::with('detailTerbaru')->find($k['sekolahId']);
    $rel = (new SpjDocxExporter($sekolah))
      ->nota([$data], 'nota-' . ($data['no_bukti'] ?? $id) . '.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /** Unduh Word Nota Kontan massal sesuai saringan BKU. */
  public function notaMassalDocx(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $daftar = $this->daftarNotaMassal($request, $sekolahId);
    if (!$daftar) {
      return redirect()->route('kelola-bos.bku', $request->query())
        ->with('error', 'Tidak ada Nota pada saringan ini — Nota hanya untuk grup belanja barang.');
    }

    $sekolah = $konteks['sekolah'] ?? Sekolah::with('detailTerbaru')->find($sekolahId);
    $rel = (new SpjDocxExporter($sekolah))->nota($daftar, 'nota-massal.docx');

    return response()->download(storage_path('app/public/' . $rel))->deleteFileAfterSend(true);
  }

  /**
   * Unduh Excel (.xlsx) daftar BKU sesuai saringan
   * halaman (tahun / bulan / sumber dana / cari) dan
   * urutan tabel — SEMUA baris yang cocok, bukan hanya
   * halaman yang tampil. Susunannya meniru daftar
   * tampil tabel BKU: grup SPJ (per nota / grup manual)
   * menjadi SATU baris berisi judul grupnya saja tanpa
   * rincian anggota (permintaan pemilik 2026-12-06).
   * Kolom: No | Tanggal | Kode Kegiatan | Kode
   * Rekening | No. Bukti | Uraian | Nominal | Pajak |
   * Penerima.
   */
  public function eksporBkuExcel(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      abort(404);
    }
    if (function_exists('set_time_limit')) {
      @set_time_limit(300);
    }

    $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
    $daftarTahun = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->selectRaw(($driver === 'mysql'
        ? 'YEAR(tanggal_transaksi)'
        : "CAST(strftime('%Y', tanggal_transaksi) AS INTEGER)") . ' as tahun')
      ->distinct()
      ->orderByDesc('tahun')
      ->pluck('tahun')
      ->map(fn($t) => (int) $t)
      ->all();
    $tahunEfektif = $this->tahunEfektif($request, $daftarTahun);
    $tahunAnggaran = $tahunEfektif ?? (int) now()->format('Y');
    $kelompok = $this->kelompokVersi($sekolahId);
    $sumberTerpilih = $request->has('sumber_dana')
      ? ($request->integer('sumber_dana') > 0 ? $request->integer('sumber_dana') : null)
      : $this->sumberBawaan($kelompok, $tahunAnggaran);

    $dasar = fn() => BosKasUmum::query()
      ->from('bos_kas_umum')
      ->leftJoin('bos_ref_bku', function ($j) {
        $j->on('bos_ref_bku.id_ref_bku', '=', 'bos_kas_umum.id_ref_bku');
      })
      ->leftJoin('bos_kas_nota', function ($j) {
        $j->on('bos_kas_nota.id_arkas', '=', 'bos_kas_umum.id_kas_nota')
          ->on('bos_kas_nota.sekolah_id', '=', 'bos_kas_umum.sekolah_id');
      })
      ->where('bos_kas_umum.sekolah_id', $sekolahId)
      ->where('bos_kas_umum.soft_delete', false);

    $saring = function ($q) use ($request, $tahunEfektif, $sekolahId, $sumberTerpilih) {
      $q->when($tahunEfektif !== null, fn($x) => $x->whereYear('bos_kas_umum.tanggal_transaksi', $tahunEfektif))
        ->when(true, function ($x) use ($request) {
          [$tahapSaring, $bulanSaring] = $this->tahapBulanSaringan($request);
          $this->saringTahapBulan($x, $tahapSaring, $bulanSaring);
        })
        ->whereIn('bos_kas_umum.id_ref_bku', self::JENIS_BELANJA)
        ->when($sumberTerpilih !== null, function ($x) use ($sekolahId, $sumberTerpilih) {
          $x->whereIn('bos_kas_umum.id_anggaran_arkas', function ($sub) use ($sekolahId, $sumberTerpilih) {
            $sub->select('id_arkas')->from('bos_anggaran')
              ->where('sekolah_id', $sekolahId)
              ->where('soft_delete', false)
              ->where('id_ref_sumber_dana', $sumberTerpilih);
          });
        })
        ->when($request->filled('cari'), function ($x) use ($request) {
          $cari = '%' . $request->input('cari') . '%';
          $x->where(function ($y) use ($cari) {
            $y->where('bos_kas_umum.uraian', 'like', $cari)
              ->orWhere('bos_kas_umum.no_bukti', 'like', $cari)
              ->orWhere('bos_kas_nota.nama_toko', 'like', $cari);
          });
        });
      return $q;
    };

    $kolomUrut = [
      'tanggal' => 'bos_kas_umum.tanggal_transaksi',
      'bukti' => 'bos_kas_umum.no_bukti',
      'uraian' => 'bos_kas_umum.uraian',
      'rekening' => 'bos_kas_umum.kode_rekening',
      'nominal' => 'bos_kas_umum.saldo',
    ];
    $urut = $kolomUrut[$request->input('urut')] ?? null;
    $arah = $this->arah($request);
    if (!$request->has('urut') && !$request->has('dir')) {
      $arah = 'asc';
    }
    $tahunTransaksi = $driver === 'mysql'
      ? 'YEAR(bos_kas_umum.tanggal_transaksi)'
      : "CAST(strftime('%Y', bos_kas_umum.tanggal_transaksi) AS INTEGER)";

    $baris = $saring($dasar())
      ->select([
        'bos_kas_umum.*',
        'bos_ref_bku.nama_bku',
        'bos_ref_bku.kode_bku',
        'bos_kas_nota.nama_toko',
        'bos_kas_nota.is_beli_di_siplah',
      ])
      ->selectRaw("(SELECT nama_rekening FROM bos_ref_rekening r
        WHERE r.kode_rekening = bos_kas_umum.kode_rekening
        ORDER BY (r.tahun = {$tahunTransaksi}) DESC
        LIMIT 1) as nama_rekening")
      ->orderBy($urut ?? 'bos_kas_umum.tanggal_transaksi', $arah)
      ->orderBy('bos_kas_umum.id', $urut ? 'desc' : $arah)
      ->get();

    // Susunan tampil yang sama dengan bku(): kunci grup
    // per baris, nama penerima per grup, judul grup,
    // lalu daftar tampil (grup diringkas satu item).
    $kunciPerBaris = [];
    $petaManual = $this->petaGrupManual($sekolahId, $baris->pluck('id')->all());
    foreach ($baris as $b) {
      $kunciPerBaris[$b->id] = $this->kunciGrupKwitansi($b, $petaManual);
    }

    $namaPerGrup = [];
    if ($kunciPerBaris) {
      $daftarNama = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->orderBy('urutan')
        ->orderBy('id')
        ->get(['grup_kunci', 'nama']);
      foreach ($daftarNama as $p) {
        $namaPerGrup[$p->grup_kunci][] = $p->nama;
      }
    }
    $namaGrupPerKunci = $kunciPerBaris
      ? BosSpjGrup::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_unique(array_values($kunciPerBaris)))
        ->get()
        ->keyBy('grup_kunci')
      : collect();

    $barisTampil = [];
    $grupDiSet = [];
    $kunciTampil = [];
    foreach ($baris as $b) {
      $kunciB = $kunciPerBaris[$b->id] ?? null;
      if ($kunciB === null || isset($kunciTampil[$kunciB])) {
        if ($kunciB === null) {
          $barisTampil[] = ['tipe' => 'baris', 'b' => $b, 'gm' => null, 'grup' => null];
        }
        continue;
      }
      $kunciTampil[$kunciB] = true;
      if (!array_key_exists($kunciB, $grupDiSet)) {
        $anggotaGrup = $this->barisGrupKwitansi($sekolahId, $b, $kunciB);
        $grupDiSet[$kunciB] = (count($anggotaGrup) > 1 || str_starts_with($kunciB, 'manual:'))
          ? $anggotaGrup
          : null;
      }
      $anggota = $grupDiSet[$kunciB];
      if ($anggota === null) {
        $barisTampil[] = ['tipe' => 'baris', 'b' => $b, 'gm' => null, 'grup' => null];
        continue;
      }
      $gm = null;
      if (str_starts_with($kunciB, 'manual:')) {
        $gid = (int) substr($kunciB, 7);
        $record = BosSpjGrupManual::where('sekolah_id', $sekolahId)->find($gid);
        $gm = ['id' => $gid, 'nama' => $record?->nama];
      }
      $barisTampil[] = [
        'tipe' => 'grup',
        'b' => $b,
        'gm' => $gm,
        'grup' => [
          'kunci' => $kunciB,
          'anggota' => $anggota,
          'total' => array_sum(array_map(fn($r) => (float) $r->saldo, $anggota)),
        ],
      ];
    }

    // Pajak per kunci grup, pola yang sama dengan bku():
    // pajak nota yang dipecah grup manual dibagi
    // sebanding belanja tiap grup dari nota itu.
    $notaIdsPajak = [];
    foreach ($baris as $b) {
      if (!empty($b->id_kas_nota)) {
        $notaIdsPajak[] = $b->id_kas_nota;
      }
    }
    foreach ($barisTampil as $item) {
      foreach ($item['grup']['anggota'] ?? [] as $r) {
        if (!empty($r->id_kas_nota)) {
          $notaIdsPajak[] = $r->id_kas_nota;
        }
      }
    }
    $pajakPerKunci = $this->pajakPerGrupDariNota($sekolahId, $notaIdsPajak);
    $teksPajak = function (?string $kunci, $anggota) use ($pajakPerKunci) {
      if ($kunci && !empty($pajakPerKunci[$kunci])) {
        return collect($pajakPerKunci[$kunci])
          ->map(fn($jml, $label) => $label . ' ' . number_format($jml, 0, ',', '.'))
          ->implode('; ');
      }
      $label = collect($anggota)->map(fn($r) => $r->labelPajak())->filter()->unique()->values();
      return $label->count() === 1 ? $label->first() : '-';
    };

    $idsKegiatan = $baris->pluck('id')->all();
    foreach ($barisTampil as $itemTampil) {
      if (($itemTampil['tipe'] ?? '') === 'grup') {
        foreach ($itemTampil['grup']['anggota'] ?? [] as $anggotaTampil) {
          $idsKegiatan[] = $anggotaTampil->id;
        }
      }
    }
    $kegiatanPerBaris = $this->petaKegiatanPerBaris($sekolahId, array_values(array_unique($idsKegiatan)));
    $petaAlias = $this->petaAlias($sekolahId, $baris->pluck('uraian'));
    $petaNamaBaris = $this->petaNamaBaris($sekolahId, $baris->pluck('id'));

    $barisExcel = [];
    $no = 0;
    foreach ($barisTampil as $item) {
      $b = $item['b'];
      $no++;
      if (($item['tipe'] ?? '') === 'grup') {
        $anggota = $item['grup']['anggota'];
        $pertama = $anggota[0];
        $terakhirB = $anggota[count($anggota) - 1];
        $tanggal = $pertama->tanggal_transaksi?->format('d-m-Y') ?? '';
        if ($terakhirB->tanggal_transaksi?->format('Y-m-d') !== $pertama->tanggal_transaksi?->format('Y-m-d')) {
          $tanggal .= ' s.d. ' . ($terakhirB->tanggal_transaksi?->format('d-m-Y') ?? '');
        }
        $buktiUnik = collect($anggota)->pluck('no_bukti')->filter()->unique()->values();
        $noBukti = $buktiUnik->count() === 1
          ? (string) $buktiUnik->first()
          : ($buktiUnik->count() > 1 ? $buktiUnik->count() . ' nota/bukti' : '-');
        $kegGrup = collect($anggota)
          ->map(fn($r) => $kegiatanPerBaris[$r->id] ?? null)
          ->filter()
          ->unique('kode')
          ->values();
        $kodeKegiatan = $kegGrup->count() === 1
          ? (string) ($kegGrup->first()['kode'] ?? '')
          : ($kegGrup->count() > 1 ? 'Keg. Beragam' : '');
        $rekUnik = collect($anggota)->pluck('kode_rekening')->filter()->unique()->values();
        $kodeRekening = $rekUnik->count() === 1
          ? (string) $rekUnik->first()
          : ($rekUnik->count() > 1 ? 'Beragam' : '-');
        // Uraian grup = judul grupnya saja (nama grup
        // manual, atau nama tampilan grup, atau alias,
        // atau uraian baris pertama) — tanpa rincian.
        $uraian = $item['gm']['nama']
          ?? $namaGrupPerKunci->get($item['grup']['kunci'])?->nama
          ?? ($petaAlias[$pertama->uraian] ?? null)
          ?? $pertama->uraian;
        $namaPenerima = $namaPerGrup[$item['grup']['kunci']] ?? [];
        $penerima = $namaPenerima
          ? implode(', ', $namaPenerima)
          : ($pertama->nama_toko ?? '-');
        $barisExcel[] = [
          $no,
          $tanggal,
          $kodeKegiatan,
          $kodeRekening,
          $noBukti,
          $uraian,
          (float) $item['grup']['total'],
          $teksPajak($item['grup']['kunci'], $anggota),
          $penerima,
        ];
        continue;
      }

      $kunciB = $kunciPerBaris[$b->id] ?? null;
      $namaPenerima = $kunciB ? ($namaPerGrup[$kunciB] ?? []) : [];
      $barisExcel[] = [
        $no,
        $b->tanggal_transaksi?->format('d-m-Y') ?? '',
        (string) ($kegiatanPerBaris[$b->id]['kode'] ?? ''),
        (string) ($b->kode_rekening ?: '-'),
        (string) ($b->no_bukti ?? '-'),
        $petaNamaBaris[$b->id]
          ?? ($kunciB ? $namaGrupPerKunci->get($kunciB)?->nama : null)
          ?? ($petaAlias[$b->uraian] ?? null)
          ?? $b->uraian,
        (float) $b->saldo,
        $teksPajak($kunciB, [$b]),
        $namaPenerima ? implode(', ', $namaPenerima) : ($b->nama_toko ?? '-'),
      ];
    }

    $sufiks = $request->filled('tahap')
      ? '-tahap-' . (int) $request->input('tahap')
      : ($request->filled('bulan')
        ? '-bulan-' . str_pad((string) $request->integer('bulan'), 2, '0', STR_PAD_LEFT)
        : '');

    return Excel::download(new BkuExport(
      'BKU',
      ['No', 'Tanggal', 'Kode Kegiatan', 'Kode Rekening', 'No. Bukti', 'Uraian', 'Nominal', 'Pajak', 'Penerima'],
      $barisExcel
    ), 'bku-' . $tahunAnggaran . $sufiks . '.xlsx');
  }

  // ── SPJ Penerima (Fase 2) ─────────────────────────────
  //
  // Daftar penerima per grup transaksi BKU (grup yang
  // sama dengan kwitansi: per nota / nomor bukti).
  // Penerima diambil dari PTK, dari induk penerima
  // non-PTK (tabel_penerima), atau diketik manual —
  // semuanya disimpan sebagai SNAPSHOT di
  // bos_spj_penerima agar dokumen SPJ tidak berubah
  // saat data induk berubah. Semua method di sini JSON
  // untuk modal editor di halaman BKU; konteks sekolah
  // SELALU diambil dari baris BKU pada URL (pola yang
  // sama dengan cetakKwitansi), tidak dari parameter
  // bebas, agar operator sekolah lain tidak bisa
  // mengintip / mengubah data sekolah ini.

  /**
   * Status tampil satu grup SPJ. Bila grup punya penerima,
   * status DITURUNKAN dari penanda selesai tiap penerima:
   * semua selesai -> 'selesai', sebagian -> 'sebagian',
   * belum ada -> 'belum'. Bila grup tanpa penerima, status
   * mengikuti meta grup (bos_spj_grup.status).
   *
   * @return array{status_tampil: string, jumlah_penerima: int, jumlah_selesai: int}
   */
  private function statusTampilGrup(int $sekolahId, string $kunci): array
  {
    $jumlah = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->count();
    if ($jumlah > 0) {
      $selesai = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunci)
        ->where('selesai', true)
        ->count();
      return [
        'status_tampil' => $selesai >= $jumlah ? 'selesai' : ($selesai > 0 ? 'sebagian' : 'belum'),
        'jumlah_penerima' => $jumlah,
        'jumlah_selesai' => $selesai,
      ];
    }
    $meta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    return [
      'status_tampil' => ($meta?->status ?? 'belum') === 'selesai' ? 'selesai' : 'belum',
      'jumlah_penerima' => 0,
      'jumlah_selesai' => 0,
    ];
  }

  /**
   * Konteks grup penerima dari satu baris BKU: sekolah
   * aktif, baris, kunci grup, dan baris-baris grupnya.
   * Null bila baris tidak ada di sekolah aktif.
   */
  private function konteksGrupPenerima(Request $request, int $id, bool $wajibBelanja = true): ?array
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return null;
    }

    $q = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false);
    if ($wajibBelanja) {
      $q->whereIn('id_ref_bku', self::JENIS_BELANJA);
    }
    $baris = $q->first();
    if (!$baris) {
      return null;
    }

    $kunci = $this->kunciGrupEfektif($sekolahId, $baris);
    $grup = $this->barisGrupKwitansi($sekolahId, $baris, $kunci);

    return ['sekolahId' => $sekolahId, 'baris' => $baris, 'kunci' => $kunci, 'grup' => $grup];
  }

  /** Sekolah aktif dari konteks baris BKU (untuk method master & ubah/hapus snapshot). */
  private function sekolahDariBaris(Request $request, int $id): ?int
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return null;
    }

    $ada = BosKasUmum::where('id', $id)
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->exists();

    return $ada ? $sekolahId : null;
  }

  /** Bentuk array snapshot penerima untuk respons JSON editor. */
  private function snapshotKeArray(BosSpjPenerima $p): array
  {
    return [
      'id' => $p->id,
      'ptk_id' => $p->ptk_id,
      'penerima_id' => $p->penerima_id,
      'jenis' => $p->jenis ?? 'orang',
      'nama' => $p->nama,
      'nip' => $p->nip,
      'pangkat_gol' => $p->pangkat_gol,
      'nik' => $p->nik,
      'npwp' => $p->npwp,
      'no_rekening' => $p->no_rekening,
      'nama_bank' => $p->nama_bank,
      'volume' => (float) $p->volume,
      'satuan' => (float) $p->satuan,
      'jumlah' => $p->jumlah,
      'ppn' => $p->ppn,
      'pph' => $p->pph,
      'pph_jenis' => $p->pph_jenis ?? null,
      'sspd' => $p->sspd,
      'biaya_admin' => $p->biaya_admin,
      'diterima' => $p->diterima,
      'urutan' => (int) $p->urutan,
      'selesai' => (bool) $p->selesai,
    ];
  }

  /** Urutan berikutnya untuk snapshot baru di satu grup. */
  private function urutanBerikutnya(int $sekolahId, string $kunci): int
  {
    return (int) BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->max('urutan') + 1;
  }

  /** Aturan validasi snapshot penerima (manual & ubah). */
  private function aturanSnapshot(): array
  {
    return [
      'nama' => 'required|string|max:255',
      'nip' => 'nullable|string|max:18',
      'pangkat_gol' => 'nullable|string|max:100',
      'nik' => 'nullable|digits:16',
      'npwp' => 'nullable|string|max:30',
      'no_rekening' => 'nullable|string|max:30',
      'nama_bank' => 'nullable|string|max:100',
      'volume' => 'required|numeric|min:0',
      'satuan' => 'required|numeric|min:0',
      'ppn_rp' => 'nullable|numeric|min:0',
      'pph_rp' => 'nullable|numeric|min:0',
      'pph_jenis' => 'nullable|in:21,22,23,4',
      'sspd_rp' => 'nullable|numeric|min:0',
      'admin_rp' => 'nullable|numeric|min:0',
      'jenis' => 'nullable|in:orang,toko',
      'ptk_id' => 'nullable|integer',
      'penerima_id' => 'nullable|integer',
    ];
  }

  /**
   * Verifikasi tautan sumber snapshot terhadap sekolah
   * baris BKU: ptk_id harus PTK sekolah itu, penerima_id
   * harus induk penerima sekolah itu; selain itu null.
   * Jenis 'toko' tidak pernah tertaut.
   *
   * @return array{0: ?int, 1: ?int} [ptk_id, penerima_id]
   */
  private function tautanSumberPenerima(int $sekolahId, array $validated): array
  {
    if (($validated['jenis'] ?? 'orang') === 'toko') {
      return [null, null];
    }
    $ptkId = !empty($validated['ptk_id'])
      && Ptk::where('id', $validated['ptk_id'])->where('sekolah_id', $sekolahId)->exists()
      ? (int) $validated['ptk_id'] : null;
    $penerimaId = !empty($validated['penerima_id'])
      && Penerima::where('id', $validated['penerima_id'])->where('sekolah_id', $sekolahId)->exists()
      ? (int) $validated['penerima_id'] : null;
    return [$ptkId, $penerimaId];
  }

  /** Aturan validasi induk penerima non-PTK. */
  private function aturanMaster(): array
  {
    return [
      'nama' => 'required|string|max:255',
      'jenis' => 'nullable|in:orang,toko',
      'nik' => 'nullable|digits:16',
      'nip' => 'nullable|string|max:18',
      'pangkat_gol' => 'nullable|string|max:100',
      'pemilik' => 'nullable|string|max:255',
      'npwp' => 'nullable|string|max:30',
      'no_hp' => 'nullable|string|max:30',
      'alamat' => 'nullable|string|max:1000',
      'no_rekening' => 'nullable|string|max:30',
      'nama_bank' => 'nullable|string|max:100',
    ];
  }

  /** Data awal editor penerima untuk satu grup transaksi BKU. */
  // ── SPJ BOS: Laporan Singkat per tahap ──────────────
  //
  // Menu SPJ BOS menyusun dokumen Laporan Singkat
  // Pertanggungjawaban Dana BOS per tahap (I = Januari–
  // Juni, II = Juli–Desember) dari cermin BKU, mengikuti
  // berkas "SPJ Singkat" yang dipakai sekolah: Sampul,
  // Surat Pengantar, Surat Pernyataan Tanggung Jawab,
  // SP3B, dan Realisasi (Fase 1). Angka dihitung dari
  // baris bos_kas_umum milik anggaran (tahun + sumber
  // dana) terpilih; saldo kas memakai jangkar saldo awal
  // yang sama dengan kartu dana BKU supaya konsisten.

  /** Kelompok belanja dari kode rekening ARKAS. */
  private function kelompokRekeningSpj(string $kode): string
  {
    if (str_starts_with($kode, '5.1.01')) {
      return 'pegawai';
    }
    if (str_starts_with($kode, '5.2')) {
      return 'modal';
    }

    return 'barang_jasa';
  }

  /**
   * Saldo kas (tunai & bank) pada suatu batas waktu
   * (eksklusif) untuk satu sumber dana: jangkar Saldo
   * Awal terakhir per anggaran + seluruh transaksi
   * sesudahnya, dipetakan dengan DANA_TUNAI/DANA_BANK
   * yang sama seperti kartu dana BKU.
   *
   * @return array{tunai: float, bank: float}
   */
  private function saldoKasSpj(int $sekolahId, array $anggaranIds, string $batas): array
  {
    if ($anggaranIds === []) {
      return ['tunai' => 0.0, 'bank' => 0.0];
    }
    $tempat = implode(',', array_fill(0, count($anggaranIds), '?'));
    $sql = <<<SQL
      SELECT k.id_ref_bku, COUNT(*) AS jml, SUM(k.saldo) AS total
      FROM bos_kas_umum k
      WHERE k.sekolah_id = ?
        AND k.soft_delete = 0
        AND k.id_anggaran_arkas IN ({$tempat})
        AND k.tanggal_transaksi < ?
        AND k.tanggal_transaksi >= COALESCE((
          SELECT MAX(s.tanggal_transaksi)
          FROM bos_kas_umum s
          WHERE s.sekolah_id = k.sekolah_id
            AND s.soft_delete = 0
            AND s.id_ref_bku IN (8, 9)
            AND s.id_anggaran_arkas = k.id_anggaran_arkas
            AND s.tanggal_transaksi < ?
        ), '1900-01-01 00:00:00')
      GROUP BY k.id_ref_bku
      SQL;
    $perJenis = [];
    $params = array_merge([$sekolahId], $anggaranIds, [$batas, $batas]);
    foreach (\Illuminate\Support\Facades\DB::select($sql, $params) as $b) {
      $perJenis[(int) $b->id_ref_bku] = ['jml' => (int) $b->jml, 'total' => (float) $b->total];
    }
    $ringkas = $this->ringkasDana($perJenis, 0.0);

    return ['tunai' => $ringkas['tunai'], 'bank' => $ringkas['bank']];
  }

  /**
   * Agregat pendapatan & belanja satu rentang tahap
   * [dari, sampai): penerimaan BOS, bunga & pajak bunga,
   * pemindahbukuan (pengembalian dana), dan belanja per
   * kelompok rekening beserta rinciannya per rekening.
   */
  private function agregatTahapSpj(int $sekolahId, array $anggaranIds, int $tahun, string $dari, string $sampai): array
  {
    $dasar = fn() => BosKasUmum::query()
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_anggaran_arkas', $anggaranIds)
      ->where('tanggal_transaksi', '>=', $dari)
      ->where('tanggal_transaksi', '<', $sampai);
    $sumJenis = fn(array $jenis) => (float) $dasar()->whereIn('id_ref_bku', $jenis)->sum('saldo');

    $belanja = ['pegawai' => 0.0, 'barang_jasa' => 0.0, 'modal' => 0.0];
    $rincian = ['pegawai' => [], 'barang_jasa' => [], 'modal' => []];
    $perRekening = $dasar()
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->selectRaw('kode_rekening, SUM(saldo) AS total')
      ->groupBy('kode_rekening')
      ->orderBy('kode_rekening')
      ->get();
    if ($perRekening->isNotEmpty()) {
      // Nama rekening: utamakan varian tahun transaksi,
      // cadangan varian tahun lain — varian ref per
      // tahun tidak selalu lengkap (pola yang sama
      // dengan halaman BKU).
      $namaPerKode = [];
      // bos_ref_rekening adalah cermin GLOBAL (tanpa
      // sekolah_id) — sama seperti pemakaian lain di
      // controller ini.
      $varian = BosRefRekening::query()
        ->whereIn('kode_rekening', $perRekening->pluck('kode_rekening')->all())
        ->orderByRaw('CASE WHEN tahun = ? THEN 0 ELSE 1 END', [$tahun])
        ->orderByDesc('tahun')
        ->get(['kode_rekening', 'nama_rekening']);
      foreach ($varian as $v) {
        $namaPerKode[$v->kode_rekening] ??= $v->nama_rekening;
      }
      foreach ($perRekening as $r) {
        $kelompok = $this->kelompokRekeningSpj((string) $r->kode_rekening);
        $belanja[$kelompok] += (float) $r->total;
        $rincian[$kelompok][] = [
          'kode' => (string) $r->kode_rekening,
          'nama' => $namaPerKode[$r->kode_rekening] ?? (string) $r->kode_rekening,
          'jumlah' => (float) $r->total,
        ];
      }
    }

    return [
      'pendapatan_bos' => $sumJenis([2]),
      'bunga_bank' => $sumJenis([6]),
      'pajak_bunga' => $sumJenis([7]),
      'pemindahbukuan' => $sumJenis([14]),
      'belanja' => $belanja,
      'belanja_total' => array_sum($belanja),
      'rincian' => $rincian,
    ];
  }

  /**
   * Daftar barang inventaris (KIB) dari belanja modal
   * satu tahap: rekening 5.2.02.. menjadi KIB B
   * (peralatan dan mesin), 5.2.05.. menjadi KIB E (aset
   * tetap lainnya/buku), modal lain dilaporkan terpisah
   * sebagai 'lain'. Kode barang berurutan BOS.<thn>.NN
   * melintasi KIB B lalu KIB E, seperti berkas contoh.
   * Merk/bahan/nomor register tidak ada di data ARKAS —
   * kolomnya dikosongkan di cetakan.
   */
  private function kibSpj(int $sekolahId, array $anggaranIds, string $dari, string $sampai, int $tahun): array
  {
    $baris = BosKasUmum::query()
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_anggaran_arkas', $anggaranIds)
      ->where('tanggal_transaksi', '>=', $dari)
      ->where('tanggal_transaksi', '<', $sampai)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->where('kode_rekening', 'like', '5.2%')
      ->orderBy('tanggal_transaksi')
      ->orderBy('id')
      ->get();
    $namaBaris = $this->petaNamaBaris($sekolahId, $baris->pluck('id'));
    $alias = $this->petaAlias($sekolahId, $baris->pluck('uraian'));
    $namaRekening = [];
    if ($baris->isNotEmpty()) {
      $varian = BosRefRekening::query()
        ->whereIn('kode_rekening', $baris->pluck('kode_rekening')->unique()->all())
        ->orderByRaw('CASE WHEN tahun = ? THEN 0 ELSE 1 END', [$tahun])
        ->orderByDesc('tahun')
        ->get(['kode_rekening', 'nama_rekening']);
      foreach ($varian as $v) {
        $namaRekening[$v->kode_rekening] ??= $v->nama_rekening;
      }
    }
    $kelas = ['B' => [], 'E' => [], 'lain' => []];
    foreach ($baris as $b) {
      $kode = (string) $b->kode_rekening;
      $kelasKode = str_starts_with($kode, '5.2.02') ? 'B' : (str_starts_with($kode, '5.2.05') ? 'E' : 'lain');
      $volume = (float) ($b->volume ?? 0);
      $kelas[$kelasKode][] = [
        'nama' => $namaBaris[$b->id] ?? $alias[$b->uraian] ?? $b->uraian,
        'kode_rekening' => $kode,
        'nama_rekening' => $namaRekening[$kode] ?? $kode,
        'tahun' => (int) \Carbon\Carbon::parse($b->tanggal_transaksi)->format('Y'),
        'volume' => $volume,
        'harga_satuan' => $volume > 0 ? round((float) $b->saldo / $volume, 2) : 0.0,
        'total' => (float) $b->saldo,
        'kode_barang' => '',
      ];
    }
    $no = 0;
    $awalan = 'BOS.' . substr((string) $tahun, 2) . '.';
    foreach (['B', 'E'] as $kelasKode) {
      foreach ($kelas[$kelasKode] as $i => $item) {
        $kelas[$kelasKode][$i]['kode_barang'] = $awalan . str_pad((string) ++$no, 2, '0', STR_PAD_LEFT);
      }
    }
    $total = fn(array $items) => array_sum(array_column($items, 'total'));

    return [
      'b' => $kelas['B'],
      'e' => $kelas['E'],
      'lain' => $kelas['lain'],
      'total_b' => $total($kelas['B']),
      'total_e' => $total($kelas['E']),
      'total_lain' => $total($kelas['lain']),
    ];
  }

  /** Kolom pajak Rekap Pajak dalam keadaan kosong. */
  private function kolomPajakKosong(): array
  {
    return array_fill_keys(
      ['sspd', 'pph_21', 'pph_22', 'pph_23', 'pph_4', 'pph', 'ppn'],
      0.0
    );
  }

  /**
   * Pajak isian penerima per grup, dipetakan ke kolom
   * Rekap Pajak: ppn_rp ke PPN, sspd_rp ke SSPD, dan
   * pph_rp ke kolom jenisnya menurut pph_jenis
   * ('21', '22', '23', '4' untuk PPh 4(2)); penerima
   * lama tanpa jenis masuk kolom PPh apa adanya.
   */
  private function pajakPenerimaPerGrup(int $sekolahId, array $kunciList): array
  {
    if (!$kunciList) {
      return [];
    }
    $adaJenis = \Illuminate\Support\Facades\Schema::hasColumn(
      'bos_spj_penerima',
      'pph_jenis'
    );
    $kolom = ['grup_kunci', 'ppn_rp', 'pph_rp', 'sspd_rp'];
    if ($adaJenis) {
      $kolom[] = 'pph_jenis';
    }
    $petaJenis = [
      '21' => 'pph_21',
      '22' => 'pph_22',
      '23' => 'pph_23',
      '4' => 'pph_4',
    ];
    $hasil = [];
    $baris = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', $kunciList)
      ->get($kolom);
    foreach ($baris as $r) {
      $hasil[$r->grup_kunci] ??= $this->kolomPajakKosong();
      $hasil[$r->grup_kunci]['ppn'] += (float) ($r->ppn_rp ?? 0);
      $hasil[$r->grup_kunci]['sspd'] += (float) ($r->sspd_rp ?? 0);
      $kolomPph = $petaJenis[(string) ($r->pph_jenis ?? '')] ?? 'pph';
      $hasil[$r->grup_kunci][$kolomPph] += (float) ($r->pph_rp ?? 0);
    }

    return $hasil;
  }

  /**
   * Grup belanja beserta pajaknya untuk satu cakupan
   * (anggaran tertentu, atau semua anggaran bila
   * $anggaranIds null) dan rentang tanggal.
   *
   * Pajak grup berasal dari dua sumber yang tidak
   * boleh dihitung dua kali:
   * 1. Baris Pajak Belanja Terima BKU ARKAS yang
   *    notanya termasuk grup ini, dipecah menurut
   *    tanda jenisnya (SSPD, PPh 21/22/23/4(2), PPh
   *    tanpa tanda, PPN; prioritas SSPD, lalu PPN,
   *    lalu jenis PPh). Nota yang dipecah beberapa
   *    grup manual pajaknya dibagi sebanding belanja
   *    tiap grup dari nota itu (lihat bagiPajakNota).
   * 2. Pajak yang ditambahkan sendiri di formulir
   *    penerima MySchool (potongan tersimpan per
   *    penerima), yang belum tentu tercatat di BKU.
   *
   * Aturan anti-dobelnya: isian penerima pada dasarnya
   * adalah alokasi pajak yang sama, jadi yang
   * ditambahkan hanya KELEBIHAN isian penerima di
   * atas pajak BKU non-SIPLah, dihitung per keluarga
   * pajak (SSPD sendiri, PPN sendiri, seluruh PPh
   * satu keluarga) dan per kelompok grup yang
   * berbagi nota yang sama. Kelompok berbagi nota
   * penting untuk grup manual pecahan satu nota:
   * bila seluruh pajak nota terlanjur tersimpan di
   * satu grup pecahan, total kelompoknya tetap sama
   * dengan pajak BKU sehingga tidak ada tambahan,
   * dan tampilan per grup tetap mengikuti pembagian
   * BKU. Kelebihan yang ada dibagikan ke grup dan
   * kolom jenis tempat isian penerima melebihi BKU,
   * sebanding kelebihannya, totalnya persis sebesar
   * kelebihan itu. Grup yang seluruh notanya SIPLah
   * tidak pernah ditambah dari isian penerima,
   * karena pajaknya diselesaikan marketplace. Pada
   * grup campuran lama (SIPLah dan biasa dalam satu
   * grup), isian penerima dianggap menutup bagian
   * SIPLah dulu sebelum dibandingkan dengan pajak
   * BKU biasa, agar bagian SIPLah tidak terhitung
   * dua kali. Kelebihan dihitung dari komponen nota
   * yang utuh tanpa saring tanggal, lalu hanya
   * bagian grup dalam cakupan panggilan ini yang
   * ditambahkan: satu nota yang dipecah ke grup
   * manual dua tahap berbeda tidak dobel antar
   * tahap, dan pajak BKU tetap milik tahap tanggal
   * baris pajaknya.
   *
   * Tiap grup membawa 'pajak' (hasil akhir),
   * 'pajak_bku' (bagian BKU saja, untuk menghitung
   * kelebihan), nomor kode bukti BKU, tanggal
   * awal/akhir, pengeluaran, dan keterangan SIPLah.
   */
  private function grupPajakBelanja(int $sekolahId, ?array $anggaranIds, string $dari, string $sampai): array
  {
    $pajakKosong = $this->kolomPajakKosong();
    $dasar = fn() => BosKasUmum::query()
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->when($anggaranIds !== null, fn($q) => $q->whereIn('id_anggaran_arkas', $anggaranIds))
      ->where('tanggal_transaksi', '>=', $dari)
      ->where('tanggal_transaksi', '<', $sampai);
    $belanja = $dasar()
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->orderBy('tanggal_transaksi')
      ->orderBy('id')
      ->get();
    if ($belanja->isEmpty()) {
      return [];
    }
    $petaManual = $this->petaGrupManual($sekolahId, $belanja->pluck('id')->all());
    $grup = [];
    $notaKunci = [];
    // Nota per grup + baris tanpa nota, untuk tanda
    // SIPLah: grup ditandai SIPLah bila notanya beli di
    // SIPLah; grup campuran (sebagian nota SIPLah,
    // sebagian bukan / tanpa nota) ditandai
    // 'SIPLah (sebagian)' apa adanya.
    $grupNota = [];
    $grupTanpaNota = [];
    // Bobot belanja per nota per grup pada cakupan ini,
    // untuk membagi pajak nota yang dipecah grup manual.
    $bobotNotaGrup = [];
    foreach ($belanja as $b) {
      $kunci = $this->kunciGrupKwitansi($b, $petaManual);
      $grup[$kunci] ??= [
        'kunci' => $kunci,
        'uraian' => $b->uraian,
        'no_bukti_set' => [],
        'tanggal_awal' => null,
        'tanggal_akhir' => null,
        'pengeluaran' => 0.0,
        'pajak' => $pajakKosong,
        'pajak_bku' => $pajakKosong,
        'pajak_bku_non_siplah' => $pajakKosong,
        'keterangan_siplah' => '',
      ];
      $grup[$kunci]['pengeluaran'] += (float) $b->saldo;
      $noBukti = trim((string) ($b->no_bukti ?? ''));
      if ($noBukti !== '') {
        $grup[$kunci]['no_bukti_set'][$noBukti] = true;
      }
      $tanggalBaris = $b->tanggal_transaksi?->format('Y-m-d');
      if ($tanggalBaris) {
        if (!$grup[$kunci]['tanggal_awal'] || $tanggalBaris < $grup[$kunci]['tanggal_awal']) {
          $grup[$kunci]['tanggal_awal'] = $tanggalBaris;
        }
        if (!$grup[$kunci]['tanggal_akhir'] || $tanggalBaris > $grup[$kunci]['tanggal_akhir']) {
          $grup[$kunci]['tanggal_akhir'] = $tanggalBaris;
        }
      }
      if (!empty($b->id_kas_nota)) {
        $notaKunci[$b->id_kas_nota] = $kunci;
        $grupNota[$kunci][$b->id_kas_nota] = true;
        $bobotNotaGrup[$b->id_kas_nota][$kunci] =
          ($bobotNotaGrup[$b->id_kas_nota][$kunci] ?? 0.0) + max(0.0, (float) $b->saldo);
      } else {
        $grupTanpaNota[$kunci] = true;
      }
    }
    // Uraian tampil grup mengikuti rantai nama SPJ:
    // nama grup manual / nama tampilan grup / alias.
    $namaManual = BosSpjGrupManual::where('sekolah_id', $sekolahId)
      ->whereIn('id', collect(array_keys($grup))
        ->filter(fn($k) => str_starts_with($k, 'manual:'))
        ->map(fn($k) => (int) substr($k, 7))
        ->all())
      ->pluck('nama', 'id');
    $namaMeta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', array_keys($grup))
      ->whereNotNull('nama')
      ->pluck('nama', 'grup_kunci');
    $alias = $this->petaAlias($sekolahId, collect($grup)->pluck('uraian'));
    foreach ($grup as $kunci => $g) {
      $nama = null;
      if (str_starts_with($kunci, 'manual:')) {
        $nama = $namaManual[(int) substr($kunci, 7)] ?? null;
      }
      $grup[$kunci]['uraian'] = $nama ?? $namaMeta[$kunci] ?? $alias[$g['uraian']] ?? $g['uraian'];
    }
    $notaSiplah = [];
    if ($notaKunci) {
      $notaSiplah = BosKasNota::where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->whereIn('id_arkas', array_keys($notaKunci))
        ->where('is_beli_di_siplah', true)
        ->pluck('id_arkas')
        ->flip()
        ->all();
      $pajak = $dasar()
        ->where('id_ref_bku', self::JENIS_PAJAK)
        ->whereIn('id_kas_nota', array_keys($notaKunci))
        ->get();
      // Agregat dulu per nota per jenis, baru dibagi ke
      // grup-grup nota itu sebanding belanjanya, agar
      // pembulatan rupiahnya satu kali per jenis dan
      // totalnya persis sama dengan pajak notanya.
      $pajakPerNotaKolom = [];
      foreach ($pajak as $p) {
        $kolom = $p->is_sspd ? 'sspd'
          : ($p->is_ppn ? 'ppn'
          : ($p->is_pph_21 ? 'pph_21'
          : ($p->is_pph_22 ? 'pph_22'
          : ($p->is_pph_23 ? 'pph_23'
          : ($p->is_pph_4 ? 'pph_4' : 'pph')))));
        $pajakPerNotaKolom[$p->id_kas_nota][$kolom] =
          ($pajakPerNotaKolom[$p->id_kas_nota][$kolom] ?? 0.0) + (float) $p->saldo;
      }
      foreach ($pajakPerNotaKolom as $notaId => $perKolom) {
        $bobot = $bobotNotaGrup[$notaId] ?? [];
        if (!$bobot) {
          continue;
        }
        foreach ($perKolom as $kolom => $total) {
          foreach ($this->bagiPajakNota($total, $bobot) as $kunci => $bagian) {
            if (isset($grup[$kunci])) {
              $grup[$kunci]['pajak'][$kolom] += $bagian;
              $grup[$kunci]['pajak_bku'][$kolom] += $bagian;
              if (!isset($notaSiplah[$notaId])) {
                $grup[$kunci]['pajak_bku_non_siplah'][$kolom] += $bagian;
              }
            }
          }
        }
      }
      foreach ($grup as $kunci => $g) {
        $notaIds = array_keys($grupNota[$kunci] ?? []);
        $jmlSiplah = count(array_filter($notaIds, fn($id) => isset($notaSiplah[$id])));
        if ($jmlSiplah === 0) {
          continue;
        }
        $campuran = $jmlSiplah < count($notaIds) || !empty($grupTanpaNota[$kunci]);
        $grup[$kunci]['keterangan_siplah'] = $campuran ? 'SIPLah (sebagian)' : 'SIPLah';
      }
    }

    // Tambahkan kelebihan pajak isian penerima di
    // atas pajak BKU, per keluarga pajak dan per
    // kelompok grup yang berbagi nota (aturan
    // anti-dobel di keterangan method ini).
    // Kelebihan dihitung dari komponen nota yang
    // UTUH tanpa saring tanggal: nota yang dipecah
    // ke grup manual dua tahap berbeda, dan grup
    // campuran SIPLah lama, tidak dobel. Yang
    // ditambahkan ke tampilan cakupan ini hanya
    // bagian grup yang belanjanya ada di cakupan
    // ini; bagian grup tahap lain muncul pada
    // panggilan cakupan grup itu.
    $pajakPenerimaCakupan = $this->pajakPenerimaPerGrup($sekolahId, array_keys($grup));
    if ($pajakPenerimaCakupan) {
      $belanjaGlobal = BosKasUmum::query()
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->when($anggaranIds !== null, fn($q) => $q->whereIn('id_anggaran_arkas', $anggaranIds))
        ->whereIn('id_ref_bku', self::JENIS_BELANJA)
        ->get();
      $petaManualGlobal = $this->petaGrupManual(
        $sekolahId,
        $belanjaGlobal->pluck('id')->all()
      );
      $grupNotaGlobal = [];
      $grupTanpaNotaGlobal = [];
      $bobotNotaGrupGlobal = [];
      $pengeluaranGlobal = [];
      foreach ($belanjaGlobal as $b) {
        $kunci = $this->kunciGrupKwitansi($b, $petaManualGlobal);
        $pengeluaranGlobal[$kunci] =
          ($pengeluaranGlobal[$kunci] ?? 0.0) + (float) $b->saldo;
        if (!empty($b->id_kas_nota)) {
          $grupNotaGlobal[$kunci][$b->id_kas_nota] = true;
          $bobotNotaGrupGlobal[$b->id_kas_nota][$kunci] =
            ($bobotNotaGrupGlobal[$b->id_kas_nota][$kunci] ?? 0.0)
            + max(0.0, (float) $b->saldo);
        } else {
          $grupTanpaNotaGlobal[$kunci] = true;
          $grupNotaGlobal[$kunci] ??= [];
        }
      }
      $notaGlobal = array_keys($bobotNotaGrupGlobal);
      $notaSiplahGlobal = $notaGlobal
        ? BosKasNota::where('sekolah_id', $sekolahId)
          ->where('soft_delete', false)
          ->whereIn('id_arkas', $notaGlobal)
          ->where('is_beli_di_siplah', true)
          ->pluck('id_arkas')
          ->flip()
          ->all()
        : [];
      // Alokasi pajak BKU utuh per grup per kolom,
      // dipisah bagian nota SIPLah dan nota biasa,
      // menurut bobot belanja global tiap nota.
      $alokasiNonSiplah = [];
      $alokasiSiplah = [];
      foreach (array_keys($grupNotaGlobal) as $kunci) {
        $alokasiNonSiplah[$kunci] = $pajakKosong;
        $alokasiSiplah[$kunci] = $pajakKosong;
      }
      if ($notaGlobal) {
        $pajakGlobal = BosKasUmum::query()
          ->where('sekolah_id', $sekolahId)
          ->where('soft_delete', false)
          ->when($anggaranIds !== null, fn($q) => $q->whereIn('id_anggaran_arkas', $anggaranIds))
          ->where('id_ref_bku', self::JENIS_PAJAK)
          ->whereIn('id_kas_nota', $notaGlobal)
          ->get();
        $pajakPerNotaKolomGlobal = [];
        foreach ($pajakGlobal as $p) {
          $kolom = $p->is_sspd ? 'sspd'
            : ($p->is_ppn ? 'ppn'
            : ($p->is_pph_21 ? 'pph_21'
            : ($p->is_pph_22 ? 'pph_22'
            : ($p->is_pph_23 ? 'pph_23'
            : ($p->is_pph_4 ? 'pph_4' : 'pph')))));
          $pajakPerNotaKolomGlobal[$p->id_kas_nota][$kolom] =
            ($pajakPerNotaKolomGlobal[$p->id_kas_nota][$kolom] ?? 0.0)
            + (float) $p->saldo;
        }
        foreach ($pajakPerNotaKolomGlobal as $notaId => $perKolom) {
          $bobot = $bobotNotaGrupGlobal[$notaId] ?? [];
          if (!$bobot) {
            continue;
          }
          foreach ($perKolom as $kolom => $total) {
            foreach ($this->bagiPajakNota($total, $bobot) as $kunci => $bagian) {
              if (isset($notaSiplahGlobal[$notaId])) {
                $alokasiSiplah[$kunci][$kolom] += $bagian;
              } else {
                $alokasiNonSiplah[$kunci][$kolom] += $bagian;
              }
            }
          }
        }
      }
      $siplahPenuh = [];
      foreach ($grupNotaGlobal as $kunci => $notaSet) {
        $notaIds = array_keys($notaSet);
        $siplahPenuh[$kunci] = $notaIds !== []
          && empty($grupTanpaNotaGlobal[$kunci])
          && count(array_filter(
            $notaIds,
            fn($id) => isset($notaSiplahGlobal[$id])
          )) === count($notaIds);
      }
      $pajakPenerima = $this->pajakPenerimaPerGrup(
        $sekolahId,
        array_keys($grupNotaGlobal)
      );
      $notaKeGrup = [];
      foreach ($grupNotaGlobal as $kunci => $notaSet) {
        foreach (array_keys($notaSet) as $notaId) {
          $notaKeGrup[$notaId][] = $kunci;
        }
      }
      $keluarga = [
        ['sspd'],
        ['ppn'],
        ['pph_21', 'pph_22', 'pph_23', 'pph_4', 'pph'],
      ];
      $terkunjungi = [];
      foreach (array_keys($grupNotaGlobal) as $kunciAwal) {
        if (isset($terkunjungi[$kunciAwal])) {
          continue;
        }
        // Kelompok grup yang terhubung lewat nota
        // yang sama (pecahan satu nota, gabungan
        // beberapa nota, dan sambungannya), utuh
        // tanpa saring tanggal.
        $komponen = [];
        $tumpukan = [$kunciAwal];
        $terkunjungi[$kunciAwal] = true;
        while ($tumpukan) {
          $kunci = array_pop($tumpukan);
          $komponen[] = $kunci;
          foreach (array_keys($grupNotaGlobal[$kunci] ?? []) as $notaId) {
            foreach ($notaKeGrup[$notaId] ?? [] as $kunciLain) {
              if (!isset($terkunjungi[$kunciLain])) {
                $terkunjungi[$kunciLain] = true;
                $tumpukan[] = $kunciLain;
              }
            }
          }
        }
        foreach ($keluarga as $kolomKeluarga) {
          $totalBkuNonSiplah = 0.0;
          $totalAlokasiSiplah = 0.0;
          $totalPenerima = 0.0;
          foreach ($komponen as $kunci) {
            foreach ($kolomKeluarga as $kolom) {
              $totalBkuNonSiplah += $alokasiNonSiplah[$kunci][$kolom];
              if (!$siplahPenuh[$kunci]) {
                // Isian grup campuran dianggap
                // menutup bagian SIPLah-nya dulu,
                // agar bagian itu tidak terhitung
                // lagi sebagai kelebihan.
                $totalAlokasiSiplah += $alokasiSiplah[$kunci][$kolom];
                $totalPenerima += $pajakPenerima[$kunci][$kolom] ?? 0.0;
              }
            }
          }
          $kelebihan = round(
            $totalPenerima - $totalAlokasiSiplah - $totalBkuNonSiplah,
            2
          );
          if ($kelebihan <= 0) {
            continue;
          }
          $bobotSel = [];
          foreach ($komponen as $kunci) {
            if ($siplahPenuh[$kunci]) {
              continue;
            }
            foreach ($kolomKeluarga as $kolom) {
              $selisih = ($pajakPenerima[$kunci][$kolom] ?? 0.0)
                - $alokasiNonSiplah[$kunci][$kolom]
                - $alokasiSiplah[$kunci][$kolom];
              if ($selisih > 0) {
                $bobotSel[$kunci . "\x1F" . $kolom] = $selisih;
              }
            }
          }
          foreach ($this->bagiPajakNota($kelebihan, $bobotSel) as $kunciSel => $bagian) {
            [$kunci, $kolom] = explode("\x1F", $kunciSel, 2);
            if (!isset($grup[$kunci])) {
              continue;
            }
            // Grup manual yang belanjanya membentang
            // dua cakupan hanya menerima bagian
            // sebanding belanja cakupan ini, agar
            // jumlah antar tahap tetap sebesar
            // kelebihan utuhnya.
            $totalGlobal = $pengeluaranGlobal[$kunci] ?? 0.0;
            $proporsi = $totalGlobal > 0
              ? min(1.0, $grup[$kunci]['pengeluaran'] / $totalGlobal)
              : 1.0;
            $grup[$kunci]['pajak'][$kolom] += round($bagian * $proporsi, 2);
          }
        }
      }
    }

    foreach ($grup as $kunci => $g) {
      $daftarBukti = array_keys($g['no_bukti_set'] ?? []);
      $grup[$kunci]['no_bukti'] = $daftarBukti
        ? implode(', ', $daftarBukti)
        : '-';
      unset($grup[$kunci]['no_bukti_set']);
    }

    return $grup;
  }

  /**
   * Kelebihan pajak isian penerima di atas pajak BKU
   * pada satu cakupan, per kolom Rekap Pajak — yaitu
   * pajak tanggungan sekolah yang belum tercatat
   * sebagai baris pajak BKU. Dipakai Kartu Jumlah
   * Pajak Belanja dan total pajak BPK agar ketiganya
   * sama dengan Rekap Pajak.
   */
  private function kelebihanPajakPenerimaPerJenis(int $sekolahId, ?array $anggaranIds, string $dari, string $sampai): array
  {
    $kelebihan = $this->kolomPajakKosong();
    foreach ($this->grupPajakBelanja($sekolahId, $anggaranIds, $dari, $sampai) as $g) {
      foreach ($kelebihan as $kolom => $nilai) {
        $selisih = $g['pajak'][$kolom] - $g['pajak_bku'][$kolom];
        if ($selisih > 0) {
          $kelebihan[$kolom] += $selisih;
        }
      }
    }

    return $kelebihan;
  }

  /** Total kelebihan pajak isian penerima, semua jenis. */
  private function kelebihanPajakPenerima(int $sekolahId, ?array $anggaranIds, string $dari, string $sampai): float
  {
    return array_sum(
      $this->kelebihanPajakPenerimaPerJenis($sekolahId, $anggaranIds, $dari, $sampai)
    );
  }

  /**
   * Rekap pajak per grup belanja satu tahap, dari
   * grupPajakBelanja: pajak BKU ditambah kelebihan
   * pajak isian penerima yang belum tercatat di BKU.
   * Kolom yang dikembalikan hanya jenis yang
   * benar-benar ada datanya pada tahap ini agar tabel
   * cetak tetap terbaca. Tanggal grup adalah tanggal
   * transaksi anggotanya; grup bertanggal beragam
   * ditampilkan sebagai rentang. Baris terurut
   * kronologis menurut tanggal paling awal grup.
   * Hanya grup berpajak yang dikembalikan, termasuk
   * grup yang pajaknya hanya dari isian penerima.
   */
  private function rekapPajakSpj(int $sekolahId, array $anggaranIds, string $dari, string $sampai): array
  {
    $definisiKolom = [
      'sspd' => 'SSPD',
      'pph_21' => 'PPh 21',
      'pph_22' => 'PPh 22',
      'pph_23' => 'PPh 23',
      'pph_4' => 'PPh 4(2)',
      'pph' => 'PPh',
      'ppn' => 'PPN',
    ];
    $pajakKosong = $this->kolomPajakKosong();
    $kosong = [
      'baris' => [],
      // Tanpa data, kolom lama SSPD/PPh/PPN tetap tampil.
      'kolom' => [
        ['kunci' => 'sspd', 'label' => 'SSPD'],
        ['kunci' => 'pph', 'label' => 'PPh'],
        ['kunci' => 'ppn', 'label' => 'PPN'],
      ],
      'lebar_kolom_pajak' => 12,
      'total' => ['pengeluaran' => 0.0, 'sspd' => 0.0, 'pph' => 0.0, 'ppn' => 0.0, 'pajak' => $pajakKosong],
    ];
    $grup = $this->grupPajakBelanja($sekolahId, $anggaranIds, $dari, $sampai);
    if (!$grup) {
      return $kosong;
    }
    $baris = array_values(array_filter(
      $grup,
      fn($g) => array_sum($g['pajak']) > 0
    ));
    // Kronologis menurut tanggal paling awal grup;
    // urutan asal (tanggal lalu id) menjadi penentu
    // bila tanggal awalnya sama.
    foreach ($baris as $i => $g) {
      $baris[$i]['_urut'] = $i;
    }
    usort($baris, function ($a, $b) {
      $banding = strcmp((string) ($a['tanggal_awal'] ?? ''), (string) ($b['tanggal_awal'] ?? ''));

      return $banding !== 0 ? $banding : $a['_urut'] <=> $b['_urut'];
    });
    $total = ['pengeluaran' => 0.0, 'sspd' => 0.0, 'pph' => 0.0, 'ppn' => 0.0, 'pajak' => $pajakKosong];
    foreach ($baris as $i => $g) {
      unset($baris[$i]['_urut'], $baris[$i]['pajak_bku'], $baris[$i]['pajak_bku_non_siplah']);
      $awal = $g['tanggal_awal'] ? \Carbon\Carbon::parse($g['tanggal_awal'])->format('d/m/Y') : '-';
      $baris[$i]['tanggal'] = $g['tanggal_akhir'] && $g['tanggal_akhir'] !== $g['tanggal_awal']
        ? $awal . ' s.d. ' . \Carbon\Carbon::parse($g['tanggal_akhir'])->format('d/m/Y')
        : $awal;
      // Ringkasan lama tetap disediakan: 'pph' adalah
      // jumlah seluruh jenis PPh, agar total keseluruhan
      // cocok dengan jumlah pajak sebelumnya.
      $baris[$i]['sspd'] = $g['pajak']['sspd'];
      $baris[$i]['pph'] = $g['pajak']['pph_21'] + $g['pajak']['pph_22']
        + $g['pajak']['pph_23'] + $g['pajak']['pph_4'] + $g['pajak']['pph'];
      $baris[$i]['ppn'] = $g['pajak']['ppn'];
      $total['pengeluaran'] += $g['pengeluaran'];
      $total['sspd'] += $baris[$i]['sspd'];
      $total['pph'] += $baris[$i]['pph'];
      $total['ppn'] += $baris[$i]['ppn'];
      foreach ($definisiKolom as $kunciKolom => $labelKolom) {
        $total['pajak'][$kunciKolom] += $g['pajak'][$kunciKolom];
      }
    }
    $kolom = [];
    foreach ($definisiKolom as $kunciKolom => $labelKolom) {
      $adaData = false;
      foreach ($baris as $g) {
        if (($g['pajak'][$kunciKolom] ?? 0.0) != 0.0) {
          $adaData = true;
          break;
        }
      }
      if ($adaData) {
        $kolom[] = ['kunci' => $kunciKolom, 'label' => $labelKolom];
      }
    }
    if (!$kolom) {
      $kolom = $kosong['kolom'];
    }

    return [
      'baris' => $baris,
      'kolom' => $kolom,
      // Lebar tiap kolom pajak di cetakan (persen):
      // makin banyak jenis pajak, makin ramping kolomnya
      // agar uraian tetap mendapat ruang.
      'lebar_kolom_pajak' => count($kolom) <= 3 ? 12 : max(7, intdiv(36, count($kolom))),
      'total' => $total,
    ];
  }

  /**
   * Total pajak belanja terima satu tahap per jenis
   * (untuk BPK) + total pajak belanja setor. Pajak
   * BKU ditambah kelebihan pajak isian penerima yang
   * belum tercatat di BKU, sama dengan Rekap Pajak,
   * agar pajak diterima dan disetor di BPK mencakup
   * pajak yang dipotong sendiri sekolah.
   */
  private function pajakTotalSpj(int $sekolahId, array $anggaranIds, string $dari, string $sampai): array
  {
    $dasar = fn() => BosKasUmum::query()
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_anggaran_arkas', $anggaranIds)
      ->where('tanggal_transaksi', '>=', $dari)
      ->where('tanggal_transaksi', '<', $sampai);
    $ppn = 0.0;
    $pph = 0.0;
    $sspd = 0.0;
    foreach ($dasar()->where('id_ref_bku', self::JENIS_PAJAK)->get() as $p) {
      if ($p->is_sspd) {
        $sspd += (float) $p->saldo;
      } elseif ($p->is_ppn) {
        $ppn += (float) $p->saldo;
      } else {
        $pph += (float) $p->saldo;
      }
    }
    $kelebihan = $this->kelebihanPajakPenerimaPerJenis(
      $sekolahId,
      $anggaranIds,
      $dari,
      $sampai
    );
    $ppn += $kelebihan['ppn'];
    $sspd += $kelebihan['sspd'];
    $pph += $kelebihan['pph_21'] + $kelebihan['pph_22']
      + $kelebihan['pph_23'] + $kelebihan['pph_4'] + $kelebihan['pph'];

    return [
      'ppn' => $ppn,
      'pph' => $pph,
      'sspd' => $sspd,
      'semua' => $ppn + $pph + $sspd,
      'setor' => (float) $dasar()->where('id_ref_bku', 11)->sum('saldo'),
    ];
  }

  /**
   * Arus kas per bulan satu tahun anggaran untuk
   * dokumen kas (Data KAS, K7B, K7C): penerimaan &
   * pengeluaran BKU memakai peta jenis yang sama
   * dengan peta dana kartu BKU (masuk: pendapatan,
   * bunga, dan mutasi masuk; keluar: belanja, mutasi
   * keluar, pajak bunga — pajak belanja & pemindah-
   * bukuan tidak menggerakkan saldo sehingga tidak
   * dihitung), arus tunai, saldo akhir bulan dari
   * saldoKasSpj, dan kumulatif tahun berjalan.
   */
  private function kasBulananSpj(int $sekolahId, array $anggaranIds, int $tahun): array
  {
    $jenisMasuk = [2, 6, 8, 9, 12];
    $jenisKeluar = [3, 4, 7, 15];
    $baris = BosKasUmum::query()
      ->where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_anggaran_arkas', $anggaranIds)
      ->whereIn('id_ref_bku', array_merge($jenisMasuk, $jenisKeluar))
      ->where('tanggal_transaksi', '>=', $tahun . '-01-01')
      ->where('tanggal_transaksi', '<', ($tahun + 1) . '-01-01')
      ->get(['id_ref_bku', 'tanggal_transaksi', 'saldo']);
    $perBulan = [];
    for ($m = 1; $m <= 12; $m++) {
      $perBulan[$m] = ['masuk_bku' => 0.0, 'keluar_bku' => 0.0, 'masuk_tunai' => 0.0, 'keluar_tunai' => 0.0];
    }
    foreach ($baris as $b) {
      $m = (int) substr((string) $b->tanggal_transaksi, 5, 2);
      if (!isset($perBulan[$m])) {
        continue;
      }
      $jenis = (int) $b->id_ref_bku;
      if (in_array($jenis, $jenisMasuk, true)) {
        $perBulan[$m]['masuk_bku'] += (float) $b->saldo;
      }
      if (in_array($jenis, $jenisKeluar, true)) {
        $perBulan[$m]['keluar_bku'] += (float) $b->saldo;
      }
      if (in_array($jenis, [9, 12], true)) {
        $perBulan[$m]['masuk_tunai'] += (float) $b->saldo;
      }
      if ($jenis === 4) {
        $perBulan[$m]['keluar_tunai'] += (float) $b->saldo;
      }
    }
    $fmt = fn($dt) => $dt->format('Y-m-d H:i:s');
    $kumMasuk = 0.0;
    $kumKeluar = 0.0;
    $kumMasukTunai = 0.0;
    $kumKeluarTunai = 0.0;
    for ($m = 1; $m <= 12; $m++) {
      $awalBerikut = \Carbon\Carbon::create($tahun, $m, 1)->addMonth()->startOfDay();
      $saldo = $this->saldoKasSpj($sekolahId, $anggaranIds, $fmt($awalBerikut));
      $kumMasuk += $perBulan[$m]['masuk_bku'];
      $kumKeluar += $perBulan[$m]['keluar_bku'];
      $kumMasukTunai += $perBulan[$m]['masuk_tunai'];
      $kumKeluarTunai += $perBulan[$m]['keluar_tunai'];
      $perBulan[$m]['saldo_tunai'] = $saldo['tunai'];
      $perBulan[$m]['saldo_bank'] = $saldo['bank'];
      $perBulan[$m]['saldo_total'] = $saldo['tunai'] + $saldo['bank'];
      $perBulan[$m]['kumulatif_masuk'] = $kumMasuk;
      $perBulan[$m]['kumulatif_keluar'] = $kumKeluar;
      $perBulan[$m]['kumulatif_masuk_tunai'] = $kumMasukTunai;
      $perBulan[$m]['kumulatif_keluar_tunai'] = $kumKeluarTunai;
      $perBulan[$m]['tanggal_tutup'] = $awalBerikut->copy()->subDay();
    }

    return $perBulan;
  }

  /** Konteks halaman SPJ BOS: tahun, tahap, sumber dana. */
  private function konteksSpjBos(Request $request): ?array
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];
    if (!$sekolahId) {
      return null;
    }
    $daftarTahun = BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->distinct()
      ->orderByDesc('tahun_anggaran')
      ->pluck('tahun_anggaran')
      ->map(fn($t) => (int) $t)
      ->values()
      ->all();
    $tahun = $request->filled('tahun')
      ? $request->integer('tahun')
      : $this->tahunBawaan($daftarTahun);
    $tahapParam = $request->integer('tahap');
    $tahap = in_array($tahapParam, [1, 2], true)
      ? $tahapParam
      : ((int) now()->format('n') <= 6 ? 1 : 2);
    $daftarSumber = $this->daftarSumberDana($sekolahId);
    $sumberId = $request->integer('sumber_dana');
    if (!$daftarSumber->contains('id_ref_sumber_dana', $sumberId)) {
      $sumberId = $daftarSumber->contains('id_ref_sumber_dana', 1)
        ? 1
        : (int) ($daftarSumber->first()->id_ref_sumber_dana ?? 0);
    }
    // id_arkas anggaran adalah token string ARKAS (bukan
    // angka) — jangan di-cast, dan ambil SEMUA versi
    // anggaran tahun + sumber ini karena baris BKU bisa
    // menunjuk versi mana pun.
    $anggaranIds = $tahun === null ? [] : BosAnggaran::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->where('tahun_anggaran', $tahun)
      ->where('id_ref_sumber_dana', $sumberId)
      ->pluck('id_arkas')
      ->all();

    return $konteks + [
      'daftarTahun' => $daftarTahun,
      'tahun' => $tahun,
      'tahap' => $tahap,
      'daftarSumber' => $daftarSumber,
      'sumberId' => $sumberId,
      'namaSumber' => $daftarSumber->firstWhere('id_ref_sumber_dana', $sumberId)->nama_sumber_dana ?? '',
      'anggaranIds' => $anggaranIds,
    ];
  }

  /** Susun seluruh data dokumen SPJ BOS satu tahun. */
  private function dataSpjBos(array $k, string $tipeKop = SekolahLogo::TIPE_KOP_LANDSCAPE): array
  {
    $sekolahId = $k['sekolahId'];
    $tahun = (int) $k['tahun'];
    $fmt = fn(\Carbon\Carbon $c) => $c->format('Y-m-d H:i:s');

    $memoSaldo = [];
    $saldoPada = function (string $batas) use (&$memoSaldo, $sekolahId, $k) {
      return $memoSaldo[$batas] ??= $this->saldoKasSpj($sekolahId, $k['anggaranIds'], $batas);
    };
    $realisasi = [];
    foreach ([1, 2] as $t) {
      $awal = \Carbon\Carbon::create($tahun, $t === 1 ? 1 : 7, 1)->startOfDay();
      $akhir = $awal->copy()->addMonths(6);
      $realisasi[$t] = [
        'saldo_awal' => $saldoPada($fmt($awal)),
        'agregat' => $this->agregatTahapSpj($sekolahId, $k['anggaranIds'], $tahun, $fmt($awal), $fmt($akhir)),
        'saldo_akhir' => $saldoPada($fmt($akhir)),
      ];
    }
    // Rincian gabungan dua tahap per kelompok (untuk
    // tabel rincian Realisasi): [kode, nama, 1, 2].
    $rincianGabungan = [];
    foreach (['pegawai', 'barang_jasa', 'modal'] as $kel) {
      $gabung = [];
      foreach ([1, 2] as $t) {
        foreach ($realisasi[$t]['agregat']['rincian'][$kel] as $r) {
          $gabung[$r['kode']] ??= ['kode' => $r['kode'], 'nama' => $r['nama'], 1 => 0.0, 2 => 0.0];
          $gabung[$r['kode']][$t] = $r['jumlah'];
        }
      }
      ksort($gabung);
      $rincianGabungan[$kel] = array_values($gabung);
    }

    $sekolah = $k['sekolah'];
    $detail = $sekolah?->detailTerbaru;
    $kopData = KopSekolah::data($sekolah, $tipeKop);
    $namaKab = $detail?->regency?->name;
    $metaDesa = $detail?->village?->meta;
    $tahap = $k['tahap'];
    $tanggalLaporan = \Carbon\Carbon::create($tahun, $tahap === 1 ? 6 : 12, 1)->endOfMonth();

    // Data Fase 2 (KIB, rekap pajak, BPK) untuk tahap
    // terpilih saja — dokumennya memang per tahap.
    $awalSel = \Carbon\Carbon::create($tahun, $tahap === 1 ? 1 : 7, 1)->startOfDay();
    $akhirSel = $awalSel->copy()->addMonths(6);
    $kib = $this->kibSpj($sekolahId, $k['anggaranIds'], $fmt($awalSel), $fmt($akhirSel), $tahun);
    $pajakRekap = $this->rekapPajakSpj($sekolahId, $k['anggaranIds'], $fmt($awalSel), $fmt($akhirSel));
    $pajakTotal = $this->pajakTotalSpj($sekolahId, $k['anggaranIds'], $fmt($awalSel), $fmt($akhirSel));
    $jumlahSiswa = RombelAnggota::where('sekolah_id', $sekolahId)
      ->whereHas('semester', fn($q) => $q->whereIn('tahun_pelajaran', [($tahun - 1) . '/' . $tahun, $tahun . '/' . ($tahun + 1)]))
      ->pluck('siswa_id')
      ->unique()
      ->count();
    $ptkPengurus = Ptk::where('sekolah_id', $sekolahId)
      ->where('status', 'aktif')
      ->where('jabatan', 'like', '%Pengurus Barang%')
      ->first();

    return [
      'sekolah' => $sekolah,
      'detail' => $detail,
      'kop' => $kopData['kop'],
      'logo_pemda' => $kopData['logo_pemda'],
      'nama_kabupaten' => $namaKab,
      'kop_pemerintah' => $kopData['kop_pemerintah'],
      'npsn' => $kopData['npsn'],
      'akreditasi' => $kopData['akreditasi'],
      'email' => $kopData['email'],
      'alamat_kop' => $kopData['alamat_kop'],
      'ttd' => $this->penandatangan($sekolahId, $sekolah),
      'tempat' => \Illuminate\Support\Str::title(strtolower((string) ($detail?->village?->name ?? $detail?->district?->name ?? ''))),
      'tanggal_laporan' => $tanggalLaporan->translatedFormat('d F Y'),
      'tahun' => $tahun,
      'tahap' => $tahap,
      'tahap_romawi' => $tahap === 1 ? 'I' : 'II',
      'label_periode' => $tahap === 1 ? 'Januari s.d. Juni' : 'Juli s.d. Desember',
      'nama_sumber' => $k['namaSumber'],
      'saldo_awal' => $realisasi[$tahap]['saldo_awal'],
      'saldo_akhir' => $realisasi[$tahap]['saldo_akhir'],
      'agregat' => $realisasi[$tahap]['agregat'],
      'realisasi' => $realisasi,
      'rincian_gabungan' => $rincianGabungan,
      'kib' => $kib,
      'pajak_rekap' => $pajakRekap,
      'pajak_total' => $pajakTotal,
      'jumlah_siswa' => $jumlahSiswa,
      'pengurus_barang' => [
        'nama' => $ptkPengurus?->nama_lengkap,
        'nip' => $ptkPengurus?->nip,
      ],
    ];
  }

  /** Halaman SPJ BOS: ringkasan tahap + daftar dokumen. */
  public function spjBos(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    if (!$konteks['sekolahId']) {
      return view('content.kelola-bos.spj-bos', $konteks + [
        'dataSpj' => null,
        'nomorAktif' => $konteks['sekolah'] && $konteks['sekolah']->hasFitur('surat-keluar'),
        'nomorTersimpan' => [],
        'daftarTahun' => [],
        'daftarSumber' => collect(),
        'tahunTerpilih' => null,
        'tahapTerpilih' => 1,
        'sumberTerpilih' => null,
      ]);
    }
    $k = $this->konteksSpjBos($request);
    if ($k['tahun'] === null) {
      return view('content.kelola-bos.spj-bos', $konteks + [
        'dataSpj' => null,
        'nomorAktif' => $konteks['sekolah'] && $konteks['sekolah']->hasFitur('surat-keluar'),
        'nomorTersimpan' => [],
        'daftarTahun' => $k['daftarTahun'],
        'daftarSumber' => $k['daftarSumber'],
        'tahunTerpilih' => null,
        'tahapTerpilih' => $k['tahap'],
        'sumberTerpilih' => $k['sumberId'],
      ]);
    }

    return view('content.kelola-bos.spj-bos', $konteks + [
      'dataSpj' => $this->dataSpjBos($k),
      'nomorAktif' => $konteks['sekolah'] && $konteks['sekolah']->hasFitur('surat-keluar'),
      'nomorTersimpan' => $this->petaNomorSpjTersimpan($k),
      'daftarTahun' => $k['daftarTahun'],
      'daftarSumber' => $k['daftarSumber'],
      'tahunTerpilih' => $k['tahun'],
      'tahapTerpilih' => $k['tahap'],
      'sumberTerpilih' => $k['sumberId'],
    ]);
  }

  /**
   * Pratinjau nomor surat berikutnya dari penomoran surat
   * keluar sekolah (kategori 900 Keuangan, sesuai pilihan
   * pengguna untuk dokumen BOS) untuk tombol Generate
   * di halaman SPJ BOS.
   * Hanya pratinjau — nomor resmi tidak terpakai sampai
   * sebuah surat keluar benar-benar diterbitkan. Tanggal
   * acuan pratinjau = tanggal surat penerbitan (akhir
   * tahap) agar pola bulan romawi & tahun pada nomor
   * pratinjau sama persis dengan nomor terbitnya.
   */
  public function spjNomorBerikutnya(Request $request)
  {
    $k = $this->konteksSpjBos($request);
    if (!$k || $k['tahun'] === null || !$k['sekolah'] || !$k['sekolah']->hasFitur('surat-keluar')) {
      abort(404);
    }
    $sekolah = $k['sekolah'];
    \App\Support\NomorSurat::pastikanKategoriBawaan($sekolah->id);
    $kategori = \App\Models\SuratKategori::where('sekolah_id', $sekolah->id)
      ->where('kode', '900')
      ->first();
    $tanggalSurat = \Carbon\Carbon::create($k['tahun'], $k['tahap'] === 1 ? 6 : 12)->endOfMonth();

    return response()->json([
      'nomor' => \App\Support\NomorSurat::contohBerikutnya($sekolah->id, $kategori, $tanggalSurat),
    ]);
  }

  /**
   * Nomor SPJ yang sudah diterbitkan resmi untuk cakupan
   * konteks ini (jenis => nomor). Pemetaan yang suratnya
   * sudah dibatalkan dari agenda Surat Keluar tidak lagi
   * dihormati, agar dokumennya bisa diterbitkan ulang.
   *
   * @return array<string, string>
   */
  private function petaNomorSpjTersimpan(array $k): array
  {
    if (($k['tahun'] ?? null) === null) {
      return [];
    }

    return BosSpjNomor::where('sekolah_id', $k['sekolahId'])
      ->where('tahun', $k['tahun'])
      ->where('tahap', $k['tahap'])
      ->where('sumber_dana_id', $k['sumberId'])
      ->whereHas('suratKeluar', fn($q) => $q->where('status', 'terbit'))
      ->pluck('nomor_surat', 'jenis')
      ->all();
  }

  /**
   * Terapkan nomor surat dokumen SPJ. Alurnya: pengguna
   * Generate dulu (pratinjau), lalu Terapkan mengirim
   * nomor pratinjau itu ke sini. Di dalam satu transaksi
   * dengan baris pengaturan terkunci, nomor kiriman
   * diperiksa terhadap nomor resmi berikutnya saat ini:
   * bila sama, nomor itu diterbitkan sebagai SuratKeluar
   * bersumber 'spj-bos' beserta pemetaannya dan terkunci;
   * bila sudah berubah (ada surat lain terbit lebih dulu),
   * penerapan ditolak dan nomor terbaru dikembalikan agar
   * pengguna memeriksanya sebelum menerapkan ulang.
   * Memanggil ulang untuk dokumen yang sudah terbit
   * mengembalikan nomor yang sama, tidak menerbitkan baru.
   */
  public function spjNomorTerapkan(Request $request)
  {
    $jenis = (string) $request->input('jenis', '');
    $nomorKirim = trim((string) $request->input('nomor', ''));
    if (!in_array($jenis, ['pengantar', 'pernyataan', 'sp3b'], true)) {
      abort(422);
    }
    $k = $this->konteksSpjBos($request);
    if (!$k || $k['tahun'] === null || !$k['sekolah'] || !$k['sekolah']->hasFitur('surat-keluar')) {
      abort(404);
    }

    $tersimpan = $this->petaNomorSpjTersimpan($k);
    if (isset($tersimpan[$jenis])) {
      return response()->json(['nomor' => $tersimpan[$jenis], 'terkunci' => true]);
    }
    if ($nomorKirim === '') {
      return response()->json(['message' => 'Generate dulu sebelum menerapkan nomor.'], 422);
    }

    $sekolahId = $k['sekolahId'];
    $data = $this->dataSpjBos($k);
    $romawi = $k['tahap'] === 1 ? 'I' : 'II';
    $kabupaten = $data['nama_kabupaten'];
    [$perihal, $tujuan] = match ($jenis) {
      'pengantar' => [
        'Penyampaian Laporan Penggunaan Dana BOS Tahap ' . $romawi . ' Tahun ' . $k['tahun'],
        'Kepala Dinas Pendidikan Kab. ' . $kabupaten . ' c.q. Tim BOS Kabupaten',
      ],
      'pernyataan' => [
        'Surat Pernyataan Tanggung Jawab Penggunaan Dana BOS Tahap ' . $romawi . ' Tahun ' . $k['tahun'],
        'Kepala Dinas Pendidikan Kab. ' . $kabupaten,
      ],
      default => [
        'Permohonan Pengesahan Pendapatan dan Belanja (SP3B) Dana BOS Tahap ' . $romawi . ' Tahun ' . $k['tahun'],
        'Kepala Dinas Pendidikan Kab. ' . $kabupaten . ' dan Bendahara Umum Daerah selaku PPKD',
      ],
    };
    $tanggalSurat = \Carbon\Carbon::create($k['tahun'], $k['tahap'] === 1 ? 6 : 12)->endOfMonth();

    $hasil = \Illuminate\Support\Facades\DB::transaction(
      function () use ($k, $jenis, $sekolahId, $perihal, $tujuan, $tanggalSurat, $romawi, $nomorKirim) {
        // Kunci baris pengaturan sekolah: penghitung tidak
        // boleh bergerak di antara pemeriksaan & penerbitan.
        \App\Models\SuratPengaturan::untukSekolah($sekolahId);
        \App\Models\SuratPengaturan::where('sekolah_id', $sekolahId)
          ->lockForUpdate()
          ->first();
        \App\Support\NomorSurat::pastikanKategoriBawaan($sekolahId);
        $kategori = \App\Models\SuratKategori::where('sekolah_id', $sekolahId)
          ->where('kode', '900')
          ->first();

        $diharapkan = \App\Support\NomorSurat::contohBerikutnya($sekolahId, $kategori, $tanggalSurat);
        if ($nomorKirim !== $diharapkan) {
          return ['sesuai' => false, 'nomor_baru' => $diharapkan];
        }

        // Pemetaan lama yang suratnya sudah dibatalkan
        // dibuang agar cakupan ini bebas diterbitkan ulang.
        BosSpjNomor::where('sekolah_id', $sekolahId)
          ->where('tahun', $k['tahun'])
          ->where('tahap', $k['tahap'])
          ->where('sumber_dana_id', $k['sumberId'])
          ->where('jenis', $jenis)
          ->delete();

        $pemetaan = BosSpjNomor::create([
          'sekolah_id' => $sekolahId,
          'tahun' => $k['tahun'],
          'tahap' => $k['tahap'],
          'sumber_dana_id' => $k['sumberId'],
          'jenis' => $jenis,
        ]);

        $surat = \App\Models\SuratKeluar::create([
          'sekolah_id' => $sekolahId,
          'kategori_id' => $kategori?->id,
          'tanggal_surat' => $tanggalSurat,
          'tujuan' => $tujuan,
          'perihal' => $perihal,
          'isi_ringkas' => 'Diterbitkan dari menu SPJ BOS (Kelola BOS) untuk laporan Tahap '
            . $romawi . ' Tahun ' . $k['tahun'] . '.',
          'sifat' => 'Biasa',
          'status' => 'draft',
          'dibuat_oleh' => Auth::id(),
          'sumber' => 'spj-bos',
          'sumber_id' => $pemetaan->id,
        ]);
        $surat = \App\Support\NomorSurat::terbitkan($surat);

        $pemetaan->update([
          'surat_keluar_id' => $surat->id,
          'nomor_surat' => $surat->nomor_surat,
        ]);

        return ['sesuai' => true, 'nomor' => $surat->nomor_surat];
      }
    );

    if (!$hasil['sesuai']) {
      return response()->json([
        'message' => 'Nomor sudah berubah — ada surat lain yang terbit lebih dulu.',
        'nomor_baru' => $hasil['nomor_baru'],
      ], 422);
    }

    return response()->json(['nomor' => $hasil['nomor'], 'terkunci' => true]);
  }

  /** Cetak satu dokumen SPJ BOS atau paket gabungannya. */
  public function cetakSpjDokumen(Request $request, string $jenis)
  {
    $jenisValid = [
      'sampul', 'pengantar', 'pernyataan', 'sp3b', 'realisasi', 'paket',
      'kib-b', 'kib-e', 'rekap-kib', 'rekap-pajak', 'bpk-2022', 'bpk-2024',
      'data-kas', 'k7b', 'k7c',
    ];
    if (!in_array($jenis, $jenisValid, true)) {
      abort(404);
    }
    $k = $this->konteksSpjBos($request);
    if (!$k || $k['tahun'] === null) {
      abort(404);
    }
    // Dokumen bertabel lebar dicetak mendatar; kop
    // mengikuti orientasi dokumennya — gambar kop
    // potrait/landscape dari menu Logo bila ada,
    // selain itu kop teks manual dari KopSekolah.
    $landscape = ['kib-b', 'kib-e', 'bpk-2022', 'bpk-2024', 'data-kas'];
    $data = $this->dataSpjBos($k, in_array($jenis, $landscape, true)
      ? SekolahLogo::TIPE_KOP_LANDSCAPE
      : SekolahLogo::TIPE_KOP_POTRAIT);
    // Opsi rincian pecahan uang K7B: 'otomatis' memecah
    // saldo tunai ke pecahan, selain itu kosong (manual).
    $data['pecahan_otomatis'] = $request->query('pecahan') === 'otomatis';
    // Nomor surat dari isian halaman SPJ BOS, per dokumen;
    // parameter 'nomor' umum menjadi cadangan cetak tunggal.
    $nomorUmum = trim((string) $request->query('nomor', ''));
    $data['nomor_surat'] = [];
    foreach (['pengantar', 'pernyataan', 'sp3b'] as $jns) {
      $data['nomor_surat'][$jns] = trim((string) $request->query('nomor_' . $jns, '')) ?: $nomorUmum;
    }
    // Nomor yang sudah diterbitkan resmi selalu menang
    // atas isian/parameter apa pun.
    foreach ($this->petaNomorSpjTersimpan($k) as $jns => $nmr) {
      $data['nomor_surat'][$jns] = $nmr;
    }
    // Dokumen kas (Fase 3) memakai arus kas per bulan.
    if (in_array($jenis, ['data-kas', 'k7b', 'k7c'], true)) {
      $data['kas'] = $this->kasBulananSpj($k['sekolahId'], $k['anggaranIds'], $data['tahun']);
      $awalTahap = \Carbon\Carbon::create($data['tahun'], $data['tahap'] === 1 ? 1 : 7, 1);
      $data['tanggal_penerimaan'] = BosKasUmum::query()
        ->where('sekolah_id', $k['sekolahId'])
        ->where('soft_delete', false)
        ->whereIn('id_anggaran_arkas', $k['anggaranIds'])
        ->where('id_ref_bku', 2)
        ->where('tanggal_transaksi', '>=', $awalTahap->format('Y-m-d H:i:s'))
        ->where('tanggal_transaksi', '<', $awalTahap->copy()->addMonths(6)->format('Y-m-d H:i:s'))
        ->min('tanggal_transaksi');
    }
    $dokumen = $jenis === 'paket'
      ? ['sampul', 'pengantar', 'pernyataan', 'sp3b', 'realisasi']
      : [$jenis];
    // Rekap Pajak dengan banyak jenis pajak (lebih dari
    // tiga kolom pajak) dicetak mendatar agar tanggal,
    // uraian, dan tiap jenis PPh tetap terbaca; data
    // dimuat ulang agar kop mengikuti orientasinya.
    $mendatar = in_array($jenis, $landscape, true);
    if ($jenis === 'rekap-pajak' && count($data['pajak_rekap']['kolom'] ?? []) > 3) {
      $mendatar = true;
      $data = $this->dataSpjBos($k, SekolahLogo::TIPE_KOP_LANDSCAPE);
    }
    return Pdf::loadView('content.kelola-bos.spj.cetak', [
      'd' => $data,
      'dokumen' => $dokumen,
      'landscape' => $mendatar,
    ])->setPaper('a4', $mendatar ? 'landscape' : 'portrait')
      ->stream('spj-bos-' . $jenis . '-tahap-' . $data['tahap_romawi'] . '-' . $data['tahun'] . '.pdf');
  }

  /**
   * Jenis pajak baris Rekon Pajak beserta label dan
   * kode akun pajaknya. Kode akun diisi otomatis dari
   * jenisnya (PPh 21 411121, PPh 22 411122, PPh 23
   * 411124, PPh 4(2) 411128, PPN 411211); SSPD dan
   * PPh tanpa jenis kodenya dikosongkan karena belum
   * pasti.
   */
  private const JENIS_REKON_PAJAK = [
    'pph_21' => ['PPh21', '411121'],
    'pph_22' => ['PPh22', '411122'],
    'pph_23' => ['PPh23', '411124'],
    'pph_4' => ['PPh 4(2)', '411128'],
    'pph' => ['PPh', ''],
    'ppn' => ['PPN', '411211'],
    'sspd' => ['SSPD', ''],
  ];

  /**
   * Nomor NTPN dan ID Billing hanya untuk pajak
   * pusat PPh dan PPN. SSPD pajak daerah tidak
   * memakai keduanya.
   */
  private function jenisPajakBisaNtpnBilling(string $jenis): bool
  {
    return $jenis === 'ppn' || str_starts_with($jenis, 'pph');
  }

  /**
   * Kode e-Bupot hanya untuk PPh, termasuk PPh yang
   * jenisnya belum dipilih. PPN dan SSPD tidak
   * memakai e-Bupot.
   */
  private function jenisPajakBisaEbupot(string $jenis): bool
  {
    return str_starts_with($jenis, 'pph');
  }

  /**
   * Peta isian penyetoran Rekon Pajak tersimpan untuk
   * sekumpulan kunci grup: "kunci grup + jenis pajak"
   * => baris isiannya. Bila tabelnya belum termigrasi
   * (lokal belum menjalankan migrate), peta kosong
   * agar unduhan tetap jalan dengan kolom kosong.
   */
  private function petaIsianRekonPajak(int $sekolahId, array $kunciList): array
  {
    if (!$kunciList
      || !\Illuminate\Support\Facades\Schema::hasTable('bos_spj_rekon_pajak')) {
      return [];
    }
    $peta = [];
    $baris = BosSpjRekonPajak::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', $kunciList)
      ->get();
    foreach ($baris as $r) {
      $peta[$r->grup_kunci . "\x1F" . $r->jenis_pajak] = $r;
    }

    return $peta;
  }

  /**
   * Baris Rekon Pajak terstruktur dari data Rekap
   * Pajak yang sama: satu baris per jenis pajak per
   * grup belanja, lengkap dengan kunci grup dan
   * isian penyetoran tersimpan (tanggal bayar, nomor
   * NTPN, ID billing, kode e-Bupot). Bila $pusatSaja,
   * baris SSPD (pajak daerah) tidak ikut, sama dengan
   * lembar kedua contoh kertas kerjanya.
   */
  private function barisRekonPajakTerstruktur(
    array $rekap,
    ?int $sekolahId,
    bool $pusatSaja
  ): array {
    $kunciList = collect($rekap['baris'] ?? [])
      ->pluck('kunci')
      ->filter()
      ->unique()
      ->values()
      ->all();
    $isian = $sekolahId ? $this->petaIsianRekonPajak($sekolahId, $kunciList) : [];
    $rows = [];
    $total = 0.0;
    foreach ($rekap['baris'] ?? [] as $g) {
      foreach (self::JENIS_REKON_PAJAK as $kunci => [$label, $kodeAkun]) {
        if ($pusatSaja && $kunci === 'sspd') {
          continue;
        }
        $jumlah = (float) ($g['pajak'][$kunci] ?? 0);
        if ($jumlah == 0.0) {
          continue;
        }
        $tersimpan = $isian[($g['kunci'] ?? '') . "\x1F" . $kunci] ?? null;
        $tanggalBayar = $tersimpan?->tanggal_bayar?->format('Y-m-d') ?? '';
        $bisaNtpnBilling = $this->jenisPajakBisaNtpnBilling($kunci);
        $bisaEbupot = $this->jenisPajakBisaEbupot($kunci);
        $rows[] = [
          'grup_kunci' => $g['kunci'] ?? '',
          'jenis_pajak' => $kunci,
          'label' => $label,
          'kode_akun' => $kodeAkun,
          'no_bukti' => $g['no_bukti'] ?? '-',
          'pengeluaran' => (float) $g['pengeluaran'],
          'uraian' => $g['uraian'],
          'jumlah' => $jumlah,
          'tanggal_bayar' => $tanggalBayar,
          'tanggal_bayar_tampil' => $tanggalBayar !== ''
            ? \Carbon\Carbon::parse($tanggalBayar)->format('d/m/Y')
            : '',
          'bisa_ntpn_billing' => $bisaNtpnBilling,
          'bisa_ebupot' => $bisaEbupot,
          // Nilai lama yang melanggar aturan tidak
          // ditampilkan lagi, baik di halaman isi
          // data maupun di unduhan Excel.
          'nomor_ntpn' => $bisaNtpnBilling ? ($tersimpan?->nomor_ntpn ?? '') : '',
          'id_billing' => $bisaNtpnBilling ? ($tersimpan?->id_billing ?? '') : '',
          'kode_ebupot' => $bisaEbupot ? ($tersimpan?->kode_ebupot ?? '') : '',
        ];
        $total += $jumlah;
      }
    }

    return ['rows' => $rows, 'total' => $total];
  }

  /**
   * Baris Rekon Pajak untuk Excel (Kertas Kerja
   * Rekonsiliasi atas Penyetoran Pajak Pusat),
   * mengikuti format contoh kertas kerja kabupaten.
   * Kolom tanggal bayar, nomor NTPN, ID billing, dan
   * kode e-Bupot terisi dari isian halaman Rekon
   * Pajak bila sudah disimpan bendahara.
   */
  private function barisRekonPajak(
    array $rekap,
    string $namaSekolah,
    bool $pusatSaja,
    ?int $sekolahId = null
  ): array {
    $terstruktur = $this->barisRekonPajakTerstruktur($rekap, $sekolahId, $pusatSaja);
    $rows = [];
    foreach ($terstruktur['rows'] as $r) {
      $rows[] = [
        count($rows) + 1,
        $namaSekolah,
        $r['no_bukti'],
        $r['pengeluaran'],
        $r['uraian'],
        $r['kode_akun'],
        $r['label'],
        $r['jumlah'],
        $r['tanggal_bayar_tampil'],
        $r['nomor_ntpn'],
        $r['id_billing'],
        $r['kode_ebupot'],
      ];
    }

    return ['rows' => $rows, 'total' => $terstruktur['total']];
  }

  /**
   * Halaman input Rekon Pajak: baris pajak yang sama
   * dengan unduhan Excel-nya, satu baris per jenis
   * pajak, dengan isian tanggal bayar, nomor NTPN,
   * ID billing, dan kode e-Bupot. Kepala Sekolah
   * hanya melihat; yang mengubah Admin, Operator
   * Sekolah, dan Bendahara (rute simpan dijaga
   * terpisah).
   */
  public function rekonPajak(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $k = $konteks['sekolahId'] ? $this->konteksSpjBos($request) : null;
    $dataSpj = ($k && $k['tahun'] !== null) ? $this->dataSpjBos($k) : null;
    $baris = $dataSpj
      ? $this->barisRekonPajakTerstruktur(
        $dataSpj['pajak_rekap'],
        $k['sekolahId'],
        false
      )['rows']
      : [];

    return view('content.kelola-bos.rekon-pajak', $konteks + [
      'dataSpj' => $dataSpj,
      'barisRekon' => $baris,
      'bisaUbah' => Auth::user()->hasAnyRole(
        ['Admin', 'Operator Sekolah', 'Bendahara']
      ),
      'daftarTahun' => $k['daftarTahun'] ?? [],
      'daftarSumber' => $k['daftarSumber'] ?? collect(),
      'tahunTerpilih' => $k['tahun'] ?? null,
      'tahapTerpilih' => $k['tahap'] ?? 1,
      'sumberTerpilih' => $k['sumberId'] ?? null,
      'paramKonteks' => array_filter([
        'sekolah_id' => $request->input('sekolah_id'),
        'tahun' => $k['tahun'] ?? null,
        'tahap' => $k['tahap'] ?? null,
        'sumber_dana' => $k['sumberId'] ?? null,
      ], fn($v) => $v !== null && $v !== ''),
    ]);
  }

  /**
   * Simpan isian penyetoran Rekon Pajak satu tahap
   * sekaligus. Baris yang dikirim harus persis baris
   * Rekon Pajak cakupan ini (kunci grup + jenis
   * pajak yang memang ada pajaknya), jadi isian
   * tidak bisa menempel ke grup sekolah atau tahap
   * lain. Baris yang keempat isiannya dikosongkan
   * dihapus dari simpanan. Kunci grup sama dengan
   * bukti BKU, sehingga isian tetap menempel
   * sesudah sinkron ulang ARKAS.
   */
  public function rekonPajakSimpan(Request $request)
  {
    $k = $this->konteksSpjBos($request);
    if (!$k || $k['tahun'] === null) {
      abort(404);
    }
    if (!\Illuminate\Support\Facades\Schema::hasTable('bos_spj_rekon_pajak')) {
      return back()->with(
        'error',
        'Tabel isian Rekon Pajak belum ada — jalankan php artisan migrate dulu.'
      );
    }
    $validated = $request->validate([
      'baris' => 'required|array|max:500',
      'baris.*.grup_kunci' => 'required|string|max:255',
      'baris.*.jenis_pajak' => 'required|string|in:'
        . implode(',', array_keys(self::JENIS_REKON_PAJAK)),
      'baris.*.tanggal_bayar' => 'nullable|date_format:Y-m-d',
      'baris.*.nomor_ntpn' => 'nullable|string|max:100',
      'baris.*.id_billing' => 'nullable|string|max:100',
      'baris.*.kode_ebupot' => 'nullable|string|max:100',
    ]);

    $dataSpj = $this->dataSpjBos($k);
    $diizinkan = [];
    foreach ($this->barisRekonPajakTerstruktur(
      $dataSpj['pajak_rekap'],
      $k['sekolahId'],
      false
    )['rows'] as $r) {
      $diizinkan[$r['grup_kunci'] . "\x1F" . $r['jenis_pajak']] = true;
    }

    $terlihat = [];
    foreach ($validated['baris'] as $b) {
      $kunciBaris = $b['grup_kunci'] . "\x1F" . $b['jenis_pajak'];
      if (!isset($diizinkan[$kunciBaris]) || isset($terlihat[$kunciBaris])) {
        return back()->withInput()->with(
          'error',
          'Sebagian baris tidak cocok dengan data Rekon Pajak tahap ini — muat ulang halaman lalu coba lagi.'
        );
      }
      $terlihat[$kunciBaris] = true;
      if ((trim((string) ($b['nomor_ntpn'] ?? '')) !== ''
          || trim((string) ($b['id_billing'] ?? '')) !== '')
        && !$this->jenisPajakBisaNtpnBilling($b['jenis_pajak'])) {
        return back()->withInput()->with(
          'error',
          'Nomor NTPN dan ID Billing hanya bisa diisi untuk PPh dan PPN. Baris SSPD tidak memakai keduanya.'
        );
      }
      if (trim((string) ($b['kode_ebupot'] ?? '')) !== ''
        && !$this->jenisPajakBisaEbupot($b['jenis_pajak'])) {
        return back()->withInput()->with(
          'error',
          'Kode e-Bupot hanya bisa diisi untuk PPh. Baris PPN dan SSPD tidak memakai e-Bupot.'
        );
      }
    }

    \Illuminate\Support\Facades\DB::transaction(
      function () use ($validated, $k) {
        foreach ($validated['baris'] as $b) {
          $isian = [
            'tanggal_bayar' => $b['tanggal_bayar'] ?? null,
            'nomor_ntpn' => trim((string) ($b['nomor_ntpn'] ?? '')) ?: null,
            'id_billing' => trim((string) ($b['id_billing'] ?? '')) ?: null,
            'kode_ebupot' => trim((string) ($b['kode_ebupot'] ?? '')) ?: null,
          ];
          $kunciIsian = [
            'sekolah_id' => $k['sekolahId'],
            'grup_kunci' => $b['grup_kunci'],
            'jenis_pajak' => $b['jenis_pajak'],
          ];
          if (array_filter($isian, fn($v) => $v !== null) === []) {
            BosSpjRekonPajak::where($kunciIsian)->delete();
            continue;
          }
          BosSpjRekonPajak::updateOrCreate(
            $kunciIsian,
            $isian + ['diisi_oleh' => Auth::id()]
          );
        }
      }
    );

    return redirect()->route('kelola-bos.spj-bos.rekon-pajak', array_filter([
      'sekolah_id' => $request->input('sekolah_id'),
      'tahun' => $k['tahun'],
      'tahap' => $k['tahap'],
      'sumber_dana' => $k['sumberId'],
    ], fn($v) => $v !== null && $v !== ''))->with(
      'success',
      'Isian Rekon Pajak tersimpan dan ikut tampil di unduhan Excel.'
    );
  }

  /**
   * Pindahkan isian Rekon Pajak grup-grup asal ke
   * satu grup tujuan, mengikuti pola bukti BKU saat
   * grup manual digabung, dipecah, atau dibubarkan.
   * Bila beberapa asal membawa jenis pajak yang sama,
   * isian pertama dipertahankan dan kolom kosongnya
   * dilengkapi dari isian berikutnya, jadi tidak ada
   * nomor yang tertimpa diam-diam.
   */
  private function pindahIsianRekonPajak(
    int $sekolahId,
    array $kunciAsal,
    string $kunciTujuan
  ): void {
    if (!$kunciAsal
      || !\Illuminate\Support\Facades\Schema::hasTable('bos_spj_rekon_pajak')) {
      return;
    }
    $isianAsal = BosSpjRekonPajak::where('sekolah_id', $sekolahId)
      ->whereIn('grup_kunci', $kunciAsal)
      ->orderBy('id')
      ->get();
    foreach ($isianAsal as $isian) {
      if ($isian->grup_kunci === $kunciTujuan) {
        continue;
      }
      $tujuan = BosSpjRekonPajak::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunciTujuan)
        ->where('jenis_pajak', $isian->jenis_pajak)
        ->first();
      if (!$tujuan) {
        $isian->grup_kunci = $kunciTujuan;
        $isian->save();
        continue;
      }
      foreach (['tanggal_bayar', 'nomor_ntpn', 'id_billing', 'kode_ebupot'] as $kolom) {
        if (empty($tujuan->{$kolom}) && !empty($isian->{$kolom})) {
          $tujuan->{$kolom} = $isian->{$kolom};
        }
      }
      $tujuan->save();
      $isian->delete();
    }
  }

  /**
   * Unduh Excel dokumen SPJ BOS (Rekap Pajak, Rekon
   * Pajak, KIB B,
   * KIB E, Rekap KIB) dari data yang sama dengan
   * dokumen cetaknya — satu sheet per dokumen, angka
   * tetap angka Excel. Kewenangan mengikuti rute
   * cetak SPJ BOS.
   */
  public function unduhSpjExcel(Request $request, string $jenis)
  {
    if (!in_array($jenis, ['kib-b', 'kib-e', 'rekap-kib', 'rekap-pajak', 'rekon-pajak'], true)) {
      abort(404);
    }
    $k = $this->konteksSpjBos($request);
    if (!$k || $k['tahun'] === null) {
      abort(404);
    }
    $d = $this->dataSpjBos($k);
    $namaSekolah = $d['detail']->nama_sekolah ?? '';
    $kecamatan = $d['detail']?->district?->name ?? '';
    $asal = str_contains(strtolower($d['nama_sumber']), 'reguler')
      ? 'BOSP'
      : strtoupper($d['nama_sumber']);
    $ttdKepala = [
      'Mengetahui,',
      'Kepala Sekolah',
      '',
      '',
      $d['ttd']['kepala']['nama'] ?? '',
      'NIP. ' . ($d['ttd']['kepala']['nip'] ?? '-'),
    ];
    $ttdPengurus = [
      $d['tempat'] . ', ' . $d['tanggal_laporan'],
      'Pengurus Barang',
      '',
      '',
      $d['pengurus_barang']['nama'] ?? '',
      'NIP. ' . ($d['pengurus_barang']['nip'] ?? '-'),
    ];

    if ($jenis === 'rekon-pajak') {
      $periode = $d['tahap'] === 1
        ? 'PERIODE JANUARI - JUNI TAHUN ANGGARAN ' . $d['tahun']
        : 'PERIODE JULI - DESEMBER TAHUN ANGGARAN ' . $d['tahun'];
      $sekolahKecamatan = Str::upper(trim($namaSekolah
        . ($kecamatan !== '' ? ' Kecamatan ' . $kecamatan : '')));
      $kabupatenProvinsi = Str::upper(trim(
        ($d['detail']?->regency?->name ?? $d['nama_kabupaten'] ?? '')
        . ' ' . ($d['detail']?->province?->name ?? '')
      ));
      $buatSheetRekon = function (string $namaSheet, bool $pusatSaja) use (
        $d, $k, $namaSekolah, $periode, $sekolahKecamatan, $kabupatenProvinsi
      ) {
        $rekon = $this->barisRekonPajak(
          $d['pajak_rekap'],
          $namaSekolah,
          $pusatSaja,
          $k['sekolahId']
        );
        $rows = $rekon['rows'];
        if (!$rows) {
          $rows[] = ['', $namaSekolah, '', '', 'Tidak ada belanja kena pajak pada tahap ini.', '', '', '', '', '', '', ''];
        }
        $rows[] = ['', '', '', 'TOTAL PAJAK', '', '', '', (float) $rekon['total'], '', '', '', ''];

        return [
          'nama' => $namaSheet,
          'judul' => [
            'KERTAS KERJA REKONSILIASI ATAS PENYETORAN PAJAK PUSAT',
            $periode,
            'DINAS PENDIDIKAN DAN KEBUDAYAAN',
            $sekolahKecamatan,
            $kabupatenProvinsi,
          ],
          'judulTebalSemua' => true,
          'tanpaBarisKosongJudul' => true,
          'kepalaPolos' => true,
          'headingsAtas' => [
            "NO\nURUT", 'NAMA SEKOLAH', 'BUKTI', '', 'KETERANGAN BELANJA', '',
            'POTONGAN PAJAK', '', '', 'NOMOR NTPN', 'ID BILLING', 'KODE E-BUPOT',
          ],
          'headings' => [
            '', '', "NO BUKTI\nKWITANSI", 'NILAI BELANJA', '', "KODE AKUN\nPAJAK",
            'JENIS PAJAK', "JUMLAH PAJAK\nYANG DIBAYAR", 'TANGGAL BAYAR', '', '', '',
          ],
          'gabungKepala' => [
            'A{atas}:A{bawah}', 'B{atas}:B{bawah}', 'C{atas}:D{atas}',
            'E{atas}:E{bawah}', 'F{atas}:I{atas}', 'J{atas}:J{bawah}',
            'K{atas}:K{bawah}', 'L{atas}:L{bawah}',
          ],
          'gabungBaris' => [count($rows) - 1 => 'D{baris}:E{baris}'],
          'rows' => $rows,
          'widths' => [6, 24, 13, 15, 46, 13, 12, 17, 14, 22, 19, 15],
          'tengah' => [0, 2, 5, 6, 8, 9, 10, 11],
          'uang' => [3, 7],
          'bungkus' => [1, 4],
          'tebalBaris' => [count($rows) - 1],
          'ttdKolomKiri' => 3,
          'ttdKolomKanan' => 9,
          'ttdKiri' => ['', '', 'Mengetahui', 'Kepala Sekolah', '', '', '', $d['ttd']['kepala']['nama'] ?? '', 'NIP. ' . ($d['ttd']['kepala']['nip'] ?? '-')],
          'ttdKanan' => ['', '', $d['tempat'] . ', ..............................', 'Bendahara', '', '', '', $d['ttd']['bendahara']['nama'] ?? '', 'NIP. ' . ($d['ttd']['bendahara']['nip'] ?? '-')],
          'orientasi' => 'landscape',
        ];
      };

      return Excel::download(
        new SpjDokumenExport([
          $buatSheetRekon('Rekon Pajak', false),
          $buatSheetRekon('Pajak Pusat', true),
        ]),
        'rekon-pajak-tahap-' . $d['tahap_romawi'] . '-' . $d['tahun'] . '.xlsx'
      );
    } elseif ($jenis === 'rekap-pajak') {
      $t = $d['pajak_rekap']['total'];
      $jumlahPajak = $t['sspd'] + $t['pph'] + $t['ppn'];
      $kolomPajak = $d['pajak_rekap']['kolom'] ?? [];
      $rows = [];
      foreach ($d['pajak_rekap']['baris'] as $i => $g) {
        $barisExcel = [$i + 1, $g['tanggal'] ?? '-', $g['no_bukti'] ?? '-', $g['uraian'], (float) $g['pengeluaran']];
        foreach ($kolomPajak as $kolom) {
          $barisExcel[] = (float) ($g['pajak'][$kolom['kunci']] ?? 0);
        }
        $barisExcel[] = $g['keterangan_siplah'] ?? '';
        $rows[] = $barisExcel;
      }
      if (!$rows) {
        $rows[] = array_merge(
          ['', '', '', 'Tidak ada belanja kena pajak pada tahap ini.', ''],
          array_fill(0, count($kolomPajak), ''),
          ['']
        );
      }
      $barisTotal = ['', '', '', 'JUMLAH', (float) $t['pengeluaran']];
      foreach ($kolomPajak as $kolom) {
        $barisTotal[] = (float) ($t['pajak'][$kolom['kunci']] ?? 0);
      }
      $barisTotal[] = '';
      $rows[] = $barisTotal;
      $indeksUang = [4];
      foreach ($kolomPajak as $i => $kolom) {
        $indeksUang[] = 5 + $i;
      }
      $sheet = [
        'nama' => 'Rekap Pajak',
        'judul' => [
          'REKAP PAJAK',
          strtoupper($namaSekolah),
          'Tahap ' . $d['tahap_romawi'] . ' (' . $d['label_periode'] . ') Tahun Anggaran ' . $d['tahun'],
          'Jumlah Pajak : Rp ' . number_format($jumlahPajak, 0, ',', '.'),
        ],
        'headings' => array_merge(
          ['No', 'Tanggal Transaksi', 'No. Kode Bukti', 'Uraian', 'Pengeluaran'],
          array_column($kolomPajak, 'label'),
          ['Keterangan']
        ),
        'rows' => $rows,
        'widths' => array_merge(
          [6, 22, 18, 48, 18],
          array_fill(0, count($kolomPajak), 16),
          [20]
        ),
        'tengah' => [0, 1, 2, 5 + count($kolomPajak)],
        'uang' => $indeksUang,
        'bungkus' => [1, 2, 3],
        'tebalBaris' => [count($rows) - 1],
        'ttdKiri' => ['', 'Mengetahui,', 'Kepala Sekolah', '', '', $d['ttd']['kepala']['nama'] ?? '', 'NIP. ' . ($d['ttd']['kepala']['nip'] ?? '-')],
        'ttdKanan' => [$d['tempat'] . ', ' . $d['tanggal_laporan'], 'Bendahara', '', '', '', $d['ttd']['bendahara']['nama'] ?? '', 'NIP. ' . ($d['ttd']['bendahara']['nip'] ?? '-')],
        'orientasi' => count($kolomPajak) > 3 ? 'landscape' : 'portrait',
      ];
      $namaFile = 'rekap-pajak-tahap-' . $d['tahap_romawi'] . '-' . $d['tahun'] . '.xlsx';
    } elseif ($jenis === 'rekap-kib') {
      $jumlah = $d['kib']['total_b'] + $d['kib']['total_e'];
      $sheet = [
        'nama' => 'Rekap KIB',
        'judul' => [
          'REKAP KIB B DAN KIB E',
          'TAHAP ' . $d['tahap_romawi'],
          'TAHUN ANGGARAN ' . $d['tahun'],
        ],
        'headings' => ['NO', 'KECAMATAN', 'NAMA SEKOLAH', 'KIB B', 'KIB E', 'JUMLAH'],
        'rows' => [
          [1, $kecamatan, $namaSekolah, (float) $d['kib']['total_b'], (float) $d['kib']['total_e'], (float) $jumlah],
          ['', '', 'JUMLAH', (float) $d['kib']['total_b'], (float) $d['kib']['total_e'], (float) $jumlah],
        ],
        'widths' => [6, 24, 42, 20, 20, 20],
        'tengah' => [0],
        'uang' => [3, 4, 5],
        'bungkus' => [1, 2],
        'tebalBaris' => [1],
        'catatan' => $d['kib']['total_lain'] > 0
          ? 'Catatan: terdapat belanja modal lain di luar KIB B dan KIB E (mis. gedung, jalan, atau tanah) sebesar Rp '
            . number_format($d['kib']['total_lain'], 0, ',', '.') . ' yang tidak termasuk rekap ini.'
          : null,
        'ttdKiri' => ['', 'Mengetahui,', 'Kepala Sekolah', '', '', $d['ttd']['kepala']['nama'] ?? '', 'NIP. ' . ($d['ttd']['kepala']['nip'] ?? '-')],
        'ttdKanan' => array_merge([$d['tempat'] . ', ' . $d['tanggal_laporan']], array_slice($ttdPengurus, 1)),
        'orientasi' => 'portrait',
      ];
      $namaFile = 'rekap-kib-tahap-' . $d['tahap_romawi'] . '-' . $d['tahun'] . '.xlsx';
    } else {
      $kelas = $jenis === 'kib-b' ? 'b' : 'e';
      $items = $d['kib'][$kelas];
      $total = $d['kib']['total_' . $kelas];
      $rows = [];
      foreach ($items as $i => $item) {
        $rows[] = $jenis === 'kib-b'
          ? [
            $i + 1,
            $kecamatan,
            $namaSekolah,
            $item['kode_barang'],
            $item['nama'],
            '',
            '',
            '',
            '',
            (int) $item['tahun'],
            $asal,
            (float) $item['volume'],
            (float) $item['harga_satuan'],
            (float) $item['total'],
            '',
          ]
          : [
            $i + 1,
            $kecamatan,
            $namaSekolah,
            $item['nama_rekening'],
            $item['kode_barang'],
            '',
            $item['nama'],
            '',
            '',
            $asal,
            (int) $item['tahun'],
            (float) $item['volume'],
            (float) $item['harga_satuan'],
            (float) $item['total'],
            '',
          ];
      }
      if (!$rows) {
        $rows[] = array_merge(
          ['', '', $jenis === 'kib-b'
            ? 'Tidak ada belanja peralatan dan mesin pada tahap ini.'
            : 'Tidak ada belanja buku/aset tetap lainnya pada tahap ini.'],
          array_fill(0, 12, '')
        );
      }
      $barisJumlah = array_fill(0, 15, '');
      $barisJumlah[0] = 'JUMLAH';
      $barisJumlah[13] = (float) $total;
      $rows[] = $barisJumlah;
      $barisSeluruhnya = array_fill(0, 15, '');
      $barisSeluruhnya[0] = 'JUMLAH SELURUHNYA';
      $barisSeluruhnya[13] = (float) $total;
      $rows[] = $barisSeluruhnya;
      $sheet = [
        'nama' => $jenis === 'kib-b' ? 'KIB B' : 'KIB E',
        'judul' => [
          'Sumber Dana : ' . $d['nama_sumber'],
          ($jenis === 'kib-b' ? 'KIB B (Peralatan dan Mesin)' : 'KIB E (Buku)')
            . ' Tahap ' . $d['tahap_romawi'] . ' TAHUN ANGGARAN ' . $d['tahun'],
          $namaSekolah,
        ],
        'headings' => $jenis === 'kib-b'
          ? ['No', 'Kecamatan', 'Nama Sekolah', 'Kode Barang', 'Jenis Barang / Nama Barang', 'Nomor Register', 'Merk/ Type', 'Ukuran/ CC', 'Bahan', 'Tahun Pembelian', 'Asal usul', 'Volume/ Jumlah', 'Harga Satuan', 'Total Harga', 'Keterangan']
          : ['No', 'Kecamatan', 'Nama Sekolah', 'Jenis Barang / Nama Barang', 'Kode Barang', 'Nomor Register', 'Judul Buku', 'Pengarang', 'Spesifikasi', 'Asal usul', 'Tahun Pembelian', 'Volume/ Jumlah', 'Harga Satuan', 'Total Harga', 'Keterangan'],
        'rows' => $rows,
        'widths' => [6, 18, 30, 14, 34, 14, 14, 12, 12, 12, 12, 12, 16, 18, 16],
        'tengah' => $jenis === 'kib-b' ? [0, 3, 9, 10, 11] : [0, 4, 9, 10, 11],
        'uang' => [12, 13],
        'desimal' => [11],
        'bungkus' => [1, 2, 4, 6],
        'tebalBaris' => [count($rows) - 2, count($rows) - 1],
        'ttdKiri' => $ttdKepala,
        'ttdKanan' => $ttdPengurus,
        'orientasi' => 'landscape',
        'judulKiri' => [0],
      ];
      $namaFile = $jenis . '-tahap-' . $d['tahap_romawi'] . '-' . $d['tahun'] . '.xlsx';
    }

    return Excel::download(new SpjDokumenExport([$sheet]), $namaFile);
  }

  public function penerimaData(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'baris' => $baris, 'kunci' => $kunci, 'grup' => $grup] = $konteks;

    $ringkas = $this->dataKwitansi($sekolahId, $grup, 0);

    $penerima = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('urutan')
      ->orderBy('id')
      ->get()
      ->map(fn(BosSpjPenerima $p) => $this->snapshotKeArray($p))
      ->all();

    $sumberPtk = Ptk::where('sekolah_id', $sekolahId)
      ->where('status', 'aktif')
      ->orderBy('nama_ptk')
      ->get()
      ->map(fn(Ptk $p) => [
        'id' => $p->id,
        'nama' => $p->nama_lengkap,
        'nip' => $p->nip,
        'pangkat_golongan' => $p->pangkat_golongan,
        'nik' => $p->nik,
        'npwp' => $p->npwp,
        'no_rekening' => $p->no_rekening,
        'nama_bank' => $p->nama_bank,
      ])
      ->all();

    $sumberPenerima = Penerima::where('sekolah_id', $sekolahId)
      ->orderBy('nama')
      ->get()
      ->map(fn(Penerima $p) => [
        'id' => $p->id,
        'nama' => $p->nama,
        'jenis' => $p->jenis ?: 'orang',
        'nik' => $p->nik,
        'nip' => $p->nip,
        'pangkat_gol' => $p->pangkat_gol,
        'pemilik' => $p->pemilik,
        'npwp' => $p->npwp,
        'no_hp' => $p->no_hp,
        'alamat' => $p->alamat,
        'no_rekening' => $p->no_rekening,
        'nama_bank' => $p->nama_bank,
      ])
      ->all();

    // Meta grup: penanda SIPLah + nomor invoice dari nota
    // grup (nota baris pertama yang punya nota), dan
    // status / nomor VA dari tabel kerja bos_spj_grup.
    // Nomor VA tidak ada di data ARKAS (details nota
    // hanya memuat invoice) — ia isian manual di meta.
    $nota = null;
    $barisNota = collect($grup)->first(fn($b) => !empty($b->id_kas_nota));
    if ($barisNota) {
      $nota = BosKasNota::where('id_arkas', $barisNota->id_kas_nota)
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->first();
    }
    $invoiceSiplah = null;
    $detailNota = is_array($nota?->details)
      ? $nota->details
      : json_decode((string) ($nota?->details ?? ''), true);
    if (is_array($detailNota)) {
      $invoiceSiplah = $detailNota['siplahResponse']['invoice_number'] ?? null;
    }

    $meta = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();

    // Kategori grup: deteksi otomatis dari kode rekening
    // baris-baris grup, dengan override manual dari
    // kolom kategori meta (null = ikut deteksi).
    $kategori = $this->kategoriGrup($grup, $meta);

    // Pajak nota menurut BKU (baris Pajak Belanja
    // Terima yang tertaut nota grup ini), dipetakan
    // ke bidang potongan: PPN -> ppn, semua PPh ->
    // pph, SSPD -> sspd. Dipakai sebagai isian
    // bawaan formulir penerima. Nota yang dipecah
    // beberapa grup manual pajaknya dibagi sebanding
    // belanja tiap grup dari nota itu (lihat
    // bagiPajakNota), jadi isian bawaan grup ini hanya
    // bagian pajaknya sendiri, sama dengan kolom Pajak
    // BKU dan Rekap Pajak. Grup gabungan beberapa nota
    // menerima bagian dari tiap notanya lalu dijumlah.
    $pajakBku = ['ppn' => 0.0, 'pph' => 0.0, 'pph_jenis' => null, 'sspd' => 0.0];
    $notaIds = collect($grup)->pluck('id_kas_nota')->filter()->unique()->values();
    if ($notaIds->isNotEmpty()) {
      $bobotPerNota = $this->bobotBelanjaPerNota($sekolahId, $notaIds->all());
      $pajakPerNotaBidang = [];
      $barisPajak = BosKasUmum::where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->where('id_ref_bku', self::JENIS_PAJAK)
        ->whereIn('id_kas_nota', $notaIds)
        ->get();
      $jenisPphBku = [];
      foreach ($barisPajak as $rp) {
        // Satu baris pajak masuk satu bidang saja,
        // prioritas sama dengan Rekap Pajak: SSPD,
        // lalu PPN, lalu PPh (termasuk PPh tanpa
        // tanda jenis).
        $bidang = $rp->is_sspd ? 'sspd' : ($rp->is_ppn ? 'ppn' : 'pph');
        $pajakPerNotaBidang[$rp->id_kas_nota][$bidang] =
          ($pajakPerNotaBidang[$rp->id_kas_nota][$bidang] ?? 0.0) + (float) $rp->saldo;
        if ($bidang === 'pph') {
          $jenis = $rp->is_pph_21 ? '21'
            : ($rp->is_pph_22 ? '22'
            : ($rp->is_pph_23 ? '23'
            : ($rp->is_pph_4 ? '4' : null)));
          if ($jenis !== null) {
            $jenisPphBku[$jenis] = true;
          }
        }
      }
      // Jenis PPh bawaan formulir hanya bila pajak
      // BKU grup ini satu jenis; campuran atau tanpa
      // tanda dibiarkan belum dipilih.
      if (count($jenisPphBku) === 1) {
        $pajakBku['pph_jenis'] = array_key_first($jenisPphBku);
      }
      foreach ($pajakPerNotaBidang as $notaId => $perBidang) {
        $bobot = $bobotPerNota[$notaId] ?? [];
        if (!$bobot) {
          continue;
        }
        foreach ($perBidang as $bidang => $total) {
          $bagian = $this->bagiPajakNota($total, $bobot);
          $pajakBku[$bidang] += $bagian[$kunci] ?? 0.0;
        }
      }
    }

    // Potongan yang sudah dialokasikan ke penerima
    // tersimpan grup ini.
    $alokasiPajak = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->selectRaw('COALESCE(SUM(ppn_rp), 0) AS ppn, COALESCE(SUM(pph_rp), 0) AS pph, COALESCE(SUM(sspd_rp), 0) AS sspd')
      ->first();
    $pajakTeralokasi = [
      'ppn' => (float) ($alokasiPajak->ppn ?? 0),
      'pph' => (float) ($alokasiPajak->pph ?? 0),
      'sspd' => (float) ($alokasiPajak->sspd ?? 0),
    ];

    // Sumber nama toko untuk combobox editor: nama toko
    // unik dari semua nota sekolah ini beserta NPWP-nya.
    $sumberToko = BosKasNota::where('sekolah_id', $sekolahId)
      ->whereNotNull('nama_toko')->where('nama_toko', '<>', '')
      ->groupBy('nama_toko')
      ->selectRaw('nama_toko, MAX(npwp) AS npwp')
      ->orderBy('nama_toko')
      ->get()
      ->map(fn($t) => ['nama' => $t->nama_toko, 'npwp' => $t->npwp])
      ->all();

    // Status tampil grup: diturunkan dari penanda
    // selesai penerima bila grup punya penerima.
    $statusGrup = $this->statusTampilGrup($sekolahId, $kunci);

    return response()->json([
      'grup' => [
        'kunci' => $kunci,
        'baris_id' => $baris->id,
        'no_bukti' => $ringkas['no_bukti'],
        'uraian' => $ringkas['uraian'],
        'tanggal' => $ringkas['tanggal'],
        'total' => $ringkas['total'],
        'siplah' => $this->statusSiplahBaris($sekolahId, $grup)['semua_siplah'],
        'invoice_siplah' => $invoiceSiplah,
        'nomor_va' => $meta?->nomor_va,
        'status' => $meta?->status ?? 'belum',
        'status_tampil' => $statusGrup['status_tampil'],
        'jumlah_penerima' => $statusGrup['jumlah_penerima'],
        'jumlah_selesai' => $statusGrup['jumlah_selesai'],
        'nama_toko' => $nota?->nama_toko,
        'kategori_deteksi' => $kategori['deteksi'],
        'kategori_manual' => $kategori['manual'],
        'kategori' => $kategori['efektif'],
        'pajak_bku' => $pajakBku,
        'pajak_teralokasi' => $pajakTeralokasi,
      ],
      'bisa_tulis' => $this->bisaTulisAlias(),
      'bisa_status' => $this->bisaUbahStatus(),
      // Rekening BOS sekolah aktif untuk biaya admin
      // otomatis di formulir penerima: bank penerima
      // yang berbeda dikenai tarif BI-FAST sekolah.
      // Bank kosong berarti otomatisasi mati dan biaya
      // admin tetap manual seperti sebelumnya.
      'rekening_bos' => [
        'nama_bank' => Sekolah::whereKey($sekolahId)->value('bos_nama_bank'),
        'tarif_bifast' => (int) (Sekolah::whereKey($sekolahId)->value('bos_tarif_bifast') ?? 2500),
      ],
      'penerima' => $penerima,
      'sumber_ptk' => $sumberPtk,
      'sumber_penerima' => $sumberPenerima,
      'sumber_toko' => $sumberToko,
    ]);
  }

  /**
   * Simpan meta grup SPJ: saklar status (belum /
   * selesai), nomor VA pembayaran SIPLah (manual), dan
   * override kategori (opsional — hanya diubah bila
   * request memuat kuncinya; nilainya boleh null untuk
   * kembali ke deteksi otomatis).
   * Baris meta dibuat malas lewat updateOrCreate menurut
   * (sekolah, grup_kunci) dari baris BKU pada URL.
   */
  public function penerimaGrupUbah(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grupBaris] = $konteks;

    $validated = $request->validate([
      'status' => 'required|in:' . implode(',', BosSpjGrup::STATUS),
      'nomor_va' => 'nullable|string|max:50',
      'kategori' => 'nullable|string|in:barang,barang_konsumsi,non_barang',
      'nama' => 'nullable|string|max:255',
    ]);

    $nomorVa = isset($validated['nomor_va']) && trim((string) $validated['nomor_va']) !== ''
      ? trim((string) $validated['nomor_va'])
      : null;

    // Atribut dibangun kondisional: kolom nomor_va dan
    // kategori hanya disentuh bila pemanggil mengirim
    // kuncinya — saklar status di baris tabel hanya
    // mengirim status sehingga tidak menimpa nomor VA
    // tersimpan, dan pemanggil lama tidak menimpa
    // override kategori yang sudah tersimpan. Kategori
    // memakai exists() (bukan has()) karena nilai null
    // eksplisit berarti "kembali ke deteksi otomatis"
    // dan has() mengabaikan nilai null.
    $atribut = ['status' => $validated['status']];
    if ($request->has('nomor_va')) {
      $atribut['nomor_va'] = $nomorVa;
    }
    if ($request->exists('kategori')) {
      $kat = $request->input('kategori');
      $atribut['kategori'] = ($kat === null || $kat === '') ? null : $kat;
    }
    // Nama tampilan grup: hanya disentuh bila kuncinya
    // dikirim; string kosong / null menghapus nama
    // (kembali ke uraian / alias biasa).
    if ($request->exists('nama')) {
      $namaGrup = trim((string) ($request->input('nama') ?? ''));
      $atribut['nama'] = $namaGrup === '' ? null : $namaGrup;
    }

    // Bendahara hanya boleh mengubah status: kunci
    // lain (nomor_va, kategori, nama) yang mungkin
    // ikut terkirim tidak diterapkan untuk peran
    // selain Admin & Operator Sekolah.
    if (!$this->bisaTulisAlias()) {
      $atribut = ['status' => $validated['status']];
    }

    $meta = BosSpjGrup::updateOrCreate(
      ['sekolah_id' => $sekolahId, 'grup_kunci' => $kunci],
      $atribut
    );

    $kategori = $this->kategoriGrup($grupBaris, $meta);

    $statusGrup = $this->statusTampilGrup($sekolahId, $kunci);

    return response()->json([
      'success' => true,
      'message' => 'Keterangan grup SPJ diperbarui.',
      'status' => $meta->status,
      'nama' => $meta->nama,
      'nomor_va' => $meta->nomor_va,
      'kategori' => $kategori['efektif'],
      'kategori_manual' => $kategori['manual'],
      'kategori_deteksi' => $kategori['deteksi'],
      'status_tampil' => $statusGrup['status_tampil'],
      'jumlah_penerima' => $statusGrup['jumlah_penerima'],
      'jumlah_selesai' => $statusGrup['jumlah_selesai'],
    ]);
  }

  /**
   * Simpan keterangan grup SIPLah dari klik lencana
   * SIPLah di BKU: saklar Selesai, nomor VA, dan toko
   * penerima dalam satu simpan.
   *
   * Saklar Selesai berlaku untuk SELURUH grup: status
   * meta grup ditulis dan penanda selesai semua
   * penerima grup disamakan dengannya, sehingga status
   * tampil turunan (semua selesai / sebagian / belum)
   * selalu mengikuti saklar ini. Memilih toko
   * menetapkan snapshot penerima jenis toko grup ini
   * dari induk toko terpilih — snapshot toko yang
   * sudah ada diperbarui di tempat (tidak digandakan),
   * penerima orang tidak disentuh; pilihan kosong
   * melepas snapshot toko. Snapshot baru bernilai
   * volume 1 x total grup seperti baris bawaan editor
   * penerima, tanpa potongan pajak (pajak SIPLah
   * diselesaikan marketplace).
   *
   * Wewenang mengikuti pola yang berlaku: status
   * boleh Admin, Operator Sekolah & Bendahara;
   * nomor VA dan toko penerima hanya Admin &
   * Operator Sekolah — untuk Bendahara kedua kunci
   * itu tidak diterapkan.
   */
  public function siplahUbah(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grupBaris] = $konteks;

    // Grup SIPLah gabungan berisi beberapa nota SIPLah:
    // keterangan berlaku untuk seluruh grup selama semua
    // barisnya ber-nota SIPLah.
    if (!$this->statusSiplahBaris($sekolahId, $grupBaris)['semua_siplah']) {
      return response()->json(['message' => 'Grup ini bukan belanja SIPLah.'], 422);
    }

    $validated = $request->validate([
      'status' => 'required|in:' . implode(',', BosSpjGrup::STATUS),
      'nomor_va' => 'nullable|string|max:50',
      'toko_penerima_id' => 'nullable|integer',
    ]);

    $bisaTulis = $this->bisaTulisAlias();
    $selesai = $validated['status'] === 'selesai';
    $totalGrup = array_sum(array_map(fn($r) => (float) $r->saldo, $grupBaris));

    $indukToko = null;
    if ($bisaTulis && $request->exists('toko_penerima_id') && !empty($validated['toko_penerima_id'])) {
      $indukToko = Penerima::where('id', $validated['toko_penerima_id'])
        ->where('sekolah_id', $sekolahId)
        ->where('jenis', 'toko')
        ->first();
      if (!$indukToko) {
        return response()->json(['message' => 'Toko penerima tidak ditemukan di daftar toko sekolah ini.'], 422);
      }
    }

    $meta = \Illuminate\Support\Facades\DB::transaction(function () use (
      $request,
      $validated,
      $bisaTulis,
      $selesai,
      $totalGrup,
      $indukToko,
      $sekolahId,
      $kunci
    ) {
      $atribut = ['status' => $validated['status']];
      if ($bisaTulis && $request->has('nomor_va')) {
        $nomorVa = trim((string) ($validated['nomor_va'] ?? ''));
        $atribut['nomor_va'] = $nomorVa === '' ? null : $nomorVa;
      }
      $meta = BosSpjGrup::updateOrCreate(
        ['sekolah_id' => $sekolahId, 'grup_kunci' => $kunci],
        $atribut
      );

      if ($bisaTulis && $request->exists('toko_penerima_id')) {
        $snapshotToko = BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunci)
          ->where('jenis', 'toko')
          ->orderBy('urutan')
          ->orderBy('id')
          ->first();
        if ($indukToko === null) {
          $snapshotToko?->delete();
        } elseif ($snapshotToko) {
          $snapshotToko->update([
            'penerima_id' => $indukToko->id,
            'nama' => $indukToko->nama,
            'npwp' => $indukToko->npwp,
            'no_rekening' => $indukToko->no_rekening,
            'nama_bank' => $indukToko->nama_bank,
          ]);
        } else {
          BosSpjPenerima::create([
            'sekolah_id' => $sekolahId,
            'grup_kunci' => $kunci,
            'ptk_id' => null,
            'penerima_id' => $indukToko->id,
            'jenis' => 'toko',
            'nama' => $indukToko->nama,
            'npwp' => $indukToko->npwp,
            'no_rekening' => $indukToko->no_rekening,
            'nama_bank' => $indukToko->nama_bank,
            'volume' => 1,
            'satuan' => $totalGrup,
            'pph_persen' => 0,
            'ppn_rp' => 0,
            'pph_rp' => 0,
            'sspd_rp' => 0,
            'admin_rp' => 0,
            'urutan' => $this->urutanBerikutnya($sekolahId, $kunci),
            'selesai' => $selesai,
          ]);
        }
      }

      // Saklar grup menyamakan penanda selesai semua
      // penerima grup (termasuk snapshot toko yang baru
      // ditetapkan di atas).
      BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunci)
        ->update(['selesai' => $selesai]);

      return $meta;
    });

    $penerimaGrup = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('urutan')
      ->orderBy('id')
      ->get();
    $tokoTerpasang = $penerimaGrup->first(fn(BosSpjPenerima $p) => ($p->jenis ?? 'orang') === 'toko');
    $statusGrup = $this->statusTampilGrup($sekolahId, $kunci);

    return response()->json([
      'success' => true,
      'message' => 'Keterangan SIPLah diperbarui.',
      'status' => $meta->status,
      'nomor_va' => $meta->nomor_va,
      'status_tampil' => $statusGrup['status_tampil'],
      'jumlah_penerima' => $statusGrup['jumlah_penerima'],
      'jumlah_selesai' => $statusGrup['jumlah_selesai'],
      'nama_penerima' => $penerimaGrup->pluck('nama')->all(),
      'toko_penerima' => $tokoTerpasang ? [
        'id' => $tokoTerpasang->id,
        'penerima_id' => $tokoTerpasang->penerima_id,
        'nama' => $tokoTerpasang->nama,
      ] : null,
    ]);
  }

  // ── SPJ Grup Manual (gabung / pecah nota) ────────────
  //
  // Pengelompokan manual menimpa pengelompokan bawaan
  // ARKAS lewat tabel bos_spj_grup_manual +
  // bos_spj_grup_anggota (kunci grup "manual:{id}").
  // Data cermin ARKAS tidak pernah diubah; membatalkan
  // grup manual mengembalikan baris-barisnya ke
  // pengelompokan nota / nomor bukti seperti semula.

  /**
   * Simpan / hapus nama uraian BKU satu baris: nama
   * khusus item itu sendiri yang diedit dari BKU
   * (pensil per item di modal isi grup / pensil baris
   * tunggal di tabel). Nama terisi → updateOrCreate;
   * nama kosong → catatan nama dihapus (tampilan
   * kembali ke alias teks / uraian asli). Konteks
   * sekolah selalu dari baris BKU di URL. Respons
   * membawa nama tampil efektif baris itu (nama baris
   * → alias teks → uraian asli) agar tampilan bisa
   * disegarkan tanpa muat ulang.
   */
  public function namaBarisUbah(Request $request, int $id)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    $baris = $sekolahId
      ? BosKasUmum::where('id', $id)
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->whereIn('id_ref_bku', self::JENIS_BELANJA)
        ->first()
      : null;
    if (!$baris) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }

    $validated = $request->validate([
      'nama' => ['nullable', 'string', 'max:255'],
    ]);
    $nama = isset($validated['nama']) ? trim((string) $validated['nama']) : '';

    if ($nama === '') {
      BosSpjNamaBaris::where('sekolah_id', $sekolahId)
        ->where('bos_kas_umum_id', $id)
        ->delete();
      $tersimpan = null;
    } else {
      $tersimpan = BosSpjNamaBaris::updateOrCreate(
        ['sekolah_id' => $sekolahId, 'bos_kas_umum_id' => $id],
        ['nama' => $nama]
      )->nama;
    }

    $petaAliasBaris = $this->petaAlias($sekolahId, [$baris->uraian]);
    $namaTampil = $tersimpan ?? ($petaAliasBaris[$baris->uraian] ?? $baris->uraian);

    return response()->json([
      'success' => true,
      'message' => $tersimpan ? 'Nama uraian BKU tersimpan.' : 'Nama uraian BKU dihapus.',
      'nama' => $tersimpan,
      'nama_tampil' => $namaTampil,
    ]);
  }

  /**
   * Peta kode & nama kegiatan per baris BKU lewat
   * rantai RAPBS: baris BKU -> periode RAPBS
   * (id_rapbs_periode) -> baris RAPBS
   * (id_rapbs_arkas) -> ref kode (id_ref_kode),
   * pola realisasi Kertas Kerja. Join ref kode
   * SENGAJA tanpa syarat tahun: varian ref_kode
   * per id_ref_kode berbagi id_kode & uraian_kode
   * yang sama, tetapi tahun variannya tidak
   * mencakup semua tahun anggaran baris RAPBS
   * (terverifikasi dari data asli 2026-11-28:
   * dengan syarat tahun, sebagian baris anggaran
   * — honor 0013, ATK 0024 — kegiatannya tidak
   * ketemu). Baris tanpa hubungan periode (mis.
   * saldo awal) tidak punya kegiatan.
   *
   * @param  array<int>  $ids
   * @return array<int, array{kode: string, nama: ?string}>
   */
  private function petaKegiatanPerBaris(int $sekolahId, array $ids): array
  {
    $peta = [];
    $ids = array_values(array_unique(array_filter($ids)));
    if (!$ids) {
      return $peta;
    }

    $refKodeKegiatan = BosRefKode::query()
      ->select('id_ref_kode')
      ->selectRaw('MIN(id_kode) as id_kode, MIN(uraian_kode) as uraian_kode')
      ->groupBy('id_ref_kode');
    $barisKegiatan = BosKasUmum::query()
      ->from('bos_kas_umum')
      ->join('bos_rapbs_periode', function ($j) {
        $j->on('bos_rapbs_periode.id_arkas', '=', 'bos_kas_umum.id_rapbs_periode')
          ->on('bos_rapbs_periode.sekolah_id', '=', 'bos_kas_umum.sekolah_id');
      })
      ->join('bos_rapbs', function ($j) {
        $j->on('bos_rapbs.id_arkas', '=', 'bos_rapbs_periode.id_rapbs_arkas')
          ->on('bos_rapbs.sekolah_id', '=', 'bos_rapbs_periode.sekolah_id');
      })
      ->leftJoinSub($refKodeKegiatan, 'ref_kode_kegiatan', function ($j) {
        $j->on('ref_kode_kegiatan.id_ref_kode', '=', 'bos_rapbs.id_ref_kode');
      })
      ->where('bos_kas_umum.sekolah_id', $sekolahId)
      ->whereIn('bos_kas_umum.id', $ids)
      ->where('bos_rapbs.soft_delete', false)
      ->get([
        'bos_kas_umum.id as kas_id',
        'ref_kode_kegiatan.id_kode as kode_kegiatan',
        'ref_kode_kegiatan.uraian_kode as nama_kegiatan',
      ]);
    foreach ($barisKegiatan as $bk) {
      if ($bk->kode_kegiatan !== null && $bk->kode_kegiatan !== '') {
        $peta[$bk->kas_id] = [
          'kode' => $bk->kode_kegiatan,
          'nama' => $bk->nama_kegiatan,
        ];
      }
    }

    return $peta;
  }

  /** Isi satu grup transaksi BKU (modal isi grup & modal pecah di halaman BKU). */
  public function grupAnggota(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grup, 'baris' => $barisKonteks] = $konteks;

    $manual = str_starts_with($kunci, 'manual:');
    $grupManualId = $manual ? (int) substr($kunci, 7) : null;
    $gm = $grupManualId
      ? BosSpjGrupManual::where('sekolah_id', $sekolahId)->find($grupManualId)
      : null;

    $jenis = null;
    if ($manual) {
      $kunciAsal = collect($grup)->map(fn($r) => $this->kunciGrupKwitansi($r))->unique();
      $jenis = $kunciAsal->count() > 1 ? 'gabungan' : 'pecahan';
    }

    // Nama rekening per baris: ref rekening dipilih
    // menurut kode + tahun transaksi baris (satu kode
    // punya nama per tahun di ref ARKAS) — pola yang sama
    // dengan subquery nama_rekening di bku(). Bila kode
    // tidak punya varian untuk tahun transaksinya, nama
    // dari tahun lain dipakai sebagai cadangan (nama
    // satu kode sama antar tahun) agar nama rekening
    // anggota grup tidak kosong.
    $kodeUnik = collect($grup)->pluck('kode_rekening')->filter()->unique()->values();
    $namaPerKodeTahun = [];
    $namaPerKode = [];
    if ($kodeUnik->isNotEmpty()) {
      $refRekening = BosRefRekening::whereIn('kode_rekening', $kodeUnik)
        ->get(['kode_rekening', 'nama_rekening', 'tahun']);
      foreach ($refRekening as $r) {
        $namaPerKodeTahun[$r->kode_rekening . '|' . $r->tahun] = $r->nama_rekening;
        $namaPerKode[$r->kode_rekening] ??= $r->nama_rekening;
      }
    }

    // Alias teks ikut dikirim sebagai cadangan tampilan
    // (nama tampilan grup kosong -> alias -> uraian
    // asli); mengedit alias tetap hanya dari Kertas
    // Kerja. Nama uraian BKU per baris (nama khusus
    // item itu sendiri, diedit dari BKU) adalah lapisan
    // paling spesifik untuk tampilan tiap item.
    $petaAliasGrup = $this->petaAlias($sekolahId, collect($grup)->pluck('uraian'));
    $petaNamaBarisGrup = $this->petaNamaBaris($sekolahId, collect($grup)->pluck('id'));
    $petaKegiatanGrup = $this->petaKegiatanPerBaris($sekolahId, collect($grup)->pluck('id')->all());

    $baris = [];
    foreach ($grup as $r) {
      // Harga satuan tidak disimpan ARKAS pada baris
      // BKU — diturunkan dari nominal dibagi volume.
      $volumeBaris = (float) ($r->volume ?? 0);
      $baris[] = [
        'id' => $r->id,
        'tanggal' => $r->tanggal_transaksi?->format('d-m-Y'),
        'no_bukti' => $r->no_bukti,
        'uraian' => $r->uraian,
        'nama_baris' => $petaNamaBarisGrup[$r->id] ?? null,
        'alias' => $petaAliasGrup[$r->uraian] ?? null,
        'kode_rekening' => $r->kode_rekening,
        'nama_rekening' => $r->kode_rekening
          ? ($namaPerKodeTahun[$r->kode_rekening . '|' . $r->tanggal_transaksi?->format('Y')]
            ?? $namaPerKode[$r->kode_rekening]
            ?? null)
          : null,
        'kode_kegiatan' => $petaKegiatanGrup[$r->id]['kode'] ?? null,
        'nama_kegiatan' => $petaKegiatanGrup[$r->id]['nama'] ?? null,
        'volume' => $volumeBaris,
        'harga_satuan' => $volumeBaris > 0 ? round((float) $r->saldo / $volumeBaris, 2) : 0.0,
        'nominal' => (float) $r->saldo,
      ];
    }

    // Meta grup (status & nomor VA) + penanda SIPLah dari
    // nota grup: modal isi grup memakai ini untuk isian
    // VA grup SIPLah (VA tidak tercatat di ARKAS).
    $metaGrup = BosSpjGrup::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    $barisNota = collect($grup)->first(fn($r) => !empty($r->id_kas_nota));
    $notaGrup = $barisNota
      ? BosKasNota::where('id_arkas', $barisNota->id_kas_nota)
        ->where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->first()
      : null;

    // Status tampil grup: diturunkan dari penanda
    // selesai penerima bila grup punya penerima.
    $statusGrup = $this->statusTampilGrup($sekolahId, $kunci);

    // Penerima grup untuk modal SIPLah cepat: nama-nama
    // penerima (menyegarkan kolom Toko/Penerima sesudah
    // simpan), snapshot toko yang sedang terpasang, dan
    // daftar induk toko sekolah ini sebagai pilihan.
    // Daftar toko hanya dikirim untuk grup SIPLah agar
    // modal isi grup / pecah nota tidak ikut memuatnya.
    $penerimaGrup = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('urutan')
      ->orderBy('id')
      ->get();
    $tokoTerpasang = $penerimaGrup->first(fn(BosSpjPenerima $p) => ($p->jenis ?? 'orang') === 'toko');
    $siplahGrup = $this->statusSiplahBaris($sekolahId, $grup)['semua_siplah'];
    $daftarToko = $siplahGrup
      ? Penerima::where('sekolah_id', $sekolahId)
        ->where('jenis', 'toko')
        ->orderBy('nama')
        ->get()
        ->map(fn(Penerima $p) => [
          'id' => $p->id,
          'nama' => $p->nama,
          'pemilik' => $p->pemilik,
        ])
        ->all()
      : [];

    return response()->json([
      'grup' => [
        'kunci' => $kunci,
        'manual' => $manual,
        'grup_manual_id' => $grupManualId,
        'nama_alias' => $gm?->nama,
        'jenis' => $jenis,
        'total' => array_sum(array_map(fn($r) => (float) $r->saldo, $grup)),
        'jumlah_baris' => count($grup),
        'baris_id' => $barisKonteks->id,
        'siplah' => $siplahGrup,
        'nama' => $metaGrup?->nama,
        'status' => $metaGrup?->status ?? 'belum',
        'nomor_va' => $metaGrup?->nomor_va,
        'status_tampil' => $statusGrup['status_tampil'],
        'jumlah_penerima' => $statusGrup['jumlah_penerima'],
        'jumlah_selesai' => $statusGrup['jumlah_selesai'],
        'nama_toko_nota' => $notaGrup?->nama_toko,
        'nama_penerima' => $penerimaGrup->pluck('nama')->all(),
        'toko_penerima' => $tokoTerpasang ? [
          'id' => $tokoTerpasang->id,
          'penerima_id' => $tokoTerpasang->penerima_id,
          'nama' => $tokoTerpasang->nama,
        ] : null,
        'daftar_toko' => $daftarToko,
      ],
      'bisa_tulis' => $this->bisaTulisAlias(),
      'bisa_status' => $this->bisaUbahStatus(),
      'baris' => $baris,
    ]);
  }

  // ── Bukti lampiran grup BKU ────────────────────────
  //
  // Satu grup transaksi boleh melampirkan banyak berkas
  // bukti (foto nota, bukti transfer, foto barang, PDF),
  // paling banyak MAKS_BUKTI_PER_GRUP berkas. Yang
  // tersimpan satu berkas maks 1 MB: foto dikecilkan
  // JavaScript sebelum dikirim, dan yang datang masih
  // di atas 1 MB (JavaScript gagal/browser lama)
  // dikecilkan lagi di sini sebagai pengaman — diterima
  // sampai 10 MB karena foto HP umumnya 4–10 MB. PDF
  // disimpan apa adanya maks 1 MB. Berkas disimpan
  // di disk privat (storage/app/private/bukti-bku/...)
  // dan hanya dibuka lewat buktiLihat() berlogin dengan
  // pemeriksaan sekolah aktif — orang luar dan sekolah
  // lain tidak bisa membukanya. Unggah/hapus hanya
  // Admin, Operator Sekolah & Bendahara (rute +
  // pemeriksaan di sini); Kepala Sekolah hanya melihat.

  /** Bentuk array satu berkas bukti untuk respons JSON modal. */
  private function buktiKeArray(BosSpjBukti $bukti): array
  {
    return [
      'id' => $bukti->id,
      'nama_asli' => $bukti->nama_asli,
      'mime' => $bukti->mime,
      'ukuran' => (int) $bukti->ukuran,
      'diunggah_pada' => $bukti->created_at?->format('d-m-Y H:i'),
      'url_lihat' => route('kelola-bos.bku.bukti.lihat', $bukti->id),
    ];
  }

  /** Daftar bukti satu grup, urut unggah. */
  private function daftarBuktiGrup(int $sekolahId, string $kunci): array
  {
    return BosSpjBukti::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->orderBy('id')
      ->get()
      ->map(fn(BosSpjBukti $bukti) => $this->buktiKeArray($bukti))
      ->all();
  }

  /** Data modal bukti: ringkasan grup + daftar berkasnya. */
  public function buktiData(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'baris' => $baris, 'kunci' => $kunci, 'grup' => $grup] = $konteks;

    $ringkas = $this->dataKwitansi($sekolahId, $grup, 0);

    return response()->json([
      'grup' => [
        'kunci' => $kunci,
        'baris_id' => $baris->id,
        'no_bukti' => $ringkas['no_bukti'],
        'uraian' => $ringkas['uraian'],
        'tanggal' => $ringkas['tanggal'],
        'total' => $ringkas['total'],
      ],
      'bukti' => $this->daftarBuktiGrup($sekolahId, $kunci),
      'maks_berkas' => self::MAKS_BUKTI_PER_GRUP,
      'bisa_kelola' => $this->bisaUbahStatus(),
    ]);
  }

  /** Unggah satu/lebih berkas bukti ke grup baris BKU ini. */
  public function buktiUnggah(Request $request, int $id)
  {
    if (!$this->bisaUbahStatus()) {
      return response()->json(['message' => 'Anda tidak berhak mengunggah bukti.'], 403);
    }

    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    // Ukuran tidak divalidasi di sini: batasnya beda
    // antara foto (diterima maks 10 MB, dikecilkan sampai
    // tersimpan maks 1 MB) dan PDF (maks 1 MB apa
    // adanya), dan penolakannya harus menyebut nama
    // berkasnya — diperiksa manual di bawah.
    $request->validate([
      'berkas' => ['required', 'array', 'min:1'],
      'berkas.*' => [
        'file',
        'mimes:jpg,jpeg,png,pdf',
      ],
    ], [
      'berkas.required' => 'Pilih dulu berkas buktinya.',
      'berkas.*.mimes' => 'Berkas bukti harus foto JPG/PNG atau PDF.',
    ]);

    $berkas = $request->file('berkas');
    $sudahAda = BosSpjBukti::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->count();
    if ($sudahAda + count($berkas) > self::MAKS_BUKTI_PER_GRUP) {
      return response()->json([
        'message' => 'Satu grup paling banyak ' . self::MAKS_BUKTI_PER_GRUP
          . ' berkas bukti. Grup ini sudah punya ' . $sudahAda
          . ' berkas, jadi hanya bisa ditambah '
          . max(0, self::MAKS_BUKTI_PER_GRUP - $sudahAda) . ' lagi.',
      ], 422);
    }

    // Proses dan periksa SEMUA berkas dulu sebelum
    // menyimpan satu pun, supaya penolakan satu berkas
    // tidak meninggalkan unggahan sebagian.
    $maksSimpan = self::MAKS_SIMPAN_BUKTI_KB * 1024;
    $maksTerimaFoto = self::MAKS_TERIMA_FOTO_BUKTI_KB * 1024;
    $siapSimpan = [];
    foreach ($berkas as $file) {
      $namaAsli = $file->getClientOriginalName();
      $mime = (string) $file->getMimeType();
      $ukuranAsli = (int) $file->getSize();
      $isi = null;
      // Ekstensi tersimpan dari MIME isi berkas yang sudah
      // terverifikasi, bukan dari nama kiriman.
      $ekstensi = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
      ][$mime] ?? null;

      if ($mime === 'application/pdf') {
        // PDF disimpan apa adanya, maks 1 MB.
        if ($ukuranAsli > $maksSimpan) {
          return response()->json([
            'message' => '"' . $namaAsli . '" terlalu besar. PDF paling besar 1 MB. '
              . 'Kecilkan dulu berkasnya, lalu unggah lagi.',
          ], 422);
        }
      } elseif (str_starts_with($mime, 'image/')) {
        // Pengaman server: foto yang datang masih di
        // atas 1 MB (JavaScript gagal mengecilkan atau
        // browser lama) diterima sampai 10 MB, lalu
        // dikecilkan memakai kompresor yang sama dengan
        // foto siswa/PTK sampai hasil tersimpan maks
        // 1 MB. Batas tersimpan tidak boleh jebol.
        if ($ukuranAsli > $maksTerimaFoto) {
          return response()->json([
            'message' => '"' . $namaAsli . '" terlalu besar. Foto paling besar 10 MB. '
              . 'Kecilkan dulu berkasnya, lalu unggah lagi.',
          ], 422);
        }

        $hasil = null;
        foreach ([[1600, 82], [1280, 75], [1024, 70]] as [$maksSisi, $kualitas]) {
          $coba = KompresGambar::kompresBerkas($file->getRealPath(), $maksSisi, $kualitas);
          if ($coba === null) {
            break;
          }
          if (strlen($coba[0]) <= $maksSimpan) {
            $hasil = $coba;
            break;
          }
        }

        if ($hasil !== null && !($ukuranAsli <= $maksSimpan && strlen($hasil[0]) >= $ukuranAsli)) {
          // Hasil kecil dipakai, kecuali foto asli sudah
          // maks 1 MB dan hasil kompresnya tidak lebih
          // kecil — yang asli disimpan apa adanya.
          [$isi, $ekstensi] = $hasil;
          $mime = 'image/jpeg';
        } elseif ($ukuranAsli > $maksSimpan) {
          // Tetap di atas 1 MB sesudah dicoba lebih kuat,
          // atau GD gagal memproses foto besar ini.
          return response()->json([
            'message' => '"' . $namaAsli . '" tidak bisa dikecilkan sampai 1 MB. '
              . 'Kecilkan dulu berkasnya, lalu unggah lagi.',
          ], 422);
        }
      } else {
        return response()->json([
          'message' => '"' . $namaAsli . '" harus foto JPG/PNG atau PDF.',
        ], 422);
      }

      if ($ekstensi === null) {
        return response()->json([
          'message' => '"' . $namaAsli . '" harus foto JPG/PNG atau PDF.',
        ], 422);
      }

      $siapSimpan[] = [
        'file' => $file,
        'nama_asli' => $namaAsli,
        'isi' => $isi,
        'ekstensi' => $ekstensi,
        'mime' => $mime,
        'ukuran' => $isi !== null ? strlen($isi) : $ukuranAsli,
      ];
    }

    foreach ($siapSimpan as $siap) {
      $namaSimpan = Str::uuid()->toString() . '.' . $siap['ekstensi'];
      $folder = 'bukti-bku/' . $sekolahId;
      if ($siap['isi'] !== null) {
        $path = $folder . '/' . $namaSimpan;
        Storage::disk('local')->put($path, $siap['isi']);
      } else {
        $path = $siap['file']->storeAs($folder, $namaSimpan, 'local');
      }

      BosSpjBukti::create([
        'sekolah_id' => $sekolahId,
        'grup_kunci' => $kunci,
        'nama_asli' => $siap['nama_asli'],
        'path' => $path,
        'mime' => $siap['mime'],
        'ukuran' => $siap['ukuran'],
        'diunggah_oleh' => Auth::id(),
      ]);
    }

    return response()->json([
      'success' => true,
      'message' => count($berkas) . ' berkas bukti terunggah.',
      'bukti' => $this->daftarBuktiGrup($sekolahId, $kunci),
    ]);
  }

  /**
   * Buka satu berkas bukti di peramban. Hanya pengguna
   * berlogin yang sekolah aktifnya sama dengan sekolah
   * pemilik bukti (Admin mengikuti sekolah terpilihnya,
   * sama seperti halaman BKU).
   */
  public function buktiLihat(Request $request, int $buktiId)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    $bukti = $sekolahId
      ? BosSpjBukti::where('sekolah_id', $sekolahId)->find($buktiId)
      : null;
    abort_unless($bukti, 404);
    abort_unless(Storage::disk('local')->exists($bukti->path), 404);

    return Storage::disk('local')->response($bukti->path, $bukti->nama_asli, ['X-Content-Type-Options' => 'nosniff']);
  }

  /** Hapus satu berkas bukti (berkas + catatannya). */
  public function buktiHapus(Request $request, int $id, int $buktiId)
  {
    if (!$this->bisaUbahStatus()) {
      return response()->json(['message' => 'Anda tidak berhak menghapus bukti.'], 403);
    }

    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    $bukti = BosSpjBukti::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->find($buktiId);
    if (!$bukti) {
      return response()->json(['message' => 'Berkas bukti tidak ditemukan pada grup ini.'], 404);
    }

    Storage::disk('local')->delete($bukti->path);
    $bukti->delete();

    return response()->json([
      'success' => true,
      'message' => 'Berkas bukti dihapus.',
      'bukti' => $this->daftarBuktiGrup($sekolahId, $kunci),
    ]);
  }

  /**
   * Klasifikasi SIPLah sekumpulan baris belanja: baris
   * ber-nota SIPLah, baris biasa (nota bukan SIPLah,
   * nota tidak ditemukan, atau tanpa nota), dan apakah
   * seluruhnya SIPLah. Satu pembelian SIPLah bisa pecah
   * menjadi beberapa nota ARKAS (per rekening) dengan
   * satu VA, jadi grup SIPLah gabungan adalah grup yang
   * semua barisnya ber-nota SIPLah.
   *
   * @param array<int, BosKasUmum> $baris
   * @return array{ada_siplah: bool, ada_biasa: bool, semua_siplah: bool}
   */
  private function statusSiplahBaris(int $sekolahId, array $baris): array
  {
    $notaIds = collect($baris)->pluck('id_kas_nota')->filter()->unique()->values();
    $notaSiplah = $notaIds->isEmpty()
      ? collect()
      : BosKasNota::where('sekolah_id', $sekolahId)
        ->where('soft_delete', false)
        ->whereIn('id_arkas', $notaIds)
        ->where('is_beli_di_siplah', true)
        ->pluck('id_arkas')
        ->flip();
    $adaSiplah = false;
    $adaBiasa = false;
    foreach ($baris as $r) {
      if (!empty($r->id_kas_nota) && $notaSiplah->has($r->id_kas_nota)) {
        $adaSiplah = true;
      } else {
        $adaBiasa = true;
      }
    }

    return [
      'ada_siplah' => $adaSiplah,
      'ada_biasa' => $adaBiasa,
      'semua_siplah' => $adaSiplah && !$adaBiasa,
    ];
  }

  /**
   * Gabung beberapa grup transaksi BKU menjadi satu grup
   * manual bernama alias. Seluruh anggota tiap grup yang
   * tersentuh pilihan ikut digabung (ekspansi grup utuh).
   * Penerima grup-grup asal digabung berurutan mengikuti
   * urutan grup sumber; meta digabung: status 'selesai'
   * hanya bila semua asal selesai, nomor VA dipertahankan
   * hanya bila unik, kategori manual hanya bila semua
   * asal sama.
   *
   * Nota SIPLah boleh digabung dengan nota SIPLah lain
   * (satu pembelian marketplace yang di ARKAS pecah per
   * rekening, satu VA): hasilnya satu grup dengan satu
   * VA, satu toko penerima, satu status. Nota SIPLah
   * tidak boleh digabung dengan belanja biasa, dan
   * gabungan ditolak bila nota-nota asal membawa nomor
   * VA atau toko penerima yang berbeda — tidak ada yang
   * ditimpa diam-diam.
   */
  public function grupManualGabung(Request $request)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return response()->json(['message' => 'Konteks sekolah tidak ditemukan.'], 404);
    }

    $validated = $request->validate([
      'nama' => 'required|string|max:120',
      'baris_ids' => 'required|array|min:1',
      'baris_ids.*' => 'integer',
    ]);

    $idsUnik = collect($validated['baris_ids'])->map(fn($i) => (int) $i)->unique()->values();
    $terpilih = BosKasUmum::where('sekolah_id', $sekolahId)
      ->where('soft_delete', false)
      ->whereIn('id_ref_bku', self::JENIS_BELANJA)
      ->whereIn('id', $idsUnik)
      ->get();
    if ($terpilih->count() !== $idsUnik->count()) {
      return response()->json(['message' => 'Sebagian baris tidak ditemukan / bukan baris belanja.'], 422);
    }

    // Ekspansi grup utuh: tiap baris terpilih mewakili
    // SELURUH grup efektifnya (nota / bukti / baris /
    // grup manual).
    $petaTerpilih = $this->petaGrupManual($sekolahId, $terpilih->pluck('id')->all());
    $wakilSumber = [];
    foreach ($terpilih as $b) {
      $wakilSumber[$this->kunciGrupKwitansi($b, $petaTerpilih)] = $b;
    }
    if (count($wakilSumber) < 2) {
      return response()->json(['message' => 'Pilih baris dari minimal dua nota/grup berbeda untuk digabung.'], 422);
    }
    $grupSumber = []; // kunci => baris-baris grup itu
    $semua = [];      // id => baris (unik)
    foreach ($wakilSumber as $kunci => $wakil) {
      $rows = $this->barisGrupKwitansi($sekolahId, $wakil, $kunci);
      $grupSumber[$kunci] = $rows;
      foreach ($rows as $r) {
        $semua[$r->id] = $r;
      }
    }
    $semua = array_values($semua);

    // Nota SIPLah hanya boleh digabung dengan nota
    // SIPLah lain: satu pembelian marketplace yang di
    // ARKAS pecah per rekening menjadi satu grup satu
    // VA. Campuran SIPLah dan belanja biasa ditolak,
    // karena pajak SIPLah diselesaikan marketplace dan
    // keterangan VA/toko/statusnya akan campur. Dicek
    // pada seluruh baris hasil ekspansi, bukan hanya
    // yang terpilih.
    $statusSiplah = $this->statusSiplahBaris($sekolahId, $semua);
    if ($statusSiplah['ada_siplah'] && $statusSiplah['ada_biasa']) {
      return response()->json(['message' => 'Nota SIPLah tidak bisa digabung dengan belanja biasa — gabungkan hanya sesama nota SIPLah (satu pembelian marketplace, satu VA), atau sesama belanja biasa.'], 422);
    }
    $grupSiplah = $statusSiplah['semua_siplah'];
    if ($grupSiplah) {
      // VA dan toko yang sudah terisi pada nota asal
      // tidak boleh hilang atau tertimpa diam-diam:
      // bila nota-nota asal membawa VA berbeda atau
      // toko penerima berbeda, gabungan ditolak dan
      // operator menyamakannya dulu lewat lencana
      // SIPLah tiap nota.
      $vaAsal = BosSpjGrup::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_keys($grupSumber))
        ->pluck('nomor_va')
        ->map(fn($v) => trim((string) $v))
        ->filter(fn($v) => $v !== '')
        ->unique()
        ->values();
      if ($vaAsal->count() > 1) {
        return response()->json(['message' => 'Nota-nota SIPLah ini membawa nomor VA berbeda (' . $vaAsal->implode(', ') . ') — samakan dulu nomor VA-nya lewat lencana SIPLah tiap nota, baru digabung.'], 422);
      }
      $tokoAsal = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_keys($grupSumber))
        ->where('jenis', 'toko')
        ->get()
        ->unique(fn(BosSpjPenerima $p) => $p->penerima_id
          ? 'id:' . $p->penerima_id
          : 'nama:' . mb_strtolower(trim((string) $p->nama)));
      if ($tokoAsal->count() > 1) {
        return response()->json(['message' => 'Nota-nota SIPLah ini membawa toko penerima berbeda (' . $tokoAsal->pluck('nama')->implode(', ') . ') — samakan dulu toko penerimanya lewat lencana SIPLah tiap nota, baru digabung.'], 422);
      }
    }

    // Satu tahun anggaran + satu sumber dana: tanda tangan
    // dari pemetaan anggaran tiap baris; baris tanpa
    // pemetaan memakai tahun tanggal transaksinya dengan
    // sumber kosong.
    $anggaranIds = collect($semua)->pluck('id_anggaran_arkas')->filter()->unique()->values();
    $petaAnggaran = $anggaranIds->isEmpty()
      ? collect()
      : BosAnggaran::where('sekolah_id', $sekolahId)
        ->whereIn('id_arkas', $anggaranIds)
        ->get()
        ->keyBy('id_arkas');
    $tandaTangan = [];
    foreach ($semua as $r) {
      $ag = !empty($r->id_anggaran_arkas) ? $petaAnggaran->get($r->id_anggaran_arkas) : null;
      $tandaTangan[] = $ag
        ? $ag->tahun_anggaran . '|' . $ag->id_ref_sumber_dana
        : ($r->tanggal_transaksi?->format('Y') ?? '') . '|';
    }
    if (count(array_unique($tandaTangan)) > 1) {
      return response()->json(['message' => 'Hanya transaksi satu tahun anggaran dan satu sumber dana yang bisa digabung.'], 422);
    }

    $nama = trim($validated['nama']);

    $hasil = \Illuminate\Support\Facades\DB::transaction(function () use ($sekolahId, $nama, $grupSumber, $semua, $grupSiplah) {
      // Status selesai gabungan hanya menyala bila
      // SEMUA grup asal selesai menurut status
      // turunannya: grup berpenerima semua penerimanya
      // selesai, grup tanpa penerima status metanya
      // selesai. Nota yang belum disentuh (tanpa
      // penerima dan tanpa meta) berarti belum
      // selesai, walau nota lain sudah selesai —
      // sebelumnya snapshot toko nota yang selesai
      // saja yang dinilai, sehingga gabungan tampil
      // Selesai padahal satu nota belum selesai.
      $metas = BosSpjGrup::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_keys($grupSumber))
        ->get()
        ->keyBy('grup_kunci');
      $semuaAsalSelesai = true;
      foreach (array_keys($grupSumber) as $kunciSumber) {
        $jumlahPenerimaAsal = BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->count();
        if ($jumlahPenerimaAsal > 0) {
          $jumlahSelesaiAsal = BosSpjPenerima::where('sekolah_id', $sekolahId)
            ->where('grup_kunci', $kunciSumber)
            ->where('selesai', true)
            ->count();
          $asalSelesai = $jumlahSelesaiAsal >= $jumlahPenerimaAsal;
        } else {
          $asalSelesai = ($metas->get($kunciSumber)?->status ?? 'belum') === 'selesai';
        }
        if (!$asalSelesai) {
          $semuaAsalSelesai = false;
          break;
        }
      }

      $gm = BosSpjGrupManual::create(['sekolah_id' => $sekolahId, 'nama' => $nama]);
      $kunciBaru = $gm->kunci();

      // Penerima digabung: urutan mengikuti urutan grup
      // sumber (tanggal awal grup), di dalam grup urutan
      // aslinya; nomor urut ditulis ulang 1..n.
      $urutan = 0;
      foreach (array_keys($this->urutkanGrupKwitansi($grupSumber)) as $kunciSumber) {
        $penerimaSumber = BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->orderBy('urutan')
          ->orderBy('id')
          ->get();
        foreach ($penerimaSumber as $p) {
          $p->grup_kunci = $kunciBaru;
          $p->urutan = ++$urutan;
          $p->save();
        }
      }

      // Grup SIPLah gabungan hanya punya satu toko
      // penerima: snapshot toko yang sama dari beberapa
      // nota asal dilebur menjadi satu, nilainya total
      // grup gabungan (snapshot SIPLah memang volume 1
      // kali total grupnya), dan penanda selesainya
      // hanya menyala bila semua grup asal selesai —
      // nota belum disentuh tanpa snapshot ikut
      // menahan. Toko berbeda sudah ditolak sebelum
      // transaksi.
      if ($grupSiplah) {
        $snapshotToko = BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciBaru)
          ->where('jenis', 'toko')
          ->orderBy('urutan')
          ->orderBy('id')
          ->get();
        if ($snapshotToko->isNotEmpty()) {
          $tokoTetap = $snapshotToko->first();
          $tokoTetap->volume = 1;
          $tokoTetap->satuan = array_sum(array_map(fn($r) => (float) $r->saldo, $semua));
          $tokoTetap->selesai = $semuaAsalSelesai;
          $tokoTetap->save();
          foreach ($snapshotToko->slice(1) as $tokoLain) {
            $tokoLain->delete();
          }
        } elseif (!$semuaAsalSelesai) {
          // Belum ada snapshot toko, tetapi penerima
          // asal sebagian sudah selesai dan nota lain
          // belum: tanpa penanda belum pada penerima,
          // status turunan gabungan menyala Selesai
          // padahal satu nota belum selesai. Penanda
          // penerima gabungan dimatikan; selesai
          // gabungan diatur lagi lewat saklar
          // Keterangan SIPLah.
          BosSpjPenerima::where('sekolah_id', $sekolahId)
            ->where('grup_kunci', $kunciBaru)
            ->update(['selesai' => false]);
        }
      }

      // Bukti lampiran grup-grup asal ikut pindah ke
      // grup gabungan agar tidak hilang. Jumlahnya bisa
      // melewati batas unggah bila asal-usulnya banyak;
      // unggah baru ditolak sampai jumlahnya turun.
      BosSpjBukti::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_keys($grupSumber))
        ->update(['grup_kunci' => $kunciBaru]);
      $this->pindahIsianRekonPajak(
        $sekolahId,
        array_keys($grupSumber),
        $kunciBaru
      );

      // Meta digabung menurut aturan di docblock
      // method. Statusnya mengikuti status turunan
      // semua grup asal yang dihitung di awal
      // transaksi, bukan status meta asal saja: grup
      // asal berpenerima bisa sudah selesai lewat
      // penanda penerimanya walau metanya belum.
      $statusBaru = $semuaAsalSelesai ? 'selesai' : 'belum';
      $vaUnik = $metas->map(fn($m) => $m->nomor_va)
        ->filter(fn($v) => $v !== null && trim((string) $v) !== '')
        ->unique()
        ->values();
      $vaBaru = $vaUnik->count() === 1 ? $vaUnik->first() : null;
      $katNilai = [];
      foreach (array_keys($grupSumber) as $kunciSumber) {
        $katNilai[] = $metas->get($kunciSumber)?->kategori;
      }
      $kategoriBaru = count(array_unique($katNilai, SORT_REGULAR)) === 1 ? $katNilai[0] : null;
      if ($statusBaru !== 'belum' || $vaBaru !== null || $kategoriBaru !== null) {
        BosSpjGrup::updateOrCreate(
          ['sekolah_id' => $sekolahId, 'grup_kunci' => $kunciBaru],
          ['status' => $statusBaru, 'nomor_va' => $vaBaru, 'kategori' => $kategoriBaru]
        );
      }
      BosSpjGrup::where('sekolah_id', $sekolahId)
        ->whereIn('grup_kunci', array_keys($grupSumber))
        ->delete();

      // Keanggotaan: lepas semua baris gabungan dari grup
      // manual lamanya, lalu daftarkan ke grup baru. Grup
      // manual lama yang menjadi kosong dihapus.
      $grupManualLama = collect(array_keys($grupSumber))
        ->filter(fn($k) => str_starts_with($k, 'manual:'))
        ->map(fn($k) => (int) substr($k, 7))
        ->values();
      BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
        ->whereIn('bos_kas_umum_id', array_map(fn($r) => $r->id, $semua))
        ->delete();
      $sekarang = now();
      $anggotaBaru = [];
      foreach ($semua as $r) {
        $anggotaBaru[] = [
          'grup_manual_id' => $gm->id,
          'sekolah_id' => $sekolahId,
          'bos_kas_umum_id' => $r->id,
          'created_at' => $sekarang,
          'updated_at' => $sekarang,
        ];
      }
      BosSpjGrupAnggota::insert($anggotaBaru);
      foreach ($grupManualLama as $gidLama) {
        $masihAda = BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
          ->where('grup_manual_id', $gidLama)
          ->exists();
        if (!$masihAda) {
          BosSpjGrupManual::where('sekolah_id', $sekolahId)
            ->where('id', $gidLama)
            ->delete();
        }
      }

      return [
        'grup_manual_id' => $gm->id,
        'jumlah_baris' => count($semua),
        'total' => array_sum(array_map(fn($r) => (float) $r->saldo, $semua)),
      ];
    });

    return response()->json([
      'success' => true,
      'message' => 'Grup manual "' . $nama . '" dibuat dari ' . $hasil['jumlah_baris'] . ' baris.',
      'grup_manual_id' => $hasil['grup_manual_id'],
      'jumlah_baris' => $hasil['jumlah_baris'],
      'total' => $hasil['total'],
    ]);
  }

  /**
   * Pecah satu grup transaksi BKU menjadi beberapa grup
   * manual, tiap bagian bernama alias sendiri. Pembagian
   * harus mencakup seluruh baris grup tepat satu kali.
   * Penerima & meta grup sumber diwariskan ke bagian
   * yang memuat baris pertama grup sumber (urut tanggal,
   * id).
   *
   * Grup SIPLah gabungan hanya boleh dipecah per nota
   * utuh (kembali ke nota asalnya): satu nota SIPLah
   * tidak boleh terbelah ke beberapa bagian, karena
   * VA, toko, dan statusnya satu. Saat dipecah, VA,
   * status, dan toko penerima diwariskan ke setiap
   * bagian dengan nilai toko sebesar total bagiannya;
   * penerima orang dan bukti lampiran mengikuti bagian
   * pewaris seperti biasa.
   */
  public function grupManualPecah(Request $request)
  {
    $validated = $request->validate([
      'baris_id' => 'required|integer',
      'bagian' => 'required|array|min:2',
      'bagian.*.nama' => 'required|string|max:120',
      'bagian.*.baris_ids' => 'required|array|min:1',
      'bagian.*.baris_ids.*' => 'integer',
    ]);

    $konteks = $this->konteksGrupPenerima($request, (int) $validated['baris_id']);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunciSumber, 'grup' => $sumber] = $konteks;

    if (count($sumber) < 2) {
      return response()->json(['message' => 'Grup ini hanya berisi satu baris — tidak bisa dipecah.'], 422);
    }

    $idSumber = collect($sumber)->map(fn($r) => (int) $r->id)->sort()->values()->all();
    $idBagian = collect($validated['bagian'])
      ->flatMap(fn($bg) => collect($bg['baris_ids'])->map(fn($i) => (int) $i))
      ->sort()
      ->values()
      ->all();
    if ($idBagian !== $idSumber) {
      return response()->json(['message' => 'Pembagian harus mencakup seluruh baris grup tepat satu kali.'], 422);
    }

    $statusSiplah = $this->statusSiplahBaris($sekolahId, $sumber);
    $grupSiplah = $statusSiplah['semua_siplah'];
    if ($grupSiplah) {
      // Satu nota SIPLah tidak boleh terbelah: tiap nota
      // asal harus utuh dalam satu bagian.
      $notaPerBaris = collect($sumber)->keyBy('id');
      $bagianPerNota = [];
      foreach ($validated['bagian'] as $indeks => $bg) {
        foreach ($bg['baris_ids'] as $bid) {
          $notaId = $notaPerBaris->get((int) $bid)?->id_kas_nota;
          if ($notaId !== null && isset($bagianPerNota[$notaId]) && $bagianPerNota[$notaId] !== $indeks) {
            return response()->json(['message' => 'Grup SIPLah hanya bisa dipecah per nota utuh — baris-baris satu nota SIPLah harus tetap dalam satu bagian, karena nomor VA, toko, dan statusnya satu.'], 422);
          }
          $bagianPerNota[$notaId] = $indeks;
        }
      }
    }

    $idPertama = (int) $sumber[0]->id;
    $bagian = $validated['bagian'];

    $jumlahBagian = \Illuminate\Support\Facades\DB::transaction(function () use ($sekolahId, $kunciSumber, $sumber, $bagian, $idPertama, $grupSiplah) {
      // Lepas keanggotaan lama dulu (bila sumbernya grup
      // manual) agar insert bagian tidak melanggar unik
      // bos_kas_umum_id.
      BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
        ->whereIn('bos_kas_umum_id', array_map(fn($r) => $r->id, $sumber))
        ->delete();

      $kunciPewaris = null;
      $kunciBagian = []; // kunci bagian => total belanja bagian itu
      $saldoPerBaris = collect($sumber)->mapWithKeys(fn($r) => [(int) $r->id => (float) $r->saldo]);
      $sekarang = now();
      foreach ($bagian as $bg) {
        $gm = BosSpjGrupManual::create([
          'sekolah_id' => $sekolahId,
          'nama' => trim($bg['nama']),
        ]);
        $idsBagian = collect($bg['baris_ids'])->map(fn($i) => (int) $i)->all();
        $anggotaBaru = [];
        foreach ($idsBagian as $bid) {
          $anggotaBaru[] = [
            'grup_manual_id' => $gm->id,
            'sekolah_id' => $sekolahId,
            'bos_kas_umum_id' => $bid,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
          ];
        }
        BosSpjGrupAnggota::insert($anggotaBaru);
        $kunciBagian[$gm->kunci()] = array_sum(array_map(fn($bid) => $saldoPerBaris->get($bid, 0.0), $idsBagian));
        if (in_array($idPertama, $idsBagian, true)) {
          $kunciPewaris = $gm->kunci();
        }
      }

      if ($grupSiplah && $kunciPewaris) {
        // Keterangan SIPLah sumber (VA, status, toko)
        // diwariskan ke SETIAP bagian, bukan hanya
        // pewaris, agar tidak ada bagian yang kehilangan
        // VA/tokonya. Nilai snapshot toko tiap bagian
        // sebesar total bagian itu. Penerima orang dan
        // bukti lampiran tetap mengikuti bagian pewaris.
        $metaSumber = BosSpjGrup::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->first();
        $tokoSumber = BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->where('jenis', 'toko')
          ->orderBy('urutan')
          ->orderBy('id')
          ->first();
        foreach ($kunciBagian as $kunciBag => $totalBag) {
          if ($metaSumber) {
            BosSpjGrup::updateOrCreate(
              ['sekolah_id' => $sekolahId, 'grup_kunci' => $kunciBag],
              [
                'status' => $metaSumber->status,
                'nomor_va' => $metaSumber->nomor_va,
                'kategori' => $metaSumber->kategori,
                'nama' => $kunciBag === $kunciPewaris ? $metaSumber->nama : null,
              ]
            );
          }
          if ($tokoSumber) {
            $salinanToko = $tokoSumber->replicate();
            $salinanToko->grup_kunci = $kunciBag;
            $salinanToko->volume = 1;
            $salinanToko->satuan = $totalBag;
            $salinanToko->urutan = $this->urutanBerikutnya($sekolahId, $kunciBag);
            $salinanToko->save();
          }
        }
        BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->where('jenis', '!=', 'toko')
          ->update(['grup_kunci' => $kunciPewaris]);
        BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->delete();
        BosSpjGrup::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->delete();
        BosSpjBukti::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->update(['grup_kunci' => $kunciPewaris]);
        $this->pindahIsianRekonPajak($sekolahId, [$kunciSumber], $kunciPewaris);
      } elseif ($kunciPewaris && $kunciPewaris !== $kunciSumber) {
        // Warisan penerima & meta sumber → bagian pewaris
        // (kunci pewaris selalu kunci manual baru, tidak
        // pernah sama dengan kunci sumber).
        BosSpjPenerima::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->update(['grup_kunci' => $kunciPewaris]);
        BosSpjGrup::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->update(['grup_kunci' => $kunciPewaris]);
        BosSpjBukti::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $kunciSumber)
          ->update(['grup_kunci' => $kunciPewaris]);
        $this->pindahIsianRekonPajak($sekolahId, [$kunciSumber], $kunciPewaris);
      }

      // Grup manual sumber dibubarkan — keanggotaannya
      // sudah digantikan bagian-bagian baru.
      if (str_starts_with($kunciSumber, 'manual:')) {
        BosSpjGrupManual::where('sekolah_id', $sekolahId)
          ->where('id', (int) substr($kunciSumber, 7))
          ->delete();
      }

      return count($bagian);
    });

    return response()->json([
      'success' => true,
      'message' => 'Grup dipecah menjadi ' . $jumlahBagian . ' grup manual.',
      'jumlah_bagian' => $jumlahBagian,
    ]);
  }

  /**
   * Bubarkan satu grup manual: baris-barisnya kembali ke
   * pengelompokan bawaan ARKAS. Penerima & meta grup
   * manual dipindahkan ke grup bawaan baris pertamanya
   * (urut tanggal, id) agar pekerjaan SPJ tidak hilang.
   * Khusus grup SIPLah gabungan, keterangan SIPLah
   * (VA, status, toko) diwariskan ke setiap nota asal
   * dengan nilai toko sebesar total nota itu; penerima
   * orang dan bukti lampiran mengikuti nota pertama.
   */
  public function grupManualBatal(Request $request)
  {
    $validated = $request->validate([
      'baris_id' => 'required|integer',
    ]);

    $konteks = $this->konteksGrupPenerima($request, (int) $validated['baris_id']);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $anggota] = $konteks;

    if (!str_starts_with($kunci, 'manual:')) {
      return response()->json(['message' => 'Grup ini bukan grup manual.'], 422);
    }
    $grupManualId = (int) substr($kunci, 7);
    $target = $this->kunciGrupKwitansi($anggota[0]);
    $grupSiplah = $this->statusSiplahBaris($sekolahId, $anggota)['semua_siplah'];
    // Total belanja per grup bawaan asal (per nota),
    // untuk nilai snapshot toko tiap nota saat grup
    // SIPLah gabungan dibubarkan.
    $totalPerTarget = [];
    foreach ($anggota as $r) {
      $kunciAsal = $this->kunciGrupKwitansi($r);
      $totalPerTarget[$kunciAsal] = ($totalPerTarget[$kunciAsal] ?? 0.0) + (float) $r->saldo;
    }

    \Illuminate\Support\Facades\DB::transaction(function () use ($sekolahId, $kunci, $target, $grupManualId, $grupSiplah, $totalPerTarget) {
      // Penerima pindah ke grup target; urutannya
      // melanjutkan urutan yang sudah ada di target.
      $urutan = (int) BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $target)
        ->max('urutan');
      $penerima = BosSpjPenerima::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunci)
        ->orderBy('urutan')
        ->orderBy('id')
        ->get();
      foreach ($penerima as $p) {
        if ($grupSiplah && ($p->jenis ?? 'orang') === 'toko') {
          continue; // snapshot toko diwariskan per nota di bawah
        }
        $p->grup_kunci = $target;
        $p->urutan = ++$urutan;
        $p->save();
      }

      // Meta dipertahankan hanya bila grup target belum
      // punya meta sendiri.
      $metaManual = BosSpjGrup::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunci)
        ->first();
      if ($grupSiplah) {
        // Keterangan SIPLah (VA, status, toko) kembali
        // ke setiap nota asal agar tidak ada nota yang
        // kehilangan VA/tokonya; meta nota yang sudah
        // ada tidak ditimpa.
        $tokoManual = $penerima->first(fn(BosSpjPenerima $p) => ($p->jenis ?? 'orang') === 'toko');
        foreach ($totalPerTarget as $kunciTarget => $totalTarget) {
          if ($metaManual && !BosSpjGrup::where('sekolah_id', $sekolahId)
            ->where('grup_kunci', $kunciTarget)->exists()) {
            BosSpjGrup::create([
              'sekolah_id' => $sekolahId,
              'grup_kunci' => $kunciTarget,
              'status' => $metaManual->status,
              'nomor_va' => $metaManual->nomor_va,
              'kategori' => $metaManual->kategori,
              'nama' => $kunciTarget === $target ? $metaManual->nama : null,
            ]);
          }
          $tokoTargetAda = BosSpjPenerima::where('sekolah_id', $sekolahId)
            ->where('grup_kunci', $kunciTarget)
            ->where('jenis', 'toko')
            ->exists();
          if ($tokoManual && !$tokoTargetAda) {
            $salinanToko = $tokoManual->replicate();
            $salinanToko->grup_kunci = $kunciTarget;
            $salinanToko->volume = 1;
            $salinanToko->satuan = $totalTarget;
            $salinanToko->urutan = $this->urutanBerikutnya($sekolahId, $kunciTarget);
            $salinanToko->save();
          }
        }
        $tokoManual?->delete();
        $metaManual?->delete();
      } elseif ($metaManual) {
        $metaTargetAda = BosSpjGrup::where('sekolah_id', $sekolahId)
          ->where('grup_kunci', $target)
          ->exists();
        if ($metaTargetAda) {
          $metaManual->delete();
        } else {
          $metaManual->grup_kunci = $target;
          $metaManual->save();
        }
      }

      // Bukti lampiran ikut pindah ke grup target,
      // sama seperti penerima di atas.
      BosSpjBukti::where('sekolah_id', $sekolahId)
        ->where('grup_kunci', $kunci)
        ->update(['grup_kunci' => $target]);
      $this->pindahIsianRekonPajak($sekolahId, [$kunci], $target);

      BosSpjGrupAnggota::where('sekolah_id', $sekolahId)
        ->where('grup_manual_id', $grupManualId)
        ->delete();
      BosSpjGrupManual::where('sekolah_id', $sekolahId)
        ->where('id', $grupManualId)
        ->delete();
    });

    return response()->json([
      'success' => true,
      'message' => 'Grup manual dibubarkan — baris-barisnya kembali ke pengelompokan ARKAS.',
    ]);
  }

  /** Ganti nama alias satu grup manual. */
  public function grupManualUbahNama(Request $request, int $grupId)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return response()->json(['message' => 'Konteks sekolah tidak ditemukan.'], 404);
    }

    $gm = BosSpjGrupManual::where('sekolah_id', $sekolahId)->find($grupId);
    if (!$gm) {
      return response()->json(['message' => 'Grup manual tidak ditemukan di sekolah aktif.'], 404);
    }

    $validated = $request->validate([
      'nama' => 'required|string|max:120',
    ]);

    $gm->nama = trim($validated['nama']);
    $gm->save();

    return response()->json([
      'success' => true,
      'message' => 'Nama grup manual diperbarui.',
      'nama' => $gm->nama,
    ]);
  }

  /** Tambahkan penerima ke grup dari daftar PTK (snapshot data PTK saat ini). */
  public function penerimaTambahPtk(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    $validated = $request->validate([
      'ptk_ids' => 'required|array|min:1',
      'ptk_ids.*' => 'integer|exists:tabel_ptk,id',
    ]);

    $sudahAda = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->whereNotNull('ptk_id')
      ->pluck('ptk_id')
      ->map(fn($v) => (int) $v)
      ->all();

    $daftarPtk = Ptk::whereIn('id', $validated['ptk_ids'])
      ->where('sekolah_id', $sekolahId)
      ->get();

    $urutan = $this->urutanBerikutnya($sekolahId, $kunci);
    $ditambahkan = 0;
    foreach ($daftarPtk as $ptk) {
      if (in_array((int) $ptk->id, $sudahAda, true)) {
        continue;
      }
      BosSpjPenerima::create([
        'sekolah_id' => $sekolahId,
        'grup_kunci' => $kunci,
        'ptk_id' => $ptk->id,
        'penerima_id' => null,
        'nama' => $ptk->nama_lengkap,
        'nip' => $ptk->nip,
        'pangkat_gol' => $ptk->pangkat_golongan,
        'nik' => $ptk->nik,
        'npwp' => $ptk->npwp,
        'no_rekening' => $ptk->no_rekening,
        'nama_bank' => $ptk->nama_bank,
        'volume' => 1,
        'satuan' => 0,
        'pph_persen' => 0,
        'ppn_rp' => 0,
        'pph_rp' => 0,
        'sspd_rp' => 0,
        'admin_rp' => 0,
        'urutan' => $urutan++,
      ]);
      $ditambahkan++;
    }

    return response()->json([
      'success' => true,
      'message' => $ditambahkan > 0
        ? $ditambahkan . ' penerima dari PTK ditambahkan.'
        : 'Semua PTK terpilih sudah ada di daftar penerima grup ini.',
      'ditambahkan' => $ditambahkan,
    ]);
  }

  /** Tambahkan penerima ke grup dari induk penerima non-PTK (snapshot). */
  public function penerimaTambahMaster(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    $validated = $request->validate([
      'penerima_ids' => 'required|array|min:1',
      'penerima_ids.*' => 'integer|exists:tabel_penerima,id',
    ]);

    $sudahAda = BosSpjPenerima::where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->whereNotNull('penerima_id')
      ->pluck('penerima_id')
      ->map(fn($v) => (int) $v)
      ->all();

    $daftarMaster = Penerima::whereIn('id', $validated['penerima_ids'])
      ->where('sekolah_id', $sekolahId)
      ->get();

    $urutan = $this->urutanBerikutnya($sekolahId, $kunci);
    $ditambahkan = 0;
    foreach ($daftarMaster as $master) {
      if (in_array((int) $master->id, $sudahAda, true)) {
        continue;
      }
      BosSpjPenerima::create([
        'sekolah_id' => $sekolahId,
        'grup_kunci' => $kunci,
        'ptk_id' => null,
        'penerima_id' => $master->id,
        'nama' => $master->nama,
        'jenis' => $master->jenis ?? 'orang',
        'nip' => $master->nip,
        'pangkat_gol' => $master->pangkat_gol,
        'nik' => $master->nik,
        'npwp' => $master->npwp,
        'no_rekening' => $master->no_rekening,
        'nama_bank' => $master->nama_bank,
        'volume' => 1,
        'satuan' => 0,
        'pph_persen' => 0,
        'ppn_rp' => 0,
        'pph_rp' => 0,
        'sspd_rp' => 0,
        'admin_rp' => 0,
        'urutan' => $urutan++,
      ]);
      $ditambahkan++;
    }

    return response()->json([
      'success' => true,
      'message' => $ditambahkan > 0
        ? $ditambahkan . ' penerima dari tabel penerima ditambahkan.'
        : 'Semua penerima terpilih sudah ada di daftar penerima grup ini.',
      'ditambahkan' => $ditambahkan,
    ]);
  }

  /** Tambahkan penerima manual (ketikan bebas) ke grup; opsional sekalian disimpan ke induk. */
  public function penerimaSimpan(Request $request, int $id)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grup] = $konteks;

    $validated = $request->validate($this->aturanSnapshot() + [
      'simpan_master' => 'nullable|boolean',
    ]);

    // Toko SIPLah bebas biaya admin di kedua pintu:
    // modal Keterangan SIPLah dan formulir penerima.
    // Penerima toko baru pada grup yang seluruh
    // notanya SIPLah disimpan dengan admin nol walau
    // banknya berbeda dari bank BOS.
    $adminRp = $validated['admin_rp'] ?? 0;
    if (($validated['jenis'] ?? 'orang') === 'toko'
      && $this->statusSiplahBaris($sekolahId, $grup)['semua_siplah']) {
      $adminRp = 0;
    }

    $penerimaId = null;
    if (!empty($validated['simpan_master'])) {
      $master = Penerima::create([
        'sekolah_id' => $sekolahId,
        'nama' => $validated['nama'],
        'nik' => $validated['nik'] ?? null,
        'npwp' => $validated['npwp'] ?? null,
        'nip' => $validated['nip'] ?? null,
        'pangkat_gol' => $validated['pangkat_gol'] ?? null,
        'alamat' => null,
        'no_rekening' => $validated['no_rekening'] ?? null,
        'nama_bank' => $validated['nama_bank'] ?? null,
      ]);
      $penerimaId = $master->id;
    }

    // Tautan sumber dari editor inline (pilihan combobox
    // PTK / tabel penerima): diverifikasi terhadap
    // sekolah ini; penerima_id dari simpan_master di
    // atas menang atas tautan.
    [$ptkId, $penerimaIdTautan] = $this->tautanSumberPenerima($sekolahId, $validated);
    $penerimaId = $penerimaId ?? $penerimaIdTautan;

    $snapshot = BosSpjPenerima::create([
      'sekolah_id' => $sekolahId,
      'grup_kunci' => $kunci,
      'ptk_id' => $ptkId,
      'penerima_id' => $penerimaId,
      'jenis' => $validated['jenis'] ?? 'orang',
      'nama' => $validated['nama'],
      'nip' => $validated['nip'] ?? null,
      'pangkat_gol' => $validated['pangkat_gol'] ?? null,
      'nik' => $validated['nik'] ?? null,
      'npwp' => $validated['npwp'] ?? null,
      'no_rekening' => $validated['no_rekening'] ?? null,
      'nama_bank' => $validated['nama_bank'] ?? null,
      'volume' => $validated['volume'],
      'satuan' => $validated['satuan'],
      'ppn_rp' => $validated['ppn_rp'] ?? 0,
      'pph_rp' => $validated['pph_rp'] ?? 0,
      'pph_jenis' => $validated['pph_jenis'] ?? null,
      'sspd_rp' => $validated['sspd_rp'] ?? 0,
      'admin_rp' => $adminRp,
      'urutan' => $this->urutanBerikutnya($sekolahId, $kunci),
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Penerima ditambahkan ke grup ini.',
      'data' => $this->snapshotKeArray($snapshot),
    ]);
  }

  /** Ubah satu snapshot penerima (harus milik grup & sekolah dari baris pada URL). */
  public function penerimaUbah(Request $request, int $id, int $penerimaId)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci, 'grup' => $grup] = $konteks;

    $snapshot = BosSpjPenerima::where('id', $penerimaId)
      ->where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if (!$snapshot) {
      return response()->json(['message' => 'Penerima tidak ditemukan di grup ini.'], 404);
    }

    $validated = $request->validate($this->aturanSnapshot());

    // Toko SIPLah bebas biaya admin, tetapi data
    // tersimpan lama tidak berubah sendiri: admin
    // hanya dinolkan bila jenis, bank, atau rekening
    // penerima ini memang diganti pada ubahan ini.
    // Membuka lalu menyimpan tanpa mengganti ketiganya
    // mempertahankan angka tersimpan.
    $adminRp = $validated['admin_rp'] ?? 0;
    $berubahAdmin = ($snapshot->jenis ?? 'orang') !== ($validated['jenis'] ?? 'orang')
      || DaftarBank::samakan($snapshot->nama_bank) !== DaftarBank::samakan($validated['nama_bank'] ?? null)
      || trim((string) $snapshot->no_rekening) !== trim((string) ($validated['no_rekening'] ?? ''));
    if ($berubahAdmin
      && ($validated['jenis'] ?? 'orang') === 'toko'
      && $this->statusSiplahBaris($sekolahId, $grup)['semua_siplah']) {
      $adminRp = 0;
    }

    // Tautan sumber mengikuti isian editor inline saat
    // ini (combobox): mengganti nama bebas melepaskan
    // tautan, memilih sumber memasangnya kembali.
    [$ptkId, $penerimaId] = $this->tautanSumberPenerima($sekolahId, $validated);

    $snapshot->update([
      'jenis' => $validated['jenis'] ?? 'orang',
      'ptk_id' => $ptkId,
      'penerima_id' => $penerimaId,
      'nama' => $validated['nama'],
      'nip' => $validated['nip'] ?? null,
      'pangkat_gol' => $validated['pangkat_gol'] ?? null,
      'nik' => $validated['nik'] ?? null,
      'npwp' => $validated['npwp'] ?? null,
      'no_rekening' => $validated['no_rekening'] ?? null,
      'nama_bank' => $validated['nama_bank'] ?? null,
      'volume' => $validated['volume'],
      'satuan' => $validated['satuan'],
      'ppn_rp' => $validated['ppn_rp'] ?? 0,
      'pph_rp' => $validated['pph_rp'] ?? 0,
      'pph_jenis' => $validated['pph_jenis'] ?? null,
      'sspd_rp' => $validated['sspd_rp'] ?? 0,
      'admin_rp' => $adminRp,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Penerima diperbarui.',
      'data' => $this->snapshotKeArray($snapshot->fresh()),
    ]);
  }

  /**
   * Tandai selesai / belum selesai satu snapshot
   * penerima. Status tampil grup diturunkan dari
   * penanda ini (lihat statusTampilGrup) dan ikut
   * dikembalikan agar klien bisa memperbarui lencana
   * grup tanpa memuat ulang.
   */
  public function penerimaSelesaiUbah(Request $request, int $id, int $penerimaId)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    $snapshot = BosSpjPenerima::where('id', $penerimaId)
      ->where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if (!$snapshot) {
      return response()->json(['message' => 'Penerima tidak ditemukan di grup ini.'], 404);
    }

    $validated = $request->validate([
      'selesai' => 'required|boolean',
    ]);

    $snapshot->update(['selesai' => (bool) $validated['selesai']]);

    $statusGrup = $this->statusTampilGrup($sekolahId, $kunci);

    return response()->json([
      'success' => true,
      'message' => 'Status penerima diperbarui.',
      'data' => $this->snapshotKeArray($snapshot->fresh()),
      'status_tampil' => $statusGrup['status_tampil'],
      'jumlah_penerima' => $statusGrup['jumlah_penerima'],
      'jumlah_selesai' => $statusGrup['jumlah_selesai'],
    ]);
  }

  /** Hapus satu snapshot penerima dari grupnya. */
  public function penerimaHapus(Request $request, int $id, int $penerimaId)
  {
    $konteks = $this->konteksGrupPenerima($request, $id);
    if (!$konteks) {
      return response()->json(['message' => 'Baris BKU belanja tidak ditemukan di sekolah aktif.'], 404);
    }
    ['sekolahId' => $sekolahId, 'kunci' => $kunci] = $konteks;

    $snapshot = BosSpjPenerima::where('id', $penerimaId)
      ->where('sekolah_id', $sekolahId)
      ->where('grup_kunci', $kunci)
      ->first();
    if (!$snapshot) {
      return response()->json(['message' => 'Penerima tidak ditemukan di grup ini.'], 404);
    }

    $snapshot->delete();

    return response()->json([
      'success' => true,
      'message' => 'Penerima dihapus dari grup ini.',
    ]);
  }

  /** Buat induk penerima non-PTK baru (konteks sekolah dari baris BKU pada URL). */
  public function penerimaMasterSimpan(Request $request, int $id)
  {
    $sekolahId = $this->sekolahDariBaris($request, $id);
    if (!$sekolahId) {
      return response()->json(['message' => 'Baris BKU tidak ditemukan di sekolah aktif.'], 404);
    }

    $validated = $request->validate($this->aturanMaster());

    $master = Penerima::create([
      'sekolah_id' => $sekolahId,
      'nama' => $validated['nama'],
      'jenis' => $validated['jenis'] ?? 'orang',
      'nik' => $validated['nik'] ?? null,
      'nip' => $validated['nip'] ?? null,
      'pangkat_gol' => $validated['pangkat_gol'] ?? null,
      'pemilik' => $validated['pemilik'] ?? null,
      'npwp' => $validated['npwp'] ?? null,
      'no_hp' => $validated['no_hp'] ?? null,
      'alamat' => $validated['alamat'] ?? null,
      'no_rekening' => $validated['no_rekening'] ?? null,
      'nama_bank' => $validated['nama_bank'] ?? null,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Penerima baru disimpan ke tabel penerima.',
      'data' => [
        'id' => $master->id,
        'nama' => $master->nama,
        'jenis' => $master->jenis ?: 'orang',
        'nik' => $master->nik,
        'nip' => $master->nip,
        'pangkat_gol' => $master->pangkat_gol,
        'pemilik' => $master->pemilik,
        'npwp' => $master->npwp,
        'no_hp' => $master->no_hp,
        'alamat' => $master->alamat,
        'no_rekening' => $master->no_rekening,
        'nama_bank' => $master->nama_bank,
      ],
    ]);
  }

  /** Ubah induk penerima non-PTK (harus milik sekolah dari baris pada URL). */
  public function penerimaMasterUbah(Request $request, int $id, int $masterId)
  {
    $sekolahId = $this->sekolahDariBaris($request, $id);
    if (!$sekolahId) {
      return response()->json(['message' => 'Baris BKU tidak ditemukan di sekolah aktif.'], 404);
    }

    $master = Penerima::where('id', $masterId)
      ->where('sekolah_id', $sekolahId)
      ->first();
    if (!$master) {
      return response()->json(['message' => 'Penerima tidak ditemukan di tabel penerima sekolah ini.'], 404);
    }

    $validated = $request->validate($this->aturanMaster());

    $master->update([
      'nama' => $validated['nama'],
      'jenis' => $validated['jenis'] ?? ($master->jenis ?: 'orang'),
      'nik' => $validated['nik'] ?? null,
      'nip' => $validated['nip'] ?? null,
      'pangkat_gol' => $validated['pangkat_gol'] ?? null,
      'pemilik' => $validated['pemilik'] ?? null,
      'npwp' => $validated['npwp'] ?? null,
      'no_hp' => $validated['no_hp'] ?? null,
      'alamat' => $validated['alamat'] ?? null,
      'no_rekening' => $validated['no_rekening'] ?? null,
      'nama_bank' => $validated['nama_bank'] ?? null,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Data penerima di tabel penerima diperbarui.',
      'data' => [
        'id' => $master->id,
        'nama' => $master->nama,
        'jenis' => $master->jenis ?: 'orang',
        'nik' => $master->nik,
        'nip' => $master->nip,
        'pangkat_gol' => $master->pangkat_gol,
        'pemilik' => $master->pemilik,
        'npwp' => $master->npwp,
        'no_hp' => $master->no_hp,
        'alamat' => $master->alamat,
        'no_rekening' => $master->no_rekening,
        'nama_bank' => $master->nama_bank,
      ],
    ]);
  }

  /** Hapus induk penerima non-PTK (snapshot di grup tidak ikut terhapus). */
  public function penerimaMasterHapus(Request $request, int $id, int $masterId)
  {
    $sekolahId = $this->sekolahDariBaris($request, $id);
    if (!$sekolahId) {
      return response()->json(['message' => 'Baris BKU tidak ditemukan di sekolah aktif.'], 404);
    }

    $master = Penerima::where('id', $masterId)
      ->where('sekolah_id', $sekolahId)
      ->first();
    if (!$master) {
      return response()->json(['message' => 'Penerima tidak ditemukan di tabel penerima sekolah ini.'], 404);
    }

    $master->delete();

    return response()->json([
      'success' => true,
      'message' => 'Penerima dihapus dari tabel penerima.',
    ]);
  }

  // ── Token sinkron (Fase 1.12, lapisan kerja) ──────────
  //
  // Token adalah kunci agen sinkron di laptop ARKAS.
  // Yang disimpan di database hanya hash sha256-nya;
  // token asli ditampilkan SEKALI sesudah dibuat (lewat
  // flash session) dan tidak bisa dilihat lagi — lupa
  // berarti buat ulang, dan pembuatan ulang mencabut
  // token lama seketika. Pembuatan di sini persis
  // meniru perintah `bos:token` (Str::random(48) +
  // updateOrCreate hash + terakhir_dipakai direset).

  /** Halaman status token agen sinkron sekolah ini. */
  public function token(Request $request)
  {
    $konteks = $this->konteksUmum($request);
    $sekolahId = $konteks['sekolahId'];

    $tokenBaris = $sekolahId
      ? BosSinkronToken::where('sekolah_id', $sekolahId)->first()
      : null;

    return view('content.kelola-bos.token', $konteks + [
      'tokenBaris' => $tokenBaris,
    ]);
  }

  /**
   * Buat / buat ulang token. Token asli hanya hidup di
   * flash session satu kali tampil; tidak pernah
   * ditulis ke database, log, atau tempat lain.
   */
  public function tokenBuat(Request $request)
  {
    $sekolahId = $this->sekolahKonteksIdNullable();
    if (!$sekolahId) {
      return back()->with('error', 'Konteks sekolah belum dipilih — token tidak dibuat.');
    }

    $token = Str::random(48);

    BosSinkronToken::updateOrCreate(
      ['sekolah_id' => $sekolahId],
      ['token_hash' => hash('sha256', $token), 'terakhir_dipakai' => null]
    );

    return redirect()->route('kelola-bos.token')
      ->with('token_baru', $token)
      ->with('success', 'Token sinkron baru dibuat untuk sekolah ini. Salin dan simpan sekarang — token tidak akan ditampilkan lagi.');
  }
}
