<?php

namespace App\Http\Middleware;

use App\Models\BosSinkronToken;
use App\Models\SinkronAksesSekolah;
use App\Models\SinkronSesiPerangkat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Otentikasi agen sinkron (ARKAS dan Dapodik).
 *
 * Dua jalan yang sama-sama terikat satu sekolah:
 * 1. Sesi perangkat hasil login operator di aplikasi
 *    desktop Sinkron MySchool (cara baru). Sekolah dan
 *    akun operator ditentukan sesi itu.
 * 2. Token sinkron manual per sekolah (jalan lama, tetap
 *    hidup sampai cara baru terbukti). Yang dibandingkan
 *    adalah hash sha256 token terhadap bos_sinkron_token.
 *
 * Agen mengirim token lewat header
 * `Authorization: Bearer <token>` (atau `X-Bos-Token`).
 * Sekolah yang cocok ditempelkan ke request sebagai atribut
 * `bos_sekolah_id` dan semua upsert sinkron dibatasi ke
 * sekolah itu. Akses sinkron yang dicabut Admin menutup
 * kedua jalan.
 */
class BosSinkronTokenMiddleware
{
  public function handle(Request $request, Closure $next): Response
  {
    $token = $request->bearerToken() ?: $request->header('X-Bos-Token');

    if (!$token) {
      return response()->json(['message' => 'Token sinkron tidak dikirim.'], 401);
    }

    $sekolahId = null;

    // Cara baru: sesi perangkat login operator.
    if (Schema::hasTable('sinkron_sesi_perangkat')) {
      $sesi = SinkronSesiPerangkat::dariToken($token);
      if ($sesi) {
        if (!$sesi->masihBerlaku()) {
          return response()->json([
            'message' => 'Sesi sinkron sudah tidak berlaku. Masuk lagi memakai akun operator di aplikasi Sinkron MySchool.',
          ], 401);
        }
        $pengguna = $sesi->pengguna;
        if (!$pengguna || $pengguna->akun_nonaktif) {
          return response()->json([
            'message' => 'Akun operator sudah tidak aktif. Hubungi Admin.',
          ], 403);
        }
        $isian = ['terakhir_dipakai' => now()];
        if ($sesi->kedaluwarsa_pada === null
          || $sesi->kedaluwarsa_pada->lt(now()->addDays(30))) {
          $isian['kedaluwarsa_pada'] = now()->addDays(90);
        }
        $sesi->forceFill($isian)->saveQuietly();
        $sekolahId = (int) $sesi->sekolah_id;
        $request->attributes->set('sinkron_user_id', (int) $sesi->user_id);
        $request->attributes->set('sinkron_sesi_id', (int) $sesi->id);
      }
    }

    // Jalan lama: token manual per sekolah.
    if ($sekolahId === null) {
      $baris = BosSinkronToken::where('token_hash', hash('sha256', $token))->first();

      if (!$baris) {
        return response()->json(['message' => 'Token sinkron tidak dikenal.'], 401);
      }

      $baris->forceFill(['terakhir_dipakai' => now()])->saveQuietly();
      $sekolahId = (int) $baris->sekolah_id;
    }

    if (Schema::hasTable('sinkron_akses_sekolah')
      && !SinkronAksesSekolah::bolehSinkron($sekolahId)) {
      return response()->json([
        'message' => 'Akses sinkron sekolah ini sedang dicabut Admin. Hubungi Admin untuk mengaktifkannya lagi.',
      ], 403);
    }

    $request->attributes->set('bos_sekolah_id', $sekolahId);

    return $next($request);
  }
}
