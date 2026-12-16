<?php

namespace App\Http\Controllers;

use App\Models\SekolahLogo;
use App\Models\Sekolah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Support\KompresGambar;

class SekolahLogoController extends Controller
{
  // Daftar tipe aset yang dikelola
  private array $tipeAset = [
    SekolahLogo::TIPE_TTD_KS        => [
      'label'      => 'Tanda Tangan Kepala Sekolah',
      'keterangan' => 'Format PNG/JPG, background transparan lebih baik',
      'icon'       => 'icon-base ri ri-quill-pen-line',
    ],
    SekolahLogo::TIPE_STEMPEL       => [
      'label'      => 'Stempel Sekolah',
      'keterangan' => 'Format PNG, background transparan',
      'icon'       => 'icon-base ri ri-shield-check-line',
    ],
    SekolahLogo::TIPE_LOGO_SEKOLAH  => [
      'label'      => 'Logo Sekolah',
      'keterangan' => 'Format PNG/JPG',
      'icon'       => 'icon-base ri ri-building-line',
    ],
    SekolahLogo::TIPE_LOGO_KABUPATEN => [
      'label'      => 'Logo Kabupaten/Kota',
      'keterangan' => 'Format PNG/JPG, dipakai di header dokumen',
      'icon'       => 'icon-base ri ri-government-line',
    ],
    SekolahLogo::TIPE_KOP_POTRAIT   => [
      'label'      => 'Kop Sekolah (Potrait)',
      'keterangan' => 'Format PNG/JPG, orientasi potrait untuk dokumen surat',
      'icon'       => 'icon-base ri ri-file-text-line',
    ],
    SekolahLogo::TIPE_KOP_LANDSCAPE => [
      'label'      => 'Kop Sekolah (Landscape)',
      'keterangan' => 'Format PNG/JPG, orientasi landscape untuk dokumen lebar',
      'icon'       => 'icon-base ri ri-layout-horizontal-line',
    ],
    SekolahLogo::TIPE_KOP_KARTU     => [
      'label'      => 'Kop Sekolah (Kartu)',
      'keterangan' => 'Format PNG/JPG, ukuran kecil untuk kartu identitas',
      'icon'       => 'icon-base ri ri-bank-card-line',
    ],
    SekolahLogo::TIPE_BACKGROUND_PIAGAM => [
      'label'      => 'Background Piagam Penghargaan',
      'keterangan' => 'Bingkai kosong mendatar A4 (297 x 210 mm): tengah kosong untuk teks, hiasan hanya di tepi, tanpa tulisan/logo agar tidak dobel dengan isi piagam. PNG/JPG maks 5 MB, dikecilkan otomatis.',
      'icon'       => 'icon-base ri ri-award-line',
    ],
  ];

  // ── Halaman utama aset sekolah ────────────────────────────────────────
  public function index()
  {
    $user      = Auth::user();
    $sekolahId = $user->ptk->sekolah_id;
    $sekolah   = Sekolah::with(['asets', 'detailTerbaru'])->findOrFail($sekolahId);

    // Map aset yang sudah ada ke array tipe
    $asets = [];
    foreach ($this->tipeAset as $tipe => $info) {
      $asetAda = $sekolah->asets->where('tipe', $tipe)->first();
      $asets[$tipe] = array_merge($info, [
        'tipe'      => $tipe,
        'aset'      => $asetAda,
        'url'       => $asetAda?->url,
      ]);
    }

    return view('content.logo.index', compact('sekolah', 'asets'));
  }

  // ── Upload / update aset ──────────────────────────────────────────────
  public function upload(Request $request)
  {
    $request->validate([
      'tipe'  => 'required|in:' . implode(',', array_keys($this->tipeAset)),
      // Background piagam A4 boleh sampai 5 MB (dikecilkan di
      // server); aset lain tetap maks 2 MB.
      'file'  => 'required|file|mimes:png,jpg,jpeg|max:'
        . ($request->tipe === SekolahLogo::TIPE_BACKGROUND_PIAGAM ? 5120 : 2048),
    ]);

    if ($request->tipe === SekolahLogo::TIPE_BACKGROUND_PIAGAM) {
      $ukuran = @getimagesize($request->file('file')->getRealPath());
      $rasio = $ukuran && $ukuran[1] > 0 ? $ukuran[0] / $ukuran[1] : 0;
      // A4 mendatar rasionya 297/210 = 1,41; beri kelonggaran
      // 1,30-1,55, di luar itu (tegak/persegi/terlalu lebar)
      // bingkainya akan gepeng atau terpotong saat dicetak.
      if ($rasio < 1.30 || $rasio > 1.55) {
        throw ValidationException::withMessages([
          'file' => 'Background piagam harus mendatar mendekati A4 (297 x 210 mm). Gambar tegak atau persegi tidak dapat dipakai.',
        ]);
      }
    }

    $user      = Auth::user();
    $sekolahId = $user->ptk->sekolah_id;
    $tipe      = $request->tipe;

    // Hapus file lama jika ada
    $asetLama = SekolahLogo::where('sekolah_id', $sekolahId)
      ->where('tipe', $tipe)
      ->first();

    if ($asetLama) {
      Storage::disk('public')->delete($asetLama->path_file);
    }

    // Simpan file baru. Background piagam dikecilkan ke
    // lebar cetak 1754 px (150 dpi A4 mendatar) supaya PDF
    // piagam tidak membengkak; aset lain apa adanya.
    $path = $tipe === SekolahLogo::TIPE_BACKGROUND_PIAGAM
      ? KompresGambar::simpan($request->file('file'), "logo/{$sekolahId}/{$tipe}", 1754, 85)
      : $request->file('file')->store("logo/{$sekolahId}/{$tipe}", 'public');

    // Upsert record
    $aset = SekolahLogo::updateOrCreate(
      ['sekolah_id' => $sekolahId, 'tipe' => $tipe],
      ['path_file'  => $path, 'keterangan' => $this->tipeAset[$tipe]['label']]
    );

    return response()->json([
      'message' => $this->tipeAset[$tipe]['label'] . ' berhasil diupload.',
      'url'     => $aset->url,
    ]);
  }

  // ── Tampilkan berkas aset (dialirkan dari disk public) ──────────
  // Pratinjau halaman kini memakai URL symlink /storage/... atas
  // pilihan pemilik (lebih ringan: web server yang menyerahkan
  // berkasnya). Method ini dipertahankan sebagai jalan cadangan
  // untuk pemasangan tanpa symlink: ia mengalirkan berkasnya
  // langsung dari disk, tanpa bergantung symlink public/storage.
  public function lihat(string $tipe)
  {
    abort_unless(array_key_exists($tipe, $this->tipeAset), 404);

    $sekolahId = Auth::user()->ptk?->sekolah_id;
    abort_unless($sekolahId, 404);

    $aset = SekolahLogo::where('sekolah_id', $sekolahId)
      ->where('tipe', $tipe)
      ->first();

    abort_if(!$aset || !Storage::disk('public')->exists($aset->path_file), 404);

    return Storage::disk('public')->response($aset->path_file);
  }

  // ── Hapus aset ────────────────────────────────────────────────────────
  public function hapus(Request $request)
  {
    $request->validate([
      'tipe' => 'required|in:' . implode(',', array_keys($this->tipeAset)),
    ]);

    $user      = Auth::user();
    $sekolahId = $user->ptk->sekolah_id;

    $aset = SekolahLogo::where('sekolah_id', $sekolahId)
      ->where('tipe', $request->tipe)
      ->firstOrFail();

    Storage::disk('public')->delete($aset->path_file);
    $aset->delete();

    return response()->json(['message' => 'Aset berhasil dihapus.']);
  }
}
