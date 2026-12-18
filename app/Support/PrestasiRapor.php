<?php

namespace App\Support;

use App\Models\Pengampu;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPrestasiPotret;
use App\Models\Rombel;
use App\Models\RombelAnggota;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
 * per siswa walaupun barisnya ganda. Satu grup cabang
 * (seni/agama) juga hanya dihitung sekali per siswa
 * (audit 2026-12-17): dua cabang seni atau dua varian
 * agama yang sama-sama final tidak menggandakan jumlah.
 * Siswa nonaktif tidak ikut. Seri diurutkan nama supaya
 * hasilnya stabil; jumlahnya selalu ditampilkan agar wali
 * kelas dapat menilai.
 *
 * Sesudah wali kelas memfinalisasi, tiga teratas disimpan
 * sebagai potret (rapor_prestasi_potret, keputusan pemilik
 * 2026-12-18): daftar publik dan penerima piagam memakai
 * potret itu, jadi siswa yang kemudian lulus/keluar atau
 * pindah rombel tidak mengubah daftar yang sudah terbit.
 * Finalisasi ulang sesudah Buka Kunci memperbarui potret.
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

    // Cabang seni terpilih dan master ber-pengampu di rombel
    // ini, untuk memilih satu cabang yang berlaku bila dua
    // cabang satu grup sama-sama final (audit 2026-12-17).
    // Urutan pilihan mengikuti aturan kelayakan yang sudah
    // ada: varian agama sesuai agama siswa, cabang seni
    // terpilih pengampu induk (cabang_terpilih_id, pola
    // pemeriksaan kelengkapan Rapor Kelas), lalu master yang
    // benar-benar ber-pengampu di rombel ini. Nilai yang
    // lebih besar tidak pernah jadi penentu.
    $cabangSeniTerpilih = [];
    $masterBerpengampu = [];
    $pengampuRombel = Pengampu::with('mapping.masterMapel')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->get();
    foreach ($pengampuRombel as $p) {
      $masterPengampu = $p->mapping?->masterMapel;
      if ($masterPengampu) {
        $masterBerpengampu[(int) $masterPengampu->id] = true;
        if ($masterPengampu->indukSeni() && $p->cabang_terpilih_id) {
          $cabangSeniTerpilih[(int) $p->cabang_terpilih_id] = true;
        }
      }
    }

    $perAnggotaKunci = [];
    $rows = RaporNilaiAkhir::with(['mapelMaster', 'pengampu.cabangMaster'])
      ->whereIn('anggota_rombel_id', $anggota->pluck('id')->all())
      ->where('semester_id', $rombel->semester_id)
      ->where('status', 'final')
      ->whereNotNull('nilai_akhir')
      ->orderBy('id')
      ->get();

    foreach ($rows as $row) {
      $master = $row->mapelMaster;
      if ($master === null) {
        continue;
      }
      // Nilai lama di pengampu gabungan seni tercatat pada
      // master induk dan tercetak bernama cabangnya (label
      // cabang_master_id): baris itu dihitung sebagai cabang
      // seni tersebut, bukan dibuang sebagai induk payung.
      // Induk payung lain (agama netral, seni tanpa label
      // cabang) tetap tidak dihitung.
      $masterEfektif = $master;
      if (self::masterPayung($master)) {
        $labelCabang = $row->pengampu?->cabangMaster;
        if (($master->grup_induk ?? null) !== 'SENI'
          || $labelCabang === null
          || ($labelCabang->grup_induk ?? null) !== 'SENI') {
          continue;
        }
        $masterEfektif = $labelCabang;
      }
      $varian = self::varianAgamaMaster($masterEfektif);
      $agamaSiswa = $agamaAnggota[$row->anggota_rombel_id] ?? null;
      if ($varian !== null && $agamaSiswa !== null && $agamaSiswa !== $varian) {
        continue;
      }
      $grup = $masterEfektif->grup_induk ?? null;
      // Satu grup cabang satu nilai: dua cabang seni atau
      // dua varian agama tidak menggandakan jumlah. Mapel
      // biasa tetap satu master satu nilai.
      $kunci = in_array($grup, ['SENI', 'AGAMA'], true)
        ? 'grup:' . $grup
        : 'master:' . $masterEfektif->id;
      $prioritas = 0;
      if ($varian !== null && $agamaSiswa !== null && $agamaSiswa === $varian) {
        $prioritas += 8;
      }
      if (isset($cabangSeniTerpilih[(int) $masterEfektif->id])) {
        $prioritas += 4;
      }
      if (isset($masterBerpengampu[(int) $masterEfektif->id])
        || (int) ($row->pengampu?->rombel_id ?? 0) === (int) $rombel->id) {
        $prioritas += 2;
      }
      if ((int) ($row->pengampu?->cabang_master_id ?? 0) === (int) $masterEfektif->id) {
        $prioritas += 1;
      }
      $lama = $perAnggotaKunci[$row->anggota_rombel_id][$kunci] ?? null;
      // Prioritas lebih tinggi menang; seri prioritas baris
      // terakhir yang berlaku, seperti baris ganda sebelumnya.
      if ($lama === null
        || $prioritas > $lama['prioritas']
        || ($prioritas === $lama['prioritas'] && (int) $row->id > $lama['row_id'])) {
        $perAnggotaKunci[$row->anggota_rombel_id][$kunci] = [
          'nilai' => (float) $row->nilai_akhir,
          'prioritas' => $prioritas,
          'row_id' => (int) $row->id,
        ];
      }
    }

    $hasil = [];
    foreach ($perAnggotaKunci as $anggotaId => $perKunci) {
      $hasil[$anggotaId] = [
        'jumlah' => array_sum(array_column($perKunci, 'nilai')),
        'mapel' => count($perKunci),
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
   * Bentuk seragam penerima piagam/daftar publik, dari
   * hitungan langsung maupun potret: peringkat, siswa,
   * nama (potret menyimpan nama saat finalisasi), jumlah,
   * mapel terhitung, dan anggota rombel bila masih ada.
   *
   * @return array{peringkat: int, siswa_id: ?int, nama: string, nama_rombel: ?string, jumlah: ?float, mapel: int, anggota: ?RombelAnggota}
   */
  private static function barisTeratas(int $peringkat, ?int $siswaId, string $nama, ?string $namaRombel, ?float $jumlah, int $mapel, ?RombelAnggota $anggota): array
  {
    return [
      'peringkat' => $peringkat,
      'siswa_id' => $siswaId,
      'nama' => $nama,
      'nama_rombel' => $namaRombel,
      'jumlah' => $jumlah,
      'mapel' => $mapel,
      'anggota' => $anggota,
    ];
  }

  /**
   * Simpan potret tiga teratas rombel saat finalisasi
   * (keputusan pemilik 2026-12-18). Potret lama rombel +
   * semester yang sama diganti seluruhnya, jadi finalisasi
   * ulang sesudah Buka Kunci memperbarui daftar. Tabel
   * belum termigrasi: dilewati diam-diam supaya finalisasi
   * tidak gagal sebelum migrasi berjalan; daftar publik
   * sementara mengikuti hitungan langsung.
   */
  public static function simpanPotret(Rombel $rombel): void
  {
    if (!Schema::hasTable('rapor_prestasi_potret')) {
      return;
    }
    $teratas = self::tigaTeratas($rombel);
    DB::transaction(function () use ($rombel, $teratas) {
      RaporPrestasiPotret::where('rombel_id', $rombel->id)
        ->where('semester_id', $rombel->semester_id)
        ->delete();
      foreach ($teratas->values() as $i => $r) {
        RaporPrestasiPotret::create([
          'sekolah_id' => $rombel->sekolah_id,
          'semester_id' => $rombel->semester_id,
          'rombel_id' => $rombel->id,
          'siswa_id' => $r['anggota']->siswa_id,
          'peringkat' => $i + 1,
          'nama_siswa' => (string) ($r['anggota']->siswa?->nama_siswa ?? '-'),
          'nama_rombel' => $rombel->nama_rombel,
          'jumlah' => $r['jumlah'],
          'mapel' => $r['mapel'],
          'difinalkan_pada' => now(),
        ]);
      }
    });
  }

  /** Potret tersimpan rombel ini, urut peringkat. Kosong bila belum ada/tabel belum ada. */
  public static function potretRombel(Rombel $rombel): Collection
  {
    if (!Schema::hasTable('rapor_prestasi_potret')) {
      return collect();
    }
    $potret = RaporPrestasiPotret::where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->orderBy('peringkat')
      ->get();
    if ($potret->isEmpty()) {
      return collect();
    }
    // Anggota dicari hanya untuk data pelengkap piagam
    // (NISN); nama dan jumlah selalu dari potret, jadi
    // siswa lulus/keluar/pindah tidak mengubah daftar.
    $anggotaPerSiswa = RombelAnggota::with('siswa')
      ->where('rombel_id', $rombel->id)
      ->where('semester_id', $rombel->semester_id)
      ->whereIn('siswa_id', $potret->pluck('siswa_id')->filter()->all())
      ->get()
      ->keyBy('siswa_id');

    return $potret->map(fn ($p) => self::barisTeratas(
      (int) $p->peringkat,
      $p->siswa_id !== null ? (int) $p->siswa_id : null,
      (string) $p->nama_siswa,
      $p->nama_rombel,
      (float) $p->jumlah,
      (int) $p->mapel,
      $p->siswa_id !== null ? ($anggotaPerSiswa[$p->siswa_id] ?? null) : null
    ))->values();
  }

  /**
   * Tiga teratas rombel yang sudah difinalisasi, dari
   * potret. Rombel yang final sebelum potret ada dibuatkan
   * potretnya dari data saat pertama kali dibutuhkan,
   * supaya daftar yang sudah tampil tidak hilang dan sejak
   * itu tidak berubah lagi. Tabel belum termigrasi:
   * hitungan langsung seperti sebelumnya.
   */
  public static function teratasFinal(Rombel $rombel): Collection
  {
    $potret = self::potretRombel($rombel);
    if ($potret->isNotEmpty()) {
      return $potret;
    }
    $langsung = self::tigaTeratas($rombel)->values()
      ->map(fn ($r, $i) => self::barisTeratas(
        $i + 1,
        $r['anggota']->siswa_id !== null ? (int) $r['anggota']->siswa_id : null,
        (string) ($r['anggota']->siswa?->nama_siswa ?? '-'),
        $rombel->nama_rombel,
        $r['jumlah'],
        (int) $r['mapel'],
        $r['anggota']
      ));
    if ($langsung->isNotEmpty() && Schema::hasTable('rapor_prestasi_potret')) {
      try {
        self::simpanPotret($rombel);
        $potret = self::potretRombel($rombel);
        if ($potret->isNotEmpty()) {
          return $potret;
        }
      } catch (\Throwable) {
        // Dua permintaan bersamaan membuat potret yang sama:
        // yang kalah memakai hitungan langsung kali ini,
        // permintaan berikutnya membaca potret pemenang.
      }
    }

    return $langsung;
  }

  /**
   * Tiga teratas tiap rombel satu sekolah pada satu
   * semester, untuk halaman publik. Hanya rombel yang
   * sudah difinalisasi wali kelas yang ditampilkan:
   * sebelum finalisasi, NA final baru sebagian mapel yang
   * terkirim guru, jadi peringkat dan jumlahnya masih
   * berubah dan tidak boleh mendahului pembagian rapor.
   * Pratinjau piagam internal tetap dapat dibuka sebelum
   * finalisasi (dengan peringatan, cetaknya diblokir),
   * halaman publik tidak. Isi daftar berasal dari potret
   * finalisasi, jadi siswa lulus/keluar/pindah sesudahnya
   * tidak mengubah daftar yang sudah terbit.
   *
   * @return Collection<int, array{rombel: Rombel, namaRombel: string, teratas: Collection}>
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
      ->map(function ($rombel) {
        $teratas = self::teratasFinal($rombel);

        return [
          'rombel' => $rombel,
          'namaRombel' => $teratas->first()['nama_rombel'] ?? $rombel->nama_rombel,
          'teratas' => $teratas,
        ];
      })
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
