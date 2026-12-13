<?php

namespace App\Support;

use App\Models\AbsenPengaturan;
use App\Models\AbsenPtk;
use App\Models\KalenderPendidikan;
use App\Models\Sekolah;
use App\Models\User;
use Carbon\Carbon;

/**
 * Aturan bersama Absen Guru geofence: konteks sekolah
 * pengguna, jarak haversine dari titik sekolah, dan bentuk
 * ringkasan yang dikirim ke aplikasi mobile. Jarak dan jam
 * selalu dihitung server — kiriman aplikasi hanya posisi.
 */
class AbsenLayanan
{
  /** Jarak dua titik koordinat dalam meter (haversine). */
  public static function jarakMeter(float $lintang1, float $bujur1, float $lintang2, float $bujur2): int
  {
    $jariBumi = 6371000;
    $dLintang = deg2rad($lintang2 - $lintang1);
    $dBujur = deg2rad($bujur2 - $bujur1);
    $a = sin($dLintang / 2) ** 2
      + cos(deg2rad($lintang1)) * cos(deg2rad($lintang2)) * sin($dBujur / 2) ** 2;

    return (int) round($jariBumi * 2 * asin(min(1, sqrt($a))));
  }

  /**
   * Konteks absensi pengguna login: PTK + sekolahnya +
   * pengaturan sekolah itu. 'galat' terisi bila pengguna
   * tidak dapat absen sama sekali (Admin tanpa sekolah,
   * akun belum terhubung PTK/sekolah).
   *
   * @return array{ptk: mixed, sekolah_id: ?int, pengaturan: ?AbsenPengaturan, galat: ?string}
   */
  public static function konteks(User $user): array
  {
    $ptk = $user->ptk;
    $sekolahId = $ptk?->sekolah_id ? (int) $ptk->sekolah_id : null;

    if (!$sekolahId) {
      $galat = $user->hasRole('Admin')
        ? 'Akun Admin tidak terhubung ke sekolah mana pun, sehingga tidak dapat absen. Absensi hanya untuk PTK sekolah.'
        : 'Akun Anda belum terhubung ke data PTK sekolah, sehingga tidak dapat absen. Hubungi Operator Sekolah.';

      return ['ptk' => $ptk, 'sekolah_id' => null, 'pengaturan' => null, 'galat' => $galat];
    }

    // Sistem fitur per sekolah (keputusan pemilik 2026-12-12):
    // sekolah tanpa fitur absen-guru tidak dapat absen sama
    // sekali, sebelum saklar aktif Pengaturan Absensi dibaca.
    // Admin selalu semua fitur, sama seperti FiturHelper.
    if (!$user->hasRole('Admin')
      && !(Sekolah::find($sekolahId)?->hasFitur('absen-guru') ?? false)) {
      return [
        'ptk' => $ptk,
        'sekolah_id' => $sekolahId,
        'pengaturan' => null,
        'galat' => 'Fitur Absen Guru belum diaktifkan untuk sekolah Anda. Hubungi Admin untuk mengaktifkannya.',
      ];
    }

    return [
      'ptk' => $ptk,
      'sekolah_id' => $sekolahId,
      'pengaturan' => AbsenPengaturan::untukSekolah($sekolahId),
      'galat' => null,
    ];
  }

  /**
   * Pesan penolakan bila pengaturan belum siap dipakai,
   * null bila siap. Membedakan belum diatur vs nonaktif
   * agar guru tahu harus meminta apa ke Operator Sekolah.
   */
  public static function penolakanPengaturan(?AbsenPengaturan $pengaturan): ?string
  {
    if (!$pengaturan || !$pengaturan->titikDiatur()) {
      return 'Titik lokasi absensi sekolah Anda belum diatur. Hubungi Operator Sekolah untuk mengaturnya di menu Pengaturan Absensi.';
    }

    if (!$pengaturan->aktif) {
      return 'Absensi guru belum diaktifkan untuk sekolah Anda. Hubungi Operator Sekolah.';
    }

    return null;
  }


  /**
   * Hari libur pada tanggal ini untuk sekolah tersebut,
   * disaring sama seperti presensi siswa: libur Kalender
   * Pendidikan yang berlaku untuk sekolah itu (agenda umum
   * + agenda khusus sekolahnya — pola
   * PresensiLayanan::liburPada) dan hari libur mingguan
   * sekolah dari profil/detail sekolah (libur_mingguan,
   * bawaan Minggu bila belum diatur). Null bila hari kerja.
   *
   * @return ?array{jenis: string, nama: string, pesan: string}
   */
  public static function liburPada(?int $sekolahId, Carbon $tanggal): ?array
  {
    $kaldik = KalenderPendidikan::untukSekolah($sekolahId)
      ->where('is_libur', true)
      ->whereDate('tanggal_mulai', '<=', $tanggal)
      ->whereDate('tanggal_selesai', '>=', $tanggal)
      ->first();

    if ($kaldik) {
      return [
        'jenis' => 'kaldik',
        'nama' => $kaldik->kegiatan,
        'pesan' => 'Hari ini hari libur (' . $kaldik->kegiatan . '). Absen guru tidak dapat dilakukan.',
      ];
    }

    $namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$tanggal->dayOfWeek];
    $liburNama = $sekolahId
      ? Sekolah::with('detailTerbaru')->find($sekolahId)?->detailTerbaru?->libur_mingguan
      : null;
    $liburNama = is_array($liburNama) && $liburNama ? $liburNama : ['Minggu'];

    if (in_array($namaHari, $liburNama, true)) {
      return [
        'jenis' => 'mingguan',
        'nama' => 'Libur mingguan (' . $namaHari . ')',
        'pesan' => 'Hari ini hari libur mingguan sekolah (' . $namaHari . ') — absen guru tidak dapat dilakukan.',
      ];
    }

    return null;
  }

  /**
   * Peta tanggal libur dalam rentang untuk rekap:
   * 'Y-m-d' => nama liburnya. Kaldik menang atas libur
   * mingguan pada tanggal yang sama.
   *
   * @return array<string, string>
   */
  public static function petaLibur(?int $sekolahId, Carbon $awal, Carbon $akhir): array
  {
    $peta = [];

    $liburNama = $sekolahId
      ? Sekolah::with('detailTerbaru')->find($sekolahId)?->detailTerbaru?->libur_mingguan
      : null;
    $liburNama = is_array($liburNama) && $liburNama ? $liburNama : ['Minggu'];
    $namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    for ($t = $awal->copy()->startOfDay(); $t->lte($akhir); $t->addDay()) {
      if (in_array($namaHari[$t->dayOfWeek], $liburNama, true)) {
        $peta[$t->format('Y-m-d')] = 'Libur mingguan (' . $namaHari[$t->dayOfWeek] . ')';
      }
    }

    $kaldik = KalenderPendidikan::untukSekolah($sekolahId)
      ->where('is_libur', true)
      ->whereDate('tanggal_mulai', '<=', $akhir)
      ->whereDate('tanggal_selesai', '>=', $awal)
      ->get();

    foreach ($kaldik as $k) {
      $mulai = Carbon::parse($k->tanggal_mulai)->startOfDay()->max($awal->copy()->startOfDay());
      $selesai = Carbon::parse($k->tanggal_selesai)->startOfDay()->min($akhir->copy()->startOfDay());
      for ($t = $mulai; $t->lte($selesai); $t->addDay()) {
        $peta[$t->format('Y-m-d')] = $k->kegiatan;
      }
    }

    return $peta;
  }

  /** Baris absensi PTK pada tanggal server hari ini. */
  public static function hariIni(int $ptkId): ?AbsenPtk
  {
    return AbsenPtk::where('ptk_id', $ptkId)
      ->whereDate('tanggal', Carbon::today())
      ->first();
  }

  /** Bentuk 'sekolah' pada kontrak API mobile. */
  public static function ringkasanSekolah(?AbsenPengaturan $pengaturan, ?int $sekolahId): ?array
  {
    if (!$pengaturan || !$pengaturan->titikDiatur()) {
      return null;
    }

    $sekolah = Sekolah::with('detailTerbaru')->find($sekolahId);

    return [
      'nama' => $sekolah?->detailTerbaru?->nama_sekolah ?? ('NPSN ' . ($sekolah?->npsn ?? '-')),
      'lintang' => (float) $pengaturan->lintang,
      'bujur' => (float) $pengaturan->bujur,
      'radius_meter' => (int) $pengaturan->radius_meter,
      'jam_masuk' => self::jamSingkat($pengaturan->jam_masuk),
      'jam_pulang' => self::jamSingkat($pengaturan->jam_pulang),
    ];
  }

  /** Bentuk 'hari_ini' pada kontrak API mobile. */
  public static function ringkasanHari(?AbsenPtk $absen): ?array
  {
    if (!$absen) {
      return null;
    }

    return [
      'tanggal' => $absen->tanggal->format('Y-m-d'),
      'jam_masuk' => self::jamSingkat($absen->jam_masuk),
      'jam_pulang' => self::jamSingkat($absen->jam_pulang),
      'status' => $absen->status,
      'jarak_masuk_meter' => $absen->jarak_masuk_meter,
      'jarak_pulang_meter' => $absen->jarak_pulang_meter,
    ];
  }

  /** 'HH:mm:ss' / 'HH:mm' tersimpan -> 'HH:mm', kosong -> null. */
  public static function jamSingkat(?string $jam): ?string
  {
    return $jam ? substr($jam, 0, 5) : null;
  }
}
