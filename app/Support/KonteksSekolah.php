<?php

namespace App\Support;

use App\Models\RombelAnggota;
use App\Models\Sekolah;
use App\Models\SiswaRegistrasi;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Konteks sekolah pengguna — satu aturan untuk semua modul
 * (perbaikan celah lintas sekolah 2026-12-21):
 *
 * - Admin memilih sekolah lewat parameter request
 *   (sekolah_id/sekolah) yang disimpan di sesi
 *   'admin_sekolah_id'; tanpa pilihan memakai sekolah PTK-nya
 *   bila ada, atau sekolah satu-satunya bila hanya ada satu.
 *   Null hanya untuk Admin yang belum memilih di antara
 *   beberapa sekolah.
 * - Non-Admin SELALU sekolah PTK-nya. Parameter sekolah dari
 *   request tidak pernah mengalahkan sekolah PTK, dan akun
 *   non-Admin tanpa PTK tidak punya konteks (null di sini;
 *   pemanggil yang wajib konteks menolaknya — fail-closed).
 */
class KonteksSekolah
{
  /** Sekolah PTK pengguna, dibaca langsung dari tabel agar tidak berputar lewat relasi ber-scope. */
  public static function sekolahIdPtk(?User $user): ?int
  {
    if (!$user) {
      return null;
    }

    $sekolahId = DB::table('tabel_ptk')
      ->where('user_id', $user->id)
      ->whereNull('deleted_at')
      ->value('sekolah_id');

    return $sekolahId ? (int) $sekolahId : null;
  }

  /**
   * Id sekolah konteks pengguna saat ini.
   *
   * @param  array<int, string>  $parameter  Nama parameter request yang boleh dipakai Admin memilih sekolah.
   */
  public static function idAktif(array $parameter = ['sekolah_id', 'sekolah']): ?int
  {
    $user = Auth::user();
    if (!$user) {
      return null;
    }

    if (!$user->hasRole('Admin')) {
      return self::sekolahIdPtk($user);
    }

    foreach ($parameter as $nama) {
      if (request()->filled($nama)) {
        $pilihan = request()->integer($nama);
        if ($pilihan > 0 && Sekolah::whereKey($pilihan)->exists()) {
          session(['admin_sekolah_id' => $pilihan]);
        }
        break;
      }
    }

    $sekolahId = session('admin_sekolah_id');
    if ($sekolahId && !Sekolah::whereKey((int) $sekolahId)->exists()) {
      $sekolahId = null;
      session()->forget('admin_sekolah_id');
    }

    $sekolahId = $sekolahId ?: self::sekolahIdPtk($user);

    if (!$sekolahId && Sekolah::count() === 1) {
      $sekolahId = Sekolah::value('id');
    }

    return $sekolahId ? (int) $sekolahId : null;
  }

  /** Registrasi TERBARU siswa secara global (semua sekolah), atau null. */
  public static function registrasiTerbaruGlobal(int $siswaId): ?SiswaRegistrasi
  {
    return SiswaRegistrasi::withoutGlobalScopes()
      ->where('siswa_id', $siswaId)
      ->latest('id')
      ->first();
  }

  /**
   * Siswa milik sekolah ini: registrasi TERBARU-nya secara
   * global berada di sekolah ini. Sekolah asal tidak lagi
   * membuka siswa yang sudah pindah (registrasi terbarunya
   * di sekolah tujuan), walau riwayat lamanya masih ada.
   */
  public static function siswaMilikSekolah(int $siswaId, int $sekolahId): bool
  {
    $terbaru = self::registrasiTerbaruGlobal($siswaId);

    return $terbaru !== null && (int) $terbaru->sekolah_id === $sekolahId;
  }

  /** Siswa milik sekolah ini dan registrasinya masih aktif. */
  public static function siswaAktifDiSekolah(int $siswaId, int $sekolahId): bool
  {
    $terbaru = self::registrasiTerbaruGlobal($siswaId);

    return $terbaru !== null
      && (int) $terbaru->sekolah_id === $sekolahId
      && $terbaru->status === 'aktif';
  }

  /**
   * Siswa pernah terdaftar/beranggota di sekolah ini (untuk
   * data historis seperti migrasi rapor lama: alumni yang
   * kini di sekolah lain tetap sah dimigrasikan di sekolah
   * asalnya, siswa yang tidak pernah di sini tidak).
   */
  public static function siswaPernahDiSekolah(int $siswaId, int $sekolahId): bool
  {
    return SiswaRegistrasi::withoutGlobalScopes()
        ->where('siswa_id', $siswaId)
        ->where('sekolah_id', $sekolahId)
        ->exists()
      || RombelAnggota::where('siswa_id', $siswaId)
        ->where('sekolah_id', $sekolahId)
        ->exists();
  }
}
