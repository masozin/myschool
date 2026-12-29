<?php

namespace App\Http\Controllers;

use App\Models\Sekolah;
use App\Models\SinkronAksesSekolah;
use App\Models\SinkronAmbilSandiLog;
use App\Models\SinkronArkasLokasi;
use App\Models\SinkronArkasSandi;
use App\Models\SinkronSesiPerangkat;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Halaman Admin untuk aplikasi desktop Sinkron MySchool.
 *
 * Admin mengisi sandi database ARKAS sekali di sini;
 * sesudah disimpan sandi itu tidak ditampilkan lagi di
 * halaman mana pun termasuk ke Admin, hanya bisa diganti.
 * Admin juga menentukan calon lokasi berkas database ARKAS
 * supaya operator tidak perlu mencarinya sendiri.
 * Admin juga mencabut akses sinkron per sekolah, mencabut
 * sesi perangkat operator, dan melihat catatan pengambilan
 * sandi. Khusus Admin, dijaga rute role:Admin.
 */
class SinkronDesktopAdminController extends Controller
{
  public function index()
  {
    $sandiBaris = SinkronArkasSandi::berlaku();
    $lokasiBaris = SinkronArkasLokasi::berlaku();
    $lokasiDaftar = SinkronArkasLokasi::daftar();

    $sekolah = Sekolah::with('detailTerbaru')
      ->orderBy('id')
      ->get();
    $akses = SinkronAksesSekolah::query()
      ->get()
      ->keyBy('sekolah_id');

    $sesi = SinkronSesiPerangkat::with(['sekolah.detailTerbaru', 'pengguna'])
      ->orderByDesc('terakhir_dipakai')
      ->orderByDesc('id')
      ->limit(50)
      ->get();

    $catatan = SinkronAmbilSandiLog::with(['sekolah.detailTerbaru', 'pengguna'])
      ->orderByDesc('id')
      ->limit(50)
      ->get();

    return view('content.sinkron-desktop.index', [
      'sandiTerisi' => $sandiBaris !== null,
      'sandiDiubahPada' => $sandiBaris?->updated_at,
      'sandiDiubahOleh' => $sandiBaris?->pengubah?->name,
      'lokasiTeks' => implode("\n", $lokasiDaftar),
      'lokasiJumlah' => count($lokasiDaftar),
      'lokasiDiubahPada' => $lokasiBaris?->updated_at,
      'lokasiDiubahOleh' => $lokasiBaris?->pengubah?->name,
      'sekolah' => $sekolah,
      'akses' => $akses,
      'sesi' => $sesi,
      'catatan' => $catatan,
    ]);
  }

  /** Isi atau ganti sandi database ARKAS. Tidak pernah ditampilkan lagi. */
  public function simpanSandi(Request $request)
  {
    $data = $request->validate([
      'sandi' => ['required', 'string', 'min:4', 'max:255', 'confirmed'],
    ], [
      'sandi.required' => 'Sandi database ARKAS belum diisi.',
      'sandi.confirmed' => 'Pengulangan sandi tidak sama. Periksa lagi, sandi tidak ditampilkan sesudah disimpan.',
    ]);

    $baris = SinkronArkasSandi::berlaku() ?? new SinkronArkasSandi();
    $baris->forceFill([
      'sandi' => $data['sandi'],
      'diubah_oleh' => $request->user()->id,
    ])->save();

    return back()->with(
      'success',
      'Sandi database ARKAS tersimpan terenkripsi. Sandi tidak ditampilkan lagi; '
        . 'aplikasi sinkron mengambilnya sendiri sesudah operator login.'
    );
  }

  /**
   * Simpan calon lokasi berkas database ARKAS, satu calon
   * per baris. Lokasi bukan rahasia dan tampil lagi di
   * halaman ini. Kosongkan untuk menghapus semua calon;
   * aplikasi lalu kembali ke pilihan berkas manual.
   */
  public function simpanLokasi(Request $request)
  {
    $data = $request->validate([
      'lokasi' => ['nullable', 'string', 'max:10000'],
    ]);

    $daftar = SinkronArkasLokasi::bersihkan(
      preg_split('/\R/', (string) ($data['lokasi'] ?? '')) ?: []
    );

    if (count($daftar) > 20) {
      throw ValidationException::withMessages([
        'lokasi' => 'Calon lokasi terlalu banyak. Isi paling banyak 20 lokasi, satu per baris.',
      ]);
    }

    foreach ($daftar as $lokasi) {
      if (mb_strlen($lokasi) > 500 || str_contains($lokasi, "\0")) {
        throw ValidationException::withMessages([
          'lokasi' => 'Ada calon lokasi yang terlalu panjang. Periksa lagi daftar lokasinya.',
        ]);
      }
    }

    $baris = SinkronArkasLokasi::berlaku() ?? new SinkronArkasLokasi();
    $baris->forceFill([
      'lokasi' => $daftar,
      'diubah_oleh' => $request->user()->id,
    ])->save();

    return back()->with(
      'success',
      $daftar === []
        ? 'Calon lokasi database ARKAS dikosongkan. Aplikasi kembali memakai pilihan berkas manual.'
        : 'Calon lokasi database ARKAS tersimpan (' . count($daftar)
          . ' lokasi). Aplikasi mencari berkasnya sendiri sesudah operator login.'
    );
  }

  /** Cabut atau aktifkan lagi akses sinkron satu sekolah. */
  public function aksesSekolah(Request $request, Sekolah $sekolah)
  {
    $data = $request->validate([
      'aktif' => ['required', 'boolean'],
    ]);

    SinkronAksesSekolah::updateOrCreate(
      ['sekolah_id' => $sekolah->id],
      [
        'aktif' => (bool) $data['aktif'],
        'diubah_oleh' => $request->user()->id,
      ]
    );

    $nama = $sekolah->detailTerbaru?->nama_sekolah ?? 'Sekolah #' . $sekolah->id;

    return back()->with(
      'success',
      $data['aktif']
        ? 'Akses sinkron ' . $nama . ' diaktifkan lagi.'
        : 'Akses sinkron ' . $nama . ' dicabut. Login operator, pengambilan sandi, '
          . 'sesi berjalan, dan token manual sekolah itu berhenti bekerja.'
    );
  }

  /** Cabut satu sesi perangkat operator. */
  public function cabutSesi(SinkronSesiPerangkat $sesi)
  {
    if ($sesi->dicabut_pada === null) {
      $sesi->forceFill(['dicabut_pada' => now()])->save();
    }

    return back()->with(
      'success',
      'Sesi perangkat ' . ($sesi->nama_perangkat ?: 'tanpa nama')
        . ' milik ' . ($sesi->pengguna?->name ?? 'operator')
        . ' dicabut. Perangkat itu harus login lagi.'
    );
  }
}
