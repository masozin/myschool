<?php

namespace App\Support;

use App\Models\MapelMapping;
use App\Models\Rombel;

/**
 * Urutan mata pelajaran pada permukaan rapor (cetak rapor dan
 * leger) mengikuti urutan di Mapping Mapel, keputusan pemilik
 * 2026-12-15. Rumusnya sama dengan SKL/SKHU/Jadwal: urutan
 * kelompok tampil mapping lebih dulu, lalu kolom urutan
 * mapping itu sendiri. Mapel yang tidak ada di mapping yang
 * berlaku (mis. nilai lama induk payung, mapel baru yang belum
 * dipetakan) tetap tampil sesudah yang terpetakan, urut
 * kelompok master lalu nama seperti sebelumnya.
 */
class UrutanMapelRapor
{
  /**
   * Peta mapel_master_id => [urutan kelompok tampil, urutan
   * mapping] untuk mapping yang berlaku bagi rombel ini
   * (sekolah, jenjang, tingkat, semester, kurikulum rombel).
   * Bila satu master punya lebih dari satu mapping yang
   * berlaku (pokok + tambahan sekolah, atau berlaku-semua-
   * kurikulum + khusus kurikulum), yang paling spesifik yang
   * dipakai urutannya.
   */
  public static function peta(Rombel $rombel): array
  {
    $jenjang = (string) ($rombel->sekolah?->jenjang ?? '');
    if ($jenjang === '' || !$rombel->sekolah_id || !$rombel->semester_id) {
      return [];
    }

    $peta = [];
    $kekhususan = [];
    $mappings = MapelMapping::with(['masterMapel.kelompok', 'kelompok'])
      ->berlakuUntuk(
        (int) $rombel->sekolah_id,
        $jenjang,
        (int) $rombel->tingkat,
        (int) $rombel->semester_id,
        $rombel->kurikulum_id ? (int) $rombel->kurikulum_id : null
      )
      ->get();
    foreach ($mappings as $mapping) {
      $masterId = (int) $mapping->mapel_master_id;
      $khusus = ($mapping->sekolah_id ? 2 : 0) + ($mapping->kurikulum_id ? 1 : 0);
      if (isset($peta[$masterId]) && $kekhususan[$masterId] > $khusus) {
        continue;
      }
      $peta[$masterId] = self::kunciMapping($mapping);
      $kekhususan[$masterId] = $khusus;
    }

    return $peta;
  }

  /** [urutan kelompok tampil, urutan mapping] dari satu mapping. */
  public static function kunciMapping(?MapelMapping $mapping): ?array
  {
    if (!$mapping) {
      return null;
    }

    return [
      $mapping->kelompokTampil()?->urutan ?? 999,
      $mapping->urutan ?? 999,
    ];
  }

  /**
   * Kunci urut satu mapel: yang terpetakan lebih dulu menurut
   * kelompok tampil + urutan mapping, yang tidak terpetakan
   * sesudahnya menurut kelompok master + nama. $dariPengampu
   * adalah kunciMapping() dari mapping pengampu baris nilai
   * itu, dipakai bila master-nya tidak ada di peta (mis.
   * mapping-nya baru dinonaktifkan sesudah nilai terisi) agar
   * posisinya tidak jatuh ke ekor.
   */
  public static function kunci(
    array $peta,
    ?int $masterId,
    ?array $dariPengampu,
    ?int $kelompokUrutanMaster,
    string $nama
  ): array {
    $terpetakan = ($masterId !== null ? ($peta[$masterId] ?? null) : null) ?? $dariPengampu;
    if ($terpetakan !== null) {
      return [0, $terpetakan[0], $terpetakan[1], $nama];
    }

    return [1, $kelompokUrutanMaster ?? 99, 999, $nama];
  }
}
