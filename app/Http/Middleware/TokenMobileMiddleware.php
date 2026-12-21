<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga token aplikasi mobile (sesudah auth:sanctum):
 *
 * - PTK yang sudah tidak aktif ditolak 401 dan tokennya dicabut,
 *   sehingga aplikasi meminta masuk lagi (bukan galat aneh).
 * - Token yang masa berlakunya tinggal kurang dari 30 hari
 *   diperpanjang menjadi 90 hari dari sekarang, jadi guru yang
 *   aktif memakai aplikasi tidak tiba-tiba terlempar keluar.
 *   Token lama tanpa masa berlaku diberi 90 hari sejak pertama
 *   kali melewati middleware ini (migrasi juga memberi batas).
 */
class TokenMobileMiddleware
{
  public function handle(Request $request, Closure $next): Response
  {
    $user = $request->user();
    $token = $user?->currentAccessToken();

    if ($user && $token) {
      $ptk = $user->ptk;
      if ($ptk && ($ptk->status ?? 'aktif') !== 'aktif') {
        $token->delete();

        return response()->json([
          'message' => 'Akun ini sudah tidak aktif. Hubungi operator sekolah.',
        ], 401);
      }

      if (!$token->expires_at || $token->expires_at->lt(now()->addDays(30))) {
        $token->forceFill(['expires_at' => now()->addDays(90)])->saveQuietly();
      }
    }

    return $next($request);
  }
}
