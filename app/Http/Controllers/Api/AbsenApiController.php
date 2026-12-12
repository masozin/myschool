<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AbsenPtk;
use App\Support\AbsenLayanan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * API Absen Guru geofence untuk aplikasi mobile. Kontrak:
 * - GET  /api/absen/status  -> {aktif, sekolah|null, hari_ini|null,
 *   libur|null, pesan?} Sekolah tanpa fitur absen-guru:
 *   aktif=false + pesan penjelasan. Hari libur (Kalender
 *   Pendidikan / libur mingguan sekolah): libur terisi
 *   {jenis, nama, pesan} dan POST ditolak 422.
 * - POST /api/absen/masuk   -> {message, hari_ini} / 422 {message, jarak_meter}
 * - POST /api/absen/pulang  -> sama dengan masuk
 * Posisi dikirim aplikasi; jarak, jam, dan status selalu
 * ditentukan server. Sekolah mengikuti PTK pengguna login
 * (semua peran PTK boleh absen; Admin tanpa sekolah tidak).
 */
class AbsenApiController extends Controller
{
  public function status(Request $request)
  {
    $konteks = AbsenLayanan::konteks($request->user());

    if ($konteks['galat']) {
      // Layar utama aplikasi tetap dapat tampil: absensi
      // dinyatakan nonaktif, penolakan tegas ada di POST.
      return response()->json([
        'aktif' => false,
        'sekolah' => null,
        'hari_ini' => null,
        'libur' => null,
        'pesan' => $konteks['galat'],
      ]);
    }

    $pengaturan = $konteks['pengaturan'];
    // Hari libur disaring sama seperti presensi siswa;
    // 'aktif' tetap menyatakan pengaturan sekolah siap,
    // field 'libur' yang menyatakan hari ini tidak absen.
    // Aplikasi lama mengabaikan field ini dan menerima
    // penolakan terbaca saat POST.
    $libur = AbsenLayanan::liburPada($konteks['sekolah_id'], Carbon::today());

    return response()->json([
      'aktif' => $pengaturan?->siap() ?? false,
      'sekolah' => AbsenLayanan::ringkasanSekolah($pengaturan, $konteks['sekolah_id']),
      'hari_ini' => AbsenLayanan::ringkasanHari(AbsenLayanan::hariIni((int) $konteks['ptk']->id)),
      'libur' => $libur,
      'pesan' => $libur['pesan'] ?? null,
    ]);
  }

  public function masuk(Request $request)
  {
    return $this->catat($request, 'masuk');
  }

  public function pulang(Request $request)
  {
    return $this->catat($request, 'pulang');
  }

  private function gagal(string $message, ?int $jarakMeter = null)
  {
    return response()->json(['message' => $message, 'jarak_meter' => $jarakMeter], 422);
  }

  private function catat(Request $request, string $jenis)
  {
    $validator = Validator::make($request->all(), [
      'lintang' => ['required', 'numeric', 'between:-90,90'],
      'bujur' => ['required', 'numeric', 'between:-180,180'],
      'akurasi_meter' => ['nullable', 'numeric', 'min:0'],
      'lokasi_palsu' => ['nullable', 'boolean'],
    ]);

    if ($validator->fails()) {
      return $this->gagal('Data lokasi tidak lengkap atau tidak sah. Pastikan GPS menyala lalu coba lagi.');
    }

    $user = $request->user();
    $konteks = AbsenLayanan::konteks($user);

    if ($konteks['galat']) {
      return $this->gagal($konteks['galat']);
    }

    $pengaturan = $konteks['pengaturan'];

    if ($pesan = AbsenLayanan::penolakanPengaturan($pengaturan)) {
      return $this->gagal($pesan);
    }

    // Hari libur Kalender Pendidikan / libur mingguan
    // sekolah: absen ditolak sebelum apa pun dicatat,
    // termasuk tanda lokasi palsu.
    if ($libur = AbsenLayanan::liburPada($konteks['sekolah_id'], Carbon::today())) {
      return $this->gagal($libur['pesan']);
    }

    $ptk = $konteks['ptk'];
    $sekarang = Carbon::now();
    $absen = AbsenLayanan::hariIni((int) $ptk->id);

    // Lokasi palsu ditolak, tetapi tandanya dicatat agar
    // terlihat di Rekap Absensi Guru (baris dibuat bila
    // belum ada, jam tetap kosong).
    if ($request->boolean('lokasi_palsu')) {
      $absen = $absen ?? new AbsenPtk([
        'sekolah_id' => $konteks['sekolah_id'],
        'ptk_id' => $ptk->id,
        'user_id' => $user->id,
        'tanggal' => $sekarang->format('Y-m-d'),
      ]);
      $absen->{'lokasi_palsu_' . $jenis} = true;
      $absen->save();

      return $this->gagal('Lokasi palsu terdeteksi. Matikan aplikasi lokasi palsu (fake GPS), lalu absen dengan lokasi asli Anda.');
    }

    if ($jenis === 'masuk' && $absen?->jam_masuk) {
      return $this->gagal('Anda sudah absen masuk hari ini pukul '
        . AbsenLayanan::jamSingkat($absen->jam_masuk) . '.');
    }

    if ($jenis === 'pulang' && !$absen?->jam_masuk) {
      return $this->gagal('Anda belum absen masuk hari ini, sehingga belum dapat absen pulang.');
    }

    if ($jenis === 'pulang' && $absen->jam_pulang) {
      return $this->gagal('Anda sudah absen pulang hari ini pukul '
        . AbsenLayanan::jamSingkat($absen->jam_pulang) . '.');
    }

    $jarak = AbsenLayanan::jarakMeter(
      (float) $request->input('lintang'),
      (float) $request->input('bujur'),
      (float) $pengaturan->lintang,
      (float) $pengaturan->bujur
    );

    if ($jarak > (int) $pengaturan->radius_meter) {
      return $this->gagal(
        'Anda berada ' . number_format($jarak, 0, ',', '.') . ' meter dari sekolah, di luar radius absensi '
          . number_format((int) $pengaturan->radius_meter, 0, ',', '.')
          . ' meter. Mendekatlah ke area sekolah lalu coba lagi.',
        $jarak
      );
    }

    $absen = $absen ?? new AbsenPtk([
      'sekolah_id' => $konteks['sekolah_id'],
      'ptk_id' => $ptk->id,
      'tanggal' => $sekarang->format('Y-m-d'),
    ]);
    $absen->user_id = $user->id;
    $absen->{'jam_' . $jenis} = $sekarang->format('H:i:s');
    $absen->{'lintang_' . $jenis} = (float) $request->input('lintang');
    $absen->{'bujur_' . $jenis} = (float) $request->input('bujur');
    $absen->{'akurasi_' . $jenis . '_meter'} = $request->filled('akurasi_meter')
      ? (float) $request->input('akurasi_meter')
      : null;
    $absen->{'jarak_' . $jenis . '_meter'} = $jarak;

    if ($jenis === 'masuk') {
      $absen->status = $pengaturan->jam_masuk
        ? ($sekarang->format('H:i') <= substr($pengaturan->jam_masuk, 0, 5)
          ? AbsenPtk::STATUS_TEPAT
          : AbsenPtk::STATUS_TERLAMBAT)
        : null;
    }

    $absen->save();

    return response()->json([
      'message' => $jenis === 'masuk'
        ? 'Absen masuk tercatat pukul ' . $sekarang->format('H:i') . '.'
        : 'Absen pulang tercatat pukul ' . $sekarang->format('H:i') . '.',
      'hari_ini' => AbsenLayanan::ringkasanHari($absen->refresh()),
    ]);
  }
}
