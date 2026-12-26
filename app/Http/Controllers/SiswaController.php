<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\KonteksSekolah;
use App\Http\Controllers\Controller;
use App\Imports\SiswaImport;
use App\Models\RombelAnggota;
use App\Models\SiswaRegistrasi;
use App\Models\Rombel;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Siswa;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\SiswaExport;
use App\Helpers\FiturHelper;
use App\Support\KompresGambar;
use App\Models\SuratKeluar;
use Illuminate\Support\Facades\Schema;

class SiswaController extends Controller
{
  use KonteksSekolah;

  public function index()
  {
    $user = Auth::user();
    $semesterId = session('semester_id');

    // Data Sekolah untuk Admin
    $sekolahs = [];
    if ($user->hasRole('Admin')) {
      $sekolahs = Sekolah::with('detailTerbaru')->get();
    }

    // Data Rombel untuk saringan halaman (sesuai sekolahnya):
    // semua peran non-Admin yang ber-PTK — halaman siswa kini
    // terbuka untuk dilihat semua guru/staf sekolahnya
    // (perintah pemilik 2026-12-09).
    $rombels = [];
    if (!$user->hasRole('Admin') && $user->ptk) {
      $rombels = Rombel::where('sekolah_id', $user->ptk->sekolah_id)
        ->where('semester_id', $semesterId)
        ->orderBy('tingkat')
        ->orderBy('nama_rombel')
        ->get();
    }
    // Semua sekolah: untuk dropdown tujuan mutasi keluar dan
    // pilihan sekolah tujuan mutasi masuk
    $semuaSekolah = Sekolah::with('detailTerbaru')->get();

    // Bawaan pilihan rombel: guru yang wali kelas mulai dari
    // rombel pertamanya (perintah pemilik 2026-12-09); peran
    // lain mulai dari semua rombel.
    $rombelBawaanId = null;
    if ($user->hasRole('Guru') && $user->ptk) {
      $rombelBawaanId = Rombel::where('ptk_id', $user->ptk->id)
        ->where('semester_id', $semesterId)
        ->orderBy('tingkat')
        ->orderBy('nama_rombel')
        ->value('id');
    }

    // Wali kelas murni (Guru tanpa peran Admin/Operator) tidak
    // boleh mengubah NISN & NIS saat mengedit siswa (perintah
    // pemilik 2026-12-10): formulir mengunci kedua kolom dan
    // update() memaksa nilai tersimpan.
    $nisnNisTerkunci = $user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah']);

    return view('content.siswa.index', compact('sekolahs', 'rombels', 'semuaSekolah', 'rombelBawaanId', 'nisnNisTerkunci'));
  }

  public function show($id)
  {
    // Hanya siswa milik sekolah konteks (registrasi terbaru
    // globalnya di sekolah ini); sekolah asal tidak lagi
    // membuka biodata siswa yang sudah pindah. Admin bebas.
    $this->pastikanSiswaKonteksSekolah((int) $id);

    $siswa = Siswa::with([
      'registrasiTerbaru',
      // Riwayat registrasi dari SEMUA sekolah (tanpa SekolahScope):
      // sekolah baru perlu melihat asal-usul siswa pindahan
      'siswaRegistrasi' => fn($q) => $q->withoutGlobalScopes()->with('sekolah.detailTerbaru'),
    ])->findOrFail($id);

    // Opsional: cek izin jika pakai Policy
    // $this->authorize('view', $siswa);

    return view('content.siswa.show', compact('siswa'));
  }

  /**
   * Alirkan berkas foto siswa untuk tampilan daftar (SKHU, SKL, Ijazah).
   * SENGAJA lewat route, bukan asset('storage/...'): symlink
   * public/storage tidak selalu ada (di hosting bersama memang tidak
   * ada) sehingga foto tampil sebagai gambar pecah — akar yang sama
   * seperti foto PTK (PtkController::foto).
   *
   * Beda dengan PTK: model Siswa TIDAK memakai SekolahScope, jadi
   * route-model binding saja bisa membuka foto siswa sekolah lain.
   * Karena itu siswa wajib milik sekolah konteks penampil
   * (registrasi terbaru globalnya di sekolah ini — sekolah asal
   * tidak lagi membuka foto siswa yang sudah pindah; sesi
   * admin_sekolah_id tidak dipercaya untuk non-Admin, dan akun
   * tanpa PTK ditolak). Admin bebas lintas sekolah.
   */
  public function foto(Siswa $siswa)
  {
    $this->pastikanSiswaKonteksSekolah((int) $siswa->id);

    abort_if(! $siswa->photo || ! Storage::disk('public')->exists($siswa->photo), 404);

    return Storage::disk('public')->response($siswa->photo, null, ['X-Content-Type-Options' => 'nosniff']);
  }

  public function tabel(Request $request): JsonResponse
  {
    $user = Auth::user();
    try {
      $semesterId     = session('semester_id');

      // Sekolah konteks daftar ini: sekolahnya operator, atau
      // saringan sekolah_id yang dipilih Admin. Dipakai membatasi
      // pembacaan baris anggota — baris milik sekolah lain pada
      // semester yang sama (mutasi masuk) bukan urusan daftar ini
      $sekolahKonteks = $user->hasRole('Admin')
        ? ($request->filled('sekolah_id') ? $request->integer('sekolah_id') : null)
        : $user->ptk?->sekolah_id;

      $query = Siswa::query()->whereHas('siswaRegistrasi');

      // Hanya siswa aktif: yang sudah keluar/mutasi/lulus/meninggal
      // tidak lagi tampil di daftar siswa — mereka punya halaman
      // Siswa Keluar dan Alumni sendiri. Status yang dinilai adalah
      // registrasi TERBARU siswa (di sekolah ini, lewat SekolahScope).
      $query->whereHas('registrasiTerbaru', function ($q) {
        $q->where('status', 'aktif');
      });

      // ── Filter Guru Kelas ─────────────────────────────────────────────
      if ($request->filled('rombel_id')) {
        $rombelId = $request->integer('rombel_id');

        if (Auth::user()->hasRole('Guru')) {
          // Melihat boleh semua rombel sekolahnya (perintah
          // pemilik 2026-12-09); yang dibatasi hanya MENGUBAH
          // (penjaga pastikanBolehEditSiswa). Saringan rombel
          // sekolah lain tetap ditolak.
          $rombelSekolah = \App\Models\Rombel::where('id', $rombelId)
            ->where('sekolah_id', Auth::user()->ptk?->sekolah_id)
            ->exists();

          if (!$rombelSekolah) {
            return response()->json(['error' => 'Akses ditolak.'], 403);
          }
        }

        $query->whereHas('rombelAnggota', function ($q) use ($rombelId) {
          $q->where('rombel_id', $rombelId);
        });
      } else {
        // ── Filter semester untuk Operator/Admin ──────────────────────
        // Hanya tampilkan siswa yang terdaftar di semester yang dipilih
        // Siswa tanpa rombel di semester ini tetap tampil (whereDoesntHave dikecualikan)
        $query->where(function ($q) use ($semesterId, $sekolahKonteks) {

          // Siswa yang punya anggota rombel di semester ini
          $q->whereHas('rombelAnggota', function ($qa) use ($semesterId, $sekolahKonteks) {
            $qa->where('semester_id', $semesterId)
              ->when($sekolahKonteks, fn($qq) => $qq->where('sekolah_id', $sekolahKonteks));
          })
            // ATAU siswa yang registrasinya aktif di tahun pelajaran ini
            // tapi belum masuk rombel (Tanpa Rombel)
            ->orWhereHas('siswaRegistrasi', function ($qr) {
              $qr->where('status', 'aktif');
              // SekolahScope sudah memfilter sekolah otomatis
            });
        });
      }

      // ── Filter Sekolah (hanya Admin yang bisa filter per sekolah) ─────
      if ($user->hasRole('Admin') && $request->filled('sekolah_id')) {
        $query->whereHas('siswaRegistrasi', function ($q) use ($request) {
          $q->where('sekolah_id', $request->integer('sekolah_id'));
        });
      }

      $totalData = $query->count();

      // Eager loading
      $query->with([
        'siswaRegistrasi' => function ($q) {
          $q->latest()->with('sekolah.detailTerbaru');
        },
        'rombelAnggota' => function ($q) use ($semesterId, $sekolahKonteks) {
          // Keanggotaan terakhir siswa di semester yang dipilih,
          // pada sekolah konteks daftar ini
          $q->where('semester_id', $semesterId)
            ->when($sekolahKonteks, fn($qq) => $qq->where('sekolah_id', $sekolahKonteks))
            ->latest('id')
            ->with('rombel');
        }
      ]);

      // Search
      if ($request->filled('search.value')) {
        $search = $request->input('search.value');
        $query->where(function ($q) use ($search) {
          $q->where('nama_siswa', 'LIKE', "%{$search}%")
            ->orWhere('nisn', 'LIKE', "%{$search}%")
            ->orWhere('nik', 'LIKE', "%{$search}%");
        });
      }

      $totalFiltered = $query->count();

      // Breakdown jenis kelamin sesuai filter yang sedang aktif (tanpa pagination)
      $jumlahLaki      = (clone $query)->where('jenis_kelamin', 'L')->count();
      $jumlahPerempuan = (clone $query)->where('jenis_kelamin', 'P')->count();

      // Pagination & Ordering
      $columns    = [1 => 'nama_siswa', 2 => 'nisn', 3 => 'jenis_kelamin', 4 => 'status'];
      $limit      = $request->input('length', 10);
      $start      = $request->input('start', 0);
      $orderIndex = $request->input('order.0.column');
      $order      = $columns[$orderIndex] ?? 'nama_siswa';
      $dir        = $request->input('order.0.dir', 'asc');

      // Jika length -1, ambil semua data (untuk non-admin/client-side)
      if ($limit == -1) {
        $siswaRecords = $query->orderBy($order, $dir)->get();
      } else {
        $siswaRecords = $query->offset($start)->limit($limit)->orderBy($order, $dir)->get();
      }
      // $siswaRecords = $query->offset($start)->limit($limit)->orderBy($order, $dir)->get();

      $data  = [];
      $index = $start;

      // Hak per baris untuk tombol di daftar (penjaga
      // sesungguhnya tetap di server): ubah biodata bebas bagi
      // Admin/Operator, bagi Guru hanya siswa rombel yang ia
      // wali kelasi semester ini, penilik tidak bisa; tombol
      // status hanya Admin/Operator (rutenya memang begitu).
      $hakUbahPenuh = $user->hasAnyRole(['Admin', 'Operator Sekolah']);
      $guruMurni = $user->hasRole('Guru') && !$hakUbahPenuh;
      $rombelGuruIds = $guruMurni
        ? \App\Models\Rombel::where('ptk_id', $user->ptk?->id)
          ->where('semester_id', $semesterId)->pluck('id')->all()
        : [];

      foreach ($siswaRecords as $item) {
        $registrasi    = $item->siswaRegistrasi->first();
        $rombelAnggota = $item->rombelAnggota->first();

        // Gunakan detailTerbaru yang sudah ada di model Sekolah
        $namaSekolah = $registrasi?->sekolah?->detailTerbaru?->nama_sekolah;

        $data[] = [
          'fake_id'      => ++$index,
          'id'           => $item->id,
          'nama_siswa'   => $item->nama_siswa,
          'nisn'         => $item->nisn,
          'nis'          => $registrasi?->nis,                 // tambahkan
          'tempat_lahir' => $item->tempat_lahir,                // tambahkan
          'tgl_lahir'    => $item->tgl_lahir,
          'nama_sekolah' => $namaSekolah,
          'rombel_id'    => $rombelAnggota?->rombel_id,
          'boleh_edit'   => $hakUbahPenuh || ($guruMurni && in_array($rombelAnggota?->rombel_id, $rombelGuruIds, true)),
          'boleh_status' => $hakUbahPenuh,
          'nama_rombel'  => $rombelAnggota?->rombel?->nama_rombel,
          'jenis_kelamin' => $item->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan',
          'status'        => $registrasi?->status ?? $item->status,
          'tgl_keluar'    => $registrasi?->tanggal_keluar,
          'photo'         => $item->photo,
        ];
      }

      return response()->json([
        'draw'            => intval($request->input('draw')),
        'recordsTotal'    => intval($totalData),
        'recordsFiltered' => intval($totalFiltered),
        'jumlah_laki'      => intval($jumlahLaki),
        'jumlah_perempuan' => intval($jumlahPerempuan),
        'data'            => $data,
      ]);
    } catch (\Exception $e) {
      return response()->json(['error' => $e->getMessage()], 500);
    }
  }

  /**
   * Simpan data Siswa.
   */
  public function store(Request $request)
  {

    $sekolahId = Auth::user()->hasRole('Admin')
      ? $request->sekolah_id
      : $this->wajibKonteksSekolahAktifId();

    $request->validate([
      // Validasi Tabel Siswa
      'nama_siswa'     => 'required|string|max:255',
      'nisn'           => 'required|digits:10|unique:tabel_siswa,nisn',
      'jenis_kelamin'  => 'required|in:L,P',
      'tempat_lahir'   => 'required|string|max:255',
      'tgl_lahir'      => 'required|date',
      'nik'            => 'nullable|digits:16|unique:tabel_siswa,nik',
      'agama'          => 'required|string',
      'pendidikan_sebelumnya' => 'nullable|string|max:100',
      'alamat_wali'    => 'nullable|string',
      'alamat'         => 'nullable|string',
      'province_id'    => 'nullable|string|max:2',
      'regency_id'     => 'nullable|string|max:5',
      'district_id'    => 'nullable|string|max:8',
      'village_id'     => 'nullable|string|max:13',
      'photo'          => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',

      // Validasi Tabel Registrasi
      'sekolah_id'        => Auth::user()->hasRole('Admin') ? 'required|exists:tabel_sekolah,id' : 'nullable',
      'nis' => [
        'required',
        'string',
        Rule::unique('tabel_siswa_registrasi', 'nis')->where('sekolah_id', $sekolahId)
      ],
      'jenis_pendaftaran' => 'required|in:Baru,Pindahan',
      'tingkat'           => 'required|integer',
      'tanggal_diterima'  => 'required|date',
      'status_registrasi' => 'nullable|in:aktif,mutasi,lulus,keluar,meninggal',
    ]);

    $photoPath = null;
    if ($request->hasFile('photo')) {
      // Nama berkas ACAK dan selalu di-encode ulang server
      // (hasil .jpg); nama NISN lama tidak dipakai lagi supaya
      // alamat foto tidak bisa ditebak dari NISN. Tampilan
      // membaca kolom photo, jadi foto lama tetap tampil.
      // Gambar yang tidak bisa diproses ditolak di sini
      // (ValidationException) sebelum data apa pun disimpan.
      $photoPath = KompresGambar::simpan($request->file('photo'), 'photos/siswa', 1200, 82, 'jpg', 'photo');
    }

    $wali_status = $request->wali_status;
    $nama_wali = $request->nama_wali;
    $pekerjaan_wali = $request->pekerjaan_wali;

    if ($wali_status === 'ayah') {
      $nama_wali = $request->nama_ayah;
      $nik_wali = $request->nik_ayah;
      $tahun_wali = $request->tahun_ayah;
      $pekerjaan_wali = $request->pekerjaan_ayah;
      $alamat_wali = $request->alamat;
      $no_hp_wali = $request->no_hp;
    } elseif ($wali_status === 'ibu') {
      $nama_wali = $request->nama_ibu;
      $nik_wali = $request->nik_ibu;
      $tahun_wali = $request->tahun_ibu;
      $pekerjaan_wali = $request->pekerjaan_ibu;
      $alamat_wali = $request->alamat;
      $no_hp_wali = $request->no_hp;
    } else {
      $nama_wali = $request->nama_wali;
      $nik_wali = $request->nik_wali;
      $tahun_wali = $request->tahun_wali;
      $pekerjaan_wali = $request->pekerjaan_wali;
      $alamat_wali = $request->alamat_wali;
      $no_hp_wali = $request->no_hp;
    }

    // Simpan ke database menggunakan variabel $nama_wali & $pekerjaan_wali

    // 2. Memulai Database Transaction
    DB::beginTransaction();

    try {
      // A. Simpan ke Tabel Siswa
      $siswa = Siswa::create([
        'nama_siswa'     => $request->nama_siswa,
        'nisn'           => $request->nisn,
        'jenis_kelamin'  => $request->jenis_kelamin,
        'tempat_lahir'   => $request->tempat_lahir,
        'tgl_lahir'      => $request->tgl_lahir,
        'nik'            => $request->nik,
        'agama'          => $request->agama,
        'pendidikan_sebelumnya' => $request->pendidikan_sebelumnya,
        'alamat'         => $request->alamat,
        'province_id'    => $request->province_id,
        'regency_id'     => $request->regency_id,
        'district_id'    => $request->district_id,
        'village_id'     => $request->village_id,
        'nama_ayah'      => $request->nama_ayah,
        'tahun_ayah'     => $request->tahun_ayah,
        'nik_ayah'       => $request->nik_ayah,
        'pekerjaan_ayah' => $request->pekerjaan_ayah,
        'nama_ibu'       => $request->nama_ibu,
        'tahun_ibu'      => $request->tahun_ibu,
        'nik_ibu'        => $request->nik_ibu,
        'pekerjaan_ibu'  => $request->pekerjaan_ibu,
        'no_hp'          => $request->no_hp,
        'nama_wali'       => $nama_wali,
        'tahun_wali'      => $tahun_wali,
        'nik_wali'        => $nik_wali,
        'pekerjaan_wali'  => $pekerjaan_wali,
        'alamat_wali'     => $alamat_wali,
        'no_hp_wali'      => $no_hp_wali,
        'photo'           => $photoPath,
        'status'          => 'aktif',
      ]);

      // B. Simpan ke Tabel Registrasi Siswa
      // Kita menggunakan ID dari siswa yang baru saja dibuat ($siswa->id)
      SiswaRegistrasi::create([
        'siswa_id'          => $siswa->id, // Foreign Key dari tabel siswa
        'sekolah_id'        => $sekolahId,
        'nis'               => $request->nis,
        'jenis_pendaftaran' => $request->jenis_pendaftaran,
        'tingkat'           => $request->tingkat,
        'tanggal_diterima'  => $request->tanggal_diterima,
        'status'            => 'aktif',
      ]);

      // Jika semua berhasil, Commit transaksi
      DB::commit();

      return response()->json([
        'status'  => 'success',
        'message' => 'Data Siswa dan Registrasi berhasil disimpan.'
      ], 200);
    } catch (\Exception $e) {
      // Jika ada error, batalkan semua perubahan database
      DB::rollback();
      // Foto yang baru tersimpan tidak boleh jadi yatim.
      if ($photoPath) {
        Storage::disk('public')->delete($photoPath);
      }
      return response()->json([
        'status'  => 'error',
        'message' => 'Gagal menambahkan data.' . $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Ambil data tunggal untuk modal Edit.
   */
  /**
   * Guru hanya boleh mengedit siswa pada rombel yang ia wali
   * kelasi di semester sesi; peran lain tidak dibatasi di sini.
   */
  private function pastikanBolehEditSiswa($siswaId): void
  {
    $user = Auth::user();

    if ($user->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      return;
    }

    // Peran penilik (Kepala Sekolah, Bendahara) boleh MELIHAT
    // data siswa tetapi tidak mengubahnya (perintah pemilik
    // 2026-12-09).
    if (!$user->hasRole('Guru')) {
      abort(403, 'Peran Anda hanya boleh melihat data siswa.');
    }

    $milikGuru = RombelAnggota::where('siswa_id', $siswaId)
      ->where('semester_id', session('semester_id'))
      ->whereHas('rombel', fn($q) => $q->where('ptk_id', $user->ptk?->id))
      ->exists();

    abort_unless($milikGuru, 403, 'Siswa ini bukan anggota kelas yang Anda ampu.');
  }

  public function edit($id)
  {
    $this->pastikanSiswaKonteksSekolah((int) $id);
    $this->pastikanBolehEditSiswa($id);

    try {
      $siswa = Siswa::with(['siswaRegistrasi' => fn($q) => $q->withoutGlobalScopes()
        ->when(!Auth::user()->hasRole('Admin'), fn($qq) => $qq->where('sekolah_id', $this->konteksSekolahAktifId()))
        ->latest('id')])->findOrFail($id);

      // Cek apakah siswa sudah terdaftar di rombel
      $isLocked = RombelAnggota::where('siswa_id', $id)->exists();

      return response()->json([
        'status'    => 'success',
        'data'      => $siswa,
        // Teks rantai wilayah untuk tampilan alamat di form edit
        'alamat_wilayah' => $siswa->rantaiAlamat(),
        'is_locked' => $isLocked // Kirim status kunci ke front-end
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'status'  => 'error',
        'message' => 'Data tidak ditemukan.'
      ], 404);
    }
  }

  public function update(Request $request, $id)
  {
    $this->pastikanSiswaKonteksSekolah((int) $id);
    $this->pastikanBolehEditSiswa($id);

    // 1. Ambil data siswa & registrasi TERBARU di sekolah
    // konteks (Admin: terbaru global) — bukan baris pertama
    // yang kebetulan terbaca scope, yang untuk siswa pindahan
    // bisa registrasi lamanya.
    $siswa = Siswa::findOrFail($id);
    $registrasi = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $id)
      ->when(!Auth::user()->hasRole('Admin'), fn($q) => $q->where('sekolah_id', $this->konteksSekolahAktifId()))
      ->latest('id')
      ->firstOrFail();

    // Wali kelas murni tidak boleh mengubah NISN & NIS: paksa
    // nilai tersimpan sebelum validasi, apa pun yang dikirim
    // formulir (perintah pemilik 2026-12-10).
    $user = Auth::user();
    if ($user->hasRole('Guru') && !$user->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      $request->merge([
        'nisn' => $siswa->nisn,
        'nis' => $registrasi->nis,
      ]);
    }

    // 2. CEK KONDISI: Apakah siswa sudah terdaftar di tabel_anggota_rombel?
    $isLocked = RombelAnggota::where('siswa_id', $id)->exists();

    // 3. Validasi
    $rules = [
      'nama_siswa'    => 'required|string|max:255',
      'photo'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',
      'nisn'          => 'required|digits:10|unique:tabel_siswa,nisn,' . $id,
      'jenis_kelamin' => 'required|in:L,P',
      'tempat_lahir'  => 'required|string|max:255',
      'tgl_lahir'     => 'required|date',
      'nik'           => 'nullable|digits:16|unique:tabel_siswa,nik,' . $id,
      'agama'         => 'required|string',
      'pendidikan_sebelumnya' => 'nullable|string|max:100',
      'alamat_wali'   => 'nullable|string',
      'alamat'        => 'nullable|string',
      'province_id'   => 'nullable|string|max:2',
      'regency_id'    => 'nullable|string|max:5',
      'district_id'   => 'nullable|string|max:8',
      'village_id'    => 'nullable|string|max:13',

      // Data Ortu
      'nama_ayah'     => 'required|string',
      'nama_ibu'      => 'required|string',

      // Data Registrasi
      'nis'               => 'required|string',
      'jenis_pendaftaran' => 'required|in:Baru,Pindahan',
      'tanggal_diterima'  => 'required|date',
    ];

    // Jika siswa BELUM masuk anggota rombel, tingkat wajib divalidasi
    if (!$isLocked) {
      $rules['tingkat'] = 'required|integer';
    }

    // Validasi WAJIB lolos sebelum berkas apa pun disentuh:
    // dulu foto lama dihapus dan foto baru disimpan (dengan
    // nama dari NISN yang belum tervalidasi) sebelum validasi,
    // sehingga kiriman tidak sah bisa menghilangkan foto lama.
    $request->validate($rules);

    $fotoLama = $siswa->photo;
    $photoPath = $fotoLama;
    if ($request->hasFile('photo')) {
      // Simpan dulu yang baru (nama acak, encode ulang server;
      // penolakan gambar rusak terjadi di sini). Berkas lama
      // baru dihapus sesudah perubahan database berhasil
      // (di bawah, sesudah DB::commit).
      $photoPath = KompresGambar::simpan($request->file('photo'), 'photos/siswa', 1200, 82, 'jpg', 'photo');
    }

    $wali_status = $request->wali_status;
    $nama_wali = $request->nama_wali;
    $pekerjaan_wali = $request->pekerjaan_wali;

    if ($wali_status === 'ayah') {
      $nama_wali = $request->nama_ayah;
      $nik_wali = $request->nik_ayah;
      $tahun_wali = $request->tahun_ayah;
      $pekerjaan_wali = $request->pekerjaan_ayah;
      $alamat_wali = $request->alamat;
      $no_hp_wali = $request->no_hp;
    } elseif ($wali_status === 'ibu') {
      $nama_wali = $request->nama_ibu;
      $nik_wali = $request->nik_ibu;
      $tahun_wali = $request->tahun_ibu;
      $pekerjaan_wali = $request->pekerjaan_ibu;
      $alamat_wali = $request->alamat;
      $no_hp_wali = $request->no_hp;
    } else {
      $nama_wali = $request->nama_wali;
      $nik_wali = $request->nik_wali;
      $tahun_wali = $request->tahun_wali;
      $pekerjaan_wali = $request->pekerjaan_wali;
      $alamat_wali = $request->alamat_wali;
      $no_hp_wali = $request->no_hp;
    }


    DB::beginTransaction();
    try {
      // 4. Update Tabel Siswa
      $siswa->update([
        'nama_siswa'     => $request->nama_siswa,
        'nisn'           => $request->nisn,
        'jenis_kelamin'  => $request->jenis_kelamin,
        'tempat_lahir'   => $request->tempat_lahir,
        'tgl_lahir'      => $request->tgl_lahir,
        'nik'            => $request->nik,
        'agama'          => $request->agama,
        'pendidikan_sebelumnya' => $request->pendidikan_sebelumnya,
        'alamat'         => $request->alamat,
        'province_id'    => $request->province_id,
        'regency_id'     => $request->regency_id,
        'district_id'    => $request->district_id,
        'village_id'     => $request->village_id,
        'nama_ayah'      => $request->nama_ayah,
        'tahun_ayah'     => $request->tahun_ayah,
        'nik_ayah'       => $request->nik_ayah,
        'pekerjaan_ayah' => $request->pekerjaan_ayah,
        'nama_ibu'       => $request->nama_ibu,
        'tahun_ibu'      => $request->tahun_ibu,
        'nik_ibu'        => $request->nik_ibu,
        'pekerjaan_ibu'  => $request->pekerjaan_ibu,
        'no_hp'          => $request->no_hp,
        'nama_wali'       => $nama_wali,
        'tahun_wali'      => $tahun_wali,
        'nik_wali'        => $nik_wali,
        'pekerjaan_wali'  => $pekerjaan_wali,
        'alamat_wali'     => $alamat_wali,
        'no_hp_wali'      => $no_hp_wali,
        'photo'           => $photoPath,
      ]);

      // 5. Update Tabel Registrasi
      $dataRegistrasi = [
        'nis'               => $request->nis,
        'jenis_pendaftaran' => $request->jenis_pendaftaran,
        'tanggal_diterima'  => $request->tanggal_diterima,
      ];

      // HANYA update tingkat jika BELUM ada di anggota rombel
      if (!$isLocked) {
        $dataRegistrasi['tingkat'] = $request->tingkat;
      }

      $registrasi->update($dataRegistrasi);

      DB::commit();

      if ($fotoLama && $fotoLama !== $photoPath) {
        Storage::disk('public')->delete($fotoLama);
      }

      return response()->json([
        'status'  => 'success',
        'message' => 'Data Siswa berhasil diperbarui.'
      ], 200);
    } catch (\Exception $e) {
      DB::rollback();
      // Berkas foto baru yang gagal tercatat tidak jadi yatim;
      // foto lama utuh karena baru dihapus sesudah commit.
      if ($photoPath && $photoPath !== $fotoLama) {
        Storage::disk('public')->delete($photoPath);
      }
      return response()->json([
        'status'  => 'error',
        'message' => 'Gagal memperbarui data: ' . $e->getMessage(),
      ], 500);
    }
  }

  public function registrasi(Request $request, $id)
  {
    $request->validate([
      'status'         => 'required|in:aktif,mutasi,lulus,keluar,meninggal',
      'tanggal_keluar' => 'required_unless:status,aktif|nullable|date',
      'alasan'         => 'nullable|string|max:255',
      'sekolah_tujuan' => 'nullable|string|max:255',
    ]);

    $user = Auth::user();
    $this->pastikanSiswaKonteksSekolah((int) $id);

    DB::beginTransaction();
    try {
      // Ambil registrasi TERBARU global; untuk non-Admin ia
      // sudah dipastikan milik sekolah konteks di atas, jadi
      // sekolah asal tidak bisa mengubah status siswa yang
      // sudah pindah.
      $registrasi = SiswaRegistrasi::withoutGlobalScopes()
        ->where('siswa_id', $id)
        ->latest('id')
        ->firstOrFail();

      $isAktif = $request->status === 'aktif';

      $registrasi->update([
        'status'         => $request->status,
        'tanggal_keluar' => $isAktif ? null : $request->tanggal_keluar,
        'alasan'         => $isAktif ? null : $request->alasan,
        // Sekolah tujuan hanya bermakna untuk mutasi
        'sekolah_tujuan' => $request->status === 'mutasi' ? $request->sekolah_tujuan : null,
      ]);

      // Sinkronkan status di tabel siswa (dipakai oleh tabel())
      Siswa::where('id', $id)->update(['status' => $request->status]);

      // Keanggotaan rombel tidak disentuh: barisnya berlaku untuk
      // semesternya masing-masing. Siswa yang keluar/lulus hilang
      // dari daftar siswa lewat saringan registrasi terbaru aktif,
      // dan dari roster presensi lewat batas tanggal_keluar ini.

      DB::commit();

      return response()->json([
        'status'  => 'success',
        'message' => 'Status siswa berhasil diperbarui menjadi ' . ucfirst($request->status) . '.',
      ]);
    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
      DB::rollBack();
      return response()->json(['status' => 'error', 'message' => 'Data registrasi siswa tidak ditemukan.'], 404);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json(['status' => 'error', 'message' => 'Gagal mengubah status: ' . $e->getMessage()], 500);
    }
  }

  // =========================================================================
  // DOWNLOAD TEMPLATE EXCEL
  // =========================================================================
  public function downloadTemplate()
  {
    $path = public_path('templates/template-import-siswa.xlsx');

    if (!file_exists($path)) {
      return response()->json(['message' => 'Template tidak ditemukan.'], 404);
    }

    return response()->download($path, 'template-import-siswa.xlsx');
  }

  // =========================================================================
  // IMPORT SISWA DARI EXCEL
  // =========================================================================
  public function import(Request $request)
  {
    $user    = Auth::user();
    $isAdmin = $user->hasRole('Admin');

    // Validasi request
    $request->validate([
      'file_excel' => 'required|file|mimes:xlsx,xls|max:5120', // max 5MB
      'sekolah_id' => $isAdmin ? 'required|exists:tabel_sekolah,id' : 'nullable',
    ]);

    // Tentukan sekolah_id: Admin dari body, non-Admin selalu
    // sekolah PTK-nya (tanpa PTK = 403, bukan 500)
    $sekolahId = $isAdmin
      ? $request->integer('sekolah_id')
      : $this->wajibKonteksSekolahAktifId();

    if (!$sekolahId) {
      return response()->json([
        'message' => 'Sekolah tidak ditemukan.',
      ], 422);
    }

    try {
      $import = new SiswaImport($sekolahId);
      Excel::import($import, $request->file('file_excel'));

      // Jika ada error validasi — batalkan semua, kirim report
      if ($import->hasErrors()) {
        return response()->json([
          'status'  => 'error',
          'message' => 'Import dibatalkan. Terdapat ' . count($import->getErrors()) . ' kesalahan.',
          'errors'  => $import->getErrors(),
          'total_error' => count($import->getErrors()),
        ], 422);
      }

      return response()->json([
        'status'   => 'success',
        'message'  => 'Berhasil mengimport ' . $import->getBerhasil() . ' data siswa.',
        'berhasil' => $import->getBerhasil(),
      ]);
    } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
      return response()->json([
        'status'  => 'error',
        'message' => 'File Excel tidak valid.',
        'errors'  => [['baris' => '-', 'kolom' => 'File', 'nilai' => '-', 'pesan' => $e->getMessage()]],
      ], 422);
    } catch (\Exception $e) {
      return response()->json([
        'status'  => 'error',
        'message' => 'Gagal memproses file: ' . $e->getMessage(),
      ], 500);
    }
  }

  public function export(Request $request)
  {
    $user = Auth::user();

    $sekolahId = $user->hasRole('Admin')
      ? $request->input('sekolah_id')
      : $this->wajibKonteksSekolahAktifId();

    $rombelId = $request->input('rombel_id');

    // Guru hanya boleh mengekspor rombel yang ia wali kelasi
    if (
      $rombelId && $user->hasRole('Guru') && !$user->hasRole('Operator Sekolah')
    ) {
      $milikGuru = \App\Models\Rombel::where('id', $rombelId)
        ->where('ptk_id', $user->ptk?->id)
        ->exists();
      abort_unless($milikGuru, 403, 'Rombel ini bukan kelas yang Anda ampu.');
    }

    $semesterId = session('semester_id');

    return Excel::download(
      new SiswaExport($sekolahId, $rombelId, $semesterId),
      'data-siswa-' . now()->format('Ymd-His') . '.xlsx'
    );
  }

  public function statsPivotUsia(Request $request): JsonResponse
  {
    $user = Auth::user();

    // Tingkat diambil dari ROMBEL pada semester tampilan — BUKAN dari
    // registrasi. Tingkat pada registrasi adalah tingkat saat siswa
    // DITERIMA dan memang dikunci begitu siswa masuk rombel (lihat
    // update(): "HANYA update tingkat jika BELUM ada di anggota
    // rombel"), sedangkan kenaikan kelas hidup di keanggotaan rombel.
    // Versi lama membaca tingkat registrasi, sehingga hampir semua
    // siswa menumpuk di tingkat penerimaannya (umumnya tingkat 1).
    // Populasi & saringannya disamakan dengan pivot agama: anggota
    // rombel semester tampilan yang registrasi terbarunya aktif.
    $sekolahId = $user->hasRole('Admin')
      ? ($request->filled('sekolah_id') ? $request->integer('sekolah_id') : null)
      : $user->ptk?->sekolah_id;
    $semesterId = session('semester_id')
      ?: Semester::where('is_active', true)->value('id');

    $anggota = RombelAnggota::with(['siswa:id,tgl_lahir', 'rombel:id,tingkat,sekolah_id,semester_id'])
      ->whereHas('siswa.registrasiTerbaru', function ($q) use ($sekolahId) {
        $q->where('status', 'aktif')
          ->when($sekolahId, fn($qq) => $qq->where('sekolah_id', $sekolahId));
      })
      ->whereHas('rombel', function ($q) use ($sekolahId, $semesterId) {
        $q->when($sekolahId, fn($qq) => $qq->where('sekolah_id', $sekolahId))
          ->when($semesterId, fn($qq) => $qq->where('semester_id', $semesterId));
      })
      ->get();

    // Usia dihitung per tanggal pilihan (bawaan hari ini) —
    // mis. untuk laporan keadaan siswa per 31 Desember.
    $perTanggal = \Carbon\Carbon::today();
    if ($request->filled('tanggal')) {
      $request->validate(['tanggal' => 'date']);
      $perTanggal = \Carbon\Carbon::parse($request->input('tanggal'))->startOfDay();
    }

    $pivot = []; // [tingkat][usia] = count
    $usiaSet = [];
    $sudahDihitung = [];

    foreach ($anggota as $a) {
      if (!$a->rombel || !$a->siswa || !$a->siswa->tgl_lahir) continue;
      $tingkat = $a->rombel->tingkat;

      // Satu siswa paling banyak dihitung satu kali per tingkat.
      $kunci = $tingkat . ':' . $a->siswa_id;
      if (isset($sudahDihitung[$kunci])) continue;
      $sudahDihitung[$kunci] = true;

      $tglLahir = \Carbon\Carbon::parse($a->siswa->tgl_lahir);
      if ($tglLahir->gt($perTanggal)) continue; // belum lahir pada tanggal itu
      $usia = (int) $tglLahir->diffInYears($perTanggal);

      $pivot[$tingkat][$usia] = ($pivot[$tingkat][$usia] ?? 0) + 1;
      $usiaSet[$usia] = true;
    }

    ksort($pivot);
    ksort($usiaSet);
    $usiaList = array_keys($usiaSet);

    $rows = [];
    $colTotals = array_fill_keys($usiaList, 0);
    $grandTotal = 0;

    foreach ($pivot as $tingkat => $counts) {
      $rowTotal = 0;
      $cells = [];

      foreach ($usiaList as $usia) {
        $count = $counts[$usia] ?? 0;
        $cells[$usia] = $count;
        $rowTotal += $count;
        $colTotals[$usia] += $count;
      }

      $grandTotal += $rowTotal;

      $rows[] = [
        'tingkat' => $tingkat,
        'cells'   => $cells,
        'total'   => $rowTotal,
      ];
    }

    return response()->json([
      'tanggal'    => $perTanggal->toDateString(),
      'usiaList'   => $usiaList,
      'rows'       => $rows,
      'colTotals'  => $colTotals,
      'grandTotal' => $grandTotal,
    ]);
  }

  public function statsPivotAgama(Request $request)
  {
    $user = Auth::user();
    $isAdmin = $user->hasRole('Admin');
    $sekolahId = $isAdmin ? null : $user->ptk?->sekolah?->id;
    // Semester tampilan: pilihan sesi, cadangan semester aktif (sama
    // seperti DashboardController).
    $semesterId = session('semester_id')
      ?: Semester::where('is_active', true)->value('id');

    $agamaList = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Lainnya'];

    // SELALU hanya siswa aktif menurut definisi baku (registrasi terbaru
    // aktif) — versi lama hanya menyaring bila semester sesi = semester
    // aktif, sehingga di semester lain siswa keluar/lulus ikut terhitung.
    // Untuk Admin tanpa konteks sekolah, saringan sekolah pada registrasi
    // dilewati; untuk pengguna sekolah, registrasi terbarunya juga harus
    // berada di sekolah ini.
    $anggota = RombelAnggota::with(['siswa:id,agama', 'rombel:id,tingkat,sekolah_id,semester_id'])
      ->whereHas('siswa.registrasiTerbaru', function ($q) use ($sekolahId) {
        $q->where('status', 'aktif')
          ->when($sekolahId, fn($qq) => $qq->where('sekolah_id', $sekolahId));
      })
      ->whereHas('rombel', function ($q) use ($sekolahId, $semesterId) {
        $q->when($sekolahId, fn($qq) => $qq->where('sekolah_id', $sekolahId))
          ->when($semesterId, fn($qq) => $qq->where('semester_id', $semesterId));
      })
      ->get();

    $rows = [];
    $colTotals = array_fill_keys($agamaList, 0);
    $grandTotal = 0;
    $sudahDihitung = [];

    foreach ($anggota as $a) {
      if (!$a->rombel || !$a->siswa) continue;
      $tingkat = $a->rombel->tingkat;

      // Satu siswa paling banyak dihitung satu kali per tingkat.
      $kunci = $tingkat . ':' . $a->siswa_id;
      if (isset($sudahDihitung[$kunci])) continue;
      $sudahDihitung[$kunci] = true;

      // Nilai agama di luar daftar baku (kosong / ejaan lain) masuk
      // 'Lainnya', supaya total baris selalu sama dengan jumlah kolom.
      $agama = trim((string) ($a->siswa->agama ?? ''));
      if (!in_array($agama, $agamaList, true)) {
        $agama = 'Lainnya';
      }

      if (!isset($rows[$tingkat])) {
        $rows[$tingkat] = ['tingkat' => $tingkat, 'cells' => array_fill_keys($agamaList, 0), 'total' => 0];
      }

      $rows[$tingkat]['cells'][$agama]++;
      $rows[$tingkat]['total']++;
      $colTotals[$agama]++;
      $grandTotal++;
    }

    ksort($rows);

    // Tampilkan hanya agama yang ada isinya (total kolom > 0). Kolom
    // kosong dibuang dari daftar, dari tiap baris, dan dari total kolom.
    $agamaTampil = array_values(array_filter($agamaList, fn($a) => $colTotals[$a] > 0));
    foreach ($rows as $tingkat => $row) {
      $rows[$tingkat]['cells'] = array_intersect_key($row['cells'], array_flip($agamaTampil));
    }

    return response()->json([
      'agamaList'  => $agamaTampil,
      'rows'       => array_values($rows),
      'colTotals'  => array_intersect_key($colTotals, array_flip($agamaTampil)),
      'grandTotal' => $grandTotal,
    ]);
  }

  // ── Proses kelulusan massal & alumni ──────────────────────────────

  /**
   * Konteks sekolah untuk halaman kelulusan/alumni: operator memakai
   * sekolah PTK-nya; Admin bisa memilih lewat parameter sekolah_id.
   */
  private function konteksSekolahId(Request $request): ?int
  {
    // Aturan bersama: Admin memilih lewat sekolah_id/sesi,
    // non-Admin selalu sekolah PTK-nya (parameter request
    // tidak mengalahkan), tanpa PTK = 403.
    return $this->konteksSekolahAktifId();
  }

  /**
   * Halaman alumni: siswa yang registrasi terakhirnya di sekolah ini
   * berstatus lulus — tampilan tersaring dari data registrasi, tanpa
   * tabel alumni terpisah. Disaring per tahun pelajaran kelulusan
   * (diturunkan dari tanggal_keluar); bawaan tahun pelajaran tepat
   * di bawah tahun pelajaran semester aktif.
   */
  public function alumni(Request $request)
  {
    $sekolahId = $this->konteksSekolahId($request);
    if (!$sekolahId) {
      return redirect()->route('siswa.index')
        ->with('error', 'Konteks sekolah tidak ditemukan. Untuk Admin, buka halaman ini dengan parameter sekolah_id.');
    }

    $semesterAktif = Semester::find((int) session('semester_id'));
    $tpSebelumnya  = $semesterAktif
      ? $this->tahunPelajaranSebelumnya($semesterAktif->tahun_pelajaran)
      : null;

    $semuaAlumni = Siswa::with([
        'registrasiTerbaru',
        'rombelAnggota' => fn($q) => $q->with('rombel.semester')->latest('id'),
      ])
      ->whereHas('registrasiTerbaru', fn($q) => $q
        ->where('sekolah_id', $sekolahId)
        ->where('status', 'lulus'))
      ->orderBy('nama_siswa')
      ->get()
      ->map(function ($siswa) {
        $siswa->tp_lulus = $this->tahunPelajaranDariTanggal(
          $siswa->registrasiTerbaru?->tanggal_keluar
        );
        return $siswa;
      });

    $tpList = $semuaAlumni->pluck('tp_lulus')->filter()->unique()
      ->sortDesc()->values();
    if ($tpSebelumnya && !$tpList->contains($tpSebelumnya)) {
      $tpList = $tpList->push($tpSebelumnya)->sortDesc()->values();
    }

    $tpDipilih = $request->get('tp') ?: $tpSebelumnya ?: $tpList->first();
    $alumni = $semuaAlumni
      ->filter(fn($s) => $s->tp_lulus === $tpDipilih)
      ->values();
    foreach ($alumni as $siswa) {
      $siswa->bisa_batal = $tpSebelumnya !== null && $siswa->tp_lulus === $tpSebelumnya;
    }

    return view('content.siswa.alumni', compact('alumni', 'tpList', 'tpDipilih', 'sekolahId'));
  }

  /**
   * Batalkan kelulusan seorang alumni: registrasinya dibuka lagi
   * sebagai aktif supaya siswa bisa dimasukkan ke rombel kembali.
   * Hanya untuk kelulusan tahun pelajaran tepat di bawah tahun
   * pelajaran semester aktif (jendela koreksi tahun berjalan);
   * keanggotaan rombel yang sudah tertutup tidak diubah.
   */
  public function batalkanKelulusan(Request $request, $id)
  {
    $sekolahId = $this->konteksSekolahId($request);
    if (!$sekolahId) {
      return back()->with('error', 'Konteks sekolah tidak ditemukan.');
    }

    $registrasi = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $id)
      ->latest('id')
      ->first();

    // Hanya kelulusan yang masih registrasi TERBARU global di
    // sekolah konteks yang bisa dibatalkan; alumni yang sudah
    // terdaftar di sekolah lain tidak dibuka lagi dari sini.
    if ($registrasi && ((int) $registrasi->sekolah_id !== (int) $sekolahId
      || $registrasi->status !== 'lulus')) {
      $registrasi = null;
    }

    if (!$registrasi) {
      return back()->with('error', 'Data kelulusan siswa tidak ditemukan.');
    }

    $semesterAktif = Semester::find((int) session('semester_id'));
    $tpSebelumnya  = $semesterAktif
      ? $this->tahunPelajaranSebelumnya($semesterAktif->tahun_pelajaran)
      : null;

    if (!$tpSebelumnya
      || $this->tahunPelajaranDariTanggal($registrasi->tanggal_keluar) !== $tpSebelumnya) {
      return back()->with('error', 'Pembatalan hanya untuk kelulusan tahun pelajaran tepat di bawah tahun pelajaran sekarang.');
    }

    DB::beginTransaction();
    try {
      $registrasi->update([
        'status'         => 'aktif',
        'tanggal_keluar' => null,
        'alasan'         => null,
      ]);

      Siswa::where('id', $id)->update(['status' => 'aktif']);

      DB::commit();
    } catch (\Exception $e) {
      DB::rollBack();
      return back()->with('error', 'Gagal membatalkan kelulusan: ' . $e->getMessage());
    }

    return back()->with('success', 'Kelulusan dibatalkan. Siswa kembali aktif dan bisa dimasukkan ke rombel.');
  }

  /**
   * Batalkan status keluar seorang siswa: registrasinya dibuka lagi
   * sebagai aktif supaya bisa dimasukkan ke rombel kembali. Syarat:
   * (1) registrasi keluar itu masih registrasi TERBARU siswa secara
   * keseluruhan — bila sudah ada registrasi lebih baru di sekolah
   * mana pun, siswa dianggap sudah terdaftar di sekolah lain;
   * (2) tanggal keluarnya masih dalam tahun pelajaran yang sama
   * dengan semester aktif.
   */
  public function batalkanKeluar(Request $request, $id)
  {
    $sekolahId = $this->konteksSekolahId($request);
    if (!$sekolahId) {
      return back()->with('error', 'Konteks sekolah tidak ditemukan.');
    }

    // withoutGlobalScopes: pemeriksaan harus melihat registrasi di
    // SEMUA sekolah, bukan hanya yang terlihat oleh SekolahScope
    $registrasi = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $id)
      ->latest('id')
      ->first();

    if (!$registrasi
      || (int) $registrasi->sekolah_id !== (int) $sekolahId
      || !in_array($registrasi->status, ['keluar', 'mutasi', 'meninggal'])) {
      return back()->with('error', 'Pembatalan tidak tersedia: siswa sudah terdaftar di sekolah lain atau status terakhirnya bukan keluar.');
    }

    $semesterAktif = Semester::find((int) session('semester_id'));
    if (!$semesterAktif
      || $this->tahunPelajaranDariTanggal($registrasi->tanggal_keluar) !== $semesterAktif->tahun_pelajaran) {
      return back()->with('error', 'Pembatalan keluar hanya bisa dilakukan pada tahun pelajaran yang sama dengan tahun keluarnya.');
    }

    DB::beginTransaction();
    try {
      $registrasi->update([
        'status'         => 'aktif',
        'tanggal_keluar' => null,
        'alasan'         => null,
        'sekolah_tujuan' => null,
      ]);

      Siswa::where('id', $id)->update(['status' => 'aktif']);

      DB::commit();
    } catch (\Exception $e) {
      DB::rollBack();
      return back()->with('error', 'Gagal membatalkan status keluar: ' . $e->getMessage());
    }

    return back()->with('success', 'Status keluar dibatalkan. Siswa kembali aktif dan bisa dimasukkan ke rombel.');
  }

  /**
   * Halaman siswa keluar: siswa yang registrasi terakhirnya di
   * sekolah ini berakhir bukan karena lulus — keluar, mutasi, atau
   * meninggal — dengan saringan per status.
   */
  /**
   * Pencarian siswa yang SUDAH ada di aplikasi (untuk mutasi
   * masuk): lintas sekolah, karena siswa pindahan justru
   * terdaftar di sekolah lain. Yang dikembalikan hanya ringkasan
   * secukupnya — identitas, registrasi terakhir secara global,
   * dan penanda apakah ia sudah aktif di sekolah ini.
   */
  public function cariTerdaftar(Request $request)
  {
    $q = trim((string) $request->query('q', ''));

    if (mb_strlen($q) < 3) {
      return response()->json(['data' => []]);
    }

    $sekolahId = $this->konteksSekolahId($request);

    $siswa = Siswa::query()
      // Pencarian hanya nama/NISN: mencari lewat NIK membuat
      // endpoint ini jadi alat memastikan NIK siswa sekolah
      // lain, padahal mutasi masuk cukup nama/NISN.
      ->where(function ($w) use ($q) {
        $w->where('nama_siswa', 'like', "%{$q}%")
          ->orWhere('nisn', 'like', "%{$q}%");
      })
      ->with(['registrasiTerbaru' => fn($r) => $r->withoutGlobalScopes()->with('sekolah.detailTerbaru')])
      ->orderBy('nama_siswa')
      ->limit(15)
      ->get();

    $aktifDiSini = $sekolahId
      ? SiswaRegistrasi::withoutGlobalScopes()
        ->where('sekolah_id', $sekolahId)
        ->where('status', 'aktif')
        ->whereIn('siswa_id', $siswa->pluck('id'))
        ->pluck('siswa_id')
        ->all()
      : [];

    $data = $siswa->map(function ($s) use ($aktifDiSini) {
      $reg = $s->registrasiTerbaru;

      // Hanya ringkasan untuk membedakan siswa dan menilai
      // mutasi: nama, NISN, sekolah/status/tingkat terakhir.
      // NIK dan tanggal lahir TIDAK dikembalikan — keduanya
      // data pribadi siswa sekolah lain yang tidak dibutuhkan
      // untuk mutasi masuk (biodata lengkap terbaca sesudah
      // siswa resmi terdaftar di sekolah ini).
      return [
        'id'            => $s->id,
        'nama_siswa'    => $s->nama_siswa,
        'nisn'          => $s->nisn,
        'terakhir'      => $reg ? [
          'sekolah' => $reg->sekolah?->detailTerbaru?->nama_sekolah ?? ('Sekolah #' . $reg->sekolah_id),
          'status'  => $reg->status,
          'tingkat' => $reg->tingkat,
        ] : null,
        'aktif_di_sini' => in_array($s->id, $aktifDiSini),
      ];
    });

    return response()->json(['data' => $data]);
  }

  /**
   * Mutasi masuk: membuatkan registrasi baru di sekolah ini untuk
   * siswa yang sudah ada di aplikasi — baris tabel_siswa yang sama
   * dipakai lagi, tidak ada siswa ganda. Kebijakan: DIBLOKIR
   * selama siswa masih berstatus aktif di sekolah lain; sekolah
   * asal harus menutup pendaftarannya dulu (status mutasi).
   */
  public function mutasiMasuk(Request $request)
  {
    $sekolahId = $this->konteksSekolahId($request);

    if (!$sekolahId) {
      return response()->json(['status' => 'error', 'message' => 'Konteks sekolah tidak ditemukan untuk akun Anda.'], 422);
    }

    $request->validate([
      'siswa_id'         => 'required|exists:tabel_siswa,id',
      'tanggal_diterima' => 'required|date',
      'tingkat'          => 'required|integer|min:1|max:12',
      'nis'              => [
        'required',
        'string',
        // NIS harus unik per sekolah terhadap siswa LAIN; NIS
        // lamanya sendiri di sekolah ini boleh dipakai lagi —
        // untuk siswa yang mutasi keluar lalu kembali ke sini
        Rule::unique('tabel_siswa_registrasi', 'nis')
          ->where('sekolah_id', $sekolahId)
          ->where('siswa_id', '!=', $request->integer('siswa_id')),
      ],
      'rombel_id'        => 'nullable|exists:tabel_rombel,id',
    ]);

    $siswa = Siswa::findOrFail($request->siswa_id);

    // Sudah aktif di sekolah ini?
    $aktifDiSini = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $siswa->id)
      ->where('sekolah_id', $sekolahId)
      ->where('status', 'aktif')
      ->exists();

    if ($aktifDiSini) {
      return response()->json(['status' => 'error', 'message' => 'Siswa ini sudah terdaftar aktif di sekolah Anda.'], 422);
    }

    // Masih aktif di sekolah lain? Blokir — kebijakan mutasi masuk
    $aktifDiLain = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $siswa->id)
      ->where('status', 'aktif')
      ->where('sekolah_id', '!=', $sekolahId)
      ->with('sekolah.detailTerbaru')
      ->latest('id')
      ->first();

    if ($aktifDiLain) {
      $namaAsal = $aktifDiLain->sekolah?->detailTerbaru?->nama_sekolah ?? 'sekolah lain';

      return response()->json([
        'status'  => 'error',
        'message' => "Siswa ini masih berstatus aktif di {$namaAsal}. Mutasi masuk diblokir — sekolah asal harus menutup pendaftarannya (status mutasi) terlebih dahulu.",
      ], 422);
    }

    // Penempatan rombel: hanya rombel sekolah ini, semester aktif
    $rombel = null;
    if ($request->filled('rombel_id')) {
      $rombel = Rombel::findOrFail($request->rombel_id);

      if ((int) $rombel->sekolah_id !== (int) $sekolahId) {
        return response()->json(['status' => 'error', 'message' => 'Rombel tujuan bukan milik sekolah Anda.'], 422);
      }

      $semesterAktif = Semester::where('is_active', 1)->first();
      if (!$semesterAktif || (int) $rombel->semester_id !== (int) $semesterAktif->id) {
        return response()->json(['status' => 'error', 'message' => 'Penempatan rombel hanya bisa ke rombel semester aktif.'], 422);
      }
    }

    // Sekolah asal yang dicatat: sekolah registrasi terakhirnya
    $terakhir = SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $siswa->id)
      ->with('sekolah.detailTerbaru')
      ->latest('id')
      ->first();
    $sekolahAsal = $terakhir?->sekolah?->detailTerbaru?->nama_sekolah;

    try {
      DB::transaction(function () use ($request, $siswa, $sekolahId, $sekolahAsal, $rombel) {
        SiswaRegistrasi::create([
          'siswa_id'          => $siswa->id,
          'sekolah_id'        => $sekolahId,
          'nis'               => $request->nis,
          'jenis_pendaftaran' => 'Pindahan',
          'tingkat'           => $request->tingkat,
          'tanggal_diterima'  => $request->tanggal_diterima,
          'sekolah_asal'      => $sekolahAsal,
          'status'            => 'aktif',
        ]);

        // Selaraskan status global siswa seperti alur status lain
        $siswa->update(['status' => 'aktif']);

        if ($rombel) {
          RombelAnggota::updateOrCreate(
            [
              'siswa_id'    => $siswa->id,
              'semester_id' => $rombel->semester_id,
              'sekolah_id'  => $sekolahId,
            ],
            ['rombel_id' => $rombel->id]
          );
        }
      });
    } catch (\Exception $e) {
      return response()->json(['status' => 'error', 'message' => 'Gagal memproses mutasi masuk: ' . $e->getMessage()], 500);
    }

    return response()->json([
      'status'  => 'success',
      'message' => 'Mutasi masuk berhasil: ' . $siswa->nama_siswa . ' kini terdaftar di sekolah Anda'
        . ($rombel ? ' dan ditempatkan di rombel ' . $rombel->nama_rombel : '') . '.',
    ]);
  }

  public function siswaKeluar(Request $request)
  {
    $sekolahId = $this->konteksSekolahId($request);
    if (!$sekolahId) {
      return redirect()->route('siswa.index')
        ->with('error', 'Konteks sekolah tidak ditemukan. Untuk Admin, buka halaman ini dengan parameter sekolah_id.');
    }

    $statusPilihan = ['keluar', 'mutasi', 'meninggal'];
    $statusDipilih = $request->get('status', 'semua');
    if ($statusDipilih !== 'semua' && !in_array($statusDipilih, $statusPilihan)) {
      $statusDipilih = 'semua';
    }

    $semesterAktif = Semester::find((int) session('semester_id'));
    $tpAktif       = $semesterAktif?->tahun_pelajaran;

    $siswaKeluar = Siswa::with([
        'registrasiTerbaru',
        'rombelAnggota' => fn($q) => $q->with('rombel.semester')->latest('id'),
      ])
      ->whereHas('registrasiTerbaru', function ($q) use ($sekolahId, $statusPilihan, $statusDipilih) {
        $q->where('sekolah_id', $sekolahId);
        if ($statusDipilih === 'semua') {
          $q->whereIn('status', $statusPilihan);
        } else {
          $q->where('status', $statusDipilih);
        }
      })
      ->get()
      ->map(function ($siswa) use ($tpAktif) {
        // Tombol batal keluar hanya untuk yang keluar pada tahun
        // pelajaran yang sama dengan semester aktif; syarat "belum
        // terdaftar di sekolah lain" ditegakkan ulang di server
        // pada batalkanKeluar()
        $siswa->bisa_batal = $tpAktif !== null
          && $this->tahunPelajaranDariTanggal($siswa->registrasiTerbaru?->tanggal_keluar) === $tpAktif;
        return $siswa;
      })
      ->sortByDesc(fn($s) => $s->registrasiTerbaru?->tanggal_keluar ?? '')
      ->values();

    // Surat Pindah (anak modul Surat Keluar): peta registrasi →
    // surat aktifnya, untuk tombol buat/cetak per baris mutasi.
    // Hanya berjalan bila fitur surat-keluar aktif untuk sekolah
    // pengguna; sekolah tanpa fitur tidak berubah sama sekali.
    $fiturSurat = FiturHelper::punya('surat-keluar');
    $bisaKelolaSurat = Auth::user()->hasAnyRole(['Operator Sekolah', 'Tata Usaha']);
    $suratPindah = collect();
    if ($fiturSurat && Schema::hasColumn('tabel_surat_keluar', 'sumber')) {
      $regIds = $siswaKeluar->map(fn($s) => $s->registrasiTerbaru?->id)->filter();
      if ($regIds->isNotEmpty()) {
        $suratPindah = SuratKeluar::where('sumber', 'surat-pindah')
          ->whereIn('sumber_id', $regIds)
          ->where('status', 'terbit')
          ->get()
          ->keyBy('sumber_id');
      }
    }

    return view('content.siswa.keluar', compact(
      'siswaKeluar',
      'statusDipilih',
      'sekolahId',
      'fiturSurat',
      'bisaKelolaSurat',
      'suratPindah'
    ));
  }

  /**
   * Tahun pelajaran dari sebuah tanggal: Jul–Des tahun Y masuk
   * tahun pelajaran Y/(Y+1) (semester Ganjil); Jan–Jun tahun Y
   * masuk (Y-1)/Y (semester Genap).
   */
  private function tahunPelajaranDariTanggal($tanggal): ?string
  {
    if (!$tanggal) {
      return null;
    }

    $carbon = \Carbon\Carbon::parse($tanggal);
    $tahun  = (int) $carbon->format('Y');

    return $carbon->month >= 7
      ? $tahun . '/' . ($tahun + 1)
      : ($tahun - 1) . '/' . $tahun;
  }

  /** Tahun pelajaran tepat sebelum "YYYY/YYYY". */
  private function tahunPelajaranSebelumnya(string $tahunPelajaran): string
  {
    $bagian = explode('/', $tahunPelajaran);
    if (count($bagian) !== 2) {
      return $tahunPelajaran;
    }

    return ((int) $bagian[0] - 1) . '/' . ((int) $bagian[1] - 1);
  }
}
