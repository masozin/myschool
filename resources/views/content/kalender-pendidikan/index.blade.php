@extends('layouts/layoutMaster')

@section('title', 'Kalender Pendidikan')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/animate-css/animate.scss', 'resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/flatpickr/flatpickr.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/flatpickr/flatpickr.js'])
@endsection

@section('content')

  {{-- =========================================================== --}}
  {{-- INFO HEADER + FILTER TAHUN PELAJARAN                          --}}
  {{-- =========================================================== --}}
  <div class="card mb-4">
    <div class="card-body py-4">
      <div class="row align-items-center g-3">
        <div class="col-12 col-md-7">
          <div class="d-flex align-items-center gap-4">
            <div class="avatar avatar-xl flex-shrink-0">
              <span class="avatar-initial rounded-circle bg-label-primary">
                <i class="icon-base ri ri-calendar-event-line ri-28px"></i>
              </span>
            </div>
            <div>
              <h4 class="mb-1">Kalender Pendidikan</h4>
              <div class="d-flex gap-4 flex-wrap">
                <span class="text-muted"><i class="icon-base ri ri-list-check-2 me-1"></i><span
                    id="info-jumlah-kegiatan">0</span> Kegiatan</span>
                <span class="text-muted"><i class="icon-base ri ri-close-circle-line me-1 text-danger"></i><span
                    id="info-jumlah-libur">0</span> Hari Libur</span>
                <span class="text-muted"><i class="icon-base ri ri-calendar-line me-1"></i>Tahun <span
                    id="info-tahun-aktif">—</span></span>
              </div>
              <div class="d-flex gap-4 flex-wrap mt-1">
                <span class="text-muted"><i class="icon-base ri ri-calendar-check-line me-1 text-primary"></i><span
                    id="info-agenda-bulan-ini">0</span> Agenda Bulan Ini</span>
                <span class="text-muted"><i class="icon-base ri ri-flag-line me-1 text-danger"></i>Libur Berikutnya:
                  <span id="info-libur-berikutnya">—</span></span>
              </div>
            </div>
          </div>
        </div>
        <div class="col-12 col-md-5">
          <label for="filter-tahun" class="form-label mb-1">Tahun Pelajaran</label>
          <select id="filter-tahun" class="form-select">
            <option value="">Semua Tahun Pelajaran</option>
            @foreach ($daftarTahunPelajaran as $tp)
              <option value="{{ $tp }}" {{ $tp === ($tahunPelajaranSesi ?? null) ? 'selected' : '' }}>{{ $tp }}</option>
            @endforeach
          </select>
          <small class="text-muted">
            <i class="ri ri-information-line me-1"></i>
            Tahun sesi login terpilih otomatis. Pilih tahun untuk menambah kegiatan & melihat ringkasannya.
          </small>
          <small class="text-muted d-block mt-1">
            <i class="ri ri-school-line me-1"></i>
            @if ($isAdmin)
              Agenda <strong>Umum</strong> berlaku semua sekolah; agenda khusus hanya untuk sekolah pemiliknya.
              Cetak mengikuti saringan cakupan (Semua/Umum = agenda umum saja).
            @elseif ($sekolahSayaId)
              Agenda <strong>Umum</strong> berlaku semua sekolah dan hanya dapat diubah Admin;
              agenda <strong>Sekolah Saya</strong>{{ $namaSekolahSaya ? ' (' . $namaSekolahSaya . ')' : '' }} dikelola Operator Sekolah.
            @else
              Menampilkan agenda <strong>Umum</strong> yang berlaku semua sekolah.
            @endif
          </small>
        </div>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- TOOLBAR                                                       --}}
  {{-- =========================================================== --}}
  <div class="card mb-4">
    <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 gap-md-3">
      <div class="d-flex gap-2 flex-wrap align-items-center flex-grow-1">
        <input type="text" id="search-kalender" class="form-control form-control-sm" style="max-width:220px; min-width:150px;"
          placeholder="Cari kegiatan...">
        <select id="filter-cakupan" class="form-select form-select-sm" style="max-width:240px; min-width:160px;"
          title="Saring agenda menurut cakupannya">
          <option value="">Semua Cakupan</option>
          <option value="umum">Umum (semua sekolah)</option>
          @if ($isAdmin)
            @foreach ($daftarSekolah as $sekolah)
              <option value="{{ $sekolah['id'] }}">{{ $sekolah['nama'] }}</option>
            @endforeach
          @elseif ($sekolahSayaId)
            <option value="sekolah">Sekolah Saya</option>
          @endif
        </select>
        <div class="btn-group btn-group-sm" role="group" aria-label="Pengalih tampilan">
          <button type="button" id="btn-view-kalender" class="btn btn-primary">
            <i class="ri ri-calendar-2-line me-1"></i> Kalender
          </button>
          <button type="button" id="btn-view-tabel" class="btn btn-outline-primary">
            <i class="ri ri-table-line me-1"></i> Daftar
          </button>
        </div>
      </div>
      <div class="d-flex gap-3 align-items-center">
        <button id="btn-download-pdf" type="button" class="btn btn-outline-primary btn-sm">
          <i class="ri ri-file-pdf-2-line me-1"></i> <span class="d-none d-sm-inline-block">Download PDF</span>
        </button>
        @can('import', App\Models\KalenderPendidikan::class)
          <button id="btn-import-kalender" type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal"
            data-bs-target="#modal-import-kalender">
            <i class="ri ri-file-excel-line me-1"></i> <span class="d-none d-sm-inline-block">Import Excel</span>
          </button>
        @endcan
        @can('create', App\Models\KalenderPendidikan::class)
          <button id="btn-tambah-kalender" type="button" class="btn btn-primary btn-sm">
            <i class="ri ri-add-line me-1"></i> <span class="d-none d-sm-inline-block">Tambah Kegiatan</span>
          </button>
        @endcan
      </div>
    </div>
  </div>

  {{-- Legenda jenis: klik untuk menyaring tabel per jenis --}}
  <div id="legend-jenis" class="d-flex flex-wrap gap-2 mb-4"></div>

  {{-- Bilah aksi massal: muncul hanya bila ada baris tercentang --}}
  <div id="bulk-bar" class="card mb-4 d-none" style="border: 1px solid var(--bs-danger);">
    <div class="card-body py-2">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="small"><i class="ri ri-checkbox-multiple-line me-1 text-danger"></i><strong id="bulk-count">0</strong>
          kegiatan terpilih</span>
        <div class="d-flex gap-2 flex-wrap">
          <button type="button" id="btn-bulk-batal" class="btn btn-sm btn-outline-secondary">Batalkan Pilihan</button>
          <button type="button" id="btn-bulk-hapus" class="btn btn-sm btn-danger">
            <i class="ri ri-delete-bin-line me-1"></i>Hapus Terpilih
          </button>
        </div>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- VIEW TABEL (input langsung di dalam baris tabel)              --}}
  {{-- =========================================================== --}}
  <div id="view-tabel-kalender" class="d-none">
    <div class="card">
      <div class="table-responsive" style="max-height: 72vh;">
        <table class="table table-hover mb-0 align-middle">
          <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
            <tr>
              <th width="36" class="text-center">
                <input type="checkbox" id="check-semua" class="form-check-input" title="Pilih semua pada tampilan ini">
              </th>
              <th width="40" class="text-center">#</th>
              <th width="150">Tanggal Mulai</th>
              <th width="150">Tanggal Selesai</th>
              <th width="190">Jenis</th>
              <th width="100">Semester</th>
              <th width="170">Cakupan</th>
              <th class="text-center" width="90">Libur</th>
              <th>Kegiatan</th>
              <th class="text-center" width="110">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody-kalender">
            <tr>
              <td colspan="10" class="text-center py-4 text-muted">
                <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- VIEW KALENDER (kalender bulan besar, tampilan bawaan) --}}
  {{-- =========================================================== --}}
  <div id="view-kalender-semester">
    <div class="row g-4">
      <div class="col-12 col-xl-9">
        <div class="card h-100">
          <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
              <div class="d-flex align-items-center gap-2">
                <button type="button" id="btn-bulan-sebelumnya" class="btn btn-icon btn-outline-primary btn-sm"
                  title="Bulan sebelumnya">
                  <i class="ri ri-arrow-left-s-line"></i>
                </button>
                <h5 class="mb-0 text-center" id="judul-bulan-tampil" style="min-width: 11rem;">—</h5>
                <button type="button" id="btn-bulan-berikutnya" class="btn btn-icon btn-outline-primary btn-sm"
                  title="Bulan berikutnya">
                  <i class="ri ri-arrow-right-s-line"></i>
                </button>
                <button type="button" id="btn-bulan-ini" class="btn btn-outline-primary btn-sm">Bulan Ini</button>
              </div>
              <div id="legend-kalender" class="d-flex flex-wrap gap-2"></div>
            </div>
            <div id="kalender-besar">
              <div class="text-center text-muted py-5">
                <span class="spinner-border spinner-border-sm me-2"></span> Memuat kalender...
              </div>
            </div>
            <small class="text-muted d-block mt-3">
              <i class="ri ri-information-line me-1"></i>
              Klik tanggal untuk melihat agenda hari itu{{ $bolehTambah ? ' atau menambah kegiatan baru' : '' }}.
            </small>
          </div>
        </div>
      </div>
      <div class="col-12 col-xl-3">
        <div class="card mb-4">
          <div class="card-body">
            <h6 class="mb-3"><i class="ri ri-time-line me-1 text-primary"></i>Agenda Terdekat</h6>
            <div id="agenda-terdekat">
              <div class="text-muted small">Memuat...</div>
            </div>
          </div>
        </div>
        <div class="card">
          <div class="card-body">
            <h6 class="mb-3"><i class="ri ri-calendar-check-line me-1 text-primary"></i><span
                id="judul-agenda-bulan">Agenda Bulan Ini</span></h6>
            <div id="agenda-bulan-tampil">
              <div class="text-muted small">Memuat...</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- =========================================================== --}}
  {{-- MODAL: Import Excel                                          --}}
  {{-- =========================================================== --}}
  <div class="modal fade" id="modal-import-kalender" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title"><i class="ri ri-file-excel-line me-2 text-success"></i>Import Kalender dari Excel</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info small mb-3">
            Tahun pelajaran mengikuti filter yang aktif: <strong id="import-info-tahun">—</strong>.
            Semua tanggal di file harus berada dalam rentang tahun itu.
            Hasil impor adalah agenda <strong>Umum</strong> (berlaku semua sekolah).
          </div>
          <div class="mb-3">
            <a href="{{ route('kalender-pendidikan.import-template') }}" class="btn btn-outline-primary btn-sm">
              <i class="ri ri-download-line me-1"></i> Download Template
            </a>
          </div>
          <label class="form-label" for="file-import-kalender">File Excel (.xlsx / .xls)</label>
          <input type="file" id="file-import-kalender" class="form-control" accept=".xlsx,.xls">
          <div class="form-text">
            Kolom: Tanggal Mulai, Tanggal Selesai, Jenis, Libur (Ya/Tidak), Kegiatan.
            Baris duplikat dilewati; baris yang tidak valid dilaporkan, sisanya tetap diimpor.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-success" id="btn-proses-import">
            <i class="ri ri-upload-line me-1"></i> Import
          </button>
        </div>
      </div>
    </div>
  </div>

  <style>
    .kaldik-grid {
      display: grid;
      grid-template-columns: repeat(7, minmax(0, 1fr));
      gap: 4px;
    }

    .kaldik-hari-label {
      text-align: center;
      font-size: .75rem;
      font-weight: 600;
      color: var(--bs-secondary-color, #8592a3);
      padding: .25rem 0;
    }

    .kaldik-hari-label.akhir-pekan {
      color: var(--bs-danger, #ff3e1d);
    }

    .kaldik-sel {
      min-height: 6.25rem;
      border: 1px solid var(--bs-border-color, #eceef1);
      border-radius: .5rem;
      padding: .35rem .45rem;
      cursor: pointer;
      user-select: none;
      overflow: hidden;
      transition: border-color .15s ease, box-shadow .15s ease;
    }

    .kaldik-sel:hover {
      border-color: var(--bs-primary, #696cff);
      box-shadow: 0 0 0 1px var(--bs-primary, #696cff) inset;
    }

    .kaldik-sel.kosong {
      border-color: transparent;
      background: transparent;
      cursor: default;
    }

    .kaldik-sel.kosong:hover {
      box-shadow: none;
    }

    .kaldik-sel.akhir-pekan {
      background: rgba(var(--bs-danger-rgb, 255, 62, 29), .04);
    }

    .kaldik-sel.hari-ini {
      border-color: var(--bs-primary, #696cff);
      box-shadow: 0 0 0 1px var(--bs-primary, #696cff) inset;
    }

    .kaldik-nomor {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 1.6rem;
      height: 1.6rem;
      padding: 0 .3rem;
      border-radius: 999px;
      font-weight: 600;
      font-size: .85rem;
      margin-bottom: .3rem;
    }

    .kaldik-sel.hari-ini .kaldik-nomor {
      background: var(--bs-primary, #696cff);
      color: #fff;
    }

    .kaldik-sel.akhir-pekan .kaldik-nomor {
      color: var(--bs-danger, #ff3e1d);
    }

    .kaldik-sel.hari-ini.akhir-pekan .kaldik-nomor {
      color: #fff;
    }

    .kaldik-chip {
      display: block;
      font-size: .72rem;
      line-height: 1.25;
      padding: .15rem .4rem;
      border-radius: .375rem;
      margin-bottom: .25rem;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .kaldik-chip.libur {
      font-weight: 600;
    }

    .kaldik-lainnya {
      font-size: .72rem;
      color: var(--bs-secondary-color, #8592a3);
      padding-left: .4rem;
    }

    .kaldik-titik {
      display: none;
      gap: 3px;
      padding-left: .2rem;
    }

    .kaldik-titik span {
      width: 7px;
      height: 7px;
      border-radius: 50%;
    }

    .kaldik-agenda-item {
      display: flex;
      gap: .65rem;
      padding: .55rem .5rem;
      border-radius: .5rem;
      cursor: pointer;
    }

    .kaldik-agenda-item:hover {
      background: rgba(var(--bs-primary-rgb, 105, 108, 255), .07);
    }

    .kaldik-agenda-tanggal {
      flex-shrink: 0;
      width: 2.6rem;
      text-align: center;
      border: 1px solid var(--bs-border-color, #eceef1);
      border-radius: .5rem;
      padding: .25rem 0;
      line-height: 1.15;
    }

    .kaldik-agenda-tanggal .tgl {
      display: block;
      font-weight: 700;
      font-size: 1rem;
    }

    .kaldik-agenda-tanggal .bln {
      display: block;
      font-size: .68rem;
      text-transform: uppercase;
      color: var(--bs-secondary-color, #8592a3);
    }

    @media (max-width: 767.98px) {
      .kaldik-sel {
        min-height: 3.6rem;
        padding: .25rem;
      }

      .kaldik-chip,
      .kaldik-lainnya {
        display: none;
      }

      .kaldik-titik {
        display: flex;
        flex-wrap: wrap;
      }

      .kaldik-nomor {
        min-width: 1.4rem;
        height: 1.4rem;
        font-size: .8rem;
        margin-bottom: .15rem;
      }
    }
  </style>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {

      // ── Data statis dari backend ────────────────────────────────────────────
      const DAFTAR_JENIS = @json($jenisKegiatan);
      const IS_ADMIN = @json($isAdmin);
      const DAFTAR_SEKOLAH = @json($daftarSekolah);
      const BOLEH_TAMBAH = @json($bolehTambah);
      const BOLEH_IMPOR = @json($bolehImpor);
      const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September',
        'Oktober', 'November', 'Desember'
      ];
      const NAMA_HARI = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

      const JENIS_COLOR = {
        'Libur Nasional': 'danger',
        'Libur Semester': 'warning',
        'Penilaian': 'info',
        'Libur Puasa dan Lebaran': 'secondary',
        'Pembagian Rapor': 'primary',
        'Lainnya': 'dark',
      };

      function warnaJenis(nama) {
        return JENIS_COLOR[nama] || 'secondary';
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

      // Lencana cakupan agenda: Umum (semua sekolah) atau
      // khusus sekolah (nama sekolah untuk Admin, Sekolah
      // Saya untuk pengguna sekolah itu).
      function badgeCakupan(row) {
        const label = escapeHtml(row?.label_cakupan || (row?.sekolah_id ? 'Sekolah Saya' : 'Umum'));
        return row?.sekolah_id ?
          `<span class="badge bg-label-primary">${label}</span>` :
          `<span class="badge bg-label-secondary">${label}</span>`;
      }

      // Baris ubah dibuat dinamis — flatpickr dipasang tiap selesai
      // render pada input tanggal baris itu, mengikuti batas
      // min/max dari atribut inputnya.
      function siapkanTanggal(scope) {
        if (!window.flatpickr) return;
        scope.querySelectorAll('.flatpickr-date').forEach(function(el) {
          if (el._flatpickr) return;
          const opsi = {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true
          };
          if (el.getAttribute('min')) opsi.minDate = el.getAttribute('min');
          if (el.getAttribute('max')) opsi.maxDate = el.getAttribute('max');
          flatpickr(el, opsi);
        });
      }

      // ── State ─────────────────────────────────────────────────────────────
      const filterTahun = document.getElementById('filter-tahun');
      const filterCakupan = document.getElementById('filter-cakupan');
      const tbody = document.getElementById('tbody-kalender');
      const searchInput = document.getElementById('search-kalender');

      let allKalender = [];
      let currentView = 'kalender'; // 'kalender' (bawaan) | 'tabel'
      const hariIni = new Date();
      let bulanTampil = {
        tahun: hariIni.getFullYear(),
        bulan: hariIni.getMonth()
      };
      let editingRowId = null; // null | 'new' | <id>
      let presetTanggalBaru = null; // dipakai saat tambah baris lewat klik tanggal di kalender
      const selectedIds = new Set(); // id baris tercentang untuk aksi massal

      // ── Helper rentang tahun pelajaran aktif ─────────────────────────────────
      // Dihitung langsung dari string "2025/2026" (1 Juli tahun awal - 30 Juni tahun akhir),
      // TIDAK bergantung data dari server sama sekali.
      function rentangTahunAktif() {
        if (!filterTahun.value) return null;
        const [tahunAwal, tahunAkhir] = filterTahun.value.split('/');
        if (!tahunAwal || !tahunAkhir) return null;
        return {
          mulai: `${tahunAwal}-07-01`,
          selesai: `${tahunAkhir}-06-30`,
          label: filterTahun.value
        };
      }

      // ── Load Tabel (plain AJAX) ───────────────────────────────────────────────
      async function loadTabelKalender() {
        tbody.innerHTML = `<tr><td colspan="10" class="text-center py-4 text-muted">
          <span class="spinner-border spinner-border-sm me-2"></span> Memuat data...</td></tr>`;

        try {
          const res = await fetch('/kalender-pendidikan/tabel', {
            headers: {
              Accept: 'application/json'
            }
          });
          const json = await res.json();
          if (!res.ok) throw new Error(json.message || 'Gagal memuat data');

          allKalender = json.data || [];
          renderTabel();
          renderKalenderBesar();
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="10" class="text-center py-4 text-danger">
            <i class="ri ri-error-warning-line me-1"></i> ${escapeHtml(err.message)}</td></tr>`;
        }
      }

      // Statistik header mengikuti data pada tahun terpilih (bukan
      // seluruh tahun) + legenda jenis yang bisa diklik untuk menyaring
      function cocokCakupan(r) {
        const c = filterCakupan.value;
        if (!c) return true;
        if (c === 'umum') return !r.sekolah_id;
        if (c === 'sekolah') return !!r.sekolah_id;
        return String(r.sekolah_id ?? '') === c;
      }

      function perbaruiStatistikDanLegenda() {
        const tp = filterTahun.value;
        const dataTp = (tp ? allKalender.filter(r => r.tahun_pelajaran === tp) : allKalender)
          .filter(cocokCakupan);

        document.getElementById('info-jumlah-kegiatan').textContent = dataTp.length;
        document.getElementById('info-jumlah-libur').textContent = dataTp.filter(r => r.is_libur).length;
        document.getElementById('info-tahun-aktif').textContent = tp || 'Semua';

        const tglHariIni = tanggalStr(hariIni);
        const awalBulanIni = tglHariIni.substring(0, 8) + '01';
        const akhirBulanIni = tanggalStr(new Date(hariIni.getFullYear(), hariIni.getMonth() + 1, 0));
        document.getElementById('info-agenda-bulan-ini').textContent = dataTp.filter(r =>
          r.tanggal_mulai.substring(0, 10) <= akhirBulanIni &&
          (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10) >= awalBulanIni).length;

        const liburBerikutnya = dataTp
          .filter(r => r.is_libur && (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10) >= tglHariIni)
          .sort((a, b) => a.tanggal_mulai.localeCompare(b.tanggal_mulai))[0];
        document.getElementById('info-libur-berikutnya').textContent = liburBerikutnya ?
          `${formatTanggalSingkat(liburBerikutnya.tanggal_mulai)}${liburBerikutnya.kegiatan ? ' — ' + liburBerikutnya.kegiatan : ''}` :
          '—';

        const q = searchInput.value.toLowerCase().trim();
        document.getElementById('legend-jenis').innerHTML = DAFTAR_JENIS.map(jenis => {
          const n = dataTp.filter(r => r.jenis === jenis).length;
          const aktif = q === jenis.toLowerCase();
          return `<button type="button" class="btn btn-sm ${aktif ? 'btn-primary' : 'btn-outline-secondary'} btn-legenda-jenis"
            data-jenis="${escapeHtml(jenis)}">
            <span class="badge bg-label-${warnaJenis(jenis)} me-1">&nbsp;</span>${escapeHtml(jenis)}
            <span class="badge ${aktif ? 'bg-white text-primary' : 'bg-label-secondary'} ms-1">${n}</span>
          </button>`;
        }).join('');
      }

      document.addEventListener('click', function(e) {
        const chip = e.target.closest('.btn-legenda-jenis');
        if (!chip) return;
        const jenis = chip.dataset.jenis;
        searchInput.value = searchInput.value.toLowerCase().trim() === jenis.toLowerCase() ? '' : jenis;
        searchInput.dispatchEvent(new Event('input'));
      });

      function formatTanggal(tgl) {
        if (!tgl) return '-';
        const [yyyy, mm, dd] = tgl.substring(0, 10).split('-');
        return `${dd}/${mm}/${yyyy}`;
      }

      function tanggalStr(d) {
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
      }

      function formatTanggalSingkat(tgl) {
        if (!tgl) return '-';
        const [yyyy, mm, dd] = tgl.substring(0, 10).split('-').map(Number);
        return `${dd} ${NAMA_BULAN[mm - 1].substring(0, 3)} ${yyyy}`;
      }

      // ── Filter (search + tahun pelajaran) ────────────────────────────────────
      function dataTerfilter() {
        const q = searchInput.value.toLowerCase().trim();
        const tp = filterTahun.value;

        let filtered = allKalender.filter(cocokCakupan);
        if (tp) filtered = filtered.filter(r => r.tahun_pelajaran === tp);
        if (q) {
          filtered = filtered.filter(r =>
            r.jenis.toLowerCase().includes(q) ||
            (r.kegiatan || '').toLowerCase().includes(q) ||
            (r.label_cakupan || '').toLowerCase().includes(q)
          );
        }
        return filtered;
      }

      function eventsPadaTanggal(tglStr, data) {
        return data.filter(r => {
          const mulai = r.tanggal_mulai.substring(0, 10);
          const selesai = (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10);
          return tglStr >= mulai && tglStr <= selesai;
        });
      }

      searchInput.addEventListener('input', function() {
        renderTabel();
        renderKalenderBesar();
      });

      filterTahun.addEventListener('change', function() {
        editingRowId = null;
        renderTabel();
        renderKalenderBesar();
      });

      filterCakupan.addEventListener('change', function() {
        editingRowId = null;
        renderTabel();
        renderKalenderBesar();
      });

      // ── Render baris statis vs baris edit/tambah (Tabel) ─────────────────────
      function optionsJenis(selected) {
        return DAFTAR_JENIS.map(k =>
          `<option value="${k}" ${k === selected ? 'selected' : ''}>${k}</option>`
        ).join('');
      }

      // Sel cakupan pada baris tambah/ubah: Admin memilih
      // Umum atau sekolah tertentu; Operator tidak melihat
      // pilihan — agendanya terkunci ke sekolahnya sendiri
      // (server menegakkan hal yang sama).
      function selCakupanHtml(row) {
        if (!IS_ADMIN) {
          return badgeCakupan(row?.id ? row : {
            sekolah_id: 1,
            label_cakupan: 'Sekolah Saya'
          });
        }
        // Baris baru mengikuti saringan cakupan sekolah yang
        // sedang aktif agar hasil simpan tidak langsung
        // tersembunyi oleh saringannya sendiri.
        const terpilih = row?.sekolah_id ? String(row.sekolah_id) :
          (!row && /^\d+$/.test(filterCakupan.value) ? filterCakupan.value : '');
        const opsiSekolah = DAFTAR_SEKOLAH.map(s =>
          `<option value="${s.id}" ${String(s.id) === terpilih ? 'selected' : ''}>${escapeHtml(s.nama)}</option>`
        ).join('');
        return `<select class="form-select form-select-sm inp-sekolah" title="Cakupan agenda">
            <option value="" ${terpilih === '' ? 'selected' : ''}>Umum (semua sekolah)</option>
            ${opsiSekolah}
          </select>`;
      }

      function baseRowHtml(row, nomor) {
        const badgeJenis = `<span class="badge bg-label-${warnaJenis(row.jenis)}">${escapeHtml(row.jenis)}</span>`;
        const badgeLibur = row.is_libur ?
          '<span class="badge bg-label-danger">Ya</span>' :
          '<span class="badge bg-label-secondary">Tidak</span>';

        let aksi = '<div class="d-flex justify-content-center gap-2">';
        if (row.can_edit ?? true) {
          aksi += `<button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-edit-kalender"
                     data-id="${row.id}" title="Edit Kegiatan"><i class="ri ri-edit-box-line icon-22px"></i></button>`;
        }
        if (row.can_delete ?? true) {
          aksi +=
            `<button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-hapus-kalender"
                     data-id="${row.id}" title="Hapus Kegiatan"><i class="ri ri-delete-bin-7-line icon-22px"></i></button>`;
        }
        aksi += '</div>';

        const badgeSemester = row.jenis_semester === 'Ganjil' ?
          '<span class="badge bg-label-primary">Ganjil</span>' :
          '<span class="badge bg-label-info">Genap</span>';

        const selCheck = (row.can_delete ?? false) ?
          `<input type="checkbox" class="form-check-input check-baris" data-id="${row.id}" ${selectedIds.has(String(row.id)) ? 'checked' : ''}>` :
          '';

        return `
          <tr data-id="${row.id}">
            <td class="text-center">${selCheck}</td>
            <td class="text-center">${nomor}</td>
            <td>${formatTanggal(row.tanggal_mulai)}</td>
            <td>${formatTanggal(row.tanggal_selesai)}</td>
            <td>${badgeJenis}</td>
            <td>${badgeSemester}</td>
            <td>${badgeCakupan(row)}</td>
            <td class="text-center">${badgeLibur}</td>
            <td>${escapeHtml(row.kegiatan ?? '-')}</td>
            <td>${aksi}</td>
          </tr>`;
      }

      function editRowHtml(row, nomor) {
        const rentang = rentangTahunAktif();
        const minAttr = rentang ? `min="${rentang.mulai}"` : '';
        const maxAttr = rentang ? `max="${rentang.selesai}"` : '';
        const id = row?.id ?? '';
        const tglMulai = row?.tanggal_mulai ?? presetTanggalBaru ?? '';
        const tglSelesai = row?.tanggal_selesai ?? presetTanggalBaru ?? '';

        return `
          <tr data-id="${id}" data-editing="true">
            <td></td>
            <td class="text-center">${nomor}</td>
            <td><input type="text" class="form-control form-control-sm inp-mulai flatpickr-date" value="${escapeHtml(tglMulai)}" ${minAttr} ${maxAttr} placeholder="DD/MM/YYYY"></td>
            <td><input type="text" class="form-control form-control-sm inp-selesai flatpickr-date" value="${escapeHtml(tglSelesai)}" ${minAttr} ${maxAttr} placeholder="Opsional"></td>
            <td>
              <select class="form-select form-select-sm inp-jenis">
                ${optionsJenis(row?.jenis)}
              </select>
            </td>
            <td class="text-muted small">otomatis</td>
            <td>${selCakupanHtml(row)}</td>
            <td class="text-center">
              <div class="form-check form-switch d-flex justify-content-center mb-0">
                <input class="form-check-input inp-libur" type="checkbox" role="switch" ${row?.is_libur ? 'checked' : ''}>
              </div>
            </td>
            <td><input type="text" class="form-control form-control-sm inp-kegiatan" value="${escapeHtml(row?.kegiatan ?? '')}" placeholder="Kegiatan (opsional)"></td>
            <td>
              <div class="d-flex justify-content-center gap-2">
                <button class="btn btn-icon btn-text-success btn-sm rounded-pill btn-simpan-row" title="Simpan"><i class="ri ri-check-line icon-22px"></i></button>
                <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill btn-batal-row" title="Batal"><i class="ri ri-close-line icon-22px"></i></button>
              </div>
            </td>
          </tr>`;
      }

      function renderTabel() {
        perbaruiStatistikDanLegenda();
        const data = dataTerfilter();
        let rows = '';
        let nomor = 1;

        if (editingRowId === 'new') {
          rows += editRowHtml(null, '+');
        }

        if (!data.length && editingRowId !== 'new') {
          tbody.innerHTML = `<tr><td colspan="10" class="text-center py-5 text-muted">
            <i class="ri ri-calendar-line ri-36px d-block mb-2"></i>
            Belum ada kegiatan pada pilihan ini.<br>
            <small>${BOLEH_TAMBAH ? 'Klik <strong>Tambah Kegiatan</strong> untuk input manual' + (BOLEH_IMPOR ? ', atau <strong>Import Excel</strong> untuk memasukkan banyak kegiatan sekaligus.' : '.') : 'Agenda umum diisi Admin; agenda khusus sekolah diisi Operator Sekolah.'}</small>
            </td></tr>`;
          perbaruiBilahMassal();
          return;
        }

        data.forEach(row => {
          rows += (String(row.id) === String(editingRowId)) ?
            editRowHtml(row, nomor) :
            baseRowHtml(row, nomor);
          nomor++;
        });

        tbody.innerHTML = rows;
        siapkanTanggal(tbody);
        presetTanggalBaru = null;
        perbaruiBilahMassal();
      }

      // ── Pilihan massal (centang baris) ──────────────────────────────────────
      function perbaruiBilahMassal() {
        const bar = document.getElementById('bulk-bar');
        document.getElementById('bulk-count').textContent = selectedIds.size;
        bar.classList.toggle('d-none', selectedIds.size === 0);

        // Keadaan kotak centang kepala: mengikuti baris yang tampil
        const kepala = document.getElementById('check-semua');
        const tampilBisaHapus = dataTerfilter().filter(r => r.can_delete);
        const terpilihTampil = tampilBisaHapus.filter(r => selectedIds.has(String(r.id))).length;
        kepala.checked = tampilBisaHapus.length > 0 && terpilihTampil === tampilBisaHapus.length;
        kepala.indeterminate = terpilihTampil > 0 && terpilihTampil < tampilBisaHapus.length;
      }

      document.addEventListener('change', function(e) {
        if (e.target.classList?.contains('check-baris')) {
          const id = String(e.target.dataset.id);
          if (e.target.checked) selectedIds.add(id);
          else selectedIds.delete(id);
          perbaruiBilahMassal();
        }
      });

      document.getElementById('check-semua')?.addEventListener('change', function() {
        dataTerfilter().filter(r => r.can_delete).forEach(r => {
          if (this.checked) selectedIds.add(String(r.id));
          else selectedIds.delete(String(r.id));
        });
        renderTabel();
      });

      document.getElementById('btn-bulk-batal')?.addEventListener('click', function() {
        selectedIds.clear();
        renderTabel();
      });

      document.getElementById('btn-bulk-hapus')?.addEventListener('click', async function() {
        if (!selectedIds.size) return;

        const jumlah = selectedIds.size;
        const confirm = await Swal.fire({
          title: `Hapus ${jumlah} kegiatan?`,
          text: 'Kegiatan terpilih akan dihapus secara permanen!',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus Semua!',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-danger me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false
        });
        if (!confirm.isConfirmed) return;

        const btn = this;
        const ikonAsli = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menghapus...';

        let berhasil = 0;
        const gagal = [];
        for (const id of [...selectedIds]) {
          try {
            const res = await fetch(`/kalender-pendidikan/${id}`, {
              method: 'DELETE',
              headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                Accept: 'application/json'
              }
            });
            if (!res.ok) throw new Error();
            berhasil++;
            selectedIds.delete(id);
          } catch {
            gagal.push(id);
          }
        }

        btn.disabled = false;
        btn.innerHTML = ikonAsli;

        await Swal.fire({
          icon: gagal.length ? 'warning' : 'success',
          title: 'Hapus Massal Selesai',
          text: gagal.length ?
            `${berhasil} kegiatan terhapus, ${gagal.length} gagal dihapus.` :
            `${berhasil} kegiatan berhasil dihapus.`
        });

        editingRowId = null;
        await loadTabelKalender();
      });

      // ── Tambah baris baru ─────────────────────────────────────────────────
      document.getElementById('btn-tambah-kalender')?.addEventListener('click', function() {
        if (!filterTahun.value) {
          Swal.fire({
            icon: 'warning',
            title: 'Pilih tahun pelajaran dulu',
            text: 'Silakan pilih tahun pelajaran pada filter di atas sebelum menambah kegiatan baru.'
          });
          return;
        }
        if (editingRowId !== null) return;
        mulaiTambahBaris();
      });

      function mulaiTambahBaris(tanggal) {
        presetTanggalBaru = tanggal || null;
        editingRowId = 'new';
        if (currentView !== 'tabel') pindahKeViewTabel(false);
        renderTabel();
      }

      // ── Delegasi klik: edit / batal / simpan / hapus (Tabel) ─────────────────
      document.addEventListener('click', async function(e) {

        const editBtn = e.target.closest('.btn-edit-kalender');
        if (editBtn) {
          if (editingRowId !== null) return;
          editingRowId = editBtn.dataset.id;
          renderTabel();
          return;
        }

        const batalBtn = e.target.closest('.btn-batal-row');
        if (batalBtn) {
          editingRowId = null;
          renderTabel();
          return;
        }

        const simpanBtn = e.target.closest('.btn-simpan-row');
        if (simpanBtn) {
          await simpanBaris(simpanBtn.closest('tr'), simpanBtn);
          return;
        }

        const hapusBtn = e.target.closest('.btn-hapus-kalender');
        if (hapusBtn) {
          const id = hapusBtn.dataset.id;
          const confirm = await Swal.fire({
            title: 'Hapus data ini?',
            text: 'Data kegiatan akan dihapus secara permanen!',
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
                const res = await fetch(`/kalender-pendidikan/${id}`, {
                  method: 'DELETE',
                  headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json'
                  }
                });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Gagal menghapus data');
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
            editingRowId = null;
            loadTabelKalender();
          }
        }
      });

      // ── Simpan baris (create / update) ───────────────────────────────────────
      async function simpanBaris(tr, btn) {
        const id = tr.dataset.id;
        const isNew = !id;

        const tanggalMulai = tr.querySelector('.inp-mulai').value;
        const tanggalSelesaiInput = tr.querySelector('.inp-selesai').value;
        const jenis = tr.querySelector('.inp-jenis').value;
        const isLibur = tr.querySelector('.inp-libur').checked;
        const kegiatan = tr.querySelector('.inp-kegiatan').value;

        if (!tanggalMulai) {
          Swal.fire({
            icon: 'error',
            title: 'Tanggal mulai harus diisi'
          });
          return;
        }
        const tanggalSelesai = tanggalSelesaiInput || tanggalMulai;
        if (tanggalSelesai < tanggalMulai) {
          Swal.fire({
            icon: 'error',
            title: 'Tanggal selesai tidak boleh sebelum tanggal mulai'
          });
          return;
        }

        const rentang = rentangTahunAktif();
        if (!rentang) {
          Swal.fire({
            icon: 'error',
            title: 'Pilih tahun pelajaran terlebih dahulu',
            text: 'Rentang tanggal kegiatan mengikuti tahun pelajaran yang dipilih pada filter di atas.'
          });
          return;
        }
        if (tanggalMulai < rentang.mulai || tanggalSelesai > rentang.selesai) {
          Swal.fire({
            icon: 'error',
            title: 'Tanggal di luar rentang tahun pelajaran',
            text: `Tanggal harus berada di antara ${formatTanggal(rentang.mulai)} - ${formatTanggal(rentang.selesai)}`
          });
          return;
        }

        const formData = new FormData();
        formData.set('tanggal_mulai', tanggalMulai);
        formData.set('tanggal_selesai', tanggalSelesai);
        formData.set('jenis', jenis);
        formData.set('is_libur', isLibur ? '1' : '0');
        formData.set('kegiatan', kegiatan);
        formData.set('tahun_pelajaran', filterTahun.value);
        // Pilihan cakupan hanya ada untuk Admin; Operator
        // terkunci sekolahnya di server.
        const inpSekolah = tr.querySelector('.inp-sekolah');
        if (inpSekolah) formData.set('sekolah_id', inpSekolah.value);
        if (!isNew) formData.append('_method', 'PUT');

        const url = isNew ? '/kalender-pendidikan' : `/kalender-pendidikan/${id}`;
        const originalIcon = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
          const response = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'application/json'
            }
          });
          const res = await response.json();
          if (response.ok) {
            editingRowId = null;
            await loadTabelKalender();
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
          btn.disabled = false;
          btn.innerHTML = originalIcon;
        }
      }

      // ── Ringkasan Kalender Tahun Pelajaran (mini-kalender custom) ────────────

      function renderLegendKalender() {
        const legendEl = document.getElementById('legend-kalender');
        legendEl.innerHTML = DAFTAR_JENIS.map(k =>
          `<span class="badge bg-label-${warnaJenis(k)}"><i class="ri ri-checkbox-blank-circle-fill me-1"></i>${k}</span>`
        ).join('');
      }

      // Ambil kegiatan yang menyentuh bulan ini, tanggalnya "diclip" ke batas bulan
      // (kalau rentang aslinya melewati bulan lain, di bulan ini cuma tampil
      // potongan yang ada di bulan ini saja).
      function kegiatanUntukBulan(tahun, bulanIdx, data) {
        const bulanAwalStr = `${tahun}-${String(bulanIdx + 1).padStart(2, '0')}-01`;
        const hariTerakhir = new Date(tahun, bulanIdx + 1, 0).getDate();
        const bulanAkhirStr =
          `${tahun}-${String(bulanIdx + 1).padStart(2, '0')}-${String(hariTerakhir).padStart(2, '0')}`;

        return data
          .map(r => {
            const mulaiAsli = r.tanggal_mulai.substring(0, 10);
            const selesaiAsli = (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10);
            if (selesaiAsli < bulanAwalStr || mulaiAsli > bulanAkhirStr) return null;
            return {
              ...r,
              mulaiClip: mulaiAsli < bulanAwalStr ? bulanAwalStr : mulaiAsli,
              selesaiClip: selesaiAsli > bulanAkhirStr ? bulanAkhirStr : selesaiAsli
            };
          })
          .filter(Boolean)
          .sort((a, b) => a.mulaiClip.localeCompare(b.mulaiClip));
      }

      // Bulan tampil dijaga tetap di dalam rentang tahun
      // pelajaran terpilih (bila ada), agar navigasi tidak
      // keluar dari tahun yang sedang dilihat.
      function jepitBulanTampil() {
        const rentang = rentangTahunAktif();
        if (!rentang) return;
        const kunci = bulanTampil.tahun * 12 + bulanTampil.bulan;
        const [ta, ba] = rentang.mulai.split('-').map(Number);
        const [tb, bb] = rentang.selesai.split('-').map(Number);
        const kunciAwal = ta * 12 + (ba - 1);
        const kunciAkhir = tb * 12 + (bb - 1);
        const terjepit = Math.min(Math.max(kunci, kunciAwal), kunciAkhir);
        bulanTampil = {
          tahun: Math.floor(terjepit / 12),
          bulan: terjepit % 12
        };
      }

      function itemAgendaHtml(r) {
        const mulai = r.tanggal_mulai.substring(0, 10);
        const selesai = (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10);
        const [, mm, dd] = mulai.split('-').map(Number);
        const rentangTeks = mulai === selesai ?
          formatTanggalSingkat(mulai) :
          `${formatTanggalSingkat(mulai)} – ${formatTanggalSingkat(selesai)}`;
        return `
          <div class="kaldik-agenda-item" data-tgl="${mulai}" title="Lihat agenda tanggal ini">
            <div class="kaldik-agenda-tanggal">
              <span class="tgl">${dd}</span>
              <span class="bln">${NAMA_BULAN[mm - 1].substring(0, 3)}</span>
            </div>
            <div class="min-w-0">
              <div class="small fw-semibold ${r.is_libur ? 'text-danger' : ''}">${escapeHtml(r.kegiatan || r.jenis)}</div>
              <div class="small text-muted">${rentangTeks}${r.is_libur ? ' • Libur' : ''}</div>
              <div class="mt-1">
                <span class="badge bg-label-${warnaJenis(r.jenis)}">${escapeHtml(r.jenis)}</span>
                ${badgeCakupan(r)}
              </div>
            </div>
          </div>`;
      }

      function renderPanelAgenda(data) {
        const tglHariIni = tanggalStr(hariIni);
        const terdekat = data
          .filter(r => (r.tanggal_selesai || r.tanggal_mulai).substring(0, 10) >= tglHariIni)
          .sort((a, b) => a.tanggal_mulai.localeCompare(b.tanggal_mulai))
          .slice(0, 5);
        document.getElementById('agenda-terdekat').innerHTML = terdekat.length ?
          terdekat.map(itemAgendaHtml).join('') :
          '<div class="text-muted small">Tidak ada agenda mendatang pada pilihan ini.</div>';

        document.getElementById('judul-agenda-bulan').textContent =
          `Agenda ${NAMA_BULAN[bulanTampil.bulan]} ${bulanTampil.tahun}`;
        const bulanIni = kegiatanUntukBulan(bulanTampil.tahun, bulanTampil.bulan, data);
        document.getElementById('agenda-bulan-tampil').innerHTML = bulanIni.length ?
          bulanIni.map(itemAgendaHtml).join('') :
          '<div class="text-muted small">Belum ada agenda pada bulan ini.</div>';
      }

      function renderKalenderBesar() {
        renderLegendKalender();
        jepitBulanTampil();
        const {
          tahun,
          bulan
        } = bulanTampil;
        document.getElementById('judul-bulan-tampil').textContent = `${NAMA_BULAN[bulan]} ${tahun}`;

        const data = dataTerfilter();
        renderPanelAgenda(data);

        const jumlahHari = new Date(tahun, bulan + 1, 0).getDate();
        const offset = new Date(tahun, bulan, 1).getDay(); // 0=Minggu
        const tglHariIni = tanggalStr(hariIni);

        let selHtml = NAMA_HARI.map((h, i) =>
          `<div class="kaldik-hari-label ${i === 0 || i === 6 ? 'akhir-pekan' : ''}">${h}</div>`).join('');
        for (let i = 0; i < offset; i++) {
          selHtml += '<div class="kaldik-sel kosong"></div>';
        }

        for (let d = 1; d <= jumlahHari; d++) {
          const tglStr = `${tahun}-${String(bulan + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
          const hariKe = new Date(tahun, bulan, d).getDay();
          const events = eventsPadaTanggal(tglStr, data);
          const kelas = ['kaldik-sel'];
          if (hariKe === 0 || hariKe === 6) kelas.push('akhir-pekan');
          if (tglStr === tglHariIni) kelas.push('hari-ini');

          const chips = events.slice(0, 2).map(ev =>
            `<span class="kaldik-chip bg-label-${warnaJenis(ev.jenis)} ${ev.is_libur ? 'libur' : ''}">${escapeHtml(ev.kegiatan || ev.jenis)}</span>`
          ).join('');
          const lainnya = events.length > 2 ?
            `<div class="kaldik-lainnya">+${events.length - 2} agenda lagi</div>` : '';
          const titik = events.length ?
            `<div class="kaldik-titik">${events.slice(0, 4).map(ev => `<span class="bg-${warnaJenis(ev.jenis)}"></span>`).join('')}</div>` :
            '';

          selHtml += `
            <div class="${kelas.join(' ')}" data-tgl="${tglStr}">
              <span class="kaldik-nomor">${d}</span>
              ${chips}${lainnya}${titik}
            </div>`;
        }

        document.getElementById('kalender-besar').innerHTML = `<div class="kaldik-grid">${selHtml}</div>`;
      }

      // Klik tanggal di kalender / item panel agenda ->
      // tambah / lihat kegiatan hari itu
      document.getElementById('view-kalender-semester').addEventListener('click', function(e) {
        const cell = e.target.closest('.kaldik-sel[data-tgl], .kaldik-agenda-item[data-tgl]');
        if (!cell) return;

        const tglKlik = cell.dataset.tgl;
        const eventsHariItu = eventsPadaTanggal(tglKlik, allKalender.filter(cocokCakupan));

        if (eventsHariItu.length === 0) {
          if (!BOLEH_TAMBAH || editingRowId !== null) return;
          mulaiTambahBaris(tglKlik);
          return;
        }

        const listHtml = eventsHariItu.map(r => `
          <div class="d-flex justify-content-between align-items-start border-bottom py-2 text-start">
            <div>
              <div class="fw-semibold">
                <span class="badge bg-label-${warnaJenis(r.jenis)} me-1">${escapeHtml(r.jenis)}</span>
                ${badgeCakupan(r)}
              </div>
              <small class="text-muted">Semester ${r.jenis_semester ?? '-'} ${r.is_libur ? '• Libur' : ''}</small>
              ${r.kegiatan ? `<div class="small mt-1">${escapeHtml(r.kegiatan)}</div>` : ''}
            </div>
          </div>`).join('');

        Swal.fire({
          title: formatTanggal(tglKlik),
          html: `<div class="text-start">${listHtml}</div>`,
          showCancelButton: true,
          showConfirmButton: BOLEH_TAMBAH,
          confirmButtonText: 'Tambah Kegiatan Baru',
          cancelButtonText: 'Tutup',
          customClass: {
            confirmButton: 'btn btn-primary me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
        }).then(result => {
          if (result.isConfirmed) {
            if (editingRowId !== null) return;
            mulaiTambahBaris(tglKlik);
          }
        });
      });

      // ── Pengalih Kalender / Daftar ────────────────────────────────────────────
      // Bawaan kalender; pilihan terakhir pengguna diingat di
      // peramban. Perpindahan sesaat untuk mengisi baris baru
      // tidak menimpa pilihan tersimpan itu.
      const KUNCI_TAMPILAN = 'kaldik-tampilan';

      function simpanPilihanTampilan(view) {
        try {
          localStorage.setItem(KUNCI_TAMPILAN, view);
        } catch (e) { /* penyimpanan peramban tidak tersedia */ }
      }

      function pindahKeViewTabel(simpanPilihan = true) {
        currentView = 'tabel';
        document.getElementById('view-tabel-kalender').classList.remove('d-none');
        document.getElementById('view-kalender-semester').classList.add('d-none');
        document.getElementById('btn-view-tabel').classList.replace('btn-outline-primary', 'btn-primary');
        document.getElementById('btn-view-kalender').classList.replace('btn-primary', 'btn-outline-primary');
        if (simpanPilihan) simpanPilihanTampilan('tabel');
      }

      function pindahKeViewKalender(simpanPilihan = true) {
        currentView = 'kalender';
        document.getElementById('view-tabel-kalender').classList.add('d-none');
        document.getElementById('view-kalender-semester').classList.remove('d-none');
        document.getElementById('btn-view-kalender').classList.replace('btn-outline-primary', 'btn-primary');
        document.getElementById('btn-view-tabel').classList.replace('btn-primary', 'btn-outline-primary');
        if (simpanPilihan) simpanPilihanTampilan('kalender');
        renderKalenderBesar();
      }

      document.getElementById('btn-view-tabel').addEventListener('click', function() {
        pindahKeViewTabel();
      });
      document.getElementById('btn-view-kalender').addEventListener('click', function() {
        pindahKeViewKalender();
      });

      // ── Navigasi bulan kalender ───────────────────────────────────────────────
      function geserBulan(delta) {
        const kunci = bulanTampil.tahun * 12 + bulanTampil.bulan + delta;
        bulanTampil = {
          tahun: Math.floor(kunci / 12),
          bulan: ((kunci % 12) + 12) % 12
        };
        renderKalenderBesar();
      }

      document.getElementById('btn-bulan-sebelumnya').addEventListener('click', function() {
        geserBulan(-1);
      });
      document.getElementById('btn-bulan-berikutnya').addEventListener('click', function() {
        geserBulan(1);
      });
      document.getElementById('btn-bulan-ini').addEventListener('click', function() {
        bulanTampil = {
          tahun: hariIni.getFullYear(),
          bulan: hariIni.getMonth()
        };
        renderKalenderBesar();
      });

      // ── Download PDF (modal pilihan libur mingguan + model) ──────────────────
      const HARI_OPSI = [{
          value: 0,
          label: 'Minggu'
        },
        {
          value: 1,
          label: 'Senin'
        },
        {
          value: 2,
          label: 'Selasa'
        },
        {
          value: 3,
          label: 'Rabu'
        },
        {
          value: 4,
          label: 'Kamis'
        },
        {
          value: 5,
          label: "Jum'at"
        },
        {
          value: 6,
          label: 'Sabtu'
        },
      ];

      document.getElementById('btn-download-pdf')?.addEventListener('click', async function() {
        if (!filterTahun.value) {
          Swal.fire({
            icon: 'warning',
            title: 'Pilih tahun pelajaran dulu',
            text: 'Silakan pilih tahun pelajaran pada filter di atas sebelum mengunduh PDF.'
          });
          return;
        }

        let liburMingguanTerpilih = [0]; // default: Minggu

        const checkboxHtml = HARI_OPSI.map(h => `
          <label class="d-flex align-items-center gap-2 mb-2" style="text-align:left;">
            <input type="checkbox" class="form-check-input chk-libur-mingguan" value="${h.value}" ${h.value === 0 ? 'checked' : ''}>
            <span>${h.label}</span>
          </label>`).join('');

        const result = await Swal.fire({
          title: 'Download Kalender Pendidikan',
          html: `
            <div style="text-align:left;">
              <p class="mb-1 fw-semibold">Tempat (untuk tanda tangan, khusus Model Tabel):</p>
              <input type="text" id="input-tempat-ttd" class="form-control form-control-sm mb-3"
                placeholder="Kosongkan untuk diisi tulis tangan">
              <p class="mb-2 fw-semibold">Pilih hari libur mingguan:</p>
              <div>${checkboxHtml}</div>
            </div>`,
          showDenyButton: true,
          showCancelButton: true,
          confirmButtonText: 'Model Tabel',
          denyButtonText: 'Model Kalender',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-primary me-2',
            denyButton: 'btn btn-outline-primary me-2',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
          didOpen: () => {
            document.querySelectorAll('.chk-libur-mingguan').forEach(chk => {
              chk.addEventListener('change', () => {
                liburMingguanTerpilih = Array.from(document.querySelectorAll(
                  '.chk-libur-mingguan:checked')).map(c => c.value);
              });
            });
          }
        });

        if (!result.isConfirmed && !result.isDenied) return; // Batal

        const tempatTtd = document.getElementById('input-tempat-ttd')?.value.trim() || '';

        const rute = result.isConfirmed ? '/kalender-pendidikan/cetak-tabel' : '/kalender-pendidikan/cetak';
        const params = new URLSearchParams({
          tahun_pelajaran: filterTahun.value,
          libur_mingguan: liburMingguanTerpilih.join(','),
          tempat: tempatTtd,
          // Cetak Admin mengikuti saringan cakupan: sekolah
          // tertentu = umum + agenda sekolah itu; Semua/Umum
          // = agenda umum saja. Pengguna sekolah selalu
          // mencetak umum + agenda sekolahnya (server).
          sekolah_id: IS_ADMIN && /^\d+$/.test(filterCakupan.value) ? filterCakupan.value : ''
        });
        window.location.href = `${rute}?${params.toString()}`;
      });

      // ── Import Excel ────────────────────────────────────────────────────────
      const modalImport = document.getElementById('modal-import-kalender');
      modalImport?.addEventListener('show.bs.modal', function() {
        document.getElementById('import-info-tahun').textContent = filterTahun.value || '(belum dipilih)';
        document.getElementById('file-import-kalender').value = '';
      });

      document.getElementById('btn-proses-import')?.addEventListener('click', async function() {
        if (!filterTahun.value) {
          Swal.fire({
            icon: 'warning',
            title: 'Pilih tahun pelajaran dulu',
            text: 'Silakan pilih tahun pelajaran pada filter di atas sebelum mengimpor.'
          });
          return;
        }

        const fileInput = document.getElementById('file-import-kalender');
        if (!fileInput.files.length) {
          Swal.fire({
            icon: 'warning',
            title: 'File belum dipilih',
            text: 'Pilih file Excel yang akan diimpor.'
          });
          return;
        }

        const formData = new FormData();
        formData.set('file_excel', fileInput.files[0]);
        formData.set('tahun_pelajaran', filterTahun.value);

        const btn = this;
        const ikonAsli = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengimpor...';

        try {
          const response = await fetch('/kalender-pendidikan/import', {
            method: 'POST',
            body: formData,
            headers: {
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'application/json'
            }
          });
          const res = await response.json();
          if (!response.ok) throw new Error(res.message || 'Gagal mengimpor file');

          window.bootstrap?.Modal?.getInstance(modalImport)?.hide();

          let html = `<p>${escapeHtml(res.message)}</p>`;
          if (res.errors && res.errors.length) {
            html += '<ul style="text-align:left">' + res.errors.map(e => `<li>${escapeHtml(e)}</li>`).join('') + '</ul>';
          }
          await Swal.fire({
            icon: res.errors && res.errors.length ? 'warning' : 'success',
            title: 'Import Selesai',
            html
          });

          await loadTabelKalender();
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Import Gagal',
            text: err.message
          });
        } finally {
          btn.disabled = false;
          btn.innerHTML = ikonAsli;
        }
      });

      try {
        if (localStorage.getItem(KUNCI_TAMPILAN) === 'tabel') pindahKeViewTabel(false);
      } catch (e) { /* tetap tampilan kalender bawaan */ }

      loadTabelKalender();
    });
  </script>
@endsection
