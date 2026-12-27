<?php

namespace App\Http\Controllers;

use App\Models\CapaianPembelajaran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Halaman Capaian Pembelajaran (CP) SD bawaan pusat.
 * Guru memilih mata pelajaran dan fase, lalu membaca elemen
 * beserta teks CP persis keputusan pusat: mata pelajaran
 * agama menurut Keputusan Kepala BKPDM Nomor 020 Tahun
 * 2026, mata pelajaran lain menurut Keputusan Kepala
 * BSKAP Nomor 046/H/KR/2025. Hanya lihat: CP ditetapkan
 * pusat, tidak diubah sekolah. Orang tua tidak membuka
 * halaman ini.
 */
class CapaianPembelajaranController extends Controller
{
  public function index(Request $request)
  {
    $daftarMapel = CapaianPembelajaran::daftarMapel();
    $kodeMapel = (string) $request->query('mapel', 'BIN');
    if (!isset($daftarMapel[$kodeMapel])) {
      $kodeMapel = 'BIN';
    }
    $faseTersedia = CapaianPembelajaran::faseTersedia($kodeMapel);
    $fase = strtoupper((string) $request->query('fase', $faseTersedia[0]));
    if (!in_array($fase, ['A', 'B', 'C'], true)) {
      $fase = $faseTersedia[0];
    }

    $baris = collect();
    $masterNama = null;
    if (Schema::hasTable('capaian_pembelajaran')) {
      $baris = CapaianPembelajaran::with('mapelMaster')
        ->where('kode_mapel', $kodeMapel)
        ->where('fase', $fase)
        ->orderBy('urutan')
        ->get();
      $masterNama = $baris->first()?->mapelMaster?->nama;
    }

    return view('content.capaian-pembelajaran.index', [
      'daftarMapel' => $daftarMapel,
      'kodeMapel' => $kodeMapel,
      'namaMapel' => $daftarMapel[$kodeMapel],
      'masterNama' => $masterNama,
      'fase' => $fase,
      'faseTersedia' => $faseTersedia,
      'kelasFase' => ['A' => 'Kelas I dan II', 'B' => 'Kelas III dan IV', 'C' => 'Kelas V dan VI'],
      'baris' => $baris,
      'sumber' => in_array($kodeMapel, ['PAI', 'PAK', 'PAKAT', 'PAH', 'PAB', 'PAKH'], true)
        ? 'Keputusan Kepala BKPDM Nomor 020 Tahun 2026 tentang Perubahan atas '
          . 'Keputusan Kepala BSKAP Nomor 046/H/KR/2025 tentang Capaian Pembelajaran '
          . 'pada Pendidikan Anak Usia Dini, Jenjang Pendidikan Dasar, dan Jenjang '
          . 'Pendidikan Menengah'
        : 'Keputusan Kepala BSKAP Nomor 046/H/KR/2025 tentang Capaian Pembelajaran '
          . 'pada Pendidikan Anak Usia Dini, Jenjang Pendidikan Dasar, dan Jenjang '
          . 'Pendidikan Menengah',
    ]);
  }
}
