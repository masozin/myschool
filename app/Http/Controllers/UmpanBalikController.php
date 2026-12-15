<?php

namespace App\Http\Controllers;

use App\Models\UmpanBalik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Umpan balik kritik/saran pengguna aplikasi.
 * simpan(): dipanggil AJAX dari modal yang muncul sesudah
 * login selama pengguna belum pernah mengisi; satu baris
 * per pengguna, kiriman ulang memperbarui baris yang sama.
 * index(): daftar umpan balik untuk Admin.
 */
class UmpanBalikController extends Controller
{
  public function simpan(Request $request): JsonResponse
  {
    $data = $request->validate([
      'penilaian' => ['required', 'integer', 'min:1', 'max:5'],
      'kritik_saran' => ['nullable', 'string', 'max:2000'],
    ], [
      'penilaian.required' => 'Pilih dulu penilaian bintangnya.',
      'penilaian.min' => 'Penilaian bintang tidak valid.',
      'penilaian.max' => 'Penilaian bintang tidak valid.',
      'kritik_saran.max' => 'Kritik/saran maksimal 2000 karakter.',
    ]);

    $user = $request->user();

    UmpanBalik::updateOrCreate(
      ['user_id' => $user->id],
      [
        'sekolah_id' => $user->ptk->sekolah_id ?? null,
        'penilaian' => $data['penilaian'],
        'kritik_saran' => filled($data['kritik_saran'] ?? null)
          ? trim($data['kritik_saran'])
          : null,
      ]
    );

    return response()->json([
      'message' => 'Terima kasih, umpan balik Anda sudah kami terima.',
    ]);
  }

  public function index(): View
  {
    $daftar = UmpanBalik::with(['user', 'sekolah.detailTerbaru'])
      ->latest()
      ->paginate(25);

    return view('content.umpan-balik.index', [
      'daftar' => $daftar,
      'total' => UmpanBalik::count(),
      'rataRata' => UmpanBalik::avg('penilaian'),
    ]);
  }
}
