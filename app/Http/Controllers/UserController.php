<?php

namespace App\Http\Controllers;

use App\Support\KompresGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

/**
 * Profil satu halaman bertab (keputusan pemilik 2026-12-11):
 * Akun, Data Diri (data PTK lengkap milik sendiri), dan
 * Kepangkatan (riwayat pangkat). Foto diganti dengan mengklik
 * gambarnya. Jabatan, peran tambahan, dan sekolah SENGAJA tidak
 * diterima di sini — ketiganya hanya diubah Admin/Operator lewat
 * Data PTK, karena di sanalah sinkronisasi peran dan penjaga
 * keunikan (Kepala Sekolah maksimal satu, dsb.) berlaku.
 */
class UserController extends Controller
{
  // Menampilkan halaman profil
  public function index()
  {
    $user = auth()->user()->load(['Ptk.sekolah.detailTerbaru', 'Ptk.riwayatPangkat']);
    return view('content.user.profil', compact('user'));
  }

  // Tab Akun: username, email (dan nama bila akun belum
  // ditautkan ke data PTK — bila sudah, nama mengikuti Data Diri).
  public function updateAkun(Request $request)
  {
    $user = auth()->user();

    $rules = [
      'user_name' => 'required|string|max:255|unique:users,user_name,' . $user->id,
      'email' => 'required|email|max:255|unique:users,email,' . $user->id,
    ];
    if (!$user->Ptk) {
      $rules['name'] = 'required|string|max:255';
    }

    $validated = $request->validate($rules);
    $user->update($validated);

    return back()->with(['success' => 'Data akun berhasil diperbarui.', 'tab' => 'akun']);
  }

  // Tab Data Diri: data PTK lengkap milik sendiri. Satu isian
  // nama menulis ke nama_ptk DAN nama akun, supaya keduanya
  // tidak lagi bisa berbeda isi.
  public function update(Request $request)
  {
    $user = auth()->user();
    $ptk = $user->Ptk;
    if (!$ptk) {
      return back()->with(['tab' => 'akun']);
    }

    $validated = $request->validate([
      'nama_ptk' => 'required|string|max:255',
      'gelar_depan' => 'nullable|string|max:50',
      'gelar_belakang' => 'nullable|string|max:100',
      'tempat_lahir' => 'nullable|string|max:100',
      'tanggal_lahir' => 'nullable|date',
      'kode' => 'nullable|string|max:20',
      // NIP 18 digit atau NUPTK 16 digit (label isian NIP/NUPTK).
      'nip' => 'nullable|digits_between:16,18|unique:tabel_ptk,nip,' . $ptk->id,
      'nik' => 'nullable|digits:16|unique:tabel_ptk,nik,' . $ptk->id,
      'alamat' => 'nullable|string|max:1000',
      'no_rekening' => 'nullable|string|max:30',
      'nama_bank' => 'nullable|string|max:100',
      'jenis_kelamin' => 'required|in:L,P',
      'jenis_kepegawaian' => [
        'nullable',
        function ($attribute, $value, $fail) use ($ptk) {
          // Pilihan baku form PTK; nilai lama di luar daftar
          // boleh dipertahankan apa adanya, tidak boleh diganti
          // ke teks bebas baru.
          if (!in_array($value, ['PNS', 'PPPK', 'Honorer'], true) && $value !== $ptk->jenis_kepegawaian) {
            $fail('Jenis kepegawaian harus PNS, PPPK, atau Honorer.');
          }
        },
      ],
    ]);

    $ptk->update($validated);
    $user->update(['name' => $validated['nama_ptk']]);

    return back()->with(['success' => 'Data diri berhasil diperbarui.', 'tab' => 'data-diri']);
  }

  // Ganti foto dengan mengklik gambar profil (AJAX, sesudah
  // modal potong foto). Foto tinggal di data PTK.
  public function updateFoto(Request $request)
  {
    $ptk = auth()->user()->Ptk;
    if (!$ptk) {
      return response()->json(['message' => 'Akun ini belum ditautkan dengan data PTK.'], 403);
    }

    $request->validate([
      'photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:10240',
    ]);

    // Simpan yang baru dulu; foto lama dihapus sesudah yang
    // baru lolos encode ulang server.
    $fotoLama = $ptk->photo;
    $ptk->update([
      'photo' => KompresGambar::simpan($request->file('photo'), 'ptk_photos', 1200, 82, 'jpg', 'photo'),
    ]);
    if ($fotoLama && $fotoLama !== $ptk->photo && Storage::disk('public')->exists($fotoLama)) {
      Storage::disk('public')->delete($fotoLama);
    }

    return response()->json([
      'success' => true,
      'message' => 'Foto berhasil diperbarui.',
      'url' => route('ptk.foto', $ptk->id) . '?v=' . time(),
    ]);
  }

  public function hapusFoto()
  {
    $ptk = auth()->user()->Ptk;
    if (!$ptk) {
      return response()->json(['message' => 'Akun ini belum ditautkan dengan data PTK.'], 403);
    }

    if ($ptk->photo && Storage::disk('public')->exists($ptk->photo)) {
      Storage::disk('public')->delete($ptk->photo);
    }
    $ptk->update(['photo' => null]);

    return response()->json([
      'success' => true,
      'message' => 'Foto berhasil dihapus.',
      'url' => asset('assets/img/avatars/1.png'),
    ]);
  }

  // Tab Kepangkatan: tambah entri riwayat pangkat milik sendiri
  // (validasi menyamai form PTK operator).
  public function simpanPangkat(Request $request)
  {
    $ptk = auth()->user()->Ptk;
    if (!$ptk) {
      return response()->json(['message' => 'Akun ini belum ditautkan dengan data PTK.'], 403);
    }

    $validated = $request->validate([
      'pangkat' => 'required|string|max:100',
      'golongan' => 'required|string|max:10',
      'tmt' => 'required|date',
      'nomor_sk' => 'nullable|string|max:100',
      'tanggal_sk' => 'nullable|date',
    ]);

    $ptk->riwayatPangkat()->create($validated);

    return response()->json([
      'success' => true,
      'message' => 'Riwayat kepangkatan berhasil ditambahkan.',
    ]);
  }

  public function hapusPangkat($id)
  {
    $ptk = auth()->user()->Ptk;
    if (!$ptk) {
      return response()->json(['message' => 'Akun ini belum ditautkan dengan data PTK.'], 403);
    }

    $ptk->riwayatPangkat()->findOrFail($id)->delete();

    return response()->json([
      'success' => true,
      'message' => 'Riwayat kepangkatan berhasil dihapus.',
    ]);
  }

  // Memperbarui password
  public function updatePassword(Request $request)
  {
    $request->validate([
      'current_password' => 'required|current_password',
      'password' => ['required', 'confirmed', Password::defaults()],
    ]);

    $request->user()->update([
      'password' => Hash::make($request->password),
    ]);

    return back()->with(['success' => 'Password berhasil diubah.', 'tab' => 'akun']);
  }
}
