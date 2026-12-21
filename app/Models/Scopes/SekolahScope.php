<?php

namespace App\Models\Scopes;

use App\Support\KonteksSekolah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class SekolahScope implements Scope
{
  public function apply(Builder $builder, Model $model)
  {
    // Tanpa login (jalur publik, agen token Dapodik, konsol)
    // scope tidak menyaring — perilaku lama dipertahankan.
    if (!Auth::check()) {
      return;
    }

    $user = Auth::user();

    // Admin tidak difilter ke satu sekolah. Model User memakai
    // Spatie, jadi pengecekan lewat hasRole('Admin').
    if ($user->hasRole('Admin')) {
      return;
    }

    $sekolahId = KonteksSekolah::sekolahIdPtk($user);

    if ($sekolahId) {
      // WAJIB dikualifikasi nama tabel modelnya: kolom tanpa
      // nama tabel membuat query yang men-JOIN tabel lain
      // pemilik kolom sekolah_id juga (mis.
      // tabel_rombel_anggota) gagal dengan "Column
      // 'sekolah_id' in where clause is ambiguous" (1052).
      $builder->where($model->getTable() . '.sekolah_id', $sekolahId);
    } else {
      // Fail-closed (celah lintas sekolah 2026-12-21): akun
      // non-Admin yang belum terhubung ke PTK/sekolah mana
      // pun tidak melihat baris sekolah mana pun — dulu
      // tanpa saringan sehingga ia melihat semuanya.
      $builder->whereRaw('1 = 0');
    }
  }
}
