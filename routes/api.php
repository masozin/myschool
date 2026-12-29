<?php

use App\Http\Controllers\Api\AbsenApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\BosSinkronController;
use App\Http\Controllers\Api\DapodikSinkronController;
use App\Http\Controllers\Api\InfoApiController;
use App\Http\Controllers\Api\JadwalApiController;
use App\Http\Controllers\Api\PresensiApiController;
use App\Http\Controllers\Api\SinkronDesktopController;
use App\Http\Controllers\Api\SiswaApiController;
use App\Http\Controllers\ValidasiKelulusan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
  return $request->user();
})->middleware('auth:sanctum');

/*
|--------------------------------------------------------------------------
| SINKRON KELOLA BOS — agen di laptop ARKAS mengirim cermin
| data ARKAS per tabel. Otentikasi BUKAN Sanctum pengguna,
| melainkan token sinkron per sekolah (middleware bos.token);
| sekolah tujuan ditentukan token, bukan isi kiriman.
|--------------------------------------------------------------------------
*/
Route::middleware('bos.token')
  ->prefix('bos/sinkron')
  ->group(function () {
    Route::get('/cek', [BosSinkronController::class, 'cek']);
    Route::post('/{tabel}', [BosSinkronController::class, 'simpan'])
      ->where('tabel', 'kas-umum|kas-nota|rapbs|rapbs-periode|anggaran|ref-rekening|ref-kode|ref-bku|ref-acuan-barang|ref-satuan|ref-periode|penjab');
  });

/*
|--------------------------------------------------------------------------
| SINKRON DAPODIK — agen di komputer Dapodik mendorong potret
| WebService Dapodik (GTK, peserta didik, rombel + anggota) untuk
| satu semester. Token agen sama dengan Kelola BOS (bos.token);
| sekolah tujuan ditentukan token.
|--------------------------------------------------------------------------
*/
Route::middleware('bos.token')
  ->prefix('dapodik/sinkron')
  ->group(function () {
    Route::get('/cek', [DapodikSinkronController::class, 'cek']);
    Route::post('/', [DapodikSinkronController::class, 'sinkron']);
    Route::post('/pasangkan', [DapodikSinkronController::class, 'pasangkan']);
  });

/*
|--------------------------------------------------------------------------
| KIRIM NILAI KE DAPODIK (eRapor Fase 2) — agen di komputer Dapodik
| mengambil paket nilai FINAL dari MySchool, mengirimnya ke
| WebService Dapodik (postMatevRapor + postNilai), lalu melaporkan
| hasilnya kembali. Token agen sama (bos.token).
|--------------------------------------------------------------------------
*/
Route::middleware('bos.token')
  ->prefix('dapodik/nilai')
  ->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\DapodikNilaiController::class, 'paket']);
    Route::post('/lapor', [\App\Http\Controllers\Api\DapodikNilaiController::class, 'lapor']);
  });

/*
|--------------------------------------------------------------------------
| LOGIN OPERATOR APLIKASI DESKTOP SINKRON MYSCHOOL — operator
| masuk memakai akun MySchool-nya, server tahu sekolahnya
| dari data PTK dan menerbitkan token sesi per perangkat.
| Token sesi itu dipakai sinkron Dapodik/ARKAS lewat
| middleware bos.token; sandi database ARKAS diambil
| terpisah hanya sesudah sesi sah dan tercatat.
|--------------------------------------------------------------------------
*/
Route::prefix('sinkron')->group(function () {
  Route::post('/login', [SinkronDesktopController::class, 'login']);
  Route::get('/saya', [SinkronDesktopController::class, 'saya']);
  Route::post('/arkas-sandi', [SinkronDesktopController::class, 'ambilSandiArkas']);
  Route::post('/logout', [SinkronDesktopController::class, 'logout']);
});

// Validasi kelulusan publik: NISN + tanggal lahir di badan
// permintaan (bukan alamat, agar tidak tercatat di log), dengan
// batas percobaan per alamat dan per NISN.
// QR lama pada SKL/SKHU tercetak menunjuk alamat GET ini:
// arahkan ke halaman cek kelulusan, tanpa membuka data apa pun.
Route::get('/validasi-skhu/{nisn}', fn () => redirect()->route('validasi-kelulusan.index'))
  ->where('nisn', '[0-9]{10}');
Route::get('/validasi-skl/{nisn}', fn () => redirect()->route('validasi-kelulusan.index'))
  ->where('nisn', '[0-9]{10}');

Route::middleware('throttle:validasi-kelulusan')->group(function () {
  Route::post('/validasi-skhu', [ValidasiKelulusan::class, 'validasiSkhu'])
    ->name('api.skhu');
  Route::post('/validasi-skl', [ValidasiKelulusan::class, 'validasiSkl'])
    ->name('api.skl');
});

/*
|--------------------------------------------------------------------------
| API APLIKASI MOBILE (Flutter) — token Sanctum per perangkat.
| Aturan presensi memakai App\Support\PresensiLayanan yang sama
| dengan halaman web; data siswa dibatasi sekolah pengguna.
|--------------------------------------------------------------------------
*/
Route::post('/login', [AuthApiController::class, 'login']);

Route::middleware(['auth:sanctum', 'token.mobile'])->group(function () {
  Route::get('/saya', [AuthApiController::class, 'saya']);
  Route::post('/logout', [AuthApiController::class, 'logout']);

  Route::get('/presensi/rombel-saya', [PresensiApiController::class, 'rombelSaya']);
  Route::get('/presensi/roster', [PresensiApiController::class, 'roster']);
  Route::post('/presensi', [PresensiApiController::class, 'simpan']);

  Route::get('/siswa', [SiswaApiController::class, 'daftar']);
  Route::get('/siswa/{id}', [SiswaApiController::class, 'detail'])->whereNumber('id');

  Route::get('/absen/status', [AbsenApiController::class, 'status']);
  Route::post('/absen/masuk', [AbsenApiController::class, 'masuk']);
  Route::post('/absen/pulang', [AbsenApiController::class, 'pulang']);

  Route::get('/info-hari-ini', [InfoApiController::class, 'hariIni']);

  Route::get('/jadwal/hari-ini', [JadwalApiController::class, 'hariIni']);
  Route::get('/pengingat', [JadwalApiController::class, 'pengingat']);
  Route::get('/jadwal/saya', [JadwalApiController::class, 'jadwalSaya']);
  Route::get('/jadwal/rombel', [JadwalApiController::class, 'daftarRombel']);
  Route::get('/jadwal/rombel/{id}', [JadwalApiController::class, 'jadwalRombel'])->whereNumber('id');
});
