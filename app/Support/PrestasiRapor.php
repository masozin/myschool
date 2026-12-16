<?php

namespace App\Support;

use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiAkhir;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use Illuminate\Support\Collection;

/**
 * Peringkat capaian belajar per rombel untuk Piagam
 * Penghargaan dan halaman publik siswa berprestasi
 * (permintaan pemilik 2026-12-16).
 *
 * Jumlah nilai adalah jumlah Nilai Akhir (NA) mapel yang
 * layak bagi siswa itu pada semester rombelnya. Hanya NA
 * berstatus final yang dihitung: nilai draf belum boleh
 * menjadi piagam maupun tampil ke publik. Induk payung
 * agama/seni tidak dihitung (nilainya tinggal di cabang),
 * cabang agama lain tidak dihitung untuk siswa yang
 * agamanya terbaca, dan satu master hanya dihitung sekali
 * per siswa walaupun barisnya ganda. Siswa nonaktif tidak
 * ikut. Seri diurutkan nama supaya hasilnya stabil;
 * jumlahnya selalu ditampilkan agar wali kelas dapat
 * menilai dan mengganti pilihan secara manual saat cetak.
 */
class PrestasiRapor
{
  /** Normalisasi agama siswa, cermin penjaga agama eRapor. */
  private static function normAgama(?string $agama): ?string
  {
    $s = strtolower(trim((string) $agama));
    if ($s === '') {
      return null;
    }

    return [
      'katholik' => 'katolik',
      'protestan' => 'kristen',
      'budha' => 'buddha',
      'konghucu' => 'khonghucu',
    ][$s] ?? $s;
  }

  /** Varian agama satu master cabang, cermin penjaga agama. */
  private static function varianAgamaMaster($master): ?string
  {
    if ($master === null || ($master->grup_induk ?? null) !== 'AGAMA') {
      return null;
    }
    $varian = self::normAgama($master->nama_sub_mapel ?? null);
    if ($varian !== null) {
      return $varian;
    }
    $kode = strtolower((string) ($master->kode ?? ''));
    foreach (['islam', 'kristen', 'katolik', 'katholik', 'hindu', 'buddha', 'budha', 'khonghucu', 'konghucu'] as $kata) {
      if (str_contains($kode, $kata)) {
        return self::normAgama($kata);
      }
    }

    return null;
  }

  /** Master induk payung agama/seni tidak menampung nilai. */
  private static function masterPayung($master): bool
  {
    return $master !== null
      && ($master->indukSeni()
        || ($master->indukAgama() && self::varianAgamaMaster($master) === null));
  }

  /** Anggota rombel yang siswanya masih aktif, urut nama. */
  public static function anggotaAktif(Rombel $rombel): Collection
  {
    return RombelAnggota::with(['siswa.registrasiTerbaru'])
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get()
      ->filter(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;
        return $status === null || $status === 'aktif';
      })
      ->sortBy(fn ($a) => strtolower((string) ($a->siswa?->nama_siswa ?? '')))
      ->values();
  }

  /**
   * Jumlah NA final layak per anggota rombel.
   *
   * @return array<int, array{jumlah: float, mapel: int}>
   *         kunci anggota_rombel_id; siswa tanpa NA final
   *         layak tidak masuk peta.
   */
  public static function jumlahPerAnggota(Rombel $rombel, ?Collection $anggota = null): array
  {
    $anggota ??= self::anggotaAktif($rombel);
    if ($anggota->isEmpty()) {
      return [];
    }

    $agamaAnggota = $anggota->mapWithKeys(
      fn ($a) => [$a->id => self::normAgama($a->siswa?->agama ?? null)]
    )->all();

    $perAnggotaMaster = [];
    $rows = RaporNilaiAkhir::with('mapelMaster')
      ->whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->where('status', 'final')
      ->whereNotNull('nilai_akhir')
      ->orderBy('id')
      ->get();

    foreach ($rows as $row) {
      $master = $row->mapelMaster;
      if (self::masterPayung($master)) {
        continue;
      }
      $varian = self::varianAgamaMaster($master);
      $agamaSiswa = $agamaAnggota[$row->anggota_rombel_id] ?? null;
      if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
        continue;
      }
      // Satu master satu nilai: baris ganda tidak menggandakan
      // jumlah; baris terakhir yang berlaku.
      $perAnggotaMaster[$row->anggota_rombel_id][$row->mapel_master_id] = (float) $row->nilai_akhir;
    }

    $hasil = [];
    foreach ($perAnggotaMaster as $anggotaId => $perMaster) {
      $hasil[$anggotaId] = [
        'jumlah' => array_sum($perMaster),
        'mapel' => count($perMaster),
      ];
    }

    return $hasil;
  }

  /**
   * Seluruh siswa aktif rombel terurut capaian: jumlah NA
   * menurun, seri urut nama. Siswa tanpa NA final layak
   * berada di ekor dengan jumlah null.
   *
   * @return Collection<int, array{anggota: RombelAnggota, jumlah: ?float, mapel: int}>
   */
  public static function peringkatRombel(Rombel $rombel, ?Collection $anggota = null): Collection
  {
    $anggota ??= self::anggotaAktif($rombel);
    $jumlah = self::jumlahPerAnggota($rombel, $anggota);

    return $anggota
      ->map(fn ($a) => [
        'anggota' => $a,
        'jumlah' => $jumlah[$a->id]['jumlah'] ?? null,
        'mapel' => $jumlah[$a->id]['mapel'] ?? 0,
      ])
      ->sort(function ($x, $y) {
        $jx = $x['jumlah'] ?? -1;
        $jy = $y['jumlah'] ?? -1;
        if ($jx !== $jy) {
          return $jy <=> $jx;
        }

        return strcasecmp(
          (string) ($x['anggota']->siswa?->nama_siswa ?? ''),
          (string) ($y['anggota']->siswa?->nama_siswa ?? '')
        );
      })
      ->values();
  }

  /** Tiga teratas rombel yang benar-benar mempunyai NA final. */
  public static function tigaTeratas(Rombel $rombel): Collection
  {
    return self::peringkatRombel($rombel)
      ->filter(fn ($r) => $r['jumlah'] !== null)
      ->take(3)
      ->values();
  }

  /**
   * Tiga teratas tiap rombel satu sekolah pada satu
   * semester, untuk halaman publik. Hanya rombel yang
   * sudah difinalisasi wali kelas yang ditampilkan:
   * sebelum finalisasi, NA final baru sebagian mapel yang
   * terkirim guru, jadi peringkat dan jumlahnya masih
   * berubah dan tidak boleh mendahului pembagian rapor.
   * Pratinjau piagam internal tetap dapat dibuka sebelum
   * finalisasi (dengan peringatan), halaman publik tidak.
   *
   * @return Collection<int, array{rombel: Rombel, teratas: Collection}>
   */
  public static function semuaRombel(int $sekolahId, int $semesterId): Collection
  {
    // withoutGlobalScopes: halaman publik dibuka tamu atau
    // pengguna sekolah lain; saringannya eksplisit di sini.
    $rombels = Rombel::withoutGlobalScopes()
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->orderBy('tingkat')
      ->orderBy('nama_rombel')
      ->get();

    $sudahFinal = RaporFinalisasiRombel::where('semester_id', $semesterId)
      ->whereIn('rombel_id', $rombels->pluck('id')->all())
      ->pluck('rombel_id')
      ->map(fn ($id) => (int) $id)
      ->all();
    $rombels = $rombels
      ->filter(fn ($rombel) => in_array((int) $rombel->id, $sudahFinal, true))
      ->values();

    return $rombels
      ->map(fn ($rombel) => [
        'rombel' => $rombel,
        'teratas' => self::tigaTeratas($rombel),
      ])
      ->filter(fn ($r) => $r['teratas']->isNotEmpty())
      ->values();
  }

  /** Jumlah nilai untuk tampil: bulat tanpa desimal, selain itu 2 desimal Indonesia. */
  public static function formatJumlah(?float $jumlah): string
  {
    if ($jumlah === null) {
      return '-';
    }
    if (abs($jumlah - round($jumlah)) < 0.005) {
      return number_format((int) round($jumlah), 0, ',', '.');
    }

    return number_format($jumlah, 2, ',', '.');
  }
}
