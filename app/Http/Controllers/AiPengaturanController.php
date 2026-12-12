<?php

namespace App\Http\Controllers;

use App\Models\AiPengaturan;
use App\Models\Sekolah;
use App\Support\GeminiAi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan AI per sekolah (keputusan pemilik 2026-12-12):
 * Admin/Operator sekolah memasang kunci API Gemini milik
 * sekolahnya sendiri; guru hanya memakai tombolnya di modal
 * deskripsi dan tidak pernah melihat kuncinya.
 */
class AiPengaturanController extends Controller
{
  private function sekolahId(): ?int
  {
    $user = Auth::user();
    $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;
    if (!$sekolahId && Sekolah::count() === 1) {
      $sekolahId = Sekolah::value('id');
    }

    return $sekolahId ? (int) $sekolahId : null;
  }

  public function index()
  {
    $sekolahId = $this->sekolahId();
    abort_if(!$sekolahId, 422, 'Sekolah konteks belum dipilih.');

    return view('content.ai-pengaturan.index', [
      'sekolah' => Sekolah::find($sekolahId),
      'pengaturan' => AiPengaturan::ambil($sekolahId),
    ]);
  }

  public function simpan(Request $request)
  {
    $sekolahId = $this->sekolahId();
    abort_if(!$sekolahId, 422, 'Sekolah konteks belum dipilih.');
    $data = $request->validate([
      'aktif' => ['nullable', 'boolean'],
      'kunci_api' => ['nullable', 'string', 'max:200'],
      'model' => ['required', 'string', 'max:60'],
    ]);

    $pengaturan = AiPengaturan::ambil($sekolahId);
    $pengaturan->aktif = (bool) ($data['aktif'] ?? false);
    $pengaturan->model = trim($data['model']);
    // Kunci kosong pada formulir = kunci lama dipertahankan
    // (kunci tersimpan tidak pernah ditampilkan lagi).
    if (!empty($data['kunci_api'])) {
      $pengaturan->kunci_api = trim($data['kunci_api']);
    }
    $pengaturan->save();

    return redirect()->route('ai-pengaturan.index')
      ->with('success', 'Pengaturan AI tersimpan.');
  }

  public function hapusKunci()
  {
    $sekolahId = $this->sekolahId();
    abort_if(!$sekolahId, 422, 'Sekolah konteks belum dipilih.');
    $pengaturan = AiPengaturan::ambil($sekolahId);
    $pengaturan->kunci_api = null;
    $pengaturan->aktif = false;
    $pengaturan->save();

    return redirect()->route('ai-pengaturan.index')
      ->with('success', 'Kunci API dihapus dan AI dinonaktifkan.');
  }

  public function uji(Request $request)
  {
    $sekolahId = $this->sekolahId();
    abort_if(!$sekolahId, 422, 'Sekolah konteks belum dipilih.');
    $pengaturan = AiPengaturan::ambil($sekolahId);
    $kunci = trim((string) $request->input('kunci_api', '')) ?: $pengaturan->kunci_api;
    $model = trim((string) $request->input('model', '')) ?: $pengaturan->model;
    if (!$kunci) {
      return back()->with('error', 'Kunci API belum diisi.');
    }
    // Uji sekalian menyimpan kunci + model + saklar: kolom
    // kunci tidak pernah diisi ulang sesudah halaman dimuat
    // ulang, jadi tanpa ini kunci yang baru diuji hilang
    // sebelum sempat disimpan (kejadian 2026-12-12).
    $pengaturan->kunci_api = $kunci;
    $pengaturan->model = $model;
    $pengaturan->aktif = (bool) $request->input('aktif', false);
    $pengaturan->save();

    try {
      GeminiAi::uji($kunci, $model);
    } catch (\Throwable $e) {
      return back()->with('error', 'Uji koneksi gagal: ' . $e->getMessage());
    }

    return back()->with('success', 'Uji koneksi berhasil — kunci API dan model diterima Google.');
  }
}
