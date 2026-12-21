<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Kunci akun orang tua murni (keputusan pemilik
 * 2026-12-21): akun yang hanya berperan 'Orang Tua'
 * tanpa peran staf hanya boleh membuka pantauan
 * anaknya (/pantau-anak), mengganti kata sandinya di
 * sana, dan keluar. Semua modul lain ditolak di sini,
 * sebelum rute tujuannya sempat berjalan — termasuk
 * dashboard, profil, foto siswa/PTK, dan umpan balik
 * yang rutenya hanya mensyaratkan login. Guru yang
 * juga orang tua tidak disentuh: peran bersifat
 * gabungan, akses gurunya tetap utuh.
 *
 * Akun yang dinonaktifkan operator/Admin dikeluarkan
 * dari sesi dan tidak bisa masuk lagi (login web dan
 * mobile menolaknya juga). Kata sandi awal dari
 * operator wajib diganti pada login pertama: selama
 * belum diganti, hanya halaman ganti kata sandi yang
 * boleh dibuka.
 */
class OrangTuaTerbatas
{
  public function handle(Request $request, Closure $next)
  {
    $user = $request->user();

    if (!$user || !$user->orangTuaMurni()) {
      return $next($request);
    }

    $path = $request->path();

    if ($user->akun_nonaktif) {
      Auth::logout();
      $request->session()->invalidate();
      $request->session()->regenerateToken();

      if ($request->expectsJson()) {
        return response()->json([
          'message' => 'Akun ini sudah dinonaktifkan. Hubungi operator sekolah anak Anda.',
        ], 403);
      }

      return redirect()->route('login')
        ->with('error', 'Akun ini sudah dinonaktifkan. Hubungi operator sekolah anak Anda.');
    }

    // Keluar dan penjaga sesi selalu boleh.
    if ($path === 'logout' || $path === 'sesi-ping') {
      return $next($request);
    }

    if ($user->wajib_ganti_sandi) {
      if ($path === 'pantau-anak/ganti-sandi') {
        return $next($request);
      }

      if ($request->expectsJson()) {
        return response()->json([
          'message' => 'Ganti dulu kata sandi awal dari operator sekolah.',
        ], 403);
      }

      return redirect()->route('pantau-anak.ganti-sandi');
    }

    if ($path === 'pantau-anak' || str_starts_with($path, 'pantau-anak/')) {
      return $next($request);
    }

    if ($request->expectsJson() || !$request->isMethod('GET')) {
      return response()->json([
        'message' => 'Akun orang tua hanya dapat membuka pantauan anaknya.',
      ], 403);
    }

    return redirect()->route('pantau-anak.index');
  }
}
