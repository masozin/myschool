<?php

use App\Http\Controllers\AbsenPengaturanController;
use App\Http\Controllers\AbsenRekapController;
use App\Http\Controllers\AiPengaturanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DhSiswaController;
use App\Http\Controllers\FormulirBuilderController;
use App\Http\Controllers\FormulirController;
use App\Http\Controllers\FormulirPublikController;
use App\Http\Controllers\FormulirSubmissionController;
use App\Http\Controllers\JadwalPelajaranController;
use App\Http\Controllers\KelolaBosController;
use App\Http\Controllers\KalenderPendidikanController;
use App\Http\Controllers\KartuPelajarController;
use App\Http\Controllers\KartuUjianController;
use App\Http\Controllers\LearningModuleController;
use App\Http\Controllers\MapelMappingController;
use App\Http\Controllers\MapelDapodikController;
use App\Http\Controllers\RaporCetakController;
use App\Http\Controllers\SinkronDesktopAdminController;
use App\Http\Controllers\RaporLegerController;
use App\Http\Controllers\RaporKirimDapodikController;
use App\Http\Controllers\RaporMigrasiController;
use App\Http\Controllers\RaporStatusController;
use App\Http\Controllers\RaporKelasController;
use App\Http\Controllers\RaporEkskulKelasController;
use App\Http\Controllers\RaporEkskulNilaiController;
use App\Http\Controllers\RaporKokuKelompokController;
use App\Http\Controllers\RaporKokuNilaiController;
use App\Http\Controllers\RaporNilaiController;
use App\Http\Controllers\RaporPengaturanController;
use App\Http\Controllers\RaporTpController;
use App\Http\Controllers\ManajemenAkunController;
use App\Http\Controllers\MapelMasterController;
use App\Http\Controllers\pages\UserManagement;
use App\Http\Controllers\OrangTuaAkunController;
use App\Http\Controllers\PantauAnakController;
use App\Http\Controllers\PoinSiswaController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\PtkController;
use App\Http\Controllers\RombelAnggotaController;
use App\Http\Controllers\RombelController;
use App\Http\Controllers\SekolahController;
use App\Http\Controllers\SekolahLogoController;
use App\Http\Controllers\PembaruanController;
use App\Http\Controllers\BackupDataController;
use App\Http\Controllers\CapaianPembelajaranController;
use App\Http\Controllers\PerangkatPembelajaranController;
use App\Http\Controllers\PenyimpananController;
use App\Http\Controllers\SekolahProfilController;
use App\Http\Controllers\SemesterController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\SiswaDapodikController;
use App\Http\Controllers\SkhuController;
use App\Http\Controllers\SklController;
use App\Http\Controllers\SklKomponenController;
use App\Http\Controllers\SklKonfigurasiController;
use App\Http\Controllers\SklKomponenSubController;
use App\Http\Controllers\SuratKeluarController;
use App\Http\Controllers\SuratPindahController;
use App\Http\Controllers\UmpanBalikController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValidasiKelulusan;
use App\Http\Controllers\WaliKelasController;
use App\Http\Controllers\WebSekolahController;
use App\Http\Controllers\WebSekolahKelolaController;
use App\Http\Controllers\WilayahController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

// Wilayah (Dropdown Alamat)
Route::controller(WilayahController::class)->group(function () {
  Route::get('/get-provinsi', 'getProvinsi')->name('wilayah.provinsi');
  Route::get('/get-kabupaten/{province_id}', 'getKabupaten')->name('wilayah.kabupaten');
  Route::get('/get-kecamatan/{regency_id}', 'getKecamatan')->name('wilayah.kecamatan');
  Route::get('/get-desa/{district_id}', 'getDesa')->name('wilayah.desa');
  Route::get('/cari-desa', 'cariDesa')->name('wilayah.cari-desa');
});

// Root: selalu redirect ke home (login/dashboard) — keputusan Mark
// 2026-11-21. Landing page Web Sekolah TIDAK tampil di root; ia dibuka
// lewat slug sekolahnya: /sekolah/{slug}.
Route::get('/', [WebSekolahController::class, 'beranda'])->name('web-sekolah.beranda');
Route::get('/dashboard', fn() => redirect()->route('home'));

// Penjaga sesi: dipanggil berkala oleh halaman yang terbuka
// (layouts/sections/scripts) agar sesi tidak kedaluwarsa di
// tengah pekerjaan. Tanpa isi; kehadirannya yang penting.
Route::get('/sesi-ping', fn() => response()->noContent())->name('sesi.ping');

// Membuka alamat /logout dengan GET (klik tengah pada
// tombol Logout lama, mengetik alamatnya, atau tautan
// lama) TIDAK mengeluarkan pengguna: keluar tetap hanya
// lewat POST + CSRF Fortify (rute 'logout'), supaya
// tautan dari situs lain tidak bisa mengeluarkan orang.
// GET ini hanya mengantar ke halaman yang masuk akal:
// tamu ke login, orang tua murni ke pantauan anaknya,
// pengguna login lain ke home.
Route::get('/logout', function () {
  $user = auth()->user();

  if (!$user) {
    return redirect()->route('login');
  }

  if ($user->orangTuaMurni()) {
    return redirect()->route('pantau-anak.index');
  }

  return redirect()->route('home');
})->name('logout.get');

// Registrasi Sekolah via WhatsApp (halaman publik). Ini BUKAN
// pendaftaran akun: fitur registration Fortify dimatikan, jadi
// POST /register tidak ada dan tidak membuat akun apa pun.
Route::get('/register', fn() => view('auth.register'))->name('register');

// Cek SKHU Publik
Route::get('/validasi-kelulusan', [ValidasiKelulusan::class, 'index'])->name('validasi-kelulusan.index');


/*
|--------------------------------------------------------------------------
| DASHBOARD
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {
  Route::get('/home', [DashboardController::class, 'index'])->name('home');
});


/*
|--------------------------------------------------------------------------
| USER PROFILE & USER MANAGEMENT
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum'])->group(function () {

  // Profil User (semua user login)
  Route::controller(UserController::class)->group(function () {
    Route::get('/user/profile', 'index')->name('user.profil.index');
    Route::put('/user/profile', 'update')->name('user.profil.update');
    Route::put('/user/profile/akun', 'updateAkun')->name('user.profil.akun');
    Route::put('/user/profile/password', 'updatePassword')->name('user.profil.password');
    Route::post('/user/profile/foto', 'updateFoto')->name('user.profil.foto');
    Route::delete('/user/profile/foto', 'hapusFoto')->name('user.profil.foto.hapus');
    Route::post('/user/profile/pangkat', 'simpanPangkat')->name('user.profil.pangkat.store');
    Route::delete('/user/profile/pangkat/{id}', 'hapusPangkat')->name('user.profil.pangkat.destroy');
  });

  // Manajemen Akun: satu halaman akun orang tua, PTK,
  // siswa, dan daftar akun per sekolah (Admin). Hanya
  // Admin dan Operator Sekolah; lingkup sekolah dan
  // larangan menyentuh akun berkuasa ditegakkan lagi di
  // controller.
  Route::controller(ManajemenAkunController::class)
    ->prefix('manajemen-akun')
    ->name('manajemen-akun.')
    ->middleware('role:Admin|Operator Sekolah')
    ->group(function () {
      Route::get('/', 'index')->name('index');
      Route::post('/orang-tua/massal', 'massalOrangTua')->name('orang-tua.massal');
      Route::post('/ptk/{ptkId}/generate', 'generatePtk')->name('ptk.generate');
      Route::post('/ptk/{ptkId}/reset-sandi', 'resetPtk')->name('ptk.reset-sandi');
      Route::post('/ptk/{ptkId}/status', 'statusPtk')->name('ptk.status');
    });

  // Halaman pengguna lama digantikan Manajemen Akun
  // supaya tidak ada dua tempat mengelola akun. Alamat
  // lama diarahkan ke sana; reset kata sandi PTK dari
  // halaman PTK dan sekolah tetap memakai endpoint ini
  // dengan penjaga yang sama.
  Route::middleware('role:Admin|Operator Sekolah')->group(function () {
    Route::get('/user/laravel', fn () => redirect()->route('manajemen-akun.index'))
      ->name('user.index');
    Route::get('/user-list', fn () => redirect()->route('manajemen-akun.index'));
    Route::post('/user/reset-password/{id}', [UserManagement::class, 'resetPassword'])
      ->name('user.reset-password');
  });
});


/*
|--------------------------------------------------------------------------
| SEKOLAH
|--------------------------------------------------------------------------
*/
Route::controller(SekolahController::class)
  ->prefix('sekolah')
  ->name('sekolah.')
  ->middleware(['auth:sanctum', 'role:Admin', 'semester.session'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tabel', 'tabel')->name('data');
    Route::get('/{id}/edit', 'edit')->name('edit');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('destroy');
    Route::post('/{id}/generate-akun', 'generateAkun')->name('generate-akun');
    Route::get('/{sekolah_id}/fitur', 'getFitur')->name('fitur');
    Route::post('/fitur/toggle', 'toggleFitur')->name('fitur.toggle');
  });

Route::controller(SekolahProfilController::class)
  ->prefix('profil-sekolah')
  ->name('profil-sekolah.')
  ->middleware(['auth:sanctum', 'role:Operator Sekolah', 'semester.session'])
  ->group(function () {
    Route::get('/', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
  });

/*
|--------------------------------------------------------------------------
| WEB SEKOLAH — halaman publik per sekolah (fitur: web-sekolah)
|--------------------------------------------------------------------------
| SENGAJA didaftarkan SETELAH grup route /sekolah (Admin) di atas:
| route literal /sekolah/tabel milik Admin harus menang lebih dulu,
| slug web publik tidak boleh menelannya. Parameter memakai nama
| {slugWeb}/{slugBerita} agar tidak terjadi implicit model binding.
| Gerbang fitur diperiksa di controller (tamu tidak punya user).
*/
Route::controller(WebSekolahController::class)->group(function () {
  Route::get('/sekolah/{slugWeb}', 'tampil')->name('web-sekolah.tampil');
  Route::get('/sekolah/{slugWeb}/berita', 'beritaIndex')->name('web-sekolah.berita.index');
  Route::get('/sekolah/{slugWeb}/prestasi', 'prestasi')->name('web-sekolah.prestasi');
  Route::get('/prestasi/{sekolahId}', 'prestasiSekolah')->name('prestasi-publik.sekolah');
  Route::get('/sekolah/{slugWeb}/berita/{slugBerita}', 'beritaTampil')->name('web-sekolah.berita.tampil');
  Route::get('/sekolah/{slugWeb}/galeri/{kegiatan}', 'galeriAlbum')->name('web-sekolah.galeri.album');
  Route::get('/sekolah/{slugWeb}/foto-hero', 'fotoHero')->name('web-sekolah.foto-hero');
  Route::get('/sekolah/{slugWeb}/logo', 'logo')->name('web-sekolah.logo');
  Route::get('/web-berita/{berita}/foto', 'fotoBerita')->name('web-sekolah.berita.foto');
  Route::get('/web-galeri/{galeri}/foto', 'fotoGaleri')->name('web-sekolah.galeri.foto');
  Route::get('/web-dokumen/{dokumen}/lihat', 'dokumenLihat')->name('web-sekolah.dokumen.lihat');
  Route::get('/web-dokumen/{dokumen}/unduh', 'dokumenUnduh')->name('web-sekolah.dokumen.unduh');
  Route::get('/web-ptk/{ptk}/foto', 'fotoPtk')->name('web-sekolah.ptk.foto');
});

/*
|--------------------------------------------------------------------------
| WEB SEKOLAH — kelola (berita: seluruh PTK; sisanya Operator Sekolah)
|--------------------------------------------------------------------------
*/
Route::controller(WebSekolahKelolaController::class)
  ->prefix('web-sekolah')
  ->name('web-sekolah.kelola.')
  ->middleware(['auth:sanctum', 'fitur:web-sekolah', 'semester.session'])
  ->group(function () {
    // Berita: seluruh PTK sekolah boleh menulis (keputusan
    // pemilik 2026-12-12); ubah/hapus hanya berita sendiri,
    // Operator Sekolah boleh semuanya (dijaga di controller).
    Route::middleware('role:Operator Sekolah|Guru|Kepala Sekolah|Bendahara|Tata Usaha|Pustakawan|Pembina Ekskul')
      ->group(function () {
        Route::get('/berita', 'beritaIndex')->name('berita.index');
        Route::get('/berita/buat', 'beritaCreate')->name('berita.create');
        Route::post('/berita', 'beritaStore')->name('berita.store');
        Route::get('/berita/{berita}/edit', 'beritaEdit')->name('berita.edit');
        Route::put('/berita/{berita}', 'beritaUpdate')->name('berita.update');
        Route::delete('/berita/{berita}', 'beritaDestroy')->name('berita.destroy');
      });

    // Pengaturan, galeri, dokumen: tetap Operator Sekolah.
    Route::middleware('role:Operator Sekolah')->group(function () {
    Route::get('/pengaturan', 'pengaturan')->name('pengaturan');
    Route::put('/pengaturan', 'simpanPengaturan')->name('pengaturan.simpan');

    Route::get('/galeri', 'galeriIndex')->name('galeri.index');
    Route::post('/galeri', 'galeriStore')->name('galeri.store');
    Route::get('/galeri/album/{kegiatan}/edit', 'albumEdit')->name('galeri.album.edit');
    Route::get('/galeri/tanpa-album', 'tanpaAlbum')->name('galeri.tanpa-album');
    Route::post('/galeri/kegiatan', 'kegiatanStore')->name('galeri.kegiatan.store');
    Route::put('/galeri/kegiatan/{kegiatan}', 'kegiatanUpdate')->name('galeri.kegiatan.update');
    Route::delete('/galeri/kegiatan/{kegiatan}', 'kegiatanDestroy')->name('galeri.kegiatan.destroy');
    Route::post('/galeri/kegiatan/{kegiatan}/tampil', 'kegiatanToggleTampil')->name('galeri.kegiatan.tampil');
    Route::put('/galeri/{galeri}', 'galeriUpdate')->name('galeri.update');
    Route::delete('/galeri/{galeri}', 'galeriDestroy')->name('galeri.destroy');

    Route::get('/dokumen', 'dokumenIndex')->name('dokumen.index');
    Route::post('/dokumen', 'dokumenStore')->name('dokumen.store');
    Route::put('/dokumen/{dokumen}', 'dokumenUpdate')->name('dokumen.update');
    Route::delete('/dokumen/{dokumen}', 'dokumenDestroy')->name('dokumen.destroy');
    });
  });

/*
|--------------------------------------------------------------------------
| PEMBARUAN APLIKASI (Admin) — pemutakhiran tanpa SSH untuk
| hosting bersama: unggah paket .zip, aplikasi membackup file
| lama, menimpa, menjalankan migrasi, dan membersihkan cache.
| Path 'pembaruan' dikecualikan dari kunci semester global.
|--------------------------------------------------------------------------
*/
Route::controller(PembaruanController::class)
  ->prefix('pembaruan')
  ->name('pembaruan.')
  ->middleware(['auth:sanctum', 'role:Admin'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/terapkan', 'terapkan')->name('terapkan');
    Route::post('/pulihkan', 'pulihkan')->name('pulihkan');
    Route::post('/hapus-backup', 'hapusBackup')->name('hapus-backup');
  });

/*
|--------------------------------------------------------------------------
| BACKUP DATA (Admin) — unduh salinan database terkompres
| (.sql.gz) atau backup lengkap (.zip: database + berkas
| unggahan), dan restore database dari berkas backup dengan
| snapshot otomatis + konfirmasi ketik PULIHKAN. Path
| 'backup-data' dikecualikan dari kunci semester global
| supaya backup/restore tetap bisa dilakukan kapan pun.
|--------------------------------------------------------------------------
*/
Route::controller(BackupDataController::class)
  ->prefix('backup-data')
  ->name('backup-data.')
  ->middleware(['auth:sanctum', 'role:Admin'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/database', 'database')->name('database');
    Route::post('/lengkap', 'lengkap')->name('lengkap');
    Route::post('/restore', 'restore')->name('restore');
    Route::post('/otomatis/pengaturan', 'simpanPengaturanOtomatis')->name('otomatis.pengaturan');
    Route::get('/otomatis/drive/hubungkan', 'hubungkanDrive')->name('otomatis.drive.hubungkan');
    Route::get('/otomatis/drive/callback', 'callbackDrive')->name('otomatis.drive.callback');
    Route::post('/otomatis/drive/putuskan', 'putuskanDrive')->name('otomatis.drive.putuskan');
    Route::post('/otomatis/jalankan', 'jalankanOtomatisSekarang')->name('otomatis.jalankan');
    Route::get('/otomatis/drive/unduh/{nama}', 'unduhDrive')->name('otomatis.drive.unduh');
    Route::delete('/otomatis/drive/berkas/{nama}', 'hapusDrive')->name('otomatis.drive.hapus');
    Route::get('/snapshot/{nama}', 'unduhSnapshot')->name('snapshot.unduh');
    Route::delete('/snapshot/{nama}', 'hapusSnapshot')->name('snapshot.hapus');
  });

/*
|--------------------------------------------------------------------------
| KELOLA PENYIMPANAN (Admin) — pemakaian ruang berkas unggahan,
| kompres ulang foto lama, bersih-bersih berkas sementara.
| Path 'penyimpanan' dikecualikan dari kunci semester global.
|--------------------------------------------------------------------------
*/
Route::controller(PenyimpananController::class)
  ->prefix('penyimpanan')
  ->name('penyimpanan.')
  ->middleware(['auth:sanctum', 'role:Admin'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/kompres-ulang', 'kompresUlang')->name('kompres-ulang');
    Route::post('/bersihkan-sementara', 'bersihkanSementara')->name('bersihkan-sementara');
  });

/*
|--------------------------------------------------------------------------
| UMPAN BALIK PENGGUNA — modal kritik/saran sesudah login
| selama pengguna belum pernah mengisi; daftar bacanya
| khusus Admin. Path 'umpan-balik' dikecualikan dari kunci
| semester global.
|--------------------------------------------------------------------------
*/
Route::controller(UmpanBalikController::class)
  ->prefix('umpan-balik')
  ->name('umpan-balik.')
  ->middleware(['auth:sanctum'])
  ->group(function () {
    Route::post('/', 'simpan')->name('simpan');
    Route::get('/', 'index')->name('index')->middleware('role:Admin');
  });

/*
|--------------------------------------------------------------------------
| SINKRON DESKTOP (Admin) — sandi database ARKAS di server,
| akses sinkron per sekolah, sesi perangkat operator, dan
| catatan pengambilan sandi. Path 'sinkron-desktop'
| dikecualikan dari kunci semester global.
|--------------------------------------------------------------------------
*/
Route::controller(SinkronDesktopAdminController::class)
  ->prefix('sinkron-desktop')
  ->name('sinkron-desktop.')
  ->middleware(['auth:sanctum', 'role:Admin'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/sandi', 'simpanSandi')->name('sandi');
    Route::post('/lokasi', 'simpanLokasi')->name('lokasi');
    Route::post('/akses/{sekolah}', 'aksesSekolah')->name('akses');
    Route::post('/cabut-sesi/{sesi}', 'cabutSesi')->name('cabut-sesi');
  });

/*
|--------------------------------------------------------------------------
| PENGATURAN AI PER SEKOLAH (Admin/Operator) — kunci API Gemini
| milik sekolah sendiri untuk merapikan deskripsi rapor.
| Path 'ai-pengaturan' dikecualikan dari kunci semester global.
|--------------------------------------------------------------------------
*/
Route::controller(AiPengaturanController::class)
  ->prefix('ai-pengaturan')
  ->name('ai-pengaturan.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'simpan')->name('simpan');
    Route::post('/uji', 'uji')->name('uji');
    Route::post('/hapus-kunci', 'hapusKunci')->name('hapus-kunci');
  });

/*
|--------------------------------------------------------------------------
| ABSEN GURU GEOFENCE — pengaturan titik lokasi/radius per
| sekolah (Admin/Operator Sekolah) dan rekap absensi PTK
| (Admin/Operator Sekolah/Kepala Sekolah). Absennya sendiri
| dari aplikasi mobile lewat /api/absen/*. Path
| 'absen-pengaturan' dikecualikan dari kunci semester global.
|--------------------------------------------------------------------------
*/
Route::controller(AbsenPengaturanController::class)
  ->prefix('absen-pengaturan')
  ->name('absen-pengaturan.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah', 'fitur:absen-guru'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'simpan')->name('simpan');
  });

Route::controller(AbsenRekapController::class)
  ->prefix('absen-rekap')
  ->name('absen-rekap.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Kepala Sekolah', 'fitur:absen-guru'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/excel', 'excel')->name('excel');
  });

/*
|--------------------------------------------------------------------------
| POIN SISWA — poin prestasi dan poin pelanggaran dua
| kantong terpisah per semester (keputusan pemilik
| 2026-12-19). Admin/Operator mengatur jenis dan batas
| tindak lanjut; Guru mencatat kejadian (catatan hanya
| diubah/dihapus pencatatnya dan Admin/Operator);
| Kepala Sekolah melihat rekap dan cetakan. Kunci
| semester dijaga pengendali per semester catatan,
| karena saringan semester halaman ini bebas dari
| semester sesi (path dikecualikan di CheckSemesterLock).
|--------------------------------------------------------------------------
*/
Route::controller(PoinSiswaController::class)
  ->prefix('poin-siswa')
  ->name('poin-siswa.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah', 'fitur:sistem-point', 'semester.session'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/riwayat/{siswaId}', 'riwayat')->name('riwayat');
    Route::get('/bukti/{id}', 'buktiLihat')->name('bukti');
    Route::get('/cetak-siswa/{siswaId}', 'cetakSiswa')->name('cetak-siswa');
    Route::get('/cetak-rombel', 'cetakRombel')->name('cetak-rombel');
  });

Route::controller(PoinSiswaController::class)
  ->prefix('poin-siswa')
  ->name('poin-siswa.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru', 'fitur:sistem-point', 'semester.session'])
  ->group(function () {
    Route::post('/catatan', 'catatanSimpan')->name('catatan.simpan');
    Route::post('/catatan/{id}', 'catatanUbah')->name('catatan.ubah');
    Route::delete('/catatan/{id}', 'catatanHapus')->name('catatan.hapus');
  });

Route::controller(PoinSiswaController::class)
  ->prefix('poin-siswa')
  ->name('poin-siswa.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah', 'fitur:sistem-point', 'semester.session'])
  ->group(function () {
    Route::get('/pengaturan', 'pengaturan')->name('pengaturan');
    Route::post('/jenis', 'jenisSimpan')->name('jenis.simpan');
    Route::put('/jenis/{id}', 'jenisUbah')->name('jenis.ubah');
    Route::delete('/jenis/{id}', 'jenisHapus')->name('jenis.hapus');
    Route::post('/batas', 'batasSimpan')->name('batas.simpan');
  });

/*
|--------------------------------------------------------------------------
| AKUN ORANG TUA PANTAU POIN SISWA — operator sekolah
| anaknya/Admin membuat akun orang tua dan
| menghubungkan anak dari data wali yang ada. Lingkup
| sekolah dan larangan menyentuh akun staf ditegakkan
| lagi di OrangTuaAkunController.
|--------------------------------------------------------------------------
*/
Route::controller(OrangTuaAkunController::class)
  ->prefix('poin-siswa/orang-tua')
  ->name('poin-siswa.orang-tua.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah', 'fitur:sistem-point', 'semester.session'])
  ->group(function () {
    // Halaman kelolanya kini tab Orang Tua di Manajemen
    // Akun; aksi-aksi di bawah tetap dipakai halaman itu.
    Route::get('/', fn () => redirect()->route('manajemen-akun.index', ['tab' => 'orang-tua']))
      ->name('index');
    Route::post('/', 'simpan')->name('simpan');
    Route::post('/cari-akun', 'cariAkun')->name('cari-akun');
    Route::post('/hubungkan', 'hubungkan')->name('hubungkan');
    Route::delete('/hubungan/{id}', 'lepas')->name('lepas');
    Route::post('/{userId}/reset-sandi', 'resetSandi')->name('reset-sandi');
    Route::post('/{userId}/status', 'status')->name('status');
  });

/*
|--------------------------------------------------------------------------
| PANTAUAN ORANG TUA — hanya peran Orang Tua, hanya
| anak yang terhubung ke akunnya (diperiksa server
| per permintaan di PantauAnakController). Tanpa
| middleware fitur/semester sesi: fitur diperiksa per
| sekolah anak dan semester aktif dipilih otomatis,
| karena orang tua tidak punya PTK/semester pilihan.
| Akun orang tua murni dikunci ke sini oleh
| middleware OrangTuaTerbatas; guru/operator tanpa
| peran Orang Tua ditolak middleware peran ini.
|--------------------------------------------------------------------------
*/
Route::controller(PantauAnakController::class)
  ->prefix('pantau-anak')
  ->name('pantau-anak.')
  ->middleware(['auth:sanctum', 'role:Orang Tua'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/bukti/{id}', 'bukti')->name('bukti');
    Route::get('/cetak/{hubunganId}', 'cetak')->name('cetak');
    Route::get('/ganti-sandi', 'gantiSandi')->name('ganti-sandi');
    Route::post('/ganti-sandi', 'gantiSandiSimpan')->name('ganti-sandi.simpan');
  });


/*
|--------------------------------------------------------------------------
| SEMESTER
|--------------------------------------------------------------------------
*/
Route::controller(SemesterController::class)
  ->prefix('semester')
  ->name('semester.')
  ->middleware(['auth:sanctum', 'role:Admin', 'semester.session'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/table', 'table')->name('table');
    Route::post('/{id}/kunci', 'kunci')->name('kunci');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('destroy');
  });


/*
|--------------------------------------------------------------------------
| IMPOR SISWA DARI DAPODIK (Sinkronisasi Dapodik)
|--------------------------------------------------------------------------
| Unggah unduhan "Daftar Peserta Didik" dari Dapodik -> pratinjau
| perubahan -> terapkan. Didaftarkan sebelum grup siswa umum.
*/
Route::controller(SiswaDapodikController::class)
  ->prefix('siswa/impor-dapodik')
  ->name('siswa.impor-dapodik.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/pratinjau', 'pratinjau')->name('pratinjau');
    Route::post('/terapkan', 'terapkan')->name('terapkan');
  });

/*
|--------------------------------------------------------------------------
| SISWA
|--------------------------------------------------------------------------
*/
Route::controller(SiswaController::class)
  ->prefix('siswa')
  ->name('siswa.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah|Bendahara|Pustakawan'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}/show', 'show')->name('show');
    // Edit biodata juga untuk Guru — di controller dikurung ke
    // siswa rombel yang ia wali kelasi
    Route::get('/{id}/edit', 'edit')->name('edit');
    Route::put('/{id}', 'update')->name('update');
    Route::get('/tabel', 'tabel')->name('tabel');
    Route::get('/export', 'export')->name('export');
    Route::get('/alumni', 'alumni')->name('alumni');
    Route::get('/keluar', 'siswaKeluar')->name('keluar');

    Route::get('stats-pivot-usia', 'statsPivotUsia')->name('stats-pivot-usia');
    Route::get('stats-pivot-agama', 'statsPivotAgama')->name('stats-pivot-agama');
  });

Route::controller(SiswaController::class)
  ->prefix('siswa')
  ->name('siswa.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/download-template', 'downloadTemplate')->name('download-template');
    Route::post('/import', 'import')->name('import');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}/registrasi', 'registrasi')->name('registrasi');
    Route::post('/alumni/{id}/batal-lulus', 'batalkanKelulusan')->name('alumni.batal-lulus');
    Route::post('/keluar/{id}/batal', 'batalkanKeluar')->name('keluar.batal');
    Route::get('/cari-terdaftar', 'cariTerdaftar')->name('cari-terdaftar');
    Route::post('/mutasi-masuk', 'mutasiMasuk')->name('mutasi-masuk');
  });


/*
|--------------------------------------------------------------------------
| MAPEL MAPPING
|--------------------------------------------------------------------------
*/
Route::controller(MapelMappingController::class)
  ->prefix('mapel-mapping')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('mapel-mapping.index');
    Route::get('/table', 'table');
    Route::put('/{mapel}', 'update');
    Route::delete('/{mapel}', 'destroy');
    Route::post('/', 'store');
    Route::post('/reorder', 'reorder'); // NOTE: sebelumnya di luar group tanpa middleware sama sekali, sekarang ikut terlindungi
    Route::post('/salin-semester', 'salinSemester');
    Route::post('/salin-tambahan', 'salinTambahan');
    Route::post('/{mapel}/nonaktif', 'toggleNonaktif');
    Route::put('/master-lokal/{mapelMaster}', 'updateMasterLokal');
    // Tambah mapel baru (quick create)
    Route::post('quick-create', 'quickCreateMapel')->name('quick-create');
  });


/*
|--------------------------------------------------------------------------
| PEMETAAN MAPEL DAPODIK
|--------------------------------------------------------------------------
*/
Route::controller(MapelDapodikController::class)
  ->prefix('mapel')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/dapodik', 'index')->name('mapel.dapodik');
    Route::get('/dapodik/cari', 'cariKatalog')->name('mapel.dapodik.cari');
    Route::post('/dapodik/petakan', 'petakan')->name('mapel.dapodik.petakan');
    Route::post('/dapodik/lepas', 'lepas')->name('mapel.dapodik.lepas');
  });

/*
|--------------------------------------------------------------------------
| ERAPOR FASE 1A — Tujuan Pembelajaran & Pengaturan Rapor
|--------------------------------------------------------------------------
*/
// CP SD bawaan pusat (BSKAP 046/H/KR/2025): hanya lihat,
// untuk Admin/Operator/Guru/Kepala Sekolah. Orang tua tidak.
Route::controller(CapaianPembelajaranController::class)
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/capaian-pembelajaran', 'index')->name('capaian-pembelajaran.index');
  });

// Perangkat Pembelajaran (ATP, Prota, Prosem, minggu
// efektif, rencana pembelajaran dan asesmen per TP):
// guru mengubah pengampunya sendiri, operator/kepala
// sekolah melihat sekolahnya. Orang tua tidak membuka
// halaman ini.
Route::controller(PerangkatPembelajaranController::class)
  ->prefix('perangkat-pembelajaran')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('perangkat-pembelajaran.index');
    Route::get('/{pengampuId}', 'show')->name('perangkat-pembelajaran.show');
    Route::post('/{pengampuId}/tp', 'storeTp')->name('perangkat-pembelajaran.tp.store');
    Route::put('/{pengampuId}/tp/{tpId}', 'updateTp')->name('perangkat-pembelajaran.tp.update');
    Route::delete('/{pengampuId}/tp/{tpId}', 'destroyTp')->name('perangkat-pembelajaran.tp.destroy');
    Route::post('/{pengampuId}/tp/{tpId}/pindah-semester', 'pindahSemesterTp')->name('perangkat-pembelajaran.tp.pindah');
    Route::post('/{pengampuId}/tp/{tpId}/jadwalkan', 'jadwalkanTp')->name('perangkat-pembelajaran.tp.jadwalkan');
    Route::post('/{pengampuId}/tp/urutan', 'urutanTp')->name('perangkat-pembelajaran.tp.urutan');
    Route::post('/{pengampuId}/ai-tp', 'aiTp')->name('perangkat-pembelajaran.ai');
    Route::post('/{pengampuId}/ai-tp/terapkan', 'terapkanAiTp')->name('perangkat-pembelajaran.ai.terapkan');
    Route::post('/{pengampuId}/tp/{tpId}/rencana', 'storeRencana')->name('perangkat-pembelajaran.rencana.store');
    Route::delete('/{pengampuId}/tp/{tpId}/rencana', 'destroyRencana')->name('perangkat-pembelajaran.rencana.destroy');
    Route::post('/{pengampuId}/tp/{tpId}/rencana/ai', 'aiRencana')->name('perangkat-pembelajaran.rencana.ai');
    Route::post('/{pengampuId}/tp/{tpId}/asesmen/penilaian', 'buatPenilaianDariAsesmen')->name('perangkat-pembelajaran.asesmen.penilaian');
    Route::post('/{pengampuId}/minggu-manual', 'tandaiMingguManual')->name('perangkat-pembelajaran.minggu.tandai');
    Route::post('/{pengampuId}/minggu-manual/hapus', 'hapusTandaMingguManual')->name('perangkat-pembelajaran.minggu.hapus');
    Route::get('/{pengampuId}/cetak/{jenis}', 'cetak')->name('perangkat-pembelajaran.cetak');
  });

// TP: dibuka Admin/Operator (pantau) + Guru; mengubah isinya hanya
// guru pengampu mapelnya (dijaga di RaporTpController).
Route::controller(RaporTpController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru'])
  ->group(function () {
    Route::get('/tp', 'index')->name('rapor.tp');
    Route::post('/tp', 'store')->name('rapor.tp.store');
    Route::put('/tp/{id}', 'update')->name('rapor.tp.update');
    Route::delete('/tp/{id}', 'destroy')->name('rapor.tp.destroy');
    Route::post('/tp/salin', 'salin')->name('rapor.tp.salin');
  });

// Target Capaian: pola sama dengan TP — dibuka Admin/Operator
// (pantau) + Guru; mengubah isinya hanya guru pengampu mapelnya.
Route::middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])->group(function () {
  Route::controller(RaporPengaturanController::class)
    ->prefix('rapor/pengaturan')
    ->group(function () {
      Route::get('/', 'index')->name('rapor.pengaturan');
      Route::post('/', 'simpanPengaturan')->name('rapor.pengaturan.simpan');
      Route::post('/dimensi', 'storeDimensi')->name('rapor.pengaturan.dimensi.store');
      Route::delete('/dimensi/{id}', 'destroyDimensi')->name('rapor.pengaturan.dimensi.destroy');
      Route::post('/subdimensi', 'storeSubdimensi')->name('rapor.pengaturan.subdimensi.store');
      Route::delete('/subdimensi/{id}', 'destroySubdimensi')->name('rapor.pengaturan.subdimensi.destroy');
      Route::post('/ekskul', 'storeEkskul')->name('rapor.pengaturan.ekskul.store');
      Route::delete('/ekskul/{id}', 'destroyEkskul')->name('rapor.pengaturan.ekskul.destroy');
    });
});

/*
|--------------------------------------------------------------------------
| ERAPOR FASE 1B — Input Nilai, Nilai Akhir & Deskripsi
|--------------------------------------------------------------------------
*/
Route::controller(RaporNilaiController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Guru'])
  ->group(function () {
    Route::get('/nilai', 'index')->name('rapor.nilai');
    Route::get('/nilai/{pengampuId}', 'grid')->name('rapor.nilai.grid');
    Route::post('/nilai/{pengampuId}/bobot', 'simpanBobot')->name('rapor.nilai.bobot');
    Route::post('/nilai/{pengampuId}/kirim', 'kirim')->name('rapor.nilai.kirim');
    Route::post('/nilai/{pengampuId}/batal-kirim', 'batalKirim')->name('rapor.nilai.batal_kirim');
    Route::post('/nilai/{pengampuId}/deskripsi/reset', 'resetDeskripsi')->name('rapor.nilai.deskripsi.reset');
    Route::post('/nilai/{pengampuId}/deskripsi/simpan-satu', 'simpanDeskripsiSatu')->name('rapor.nilai.deskripsi.simpan_satu');
    Route::post('/nilai/{pengampuId}/deskripsi/ai', 'rapikanDeskripsiAi')->name('rapor.nilai.deskripsi.ai');
    Route::post('/nilai/{pengampuId}/deskripsi/ai-semua', 'rapikanDeskripsiAiSemua')->name('rapor.nilai.deskripsi.ai_semua');
    Route::post('/nilai/{pengampuId}/deskripsi/ai-semua/simpan', 'simpanDeskripsiAiSemua')->name('rapor.nilai.deskripsi.ai_semua.simpan');
    Route::get('/nilai/{pengampuId}/impor', 'impor')->name('rapor.nilai.impor');
    Route::get('/nilai/{pengampuId}/impor/template', 'templateImpor')->name('rapor.nilai.impor.template');
    Route::post('/nilai/{pengampuId}/impor/pratinjau', 'pratinjauImpor')->name('rapor.nilai.impor.pratinjau');
    Route::post('/nilai/{pengampuId}/impor/terapkan', 'terapkanImpor')->name('rapor.nilai.impor.terapkan');
    Route::get('/nilai/{pengampuId}/sumatif', 'gridSumatif')->name('rapor.nilai.sumatif');
    Route::post('/nilai/{pengampuId}/sumatif', 'simpanSumatif')->name('rapor.nilai.sumatif.simpan');
    Route::post('/nilai/{pengampuId}/tanda/reset', 'resetTanda')->name('rapor.nilai.tanda.reset');
    Route::post('/nilai/{pengampuId}/tanda/reset-semua', 'resetSemuaTanda')->name('rapor.nilai.tanda.reset_semua');
    Route::post('/nilai/{pengampuId}/penilaian', 'storePenilaian')->name('rapor.nilai.penilaian.store');
    Route::post('/nilai/{pengampuId}/target-cepat', 'storeTargetCepat')->name('rapor.nilai.target_cepat');
    Route::put('/nilai/{pengampuId}/target/{targetId}', 'updateTargetCepat')->name('rapor.nilai.target.update');
    Route::delete('/nilai/{pengampuId}/target/{targetId}', 'destroyTargetCepat')->name('rapor.nilai.target.destroy');
    Route::get('/nilai/{pengampuId}/target/salin-info', 'salinInfoTarget')->name('rapor.nilai.target.salin_info');
    Route::post('/nilai/{pengampuId}/target/salin', 'salinTarget')->name('rapor.nilai.target.salin');
    Route::post('/nilai/{pengampuId}/cabang', 'aturCabang')->name('rapor.nilai.cabang');
    Route::post('/nilai/{pengampuId}/agama-pengampu', 'buatPengampuAgama')->name('rapor.nilai.agama_pengampu');
    Route::post('/nilai/{pengampuId}/seni-pengampu', 'buatPengampuSeni')->name('rapor.nilai.seni_pengampu');
    Route::put('/nilai/{pengampuId}/penilaian/{penilaianId}', 'updatePenilaian')->name('rapor.nilai.penilaian.update');
    Route::delete('/nilai/{pengampuId}/penilaian/{penilaianId}', 'destroyPenilaian')->name('rapor.nilai.penilaian.destroy');
    Route::get('/nilai/{pengampuId}/sumatif-akhir', 'gridSumatifAkhir')->name('rapor.nilai.sumatif_akhir');
    Route::post('/nilai/{pengampuId}/sumatif-akhir', 'simpanSumatifAkhir')->name('rapor.nilai.sumatif_akhir.simpan');
    Route::post('/nilai/{pengampuId}/konversi/data', 'konversiData')->name('rapor.nilai.konversi.data');
    Route::post('/nilai/{pengampuId}/konversi/pratinjau', 'konversiPratinjau')->name('rapor.nilai.konversi.pratinjau');
    Route::post('/nilai/{pengampuId}/konversi/terapkan', 'konversiTerapkan')->name('rapor.nilai.konversi.terapkan');
  });

/*
|--------------------------------------------------------------------------
| ERAPOR FASE 1C — Rapor Kelas (wali kelas) & Finalisasi
|--------------------------------------------------------------------------
*/
Route::controller(RaporKelasController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/kelas', 'index')->name('rapor.kelas');
    Route::get('/kelas/{rombelId}/kehadiran', 'kehadiran')->name('rapor.kelas.kehadiran');
    Route::get('/kelas/{rombelId}/kehadiran/impor', 'imporKehadiran')->name('rapor.kelas.kehadiran.impor');
    Route::get('/kelas/{rombelId}/kehadiran/impor/template', 'templateImporKehadiran')->name('rapor.kelas.kehadiran.impor.template');
    Route::post('/kelas/{rombelId}/kehadiran/impor/pratinjau', 'pratinjauImporKehadiran')->name('rapor.kelas.kehadiran.impor.pratinjau');
    Route::post('/kelas/{rombelId}/kehadiran/impor/terapkan', 'terapkanImporKehadiran')->name('rapor.kelas.kehadiran.impor.terapkan');
    Route::get('/kelas/{rombelId}/catatan', 'catatan')->name('rapor.kelas.catatan');
    Route::post('/kelas/{rombelId}/catatan/ai-pesan', 'catatanAiSimpanPesan')->name('rapor.kelas.catatan.ai_pesan');
    Route::post('/kelas/{rombelId}/catatan/ai-semua', 'catatanAiSemua')->name('rapor.kelas.catatan.ai_semua');
    Route::post('/kelas/{rombelId}/catatan/ai-terapkan', 'catatanAiTerapkan')->name('rapor.kelas.catatan.ai_terapkan');
    Route::post('/kelas/{rombelId}/catatan/ai/{anggotaId}', 'catatanAiSatu')->name('rapor.kelas.catatan.ai');
    Route::get('/kelas/{rombelId}/cek-kelengkapan', 'cekKelengkapan')->name('rapor.kelas.cek');
    Route::get('/kelas/{rombelId}/kenaikan', 'kenaikan')->name('rapor.kelas.kenaikan');
    Route::get('/kelas/{rombelId}/kelulusan', 'kelulusan')->name('rapor.kelas.kelulusan');
    Route::post('/kelas/{rombelId}/pelengkap', 'simpanPelengkap')->name('rapor.kelas.pelengkap');
    Route::post('/kelas/{rombelId}/finalisasi', 'finalisasi')->name('rapor.kelas.finalisasi');
    Route::post('/kelas/{rombelId}/buka-kunci', 'bukaKunci')->name('rapor.kelas.buka-kunci');
  });


/*
|--------------------------------------------------------------------------
| ERAPOR — Modul Kokurikuler (Perbaikan #11)
|--------------------------------------------------------------------------
| Operator hanya mengatur kelompok + anggota + koordinator;
| tema, kegiatan, target, nilai & deskripsi diisi koordinator.
*/
Route::controller(RaporKokuKelompokController::class)
  ->prefix('rapor/koku')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/kelompok', 'index')->name('rapor.koku.kelompok');
    Route::post('/kelompok', 'store')->name('rapor.koku.kelompok.store');
    Route::put('/kelompok/{id}', 'update')->name('rapor.koku.kelompok.update');
    Route::delete('/kelompok/{id}', 'destroy')->name('rapor.koku.kelompok.destroy');
    Route::get('/kelompok/{id}/anggota', 'anggota')->name('rapor.koku.kelompok.anggota');
    Route::post('/kelompok/{id}/anggota', 'simpanAnggota')->name('rapor.koku.kelompok.anggota.simpan');
    Route::get('/kelompok/{id}/anggota/rombel/{rombelId}', 'daftarSiswaRombel')->name('rapor.koku.kelompok.anggota.rombel');
    Route::delete('/kelompok/{id}/anggota/{anggotaId}', 'hapusAnggota')->name('rapor.koku.kelompok.anggota.hapus');
    Route::post('/kelompok/{id}/anggota/hapus-massal', 'hapusMassal')->name('rapor.koku.kelompok.anggota.hapus_massal');
  });

Route::controller(RaporKokuNilaiController::class)
  ->prefix('rapor/koku')
  ->middleware(['auth:sanctum', 'role:Guru'])
  ->group(function () {
    Route::get('/nilai', 'index')->name('rapor.koku.nilai');
    Route::get('/nilai/{kelompokId}/kegiatan', 'kegiatan')->name('rapor.koku.nilai.kegiatan');
    Route::post('/nilai/{kelompokId}/tema', 'storeTema')->name('rapor.koku.nilai.tema.store');
    Route::delete('/nilai/{kelompokId}/tema/{temaId}', 'destroyTema')->name('rapor.koku.nilai.tema.destroy');
    Route::post('/nilai/{kelompokId}/kegiatan', 'storeKegiatan')->name('rapor.koku.nilai.kegiatan.store');
    Route::put('/nilai/kegiatan/{kegiatanId}', 'updateKegiatan')->name('rapor.koku.nilai.kegiatan.update');
    Route::delete('/nilai/kegiatan/{kegiatanId}', 'destroyKegiatan')->name('rapor.koku.nilai.kegiatan.destroy');
    Route::get('/nilai/kegiatan/{kegiatanId}/target', 'target')->name('rapor.koku.nilai.target');
    Route::post('/nilai/kegiatan/{kegiatanId}/target', 'simpanTarget')->name('rapor.koku.nilai.target.simpan');
    Route::get('/nilai/kegiatan/{kegiatanId}', 'nilai')->name('rapor.koku.nilai.grid');
    Route::post('/nilai/kegiatan/{kegiatanId}', 'simpanNilai')->name('rapor.koku.nilai.grid.simpan');
    Route::get('/nilai/kegiatan/{kegiatanId}/impor', 'imporNilai')->name('rapor.koku.nilai.impor');
    Route::get('/nilai/kegiatan/{kegiatanId}/impor/template', 'templateImporNilai')->name('rapor.koku.nilai.impor.template');
    Route::post('/nilai/kegiatan/{kegiatanId}/impor/pratinjau', 'pratinjauImporNilai')->name('rapor.koku.nilai.impor.pratinjau');
    Route::post('/nilai/kegiatan/{kegiatanId}/impor/terapkan', 'terapkanImporNilai')->name('rapor.koku.nilai.impor.terapkan');
    Route::get('/nilai/{kelompokId}/deskripsi', 'deskripsi')->name('rapor.koku.nilai.deskripsi');
    Route::post('/nilai/{kelompokId}/deskripsi/generate', 'generateDeskripsi')->name('rapor.koku.nilai.deskripsi.generate');
    Route::post('/nilai/{kelompokId}/deskripsi', 'simpanDeskripsi')->name('rapor.koku.nilai.deskripsi.simpan');
    Route::post('/nilai/{kelompokId}/deskripsi/{anggotaId}/reset', 'resetDeskripsiSatu')->name('rapor.koku.nilai.deskripsi.reset_satu');
    Route::post('/nilai/{kelompokId}/deskripsi/{anggotaId}/simpan', 'simpanDeskripsiSatu')->name('rapor.koku.nilai.deskripsi.simpan_satu');
    Route::post('/nilai/{kelompokId}/deskripsi/{anggotaId}/ai', 'rapikanDeskripsiAi')->name('rapor.koku.nilai.deskripsi.ai');
    Route::post('/nilai/{kelompokId}/deskripsi/ai-semua', 'rapikanDeskripsiAiSemua')->name('rapor.koku.nilai.deskripsi.ai_semua');
    Route::post('/nilai/{kelompokId}/deskripsi/ai-semua/simpan', 'simpanDeskripsiAiSemua')->name('rapor.koku.nilai.deskripsi.ai_semua.simpan');
  });


/*
|--------------------------------------------------------------------------
| ERAPOR — Ekstrakurikuler ala eRapor (Perbaikan #13)
|--------------------------------------------------------------------------
| Operator mengatur kelas ekskul per rombel + peserta + pembina;
| nilai (predikat & keterangan) diisi pembina.
*/
Route::controller(RaporEkskulKelasController::class)
  ->prefix('rapor/ekskul')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/kelas', 'index')->name('rapor.ekskul.kelas');
    Route::post('/kelas', 'store')->name('rapor.ekskul.kelas.store');
    Route::put('/kelas/{id}', 'update')->name('rapor.ekskul.kelas.update');
    Route::delete('/kelas/{id}', 'destroy')->name('rapor.ekskul.kelas.destroy');
    Route::get('/kelas/{id}/peserta', 'peserta')->name('rapor.ekskul.kelas.peserta');
    Route::post('/kelas/{id}/peserta', 'simpanPeserta')->name('rapor.ekskul.kelas.peserta.simpan');
    Route::get('/kelas/{id}/peserta/rombel/{rombelId}', 'daftarSiswaRombel')->name('rapor.ekskul.kelas.peserta.rombel');
    Route::delete('/kelas/{id}/peserta/{pesertaId}', 'hapusPeserta')->name('rapor.ekskul.kelas.peserta.hapus');
    Route::post('/kelas/{id}/peserta/hapus-massal', 'hapusMassal')->name('rapor.ekskul.kelas.peserta.hapus_massal');
  });

Route::controller(RaporEkskulNilaiController::class)
  ->prefix('rapor/ekskul')
  ->middleware(['auth:sanctum', 'role:Guru|Pembina Ekskul'])
  ->group(function () {
    Route::get('/nilai', 'index')->name('rapor.ekskul.nilai');
    Route::get('/nilai/{kelasId}', 'grid')->name('rapor.ekskul.nilai.grid');
    Route::post('/nilai/{kelasId}', 'simpan')->name('rapor.ekskul.nilai.simpan');
    Route::get('/nilai/{kelasId}/impor', 'impor')->name('rapor.ekskul.nilai.impor');
    Route::get('/nilai/{kelasId}/impor/template', 'templateImpor')->name('rapor.ekskul.nilai.impor.template');
    Route::post('/nilai/{kelasId}/impor/pratinjau', 'pratinjauImpor')->name('rapor.ekskul.nilai.impor.pratinjau');
    Route::post('/nilai/{kelasId}/impor/terapkan', 'terapkanImpor')->name('rapor.ekskul.nilai.impor.terapkan');
  });

Route::controller(RaporCetakController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/kelas/{rombelId}/cetak', 'cetakRombel')->name('rapor.kelas.cetak');
    Route::get('/kelas/{rombelId}/cetak-p5', 'cetakP5Rombel')->name('rapor.kelas.cetak.p5');
    Route::get('/kelas/{rombelId}/halaman-cetak', 'halamanCetak')->name('rapor.kelas.cetak.halaman');
    Route::get('/kelas/{rombelId}/cetak-penerimaan-pengembalian', 'cetakPenerimaanPengembalian')->name('rapor.kelas.cetak.penerimaan_pengembalian');
    Route::get('/kelas/{rombelId}/cetak-identitas', 'cetakIdentitasRombel')->name('rapor.kelas.cetak.identitas');
    Route::get('/kelas/{rombelId}/piagam', 'halamanPiagam')->name('rapor.kelas.piagam');
    Route::get('/kelas/{rombelId}/piagam/cetak', 'cetakPiagam')->name('rapor.kelas.piagam.cetak');
    Route::get('/cetak/{anggotaId}', 'cetakSiswa')->name('rapor.cetak.siswa');
    Route::get('/cetak/{anggotaId}/sampul', 'cetakSampul')->name('rapor.cetak.sampul');
    Route::get('/cetak/{anggotaId}/identitas', 'cetakIdentitas')->name('rapor.cetak.identitas');
    Route::get('/cetak/{anggotaId}/p5', 'cetakP5')->name('rapor.cetak.p5');
  });

/*
|--------------------------------------------------------------------------
| ERAPOR FASE 1D — Leger Rapor
|--------------------------------------------------------------------------
*/
Route::controller(RaporLegerController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/leger', 'index')->name('rapor.leger');
    Route::get('/leger/{rombelId}', 'show')->name('rapor.leger.show');
    Route::get('/leger/{rombelId}/excel', 'excel')->name('rapor.leger.excel');
  });

/*
|--------------------------------------------------------------------------
| STATUS NILAI PER ROMBEL — kini diakses dari tombol Status pada
| kartu Rapor Kelas; halamannya di bawah /rapor/kelas/{id}/status
| supaya menu Rapor Kelas tetap tersorot.
|--------------------------------------------------------------------------
*/
Route::controller(RaporStatusController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
  ->group(function () {
    Route::get('/kelas/{rombelId}/status', 'show')->name('rapor.kelas.status');
  });

/*
|--------------------------------------------------------------------------
| ERAPOR FASE 1E — Migrasi data eRapor lama (unggah dump → pratinjau
| dengan pemetaan mapel → terapkan). Admin + Operator Sekolah.
|--------------------------------------------------------------------------
*/
Route::controller(RaporMigrasiController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/migrasi', 'index')->name('rapor.migrasi');
    Route::post('/migrasi/unggah', 'unggah')->name('rapor.migrasi.unggah');
    Route::get('/migrasi/pratinjau', 'pratinjau')->name('rapor.migrasi.pratinjau');
    Route::post('/migrasi/terapkan', 'terapkan')->name('rapor.migrasi.terapkan');
    Route::post('/migrasi/batal', 'batal')->name('rapor.migrasi.batal');
  });

Route::controller(RaporKirimDapodikController::class)
  ->prefix('rapor')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/kirim-dapodik', 'index')->name('rapor.kirim-dapodik');
  });

/*
|--------------------------------------------------------------------------
| MAPEL MASTER
|--------------------------------------------------------------------------
*/
Route::controller(MapelMasterController::class)
  ->prefix('mapel')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('mapel.index');
    Route::get('/table', 'table');
    Route::post('/', 'store');
    Route::put('/{mapelMaster}', 'update');
    Route::delete('/{mapelMaster}', 'destroy');
  });


/*
|--------------------------------------------------------------------------
| PTK
|--------------------------------------------------------------------------
*/
// Foto PTK dialirkan lewat route untuk SEMUA pengguna yang sudah login
// (avatar navbar tampil juga untuk Guru) — jadi route ini di luar grup
// role Admin|Operator Sekolah di bawah. SekolahScope pada model tetap
// membatasi PTK yang bisa diakses sesuai sekolah pengguna.
Route::get('/ptk/{ptk}/foto', [PtkController::class, 'foto'])
  ->middleware('auth:sanctum')
  ->name('ptk.foto');

// Foto siswa dialirkan lewat route yang sama polanya (daftar SKHU, SKL,
// Ijazah memakai asset('storage/...') yang pecah di hosting tanpa
// symlink). Di luar grup role siswa di bawah supaya Guru pun bisa
// memuat avatar daftar; pembatasan sekolahnya ada di controller
// (SiswaController::foto), karena model Siswa tidak memakai SekolahScope.
Route::get('/siswa/{siswa}/foto', [SiswaController::class, 'foto'])
  ->middleware('auth:sanctum')
  ->name('siswa.foto');

Route::controller(PtkController::class)
  ->prefix('ptk')
  ->name('ptk.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/data', 'data')->name('data');
    Route::get('/create', 'buat')->name('create');
    Route::get('/{id}/ubah', 'ubah')->name('ubah');
    Route::get('/{id}/edit', 'edit')->name('edit');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('destroy');
    Route::post('/{id}/generate-akun', 'generateAkun')->name('generate-akun');
    Route::post('/{id}/status', 'updateStatus')->name('status');
    Route::get('/{id}/pangkat', 'daftarPangkat')->name('pangkat.index');
    Route::post('/{id}/pangkat', 'simpanPangkat')->name('pangkat.store');
    Route::delete('/{id}/pangkat/{riwayatId}', 'hapusPangkat')->name('pangkat.destroy');
  });


/*
|--------------------------------------------------------------------------
| ROMBEL
|--------------------------------------------------------------------------
*/
Route::controller(RombelController::class)
  ->prefix('rombel')
  ->name('rombel.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tabel', 'tabel')->name('tabel');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('destroy');
  });

// Anggota Rombel (bagian dari menu Rombel)
Route::controller(RombelAnggotaController::class)
  ->prefix('anggota-rombel')
  ->name('anggota-rombel.')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah'])
  ->group(function () {
    Route::get('/{rombel_id}/list', 'rombelAnggota')->name('list');
    Route::get('/{rombel_id}/tersedia', 'listSiswaTersedia')->name('tersedia');
    Route::post('/', 'store')->name('store');
    Route::post('/hapus-massal', 'destroyMassal')->name('hapus-massal');
    Route::post('/pindah', 'pindah')->name('pindah');
    Route::delete('/{id}', 'destroy')->name('destroy');
  });

// Riwayat rombel pada halaman Detail Siswa: bacaan murni, jadi
// terbuka bagi semua peran staf yang boleh membuka Detail Siswa.
// (Sebelumnya rute ini ikut grup Admin|Operator di atas, sehingga
// guru/kepala sekolah/bendahara selalu menerima 403 dan halaman
// menampilkannya sebagai riwayat kosong.)
Route::get('anggota-rombel/{siswa_id}/riwayat', [RombelAnggotaController::class, 'riwayatSiswa'])
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah|Bendahara|Pustakawan'])
  ->name('anggota-rombel.riwayat');


/*
|--------------------------------------------------------------------------
| WALI KELAS
|--------------------------------------------------------------------------
*/
Route::controller(WaliKelasController::class)
  ->prefix('wali-kelas')
  ->name('wali.kelas.')
  ->middleware(['auth:sanctum', 'role:Guru'])
  ->group(function () {
    Route::get('/{rombel_id}/siswa', 'dataSiswa')->name('siswa');
    Route::get('/{rombel_id}/absensi', 'absensi')->name('absensi');
  });

Route::get('wali-kelas/{rombel_id}/tabelSiswa', [SiswaController::class, 'tabel'])
  ->middleware(['auth:sanctum', 'role:Guru']);


/*
|--------------------------------------------------------------------------
| SEKOLAH LOGO
|--------------------------------------------------------------------------
*/
Route::controller(SekolahLogoController::class)
  ->prefix('logo')
  ->middleware(['auth:sanctum', 'role:Operator Sekolah'])
  ->group(function () {
    Route::get('/', 'index')->name('logo');
    Route::post('/upload', 'upload');
    Route::post('/hapus', 'hapus');
  });

// Lihat aset dibuka untuk semua pengguna yang masuk: controller
// membatasinya ke sekolah pengguna sendiri, dan dashboard semua
// peran memakainya untuk menampilkan logo sekolah. Pengelolaan
// (unggah/hapus/halaman) tetap khusus Operator Sekolah di atas.
Route::get('/logo/lihat/{tipe}', [SekolahLogoController::class, 'lihat'])
  ->middleware('auth:sanctum');


/*
|--------------------------------------------------------------------------
| SKL (Surat Keterangan Lulus)
|--------------------------------------------------------------------------
*/
Route::middleware(['fitur:skl'])->group(function () {
  // SKL - Komponen & Sub-Komponen (Master, Admin Only)
  Route::controller(SklKomponenController::class)
    ->prefix('skl/komponen')
    ->name('skl.komponen.')
    ->middleware(['auth:sanctum', 'role:Admin', 'semester.session'])
    ->group(function () {
      Route::get('/', 'index')->name('index');
      Route::get('/create', 'create')->name('create');
      Route::post('/', 'store')->name('store');
      Route::post('/salin', 'salin')->name('salin');
      Route::get('/{komponen}/edit', 'edit')->name('edit');
      Route::put('/{komponen}', 'update')->name('update');
      Route::delete('/{komponen}', 'destroy')->name('destroy');

      // Sub-komponen (nested resource)
      Route::get('/{komponen}/sub', [SklKomponenSubController::class, 'index'])->name('sub.index');
      Route::post('/{komponen}/sub', [SklKomponenSubController::class, 'store'])->name('sub.store');
      Route::put('/{komponen}/sub/{sub}', [SklKomponenSubController::class, 'update'])->name('sub.update');
      Route::delete('/{komponen}/sub/{sub}', [SklKomponenSubController::class, 'destroy'])->name('sub.destroy');
    });

  // SKL - Persetujuan (Kepala Sekolah)
  Route::controller(SklController::class)
    ->prefix('skl')
    ->name('skl.')
    ->middleware(['auth:sanctum', 'role:Kepala Sekolah'])
    ->group(function () {
      Route::post('/bulk/setujui', 'bulkSetujui')->name('bulk.setujui');
      Route::post('/bulk/batal-setujui', 'bulkBatalSetujui')->name('bulk.batal_setujui');
      Route::post('/bulk/tolak', 'bulkTolak')->name('bulk.tolak');
      Route::post('/{skl}/setujui', 'setujui')->name('setujui');
      Route::post('/{skl}/tolak', 'tolak')->name('tolak');
    });

  // SKL - Konfigurasi Mode Input (Operator Sekolah, fitur: skl [asumsi, lihat catatan])
  Route::controller(SklKonfigurasiController::class)
    ->prefix('skl/konfigurasi')
    ->name('skl.konfigurasi.')
    ->middleware(['auth:sanctum', 'role:Operator Sekolah'])
    ->group(function () {
      Route::get('/', 'edit')->name('edit');
      Route::put('/', 'update')->name('update');
    });

  // SKL - Kelola (Operator Sekolah dan Guru wali kelas; grup ini
  // didaftarkan lebih dulu supaya /create tidak tertangkap pola
  // /{skl} milik grup baca)
  Route::controller(SklController::class)
    ->prefix('skl')
    ->name('skl.')
    ->middleware(['auth:sanctum', 'role:Operator Sekolah|Guru'])
    ->group(function () {
      Route::post('/bulk/ajukan', 'bulkAjukan')->name('bulk.ajukan');
      Route::delete('/bulk/hapus', 'bulkHapus')->name('bulk.hapus');
      Route::get('/create', 'create')->name('create');
      Route::post('/', 'store')->name('store');
      Route::get('/{skl}/edit', 'edit')->name('edit');
      Route::put('/{skl}', 'update')->name('update');
      Route::delete('/{skl}', 'destroy')->name('destroy');
      Route::get('/{skl}/nilai', 'editNilai')->name('nilai.edit');
      Route::put('/{skl}/nilai', 'updateNilai')->name('nilai.update');
      Route::put('/{skl}/nomor', 'updateNomor')->name('nomor.update');
      Route::post('/{skl}/ajukan', 'ajukan')->name('ajukan');
      Route::post('/sync', 'sync')->name('sync');
      Route::get('/pengaturan-nomor', 'pengaturanNomor')->name('pengaturan-nomor');
      Route::post('/pengaturan-nomor', 'simpanPengaturanNomor')->name('pengaturan-nomor.simpan');
      Route::get('/template/download', 'downloadTemplate')->name('template.download');
      Route::get('/leger/download', 'downloadLeger')->name('leger.download');
      Route::post('/import', 'importNilai')->name('import');
    });

  // SKL - Kelola Template Cetak (Admin; didaftarkan sebelum grup
  // baca supaya /template tidak tertangkap pola /{skl})
  Route::controller(SklController::class)
    ->prefix('skl')
    ->middleware(['auth:sanctum', 'role:Admin', 'fitur:skl'])
    ->group(function () {
      Route::get('/template', 'templateIndex');
      Route::post('/template', 'templateStore');
      Route::put('/template/{id}', 'templateUpdate');
      Route::delete('/template/{id}', 'templateDestroy');
      Route::post('/kunci', 'kunci')->name('skl.kunci');
    });

  // SKL - Baca (Admin dan Kepala Sekolah boleh melihat;
  // Kepala Sekolah bertindak lewat grup persetujuan)
  Route::controller(SklController::class)
    ->prefix('skl')
    ->name('skl.')
    ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah'])
    ->group(function () {
      Route::get('/bulk/cetak', 'generateBulk')->name('bulk.cetak');
      Route::get('/', 'index')->name('index');
      Route::get('/{skl}', 'show')->name('show');
      Route::get('/{id}/preview', 'previewPdf')->name('preview');
      Route::get('/{id}/download', 'generatePdf')->name('download');
    });
});
/*
|--------------------------------------------------------------------------
| SKHU
|--------------------------------------------------------------------------
*/
// SKHU - Baca (Admin boleh melihat; yang mengisi dibatasi di grup kelola)
Route::controller(SkhuController::class)
  ->prefix('skhu')
  ->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah', 'fitur:skhu'])
  ->group(function () {
    Route::get('/', 'index')->name('skhu');
    Route::get('/download-bulk', 'generateBulk');
    Route::get('/siswa/{siswa_id}', 'formSiswa')->name('skhu.form'); // Nama unik agar tidak bentrok dengan index 'skhu'
    Route::get('/pdf/{skhu_id}', 'generatePdf');
    Route::get('view/{skhu_id}', 'previewPdf');
  });

// SKHU - Kelola (Operator Sekolah dan Guru wali kelas; penjaga
// wali kelasnya ditegakkan di controller)
Route::controller(SkhuController::class)
  ->prefix('skhu')
  ->middleware(['auth:sanctum', 'role:Operator Sekolah|Guru', 'fitur:skhu'])
  ->group(function () {
    Route::post('/finalisasi-semua', 'finalisasiSemua');
    Route::post('/siswa/{siswa_id}/simpan', 'simpan');
    Route::post('/siswa/{skhu_id}/updateStatus', 'updateStatus');
    // Impor untuk wali kelas juga — baris di luar rombelnya
    // dilewati di dalam import (daftar putih per Guru)
    Route::get('/import/template', 'downloadTemplate');
    Route::get('/leger', 'downloadLeger');
    Route::post('/import', 'importNilai');
  });

// SKHU - Khusus Operator (halaman impor mandiri & pengaturan
// angkatan; impor + template juga terbuka untuk Guru lewat grup
// kelola di atas dengan kurungan rombel)
Route::controller(SkhuController::class)
  ->prefix('skhu')
  ->middleware(['auth:sanctum', 'role:Operator Sekolah', 'fitur:skhu'])
  ->group(function () {
    Route::get('/import', 'halamanImport');
    // Nama route berawalan 'skhu' WAJIB ada: penanda menu aktif
    // di sidebar mencocokkan awalan nama route dengan slug menu —
    // tanpa nama, highlight SKHU hilang di halaman ini
    Route::get('/pengaturan-angkatan', 'pengaturanAngkatan')->name('skhu.pengaturan-angkatan');
    Route::post('/pengaturan-angkatan', 'simpanPengaturanAngkatan')->name('skhu.simpan-pengaturan-angkatan');
  });

// SKHU - Kelola Template Cetak (Admin; template berlaku lintas sekolah
// untuk satu jenjang + semester, jadi bukan domain Operator)
Route::controller(SkhuController::class)
  ->prefix('skhu')
  ->middleware(['auth:sanctum', 'role:Admin', 'fitur:skhu'])
  ->group(function () {
    Route::get('/template', 'templateIndex');
    Route::post('/template', 'templateStore');
    Route::put('/template/{id}', 'templateUpdate');
    Route::delete('/template/{id}', 'templateDestroy');
    Route::post('/kunci', 'kunci')->name('skhu.kunci');
  });



/*
|--------------------------------------------------------------------------
| KALENDER PENDIDIKAN (fitur: kaldik)
|--------------------------------------------------------------------------
*/
Route::controller(KalenderPendidikanController::class)
  ->prefix('kalender-pendidikan')
  ->name('kalender-pendidikan.')
  ->middleware(['auth:sanctum', 'fitur:kaldik'])
  ->group(function () {
    Route::get('/cetak', 'cetak')->name('cetak');
    Route::get('/cetak-tabel', 'cetakTabel')->name('cetak-tabel');
    Route::get('/import/template', 'downloadTemplateImport')->name('import-template');
    Route::post('/import', 'import')->name('import');
    Route::get('/', 'index')->name('index');
    Route::get('/tabel', 'tabel');
    Route::post('/', 'store');
    Route::put('/{kalenderPendidikan}', 'update');
    Route::delete('/{kalenderPendidikan}', 'destroy');
  });


/*
|--------------------------------------------------------------------------
| KARTU PELAJAR (fitur: kartu-pelajar)
|--------------------------------------------------------------------------
*/
Route::controller(KartuPelajarController::class)
  ->prefix('kartu-pelajar')
  ->name('kartu-pelajar.')
  ->middleware(['auth:sanctum', 'fitur:kartu-pelajar'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/data', 'data')->name('data');
    Route::post('/cetak', 'cetak')->name('cetak');
  });


/*
|--------------------------------------------------------------------------
| KARTU PESERTA UJIAN (fitur: kartu-ujian)
|--------------------------------------------------------------------------
*/
Route::controller(KartuUjianController::class)
  ->prefix('kartu-ujian')
  ->name('kartu-ujian.')
  ->middleware(['auth:sanctum', 'fitur:kartu-ujian'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/data', 'data')->name('data');
    Route::post('/cetak', 'cetak')->name('cetak');
    Route::post('/ekspor-excel', 'eksporExcel')->name('ekspor.excel');
  });


/*
|--------------------------------------------------------------------------
| JADWAL PELAJARAN (fitur: jadwal-pelajaran)
|--------------------------------------------------------------------------
| Melihat: Admin, Operator Sekolah, Kepala Sekolah, Guru, Pustakawan.
| Menyusun (pengaturan jam, pengampu, isi kotak) hanya Operator
| Sekolah — peran lain mode lihat saja.
*/
Route::controller(JadwalPelajaranController::class)
  ->prefix('jadwal-pelajaran')
  ->name('jadwal-pelajaran.')
  ->middleware(['auth:sanctum', 'fitur:jadwal-pelajaran'])
  ->group(function () {
    Route::get('/', 'index')->name('index')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Guru|Pustakawan');
    Route::get('/ekspor-pdf-kelas', 'eksporPdfKelas')->name('ekspor.pdf.kelas')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Pustakawan');
    Route::get('/ekspor-pdf-guru', 'eksporPdfGuru')->name('ekspor.pdf.guru')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Pustakawan');
    Route::get('/editor/{rombel}', 'editor')->name('editor')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Guru|Pustakawan');
    Route::post('/editor/{rombel}/model', 'pilihModel')->name('rombel.model')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengaturan', 'pengaturan')->name('pengaturan')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengaturan/model', 'tambahModel')->name('pengaturan.model.tambah')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengaturan/baru', 'buatModel')->name('pengaturan.model.baru')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengaturan/baru', 'simpanModelBaru')->name('pengaturan.model.baru.simpan')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengaturan/{id}', 'pengaturanModel')->name('pengaturan.model')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengaturan/{id}', 'simpanPengaturan')->name('pengaturan.model.simpan')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengaturan/{id}/hapus', 'hapusModel')->name('pengaturan.model.hapus')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengaturan/{id}/template-impor', 'templateImpor')->name('pengaturan.model.template-impor')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengaturan/{id}/ekspor-excel', 'eksporExcel')->name('pengaturan.model.ekspor-excel')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengaturan/{id}/impor', 'imporJadwal')->name('pengaturan.model.impor')
      ->middleware('role:Operator Sekolah');
    Route::get('/pengampu/{rombel}', 'pengampu')->name('pengampu')
      ->middleware('role:Operator Sekolah');
    Route::post('/pengampu/{rombel}', 'simpanPengampu')->name('pengampu.simpan')
      ->middleware('role:Operator Sekolah');
    Route::post('/sel/simpan', 'simpanSel')->name('sel.simpan')
      ->middleware('role:Operator Sekolah');
    Route::post('/sel/hapus', 'hapusSel')->name('sel.hapus')
      ->middleware('role:Operator Sekolah');
  });


/*
|--------------------------------------------------------------------------
| DAFTAR HADIR SISWA (fitur: dh-siswa)
|--------------------------------------------------------------------------
*/
Route::controller(DhSiswaController::class)
  ->prefix('dh-siswa')
  ->name('dh-siswa.')
  ->middleware(['fitur:dh-siswa'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/cetak', 'cetak')->name('cetak');
    Route::get('/cover', 'cover')->name('cover');
  });

// routes/web.php
// Presensi - Baca (pengisi sesuai cakupannya + pemantau:
// Kepala Sekolah & Admin; kurungan per rombel ditegakkan
// di controller lewat bolehLihat)
Route::prefix('presensi')->name('presensi.')->middleware(['auth:sanctum', 'role:Admin|Operator Sekolah|Guru|Kepala Sekolah', 'fitur:presensi'])->group(function () {
  Route::get('/', [PresensiController::class, 'index'])->name('index');
  Route::get('/ajax-siswa', [PresensiController::class, 'ajaxSiswa'])->name('ajaxSiswa');
  Route::get('/rekap', [PresensiController::class, 'rekap'])->name('rekap');
  Route::get('/rekap/excel', [PresensiController::class, 'rekapExcel'])->name('rekap.excel');
  Route::get('/rekap/pdf', [PresensiController::class, 'rekapPdf'])->name('rekap.pdf');
});

// Presensi - Simpan (hanya peran pengisi: Operator Sekolah &
// Guru wali kelas; kurungan rombel + jendela koreksi Guru
// ditegakkan di controller lewat bolehIsi)
Route::prefix('presensi')->name('presensi.')->middleware(['auth:sanctum', 'role:Operator Sekolah|Guru', 'fitur:presensi'])->group(function () {
  Route::post('/store', [PresensiController::class, 'store'])->name('store');
});

// Presensi - Pengaturan sekolah (khusus Operator Sekolah)
Route::prefix('presensi')->name('presensi.')->middleware(['auth:sanctum', 'role:Operator Sekolah', 'fitur:presensi'])->group(function () {
  Route::post('/pengaturan', [PresensiController::class, 'simpanPengaturan'])->name('pengaturan');
});

Route::middleware(['auth:sanctum', 'role:Operator Sekolah'])->group(function () {
  Route::get('/periodic/copy-form', [\App\Http\Controllers\DataPeriodikController::class, 'showCopyForm'])->name('periodic.copy-form');
  Route::post('/periodic/copy', [\App\Http\Controllers\DataPeriodikController::class, 'copyData'])->name('periodic.copy');
});

Route::get('/sekolah-belum-aktif', function () {
  return view('errors.sekolah-belum-aktif');
})->middleware('auth:sanctum')->name('sekolah.belum-aktif');

/*
|--------------------------------------------------------------------------
| SURAT KELUAR (fitur: surat-keluar)
|--------------------------------------------------------------------------
| Buku agenda surat keluar per sekolah. Diterbitkan langsung
| oleh petugas (Operator Sekolah / Tata Usaha / Pustakawan) tanpa alur
| persetujuan. Kepala Sekolah mode lihat, Admin memantau per
| sekolah terpilih. Modul ini dikecualikan dari kunci semester
| global (digerakkan tanggal surat).
*/
Route::controller(SuratKeluarController::class)
  ->prefix('surat-keluar')
  ->name('surat-keluar.')
  ->middleware(['auth:sanctum', 'fitur:surat-keluar'])
  ->group(function () {
    Route::get('/', 'index')->name('index')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
    Route::get('/ekspor-excel', 'eksporExcel')->name('ekspor.excel')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
    Route::get('/cetak-agenda', 'cetakAgenda')->name('cetak.agenda')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
    Route::get('/buat', 'create')->name('create')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/', 'store')->name('store')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::get('/{surat}/ubah', 'edit')->name('edit')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
    Route::put('/{surat}', 'update')->name('update')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/{surat}/terbitkan', 'terbitkan')->name('terbitkan')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/{surat}/batalkan', 'batalkan')->name('batalkan')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::delete('/{surat}', 'hapus')->name('hapus')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/{surat}/berkas', 'berkasUnggah')->name('berkas.unggah')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::get('/berkas/{berkas}', 'berkasLihat')->name('berkas.lihat')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
    Route::delete('/berkas/{berkas}', 'berkasHapus')->name('berkas.hapus')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::get('/pengaturan', 'pengaturan')->name('pengaturan')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/pengaturan', 'simpanPengaturan')->name('pengaturan.simpan')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/pengaturan/kategori', 'kategoriSimpan')->name('kategori.simpan')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::delete('/pengaturan/kategori/{kategori}', 'kategoriHapus')->name('kategori.hapus')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
  });

/*
|--------------------------------------------------------------------------
| KELOLA BOS (fitur: kelola-bos) — Fase 1
|--------------------------------------------------------------------------
| Tampilan read-only cermin data ARKAS: Kertas Kerja
| (rapbs) dan BKU (kas_umum), disinkronkan agen dari laptop
| ARKAS lewat /api/bos/sinkron. Operator Sekolah, Kepala
| Sekolah & Bendahara (hanya membaca) melihat sekolahnya,
| Admin memantau per sekolah terpilih. Cermin bersifat
| hanya baca; penulisannya hanya lapisan kerja: nama
| alias tampilan (Fase 1.7) dan token agen sinkron
| (Fase 1.12).
*/
Route::controller(KelolaBosController::class)
  ->prefix('kelola-bos')
  ->name('kelola-bos.')
  ->middleware(['auth:sanctum', 'fitur:kelola-bos'])
  ->group(function () {
    Route::get('/kertas-kerja', 'kertasKerja')->name('kertas-kerja')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku', 'bku')->name('bku')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // SPJ Kwitansi (Fase 1) — cetak PDF kwitansi per nota
    // dari baris belanja BKU; mengikuti akses baca BKU.
    Route::get('/bku/kwitansi-massal', 'cetakKwitansiMassal')->name('bku.kwitansi-massal')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Cetak massal Tanda Terima & Nota Kontan — cakupan
    // dari modal yang sama dengan kwitansi massal.
    Route::get('/bku/tanda-terima-massal', 'cetakTandaTerimaMassal')->name('bku.tanda-terima-massal')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/nota-massal', 'cetakNotaMassal')->name('bku.nota-massal')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Unduh Word (.docx) massal — cakupan modal yang sama.
    Route::get('/bku/kwitansi-docx', 'kwitansiMassalDocx')->name('bku.kwitansi-docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/tanda-terima-docx', 'tandaTerimaMassalDocx')->name('bku.tanda-terima-docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/nota-docx', 'notaMassalDocx')->name('bku.nota-docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/ekspor-excel', 'eksporBkuExcel')->name('bku.ekspor-excel')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/kwitansi/{id}', 'cetakKwitansi')->name('bku.kwitansi')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/kwitansi/{id}/docx', 'kwitansiDocx')->name('bku.kwitansi.docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // SPJ Tanda Terima (Fase 2) — cetak PDF tanda terima
    // per grup non-barang dari baris belanja BKU;
    // mengikuti akses baca BKU.
    Route::get('/bku/tanda-terima/{id}', 'cetakTandaTerima')->name('bku.tanda-terima')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/tanda-terima/{id}/docx', 'tandaTerimaDocx')->name('bku.tanda-terima.docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Nomor resmi Dokumen Pembelian Barang (kategori
    // 900): keadaan terkunci untuk modal, pratinjau
    // Generate, dan penerbitan Terapkan — pola yang
    // sama dengan nomor SPJ BOS. Wajib didaftarkan
    // SEBELUM rute cetak di bawah, karena segmen
    // {jenis} rute cetak akan menelan 'nomor-status'
    // dan 'nomor-berikutnya' lebih dulu.
    Route::get('/bku/dokumen-barang/{id}/nomor-status', 'dokumenBarangNomorStatus')->name('bku.dokumen-barang.nomor-status')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/dokumen-barang/{id}/nomor-berikutnya', 'dokumenBarangNomorBerikutnya')->name('bku.dokumen-barang.nomor-berikutnya')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::post('/bku/dokumen-barang/{id}/nomor-terapkan', 'dokumenBarangNomorTerapkan')->name('bku.dokumen-barang.nomor-terapkan')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // Dokumen Pembelian Barang — cetak PDF per grup
    // barang: Surat Pesanan, BA Negosiasi, BA Serah
    // Terima, atau paket ketiganya; mengikuti akses
    // baca BKU.
    // Unduh Word Nota satu grup — didaftarkan sebelum
    // rute {jenis} di bawah agar segmen 'nota-docx'
    // tidak tertelan sebagai jenis dokumen.
    Route::get('/bku/dokumen-barang/{id}/nota-docx', 'notaDocx')->name('bku.dokumen-barang.nota-docx')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/bku/dokumen-barang/{id}/{jenis}', 'cetakDokumenBarang')->name('bku.dokumen-barang')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // SPJ BOS (Laporan Singkat per tahap) — halaman
    // penyusun dokumen laporan singkat + cetak PDF per
    // dokumen atau paket gabungan; mengikuti akses
    // baca BKU.
    Route::get('/spj-bos', 'spjBos')->name('spj-bos')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/spj-bos/cetak/{jenis}', 'cetakSpjDokumen')->name('spj-bos.cetak')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Unduh Excel Rekap Pajak & KIB — data sama dengan
    // dokumen cetaknya, kewenangan sama.
    Route::get('/spj-bos/excel/{jenis}', 'unduhSpjExcel')->name('spj-bos.excel')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Halaman input Rekon Pajak: isian tanggal bayar,
    // NTPN, ID billing, kode e-Bupot per jenis pajak.
    // Baca sama dokumen SPJ BOS; simpan tanpa Kepala
    // Sekolah yang hanya membaca.
    Route::get('/spj-bos/rekon-pajak', 'rekonPajak')->name('spj-bos.rekon-pajak')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::post('/spj-bos/rekon-pajak', 'rekonPajakSimpan')->name('spj-bos.rekon-pajak.simpan')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // Pratinjau nomor surat berikutnya (penomoran surat
    // keluar sekolah) untuk isian nomor dokumen SPJ.
    Route::get('/spj-bos/nomor-berikutnya', 'spjNomorBerikutnya')->name('spj-bos.nomor')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Terapkan nomor SPJ: terbitkan resmi ke daftar Surat
    // Keluar dan kunci nomornya (tulis — tanpa Kepala
    // Sekolah yang hanya membaca).
    Route::post('/spj-bos/nomor-terapkan', 'spjNomorTerapkan')->name('spj-bos.nomor.terapkan')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // SPJ Penerima (Fase 2) — editor daftar penerima per
    // grup transaksi BKU (modal di halaman BKU, semua
    // JSON). Baca mengikuti akses BKU; tulis hanya Admin
    // & Operator Sekolah — kecuali penanda status
    // selesai (per penerima & per grup) yang juga boleh
    // diubah Bendahara. Semua URL membawa id baris BKU
    // agar konteks sekolah selalu berasal dari baris itu.
    Route::get('/bku/{id}/penerima', 'penerimaData')->name('bku.penerima.data')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::post('/bku/{id}/penerima/ptk', 'penerimaTambahPtk')->name('bku.penerima.ptk')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/{id}/penerima/master', 'penerimaTambahMaster')->name('bku.penerima.master')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/{id}/penerima', 'penerimaSimpan')->name('bku.penerima.simpan')
      ->middleware('role:Admin|Operator Sekolah');
    Route::put('/bku/{id}/penerima/{penerimaId}', 'penerimaUbah')->name('bku.penerima.ubah')
      ->middleware('role:Admin|Operator Sekolah');
    Route::put('/bku/{id}/penerima/{penerimaId}/selesai', 'penerimaSelesaiUbah')->name('bku.penerima.selesai')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    Route::delete('/bku/{id}/penerima/{penerimaId}', 'penerimaHapus')->name('bku.penerima.hapus')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/{id}/penerima-master', 'penerimaMasterSimpan')->name('bku.penerima-master.simpan')
      ->middleware('role:Admin|Operator Sekolah');
    Route::put('/bku/{id}/penerima-master/{masterId}', 'penerimaMasterUbah')->name('bku.penerima-master.ubah')
      ->middleware('role:Admin|Operator Sekolah');
    Route::delete('/bku/{id}/penerima-master/{masterId}', 'penerimaMasterHapus')->name('bku.penerima-master.hapus')
      ->middleware('role:Admin|Operator Sekolah');
    // Meta grup SPJ — saklar status (belum/selesai)
    // & nomor VA SIPLah (manual) per grup transaksi.
    // Bendahara ikut boleh memanggil endpoint ini,
    // tetapi di controller ia dibatasi hanya mengubah
    // status (nomor VA, kategori & nama tampilan tidak
    // diterapkan untuknya).
    Route::put('/bku/{id}/penerima-grup', 'penerimaGrupUbah')->name('bku.penerima.grup')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // Keterangan grup SIPLah dari klik lencana SIPLah:
    // saklar Selesai + nomor VA + toko penerima satu
    // simpan. Bendahara ikut boleh memanggil, tetapi
    // di controller ia dibatasi hanya mengubah status.
    Route::put('/bku/{id}/siplah', 'siplahUbah')->name('bku.siplah')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // Bukti lampiran grup BKU (foto nota, bukti
    // transfer, foto barang, PDF): daftar & buka
    // berkas mengikuti akses baca BKU; unggah & hapus
    // hanya Admin, Operator Sekolah & Bendahara —
    // Kepala Sekolah hanya melihat. Berkas disimpan
    // di disk privat dan dibuka lewat rute lihat
    // dengan pemeriksaan sekolah aktif.
    Route::get('/bku/{id}/bukti', 'buktiData')->name('bku.bukti.data')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::post('/bku/{id}/bukti', 'buktiUnggah')->name('bku.bukti.unggah')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    Route::get('/bku/bukti/{buktiId}/lihat', 'buktiLihat')->name('bku.bukti.lihat')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::delete('/bku/{id}/bukti/{buktiId}', 'buktiHapus')->name('bku.bukti.hapus')
      ->middleware('role:Admin|Operator Sekolah|Bendahara');
    // SPJ Grup Manual — gabung beberapa nota / pecah satu
    // nota menjadi grup SPJ bernama alias (lapisan SPJ,
    // data ARKAS tidak diubah). Isi grup dibaca mengikuti
    // akses BKU; penulisan hanya Admin & Operator Sekolah.
    Route::get('/bku/{id}/grup-anggota', 'grupAnggota')->name('bku.grup-anggota')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Nama uraian BKU per baris: nama khusus satu item
    // belanja yang diedit dari BKU (hanya berlaku untuk
    // item itu sendiri) — penulisan hanya Admin &
    // Operator Sekolah, sejajar alias.
    Route::put('/bku/{id}/nama-baris', 'namaBarisUbah')->name('bku.nama-baris')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/grup-manual/gabung', 'grupManualGabung')->name('bku.grup-manual.gabung')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/grup-manual/pecah', 'grupManualPecah')->name('bku.grup-manual.pecah')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/grup-manual/batal', 'grupManualBatal')->name('bku.grup-manual.batal')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/bku/grup-manual/{grupId}/nama', 'grupManualUbahNama')->name('bku.grup-manual.nama')
      ->middleware('role:Admin|Operator Sekolah');
    Route::get('/perbandingan', 'perbandingan')->name('perbandingan')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/referensi/barang', 'referensiBarang')->name('referensi.barang')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/referensi/kegiatan', 'referensiKegiatan')->name('referensi.kegiatan')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    Route::get('/referensi/rekening', 'referensiRekening')->name('referensi.rekening')
      ->middleware('role:Admin|Operator Sekolah|Kepala Sekolah|Bendahara');
    // Nama alias (Fase 1.7) — satu-satunya penulisan Kelola
    // BOS; lapisan kerja pengguna, bukan data cermin ARKAS.
    // Kepala Sekolah & Bendahara hanya membaca, jadi tidak ikut di sini.
    Route::post('/alias', 'simpanAlias')->name('alias.simpan')
      ->middleware('role:Admin|Operator Sekolah');
    // Token sinkron (Fase 1.12) — pembuatan token agen
    // dari web; penulisan lapisan kerja kedua. Kepala
    // Sekolah & Bendahara tidak mengelola kunci akses,
    // jadi halaman maupun aksinya tertutup untuk mereka.
    Route::get('/token', 'token')->name('token')
      ->middleware('role:Admin|Operator Sekolah');
    Route::post('/token/buat', 'tokenBuat')->name('token.buat')
      ->middleware('role:Admin|Operator Sekolah');
  });

/*
|--------------------------------------------------------------------------
| SURAT PINDAH SISWA (anak modul Surat Keluar, fitur sama)
|--------------------------------------------------------------------------
| Surat Keterangan Pindah untuk siswa berstatus mutasi.
| Nomornya dari penghitung Surat Keluar, agendanya tercatat
| di buku agenda yang sama (sumber 'surat-pindah'). Awalan
| rute 'surat-keluar' membuatnya ikut terkecuali dari kunci
| semester global, sama seperti modul induknya.
*/
Route::controller(SuratPindahController::class)
  ->prefix('surat-keluar/pindah')
  ->name('surat-keluar.pindah.')
  ->middleware(['auth:sanctum', 'fitur:surat-keluar'])
  ->group(function () {
    Route::get('/baru/{registrasi}', 'create')->name('create')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::post('/baru/{registrasi}', 'store')->name('store')
      ->middleware('role:Operator Sekolah|Tata Usaha|Pustakawan');
    Route::get('/{surat}/cetak', 'cetak')->name('cetak')
      ->middleware('role:Admin|Operator Sekolah|Tata Usaha|Kepala Sekolah|Pustakawan');
  });



Route::middleware(['auth'])->prefix('learning-modules')->name('learning-modules.')->group(function () {
  Route::get('/', [LearningModuleController::class, 'index'])->name('index');
  Route::get('/create', [LearningModuleController::class, 'create'])->name('create');
  Route::get('/data', [LearningModuleController::class, 'data'])->name('data');
  Route::post('/', [LearningModuleController::class, 'store'])->name('store');
  Route::get('/{learningModule}', [LearningModuleController::class, 'show'])->name('show');
  Route::post('/{learningModule}/retry', [LearningModuleController::class, 'retry'])->name('retry');
  // routes/web.php — dalam group learning-modules.
  Route::get('/{learningModule}/export', [LearningModuleController::class, 'export'])->name('export');
});


/*
|--------------------------------------------------------------------------
| FORMULIR K3S (fitur: formulir) — pulau Inertia/Vue
|--------------------------------------------------------------------------
| Batch 1 menyediakan halaman pembuka; Batch 2 menambahkan route
| builder (kelola form) khusus Admin di bawah ini.
*/
Route::controller(FormulirController::class)
  ->prefix('formulir')
  ->name('formulir.')
  ->middleware(['auth:sanctum', 'fitur:formulir'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
  });

Route::controller(FormulirBuilderController::class)
  ->prefix('formulir/kelola')
  ->name('formulir.kelola.')
  ->middleware(['auth:sanctum', 'fitur:formulir', 'role:Admin'])
  ->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/buat', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{formulir}/edit', 'edit')->name('edit');
    Route::put('/{formulir}', 'update')->name('update');
    Route::delete('/{formulir}', 'destroy')->name('destroy');
    Route::put('/{formulir}/struktur', 'updateStructure')->name('structure');
  });

/*
|--------------------------------------------------------------------------
| FORMULIR K3S — jawaban & ekspor (Batch 4, khusus Admin)
|--------------------------------------------------------------------------
| Daftar/detail jawaban, ekspor Excel, ekspor berkas (ZIP), dan
| pemantauan per sekolah. Route ekspor didaftarkan sebelum route
| detail {submission} agar tidak tertangkap sebagai id jawaban.
*/
Route::controller(FormulirSubmissionController::class)
  ->prefix('formulir/kelola')
  ->name('formulir.kelola.')
  ->middleware(['auth:sanctum', 'fitur:formulir', 'role:Admin'])
  ->group(function () {
    Route::get('/{formulir}/jawaban', 'index')->name('submissions.index');
    Route::get('/{formulir}/jawaban/ekspor', 'exportExcel')->name('submissions.export');
    Route::get('/{formulir}/jawaban/ekspor-berkas', 'exportFiles')->name('submissions.exportFiles');
    Route::get('/{formulir}/jawaban/{submission}', 'show')->name('submissions.show');
  });

/*
|--------------------------------------------------------------------------
| FORMULIR K3S — halaman pengisian publik (Batch 3)
|--------------------------------------------------------------------------
| Route ini SENGAJA tanpa middleware auth/fitur: akses diatur oleh
| status form, periode, require_login, dan target role di dalam
| FormulirPublikController (persis pola form-k3s). Parameter anak
| memakai nama {submission} agar binding berlingkup (scopeBindings)
| memakai relasi submissions() pada model Formulir — nama relasi
| diturunkan Laravel dari nama parameter (Str::plural).
*/
// Lampiran jawaban formulir: disk privat, hanya lewat tautan
// bertanda tangan (diterbitkan FormulirBerkas::url() di halaman
// yang sudah berpenjaga). Didaftarkan sebelum grup /form/{slug}.
Route::get('/form/berkas/{berkas}', [FormulirPublikController::class, 'berkasLihat'])
  ->middleware('signed')
  ->name('formulir.berkas.lihat');

Route::controller(FormulirPublikController::class)
  ->prefix('form')
  ->name('formulir.publik.')
  ->group(function () {
    Route::get('/{formulir:slug}', 'show')->name('show');
    Route::get('/{formulir:slug}/isi', 'create')->name('isi');
    Route::post('/{formulir:slug}', 'store')->name('simpan');

    Route::scopeBindings()->group(function () {
      // Pengguna login
      Route::get('/{formulir:slug}/jawaban/{submission}', 'edit')->name('edit');
      Route::put('/{formulir:slug}/jawaban/{submission}', 'update')->name('update');
      Route::get('/{formulir:slug}/jawaban/{submission}/lihat', 'review')
        ->middleware('auth')
        ->name('review');

      // Tamu (signed URL)
      Route::middleware('signed')->group(function () {
        Route::get('/{formulir:slug}/jawaban/{submission}/tamu', 'editGuest')->name('tamu.edit');
        Route::put('/{formulir:slug}/jawaban/{submission}/tamu', 'updateGuest')->name('tamu.update');
        Route::get('/{formulir:slug}/jawaban/{submission}/tamu/lihat', 'reviewGuest')->name('tamu.review');
      });
    });
  });
