<?php

namespace App\Http\Controllers;

use App\Models\AbsenPengaturan;
use App\Models\Sekolah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan Absensi (Admin/Operator Sekolah): titik lokasi
 * sekolah, radius geofence, jam acuan, dan saklar aktif
 * Absen Guru di aplikasi mobile. Operator mengatur
 * sekolahnya sendiri; Admin mengatur sekolah konteks
 * (pemilih sekolah), dan bila belum ada sekolah konteks
 * halaman menampilkan pesan, bukan error.
 */
class AbsenPengaturanController extends Controller
{
  /** Sekolah konteks: Admin dari pemilih sekolah, selain itu sekolah PTK-nya. */
  private function sekolahKonteksId(): ?int
  {
    $user = Auth::user();

    if ($user->hasRole('Admin')) {
      if (request()->filled('sekolah_id')) {
        session(['admin_sekolah_id' => request()->integer('sekolah_id')]);
      }

      $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;

      if (!$sekolahId && Sekolah::count() === 1) {
        $sekolahId = Sekolah::value('id');
      }

      return $sekolahId ? (int) $sekolahId : null;
    }

    $sekolahId = $user->ptk?->sekolah_id;

    return $sekolahId ? (int) $sekolahId : null;
  }

  public function index()
  {
    $sekolahId = $this->sekolahKonteksId();

    return view('content.absen-pengaturan.index', [
      'sekolah' => $sekolahId ? Sekolah::with('detailTerbaru')->find($sekolahId) : null,
      'pengaturan' => $sekolahId
        ? (AbsenPengaturan::untukSekolah($sekolahId) ?? new AbsenPengaturan(['radius_meter' => 100]))
        : null,
    ]);
  }

  public function simpan(Request $request)
  {
    $sekolahId = $this->sekolahKonteksId();

    if (!$sekolahId) {
      return response()->json([
        'success' => false,
        'message' => 'Sekolah konteks belum dipilih. Pilih sekolah terlebih dahulu, atau masuk sebagai Operator Sekolah sekolah tersebut.',
      ], 422);
    }

    $data = $request->validate([
      'aktif' => ['nullable', 'boolean'],
      'lintang' => ['nullable', 'numeric', 'between:-90,90'],
      'bujur' => ['nullable', 'numeric', 'between:-180,180'],
      'radius_meter' => ['required', 'integer', 'min:10', 'max:5000'],
      'jam_masuk' => ['nullable', 'date_format:H:i'],
      'jam_pulang' => ['nullable', 'date_format:H:i'],
    ]);

    $aktif = (bool) ($data['aktif'] ?? false);

    if (($data['lintang'] ?? null) === null xor ($data['bujur'] ?? null) === null) {
      return response()->json([
        'success' => false,
        'message' => 'Lintang dan bujur harus diisi berpasangan.',
      ], 422);
    }

    if ($aktif && ($data['lintang'] ?? null) === null) {
      return response()->json([
        'success' => false,
        'message' => 'Absensi tidak dapat diaktifkan sebelum titik lokasi sekolah diisi. Gunakan tombol "Ambil dari lokasi saya" saat berada di sekolah.',
      ], 422);
    }

    AbsenPengaturan::updateOrCreate(
      ['sekolah_id' => $sekolahId],
      [
        'aktif' => $aktif,
        'lintang' => $data['lintang'] ?? null,
        'bujur' => $data['bujur'] ?? null,
        'radius_meter' => (int) $data['radius_meter'],
        'jam_masuk' => $data['jam_masuk'] ?? null,
        'jam_pulang' => $data['jam_pulang'] ?? null,
      ]
    );

    return response()->json([
      'success' => true,
      'message' => 'Pengaturan absensi tersimpan.',
    ]);
  }
}
