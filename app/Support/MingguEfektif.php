<?php

namespace App\Support;

use App\Models\KalenderPendidikan;
use App\Models\PerangkatMingguTidakEfektif;
use App\Models\Sekolah;
use App\Models\Semester;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian minggu efektif satu semester untuk Perangkat
 * Pembelajaran: dihitung dari Kalender Pendidikan sekolah
 * dan hari libur mingguan sekolah, bukan diketik guru.
 *
 * Aturan hitungnya:
 * - Rentang semester dari data Semester bila tanggalnya
 *   diisi; selain itu konvensi Ganjil 1 Juli-31 Desember,
 *   Genap 1 Januari-30 Juni.
 * - Minggu berjalan Senin-Minggu. Hari sekolah adalah
 *   hari dalam rentang yang bukan libur mingguan sekolah
 *   (bawaan Minggu).
 * - Hari tidak efektif adalah hari sekolah yang terkena
 *   kaldik berstatus libur, atau kaldik jenis Penilaian /
 *   Pembagian Rapor (ujian dan bagi rapor bukan hari
 *   pembelajaran). Kegiatan kaldik lain tetap tampil
 *   sebagai keterangan tetapi tidak mengurangi; guru
 *   dapat menandai minggunya tidak efektif secara manual
 *   beserta alasan bila memang tidak ada pembelajaran.
 * - Minggu efektif adalah minggu yang masih mempunyai
 *   hari efektif dan tidak ditandai manual.
 *
 * Jam tersedia mata pelajaran dihitung per hari efektif
 * dari jadwal mingguan pengampu, jadi minggu yang
 * sebagian libur memberi jam sebagian, bukan nol atau
 * penuh secara membabi buta.
 */
class MingguEfektif
{
  /** Jenis kaldik yang mengurangi hari pembelajaran walau tidak berstatus libur. */
  private const JENIS_MENGURANGI = ['Penilaian', 'Pembagian Rapor'];

  private const NAMA_BULAN = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
  ];

  private const NAMA_HARI = [
    1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
    5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
  ];

  /**
   * Rentang tanggal semester dari tahun pelajaran dan
   * semester ke-1 (Ganjil) atau ke-2 (Genap).
   *
   * @return array{mulai: Carbon, selesai: Carbon}
   */
  public static function rentang(string $tahunPelajaran, int $semesterKe): array
  {
    $semester = Semester::where('tahun_pelajaran', $tahunPelajaran)
      ->whereRaw('LOWER(semester) = ?', [$semesterKe === 2 ? 'genap' : 'ganjil'])
      ->first();
    if ($semester && $semester->tanggal_mulai && $semester->tanggal_selesai) {
      return [
        'mulai' => Carbon::parse($semester->tanggal_mulai)->startOfDay(),
        'selesai' => Carbon::parse($semester->tanggal_selesai)->startOfDay(),
      ];
    }

    $tahunAwal = (int) substr($tahunPelajaran, 0, 4);
    if ($semesterKe === 2) {
      return [
        'mulai' => Carbon::create($tahunAwal + 1, 1, 1)->startOfDay(),
        'selesai' => Carbon::create($tahunAwal + 1, 6, 30)->startOfDay(),
      ];
    }

    return [
      'mulai' => Carbon::create($tahunAwal, 7, 1)->startOfDay(),
      'selesai' => Carbon::create($tahunAwal, 12, 31)->startOfDay(),
    ];
  }

  /**
   * Hitung rincian minggu efektif.
   *
   * @param  array<int, int>  $jpPerHari  Jam pelajaran per hari ISO
   *                                      (1 Senin .. 7 Minggu) dari jadwal
   *                                      mingguan mata pelajaran ini;
   *                                      kosong bila jadwal belum ada.
   * @return array{
   *   mulai: Carbon, selesai: Carbon,
   *   minggu: array<int, array<string, mixed>>,
   *   per_bulan: array<int, array<string, mixed>>,
   *   total_minggu: int, total_minggu_efektif: int,
   *   total_hari_efektif: int, total_jam_tersedia: int,
   *   jp_per_minggu: int
   * }
   */
  public static function hitung(
    int $sekolahId,
    string $tahunPelajaran,
    int $semesterKe,
    array $jpPerHari = []
  ): array {
    $rentang = self::rentang($tahunPelajaran, $semesterKe);
    $mulai = $rentang['mulai'];
    $selesai = $rentang['selesai'];

    $liburMingguan = Sekolah::with('detailTerbaru')->find($sekolahId)
      ?->detailTerbaru?->libur_mingguan;
    $liburMingguan = is_array($liburMingguan) && $liburMingguan
      ? $liburMingguan
      : ['Minggu'];

    // Peta tanggal tidak efektif dari kaldik yang berlaku
    // untuk sekolah ini, dan peta keterangan kegiatan lain.
    $tidakEfektif = [];
    $keterangan = [];
    $kaldik = KalenderPendidikan::untukSekolah($sekolahId)
      ->whereDate('tanggal_mulai', '<=', $selesai)
      ->whereDate('tanggal_selesai', '>=', $mulai)
      ->get();
    foreach ($kaldik as $k) {
      $dari = Carbon::parse($k->tanggal_mulai)->startOfDay()->max($mulai->copy());
      $sampai = Carbon::parse($k->tanggal_selesai ?: $k->tanggal_mulai)
        ->startOfDay()->min($selesai->copy());
      $mengurangi = (bool) $k->is_libur
        || in_array($k->jenis, self::JENIS_MENGURANGI, true);
      for ($t = $dari->copy(); $t->lte($sampai); $t->addDay()) {
        $kunci = $t->format('Y-m-d');
        $nama = trim((string) ($k->kegiatan ?: $k->jenis));
        if ($mengurangi) {
          $tidakEfektif[$kunci] = $nama;
        } elseif (!isset($keterangan[$kunci])) {
          $keterangan[$kunci] = $nama;
        }
      }
    }

    // Tanda manual minggu tidak efektif.
    $manual = [];
    if (Schema::hasTable('perangkat_minggu_tidak_efektif')) {
      foreach (PerangkatMingguTidakEfektif::where('sekolah_id', $sekolahId)
        ->where('tahun_pelajaran', $tahunPelajaran)
        ->where('semester_ke', $semesterKe)
        ->get() as $tanda) {
        $manual[Carbon::parse($tanda->tanggal_mulai)->format('Y-m-d')] = $tanda->alasan;
      }
    }

    $minggu = [];
    $senin = $mulai->copy()->startOfWeek(Carbon::MONDAY);
    $nomor = 0;
    while ($senin->lte($selesai)) {
      $nomor++;
      $mingguSelesai = $senin->copy()->addDays(6);
      $hariSekolah = 0;
      $hariEfektif = 0;
      $jamTersedia = 0;
      $pengurang = [];
      $kegiatan = [];
      for ($i = 0; $i < 7; $i++) {
        $hari = $senin->copy()->addDays($i);
        if ($hari->lt($mulai) || $hari->gt($selesai)) {
          continue;
        }
        $namaHari = self::NAMA_HARI[$hari->dayOfWeekIso];
        if (in_array($namaHari, $liburMingguan, true)) {
          continue;
        }
        $hariSekolah++;
        $kunci = $hari->format('Y-m-d');
        if (isset($tidakEfektif[$kunci])) {
          $pengurang[$tidakEfektif[$kunci]] = true;
          continue;
        }
        $hariEfektif++;
        $jamTersedia += (int) ($jpPerHari[$hari->dayOfWeekIso] ?? 0);
        if (isset($keterangan[$kunci])) {
          $kegiatan[$keterangan[$kunci]] = true;
        }
      }

      $kunciSenin = $senin->format('Y-m-d');
      $alasanManual = $manual[$kunciSenin] ?? null;
      $efektif = $hariEfektif > 0 && $alasanManual === null;

      $minggu[] = [
        'nomor' => $nomor,
        'mulai' => $senin->copy(),
        'selesai' => $mingguSelesai,
        'bulan' => (int) $senin->month,
        'bulan_label' => self::NAMA_BULAN[(int) $senin->month] . ' ' . $senin->year,
        'hari_sekolah' => $hariSekolah,
        'hari_efektif' => $hariEfektif,
        'jam_tersedia' => $efektif ? $jamTersedia : 0,
        'efektif' => $efektif,
        'manual' => $alasanManual !== null,
        'alasan_manual' => $alasanManual,
        'pengurang' => array_keys($pengurang),
        'kegiatan' => array_keys($kegiatan),
      ];

      $senin->addWeek();
    }

    $perBulan = [];
    foreach ($minggu as $m) {
      $kunci = $m['mulai']->format('Y-m');
      $perBulan[$kunci] ??= [
        'label' => $m['bulan_label'],
        'minggu' => 0,
        'minggu_efektif' => 0,
        'hari_efektif' => 0,
        'jam_tersedia' => 0,
      ];
      $perBulan[$kunci]['minggu']++;
      if ($m['efektif']) {
        $perBulan[$kunci]['minggu_efektif']++;
        $perBulan[$kunci]['hari_efektif'] += $m['hari_efektif'];
        $perBulan[$kunci]['jam_tersedia'] += $m['jam_tersedia'];
      }
    }

    $efektifSemua = array_filter($minggu, fn ($m) => $m['efektif']);

    return [
      'mulai' => $mulai,
      'selesai' => $selesai,
      'minggu' => $minggu,
      'per_bulan' => array_values($perBulan),
      'total_minggu' => count($minggu),
      'total_minggu_efektif' => count($efektifSemua),
      'total_hari_efektif' => array_sum(array_column($efektifSemua, 'hari_efektif')),
      'total_jam_tersedia' => array_sum(array_column($efektifSemua, 'jam_tersedia')),
      'jp_per_minggu' => array_sum($jpPerHari),
    ];
  }
}
