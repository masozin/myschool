<?php

namespace App\Providers;

use App\Http\Composers\SekolahComposer;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Models\Semester;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;

class AppServiceProvider extends ServiceProvider
{
  /**
   * Register any application services.
   */
  public function register(): void
  {
    // Override LoginResponse Jetstream
    $this->app->singleton(LoginResponseContract::class, LoginResponse::class);

    // Override LogoutResponse
    $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
  }

  /**
   * Bootstrap any application services.
   */
  public function boot(): void
  {
    Vite::useStyleTagAttributes(function (?string $src, string $url, ?array $chunk, ?array $manifest) {
      if ($src !== null) {
        return [
          'class' => preg_match("/(resources\/assets\/vendor\/scss\/(rtl\/)?core)-?.*/i", $src) ? 'template-customizer-core-css' : (preg_match("/(resources\/assets\/vendor\/scss\/(rtl\/)?theme)-?.*/i", $src) ? 'template-customizer-theme-css' : '')
        ];
      }
      return [];
    });

    View::composer('auth.login', function ($view) {
      // Urutan kronologis sejati memakai kode_semester (sama
      // seperti halaman Data Semester) — urutan id bisa berantakan
      // bila semester lama dibuat belakangan.
      $view->with('semesters', \App\Models\Semester::orderBy('kode_semester', 'desc')->get());
    });

    // Kirim $nama_semester dan $isEditable ke semua view
    View::composer('*', function ($view) {
      if (Auth::check()) {
        $user       = Auth::user();
        $semesterId = session('semester_id');
        $semester   = Semester::find($semesterId);

        // Selaras dengan CheckSemesterLock (penjaga di server):
        // dapat diubah hanya bila semester sesi adalah semester
        // aktif ATAU kuncinya sedang dibuka Admin — Admin tidak
        // lagi bebas otomatis agar tampilan sama dengan kenyataan
        $isEditable = $semester
          && ($semester->is_active == 1 || $semester->kunci_dibuka == 1);

        $view->with([
          'namaSemester' => isset($semester)
            ? $semester->tahun_pelajaran . ' - ' . $semester->semester
            : '-',
          'isEditable'     => $isEditable,
        ]);
      }
    });

    View::composer('layouts.layoutMaster', SekolahComposer::class);

    Event::listen(Login::class, function ($event) {
      $event->user->update(['last_login_at' => now()]);
    });

    \Carbon\Carbon::setLocale('id');

    // Batas percobaan validasi kelulusan publik: 5 kali per
    // menit untuk pasangan alamat+NISN yang sama, dan 20 kali
    // per menit dari satu alamat untuk NISN mana pun. Menebak
    // NISN/tanggal lahir massal jadi tidak praktis.
    RateLimiter::for('validasi-kelulusan', function (Request $request) {
      return [
        Limit::perMinute(5)->by($request->ip() . '|' . (string) $request->input('nisn')),
        Limit::perMinute(20)->by($request->ip()),
      ];
    });
  }

  protected $policies = [
    \App\Models\Rombel::class => \App\Policies\RombelPolicy::class,
  ];
}
