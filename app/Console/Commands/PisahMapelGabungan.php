<?php

namespace App\Console\Commands;

use App\Models\MapelMaster;
use App\Models\RaporNilaiAkhir;
use App\Models\Semester;
use App\Models\Siswa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pisahkan nilai akhir warisan Migrasi eRapor (Fase 1E) yang dulu
 * tergabung ke master induknya, ke master atomik mengikuti alur
 * Dapodik:
 *
 *   - Seni Rupa       dari master SENI (Seni dan Budaya) -> kode 700121000
 *   - Agama Kristen   dari master PABP                  -> kode 100012050
 *   - Agama Katholik  dari master PABP                  -> kode 100013010
 *
 * Daftar baris yang dipindah BUKAN tebakan: diturunkan dari dump
 * eRapor (tabel_nilaiakhir per kode mapel asal) dan tersimpan di
 * database/data/pisah-mapel-erapor.json. Baris di MySchool dicocokkan
 * lewat siswa (dapodik_id = GUID peserta), semester (kode Dapodik ->
 * tahun_pelajaran + Ganjil/Genap, pola yang sama dengan
 * DapodikSinkronController), dan nilai akhir yang harus sama.
 *
 * Hanya baris TANPA pengampu (pengampu_id NULL — ciri baris hasil
 * migrasi) yang dipindah. Baris berpengampu hanya dilaporkan.
 * Master tujuan harus sudah dibuat lewat fondasi-mapel-dapodik.sql.
 *
 *   php artisan mapel:pisah-gabungan          (mode kering / laporan)
 *   php artisan mapel:pisah-gabungan --jalan  (benar-benar memindah)
 */
class PisahMapelGabungan extends Command
{
  protected $signature = 'mapel:pisah-gabungan {--jalan : Terapkan pemindahan (bawaan hanya laporan kering)}';

  protected $description = 'Pisahkan nilai gabungan warisan eRapor (Seni Rupa, Kristen, Katholik) ke master atomik Dapodik';

  /** Kunci daftar => label + kode tujuan + kode master sumber. */
  private const TARGET = [
    'seni-rupa' => ['label' => 'Seni Rupa', 'kode_dapodik' => 700121000, 'sumber' => 'SENI'],
    'kristen'   => ['label' => 'Pendidikan Agama Kristen', 'kode_dapodik' => 100012050, 'sumber' => 'PABP'],
    'katholik'  => ['label' => 'Pendidikan Agama Katholik', 'kode_dapodik' => 100013010, 'sumber' => 'PABP'],
  ];

  public function handle(): int
  {
    $jalan = (bool) $this->option('jalan');
    $path = database_path('data/pisah-mapel-erapor.json');
    if (!is_file($path)) {
      $this->error("Berkas daftar pisah tidak ditemukan: {$path}");
      return self::FAILURE;
    }
    $daftar = json_decode((string) file_get_contents($path), true);
    if (!is_array($daftar)) {
      $this->error('Berkas daftar pisah tidak terbaca sebagai JSON.');
      return self::FAILURE;
    }

    $this->info($jalan
      ? 'MODE JALAN — pemindahan diterapkan dalam satu transaksi.'
      : 'MODE KERING — tidak ada data yang diubah. Tambahkan --jalan untuk menerapkan.');

    $kerja = function () use ($daftar, $jalan) {
      $ringkasan = [];
      foreach (self::TARGET as $kunci => $cfg) {
        $ringkasan[$cfg['label']] = $this->prosesKelompok($kunci, $cfg, $daftar[$kunci] ?? [], $jalan);
      }
      return $ringkasan;
    };

    $ringkasan = $jalan ? DB::transaction($kerja) : $kerja();

    $this->newLine();
    foreach ($ringkasan as $label => $r) {
      $this->line("{$label}: daftar {$r['daftar']} baris — cocok & " .
        ($jalan ? "dipindah: {$r['pindah']}" : "siap pindah: {$r['cocok']}") .
        ", berpengampu (tidak disentuh): {$r['berpengampu']}" .
        ", nilai beda: {$r['nilai_beda']}" .
        ", tabrakan tujuan: {$r['tabrakan']}" .
        ", tidak ditemukan: {$r['tak_ketemu']}" .
        ($r['catatan'] ? " — {$r['catatan']}" : ''));
    }
    $this->newLine();
    $this->info($jalan
      ? 'Selesai. Jalankan sinkron Dapodik sekali lagi agar pengampu agama/seni teradopsi ke master barunya.'
      : 'Ini baru laporan kering. Bila angkanya masuk akal, jalankan lagi dengan --jalan.');

    return self::SUCCESS;
  }

  /** Proses satu kelompok pindah; mengembalikan hitungan ringkasan. */
  private function prosesKelompok(string $kunci, array $cfg, array $baris, bool $jalan): array
  {
    $hasil = ['daftar' => count($baris), 'cocok' => 0, 'pindah' => 0,
      'berpengampu' => 0, 'nilai_beda' => 0, 'tabrakan' => 0,
      'tak_ketemu' => 0, 'catatan' => null];

    $target = MapelMaster::where('kode_dapodik', $cfg['kode_dapodik'])->first();
    $sumber = MapelMaster::where('kode', $cfg['sumber'])->first();
    if (!$target || !$sumber) {
      $hasil['catatan'] = 'master ' . (!$target
        ? "tujuan (kode_dapodik {$cfg['kode_dapodik']})"
        : "sumber (kode {$cfg['sumber']})") .
        ' belum ada — jalankan dulu fondasi-mapel-dapodik.sql. Kelompok dilewati.';
      $hasil['tak_ketemu'] = $hasil['daftar'];
      return $hasil;
    }

    $cacheSemester = [];
    foreach ($baris as $item) {
      $semester = $this->semesterDariKode((string) ($item['semester'] ?? ''), $cacheSemester);
      $siswa = !empty($item['peserta'])
        ? Siswa::where('dapodik_id', $item['peserta'])->first()
        : null;
      if (!$semester || !$siswa) {
        $hasil['tak_ketemu']++;
        continue;
      }

      $na = RaporNilaiAkhir::where('siswa_id', $siswa->id)
        ->where('semester_id', $semester->id)
        ->where('mapel_master_id', $sumber->id)
        ->first();
      if (!$na) {
        $hasil['tak_ketemu']++;
        continue;
      }
      if ($na->pengampu_id !== null) {
        $hasil['berpengampu']++;
        continue;
      }
      if (($item['nilai'] ?? null) !== null
        && abs((float) $na->nilai_akhir - (float) $item['nilai']) > 0.01) {
        $hasil['nilai_beda']++;
        continue;
      }

      $hasil['cocok']++;
      if ($jalan) {
        $tabrak = RaporNilaiAkhir::where('anggota_rombel_id', $na->anggota_rombel_id)
          ->where('mapel_master_id', $target->id)
          ->exists();
        if ($tabrak) {
          $hasil['tabrakan']++;
          continue;
        }
        $na->update(['mapel_master_id' => $target->id]);
        $hasil['pindah']++;
      }
    }

    return $hasil;
  }

  /** Kode semester Dapodik (mis. 20241) -> baris Semester MySchool. */
  private function semesterDariKode(string $kode, array &$cache): ?Semester
  {
    if (array_key_exists($kode, $cache)) {
      return $cache[$kode];
    }
    if (!preg_match('/^(\d{4})([12])$/', $kode, $m)) {
      return $cache[$kode] = null;
    }
    $tahunPelajaran = $m[1] . '/' . ((int) $m[1] + 1);
    $nama = $m[2] === '1' ? 'Ganjil' : 'Genap';

    return $cache[$kode] = Semester::where('tahun_pelajaran', $tahunPelajaran)
      ->where('semester', $nama)
      ->first();
  }
}
