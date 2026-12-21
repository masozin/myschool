<?php

use App\Exceptions\FiturNonaktifException;
use App\Http\Middleware\LocaleMiddleware;
use App\Http\Middleware\SemesterSessionMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
  ->withRouting(
    web: __DIR__ . '/../routes/web.php',
    api: __DIR__ . '/../routes/api.php',
    commands: __DIR__ . '/../routes/console.php',
    health: '/up',
  )
  ->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [
      LocaleMiddleware::class,
      SemesterSessionMiddleware::class,
      \App\Http\Middleware\CekDataPeriodik::class,
      \App\Http\Middleware\CheckSemesterLock::class,
      \App\Http\Middleware\OrangTuaTerbatas::class,
      \App\Http\Middleware\HandleInertiaRequests::class
    ]);
    $middleware->alias([
      'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
      'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
      'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
      'semester.session' => \App\Http\Middleware\SemesterSessionMiddleware::class,
      'semester.lock' => \App\Http\Middleware\CheckSemesterLock::class,
      'fitur' => \App\Http\Middleware\CheckFitur::class,
      'bos.token' => \App\Http\Middleware\BosSinkronTokenMiddleware::class,
      'token.mobile' => \App\Http\Middleware\TokenMobileMiddleware::class,
      'cek.periodik' => \App\Http\Middleware\CekDataPeriodik::class,
    ]);
  })
  ->withExceptions(function (Exceptions $exceptions) {
    $exceptions->render(function (FiturNonaktifException $e, $request) {
      if ($request->expectsJson()) {
        return response()->json([
          'message' => $e->getMessage(),
          'kode_fitur' => $e->kodeFitur,
        ], 403);
      }

      return response()->view('errors.fitur-nonaktif', [
        'kodeFitur' => $e->kodeFitur,
      ], 403);
    });

    // Sesi kedaluwarsa (419 Page Expired): jangan tampilkan
    // halaman polos bawaan Laravel. Tampilkan halaman khusus
    // errors/419 yang menjelaskan keadaan dan menyediakan
    // tombol Masuk Kembali / Ke Halaman Utama — keduanya
    // tautan biasa, jadi tidak membawa token basi. Permintaan
    // AJAX/JSON tetap menerima 419 berisi pesan.
    $exceptions->render(function (TokenMismatchException $e, $request) {
      if ($request->expectsJson()) {
        return response()->json([
          'message' => 'Sesi Anda telah berakhir karena lama tidak digunakan. Muat ulang halaman lalu coba lagi.',
        ], 419);
      }

      return response()->view('errors.419', [], 419);
    });
  })->create();
