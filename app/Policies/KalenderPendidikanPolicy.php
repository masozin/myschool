<?php

namespace App\Policies;

use App\Models\KalenderPendidikan;
use App\Models\User;

/**
 * Wewenang Kalender Pendidikan (keputusan pemilik
 * 2026-12-13): agenda umum (sekolah_id kosong) dikelola
 * Admin dan berlaku semua sekolah; agenda khusus sekolah
 * dikelola Operator Sekolah sekolah itu sendiri. Admin
 * melihat dan mengelola semua agenda, termasuk membuat
 * agenda untuk sekolah tertentu. Peran lain hanya melihat
 * agenda umum + agenda sekolahnya.
 */
class KalenderPendidikanPolicy
{
  /** Semua user yang login boleh membuka daftar kalender. */
  public function viewAny(User $user): bool
  {
    return true;
  }

  /**
   * Satu agenda boleh dilihat Admin (semua), atau pengguna
   * yang sekolahnya sama dengan pemilik agenda, atau siapa
   * pun bila agenda itu umum.
   */
  public function view(User $user, KalenderPendidikan $kalenderPendidikan): bool
  {
    if ($user->hasRole('Admin') || $kalenderPendidikan->sekolah_id === null) {
      return true;
    }

    return (int) $kalenderPendidikan->sekolah_id === (int) $user->ptk?->sekolah_id;
  }

  /**
   * Menambah agenda: Admin (umum atau sekolah mana pun),
   * atau Operator Sekolah yang terhubung ke satu sekolah
   * (agenda yang dibuatnya terkunci ke sekolah itu —
   * ditegakkan di controller, bukan dari kiriman form).
   */
  public function create(User $user): bool
  {
    return $user->hasRole('Admin')
      || ($user->hasRole('Operator Sekolah') && $user->ptk?->sekolah_id);
  }

  /**
   * Impor Excel menghasilkan agenda umum, jadi tetap
   * khusus Admin (sama seperti sebelum agenda per sekolah).
   */
  public function import(User $user): bool
  {
    return $user->hasRole('Admin');
  }

  /**
   * Mengubah agenda: Admin semua agenda; Operator Sekolah
   * hanya agenda khusus sekolahnya sendiri — agenda umum
   * dan agenda sekolah lain hanya-lihat baginya.
   */
  public function update(User $user, KalenderPendidikan $kalenderPendidikan): bool
  {
    if ($user->hasRole('Admin')) {
      return true;
    }

    return $user->hasRole('Operator Sekolah')
      && $kalenderPendidikan->sekolah_id !== null
      && (int) $kalenderPendidikan->sekolah_id === (int) $user->ptk?->sekolah_id;
  }

  /** Menghapus agenda: aturan yang sama dengan mengubah. */
  public function delete(User $user, KalenderPendidikan $kalenderPendidikan): bool
  {
    return $this->update($user, $kalenderPendidikan);
  }
}
