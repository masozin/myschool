<?php

namespace App\Http\Controllers;

use App\Helpers\FiturHelper;
use App\Models\Fitur;
use App\Models\UmpanBalik;
use App\Models\UmpanBalikFitur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Umpan balik kritik/saran pengguna aplikasi.
 * simpan(): dipanggil AJAX dari modal yang muncul sesudah
 * login selama pengguna belum pernah mengisi; satu baris
 * per pengguna, kiriman ulang memperbarui baris yang sama.
 * Selain bintang keseluruhan dan kritik/saran, pengguna
 * menilai fitur yang aktif di sekolahnya (umpan_balik_fitur)
 * dan boleh menulis fitur yang diinginkan ada di aplikasi
 * (fitur_diinginkan, boleh kosong); minimal bintang
 * keseluruhan atau satu penilaian fitur.
 * index(): daftar umpan balik + ringkasan per fitur, Admin.
 */
class UmpanBalikController extends Controller
{
  public function simpan(Request $request): JsonResponse
  {
    $data = $request->validate([
      'penilaian' => ['nullable', 'integer', 'min:1', 'max:5'],
      'kritik_saran' => ['nullable', 'string', 'max:2000'],
      'fitur_diinginkan' => ['nullable', 'string', 'max:2000'],
      'fitur' => ['nullable', 'array'],
      'fitur.*' => ['integer', 'min:1', 'max:5'],
    ], [
      'penilaian.min' => 'Penilaian bintang tidak valid.',
      'penilaian.max' => 'Penilaian bintang tidak valid.',
      'kritik_saran.max' => 'Kritik/saran maksimal 2000 karakter.',
      'fitur_diinginkan.max' => 'Fitur yang diinginkan maksimal 2000 karakter.',
      'fitur.*.min' => 'Penilaian fitur tidak valid.',
      'fitur.*.max' => 'Penilaian fitur tidak valid.',
    ]);

    // Hanya fitur yang aktif untuk sekolah pengguna (Admin:
    // semua fitur) yang diterima; kode lain diabaikan.
    $kodeDiizinkan = FiturHelper::semua();
    $penilaianFitur = collect($data['fitur'] ?? [])
      ->only($kodeDiizinkan)
      ->map(fn ($nilai) => (int) $nilai);

    if (empty($data['penilaian']) && $penilaianFitur->isEmpty()) {
      throw ValidationException::withMessages([
        'penilaian' => 'Pilih penilaian bintang keseluruhan atau nilai minimal satu fitur.',
      ]);
    }

    $user = $request->user();

    DB::transaction(function () use ($user, $data, $penilaianFitur) {
      $nilai = [
        'sekolah_id' => $user->ptk->sekolah_id ?? null,
        'penilaian' => $data['penilaian'] ?? null,
        'kritik_saran' => filled($data['kritik_saran'] ?? null)
          ? trim($data['kritik_saran'])
          : null,
      ];
      // Kolom fitur_diinginkan menyusul lewat migrasi;
      // sebelum migrasinya jalan, kiriman tetap diterima.
      if (Schema::hasColumn('umpan_balik', 'fitur_diinginkan')) {
        $nilai['fitur_diinginkan'] = filled($data['fitur_diinginkan'] ?? null)
          ? trim($data['fitur_diinginkan'])
          : null;
      }

      $umpanBalik = UmpanBalik::updateOrCreate(
        ['user_id' => $user->id],
        $nilai
      );

      if (Schema::hasTable('umpan_balik_fitur')) {
        $umpanBalik->fitur()->delete();
        foreach ($penilaianFitur as $kode => $nilai) {
          $umpanBalik->fitur()->create([
            'kode_fitur' => $kode,
            'penilaian' => $nilai,
          ]);
        }
      }
    });

    return response()->json([
      'message' => 'Terima kasih, umpan balik Anda sudah kami terima.',
    ]);
  }

  public function index(): View
  {
    $daftar = UmpanBalik::with(['user', 'sekolah.detailTerbaru'])
      ->latest()
      ->paginate(25);

    // Ringkasan per fitur: jumlah penilai dan rata-rata,
    // urut dari yang paling membantu. Nama tampilan dari
    // tabel_fitur; fitur yang sudah dihapus tampil kodenya.
    $ringkasanFitur = collect();
    if (Schema::hasTable('umpan_balik_fitur')) {
      $namaFitur = Schema::hasTable('tabel_fitur')
        ? Fitur::pluck('nama', 'kode')
        : collect();

      $ringkasanFitur = UmpanBalikFitur::query()
        ->select('kode_fitur')
        ->selectRaw('COUNT(*) as jumlah_penilai, AVG(penilaian) as rata_rata')
        ->groupBy('kode_fitur')
        ->orderByDesc('rata_rata')
        ->orderByDesc('jumlah_penilai')
        ->get()
        ->map(fn ($baris) => (object) [
          'kode' => $baris->kode_fitur,
          'nama' => $namaFitur[$baris->kode_fitur] ?? $baris->kode_fitur,
          'jumlah_penilai' => (int) $baris->jumlah_penilai,
          'rata_rata' => (float) $baris->rata_rata,
        ]);
    }

    return view('content.umpan-balik.index', [
      'daftar' => $daftar,
      'total' => UmpanBalik::count(),
      'rataRata' => UmpanBalik::avg('penilaian'),
      'ringkasanFitur' => $ringkasanFitur,
    ]);
  }
}
