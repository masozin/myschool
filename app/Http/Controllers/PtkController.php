<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Support\KompresGambar;
use App\Models\User;
use App\Models\Sekolah;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class PtkController extends Controller
{
  public function index(Request $request)
  {
    $dataSekolah = $this->dataFormPtk();
    $isAdmin = Auth::user()->hasRole('Admin');

    $tab = (string) $request->query('tab', 'semua');
    if (!in_array($tab, ['semua', 'guru', 'tendik', 'pembina', 'tidak_aktif'], true)) {
      $tab = 'semua';
    }
    $cari = trim((string) $request->query('cari', ''));
    $sekolahTerpilih = $isAdmin ? $request->query('sekolah_id') : null;

    // Semua PTK dalam lingkup pengguna dimuat sekali; tab dan
    // pencarian menyaring di browser. Hanya saringan sekolah Admin
    // yang tetap dari server, agar data sekolah lain tidak ikut
    // terkirim. SekolahScope membatasi Operator ke sekolahnya.
    $query = Ptk::with(['sekolah.detailTerbaru', 'user.roles']);
    if ($sekolahTerpilih) {
      $query->where('sekolah_id', $sekolahTerpilih);
    }

    $daftarPtk = $query->orderBy('nama_ptk')->get();

    // Inisial + warna avatar disiapkan di sini agar Blade tetap datar.
    $palet = ['#7367f0', '#28c76f', '#ff9f43', '#ea5455', '#00cfe8', '#1d5cbf'];
    foreach ($daftarPtk as $ptk) {
      $kata = preg_split('/\s+/', trim((string) $ptk->nama_ptk)) ?: ['?'];
      $inisial = mb_strtoupper(mb_substr($kata[0] ?: '?', 0, 1)
        . (count($kata) > 1 ? mb_substr(end($kata), 0, 1) : ''));
      $ptk->setAttribute('inisial', $inisial);
      $ptk->setAttribute('warna_avatar', $palet[($ptk->id ?? 0) % count($palet)]);

      // Kelompok tab sama persis dengan klasifikasi queryPtkTab():
      // tab aktif hanya status 'aktif', Tidak Aktif status selain
      // itu (status null tidak masuk tab mana pun, seperti SQL).
      $kelompok = [];
      if ($ptk->status === 'aktif') {
        $kelompok[] = 'semua';
        if (in_array($ptk->jabatan, ['Kepala Sekolah', 'Guru'], true)) {
          $kelompok[] = 'guru';
        } elseif ($ptk->jabatan === 'Pembina Ekskul') {
          $kelompok[] = 'pembina';
        } else {
          $kelompok[] = 'tendik';
        }
      } elseif ($ptk->status !== null) {
        $kelompok[] = 'tidak_aktif';
      }
      $ptk->setAttribute('kelompok_tab', implode(' ', $kelompok));

      // Teks cari sama dengan saringan server sebelumnya:
      // nama, NIP, jabatan.
      $teksCari = mb_strtolower(trim(
        ($ptk->nama_ptk ?? '') . ' ' . ($ptk->nip ?? '') . ' ' . ($ptk->jabatan ?? '')
      ));
      $ptk->setAttribute('teks_cari', $teksCari);

      // Baris di luar tab/pencarian awal disembunyikan sejak render
      // agar tidak berkedip sebelum saringan browser berjalan.
      $tampilAwal = in_array($tab, $kelompok, true)
        && ($cari === '' || str_contains($teksCari, mb_strtolower($cari)));
      $ptk->setAttribute('tampil_awal', $tampilAwal);

      // Jabatan, peran tambahan, atau peran login
      // berkuasa: tombol hapus/status/reset/generate
      // disembunyikan dari operator, server menolak juga.
      $ptk->setAttribute('akun_berkuasa', $ptk->berkuasa());
    }
    $jumlahTampil = $daftarPtk->where('tampil_awal', true)->count();

    // Sesudah aksi baris berhasil, browser meminta baris segar
    // seluruh lingkup ini lalu menerapkan lagi tab/cari aktifnya.
    if ($request->ajax()) {
      return response()->json([
        'html' => view('content.ptk.partials.baris-tabel', compact(
          'daftarPtk', 'cari', 'isAdmin', 'jumlahTampil'
        ))->render(),
        'jumlah' => $daftarPtk->count(),
      ]);
    }

    return view('content.ptk.index', compact(
      'dataSekolah', 'daftarPtk', 'tab', 'cari', 'sekolahTerpilih', 'isAdmin', 'jumlahTampil'
    ));
  }

  /**
   * Query dasar daftar PTK per tab (dipakai halaman tabel biasa dan
   * endpoint data lama agar klasifikasinya tidak berbeda).
   * SekolahScope membatasi data sesuai sekolah pengguna.
   */
  private function queryPtkTab(string $tab)
  {
    $query = Ptk::with('sekolah.detailTerbaru');

    // PTK tidak aktif (tidak_aktif / pensiun) hanya tampil di tab
    // Tidak Aktif; tab lain hanya PTK aktif, sama seperti definisi
    // PTK aktif di Dashboard (status = 'aktif').
    if ($tab === 'tidak_aktif') {
      $query->where('status', '!=', 'aktif');
    } else {
      $query->where('status', 'aktif');
    }

    if ($tab === 'guru') {
      $query->whereIn('jabatan', ['Kepala Sekolah', 'Guru']);
    } elseif ($tab === 'pembina') {
      $query->where('jabatan', 'Pembina Ekskul');
    } elseif ($tab === 'tendik') {
      $query->where(fn ($q) => $q
        ->whereNotIn('jabatan', ['Kepala Sekolah', 'Guru', 'Pembina Ekskul'])
        ->orWhereNull('jabatan'));
    }

    return $query;
  }

  /**
   * Data pendukung form PTK (halaman penuh): daftar sekolah hanya
   * untuk Admin, sama seperti yang disiapkan index().
   */
  private function dataFormPtk(): array
  {
    $dataSekolah = [];

    if (Auth::user()->hasRole('Admin')) {
      $dataSekolah = Sekolah::with(['detailTerbaru' => function ($q) {
        $q->select('id', 'nama_sekolah');
      }])->get();
    }

    return $dataSekolah;
  }

  /** Halaman form tambah PTK (mode buat: tanpa data PTK). */
  public function buat()
  {
    $dataSekolah = $this->dataFormPtk();
    $ptk = null;
    $modeUbah = false;
    $jabatanTerkunci = false;

    return view('content.ptk.form', compact(
      'dataSekolah', 'ptk', 'modeUbah', 'jabatanTerkunci'
    ));
  }

  /** Halaman form ubah PTK (mode ubah: nilai diisi server-side). */
  public function ubah($id)
  {
    // SekolahScope membatasi ke sekolah pengguna.
    $ptk = Ptk::with('user.roles')->findOrFail($id);
    $dataSekolah = $this->dataFormPtk();
    $modeUbah = true;
    // PTK berkuasa (jabatan, peran tambahan, atau peran
    // login) jabatan dan peran tambahannya terkunci bagi
    // operator; data biasa tetap bisa diubah.
    $jabatanTerkunci = !Auth::user()->hasRole('Admin') && $ptk->berkuasa();

    return view('content.ptk.form', compact(
      'dataSekolah', 'ptk', 'modeUbah', 'jabatanTerkunci'
    ));
  }

  public function data(Request $request)
  {
    // Tab halaman PTK: guru | tendik | pembina (Pembina Ekskul =
    // pelatih dari luar sekolah). Klasifikasi sama dengan rekap
    // Dashboard: Guru mencakup Kepala Sekolah; Tendik jabatan lain.
    $tab = (string) $request->query('tab', 'semua');

    return response()->json([
      'data' => $this->queryPtkTab($tab)->get()
    ]);
  }

  public function store(Request $request)
  {

    $sekolahId = Auth::user()->hasRole('Admin')
      ? $request->sekolah_id
      : Auth::user()->ptk->sekolah_id;

    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);
    $namaSekolah = $sekolah->detailTerbaru->nama_sekolah ?? 'sekolah dengan NPSN' . $sekolah->npsn ?? 'Sekolah';

    $rules = [
      'nama_ptk'      => 'required|string|max:255',
      'gelar_depan'   => 'nullable|string|max:50',
      'gelar_belakang' => 'nullable|string|max:100',
      'tempat_lahir'  => 'nullable|string|max:100',
      'tanggal_lahir' => 'nullable|date',
      'photo'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',
      'kode'          => 'nullable|string|max:20',
      'nip'           => 'nullable|digits:18|unique:tabel_ptk,nip',
      'nik'           => 'nullable|digits:16|unique:tabel_ptk,nik',
      'alamat'        => 'nullable|string|max:1000',
      'no_hp'         => 'nullable|string|max:30',
      'no_rekening'   => 'nullable|string|max:30',
      'nama_bank'     => 'nullable|string|max:100',
      'jenis_kelamin' => 'required|in:L,P',
      'jabatan'       => [
        'required',
        'string',
        Rule::in(Ptk::JABATAN_SAH),
        function ($attribute, $value, $fail) use ($sekolahId, $namaSekolah) {
          // Kepala Sekolah maksimal 1 per sekolah, dihitung gabungan
          // jabatan utama + peran tambahan + role akun orang lain.
          if ($value === 'Kepala Sekolah' && $this->peranTerbatasTerisi($sekolahId, $value)) {
            $fail("Jabatan $value sudah terisi di $namaSekolah.");
          }

          // Operator Sekolah sebagai jabatan utama tetap maksimal 1
          // per sekolah dari kolom jabatan saja — peran tambahan
          // Operator untuk guru memang diperbolehkan tanpa batas.
          if ($value === 'Operator Sekolah') {
            $exists = \App\Models\Ptk::where('sekolah_id', $sekolahId)
              ->where('jabatan', $value)
              ->exists();

            if ($exists) {
              $fail("Jabatan $value sudah terisi di $namaSekolah.");
            }
          }
        },
      ],
      'peran_tambahan'   => [
        'nullable',
        'array',
        function ($attribute, $value, $fail) use ($sekolahId, $namaSekolah) {
          // Peran terbatas maksimal 1 orang per sekolah, dihitung
          // dengan aturan gabungan yang sama seperti jabatan utama.
          foreach (['Kepala Sekolah', 'Bendahara'] as $peranTerbatas) {
            if (in_array($peranTerbatas, $value ?? [], true)
              && $this->peranTerbatasTerisi($sekolahId, $peranTerbatas)) {
              $fail("Peran $peranTerbatas sudah terisi di $namaSekolah.");
            }
          }
        },
      ],
      'peran_tambahan.*' => [
        'string',
        Rule::in(Ptk::PERAN_TERKELOLA),
        function ($attribute, $value, $fail) use ($request) {
          if ($value === $request->input('jabatan')) {
            $fail('Peran tambahan tidak boleh sama dengan jabatan utama.');
          }
        },
      ],
      'jenis_kepegawaian' => 'required',
    ];

    // Jika Admin, sekolah_id wajib diisi dari form
    if (Auth::user()->hasRole('Admin')) {
      $rules['sekolah_id'] = 'required|exists:tabel_sekolah,id';
    }

    $validated = $request->validate($rules);

    $peranTambahan = $this->bersihkanPeranTambahan($validated['peran_tambahan'] ?? [], $validated['jabatan']);

    // Pengaman pemberi peran: pada PTK baru jabatan utama dan semua
    // peran tambahan dihitung sebagai penambahan. Aktor non-Admin
    // tidak boleh memberikan jabatan/peran Operator Sekolah, Kepala
    // Sekolah, atau Admin kepada siapa pun, termasuk dirinya.
    $terlarang = $this->penambahanPeranTerlarang(
      array_merge([$validated['jabatan']], $peranTambahan),
      []
    );
    if ($terlarang) {
      return response()->json([
        'message' => 'Akses ditolak. Hanya Admin yang dapat memberikan jabatan/peran: ' . implode(', ', $terlarang) . '.'
      ], 403);
    }

    // Foto disimpan di folder yang sama dengan unggahan lewat profil
    // (UserController): ptk_photos di disk public.
    $pathFoto = $request->hasFile('photo')
      ? KompresGambar::simpan($request->file('photo'), 'ptk_photos', 1200, 82, 'jpg', 'photo')
      : null;

    Ptk::create([
      'nama_ptk'      => $validated['nama_ptk'],
      'gelar_depan'   => $validated['gelar_depan'] ?? null,
      'gelar_belakang' => $validated['gelar_belakang'] ?? null,
      'tempat_lahir'  => $validated['tempat_lahir'] ?? null,
      'tanggal_lahir' => $validated['tanggal_lahir'] ?? null,
      'photo'         => $pathFoto,
      'kode'          => $validated['kode'] ?? null,
      'nip'           => $validated['nip'],
      'nik'           => $validated['nik'] ?? null,
      'alamat'        => $validated['alamat'] ?? null,
      'no_hp'         => $validated['no_hp'] ?? null,
      'no_rekening'   => $validated['no_rekening'] ?? null,
      'nama_bank'     => $validated['nama_bank'] ?? null,
      'jenis_kelamin' => $validated['jenis_kelamin'],
      'jabatan'       => $validated['jabatan'],
      'peran_tambahan' => $peranTambahan ?: null,
      'jenis_kepegawaian' => $validated['jenis_kepegawaian'],
      'sekolah_id'    => $sekolahId, // Set otomatis agar tidak bisa manipulasi sekolah lain
      'user_id'       => null,       // Default null, diisi jika nanti buat akun login untuk guru ini
    ]);

    return response()->json(['message' => 'Data PTK berhasil ditambahkan.']);
  }

  public function edit($id)
  {
    $ptk = Ptk::findOrFail($id);
    return response()->json($ptk);
  }

  public function update(Request $request, $id)
  {
    $ptk = Ptk::findOrFail($id); // Scope akan memastikan user tidak bisa ambil PTK sekolah lain
    $sekolahId = $ptk->sekolah_id; // Ambil sekolah_id dari data PTK yang sedang diedit
    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);
    $namaSekolah = $sekolah->detailTerbaru->nama_sekolah ?? 'sekolah dengna NPSN' . $sekolah->npsn ?? 'sekolah';

    $validated = $request->validate([
      'nama_ptk'      => 'required|string|max:255',
      'gelar_depan'   => 'nullable|string|max:50',
      'gelar_belakang' => 'nullable|string|max:100',
      'tempat_lahir'  => 'nullable|string|max:100',
      'tanggal_lahir' => 'nullable|date',
      'photo'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240',
      'hapus_photo'   => 'nullable|boolean',
      'kode'          => 'nullable|string|max:20',
      'nip'           => 'nullable|digits:18|unique:tabel_ptk,nip,' . $id,
      'nik'           => 'nullable|digits:16|unique:tabel_ptk,nik,' . $id,
      'alamat'        => 'nullable|string|max:1000',
      'no_hp'         => 'nullable|string|max:30',
      'no_rekening'   => 'nullable|string|max:30',
      'nama_bank'     => 'nullable|string|max:100',
      'jenis_kelamin' => 'required|in:L,P',
      'jabatan'       => [
        'required',
        'string',
        function ($attribute, $value, $fail) use ($ptk) {
          // Jabatan harus dari daftar sah. Nilai lama yang sama
          // persis tetap boleh disimpan agar data lama di luar
          // daftar tidak mengunci edit biasa; menggantinya hanya
          // boleh ke jabatan sah.
          if (!in_array($value, Ptk::JABATAN_SAH, true) && $value !== $ptk->jabatan) {
            $fail('Jabatan tidak dikenal. Pilih jabatan dari daftar yang tersedia.');
          }
        },
        function ($attribute, $value, $fail) use ($sekolahId, $id, $namaSekolah) {
          // Kepala Sekolah maksimal 1 per sekolah, dihitung gabungan
          // jabatan utama + peran tambahan + role akun orang lain.
          if ($value === 'Kepala Sekolah' && $this->peranTerbatasTerisi($sekolahId, $value, $id)) {
            $fail("Jabatan $value sudah terisi di $namaSekolah.");
          }

          // Operator Sekolah sebagai jabatan utama tetap maksimal 1
          // per sekolah dari kolom jabatan saja — peran tambahan
          // Operator untuk guru memang diperbolehkan tanpa batas.
          if ($value === 'Operator Sekolah') {
            $exists = \App\Models\Ptk::where('sekolah_id', $sekolahId)
              ->where('jabatan', $value)
              ->where('id', '!=', $id) // Kecuali dirinya sendiri (karena sedang edit)
              ->exists();

            if ($exists) {
              $fail("Jabatan $value sudah terisi di $namaSekolah.");
            }
          }
        },
      ],
      'peran_tambahan'   => [
        'nullable',
        'array',
        function ($attribute, $value, $fail) use ($sekolahId, $id, $namaSekolah) {
          // Peran terbatas maksimal 1 orang per sekolah, dihitung
          // dengan aturan gabungan yang sama seperti jabatan utama.
          foreach (['Kepala Sekolah', 'Bendahara'] as $peranTerbatas) {
            if (in_array($peranTerbatas, $value ?? [], true)
              && $this->peranTerbatasTerisi($sekolahId, $peranTerbatas, $id)) {
              $fail("Peran $peranTerbatas sudah terisi di $namaSekolah.");
            }
          }
        },
      ],
      'peran_tambahan.*' => [
        'string',
        Rule::in(Ptk::PERAN_TERKELOLA),
        function ($attribute, $value, $fail) use ($request) {
          if ($value === $request->input('jabatan')) {
            $fail('Peran tambahan tidak boleh sama dengan jabatan utama.');
          }
        },
      ],
    ]);

    // Simpan jabatan lama sebelum diupdate untuk pengecekan
    $jabatanLama = $ptk->jabatan;
    $peranLama = $ptk->peran_tambahan ?? [];

    // Peran tambahan yang tidak dikirim dianggap dikosongkan: form
    // edit selalu menampilkan checkbox-nya, jadi kotak yang tidak
    // dicentang memang berarti peran itu dicabut.
    $peranTambahan = $this->bersihkanPeranTambahan($request->input('peran_tambahan', []), $validated['jabatan']);
    $validated['peran_tambahan'] = $peranTambahan ?: null;

    // Pengaman pemberi peran bagi aktor non-Admin:
    // - tidak boleh menaikkan jabatan menjadi berkuasa (Kepala
    //   Sekolah / Operator Sekolah / Admin);
    // - tidak boleh mengubah jabatan ATAU peran tambahan PTK
    //   yang sudah berkuasa dari sumber mana pun (jabatan,
    //   peran tambahan, atau peran login yang belum sinkron),
    //   karena menyimpan perubahan itu menyinkronkan ulang
    //   peran login dan bisa mencabut peran berkuasanya;
    // - tidak boleh menambah ATAU mencabut peran tambahan
    //   berkuasa pada PTK biasa.
    // Mempertahankan jabatan/peran lama yang sama tetap boleh, agar
    // edit data biasa (nama, alamat, dst.) tidak ikut terkunci.
    $peranLamaBersih = $this->bersihkanPeranTambahan($peranLama, $jabatanLama);
    if (!Auth::user()->hasRole('Admin')) {
      $ptk->loadMissing('user.roles');
      $sasaranBerkuasa = $ptk->berkuasa();
      $jabatanBerubah = $validated['jabatan'] !== $jabatanLama;
      if ($jabatanBerubah
        && ($sasaranBerkuasa
          || in_array($validated['jabatan'], Ptk::JABATAN_BERKUASA, true))) {
        return response()->json([
          'message' => 'Akses ditolak. Hanya Admin yang dapat memberikan atau mengubah jabatan Kepala Sekolah dan Operator Sekolah.'
        ], 403);
      }

      $peranBerubahSet = array_merge(
        array_diff($peranTambahan, $peranLamaBersih),
        array_diff($peranLamaBersih, $peranTambahan)
      );
      $terlarang = array_values(array_intersect($peranBerubahSet, Ptk::JABATAN_BERKUASA));
      if ($peranBerubahSet && ($sasaranBerkuasa || $terlarang)) {
        return response()->json([
          'message' => 'Akses ditolak. Hanya Admin yang dapat memberikan atau mencabut peran Kepala Sekolah dan Operator Sekolah.'
        ], 403);
      }
    }

    // Foto & hapus_photo ditangani manual di bawah, bukan mass-update.
    $fileFoto = $request->file('photo');
    $hapusFoto = $request->boolean('hapus_photo');
    unset($validated['photo'], $validated['hapus_photo']);

    $ptk->update($validated);

    // Ganti foto: berkas baru disimpan DULU (penolakan gambar
    // yang tidak bisa diproses terjadi di sini, foto lama
    // utuh), berkas lama baru dihapus sesudahnya. Folder sama
    // dengan unggahan profil (ptk_photos di disk public).
    // Tanpa berkas baru + centang hapus_photo: foto dikosongkan.
    if ($fileFoto || $hapusFoto) {
      $fotoLama = $ptk->photo;
      $ptk->photo = $fileFoto ? KompresGambar::simpan($fileFoto, 'ptk_photos', 1200, 82, 'jpg', 'photo') : null;
      $ptk->save();
      if ($fotoLama && $fotoLama !== $ptk->photo && Storage::disk('public')->exists($fotoLama)) {
        Storage::disk('public')->delete($fotoLama);
      }
    }

    // 2. Sinkronisasi Role jika PTK sudah punya akun dan jabatan
    // atau peran tambahannya berubah. Yang diganti hanya peran yang
    // dikelola lewat data PTK (Ptk::PERAN_TERKELOLA); role di luar
    // daftar itu — mis. Admin yang dipasang manual — dipertahankan.
    $peranBerubah = $jabatanLama !== $validated['jabatan']
      || $peranLamaBersih !== $peranTambahan;

    if ($ptk->user_id && $peranBerubah) {
      $user = \App\Models\User::find($ptk->user_id);

      if ($user) {
        // Pastikan semua Role tersedia di database, buat bila belum ada
        foreach ($ptk->semuaPeran() as $namaPeran) {
          \Spatie\Permission\Models\Role::firstOrCreate(['name' => $namaPeran, 'guard_name' => 'web']);
        }

        $peranTakTerkelola = $user->getRoleNames()
          ->reject(fn($nama) => in_array($nama, Ptk::PERAN_TERKELOLA, true))
          ->values()
          ->all();

        $user->syncRoles(array_merge($peranTakTerkelola, $ptk->semuaPeran()));
      }
    }

    // Kembalikan JSON agar AJAX bisa menangkapnya
    return response()->json([
      'success' => true,
      'message' => 'Data PTK berhasil diperbarui.',
      'data'    => $ptk
    ]);
  }

  /**
   * Alirkan berkas foto PTK untuk tampilan (avatar navbar, profil,
   * pratinjau form). SENGAJA lewat route, bukan asset('storage/...'):
   * symlink public/storage tidak selalu ada (di hosting bersama memang
   * tidak ada) sehingga foto tampil sebagai gambar pecah. Pola yang sama
   * seperti SekolahLogoController::lihat dan foto-foto Web Sekolah.
   */
  public function foto(Ptk $ptk)
  {
    abort_if(!$ptk->photo || !Storage::disk('public')->exists($ptk->photo), 404);

    return Storage::disk('public')->response($ptk->photo, null, ['X-Content-Type-Options' => 'nosniff']);
  }

  public function destroy($id)
  {
    try {
      $ptk = Ptk::findOrFail($id);
      $currentUser = Auth::user();

      // 1. Validasi Hak Akses untuk Operator Sekolah
      // Catatan: Sesuaikan pengecekan role di bawah ini dengan struktur aplikasi Anda
      $isAdmin = $currentUser->hasRole('Admin');

      // Jabatan, peran tambahan, atau peran login
      // berkuasa: yang belum sinkron pun hanya Admin.
      $ptk->loadMissing('user.roles');
      if ($ptk->berkuasa() && !$isAdmin) {
        return response()->json([
          'message' => 'Akses ditolak. Hanya Admin yang diizinkan menghapus data Admin, Kepala Sekolah, dan Operator Sekolah.'
        ], 403);
      }

      // 2. Jalankan penghapusan dalam Database Transaction
      DB::transaction(function () use ($ptk) {
        // Ambil relasi user sebelum data PTK dihapus
        $relatedUser = $ptk->user;

        // Hapus data PTK
        $ptk->delete();

        // Jika PTK terhubung ke akun User, hapus akun User tersebut
        if ($relatedUser) {
          $relatedUser->delete();
        }
      });

      return response()->json([
        'message' => 'Data PTK dan akun user terkait berhasil dihapus.'
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'message' => 'Terjadi kesalahan saat menghapus data.',
        'error'   => $e->getMessage()
      ], 500);
    }
  }

  public function generateAkun($id)
  {
    // 1. Ambil data sekolah
    $ptk = Ptk::findOrFail($id);

    // Akun PTK berkuasa (jabatan, peran tambahan, atau
    // peran login) hanya dibuat Admin, karena kata sandi
    // awalnya ditampilkan ke pembuat akun.
    $ptk->loadMissing('user.roles');
    if ($ptk->berkuasa() && !Auth::user()->hasRole('Admin')) {
      return response()->json([
        'status' => 'error',
        'message' => 'Akses ditolak. Akun Kepala Sekolah dan Operator Sekolah hanya dibuat Admin.',
      ], 403);
    }

    // 2. Cek apakah PTK sudah punya akun user_id
    if ($ptk->user_id) {
      return response()->json([
        'status' => 'error',
        'message' => 'PTK ini sudah memiliki akun login.'
      ], 422);
    }

    // 3. Standarisasi Username (NIP jika ada, jika tidak gunakan nama tanpa spasi & lowercase)
    $userName = $ptk->nip ?? Str::slug($ptk->nama_ptk, '');

    // 4. Cek apakah username sudah dipakai orang lain
    if (User::where('user_name', $userName)->exists()) {
      $userName = $userName . Str::lower(Str::random(3)); // Tambah angka acak jika bentrok
    }

    // Password dibuat acak per akun (bukan lagi '12345678' yang seragam)
    // dan hanya ditampilkan sekali di respons ini.
    $plainPassword = Str::random(12);

    try {
      // Gunakan Database Transaction agar jika satu gagal, semua batal
      $result = DB::transaction(function () use ($ptk, $userName, $plainPassword) {

        // 5. Buat User Baru
        $user = User::create([
          'name'      => $ptk->nama_ptk,
          'user_name' => $userName,
          'password'  => Hash::make($plainPassword),
        ]);

        // Pasang SEMUA peran PTK: jabatan utama + peran tambahan
        $roles = [];
        foreach ($ptk->semuaPeran() as $namaPeran) {
          $roles[] = Role::firstOrCreate(['name' => $namaPeran, 'guard_name' => 'web']);
        }

        if ($roles) {
          $user->assignRole($roles);
        }

        // 7. Update user_id di tabel ptk
        $ptk->update(['user_id' => $user->id]);

        return [
          'username' => $userName,
          'password' => $plainPassword
        ];
      });

      return response()->json([
        'message' => 'Akun untuk ' . $ptk->nama_ptk . ' berhasil dibuat',
        'data' => $result
      ]);
    } catch (\Exception $e) {
      return response()->json([
        'status' => 'error',
        'message' => 'Gagal membuat akun: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Bersihkan daftar peran tambahan dari request: hanya role
   * terkelola, unik, dan tidak mengulang jabatan utama.
   */
  private function bersihkanPeranTambahan($input, ?string $jabatan): array
  {
    if (!is_array($input)) {
      return [];
    }

    $peran = array_filter(array_map(fn($nama) => trim((string) $nama), $input), function ($nama) use ($jabatan) {
      return $nama !== '' && $nama !== $jabatan && in_array($nama, Ptk::PERAN_TERKELOLA, true);
    });

    return array_values(array_unique($peran));
  }

  /**
   * Apakah peran terbatas (maksimal 1 orang per sekolah) sudah terisi
   * PTK LAIN di sekolah ini — dihitung gabungan dari jabatan utama,
   * peran tambahan, dan role Spatie pada akun user mereka, agar tidak
   * ada pemegang "bayangan" lewat salah satu jalur.
   */
  private function peranTerbatasTerisi(int $sekolahId, string $peran, ?int $kecualiPtkId = null): bool
  {
    $daftarPtk = Ptk::where('sekolah_id', $sekolahId)
      ->when($kecualiPtkId, fn($q) => $q->where('id', '!=', $kecualiPtkId))
      ->with('user.roles')
      ->get();

    foreach ($daftarPtk as $ptkLain) {
      if ($ptkLain->jabatan === $peran) {
        return true;
      }

      if (in_array($peran, $ptkLain->peran_tambahan ?? [], true)) {
        return true;
      }

      if ($ptkLain->user && $ptkLain->user->roles->contains('name', $peran)) {
        return true;
      }
    }

    return false;
  }

  /**
   * Peran tambahan terlarang yang BARU ditambahkan oleh aktor
   * non-Admin. Admin boleh memberikan semua peran; selain Admin,
   * penambahan peran Operator Sekolah, Kepala Sekolah, dan Admin
   * ditolak (mencegah eskalasi hak akses). Peran yang sudah terpasang
   * sebelumnya tidak dihitung, agar edit biasa pada PTK yang sudah
   * memilikinya tidak ikut terkunci.
   */
  private function penambahanPeranTerlarang(array $peranBaru, array $peranLama): array
  {
    if (Auth::user()->hasRole('Admin')) {
      return [];
    }

    $terlarang = ['Admin', 'Kepala Sekolah', 'Operator Sekolah'];

    return array_values(array_intersect(array_diff($peranBaru, $peranLama), $terlarang));
  }

  /**
   * Ubah status kepegawaian PTK (aktif / tidak_aktif / pensiun)
   * beserta tanggal keluarnya. Mengaktifkan kembali mengosongkan
   * tanggal keluar; status lain wajib memiliki tanggal keluar.
   */
  public function updateStatus(Request $request, $id)
  {
    $ptk = Ptk::with('user.roles')->findOrFail($id);

    // Mengubah status PTK berkuasa (jabatan, peran
    // tambahan, atau peran login) hanya Admin, karena
    // status tidak aktif mencabut token akunnya.
    if ($ptk->berkuasa() && !Auth::user()->hasRole('Admin')) {
      return response()->json([
        'message' => 'Akses ditolak. Hanya Admin yang dapat mengubah status Kepala Sekolah dan Operator Sekolah.',
      ], 403);
    }

    $data = $request->validate([
      'status'         => 'required|in:aktif,tidak_aktif,pensiun',
      'tanggal_keluar' => 'nullable|date|required_if:status,tidak_aktif,pensiun',
    ]);

    $ptk->update([
      'status'         => $data['status'],
      'tanggal_keluar' => $data['status'] === 'aktif' ? null : $data['tanggal_keluar'],
    ]);

    $label = [
      'aktif'       => 'Aktif',
      'tidak_aktif' => 'Tidak Aktif',
      'pensiun'     => 'Pensiun',
    ][$data['status']];

    return response()->json([
      'message' => 'Status ' . $ptk->nama_ptk . ' kini ' . $label . '.',
    ]);
  }

  /**
   * Daftar riwayat kepangkatan seorang PTK, terbaru dulu.
   * Ptk::findOrFail tunduk pada SekolahScope, jadi PTK sekolah lain
   * tidak bisa diakses operator sekolah ini.
   */
  public function daftarPangkat($id)
  {
    $ptk = Ptk::findOrFail($id);

    return response()->json([
      'data' => $ptk->riwayatPangkat()->get(),
    ]);
  }

  /** Tambah satu entri riwayat kepangkatan untuk PTK ini. */
  public function simpanPangkat(Request $request, $id)
  {
    $ptk = Ptk::findOrFail($id);

    $validated = $request->validate([
      'pangkat'    => 'required|string|max:100',
      'golongan'   => 'required|string|max:10',
      'tmt'        => 'required|date',
      'nomor_sk'   => 'nullable|string|max:100',
      'tanggal_sk' => 'nullable|date',
    ]);

    $riwayat = $ptk->riwayatPangkat()->create([
      'pangkat'    => $validated['pangkat'],
      'golongan'   => $validated['golongan'],
      'tmt'        => $validated['tmt'],
      'nomor_sk'   => $validated['nomor_sk'] ?? null,
      'tanggal_sk' => $validated['tanggal_sk'] ?? null,
    ]);

    return response()->json([
      'success' => true,
      'message' => 'Riwayat kepangkatan berhasil ditambahkan.',
      'data'    => $riwayat,
    ]);
  }

  /** Hapus satu entri riwayat kepangkatan milik PTK ini. */
  public function hapusPangkat($id, $riwayatId)
  {
    $ptk = Ptk::findOrFail($id);

    $riwayat = $ptk->riwayatPangkat()->findOrFail($riwayatId);
    $riwayat->delete();

    return response()->json([
      'message' => 'Riwayat kepangkatan berhasil dihapus.',
    ]);
  }
}
