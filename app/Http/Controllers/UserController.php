<?php

namespace App\Http\Controllers;

use App\Support\KompresGambar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
  // Menampilkan halaman profil
  public function index()
  {
    $user = auth()->user()->load('Ptk.sekolah.detailTerbaru');
    return view('content.user.profil', compact('user'));
  }

  // Memperbarui data profil: SATU halaman untuk akun + data PTK
  // milik sendiri (penggabungan profil & form PTK, keputusan
  // pemilik 2026-12-11). Jabatan, peran tambahan, dan sekolah
  // SENGAJA tidak diterima di sini — ketiganya hanya diubah
  // Admin/Operator lewat Data PTK, karena di sanalah sinkronisasi
  // peran dan penjaga keunikan (Kepala Sekolah maksimal satu,
  // dsb.) berlaku. Sebelumnya jabatan bisa ditulis bebas dari
  // profil tanpa sinkronisasi peran.
  public function update(Request $request)
  {
    $user = auth()->user();
    $ptk = $user->Ptk;

    $rules = [
      'user_name' => 'required|string|max:255|unique:users,user_name,' . $user->id,
      'email' => 'required|email|max:255|unique:users,email,' . $user->id,
    ];

    if ($ptk) {
      // Satu isian nama menulis ke nama_ptk DAN nama akun,
      // supaya keduanya tidak lagi bisa berbeda isi.
      $rules += [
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
        'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:10240', // Maksimal 10MB, dikompresi otomatis saat disimpan
        'hapus_photo' => 'nullable|boolean',
      ];
    } else {
      $rules['name'] = 'required|string|max:255';
    }

    $validated = $request->validate($rules);

    $user->update([
      'name' => $ptk ? $validated['nama_ptk'] : $validated['name'],
      'user_name' => $validated['user_name'],
      'email' => $validated['email'],
    ]);

    if ($ptk) {
      $ptkData = collect($validated)->only([
        'nama_ptk', 'gelar_depan', 'gelar_belakang', 'tempat_lahir',
        'tanggal_lahir', 'kode', 'nip', 'nik', 'alamat',
        'no_rekening', 'nama_bank', 'jenis_kelamin', 'jenis_kepegawaian',
      ])->all();

      if ($request->hasFile('photo')) {
        if ($ptk->photo && Storage::disk('public')->exists($ptk->photo)) {
          Storage::disk('public')->delete($ptk->photo);
        }
        $ptkData['photo'] = KompresGambar::simpan($request->file('photo'), 'ptk_photos', 1200);
      } elseif ($request->boolean('hapus_photo') && $ptk->photo) {
        if (Storage::disk('public')->exists($ptk->photo)) {
          Storage::disk('public')->delete($ptk->photo);
        }
        $ptkData['photo'] = null;
      }

      $ptk->update($ptkData);
    }

    return back()->with('success', 'Profil berhasil diperbarui.');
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

    return back()->with('success', 'Password berhasil diubah.');
  }
}
