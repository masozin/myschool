<?php

namespace App\Http\Controllers;

use App\Models\Ptk;
use App\Models\Siswa;
use App\Models\Rombel;
use App\Models\Sekolah;
use App\Models\SekolahLogo;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\RombelAnggota;
use App\Models\Semester;
use App\Support\InfoHariIni;

class DashboardController extends Controller
{
  /**
   * Definisi baku yang dipakai SELURUH angka di dashboard (dan disamakan
   * dengan Kartu Pelajar, Data Periodik, pivot, dan Web Sekolah):
   *
   * - Siswa aktif  : registrasi TERBARU siswa berstatus 'aktif'
   *                  (bukan sembarang registrasi aktif — registrasi lama
   *                  yang sudah tergantikan tidak ikut dihitung).
   * - PTK aktif    : tabel_ptk.status = 'aktif' (pensiun / tidak aktif
   *                  tidak ikut dihitung).
   * - Guru         : PTK aktif berjabatan 'Kepala Sekolah' atau
   *                  'Guru'.
   * - Tendik       : PTK aktif yang jabatannya bukan keduanya,
   *                  termasuk jabatan kosong — supaya Guru + Tendik
   *                  selalu sama dengan Total PTK.
   * - Pembina Ekskul: jabatan 'Pembina Ekskul' (pelatih dari luar
   *                  sekolah) TIDAK dihitung sebagai PTK pada rekap —
   *                  dikeluarkan dari Total/Guru/Tendik di queryPtkAktif.
   * - Rombel       : rombel pada semester sesi; bila sesi belum memilih
   *                  semester, dipakai semester aktif.
   */

  /** Query siswa aktif menurut definisi baku; $sekolahId null = semua sekolah. */
  private function querySiswaAktif(?int $sekolahId)
  {
    return Siswa::whereHas('registrasiTerbaru', function ($q) use ($sekolahId) {
      $q->where('status', 'aktif')
        ->when($sekolahId, fn($qq) => $qq->where('sekolah_id', $sekolahId));
    });
  }

  /** Query PTK aktif menurut definisi baku; $sekolahId null = semua sekolah. */
  private function queryPtkAktif(?int $sekolahId)
  {
    return Ptk::where('status', 'aktif')
      ->where(fn($q) => $q->where('jabatan', '!=', 'Pembina Ekskul')->orWhereNull('jabatan'))
      ->when($sekolahId, fn($q) => $q->where('sekolah_id', $sekolahId));
  }

  public function index()
  {
    $user = Auth::user();
    $isAdmin = $user->hasRole('Admin'); // sesuaikan dengan implementasi role di project Anda
    $ptk = Ptk::where('user_id', $user->id)->first();

    // Riwayat login hanya untuk Operator Sekolah dan Kepala
    // Sekolah (keputusan pemilik 2026-12-12) — peran lain,
    // termasuk Admin, tidak melihatnya di dashboard.
    $bolehLihatRiwayatLogin = $user->hasAnyRole(['Operator Sekolah', 'Kepala Sekolah']);
    $data = compact('user', 'ptk', 'isAdmin', 'bolehLihatRiwayatLogin');

    // Info hari ini — kaldik & ulang tahun PTK, aturan bersama
    // dengan aplikasi mobile (App\Support\InfoHariIni).
    // Agenda umum + agenda khusus sekolah pengguna; Admin
    // tanpa sekolah melihat agenda umum saja.
    $data['kaldikHariIni'] = InfoHariIni::kaldikPada(
      now(),
      $isAdmin ? null : ($ptk?->sekolah_id ? (int) $ptk->sekolah_id : null)
    );
    $data['ultahHariIni'] = InfoHariIni::ulangTahunPada(
      now(),
      $isAdmin ? null : $ptk?->sekolah_id
    );
    $data['ultahSaya'] = $ptk
      ? $data['ultahHariIni']->contains('id', $ptk->id)
      : false;
    $data['ucapanSaya'] = $data['ultahSaya'] && $ptk
      ? InfoHariIni::ucapanUntuk($ptk, now())
      : null;

    // Semester tampilan: pilihan sesi, cadangan semester aktif.
    $semesterAktifId = Semester::where('is_active', true)->value('id');
    $semesterId = session('semester_id') ?: $semesterAktifId;
    $data['semesterId'] = $semesterId;

    if ($isAdmin) {
      // Statistik global untuk admin — definisi baku yang sama.
      $data['jumlahSekolah']  = Sekolah::count();
      $data['jumlahSiswa']    = $this->querySiswaAktif(null)->count();
      $data['jumlahRombel']   = Rombel::when(
        $semesterId,
        fn($q) => $q->where('semester_id', $semesterId)
      )->count();

      // Satu query agregat untuk tiga kartu PTK (optimasi 2026-12-12).
      $hitungPtk = $this->queryPtkAktif(null)->selectRaw(
        "count(*) as jml_total, "
        . "sum(case when jabatan in ('Kepala Sekolah', 'Guru') then 1 else 0 end) as jml_guru, "
        . "sum(case when jabatan is null or jabatan not in ('Kepala Sekolah', 'Guru', 'Pembina Ekskul') then 1 else 0 end) as jml_tendik"
      )->first();
      $data['jumlahPtk']    = (int) ($hitungPtk->jml_total ?? 0);
      $data['jumlahGuru']   = (int) ($hitungPtk->jml_guru ?? 0);
      $data['jumlahTendik'] = (int) ($hitungPtk->jml_tendik ?? 0);

      // Breakdown sekolah per jenjang (untuk chart)
      $data['sekolahPerJenjang'] = Sekolah::selectRaw('jenjang, count(*) as total')
        ->groupBy('jenjang')
        ->pluck('total', 'jenjang');

      if ($bolehLihatRiwayatLogin) {
        $data['riwayatLogin'] = User::with('ptk.sekolah')
          ->whereNotNull('last_login_at')
          ->latest('last_login_at')
          ->take(10)
          ->get();
      }
    } else {
      // Data spesifik sekolah untuk operator/kepala sekolah
      $sekolah = $user->ptk?->sekolah ?? null;
      $sekolahId = $sekolah?->id;

      if ($bolehLihatRiwayatLogin) {
        $data['riwayatLogin'] = User::with('ptk')
          ->whereHas('ptk', fn($q) => $q->where('sekolah_id', $sekolahId))
          ->whereNotNull('last_login_at')
          ->latest('last_login_at')
          ->take(10)
          ->get();
      }

      if ($sekolah) {
        $data['sekolah']         = $sekolah;
        $data['sekolahDetail']   = $sekolah->detailTerbaru;

        // Satu query agregat: total + per jenis kelamin (optimasi 2026-12-12).
        $hitungSiswa = $this->querySiswaAktif($sekolahId)->selectRaw(
          "count(*) as jml_total, "
          . "sum(case when jenis_kelamin = 'L' then 1 else 0 end) as jml_laki, "
          . "sum(case when jenis_kelamin = 'P' then 1 else 0 end) as jml_perempuan"
        )->first();
        $data['jumlahSiswa'] = (int) ($hitungSiswa->jml_total ?? 0);

        $data['jumlahRombel']    = $sekolah->rombel()
          ->when($semesterId, fn($q) => $q->where('semester_id', $semesterId))
          ->count();

        $hitungPtk = $this->queryPtkAktif($sekolahId)->selectRaw(
          "sum(case when jabatan in ('Kepala Sekolah', 'Guru') then 1 else 0 end) as jml_guru, "
          . "sum(case when jabatan is null or jabatan not in ('Kepala Sekolah', 'Guru', 'Pembina Ekskul') then 1 else 0 end) as jml_tendik"
        )->first();
        $data['jumlahGuru']   = (int) ($hitungPtk->jml_guru ?? 0);
        $data['jumlahTendik'] = (int) ($hitungPtk->jml_tendik ?? 0);

        // Siswa per jenis kelamin — dari himpunan siswa aktif yang SAMA
        // dengan kartu Siswa Aktif, supaya L + P selalu = Siswa Aktif.
        $data['siswaLaki']      = (int) ($hitungSiswa->jml_laki ?? 0);
        $data['siswaPerempuan'] = (int) ($hitungSiswa->jml_perempuan ?? 0);

        // Logo sekolah (tipe baku SekolahLogo — dulu tertulis
        // 'logo' sehingga tidak pernah ketemu dan dashboard
        // selalu menampilkan ikon).
        $data['logo']            = $sekolah->aset(SekolahLogo::TIPE_LOGO_SEKOLAH);
        // URL logo lewat symlink public/storage (asset 'storage/…')
        // — pilihan pemilik: lebih ringan karena web server yang
        // menyerahkan berkasnya langsung tanpa membangkitkan
        // Laravel. Syaratnya symlink ada: lokal `php artisan
        // storage:link`, di hosting dibuat sekali lewat kode PHP.
        // (Rute /logo/lihat dipertahankan sebagai cadangan untuk
        // pemasangan tanpa symlink.)
        $data['logoUrl']         = $data['logo']?->url;

        // Alamat web sekolah untuk kartu dashboard: web publik
        // dari fitur Web Sekolah (aktif + fitur sekolahnya aktif)
        // didahulukan; cadangan: kolom site di detail sekolah.
        $web = $sekolah->webSekolah;
        $site = $data['sekolahDetail']?->site;
        if ($web && $web->tampilPublik()) {
          $data['alamatWeb'] = route('web-sekolah.tampil', $web->slug);
          $data['teksWeb']   = $data['alamatWeb'];
        } elseif ($site) {
          $data['teksWeb']   = $site;
          $data['alamatWeb'] = str_starts_with($site, 'http') ? $site : 'https://' . $site;
        } else {
          $data['alamatWeb'] = null;
          $data['teksWeb']   = null;
        }

        // Statistik penyebaran gender per tingkat: anggota rombel pada
        // semester tampilan, SELALU hanya siswa aktif menurut definisi
        // baku (registrasi terbaru aktif di sekolah ini) — tidak lagi
        // bergantung pada apakah semester sesi = semester aktif.
        // Satu siswa dihitung paling banyak satu kali per tingkat.
        $anggotaAktif = RombelAnggota::with(['siswa:id,jenis_kelamin', 'rombel:id,tingkat,sekolah_id,semester_id'])
          ->whereHas('siswa.registrasiTerbaru', function ($q) use ($sekolahId) {
            $q->where('status', 'aktif')->where('sekolah_id', $sekolahId);
          })
          ->whereHas('rombel', function ($q) use ($sekolahId, $semesterId) {
            $q->where('sekolah_id', $sekolahId)
              ->when($semesterId, fn($qq) => $qq->where('semester_id', $semesterId));
          })
          ->get();

        $statistikTingkat = [];
        $sudahDihitung = [];
        foreach ($anggotaAktif as $a) {
          if (!$a->rombel || !$a->siswa) continue;
          $tingkat = $a->rombel->tingkat;
          $kunci = $tingkat . ':' . $a->siswa_id;
          if (isset($sudahDihitung[$kunci])) continue;
          $sudahDihitung[$kunci] = true;

          $jk = $a->siswa->jenis_kelamin ?? null;

          if (!isset($statistikTingkat[$tingkat])) {
            $statistikTingkat[$tingkat] = ['tingkat' => $tingkat, 'L' => 0, 'P' => 0];
          }
          if ($jk === 'L') $statistikTingkat[$tingkat]['L']++;
          elseif ($jk === 'P') $statistikTingkat[$tingkat]['P']++;
        }
        ksort($statistikTingkat);
        $data['statistikTingkat'] = $statistikTingkat;
      } else {
        $data['sekolah'] = null;
      }
    }

    return view('content.dashboard', $data);
  }
}
