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
      'keterangan' => 'Bingkai kosong mendatar A4 (297 x 210 mm): tengah kosong untuk teks, hiasan hanya di tepi, tanpa tulisan/logo agar tidak dobel dengan isi piagam. PNG/JPG, dikecilkan otomatis, tersimpan maks 5 MB.',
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
      // Gambar dikecilkan JavaScript sebelum dikirim; server
      // menerima sampai 10 MB sebagai pengaman (JavaScript
      // gagal/browser lama) lalu mengecilkan lagi. Yang
      // TERSIMPAN tetap maks 2 MB (background piagam 5 MB),
      // diperiksa di bawah sesudah pengecilan server.
      'file'  => 'required|file|mimes:png,jpg,jpeg|max:10240',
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

    $asetLama = SekolahLogo::where('sekolah_id', $sekolahId)
      ->where('tipe', $tipe)
      ->first();

    // Simpan file baru, SELALU di-encode ulang server — tidak
    // ada lagi cabang "sudah kecil, simpan apa adanya" yang
    // menyimpan berkas kiriman mentah ke folder publik.
    // Background piagam dikecilkan ke lebar cetak 1754 px
    // (150 dpi A4 mendatar) supaya PDF piagam tidak
    // membengkak. Aset lain selalu disimpan sebagai PNG
    // supaya latar transparan tidak hilang, dengan batas
    // tersimpan 2 MB. Berkas lama di bawah hanya dihapus
    // sesudah yang baru lolos semua pemeriksaan ini.
    $berkas = $request->file('file');
    if ($tipe === SekolahLogo::TIPE_BACKGROUND_PIAGAM) {
      $path = KompresGambar::simpan($berkas, "logo/{$sekolahId}/{$tipe}", 1754, 85, 'jpg', 'file');
      if (Storage::disk('public')->size($path) > 5 * 1024 * 1024) {
        Storage::disk('public')->delete($path);
        throw ValidationException::withMessages([
          'file' => 'Background piagam sesudah dikecilkan masih di atas 5 MB. Gunakan gambar yang lebih sederhana.',
        ]);
      }
    } else {
      $path = KompresGambar::simpanPng($berkas, "logo/{$sekolahId}/{$tipe}", 1754, 2 * 1024 * 1024);
      if ($path === null) {
        throw ValidationException::withMessages([
          'file' => extension_loaded('gd')
            ? 'Gambar tidak dapat diproses server, atau sesudah dikecilkan masih di atas 2 MB. Gunakan gambar PNG/JPG yang utuh dan lebih sederhana.'
            : 'Server tidak dapat memproses gambar (ekstensi GD tidak tersedia), jadi unggahan ditolak demi keamanan. Hubungi Admin.',
        ]);
      }
    }

    // Berkas baru sudah tersimpan dan lolos batas: berkas lama
    // baru dihapus sekarang, supaya penolakan di atas tidak
    // menghilangkan aset yang sedang dipakai.
    if ($asetLama && $asetLama->path_file !== $path) {
      Storage::disk('public')->delete($asetLama->path_file);
    }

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

    return Storage::disk('public')->response($aset->path_file, null, ['X-Content-Type-Options' => 'nosniff']);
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
