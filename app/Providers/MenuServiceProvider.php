<?php

namespace App\Providers;

use App\Models\Rombel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class MenuServiceProvider extends ServiceProvider
{
  /** Menu hasil hitung permintaan ini (composer '*' berjalan per view). */
  private ?array $menuDataCache = null;

  private ?string $menuDataKunci = null;

  private $semesterMenuCache = false;

  private array $ptkIdsMenuCache = [];

  public function register(): void
  {
    //
  }

  public function boot(): void
  {
    View::composer('*', function ($view) {
      // Optimasi 2026-12-12: composer '*' dipanggil untuk SETIAP
      // view yang dirender (layout, partial, komponen), padahal
      // menu hanya bergantung pada pengguna + semester sesi.
      // Hitung sekali per permintaan, pakai ulang sesudahnya.
      $kunci = (Auth::id() ?? 0) . '|' . (Session::get('semester_id') ?? '');
      if ($this->menuDataCache !== null && $this->menuDataKunci === $kunci) {
        $view->with('menuData', $this->menuDataCache);

        return;
      }
      $verticalMenuData   = json_decode(file_get_contents(base_path('resources/menu/verticalMenu.json')));
      $horizontalMenuData = json_decode(file_get_contents(base_path('resources/menu/horizontalMenu.json')));

      if (Auth::check() && Auth::user()->orangTuaMurni()) {
        // Akun orang tua murni (pantau Poin Siswa anaknya):
        // menunya hanya pantauan anak, tanpa menu modul lain.
        $menuOrangTua = [(object) [
          'icon' => 'menu-icon icon-base ri ri-parent-line',
          'name' => 'Pantau Anak',
          'slug' => 'pantau-anak.index',
          'url' => '/pantau-anak',
        ]];
        $verticalMenuData->menu = $menuOrangTua;
        $horizontalMenuData->menu = $menuOrangTua;
      } elseif (Auth::check()) {
        // Filter menu berdasarkan fitur DAN role, termasuk submenu (rekursif)
        $verticalMenuData->menu   = $this->filterMenu($verticalMenuData->menu);
        $horizontalMenuData->menu = $this->filterMenu($horizontalMenuData->menu);

        // Menu Dokumen Kelulusan (SKHU/SKL) hanya untuk Guru yang
        // menjadi wali kelas tingkat AKHIR di semester kelulusan;
        // Guru lain tidak memerlukannya (dan halamannya memang
        // kosong baginya). Peran lain tidak disentuh.
        $user = Auth::user();
        if (
          $user->hasRole('Guru')
          && !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])
          && !$this->guruPunyaKelasAkhir($user)
        ) {
          $verticalMenuData->menu   = $this->cabutMenuKelulusan($verticalMenuData->menu);
          $horizontalMenuData->menu = $this->cabutMenuKelulusan($horizontalMenuData->menu);
        }

        // Menu Nilai Ekskul hanya untuk Guru/Pembina Ekskul yang
        // benar-benar berkaitan dengan ekskul semester ini: pembina
        // kelas ekskul, atau wali kelas yang rombelnya punya peserta
        // ekskul (Perbaikan eRapor #29). Guru lain tidak memerlukannya.
        if (
          $user->hasAnyRole(['Guru', 'Pembina Ekskul'])
          && !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])
          && !$this->guruBerkaitanEkskul($user)
        ) {
          $verticalMenuData->menu   = $this->cabutMenuNilaiEkskul($verticalMenuData->menu);
          $horizontalMenuData->menu = $this->cabutMenuNilaiEkskul($horizontalMenuData->menu);
        }

        // Pintasan guru & staf (perintah pemilik 2026-12-09):
        // item Data Siswa mandiri di atas grup Wali Kelas untuk
        // peran yang boleh membuka halaman siswa tetapi tidak
        // punya pintu Data Master (Guru, Kepala Sekolah,
        // Bendahara — Admin/Operator memakai menu Data Master),
        // lalu grup Wali Kelas yang datar (tidak per rombel).
        // Data Siswa TIDAK di dalam grup — halamannya terbuka
        // untuk dilihat semua guru/staf sekolahnya; mengubah
        // hanya boleh wali kelas pada rombelnya (penjaga di
        // SiswaController).
        $pintasan = [];
        if (
          $user->hasAnyRole(['Guru', 'Kepala Sekolah', 'Bendahara', 'Pustakawan'])
          && !$user->hasAnyRole(['Admin', 'Operator Sekolah'])
        ) {
          $pintasan[] = (object) [
            'icon' => 'menu-icon icon-base ri ri-team-line',
            'name' => 'Data Siswa',
            'slug' => 'siswa',
            'url' => '/siswa',
          ];
        }
        if ($user->hasRole('Guru') && $user->ptk) {
          $semesterId = Session::get('semester_id');
          if ($semesterId) {
            // Grup Wali Kelas TIDAK per rombel (perintah pemilik
            // 2026-12-09): pilihan rombelnya ada di halaman
            // tujuannya masing-masing — Presensi, Rekap Presensi,
            // dan Rapor Kelas memang sudah membatasi pilihan
            // rombel guru ke rombel yang ia wali kelasi.
            $punyaRombelWali = Rombel::where('ptk_id', $user->ptk->id)
              ->where('semester_id', $semesterId)
              ->exists();
            if ($punyaRombelWali) {
              $pintasan = array_merge($pintasan, $this->menuGrupWaliKelas());
            }
          }
        }
        if ($pintasan !== []) {
          $verticalMenuData->menu   = $this->sisipkanPintasan($verticalMenuData->menu, $pintasan);
          $horizontalMenuData->menu = $this->sisipkanPintasan($horizontalMenuData->menu, $pintasan);
        }

        // Tanda wali kelas Poin Siswa (pilihan pemilik
        // 2026-12-20): lencana angka pada menu Poin Siswa
        // berisi jumlah siswa rombel waliannya yang poin
        // pelanggarannya sudah mencapai batas tindak
        // lanjut pertama. Hanya wali kelas rombel itu;
        // peran lain tidak melihatnya, dan angkanya
        // berkurang sendiri bila poin siswa turun.
        $tandaPoin = $this->tandaPoinWaliKelas($user);
        if ($tandaPoin !== null) {
          $verticalMenuData->menu   = $this->pasangTandaPoin($verticalMenuData->menu, $tandaPoin);
          $horizontalMenuData->menu = $this->pasangTandaPoin($horizontalMenuData->menu, $tandaPoin);
        }

        // Menu Rapor Kelas & Leger Rapor hanya untuk Guru yang
        // benar-benar wali kelas di semester aktif (leger pun
        // halamannya hanya melayani rombel wali sendiri), dan
        // Nilai Kokurikuler
        // hanya untuk Guru yang mengoordinasikan kelompok
        // kokurikuler semester ini (perintah pemilik 2026-12-09):
        // bagi guru lain kedua halaman itu selalu kosong. Peran
        // pemantau (Admin/Operator/Kepala Sekolah) tidak disentuh.
        if (
          $user->hasRole('Guru')
          && !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah'])
        ) {
          $cabut = [];
          // Satu tempat saja (perintah pemilik 2026-12-12):
          // wali kelas memakai Rapor Kelas di grup Wali Kelas
          // dan leger dari tombol di halaman Rapor Kelas,
          // jadi item dasarnya di grup eRapor dicabut; guru
          // bukan wali memang tidak mendapat keduanya.
          $cabut[] = 'rapor.kelas';
          $cabut[] = 'rapor.leger';
          if (!$this->guruKoordinatorKoku($user)) {
            $cabut[] = 'rapor.koku.nilai';
          }
          if ($cabut !== []) {
            $verticalMenuData->menu   = $this->cabutMenuSlug($verticalMenuData->menu, $cabut);
            $horizontalMenuData->menu = $this->cabutMenuSlug($horizontalMenuData->menu, $cabut);
          }
        }

      }

      $this->menuDataCache = [$verticalMenuData, $horizontalMenuData];
      $this->menuDataKunci = $kunci;
      $view->with('menuData', $this->menuDataCache);
    });
  }

  /**
   * Filter menu berdasarkan fitur sekolah & role user.
   * Menangani menuHeader (hilangkan header jika section-nya kosong)
   * dan submenu (filter rekursif).
   */
  private function filterMenu(array $menu): array
  {
    $user = Auth::user();

    // 1. Kelompokkan item menjadi section berdasarkan menuHeader
    $sections = [];
    foreach ($menu as $item) {
      if (isset($item->menuHeader)) {
        $sections[] = ['header' => $item, 'items' => []];
      } else {
        if (empty($sections)) {
          $sections[] = ['header' => null, 'items' => []];
        }
        $sections[count($sections) - 1]['items'][] = $item;
      }
    }

    // 2. Filter tiap item dalam section
    $menuBaru = [];

    foreach ($sections as $section) {
      $filteredItems = array_values(array_filter($section['items'], function ($item) use ($user) {
        return $this->isMenuAllowed($item, $user);
      }));

      // Filter submenu secara rekursif untuk item yang lolos
      foreach ($filteredItems as $item) {
        if (isset($item->submenu) && is_array($item->submenu)) {
          $item->submenu = $this->filterMenu($item->submenu);
        }
      }

      // Kalau section punya header tapi semua isinya hilang, sembunyikan headernya juga
      if ($section['header'] && empty($filteredItems)) {
        continue;
      }

      if ($section['header']) {
        $menuBaru[] = $section['header'];
      }

      $menuBaru = array_merge($menuBaru, $filteredItems);
    }

    return $menuBaru;
  }

  /**
   * Cek apakah satu item menu boleh ditampilkan untuk user saat ini,
   * berdasarkan kombinasi fitur (per sekolah) dan role.
   */
  private function isMenuAllowed(object $item, $user): bool
  {
    // Cek fitur
    if (isset($item->fitur) && !\App\Helpers\FiturHelper::punya($item->fitur)) {
      return false;
    }

    // Cek role
    if (isset($item->roles) && (!$user || !$user->hasAnyRole($item->roles))) {
      return false;
    }

    return true;
  }

  /**
   * Jumlah siswa rombel walian pengguna yang poin
   * pelanggarannya semester sesi mencapai batas tindak
   * lanjut pertama sekolahnya, beserta rombel tujuannya
   * bila hanya satu. Null bila bukan wali kelas, fitur
   * mati, tabel belum termigrasi, atau tidak ada siswa
   * yang melewati batas.
   *
   * @return ?array{jumlah: int, rombel_id: ?int, semester_id: int}
   */
  private function tandaPoinWaliKelas($user): ?array
  {
    if (!$user->hasRole('Guru') || !$user->ptk) {
      return null;
    }
    if (!\Illuminate\Support\Facades\Schema::hasTable('poin_catatan')) {
      return null;
    }
    if (!\App\Helpers\FiturHelper::punya('sistem-point')) {
      return null;
    }

    $semesterId = Session::get('semester_id');
    if (!$semesterId) {
      return null;
    }

    $rombelIds = Rombel::where('ptk_id', $user->ptk->id)
      ->where('semester_id', $semesterId)
      ->pluck('id')->all();
    if ($rombelIds === []) {
      return null;
    }

    $sekolahId = (int) $user->ptk->sekolah_id;
    $batas = \App\Models\PoinPengaturan::where('sekolah_id', $sekolahId)
      ->value('batas_wali_kelas');
    $batas = $batas !== null ? (int) $batas : 50;

    // Siswa yang sudah keluar tidak dihitung, walaupun
    // baris anggota rombelnya masih ada (saringan yang
    // sama dengan rekap Poin Siswa).
    $siswaIds = \App\Models\RombelAnggota::with('siswa.registrasiTerbaru')
      ->where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->whereIn('rombel_id', $rombelIds)
      ->get()
      ->filter(function ($a) {
        $status = $a->siswa?->registrasiTerbaru?->status;

        return $a->siswa !== null && ($status === null || $status === 'aktif');
      })
      ->pluck('siswa_id')->unique()->all();
    if ($siswaIds === []) {
      return null;
    }

    $jumlah = \App\Models\PoinCatatan::where('sekolah_id', $sekolahId)
      ->where('semester_id', $semesterId)
      ->where('kategori', 'pelanggaran')
      ->whereIn('siswa_id', $siswaIds)
      ->selectRaw('siswa_id, SUM(poin) as jumlah')
      ->groupBy('siswa_id')
      ->havingRaw('SUM(poin) >= ?', [$batas])
      ->get()
      ->count();
    if ($jumlah === 0) {
      return null;
    }

    return [
      'jumlah' => $jumlah,
      'rombel_id' => count($rombelIds) === 1 ? (int) $rombelIds[0] : null,
      'semester_id' => (int) $semesterId,
    ];
  }

  /** Pasang lencana tanda poin pada item menu Poin Siswa. */
  private function pasangTandaPoin(array $menu, array $tanda): array
  {
    foreach ($menu as $item) {
      if (($item->slug ?? '') === 'poin-siswa.index') {
        $item->badge = ['danger', (string) $tanda['jumlah']];
        if ($tanda['rombel_id']) {
          $item->url = '/poin-siswa?semester_id=' . $tanda['semester_id']
            . '&rombel_id=' . $tanda['rombel_id'];
        }
      }
      if (isset($item->submenu) && is_array($item->submenu)) {
        $item->submenu = $this->pasangTandaPoin($item->submenu, $tanda);
      }
    }

    return $menu;
  }

  /** Sisipkan pintasan guru tepat di bawah item pertama (Home). */
  private function sisipkanPintasan(array $menu, array $pintasan): array
  {
    if (!empty($menu) && !isset($menu[0]->menuHeader)) {
      $pertama = array_shift($menu);
      return array_merge([$pertama], $pintasan, $menu);
    }

    return array_merge($pintasan, $menu);
  }

  /**
   * Grup Wali Kelas: satu kepala grup + tiga menu datar
   * (Presensi, Rekap Presensi, Rapor Kelas). Pilihan rombel
   * ada di halaman tujuannya, bukan di menu.
   */
  private function menuGrupWaliKelas(): array
  {
    return [
      (object) ['menuHeader' => 'Wali Kelas'],
      (object) [
        'icon' => 'menu-icon icon-base ri ri-calendar-check-line',
        'name' => 'Presensi',
        'slug' => 'presensi.index',
        'url' => '/presensi',
        'url_check' => '/presensi',
      ],
      (object) [
        'icon' => 'menu-icon icon-base ri ri-file-list-3-line',
        'name' => 'Rekap Presensi',
        'slug' => 'presensi.rekap',
        'url' => '/presensi/rekap',
        'url_check' => '/presensi/rekap',
      ],
      (object) [
        'icon' => 'menu-icon icon-base ri ri-book-open-line',
        'name' => 'Rapor Kelas',
        // Slug ganda: halaman leger (rapor.leger.*) ikut
        // menyorot menu ini, karena leger kini hanya dibuka
        // dari tombol di halaman Rapor Kelas.
        'slug' => ['rapor.kelas', 'rapor.leger'],
        'url' => '/rapor/kelas',
        'url_check' => '/rapor/kelas',
        'pintasan_wali' => true,
      ],
    ];
  }

  /** Apakah Guru ini wali kelas tingkat akhir pada semester kelulusan? */
  private function guruPunyaKelasAkhir($user): bool
  {
    if (!$user->ptk) {
      return false;
    }

    $sekolah = \App\Models\Sekolah::find($user->ptk->sekolah_id);
    if (!$sekolah) {
      return false;
    }

    $tingkatAkhir = [
      'SD'  => 6,
      'SMP' => 9,
      'SMA' => 12,
      'SMK' => 12,
    ][strtoupper($sekolah->jenjang ?? '')] ?? null;

    if ($tingkatAkhir === null) {
      return false;
    }

    // Kelas akhir dinilai pada DUA semester kerja guru: semester
    // kelulusan (dokumen yang sedang difinalisasi — saat sesi
    // Ganjil itu kelas akhir tahun lalu) dan semester sesi saat
    // ini (kelas akhir yang sedang ia bina menuju kelulusan).
    // Wali kelas salah satu di antaranya memang mengurus
    // SKHU/SKL, jadi menunya tampil.
    $semesterIds = array_unique(array_filter([
      (int) \App\Models\Semester::smtIdKelulusan(),
      (int) Session::get('semester_id'),
    ]));

    return Rombel::where('ptk_id', $user->ptk->id)
      ->whereIn('semester_id', $semesterIds)
      ->where('tingkat', $tingkatAkhir)
      ->exists();
  }

  /**
   * Buang item SKHU/SKL (slug skhu/skl) dari menu, termasuk induk
   * yang submenunya menjadi kosong dan header section yang
   * kehilangan seluruh isinya.
   */
  private function cabutMenuKelulusan(array $menu): array
  {
    $menu = array_values(array_filter(
      $menu,
      fn($item) => !in_array($item->slug ?? '', ['skhu', 'skl'], true)
    ));

    foreach ($menu as $item) {
      if (isset($item->submenu) && is_array($item->submenu)) {
        $item->submenu = $this->cabutMenuKelulusan($item->submenu);
      }
    }

    // Induk tanpa url yang submenunya kosong ikut dibuang
    $menu = array_values(array_filter(
      $menu,
      fn($item) => !(isset($item->submenu) && is_array($item->submenu)
        && empty($item->submenu) && empty($item->url))
    ));

    // Header yang section-nya kosong ikut dibuang
    $hasil = [];
    $total = count($menu);
    foreach ($menu as $i => $item) {
      if (isset($item->menuHeader)) {
        $berikut = $menu[$i + 1] ?? null;
        if ($berikut === null || isset($berikut->menuHeader)) {
          continue;
        }
      }
      $hasil[] = $item;
    }

    return $hasil;
  }

  /**
   * Apakah Guru/Pembina ini berkaitan dengan ekskul semester aktif:
   * membina minimal satu kelas ekskul, atau menjadi wali kelas dari
   * rombel yang siswanya mengikuti kelas ekskul semester ini?
   */
  private function guruBerkaitanEkskul($user): bool
  {
    if (!$user->ptk) {
      return false;
    }

    $semester = \App\Models\Semester::sessionSemester()
      ?? \App\Models\Semester::where('is_active', true)->first()
      ?? \App\Models\Semester::orderByDesc('id')->first();
    if (!$semester) {
      return false;
    }

    $ptkId = $user->ptk->id;
    if (\App\Models\RaporKelasEkskul::where('pembina_ptk_id', $ptkId)
      ->where('semester_id', $semester->id)->exists()) {
      return true;
    }

    $rombelIds = Rombel::where('ptk_id', $ptkId)
      ->where('semester_id', $semester->id)
      ->pluck('id')->all();
    if ($rombelIds === []) {
      return false;
    }

    return \App\Models\RaporKelasEkskul::where('semester_id', $semester->id)
      ->whereHas('peserta.anggotaRombel', fn ($q) => $q->whereIn('rombel_id', $rombelIds))
      ->exists();
  }

  /**
   * Buang item Nilai Ekskul (slug rapor.ekskul.nilai) dari menu,
   * termasuk header section yang kehilangan seluruh isinya.
   * Pola yang sama dengan cabutMenuKelulusan.
   */
  private function cabutMenuNilaiEkskul(array $menu): array
  {
    $menu = array_values(array_filter(
      $menu,
      fn ($item) => ($item->slug ?? '') !== 'rapor.ekskul.nilai'
    ));

    foreach ($menu as $item) {
      if (isset($item->submenu) && is_array($item->submenu)) {
        $item->submenu = $this->cabutMenuNilaiEkskul($item->submenu);
      }
    }

    $menu = array_values(array_filter(
      $menu,
      fn ($item) => !(isset($item->submenu) && is_array($item->submenu)
        && empty($item->submenu) && empty($item->url))
    ));

    $hasil = [];
    foreach ($menu as $i => $item) {
      if (isset($item->menuHeader)) {
        $berikut = $menu[$i + 1] ?? null;
        if ($berikut === null || isset($berikut->menuHeader)) {
          continue;
        }
      }
      $hasil[] = $item;
    }

    return $hasil;
  }

  /** Semester kerja untuk saringan menu: sesi, lalu yang aktif, lalu terbaru. */
  private function semesterMenu(): ?\App\Models\Semester
  {
    if ($this->semesterMenuCache === false) {
      $this->semesterMenuCache = \App\Models\Semester::sessionSemester()
        ?? \App\Models\Semester::where('is_active', true)->first()
        ?? \App\Models\Semester::orderByDesc('id')->first();
    }

    return $this->semesterMenuCache;
  }

  /** Id seluruh PTK milik user (bisa lebih dari satu sekolah). */
  private function ptkIdsMenu($user): array
  {
    return $this->ptkIdsMenuCache[$user->id]
      ??= \App\Models\Ptk::where('user_id', $user->id)->pluck('id')->all();
  }

  /** Apakah Guru ini wali kelas minimal satu rombel di semester aktif? */
  private function guruAdalahWaliKelas($user): bool
  {
    $semester = $this->semesterMenu();
    $ptkIds = $this->ptkIdsMenu($user);
    if (!$semester || $ptkIds === []) {
      return false;
    }

    return Rombel::whereIn('ptk_id', $ptkIds)
      ->where('semester_id', $semester->id)
      ->exists();
  }

  /** Apakah Guru ini mengoordinasikan minimal satu kelompok kokurikuler di semester aktif? */
  private function guruKoordinatorKoku($user): bool
  {
    $semester = $this->semesterMenu();
    $ptkIds = $this->ptkIdsMenu($user);
    if (!$semester || $ptkIds === []) {
      return false;
    }

    return \App\Models\RaporKokuKelompok::whereIn('koordinator_ptk_id', $ptkIds)
      ->where('semester_id', $semester->id)
      ->exists();
  }

  /**
   * Buang item-item menu berdasarkan slug (dipakai saringan
   * Rapor Kelas & Nilai Kokurikuler), termasuk induk yang
   * submenunya menjadi kosong dan header section yang
   * kehilangan seluruh isinya. Pola yang sama dengan
   * cabutMenuKelulusan/cabutMenuNilaiEkskul.
   */
  private function cabutMenuSlug(array $menu, array $slugs): array
  {
    $menu = array_values(array_filter($menu, function ($item) use ($slugs) {
      if (!empty($item->pintasan_wali)) {
        return true;
      }
      $slugItem = $item->slug ?? '';
      $slugItem = is_array($slugItem) ? $slugItem : [$slugItem];
      return array_intersect($slugItem, $slugs) === [];
    }));

    foreach ($menu as $item) {
      if (isset($item->submenu) && is_array($item->submenu)) {
        $item->submenu = $this->cabutMenuSlug($item->submenu, $slugs);
      }
    }

    $menu = array_values(array_filter(
      $menu,
      fn ($item) => !(isset($item->submenu) && is_array($item->submenu)
        && empty($item->submenu) && empty($item->url))
    ));

    $hasil = [];
    foreach ($menu as $i => $item) {
      if (isset($item->menuHeader)) {
        $berikut = $menu[$i + 1] ?? null;
        if ($berikut === null || isset($berikut->menuHeader)) {
          continue;
        }
      }
      $hasil[] = $item;
    }

    return $hasil;
  }

}
