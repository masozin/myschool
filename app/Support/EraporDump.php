<?php

namespace App\Support;

/**
 * Pembaca dump SQL aplikasi eRapor lama (ekspor phpMyAdmin).
 *
 * Hanya tabel yang dibutuhkan migrasi Fase 1E yang dibaca, dan
 * hanya kolom yang perlu saja yang disimpan, supaya berkas
 * sebesar belasan MB tidak membebani memori. Pembacaan berjalan
 * mengalir (streaming): pernyataan INSERT untuk tabel lain
 * dilewati tanpa disimpan.
 */
class EraporDump
{
  /** Kolom yang disimpan per tabel. (Public: dipakai bersama oleh
   * pembaca backup eRapor SP — EraporRsp — supaya daftar kolom
   * yang perlu hanya terdefinisi di satu tempat.) */
  public const KOLOM_PERLU = [
    'tabel_siswa' => ['peserta_didik_id', 'nisn', 'nm_siswa'],
    'tabel_nilaiakhir' => ['anggota_rombel_id', 'mata_pelajaran_id', 'semester_id', 'nilai_peng', 'peserta_didik_id'],
    'tabel_deskripsi' => ['mata_pelajaran_id', 'peserta_didik_id', 'semester_id', 'anggota_rombel_id', 'deskripsi_peng_m'],
    'tabel_kehadiran' => ['semester_id', 'anggota_rombel_id', 'peserta_didik_id', 'sakit', 'izin', 'tanpa_keterangan'],
    'tabel_cat_wali' => ['peserta_didik_id', 'semester_id', 'deskripsi'],
    'tabel_kenaikan' => ['semester_id', 'anggota_rombel_id', 'peserta_didik_id', 'kenaikan', 'tingkat'],
    'projec_tabel_deskripsikurikuler' => ['peserta_didik_id', 'semester_id', 'deskripsi'],
    'tabel_nilai_ekstra' => ['semester_id', 'anggota_rombel_id', 'peserta_didik_id', 'nilai_ekstra', 'deskripsi', 'id_kelas_ekskul', 'id_ekskul_baru'],
    'tabel_kelas_ekskul' => ['id_kelas_ekskul', 'nm_ekskul'],
    'ref_mapeldapo' => ['mata_pelajaran_id', 'nm_mapel'],
    'refekstra_kurikuler' => ['id_ekskul', 'nm_ekskul'],
    'projec_profil_project' => ['id_project', 'nama_project', 'fase', 'deskripsi_project'],
    'projec_profil_dimensi' => ['id_dimensi', 'nama_dimensi', 'urut'],
    'projec_profil_elemen' => ['id_elemen', 'id_dimensi', 'nama_elemen', 'urut'],
    'projec_profil_subelemen' => ['id_subelemen', 'id_elemen', 'nama_subelemen'],
    'projec_profil_capaian' => ['id_capaian', 'nama_capaian'],
    'projec_project_capaianprofil' => ['id_profil_projek', 'id_project', 'id_subelemen', 'id_capaian'],
    'projec_nilai_profil_projek' => ['peserta_didik_id', 'th_ajaran', 'id_profil_projek', 'nilai', 'nilai_angka'],
    'projec_nilai_catatanprojek' => ['peserta_didik_id', 'id_project', 'deskripsi'],
  ];

  /** Urutan kolom cadangan bila INSERT tidak menuliskan daftar kolomnya. */
  private const URUTAN_KOLOM = [
    'tabel_nilaiakhir' => ['id_nilai_akhir', 'anggota_rombel_id', 'mata_pelajaran_id', 'semester_id', 'nilai_peng', 'predikat_peng', 'nilai_ket', 'predikat_ket', 'nilai_sik', 'predikat_sik', 'nilai_siksos', 'predikat_siksos', 'peserta_didik_id', 'id_minat', 'semester'],
    'tabel_deskripsi' => ['deskripsi_id', 'mata_pelajaran_id', 'rombongan_belajar_id', 'peserta_didik_id', 'deskripsi_peng_o', 'deskripsi_peng_m', 'deskripsi_ket_o', 'deskripsi_ket_m', 'deskripsi_sik_o', 'deskripsi_sik_m', 'deskripsi_siksos_o', 'deskripsi_siksos_m', 'semester_id', 'id_minat', 'anggota_rombel_id', 'semester'],
    'tabel_kehadiran' => ['kd_kehadiran', 'semester_id', 'anggota_rombel_id', 'sakit', 'izin', 'tanpa_keterangan', 'peserta_didik_id', 'semester'],
    'tabel_cat_wali' => ['sikap_id', 'rombongan_belajar_id', 'peserta_didik_id', 'semester_id', 'deskripsi', 'deskripsi1', 'semester'],
    'tabel_kenaikan' => ['kd_kenaikan', 'semester_id', 'anggota_rombel_id', 'peserta_didik_id', 'kenaikan', 'tingkat'],
    'projec_tabel_deskripsikurikuler' => ['nilai_id', 'peserta_didik_id', 'semester_id', 'deskripsi'],
    'tabel_nilai_ekstra' => ['kd_nilai_ekstra', 'semester_id', 'anggota_rombel_id', 'id_ekstra', 'nilai_ekstra', 'deskripsi', 'peserta_didik_id', 'id_kelas_ekskul', 'ekskul_rombel_id', 'id_ekskul_baru', 'semester'],
    'ref_mapeldapo' => ['mata_pelajaran_id', 'nm_mapel', 'jurusan_id'],
    'projec_profil_project' => ['id_project', 'id_tema', 'nama_project', 'fase', 'deskripsi_project', 'status'],
    'projec_profil_dimensi' => ['id_dimensi', 'nama_dimensi', 'urut'],
    'projec_profil_elemen' => ['id_elemen', 'id_dimensi', 'nama_elemen', 'urut'],
    'projec_profil_subelemen' => ['id_subelemen', 'id_elemen', 'nama_subelemen'],
    'projec_profil_capaian' => ['id_capaian', 'id_subelemen', 'fase', 'nama_capaian'],
    'projec_project_capaianprofil' => ['id_profil_projek', 'id_project', 'fase', 'jenjang', 'id_subelemen', 'id_capaian', 'status'],
    'projec_nilai_profil_projek' => ['id_nil_projek', 'kelompok_id', 'anggota_kelompok_id', 'peserta_didik_id', 'th_ajaran', 'fase', 'id_profil_projek', 'nilai', 'nilai_angka'],
    'projec_nilai_catatanprojek' => ['id_nilcatprojec', 'anggota_kelompok_id', 'peserta_didik_id', 'th_ajaran', 'fase', 'id_project', 'deskripsi', 'kelompok_id'],
  ];

  /**
   * Baca berkas dump. Hasil: ['tabel' => [nama => [baris, ...]],
   * 'peringatan' => [teks, ...]]. Baris adalah array asosiatif
   * kolom => nilai (string|null).
   */
  public static function baca(string $path): array
  {
    $hasil = [];
    $peringatan = [];
    $fh = fopen($path, 'r');
    if ($fh === false) {
      return ['tabel' => [], 'peringatan' => ['Berkas dump tidak dapat dibuka.']];
    }
    $tabelAktif = null;
    $buffer = '';
    while (($baris = fgets($fh)) !== false) {
      if ($tabelAktif === null) {
        if (preg_match('/^\s*INSERT INTO `([a-z0-9_]+)`/i', $baris, $m)
          && isset(self::KOLOM_PERLU[strtolower($m[1])])) {
          $tabelAktif = strtolower($m[1]);
          $buffer = $baris;
        } else {
          continue;
        }
      } else {
        $buffer .= $baris;
      }
      if ($tabelAktif !== null && preg_match('/;\s*$/', trim($baris))) {
        self::uraiPernyataan($buffer, $tabelAktif, $hasil, $peringatan);
        $tabelAktif = null;
        $buffer = '';
      }
    }
    fclose($fh);

    return ['tabel' => $hasil, 'peringatan' => $peringatan];
  }

  /** Urai satu pernyataan INSERT ... VALUES (...), (...); menjadi baris-baris. */
  private static function uraiPernyataan(string $sql, string $tabel, array &$hasil, array &$peringatan): void
  {
    $kolom = null;
    if (preg_match('/INSERT INTO `' . $tabel . '` \(([^)]*)\) VALUES/i', $sql, $m)) {
      $kolom = array_map(fn ($c) => trim($c, " \t`"), explode(',', $m[1]));
      $mulai = stripos($sql, 'VALUES');
    } elseif (isset(self::URUTAN_KOLOM[$tabel])) {
      $kolom = self::URUTAN_KOLOM[$tabel];
      $mulai = stripos($sql, 'VALUES');
    }
    if ($kolom === null || $mulai === false) {
      $peringatan[] = "Pernyataan INSERT {$tabel} tanpa daftar kolom dilewati.";
      return;
    }
    $perlu = self::KOLOM_PERLU[$tabel];
    $indeksPerlu = [];
    foreach ($perlu as $k) {
      $i = array_search($k, $kolom, true);
      if ($i !== false) {
        $indeksPerlu[$k] = $i;
      }
    }
    foreach (self::uraiTuple(substr($sql, $mulai + 6)) as $nilai) {
      if (count($nilai) !== count($kolom)) {
        continue;
      }
      $baris = [];
      foreach ($indeksPerlu as $k => $i) {
        $baris[$k] = $nilai[$i];
      }
      $hasil[$tabel][] = $baris;
    }
  }

  /** Urai daftar tuple "(...), (...)" menjadi array nilai per tuple. */
  private static function uraiTuple(string $teks): array
  {
    $tuples = [];
    $n = strlen($teks);
    $i = 0;
    while ($i < $n) {
      if ($teks[$i] !== '(') {
        $i++;
        continue;
      }
      $kedalaman = 0;
      $dalamString = false;
      $j = $i;
      while ($j < $n) {
        $ch = $teks[$j];
        if ($dalamString) {
          if ($ch === '\\') {
            $j += 2;
            continue;
          }
          if ($ch === "'") {
            $dalamString = false;
          }
        } else {
          if ($ch === "'") {
            $dalamString = true;
          } elseif ($ch === '(') {
            $kedalaman++;
          } elseif ($ch === ')') {
            $kedalaman--;
            if ($kedalaman === 0) {
              break;
            }
          }
        }
        $j++;
      }
      $tuples[] = self::uraiNilaiTuple(substr($teks, $i + 1, $j - $i - 1));
      $i = $j + 1;
    }

    return $tuples;
  }

  /** Urai isi satu tuple menjadi nilai-nilai (string|null). */
  private static function uraiNilaiTuple(string $isi): array
  {
    $nilai = [];
    $n = strlen($isi);
    $cur = '';
    $dalamString = false;
    $pernahString = false;
    for ($i = 0; $i < $n; $i++) {
      $ch = $isi[$i];
      if ($dalamString) {
        if ($ch === '\\' && $i + 1 < $n) {
          $cur .= self::lepasEscape($isi[$i + 1]);
          $i++;
          continue;
        }
        if ($ch === "'") {
          $dalamString = false;
          continue;
        }
        $cur .= $ch;
        continue;
      }
      if ($ch === "'") {
        // Kutip pembuka: buang sisa isian di luar string (spasi
        // sesudah koma) supaya nilai string bersih dari awal.
        $dalamString = true;
        $pernahString = true;
        $cur = '';
        continue;
      }
      if ($ch === ',') {
        $nilai[] = $pernahString ? $cur : (strtoupper(trim($cur)) === 'NULL' ? null : trim($cur));
        $cur = '';
        $pernahString = false;
        continue;
      }
      $cur .= $ch;
    }
    $nilai[] = $pernahString ? $cur : (strtoupper(trim($cur)) === 'NULL' ? null : trim($cur));

    return $nilai;
  }

  private static function lepasEscape(string $ch): string
  {
    return match ($ch) {
      'n' => "\n",
      'r' => "\r",
      't' => "\t",
      '0' => "\0",
      'Z' => "\x1a",
      default => $ch,
    };
  }
}
