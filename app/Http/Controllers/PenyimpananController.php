<?php

namespace App\Http\Controllers;

use App\Support\KompresGambar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Kelola Penyimpanan (Admin): melihat pemakaian ruang berkas
 * unggahan per kategori, berkas terbesar, mengompres ulang
 * foto lama yang masih ukuran asli, dan membersihkan berkas
 * sementara yang tertinggal.
 *
 * Keputusan pemilik 2026-12-12. Yang sengaja TIDAK ada di sini:
 * penghapusan berkas yatim (tidak dirujuk database) — berisiko
 * menghapus berkas yang masih dipakai jalur yang luput dari
 * pemindaian; bila dibangun, harus dengan pratinjau per berkas.
 *
 * Kompres ulang hanya menyentuh kategori foto (siswa, PTK, web
 * sekolah, banner formulir). Format tujuan: foto yang hanya
 * tampil di web (web sekolah, banner) menjadi WebP yang lebih
 * ringan; foto siswa/PTK menjadi JPEG karena ikut tercetak di
 * PDF yang tidak bisa membaca WebP. Bila ekstensi berubah, nama
 * berkas mengikuti dan rujukan path di database diperbarui.
 * Logo/kop tidak disentuh agar kualitas cetak terjaga. Hasil
 * hanya ditulis bila benar-benar lebih kecil.
 */
class PenyimpananController extends Controller
{
  /** Foto di atas ukuran ini dianggap kandidat kompres ulang. */
  private int $ambangKandidat = 512000; // 500 KB

  /** Maksimal berkas diproses per klik kompres ulang. */
  private int $maksPerJalan = 100;

  /**
   * Kategori dari path relatif terhadap storage/app.
   * Mengembalikan [label, maksSisi|null, format|null] — maksSisi
   * null berarti kategori tidak ikut kompres ulang.
   */
  private function kategori(string $rel): array
  {
    if (str_starts_with($rel, 'public/photos/siswa/')) {
      return ['Foto Siswa', 1200, 'jpg'];
    }
    if (str_starts_with($rel, 'public/ptk_photos/')) {
      return ['Foto PTK', 1200, 'jpg'];
    }
    if (preg_match('#^(public/)?web-sekolah/\d+/dokumen/#', $rel)) {
      // Berkas baru di disk privat (tanpa awalan public/),
      // berkas lama masih di disk public.
      return ['Dokumen Publik', null, null];
    }
    if (preg_match('#^public/web-sekolah/\d+/(berita|galeri)/#', $rel)) {
      return ['Foto Web Sekolah', 1600, 'webp'];
    }
    if (preg_match('#^public/web-sekolah/\d+/[^/]+$#', $rel)) {
      return ['Foto Web Sekolah', 1920, 'webp']; // foto hero
    }
    if (str_starts_with($rel, 'public/logo/')) {
      return ['Logo & Kop Sekolah', null, null];
    }
    if (str_starts_with($rel, 'public/formulir/banners/')) {
      return ['Banner Formulir', 1600, 'webp'];
    }
    if (str_starts_with($rel, 'public/formulir/') || str_starts_with($rel, 'formulir/')) {
      // Lampiran baru di disk privat; banner tetap publik
      // dan sudah tertangkap aturan di atas.
      return ['Lampiran Formulir', null, null];
    }
    if (str_starts_with($rel, 'public/')) {
      return ['Unggahan Publik Lainnya', null, null];
    }
    if (str_starts_with($rel, 'surat-keluar/')) {
      return ['Lampiran Surat Keluar', null, null];
    }
    if (str_starts_with($rel, 'pembaruan/')) {
      return ['Backup File Pembaruan', null, null];
    }
    if (str_starts_with($rel, 'backup-data/')) {
      return ['Snapshot & Sementara Backup', null, null];
    }
    if (str_starts_with($rel, 'migrasi-erapor/')) {
      return ['Sisa Migrasi eRapor', null, null];
    }
    return ['Lainnya', null, null];
  }

  /** Semua berkas di storage/app: [rel, path, ukuran, kategori, maksSisi]. */
  private function pindai(): array
  {
    $akar = storage_path('app');
    $hasil = [];
    if (!File::isDirectory($akar)) {
      return $hasil;
    }
    $it = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($akar, \FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $berkas) {
      if (!$berkas->isFile() || $berkas->getFilename() === '.gitignore') {
        continue;
      }
      $rel = str_replace('\\', '/', substr($berkas->getPathname(), strlen($akar) + 1));
      [$label, $maksSisi, $format] = $this->kategori($rel);
      $hasil[] = [
        'rel' => $rel,
        'path' => $berkas->getPathname(),
        'ukuran' => $berkas->getSize(),
        'kategori' => $label,
        'maksSisi' => $maksSisi,
        'format' => $format,
      ];
    }
    return $hasil;
  }

  private function formatUkuran(int $byte): string
  {
    if ($byte >= 1048576) {
      return number_format($byte / 1048576, 2, ',', '.') . ' MB';
    }
    if ($byte >= 1024) {
      return number_format($byte / 1024, 0, ',', '.') . ' KB';
    }
    return $byte . ' B';
  }

  /** Kandidat kompres ulang: foto besar di kategori foto. */
  private function kandidat(array $semua): array
  {
    $kandidat = [];
    foreach ($semua as $b) {
      if ($b['maksSisi'] === null || $b['ukuran'] <= $this->ambangKandidat) {
        continue;
      }
      if (!preg_match('/\.(jpe?g|png|webp)$/i', $b['rel'])) {
        continue;
      }
      $info = @getimagesize($b['path']);
      if ($info === false) {
        continue;
      }
      $b['dimensi'] = $info[0] . '×' . $info[1];
      $kandidat[] = $b;
    }
    usort($kandidat, fn ($a, $b) => $b['ukuran'] <=> $a['ukuran']);
    return $kandidat;
  }

  public function index()
  {
    $semua = $this->pindai();

    $perKategori = [];
    foreach ($semua as $b) {
      $perKategori[$b['kategori']] ??= ['label' => $b['kategori'], 'jumlah' => 0, 'ukuran' => 0];
      $perKategori[$b['kategori']]['jumlah']++;
      $perKategori[$b['kategori']]['ukuran'] += $b['ukuran'];
    }
    $perKategori = collect($perKategori)->sortByDesc('ukuran')->values()
      ->map(fn ($k) => $k + ['ukuran_teks' => $this->formatUkuran($k['ukuran'])])->all();

    $terbesar = collect($semua)->sortByDesc('ukuran')->take(20)->values()
      ->map(fn ($b) => $b + ['ukuran_teks' => $this->formatUkuran($b['ukuran'])])->all();

    $kandidat = $this->kandidat($semua);
    $totalKandidat = array_sum(array_column($kandidat, 'ukuran'));
    $kandidatTampil = collect(array_slice($kandidat, 0, 20))
      ->map(fn ($b) => $b + ['ukuran_teks' => $this->formatUkuran($b['ukuran'])])->all();

    $totalUkuran = array_sum(array_column($semua, 'ukuran'));

    return view('content.penyimpanan.index', [
      'perKategori' => $perKategori,
      'terbesar' => $terbesar,
      'kandidat' => $kandidatTampil,
      'jumlahKandidat' => count($kandidat),
      'totalKandidatTeks' => $this->formatUkuran($totalKandidat),
      'totalBerkas' => count($semua),
      'totalUkuranTeks' => $this->formatUkuran($totalUkuran),
      'ambangTeks' => $this->formatUkuran($this->ambangKandidat),
      'maksPerJalan' => $this->maksPerJalan,
    ]);
  }

  /** Kompres ulang kandidat terbesar, maksimal per jalan. */
  public function kompresUlang()
  {
    $kandidat = array_slice($this->kandidat($this->pindai()), 0, $this->maksPerJalan);
    if ($kandidat === []) {
      return back()->with('success', 'Tidak ada foto yang perlu dikompres ulang.');
    }

    $diproses = 0;
    $dilewati = 0;
    $hemat = 0;
    foreach ($kandidat as $b) {
      $hasil = KompresGambar::kompresBerkas($b['path'], $b['maksSisi'], 82, $b['format'] ?? 'jpg');
      if ($hasil === null || strlen($hasil[0]) >= $b['ukuran']) {
        $dilewati++;
        continue;
      }
      [$isi, $ext] = $hasil;
      $pathBaru = preg_replace('/\.[^.]+$/', '.' . $ext, $b['path']);
      if ($pathBaru !== $b['path'] && File::exists($pathBaru)) {
        $dilewati++; // nama tujuan sudah dipakai berkas lain
        continue;
      }
      $sementara = $pathBaru . '.tmp-kompres';
      if (File::put($sementara, $isi) === false) {
        $dilewati++;
        continue;
      }
      File::move($sementara, $pathBaru);
      if ($pathBaru !== $b['path']) {
        $this->perbaruiRujukan($b['rel'], preg_replace('/\.[^.]+$/', '.' . $ext, $b['rel']));
        File::delete($b['path']);
      }
      $hemat += $b['ukuran'] - strlen($isi);
      $diproses++;
    }

    $pesan = "Kompres ulang selesai: {$diproses} foto dikecilkan, hemat " . $this->formatUkuran($hemat) . '.';
    if ($dilewati > 0) {
      $pesan .= " {$dilewati} berkas dilewati (hasil kompres tidak lebih kecil atau tidak bisa diproses).";
    }
    return back()->with('success', $pesan);
  }

  /**
   * Bersihkan berkas sementara yang tertinggal dan sudah tua
   * (lebih dari 1 jam): staging & paket masuk pembaruan, unduhan
   * Drive sementara, sisa .tmp. Berkas yang sedang dipakai proses
   * berjalan tidak disentuh karena umurnya masih muda.
   */
  public function bersihkanSementara()
  {
    $batas = time() - 3600;
    $dihapus = 0;
    $bebas = 0;

    $folderPembaruan = storage_path('app/pembaruan');
    if (File::isDirectory($folderPembaruan)) {
      foreach (File::directories($folderPembaruan) as $dir) {
        if (preg_match('/^staging(-pulih)?-\d{8}-\d{6}$/', basename($dir))
          && File::lastModified($dir) < $batas) {
          $bebas += $this->ukuranFolder($dir);
          File::deleteDirectory($dir);
          $dihapus++;
        }
      }
      foreach (glob($folderPembaruan . '/masuk-*.zip') ?: [] as $f) {
        if (File::lastModified($f) < $batas) {
          $bebas += File::size($f);
          File::delete($f);
          $dihapus++;
        }
      }
    }

    $folderBackup = storage_path('app/backup-data');
    if (File::isDirectory($folderBackup)) {
      foreach (glob($folderBackup . '/unduh-drive-*') ?: [] as $f) {
        if (is_file($f) && File::lastModified($f) < $batas) {
          $bebas += File::size($f);
          File::delete($f);
          $dihapus++;
        }
      }
    }

    // Sisa kerja migrasi eRapor (dump + berkas kerja) yang sudah
    // berumur lebih dari sehari — migrasi yang sedang berjalan
    // berkasnya masih muda sehingga tidak tersentuh.
    $folderMigrasi = storage_path('app/migrasi-erapor');
    if (File::isDirectory($folderMigrasi)) {
      foreach (File::files($folderMigrasi) as $f) {
        if ($f->getMTime() < time() - 86400) {
          $bebas += $f->getSize();
          File::delete($f->getPathname());
          $dihapus++;
        }
      }
    }

    foreach ($this->pindai() as $b) {
      if (preg_match('/\.tmp-(pembaruan|kompres)$/', $b['rel'])
        && File::lastModified($b['path']) < $batas) {
        $bebas += $b['ukuran'];
        File::delete($b['path']);
        $dihapus++;
      }
    }

    return back()->with('success', $dihapus === 0
      ? 'Tidak ada berkas sementara lama yang perlu dibersihkan.'
      : "Berkas sementara dibersihkan: {$dihapus} item, bebas " . $this->formatUkuran($bebas) . '.');
  }

  /**
   * Perbarui rujukan path foto di database sesudah ekstensinya
   * berubah (mis. .png -> .jpg / .webp). Nilai di database adalah
   * path relatif disk public (tanpa awalan 'public/').
   */
  private function perbaruiRujukan(string $relLama, string $relBaru): void
  {
    $lama = preg_replace('#^public/#', '', $relLama);
    $baru = preg_replace('#^public/#', '', $relBaru);
    $peta = [
      ['tabel_siswa', 'photo'],
      ['tabel_ptk', 'photo'],
      ['users', 'profile_photo_path'],
      ['tabel_web_sekolah', 'foto_hero'],
      ['tabel_web_berita', 'foto'],
      ['tabel_web_galeri', 'foto'],
      ['tabel_formulir', 'banner_image'],
    ];
    foreach ($peta as [$tabel, $kolom]) {
      try {
        DB::table($tabel)->where($kolom, $lama)->update([$kolom => $baru]);
      } catch (\Throwable $e) {
        // Tabel/kolom mungkin tidak ada di pemasangan lain; abaikan.
      }
    }
  }

  private function ukuranFolder(string $dir): int
  {
    $total = 0;
    foreach (File::allFiles($dir) as $f) {
      $total += $f->getSize();
    }
    return $total;
  }
}
