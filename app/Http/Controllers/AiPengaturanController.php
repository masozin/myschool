<?php

namespace App\Http\Controllers;

use App\Models\AiPengaturan;
use App\Models\Sekolah;
use App\Support\GeminiAi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan AI (keputusan pemilik 2026-12-12): Admin adalah
 * super admin tanpa sekolah — kunci API Admin untuk
 * kepentingan Admin sendiri. Sekolah membuat kunci API-nya
 * sendiri lewat Operator Sekolah; guru hanya memakai
 * tombolnya di modal deskripsi dan tidak pernah melihat
 * kuncinya.
 */
class AiPengaturanController extends Controller
{
  private function modeAdmin(): bool
  {
    return Auth::user()->hasRole('Admin');
  }

  private function sekolahId(): ?int
  {
    $sekolahId = Auth::user()->ptk?->sekolah_id;

    return $sekolahId ? (int) $sekolahId : null;
  }

  private function pengaturan(): AiPengaturan
  {
    if ($this->modeAdmin()) {
      return AiPengaturan::ambilAdmin();
    }
    $sekolahId = $this->sekolahId();
    abort_if(!$sekolahId, 422, 'Sekolah konteks belum dipilih.');

    return AiPengaturan::ambil($sekolahId);
  }

  public function index()
  {
    return view('content.ai-pengaturan.index', [
      'modeAdmin' => $this->modeAdmin(),
      'sekolah' => $this->modeAdmin() ? null : Sekolah::find($this->sekolahId()),
      'pengaturan' => $this->pengaturan(),
    ]);
  }

  public function simpan(Request $request)
  {
    $data = $request->validate([
      'aktif' => ['nullable', 'boolean'],
      'kunci_api' => ['nullable', 'string', 'max:200'],
      'model' => ['required', 'string', 'max:60'],
    ]);

    $pengaturan = $this->pengaturan();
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
    $pengaturan = $this->pengaturan();
    $pengaturan->kunci_api = null;
    $pengaturan->aktif = false;
    $pengaturan->save();

    return redirect()->route('ai-pengaturan.index')
      ->with('success', 'Kunci API dihapus dan AI dinonaktifkan.');
  }

  public function uji(Request $request)
  {
    $pengaturan = $this->pengaturan();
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
