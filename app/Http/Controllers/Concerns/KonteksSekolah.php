<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Sekolah;
use App\Support\KonteksSekolah as Konteks;
use Illuminate\Support\Facades\Auth;

/**
 * Penjaga konteks sekolah untuk controller (aturan di
 * App\Support\KonteksSekolah): Admin memilih sekolah,
 * non-Admin selalu sekolah PTK-nya, akun non-Admin tanpa
 * PTK ditolak (fail-closed), baris/siswa sekolah lain
 * menjawab 404. Admin sadar lintas sekolah tetap boleh
 * membuka baris mana pun; modul yang mengikat Admin ke
 * konteks pilihannya memakai wajibKonteksSekolahAktifId()
 * dan membandingkan sendiri.
 */
trait KonteksSekolah
{
  /**
   * Id sekolah konteks. Null hanya untuk Admin yang belum
   * memilih sekolah di antara beberapa sekolah; non-Admin
   * tanpa PTK menerima 403.
   *
   * @param  array<int, string>  $parameter
   */
  private function konteksSekolahAktifId(array $parameter = ['sekolah_id', 'sekolah']): ?int
  {
    $sekolahId = Konteks::idAktif($parameter);

    if ($sekolahId === null && !Auth::user()?->hasRole('Admin')) {
      abort(403, 'Akun Anda belum terhubung ke sekolah mana pun.');
    }

    return $sekolahId;
  }

  /** Id sekolah konteks yang wajib ada (Admin belum memilih = 403). */
  private function wajibKonteksSekolahAktifId(array $parameter = ['sekolah_id', 'sekolah']): int
  {
    $sekolahId = $this->konteksSekolahAktifId($parameter);
    abort_if($sekolahId === null, 403, 'Sebagai Admin, pilih sekolah terlebih dahulu.');

    return $sekolahId;
  }

  /** Model sekolah konteks (dengan detailTerbaru), atau null untuk Admin belum memilih. */
  private function sekolahKonteksAktif(): ?Sekolah
  {
    $sekolahId = $this->konteksSekolahAktifId();

    return $sekolahId ? Sekolah::with('detailTerbaru')->find($sekolahId) : null;
  }

  /**
   * Daftar sekolah untuk pemilih di tampilan: Admin melihat
   * semua, non-Admin hanya sekolahnya sendiri sehingga
   * pemilihnya tidak tampil.
   *
   * @return array<int, array{id: int, nama: string}>
   */
  private function daftarSekolahKonteks(): array
  {
    $query = Sekolah::with('detailTerbaru')->orderBy('id');
    if (!Auth::user()?->hasRole('Admin')) {
      $query->whereKey($this->konteksSekolahAktifId() ?? 0);
    }

    return $query->get()->map(fn ($s) => [
      'id' => $s->id,
      'nama' => $s->detailTerbaru?->nama_sekolah ?? ('Sekolah #' . $s->id),
    ])->all();
  }

  /**
   * Baris (berkolom sekolah_id) harus milik sekolah konteks;
   * di luar itu 404. Admin bebas lintas sekolah.
   */
  private function pastikanBarisKonteksSekolah($sekolahIdBaris): void
  {
    if (Auth::user()?->hasRole('Admin')) {
      return;
    }

    abort_unless(
      (int) $sekolahIdBaris === (int) $this->konteksSekolahAktifId(),
      404
    );
  }

  /**
   * Siswa harus milik sekolah konteks (registrasi terbaru
   * globalnya di sekolah ini); di luar itu 404. Admin bebas.
   */
  private function pastikanSiswaKonteksSekolah(int $siswaId): void
  {
    if (Auth::user()?->hasRole('Admin')) {
      return;
    }

    abort_unless(
      Konteks::siswaMilikSekolah($siswaId, (int) $this->konteksSekolahAktifId()),
      404
    );
  }
}
