<?php

namespace App\Support;

/**
 * Pembaca berkas backup aplikasi eRapor SP (Kemendikdasmen),
 * berekstensi .rsp — Fase 1G.
 *
 * Formatnya ZIP di dalam ZIP: arsip luar memuat satu berkas .rsp
 * yang juga arsip ZIP, berisi file_json1.json s.d. file_json8.json.
 * Tiap berkas JSON adalah daftar blok tabel:
 * {nm_tabel, tabel: "skema.nama", jumlah, data: [baris, ...]}.
 *
 * Hasil dikembalikan dalam bentuk yang sama persis dengan
 * EraporDump::baca() — ['tabel' => [nama => [baris, ...]],
 * 'peringatan' => [...]] — dengan nama tabel tanpa skema
 * (public.tabel_nilaiakhir → tabel_nilaiakhir;
 * projec.nilai_profil_projek → projec_nilai_profil_projek) dan
 * kolom disaring ke EraporDump::KOLOM_PERLU ditambah kolom
 * fondasi (kelas + anggota kelas + PTK) yang hanya ada di jalur
 * ini. Dengan begitu bangunKerja/resolusi/terapkan milik migrasi
 * 1E/1F bekerja tanpa perubahan untuk kedua sumber.
 */
class EraporRsp
{
  /** Kolom tambahan khusus jalur SP: bahan fondasi semester/
   * rombel/anggota (lihat RaporMigrasiController::siapkanFondasi). */
  private const KOLOM_TAMBAHAN = [
    'tabel_kelas' => ['rombongan_belajar_id', 'semester_id', 'ptk_id', 'nm_kelas', 'tingkat_pendidikan_id', 'jenis_rombel'],
    'tabel_anggotakelas' => ['anggota_rombel_id', 'peserta_didik_id', 'rombongan_belajar_id', 'semester_id'],
    'tabel_ptk' => ['ptk_id', 'nama'],
  ];

  /**
   * Baca berkas .rsp. Hasil: ['tabel' => [nama => [baris, ...]],
   * 'peringatan' => [teks, ...]]. Baris adalah array asosiatif
   * kolom => nilai (string|null), sama seperti EraporDump.
   */
  public static function baca(string $path): array
  {
    $peringatan = [];
    if (!class_exists(\ZipArchive::class)) {
      return ['tabel' => [], 'peringatan' => ['Ekstensi ZIP PHP tidak tersedia di server, berkas .rsp tidak dapat dibuka.']];
    }
    $jsonList = self::kumpulkanJson($path, $peringatan);
    if ($jsonList === []) {
      return ['tabel' => [], 'peringatan' => $peringatan];
    }

    $perlu = EraporDump::KOLOM_PERLU + self::KOLOM_TAMBAHAN;
    $tabel = [];
    foreach ($jsonList as $isi) {
      $blokList = json_decode($isi, true);
      if (!is_array($blokList)) {
        $peringatan[] = 'Satu berkas JSON di dalam backup tidak terbaca dan dilewati.';
        continue;
      }
      foreach ($blokList as $blok) {
        if (!is_array($blok) || !isset($blok['tabel']) || !is_array($blok['data'] ?? null)) {
          continue;
        }
        $kunci = self::kunciTabel((string) $blok['tabel']);
        if ($kunci === null || !isset($perlu[$kunci])) {
          continue;
        }
        foreach ($blok['data'] as $baris) {
          if (!is_array($baris)) {
            continue;
          }
          $saring = [];
          foreach ($perlu[$kunci] as $kolom) {
            $nilai = $baris[$kolom] ?? null;
            $saring[$kolom] = ($nilai === null || is_string($nilai))
              ? $nilai
              : (is_scalar($nilai) ? (string) $nilai : null);
          }
          $tabel[$kunci][] = $saring;
        }
      }
    }

    return ['tabel' => $tabel, 'peringatan' => $peringatan];
  }

  /** "public.tabel_nilaiakhir" → "tabel_nilaiakhir";
   * "projec.nilai_profil_projek" → "projec_nilai_profil_projek". */
  private static function kunciTabel(string $nama): ?string
  {
    $nama = strtolower(trim($nama));
    if (!str_contains($nama, '.')) {
      return $nama;
    }
    [$skema, $tbl] = explode('.', $nama, 2);

    return $skema === 'projec' ? 'projec_' . $tbl : $tbl;
  }

  /**
   * Kumpulkan isi semua file_json*.json dari arsip .rsp (yang
   * mungkin berlapis dua). Mengembalikan daftar string JSON.
   */
  private static function kumpulkanJson(string $path, array &$peringatan): array
  {
    $zip = new \ZipArchive();
    if ($zip->open($path) !== true) {
      $peringatan[] = 'Berkas .rsp tidak dapat dibuka sebagai arsip ZIP.';
      return [];
    }
    $dariArsipIni = self::jsonDariArsip($zip);
    if ($dariArsipIni !== []) {
      $zip->close();
      return $dariArsipIni;
    }
    // Cari berkas .rsp di dalamnya, buka sebagai arsip kedua.
    $indeksDalam = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $nama = (string) $zip->getNameIndex($i);
      if (str_ends_with(strtolower($nama), '.rsp')) {
        $indeksDalam = $i;
        break;
      }
    }
    if ($indeksDalam === null) {
      $zip->close();
      $peringatan[] = 'Di dalam berkas ini tidak ditemukan file_json*.json maupun berkas .rsp lanjutan.';
      return [];
    }
    $isiDalam = $zip->getFromIndex($indeksDalam);
    $zip->close();
    if ($isiDalam === false) {
      $peringatan[] = 'Berkas .rsp di lapisan dalam tidak dapat dibaca.';
      return [];
    }
    $tmp = tempnam(sys_get_temp_dir(), 'rsp');
    if ($tmp === false) {
      $peringatan[] = 'Folder sementara server tidak dapat ditulis.';
      return [];
    }
    file_put_contents($tmp, $isiDalam);
    $zip2 = new \ZipArchive();
    if ($zip2->open($tmp) !== true) {
      @unlink($tmp);
      $peringatan[] = 'Berkas .rsp lapisan dalam bukan arsip ZIP yang sah.';
      return [];
    }
    $hasil = self::jsonDariArsip($zip2);
    $zip2->close();
    @unlink($tmp);
    if ($hasil === []) {
      $peringatan[] = 'Di dalam berkas .rsp tidak ditemukan file_json*.json.';
    }

    return $hasil;
  }

  /** Ambil isi semua entri bernama file_json*.json dari arsip. */
  private static function jsonDariArsip(\ZipArchive $zip): array
  {
    $hasil = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $nama = (string) $zip->getNameIndex($i);
      if (preg_match('/(^|\/)file_json\d+\.json$/i', $nama)) {
        $isi = $zip->getFromIndex($i);
        if ($isi !== false) {
          $hasil[] = $isi;
        }
      }
    }

    return $hasil;
  }
}
