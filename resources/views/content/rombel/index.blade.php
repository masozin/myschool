@extends('layouts/layoutMaster')

@section('title', 'Data Rombel')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/animate-css/animate.scss', 'resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/@form-validation/form-validation.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/chartjs/chartjs.js', 'resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/@form-validation/popular.js', 'resources/assets/vendor/libs/@form-validation/bootstrap5.js', 'resources/assets/vendor/libs/@form-validation/auto-focus.js'])
@endsection

@section('page-style')
  <style>
    .anggota-tabel-bungkus { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    #tabel_anggota_rombel td, #tabel_anggota_rombel th { vertical-align: middle; }
    .anggota-petunjuk-geser { display: none; }

    /* Kolom centang, #, dan Siswa dibekukan seperti Leger: tetap
       terlihat saat tabel anggota digeser mendatar. Lebar ketiga
       kolom tetap agar posisi bekunya pas; latar solid mengikuti
       kartu agar tema terang/gelap tetap benar. */
    .anggota-tabel-bungkus .kolom-centang { position: sticky; left: 0; z-index: 2; width: 2.75rem; min-width: 2.75rem; max-width: 2.75rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); }
    .anggota-tabel-bungkus .kolom-nomor { position: sticky; left: 2.75rem; z-index: 2; width: 2.75rem; min-width: 2.75rem; max-width: 2.75rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); }
    .anggota-tabel-bungkus .kolom-siswa { position: sticky; left: 5.5rem; z-index: 2; min-width: 13rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .anggota-tabel-bungkus thead .kolom-centang, .anggota-tabel-bungkus thead .kolom-nomor, .anggota-tabel-bungkus thead .kolom-siswa { z-index: 3; }

    @media (max-width: 767.98px) {
      /* Layar sempit: tabel digeser mendatar dengan lebar kolom
         yang wajar, bukan dipaksa muat. */
      #tabel_anggota_rombel { min-width: 640px; }
      .anggota-petunjuk-geser { display: block; }
    }
  </style>
@endsection

@section('content')

  {{-- =========================================================== --}}
  {{-- VIEW 1: DAFTAR ROMBEL (tabel biasa + AJAX)                  --}}
  {{-- =========================================================== --}}
  <div id="view-rombel">
    {{-- Info header --}}
    <div class="row mb-4 g-4">
      <div class="col-12 col-md-8">
        <div class="card h-100">
          <div class="card-body d-flex align-items-center gap-4 py-4">
            <div class="avatar avatar-xl flex-shrink-0">
              <span class="avatar-initial rounded-circle bg-label-primary">
                <i class="icon-base ri ri-group-line ri-28px"></i>
              </span>
            </div>
            <div>
              <h4 class="mb-1">Data Rombel</h4>
              <div class="d-flex gap-4 flex-wrap">
                <span class="text-muted"><i class="icon-base ri ri-stack-line me-1"></i>Jenjang
                  {{ strtoupper($sekolah->jenjang) }}</span>
                <span class="text-muted"><i class="icon-base ri ri-layout-grid-line me-1"></i><span
                    id="info-jumlah-rombel">0</span> Rombel</span>
                <span class="text-muted"><i class="icon-base ri ri-user-line me-1"></i><span
                    id="info-total-siswa">0</span> Siswa</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4 d-none d-md-block">
        <div class="card h-100">
          <div class="card-body py-4">
            <div style="position: relative; height: 80px;">
              <canvas id="chart-siswa-tingkat"></canvas>
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Toolbar --}}
    <div class="card mb-4">
      <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div class="d-flex gap-2 flex-wrap">
          <input type="text" id="search-rombel" class="form-control form-control-sm" style="max-width:220px"
            placeholder="Cari nama rombel...">
        </div>
        <div class="d-flex gap-3 align-items-center">
          @can('create', App\Models\Rombel::class)
            <button id="tambah_rombel" class="btn btn-primary btn-sm" data-bs-toggle="offcanvas"
              data-bs-target="#offcanvas_rombel">
              <i class="ri ri-add-line me-1"></i> <span class="d-none d-sm-inline-block">Tambah Rombel</span>
            </button>
          @endcan
        </div>
      </div>
    </div>

    {{-- Tabel Rombel --}}
    <div class="card">
      <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th width="50" class="text-center">#</th>
              <th>Nama Rombel</th>
              <th class="text-center">Tingkat</th>
              <th>Wali Kelas</th>
              <th class="text-center">Jumlah Siswa</th>
              <th class="text-center" width="120">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-rombel">
            <tr>
              <td colspan="6" class="text-center py-4 text-muted">
                <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- VIEW 2: DETAIL & ANGGOTA ROMBEL (SPA, awalnya hidden)       --}}
  {{-- =========================================================== --}}
  <div id="view-anggota" class="d-none">

    {{-- Tombol Kembali --}}
    <div class="mb-4">
      <button class="btn btn-outline-secondary" id="btn-kembali">
        <i class="ri ri-arrow-left-line me-1"></i> Kembali ke Daftar Rombel
      </button>
    </div>

    {{-- Info Header Rombel --}}
    <div class="row mb-4 g-4">
      <div class="col-12 col-md-8">
        <div class="card h-100">
          <div class="card-body d-flex align-items-center gap-4 py-4">
            <div class="avatar avatar-xl flex-shrink-0">
              <span class="avatar-initial rounded-circle bg-label-primary">
                <i class="icon-base ri ri-graduation-cap-line ri-28px"></i>
              </span>
            </div>
            <div>
              <h4 class="mb-1" id="judul-header-rombel">Rombel</h4>
              <div class="d-flex gap-4 flex-wrap">
                <span class="text-muted d-none d-lg-inline-block small"><i
                    class="icon-base ri ri-stack-line me-1"></i>Tingkat
                  <span id="detail-tingkat">-</span></span>
                <span class="text-muted small"><i class="icon-base ri ri-book-2-line me-1"></i><span
                    id="detail-kurikulum">-</span></span>
                <span class="text-muted small"><i class="icon-base ri ri-user-line me-1"></i><span
                    id="detail-wali-kelas">-</span></span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-12 col-md-4">
        <div class="card h-100">
          <div class="card-body py-4">
            <div class="mb-3">
              <h6><i class="icon-base ri ri-group-line me-2"></i>Jumlah Siswa : <span id="detail-jumlah-siswa">0</span>
              </h6>
            </div>
            <div class="d-flex gap-3">
              <div class="d-flex align-items-center gap-2">
                <span class="text-muted small"><i class="icon-base ri ri-men-line me-1 text-primary"></i><span
                    class="d-none d-sm-inline-block">Laki-laki</span></span>
                <strong id="detail-jumlah-l">0</strong>
              </div>
              <div class="d-flex align-items-center gap-2">
                <span class="text-muted small"><i class="icon-base ri ri-women-line me-1 text-danger"></i><span
                    class="d-none d-sm-inline-block">Perempuan</span></span>
                <strong id="detail-jumlah-p">0</strong>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Toolbar --}}
    <div class="card mb-4">
      <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
        <input type="text" id="search-anggota" class="form-control form-control-sm" style="max-width:220px"
          placeholder="Cari nama siswa...">
        <div class="d-flex gap-2">
          <button class="btn btn-warning btn-sm d-none" id="btn-pindah-massal">
            <i class="ri ri-arrow-right-circle-line me-1"></i> Pindah <span id="jumlah-terpilih-pindah">0</span> Terpilih
          </button>
          <button class="btn btn-danger btn-sm d-none" id="btn-keluarkan-massal">
            <i class="ri ri-user-unfollow-line me-1"></i> Keluarkan <span id="jumlah-terpilih">0</span> Terpilih
          </button>
          <button class="btn btn-primary btn-sm" id="btn-buka-tambah-anggota">
            <i class="ri ri-user-add-line me-1"></i> <span class="d-none d-sm-inline-block">Tambah Anggota</span>
          </button>
        </div>
      </div>
    </div>

    {{-- Card Anggota Rombel (tabel biasa, semua baris tampil) --}}
    <div class="card">
      <small class="text-muted anggota-petunjuk-geser px-4 pt-3"><i class="ri ri-arrow-left-right-line me-1"></i>Geser tabel ke samping untuk melihat NIS/NISN dan aksi.</small>
      <div class="anggota-tabel-bungkus mt-3">
        <table class="table table-bordered table-hover mb-0" id="tabel_anggota_rombel">
          <thead>
            <tr>
              <th class="kolom-centang text-center"><input type="checkbox" class="form-check-input" id="check-all-anggota"
                  title="Centang semua yang tampil"></th>
              <th class="kolom-nomor">#</th>
              <th class="kolom-siswa">Siswa</th>
              <th>NIS / NISN</th>
              <th>JK</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-anggota">
            <tr>
              <td colspan="6" class="text-center py-4 text-muted">
                <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="px-4 py-3">
        <small class="text-muted" id="anggota-jumlah"></small>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- OFFCANVAS: FORM TAMBAH / EDIT ROMBEL                        --}}
  {{-- =========================================================== --}}
  <div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvas_rombel">
    <div class="offcanvas-header border-bottom">
      <h5 id="judul_form" class="offcanvas-title">Tambah Rombel Baru</h5>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <form id="form_rombel">
        <input type="hidden" name="id" id="rombel_id">
        <input type="hidden" id="sekolah_id" name="sekolah_id" value="{{ $sekolah->id }}">
        <input type="hidden" id="jenjang_sekolah" value="{{ strtolower($sekolah->jenjang) }}">

        <div class="form-floating form-floating-outline mb-5">
          <input type="text" class="form-control" id="nama_rombel" name="nama_rombel" placeholder="Nama Rombel" />
          <label for="nama_rombel">Nama Rombel</label>
        </div>

        <div id="container_tingkat" class="form-floating form-floating-outline mb-5">
          <select id="tingkat" name="tingkat" class="form-select">
            <option value="">Pilih tingkat</option>
          </select>
          <label for="tingkat">Tingkat</label>
          <small id="info_tingkat_locked" class="text-warning d-none">
            <i class="ri ri-lock-line"></i> Tingkat tidak dapat diubah karena sudah ada anggota.
          </small>
        </div>

        <div class="form-floating form-floating-outline mb-5">
          <select id="kurikulum" name="kurikulum_id" class="form-select">
            <option value="">Pilih Kurikulum</option>
            @foreach ($kurikulum as $k)
              <option value="{{ $k->id }}">{{ $k->nama }}</option>
            @endforeach
          </select>
          <label for="kurikulum">Kurikulum</label>
        </div>

        <div class="form-floating form-floating-outline mb-5">
          <select id="wali_kelas" name="ptk_id" class="form-select">
            <option value="">Pilih wali kelas</option>
            @foreach ($ptks as $ptk)
              <option value="{{ $ptk->id }}">{{ $ptk->nama_ptk }}</option>
            @endforeach
          </select>
          <label for="wali_kelas">Wali Kelas</label>
        </div>

        <button type="submit" id="submit" class="btn btn-primary me-2">Simpan</button>
        <button type="reset" class="btn btn-outline-danger" data-bs-dismiss="offcanvas">Batal</button>
      </form>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- MODAL: TAMBAH ANGGOTA (pilih siswa tersedia)                --}}
  {{-- =========================================================== --}}
  <div class="modal fade" id="modal-tambah-anggota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Pilih Siswa untuk Dimasukkan</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">

          <div id="tersedia-loading" class="text-center py-4">
            <span class="spinner-border spinner-border-sm me-2"></span> Memuat daftar siswa...
          </div>

          <div id="tersedia-content" class="d-none">
            <div class="mb-3">
              <input type="text" id="search-tersedia" class="form-control form-control-sm"
                placeholder="Cari nama siswa...">
            </div>
            <div class="table-responsive">
              <table class="table table-sm table-bordered table-hover">
                <thead class="table-light">
                  <tr>
                    <th width="40" class="text-center">
                      <input type="checkbox" class="form-check-input" id="check-all">
                    </th>
                    <th class="kepala-urut" data-urut="nama" style="cursor:pointer" title="Klik untuk mengurutkan">
                      Siswa <span class="panah-urut small"></span></th>
                    <th>NIS / NISN</th>
                    <th class="text-center kepala-urut" data-urut="tingkat" style="cursor:pointer" title="Klik untuk mengurutkan">
                      Tingkat <span class="panah-urut small"></span></th>
                  </tr>
                </thead>
                <tbody id="tbody-siswa-tersedia"></tbody>
              </table>
            </div>
            <small class="text-muted" id="info-tersedia">0 siswa tersedia</small>
          </div>

          <div id="tersedia-empty" class="d-none text-center py-4 text-muted">
            <i class="ri ri-inbox-line ri-2x mb-2 d-block"></i>
            Tidak ada siswa yang tersedia untuk ditambahkan.
          </div>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="btn-simpan-anggota">
            <i class="ri ri-save-line me-1"></i> Simpan Terpilih
          </button>
        </div>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- MODAL: PINDAH ROMBEL (nilai ikut terbawa)                   --}}
  {{-- =========================================================== --}}
  <div class="modal fade" id="modal-pindah-rombel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Pindah Rombel</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="mb-3" id="pindah-ringkasan"></p>
          <label class="form-label" for="pindah-tujuan">Rombel tujuan</label>
          <select class="form-select" id="pindah-tujuan"></select>
          <small class="text-muted d-block mt-2">
            Nilai rapor semester ini ikut terbawa ke rombel tujuan, tidak hilang.
          </small>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-warning" id="btn-simpan-pindah">
            <i class="ri ri-arrow-right-circle-line me-1"></i> Pindahkan
          </button>
        </div>
      </div>
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {

      // ── State ─────────────────────────────────────────────────────────────────
      const formRombel = document.getElementById('form_rombel');
      const offcanvasEl = document.getElementById('offcanvas_rombel');
      const judulForm = document.getElementById('judul_form');
      const selectTingkat = document.getElementById('tingkat');
      const containerTingkat = document.getElementById('container_tingkat');
      const infoLocked = document.getElementById('info_tingkat_locked');
      const jenjangSekolah = document.getElementById('jenjang_sekolah').value;

      let saveMode = 'add';
      let globalRombelId = null;
      let globalEditId = null;
      let allRombel = [];
      let allTersedia = [];
      let allAnggota = [];

      // ── Avatar Helpers ────────────────────────────────────────────────────────
      const AVATAR_PALETTE = [
        '#696cff', '#03c3ec', '#71dd37', '#ff3e1d',
        '#ffab00', '#20c997', '#f26cf9', '#8592a3',
      ];

      function getInitials(name) {
        return (name || '?').trim().split(/\s+/).slice(0, 2)
          .map(w => w.charAt(0)).join('').toUpperCase();
      }

      function avatarColor(name) {
        let h = 0;
        for (const c of (name || '')) h = (h * 31 + c.charCodeAt(0)) >>> 0;
        return AVATAR_PALETTE[h % AVATAR_PALETTE.length];
      }

      function escapeHtml(teks) {
        return String(teks ?? '').replace(/[&<>"']/g, c => ({
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;'
        } [c]));
      }

      // Render avatar circle + nama sebagai link — dipakai di tabel anggota & modal tersedia
      function renderSiswaCell(nama, siswaId) {
        const initials = getInitials(nama);
        const color = avatarColor(nama);
        return `
          <div class="d-flex align-items-center gap-2">
            <a href="/siswa/${siswaId}/show"
               class="d-flex align-items-center justify-content-center rounded-circle
                      text-white text-decoration-none fw-semibold flex-shrink-0"
               style="width:36px;height:36px;background:${color};font-size:13px"
               title="Lihat detail ${escapeHtml(nama)}">
              ${escapeHtml(initials)}
            </a>
            <a href="/siswa/${siswaId}/show" class="text-body text-decoration-none">${escapeHtml(nama)}</a>
          </div>`;
      }

      // ── Tingkat Options ───────────────────────────────────────────────────────
      const jenjangMap = {
        sd: [1, 2, 3, 4, 5, 6],
        smp: [7, 8, 9],
        sma: [10, 11, 12],
        smk: [10, 11, 12]
      };

      const updateTingkatOptions = (selectedValue = null) => {
        selectTingkat.innerHTML = '<option value="">Pilih tingkat</option>';
        (jenjangMap[jenjangSekolah] ?? []).forEach(num => {
          selectTingkat.add(new Option(num, num, false, num == selectedValue));
        });
      };
      updateTingkatOptions();

      // ── Helper: Lock/Unlock Tingkat ───────────────────────────────────────────
      function setLockState(isLocked, tingkat = null) {
        selectTingkat.disabled = isLocked;
        containerTingkat.classList.toggle('opacity-50', isLocked);
        infoLocked.classList.toggle('d-none', !isLocked);
        if (isLocked) {
          fv.disableValidator('tingkat', 'notEmpty');
          if (tingkat) selectTingkat.value = tingkat;
        } else {
          fv.enableValidator('tingkat', 'notEmpty');
        }
      }

      // ── SPA: Switch View ──────────────────────────────────────────────────────
      function showViewAnggota(rowData) {
        document.getElementById('view-rombel').classList.add('d-none');
        document.getElementById('view-anggota').classList.remove('d-none');
        globalRombelId = rowData.id;

        document.getElementById('judul-header-rombel').textContent = rowData.nama_rombel;
        document.getElementById('detail-tingkat').textContent = rowData.tingkat;
        document.getElementById('detail-kurikulum').textContent = rowData.kurikulum;
        document.getElementById('detail-wali-kelas').textContent = rowData.wali_kelas || '-';
        document.getElementById('detail-jumlah-siswa').textContent = rowData.jumlah_siswa;
        document.getElementById('detail-jumlah-l').textContent = rowData.jumlah_l ?? 0;
        document.getElementById('detail-jumlah-p').textContent = rowData.jumlah_p ?? 0;

        document.getElementById('search-anggota').value = '';
        muatAnggota(rowData.id);
      }

      function refreshHeaderCounts() {
        const jumlahL = allAnggota.filter(r => r.siswa.jenis_kelamin === 'L').length;
        const jumlahP = allAnggota.filter(r => r.siswa.jenis_kelamin === 'P').length;

        document.getElementById('detail-jumlah-siswa').textContent = allAnggota.length;
        document.getElementById('detail-jumlah-l').textContent = jumlahL;
        document.getElementById('detail-jumlah-p').textContent = jumlahP;
      }

      function showViewRombel() {
        document.getElementById('view-anggota').classList.add('d-none');
        document.getElementById('view-rombel').classList.remove('d-none');
        globalRombelId = null;
        allAnggota = [];
      }

      document.getElementById('btn-kembali').addEventListener('click', function() {
        document.getElementById('search-anggota').value = '';
        showViewRombel();
        loadTabelRombel();
      });

      // ── Tabel Rombel (plain AJAX) ─────────────────────────────────────────────
      async function loadTabelRombel() {
        const tbody = document.getElementById('tbody-rombel');
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">
    <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...</td></tr>`;

        try {
          const res = await fetch('/rombel/tabel', {
            headers: {
              Accept: 'application/json'
            }
          });
          const json = await res.json();
          if (!res.ok) throw new Error(json.message || 'Gagal memuat data');

          allRombel = json.data || [];
          updateHeaderStats(allRombel, json.statistik_tingkat); // ⬅️ diubah
          renderTabelRombel(allRombel);
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-danger">
      <i class="ri ri-error-warning-line me-1"></i> ${escapeHtml(err.message)}</td></tr>`;
        }
      }

      // ── Update Header Stats ──────────────────────────────────────────────────
      let chartSiswaTingkat = null;

      function updateHeaderStats(data, statistikTingkat) {
        const totalRombel = data.length;
        const totalSiswa = data.reduce((sum, r) => sum + (r.jumlah_siswa || 0), 0);

        document.getElementById('info-jumlah-rombel').textContent = totalRombel;
        document.getElementById('info-total-siswa').textContent = totalSiswa;

        renderChartSiswaTingkat(statistikTingkat || []);
      }

      function renderChartSiswaTingkat(statistikTingkat) {
        const tingkatList = jenjangMap[jenjangSekolah] ?? [];
        const map = Object.fromEntries(statistikTingkat.map(s => [s.tingkat, s]));

        const labels = tingkatList.map(t => `Tk ${t}`);
        const dataL = tingkatList.map(t => map[t]?.L || 0);
        const dataP = tingkatList.map(t => map[t]?.P || 0);

        const ctx = document.getElementById('chart-siswa-tingkat');

        if (chartSiswaTingkat) {
          chartSiswaTingkat.data.labels = labels;
          chartSiswaTingkat.data.datasets[0].data = dataL;
          chartSiswaTingkat.data.datasets[1].data = dataP;
          chartSiswaTingkat.update();
          return;
        }

        chartSiswaTingkat = new Chart(ctx, {
          type: 'bar',
          data: {
            labels,
            datasets: [{
                label: 'Laki-laki',
                data: dataL,
                backgroundColor: '#2196F3',
                borderRadius: 4,
                maxBarThickness: 28
              },
              {
                label: 'Perempuan',
                data: dataP,
                backgroundColor: '#E91E63',
                borderRadius: 4,
                maxBarThickness: 28
              }
            ]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: {
                display: false
              },
              tooltip: {
                mode: 'index',
                intersect: false
              }
            },
            scales: {
              x: {
                grid: {
                  display: false
                }
              },
              y: {
                beginAtZero: true,
                ticks: {
                  precision: 0
                }
              }
            }
          }
        });
      }

      function renderTabelRombel(data) {
        const tbody = document.getElementById('tbody-rombel');

        if (!data.length) {
          tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">
            <i class="ri ri-inbox-line me-1"></i> Belum ada data rombel.</td></tr>`;
          return;
        }

        tbody.innerHTML = data.map((row, i) => {
          let aksi = `<div class="d-flex justify-content-center gap-2">`;
          if (row.can_edit) {
            aksi += `
              <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-edit-rombel"
                data-id="${row.id}" data-bs-toggle="offcanvas" data-bs-target="#offcanvas_rombel"
                title="Edit Rombel">
                <i class="ri ri-edit-box-line icon-22px"></i>
              </button>
              <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-anggota-rombel"
                data-index="${i}" title="Kelola Anggota">
                <i class="ri ri-group-line icon-22px"></i>
              </button>`;
          }
          if (row.can_delete) {
            aksi += `
            <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-hapus-rombel"
              data-id="${row.id}" title="Hapus Rombel">
              <i class="ri ri-delete-bin-7-line icon-22px"></i>
            </button>`;
          }

          return `
            <tr>
              <td class="text-center">${i + 1}</td>
              <td>${escapeHtml(row.nama_rombel)}</td>
              <td class="text-center">${row.tingkat}</td>
              <td>${escapeHtml(row.wali_kelas || '-')}</td>
              <td class="text-center">${row.jumlah_siswa}</td>
              <td>${aksi}</td>
            </tr>`;
        }).join('');
      }

      document.getElementById('search-rombel').addEventListener('input', function() {
        const q = this.value.toLowerCase().trim();
        renderTabelRombel(q ? allRombel.filter(r => r.nama_rombel.toLowerCase().includes(q)) :
          allRombel);
      });

      loadTabelRombel();

      // ── Tabel Anggota Rombel (tabel biasa) ────────────────────────────────────
      // Seluruh anggota dimuat sekali dari endpoint yang sama;
      // pencarian menyaring di browser dan semua baris tampil
      // tanpa pagination. Urutan bawaan nama A–Z, sama seperti
      // urutan awal tabel lama.
      async function muatAnggota(rombelId) {
        const tbody = document.getElementById('tbody-anggota');
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">
          <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...</td></tr>`;
        document.getElementById('anggota-jumlah').textContent = '';

        try {
          const res = await fetch(`/anggota-rombel/${rombelId}/list`, {
            headers: {
              Accept: 'application/json'
            }
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.message || 'Server menjawab ' + res.status + '.');

          allAnggota = (data.anggota || []).slice()
            .sort((a, b) => a.siswa.nama_siswa.localeCompare(b.siswa.nama_siswa));
          renderTabelAnggota();
          refreshHeaderCounts();
        } catch (err) {
          // Gagal memuat dibedakan dari rombel kosong: pesannya
          // menyebut penyebabnya, bukan "belum ada anggota".
          allAnggota = [];
          tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-danger">
            <i class="ri ri-error-warning-line me-1"></i> Gagal memuat anggota: ${escapeHtml(err.message)}</td></tr>`;
        }
      }

      function renderTabelAnggota() {
        const tbody = document.getElementById('tbody-anggota');
        const q = document.getElementById('search-anggota').value.toLowerCase().trim();
        const tampil = q ? allAnggota.filter(row =>
          row.siswa.nama_siswa.toLowerCase().includes(q) ||
          String(row.siswa.nisn || '').toLowerCase().includes(q) ||
          String(row.siswa.nis || '').toLowerCase().includes(q) ||
          String(row.siswa.jenis_kelamin || '').toLowerCase() === q) : allAnggota;

        if (!tampil.length) {
          tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-muted">
            <i class="ri ${allAnggota.length ? 'ri-search-line' : 'ri-inbox-line'} me-1"></i>
            ${allAnggota.length ? 'Tidak ada siswa yang cocok.' : 'Belum ada anggota di rombel ini.'}</td></tr>`;
        } else {
          tbody.innerHTML = tampil.map((row, i) => `
            <tr>
              <td class="kolom-centang text-center">
                <input type="checkbox" class="form-check-input check-anggota" value="${row.id}">
              </td>
              <td class="kolom-nomor">${i + 1}</td>
              <td class="kolom-siswa">${renderSiswaCell(row.siswa.nama_siswa, row.siswa.id)}</td>
              <td><small class="text-muted">${escapeHtml(row.siswa.nisn || '-')} / ${escapeHtml(row.siswa.nis || '-')}</small></td>
              <td>${row.siswa.jenis_kelamin === 'L' ?
                '<span class="badge bg-label-primary">L</span>' :
                '<span class="badge bg-label-danger">P</span>'}</td>
              <td>
                <div class="d-flex gap-2">
                  <a href="/siswa/${row.siswa.id}/show"
                     class="btn btn-icon btn-sm btn-text-secondary rounded-pill"
                     title="Detail siswa">
                    <i class="ri ri-eye-line icon-18px"></i>
                  </a>
                  <button class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-pindah-anggota"
                    data-id="${row.id}" data-nama="${escapeHtml(row.siswa.nama_siswa)}"
                    data-jumlah-nilai="${row.jumlah_nilai || 0}"
                    title="Pindah rombel (nilai ikut terbawa dan dialihkan ke guru kelas tujuan)">
                    <i class="ri ri-arrow-right-circle-line icon-18px"></i>
                  </button>
                  <button class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-hapus-anggota"
                    data-id="${row.id}" data-nama="${escapeHtml(row.siswa.nama_siswa)}"
                    data-jumlah-nilai="${row.jumlah_nilai || 0}"
                    title="Keluarkan dari rombel">
                    <i class="ri ri-user-unfollow-line icon-18px"></i>
                  </button>
                </div>
              </td>
            </tr>`).join('');
        }

        document.getElementById('anggota-jumlah').textContent =
          tampil.length + ' dari ' + allAnggota.length + ' siswa';
        // Baris digambar ulang: centang lama tidak berlaku lagi
        document.getElementById('check-all-anggota').checked = false;
        segarkanTombolMassal();
      }

      document.getElementById('search-anggota').addEventListener('input', renderTabelAnggota);

      // ── Keluarkan Anggota Massal ─────────────────────────────────────────────
      function segarkanTombolMassal() {
        const terpilih = document.querySelectorAll('.check-anggota:checked').length;
        document.getElementById('jumlah-terpilih').textContent = terpilih;
        document.getElementById('jumlah-terpilih-pindah').textContent = terpilih;
        document.getElementById('btn-keluarkan-massal').classList.toggle('d-none', terpilih === 0);
        document.getElementById('btn-pindah-massal').classList.toggle('d-none', terpilih === 0);
      }

      document.addEventListener('change', function(e) {
        if (e.target.classList.contains('check-anggota')) {
          segarkanTombolMassal();
        }
        if (e.target.id === 'check-all-anggota') {
          document.querySelectorAll('.check-anggota')
            .forEach(c => c.checked = e.target.checked);
          segarkanTombolMassal();
        }
      });

      document.getElementById('btn-keluarkan-massal').addEventListener('click', async function() {
        const ids = [...document.querySelectorAll('.check-anggota:checked')].map(c => c.value);
        if (!ids.length) return;

        const jumlahNilai = allAnggota
          .filter(r => ids.includes(String(r.id)))
          .reduce((s, r) => s + (r.jumlah_nilai || 0), 0);
        const konfirmasi = await Swal.fire({
          title: jumlahNilai ? 'Nilai Rapor Akan Hilang Permanen!' : 'Keluarkan Siswa Terpilih?',
          text: jumlahNilai ?
            `${ids.length} siswa terpilih sudah memiliki ${jumlahNilai} nilai rapor semester ini. Mengeluarkannya akan menghapus nilai itu permanen. Bila siswa hanya berpindah kelas, batalkan dan gunakan tombol Pindah agar nilainya ikut terbawa.` :
            `${ids.length} siswa akan dikeluarkan dari rombel ini. Catatan keanggotaan mereka di rombel ini akan dihapus.`,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Ya, Keluarkan!',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-danger me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false
        });
        if (!konfirmasi.isConfirmed) return;

        try {
          const res = await fetch('/anggota-rombel/hapus-massal', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
              Accept: 'application/json'
            },
            body: JSON.stringify({
              rombel_id: globalRombelId,
              anggota_ids: ids,
              konfirmasi_hapus_nilai: jumlahNilai > 0
            })
          });
          const data = await res.json();
          if (res.ok) {
            Swal.fire({
              icon: 'success',
              title: 'Berhasil',
              text: data.message
            });
            muatAnggota(globalRombelId);
          } else {
            throw new Error(data.message || 'Gagal mengeluarkan siswa');
          }
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: err.message
          });
        }
      });

      // ── Pindah Rombel (nilai ikut terbawa) ───────────────────────────────────
      let pindahAnggotaIds = [];

      function bukaModalPindah(ids, namaTunggal) {
        // Tujuan hanya rombel lain yang tingkatnya sama dengan
        // rombel asal (semester + sekolah sama dari daftar ini)
        const asal = allRombel.find(r => r.id == globalRombelId);
        const tujuanLain = allRombel.filter(r => r.id != globalRombelId &&
          asal && Number(r.tingkat) === Number(asal.tingkat));
        pindahAnggotaIds = ids;
        const jumlahNilai = allAnggota
          .filter(r => ids.includes(String(r.id)))
          .reduce((s, r) => s + (r.jumlah_nilai || 0), 0);
        document.getElementById('pindah-ringkasan').textContent =
          (namaTunggal ? namaTunggal : ids.length + ' siswa terpilih') +
          ' akan dipindahkan dari rombel ini' +
          (jumlahNilai ? ' beserta ' + jumlahNilai + ' nilai rapornya, yang dialihkan ke guru kelas tujuan.' : '.');
        const select = document.getElementById('pindah-tujuan');
        const btnPindah = document.getElementById('btn-simpan-pindah');
        if (!tujuanLain.length) {
          select.innerHTML = '<option value="">Tidak ada rombel tujuan setingkat yang tersedia</option>';
          select.disabled = true;
          btnPindah.disabled = true;
        } else {
          select.disabled = false;
          btnPindah.disabled = false;
          select.innerHTML = tujuanLain
            .slice()
            .sort((a, b) => a.nama_rombel.localeCompare(b.nama_rombel))
            .map(r => `<option value="${r.id}">${escapeHtml(r.nama_rombel)} (Tingkat ${r.tingkat})</option>`)
            .join('');
        }
        if (window.bootstrap) new bootstrap.Modal(document.getElementById('modal-pindah-rombel')).show();
      }

      document.getElementById('btn-pindah-massal').addEventListener('click', function() {
        const ids = [...document.querySelectorAll('.check-anggota:checked')].map(c => c.value);
        if (ids.length) bukaModalPindah(ids, null);
      });

      document.getElementById('btn-simpan-pindah').addEventListener('click', async function() {
        const tujuanId = document.getElementById('pindah-tujuan').value;
        const tujuanNama = document.getElementById('pindah-tujuan').selectedOptions[0]?.textContent || '';
        if (!tujuanId || !pindahAnggotaIds.length) return;

        const jumlahNilai = allAnggota
          .filter(r => pindahAnggotaIds.includes(String(r.id)))
          .reduce((s, r) => s + (r.jumlah_nilai || 0), 0);
        const konfirmasi = await Swal.fire({
          title: 'Pindahkan Siswa?',
          text: `${pindahAnggotaIds.length} siswa akan dipindahkan ke ${tujuanNama}.` +
            (jumlahNilai ? ` ${jumlahNilai} nilai rapor ikut terbawa dan dialihkan ke guru kelas tujuan, tidak hilang.` : ''),
          icon: 'question',
          showCancelButton: true,
          confirmButtonText: 'Ya, Pindahkan!',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-warning me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false
        });
        if (!konfirmasi.isConfirmed) return;

        const btn = this;
        btn.disabled = true;
        try {
          const res = await fetch('/anggota-rombel/pindah', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
              Accept: 'application/json'
            },
            body: JSON.stringify({
              rombel_asal_id: globalRombelId,
              rombel_tujuan_id: tujuanId,
              anggota_ids: pindahAnggotaIds
            })
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.message || 'Server menjawab ' + res.status + '.');
          window.bootstrap?.Modal.getInstance(document.getElementById('modal-pindah-rombel'))?.hide();
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message
          });
          muatAnggota(globalRombelId);
          loadTabelRombel();
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: err.message
          });
        } finally {
          btn.disabled = false;
        }
      });

      // ── Siswa Tersedia (plain table di modal) ─────────────────────────────────
      async function loadSiswaTersedia(rombelId) {
        document.getElementById('tersedia-loading').classList.remove('d-none');
        document.getElementById('tersedia-content').classList.add('d-none');
        document.getElementById('tersedia-empty').classList.add('d-none');

        try {
          const res = await fetch(`/anggota-rombel/${rombelId}/tersedia`, {
            headers: {
              Accept: 'application/json'
            }
          });
          const data = await res.json();
          if (!res.ok) throw new Error(data.message || 'Gagal memuat data');

          allTersedia = data.siswa_tersedia || [];
          document.getElementById('tersedia-loading').classList.add('d-none');

          if (!allTersedia.length) {
            document.getElementById('tersedia-empty').classList.remove('d-none');
            return;
          }
          document.getElementById('tersedia-content').classList.remove('d-none');
          renderTabelTersedia(allTersedia);

        } catch (err) {
          document.getElementById('tersedia-loading').classList.add('d-none');
          document.getElementById('tersedia-empty').innerHTML =
            `<i class="ri ri-error-warning-line ri-2x mb-2 d-block text-danger"></i>${escapeHtml(err.message)}`;
          document.getElementById('tersedia-empty').classList.remove('d-none');
        }
      }

      // Keadaan urutan daftar tersedia: bawaan nama A–Z (sama
      // seperti dari server); klik tajuk kolom membalik arah
      let urutanTersedia = {
        kunci: 'nama',
        arah: 1
      };

      function urutkanTersedia(data) {
        const salinan = [...data];
        salinan.sort((a, b) => {
          let hasil = 0;
          if (urutanTersedia.kunci === 'tingkat') {
            hasil = (a.tingkat_acuan ?? 999) - (b.tingkat_acuan ?? 999);
            if (hasil === 0) hasil = a.nama_siswa.localeCompare(b.nama_siswa);
          } else {
            hasil = a.nama_siswa.localeCompare(b.nama_siswa);
          }
          return hasil * urutanTersedia.arah;
        });
        return salinan;
      }

      function segarkanPanahUrut() {
        document.querySelectorAll('.kepala-urut').forEach(th => {
          const panah = th.querySelector('.panah-urut');
          if (!panah) return;
          panah.textContent = th.dataset.urut === urutanTersedia.kunci ?
            (urutanTersedia.arah === 1 ? '↑' : '↓') :
            '';
        });
      }

      function renderTabelTersedia(data) {
        const tbody = document.getElementById('tbody-siswa-tersedia');
        const info = document.getElementById('info-tersedia');

        data = urutkanTersedia(data);
        segarkanPanahUrut();

        tbody.innerHTML = data.map(siswa => {
          const reg = siswa.registrasi_terbaru;
          const nisn = siswa.nisn || reg?.nisn || '-';
          const nis = siswa.nis || reg?.nis || '-';
          return `
            <tr>
              <td class="text-center">
                <input type="checkbox" class="form-check-input check-siswa" value="${siswa.id}">
              </td>
              <td>${renderSiswaCell(siswa.nama_siswa, siswa.id)}</td>
              <td><small class="text-muted">${escapeHtml(nisn)} / ${escapeHtml(nis)}</small></td>
              <td class="text-center">
                <span class="badge bg-label-secondary">Tingkat ${siswa.tingkat_acuan ?? reg?.tingkat ?? '-'}</span>
              </td>
            </tr>`;
        }).join('');

        info.textContent = `${data.length} siswa tersedia`;
        document.getElementById('check-all').checked = false;
      }

      document.getElementById('search-tersedia').addEventListener('input', function() {
        const q = this.value.toLowerCase().trim();
        renderTabelTersedia(q ? allTersedia.filter(s => s.nama_siswa.toLowerCase().includes(q)) :
          allTersedia);
      });

      // Klik tajuk kolom Siswa / Tingkat untuk mengurutkan;
      // klik yang sama kedua kalinya membalik arahnya
      document.querySelectorAll('.kepala-urut').forEach(th => {
        th.addEventListener('click', function() {
          const kunci = this.dataset.urut;
          if (urutanTersedia.kunci === kunci) {
            urutanTersedia.arah *= -1;
          } else {
            urutanTersedia = {
              kunci,
              arah: 1
            };
          }
          const q = document.getElementById('search-tersedia').value.toLowerCase().trim();
          renderTabelTersedia(q ? allTersedia.filter(s => s.nama_siswa.toLowerCase().includes(q)) :
            allTersedia);
        });
      });

      document.getElementById('check-all').addEventListener('change', function() {
        document.querySelectorAll('.check-siswa').forEach(cb => cb.checked = this.checked);
      });

      // ── Form Validation ───────────────────────────────────────────────────────
      const fv = FormValidation.formValidation(formRombel, {
        fields: {
          nama_rombel: {
            validators: {
              notEmpty: {
                message: 'Nama harus diisi'
              }
            }
          },
          tingkat: {
            validators: {
              notEmpty: {
                message: 'Pilih tingkat'
              }
            }
          },
          ptk_id: {
            validators: {
              notEmpty: {
                message: 'Pilih wali kelas'
              }
            }
          },
        },
        plugins: {
          trigger: new FormValidation.plugins.Trigger(),
          bootstrap5: new FormValidation.plugins.Bootstrap5({
            eleValidClass: '',
            rowSelector: '.mb-5'
          }),
          submitButton: new FormValidation.plugins.SubmitButton(),
          autoFocus: new FormValidation.plugins.AutoFocus(),
        }
      }).on('core.form.valid', async () => {
        const formData = new FormData(formRombel);
        if (saveMode !== 'add') formData.append('_method', 'PUT');

        const url = saveMode === 'add' ? '/rombel' : `/rombel/${globalEditId}`;
        const submitBtn = document.getElementById('submit');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';

        try {
          const response = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
                .content,
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'application/json'
            }
          });
          const res = await response.json();
          if (response.ok) {
            await Swal.fire({
              icon: 'success',
              title: 'Berhasil',
              text: res.message
            });
            window.bootstrap?.Offcanvas.getInstance(offcanvasEl)?.hide();
            formRombel.reset();
            fv.resetForm(true);
            loadTabelRombel();
          } else if (response.status === 422) {
            const items = Object.values(res.errors).map(e => `<li>${escapeHtml(e[0])}</li>`).join('');
            Swal.fire({
              icon: 'error',
              title: 'Gagal Validasi',
              html: `<ul style="text-align:left">${items}</ul>`
            });
          } else {
            throw new Error(res.message || 'Terjadi kesalahan sistem');
          }
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: err.message
          });
        } finally {
          submitBtn.disabled = false;
          submitBtn.innerHTML = 'Simpan';
        }
      });

      // ── Event Delegation ──────────────────────────────────────────────────────
      document.addEventListener('click', async function(e) {

        // Tambah rombel
        if (e.target.closest('#tambah_rombel')) {
          saveMode = 'add';
          globalEditId = null;
          judulForm.textContent = 'Tambah Rombel Baru';
          formRombel.reset();
          fv.resetForm(true);
          updateTingkatOptions();
          setLockState(false);
        }

        // Edit rombel
        const editBtn = e.target.closest('.btn-edit-rombel');
        if (editBtn) {
          saveMode = 'edit';
          globalEditId = editBtn.dataset.id;
          judulForm.textContent = 'Edit Data Rombel';
          fv.resetForm(true);
          const rowData = allRombel.find(r => r.id == globalEditId);
          if (!rowData) return;
          document.getElementById('rombel_id').value = rowData.id;
          document.getElementById('nama_rombel').value = rowData.nama_rombel;
          document.getElementById('wali_kelas').value = rowData.ptk_id;
          document.getElementById('kurikulum').value = rowData.kurikulum_id ?? '';
          updateTingkatOptions(rowData.tingkat);
          setLockState(rowData.is_locked, rowData.tingkat);
        }

        // Hapus rombel
        const hapusBtn = e.target.closest('.btn-hapus-rombel');
        if (hapusBtn) {
          const id = hapusBtn.dataset.id;
          const confirm = await Swal.fire({
            title: 'Hapus data ini?',
            text: 'Data Rombel akan dihapus secara permanen!',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal',
            customClass: {
              confirmButton: 'btn btn-danger me-3',
              cancelButton: 'btn btn-outline-secondary'
            },
            buttonsStyling: false,
            showLoaderOnConfirm: true,
            preConfirm: async () => {
              try {
                const res = await fetch(`/rombel/${id}`, {
                  method: 'DELETE',
                  headers: {
                    'X-CSRF-TOKEN': document.querySelector(
                      'meta[name="csrf-token"]').content,
                    Accept: 'application/json'
                  }
                });
                const data = await res.json();
                if (!res.ok) throw new Error(
                  res.status === 422 && data.jumlah_siswa ?
                  `Rombel "${data.nama_rombel}" tidak bisa dihapus karena memiliki ${data.jumlah_siswa} siswa.` :
                  data.message || 'Gagal menghapus data'
                );
                return data;
              } catch (err) {
                Swal.showValidationMessage(escapeHtml(err.message));
              }
            },
            allowOutsideClick: () => !Swal.isLoading()
          });
          if (confirm.isConfirmed) {
            Swal.fire({
              icon: 'success',
              title: 'Berhasil!',
              text: confirm.value.message
            });
            loadTabelRombel();
          }
        }

        // Buka view anggota (SPA)
        const anggotaBtn = e.target.closest('.btn-anggota-rombel');
        if (anggotaBtn) {
          const rowData = allRombel[anggotaBtn.dataset.index];
          if (rowData) showViewAnggota(rowData);
        }

        // Buka modal tambah anggota
        if (e.target.closest('#btn-buka-tambah-anggota')) {
          document.getElementById('search-tersedia').value = '';
          allTersedia = [];
          document.getElementById('tbody-siswa-tersedia').innerHTML = '';
          document.getElementById('info-tersedia').textContent = '';
          if (window.bootstrap) new bootstrap.Modal(document.getElementById('modal-tambah-anggota')).show();
          loadSiswaTersedia(globalRombelId);
        }

        // Simpan anggota terpilih
        if (e.target.closest('#btn-simpan-anggota')) {
          const ids = [...document.querySelectorAll('.check-siswa:checked')].map(el => el
            .value);
          if (!ids.length) return Swal.fire({
            icon: 'warning',
            title: 'Pilih Siswa',
            text: 'Pilih minimal satu siswa.'
          });

          const btn = e.target.closest('#btn-simpan-anggota');
          btn.disabled = true;
          btn.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

          try {
            const res = await fetch('/anggota-rombel', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector(
                  'meta[name="csrf-token"]').content,
                Accept: 'application/json'
              },
              body: JSON.stringify({
                rombel_id: globalRombelId,
                siswa_ids: ids
              })
            });
            const data = await res.json();
            if (res.ok) {
              window.bootstrap?.Modal.getInstance(document.getElementById('modal-tambah-anggota'))?.hide();
              Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: data.message
              });
              muatAnggota(globalRombelId);
            } else {
              throw new Error(data.message || 'Gagal menyimpan');
            }
          } catch (err) {
            Swal.fire({
              icon: 'error',
              title: 'Error',
              text: err.message
            });
          } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="ri ri-save-line me-1"></i> Simpan Terpilih';
          }
        }

        // Pindah rombel satu siswa
        const pindahAnggotaBtn = e.target.closest('.btn-pindah-anggota');
        if (pindahAnggotaBtn) {
          bukaModalPindah([pindahAnggotaBtn.dataset.id], pindahAnggotaBtn.dataset.nama);
        }

        // Hapus anggota
        const hapusAnggotaBtn = e.target.closest('.btn-hapus-anggota');
        if (hapusAnggotaBtn) {
          const jumlahNilai = parseInt(hapusAnggotaBtn.dataset.jumlahNilai || '0', 10);
          const result = await Swal.fire({
            title: jumlahNilai ? 'Nilai Rapor Akan Hilang Permanen!' : 'Keluarkan Siswa?',
            html: jumlahNilai ?
              `${escapeHtml(hapusAnggotaBtn.dataset.nama)} sudah memiliki ${jumlahNilai} nilai rapor semester ini. Mengeluarkannya akan menghapus nilai itu permanen. Bila siswa hanya berpindah kelas, batalkan dan gunakan tombol Pindah Rombel agar nilainya ikut terbawa.` :
              `${escapeHtml(hapusAnggotaBtn.dataset.nama)} akan dikeluarkan dari rombel ini. Catatan keanggotaannya di rombel ini akan dihapus.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Keluarkan!',
            cancelButtonText: 'Batal',
            customClass: {
              confirmButton: 'btn btn-danger me-3',
              cancelButton: 'btn btn-outline-secondary'
            },
            buttonsStyling: false
          });
          if (result.isConfirmed) {
            try {
              const res = await fetch(`/anggota-rombel/${hapusAnggotaBtn.dataset.id}`, {
                method: 'DELETE',
                headers: {
                  'Content-Type': 'application/json',
                  'X-CSRF-TOKEN': document.querySelector(
                    'meta[name="csrf-token"]').content,
                  Accept: 'application/json'
                },
                body: JSON.stringify({
                  konfirmasi_hapus_nilai: jumlahNilai > 0
                })
              });
              const data = await res.json();
              if (res.ok) {
                Swal.fire({
                  icon: 'success',
                  title: 'Berhasil',
                  text: data.message
                });
                muatAnggota(globalRombelId);
              } else {
                throw new Error(data.message || 'Gagal mengeluarkan siswa');
              }
            } catch (err) {
              Swal.fire({
                icon: 'error',
                title: 'Error',
                text: err.message
              });
            }
          }
        }

      });

    });
  </script>
@endsection
