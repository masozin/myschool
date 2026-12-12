<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Jawaban simpan eRapor (gelombang AJAX 2026-12-12, pola
 * jawabKirim): permintaan AJAX menerima JSON {ok, message},
 * formulir biasa tetap redirect + flash seperti sebelumnya.
 */
trait JawabAjax
{
  private function jawabAjax(Request $request, bool $ok, string $pesan)
  {
    if ($request->expectsJson()) {
      return response()->json(['ok' => $ok, 'message' => $pesan], $ok ? 200 : 422);
    }

    return back()->with($ok ? 'success' : 'error', $pesan);
  }
}
