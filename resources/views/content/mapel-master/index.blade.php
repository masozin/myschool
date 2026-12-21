@extends('layouts/layoutMaster')

@section('title', 'Data Master — Mata Pelajaran')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Data Master Mata Pelajaran</h5>
      <a href="{{ route('mapel.dapodik') }}" class="btn btn-outline-primary btn-sm ms-auto me-2">
        <i class="icon-base ri ri-links-line me-1"></i> Pemetaan Dapodik
      </a>
      <button class="btn btn-primary btn-sm waves-effect waves-light" data-bs-toggle="modal"
        data-bs-target="#modal_mapel" id="btn-tambah">
        <i class="icon-base ri ri-add-line me-1"></i> Tambah
      </button>
    </div>
    <div class="card-body">
      <div class="table-responsive text-nowrap">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr>
              <th>No</th>
              <th>Nama Mata Pelajaran</th>
              <th>Singkatan</th>
              <th>Sub Nama</th>
              <th>Kelompok</th>
              <th>Jenjang</th>
              <th>Pemetaan Dapodik</th>
              <th>Status</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody id="tbody_mapel">
            <tr>
              <td colspan="8" class="text-center py-4">
                <div class="spinner-border spinner-border-sm me-2" role="status"></div>Memuat data...
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- ═══ MODAL (dulu offcanvas; diganti modal biasa atas
       perintah pemilik 2026-12-09 supaya tidak sempit) ═══ --}}
  <div class="modal fade" id="modal_mapel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header border-bottom">
          <h5 class="modal-title" id="offcanvas_label">Tambah Mata Pelajaran</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <form id="form_mapel">
        <input type="hidden" id="mapel_id">

        {{-- Jenis Mapel di paling atas (rancangan pemilik
             2026-12-09): biasa atau induk/gabungan; isian di
             bawahnya menyesuaikan pilihan ini. --}}
        <div class="mb-4">
          <label class="form-label fw-semibold d-block mb-2">Jenis Mapel</label>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="mapel_jenis" id="jenis_biasa" value="biasa" checked />
            <label class="form-check-label" for="jenis_biasa">Mapel Biasa</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="mapel_jenis" id="jenis_gabungan" value="gabungan" />
            <label class="form-check-label" for="jenis_gabungan">Mapel Induk / Gabungan</label>
          </div>
        </div>

        <div class="row">
          {{-- Kelompok --}}
          <div class="col-md-6">
            <div class="form-floating form-floating-outline mb-4">
              <select class="form-select" id="mapel_kelompok_id" name="mapel_kelompok_id">
                <option value="">— Pilih Kelompok —</option>
                @foreach ($mapelKelompok as $k)
                  <option value="{{ $k->id }}">{{ $k->nama }}</option>
                @endforeach
                {{-- diisi JS --}}
              </select>
              <label>Kelompok Mapel</label>
            </div>
          </div>

          {{-- Singkatan --}}
          <div class="col-md-6">
            <div class="form-floating form-floating-outline mb-4">
              <input type="text" class="form-control" id="mapel_singkat" name="nama_singkat" placeholder="PAI"
                maxlength="20" />
              <label>Singkatan <small class="text-muted">(opsional)</small></label>
            </div>
          </div>
        </div>

        {{-- Nama --}}
        <div class="form-floating form-floating-outline mb-4">
          <input type="text" class="form-control" id="mapel_nama" name="nama" placeholder="Pendidikan Agama Islam"
            maxlength="100" />
          <label>Nama Mata Pelajaran</label>
        </div>

        <div class="row">
          {{-- Sub Nama: hanya mapel biasa — mapel induk bersifat
               netral sehingga sub namanya selalu kosong. --}}
          <div class="col-md-6" id="bungkus-sub">
            <div class="form-floating form-floating-outline mb-4">
              <input type="text" class="form-control" id="mapel_sub" name="nama_sub_mapel" placeholder="Islam"
                maxlength="100" />
              <label>Sub Nama <small class="text-muted">(opsional — mis. pecahan agama: Islam, Kristen)</small></label>
            </div>
          </div>

          {{-- Mapel Induk: hanya mapel biasa. Grup mapel ini
               otomatis mengikuti grup induk yang dipilih. --}}
          <div class="col-md-6" id="bungkus-induk">
            <div class="form-floating form-floating-outline mb-4">
              <select class="form-select" id="mapel_induk_id">
                <option value="">— Tidak dimasukkan ke mapel induk —</option>
              </select>
              <label>Mapel Induk <small class="text-muted">(opsional — bila mapel ini cabang dari mapel gabungan)</small></label>
            </div>
          </div>
        </div>

        {{-- Nama Grup Induk: hanya mapel induk/gabungan — nama
             keluarga yang diwarisi seluruh cabangnya. --}}
        <div class="form-floating form-floating-outline mb-4 d-none" id="bungkus-grup">
          <input type="text" class="form-control" id="mapel_grup_induk" name="grup_induk" placeholder="AGAMA"
            maxlength="30" />
          <label>Nama Grup Induk <small class="text-muted">(mis. AGAMA / SENI — berlaku untuk induk ini dan semua cabangnya)</small></label>
        </div>

        {{-- Status --}}
        <div class="mb-5">
          <label class="switch">
            <input type="checkbox" class="switch-input" id="mapel_aktif" checked />
            <span class="switch-toggle-slider">
              <span class="switch-on"><i class="icon-base ri ri-check-line"></i></span>
              <span class="switch-off"><i class="icon-base ri ri-close-line"></i></span>
            </span>
            <span class="switch-label" id="label_aktif">Aktif</span>
          </label>
        </div>

        {{-- Jenjang ─ dynamic rows --}}
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="form-label mb-0 fw-semibold">Jenjang & Rentang Kelas</label>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btn-add-jenjang">
              <i class="icon-base ri ri-add-line"></i> Tambah
            </button>
          </div>
          <div id="jenjang_rows"></div>
        </div>

            <div class="mt-4">
              <button type="submit" class="btn btn-primary me-2" id="btn-simpan">Simpan</button>
              <button type="reset" class="btn btn-outline-danger" data-bs-dismiss="modal">Batal</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>


  {{-- Modal pemetaan ke mapel Dapodik: dropdown Select2 AJAX
       mencari di katalog (maks 30 hasil), katalog ribuan baris
       tidak dimuat ke halaman. --}}
  <div class="modal fade" id="modal_petakan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header border-bottom">
          <h5 class="modal-title">Petakan ke Mapel Dapodik</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted mb-3">
            Mapel MySchool: <strong id="petakan_nama_master"></strong><br>
            Ketik nama atau kode mapel Dapodik, lalu pilih. Mapel wali kelas seperti
            Matematika dipetakan ke mapel aslinya di Dapodik, bukan ke Guru Kelas.
          </p>
          <select id="petakan_pilihan" class="form-select" style="width: 100%;"></select>
          <div class="mt-4">
            <button type="button" class="btn btn-primary me-2" id="btn-petakan-simpan">Petakan</button>
            <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">Batal</button>
          </div>
        </div>
      </div>
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const csrf = document.querySelector('meta[name="csrf-token"]').content;
      const tbody = document.getElementById('tbody_mapel');
      const form = document.getElementById('form_mapel');
      const canvas = document.getElementById('modal_mapel');

      let saveMode = 'add';
      let globalId = null;
      let tableData = [];
      let kelompokData = [];

      const jenjangOptions = ['SD', 'SMP', 'SMA', 'SMK'];

      // ─── Helper fetch ──────────────────────────────────────────────────────────
      async function apiFetch(url, method = 'GET', body = null) {
        const opts = {
          method,
          headers: {
            'X-CSRF-TOKEN': csrf,
            'Accept': 'application/json',
            'Content-Type': 'application/json',
          },
        };
        if (body) opts.body = JSON.stringify(body);
        return fetch(url, opts);
      }

      // ─── Render tabel ──────────────────────────────────────────────────────────
      function renderTable(data) {
        if (!data.length) {
          tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4">Belum ada data.</td></tr>';
          return;
        }

        tbody.innerHTML = data.map((row, index) => {
          const badges = row.jenjang.length ?
            row.jenjang.map(j => `<span class="badge bg-label-info me-1">${escHtml(j)}</span>`).join('') :
            '<span class="text-muted">—</span>';

          const tooltip = row.jenjang_detail.map(j =>
            `${j.jenjang} (Kls ${j.kelas_mulai}–${j.kelas_selesai})`
          ).join(', ');

          return `
        <tr>
          <td><span class="badge bg-label-secondary">${index + 1}</span></td>
          <td>${escHtml(row.nama ?? '—')}</td>
          <td>${escHtml(row.nama_singkat ?? '—')}</td>
          <td>${escHtml(row.nama_sub_mapel ?? '—')}${row.grup_induk ? `<br><small class="text-muted">Grup: ${escHtml(row.grup_induk)}</small>` : ''}${row.is_gabungan ? `<br><small class="text-primary">Mapel gabungan (induk)</small>` : ''}${row.induk_nama ? `<br><small class="text-muted">Induk: ${escHtml(row.induk_nama)}</small>` : ''}</td>
          <td>
            <span class="fw-medium">${escHtml(row.kelompok_nama ?? '—')}</span><br>
          </td>
          <td title="${escHtml(tooltip)}">${badges}</td>
          <td>${selPemetaan(row)}</td>
          <td>
            <span class="badge ${row.is_aktif ? 'bg-label-success' : 'bg-label-secondary'}">
              ${row.is_aktif ? 'Aktif' : 'Tidak Aktif'}
            </span>
          </td>
          <td>
            <button class="btn btn-icon btn-text-primary btn-sm rounded-pill btn-edit"
              data-id="${row.id}">
              <i class="icon-base ri ri-edit-line icon-18px"></i>
            </button>
            <button class="btn btn-icon btn-text-danger btn-sm rounded-pill btn-hapus"
              data-id="${row.id}" data-nama="${escHtml(row.nama)}">
              <i class="icon-base ri ri-delete-bin-line icon-18px"></i>
            </button>
          </td>
        </tr>`;
        }).join('');

        // Re-bind event setelah render
        bindEditHapus();
        bindPemetaan();
      }

      // ─── Load data ─────────────────────────────────────────────────────────────
      async function loadData() {
        try {
          const res = await apiFetch('/mapel/table');
          tableData = await res.json();
          renderTable(tableData);
        } catch {
          tbody.innerHTML = '<tr><td colspan="8" class="text-center text-danger py-4">Gagal memuat data.</td></tr>';
        }
      }

      loadData();

      // ─── Pemetaan Dapodik ────────────────────────────────────────────────────
      function esc(teks) {
        return String(teks ?? '').replace(/[&<>"']/g, c => ({
          '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
      }

      function selPemetaan(row) {
        if (row.kode_dapodik) {
          return `<span class="badge bg-label-success" style="white-space: normal; text-align: left; line-height: 1.35;">${esc(row.dapodik_nama ?? 'Terpetakan')} (${escHtml(row.kode_dapodik)})</span>
            <button class="btn btn-outline-danger btn-sm ms-1 btn-lepas-petakan" data-id="${row.id}">Lepas</button>`;
        }
        const saran = row.saran_kode ?
          `<br><small class="text-muted">Saran: ${esc(row.saran_nama)} (${escHtml(row.saran_kode)})</small>` : '';
        return `<span class="badge bg-label-warning">Belum terpetakan</span>
          <button class="btn btn-outline-primary btn-sm ms-1 btn-petakan" data-id="${row.id}">Petakan</button>${saran}`;
      }

      let petakanMasterId = null;

      function bindPemetaan() {
        document.querySelectorAll('.btn-petakan').forEach(btn => {
          btn.addEventListener('click', function() {
            const row = tableData.find(r => String(r.id) === String(this.dataset.id));
            if (!row) return;
            petakanMasterId = row.id;
            document.getElementById('petakan_nama_master').textContent = row.nama;
            const sel = $('#petakan_pilihan');
            sel.empty();
            if (row.saran_kode) {
              sel.append(new Option(`${row.saran_nama} (${row.saran_kode})`, row.saran_kode, true, true));
            }
            sel.trigger('change');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal_petakan')).show();
          });
        });

        document.querySelectorAll('.btn-lepas-petakan').forEach(btn => {
          btn.addEventListener('click', async function() {
            const row = tableData.find(r => String(r.id) === String(this.dataset.id));
            const konfirm = await Swal.fire({
              icon: 'warning',
              title: 'Lepas Pemetaan?',
              html: `Pemetaan <strong>${esc(row?.nama ?? '')}</strong> ke Dapodik akan dilepas.`,
              showCancelButton: true,
              confirmButtonText: 'Ya, Lepas',
              cancelButtonText: 'Batal',
              customClass: {
                confirmButton: 'btn btn-danger me-3',
                cancelButton: 'btn btn-outline-secondary',
              },
              buttonsStyling: false,
            });
            if (!konfirm.isConfirmed) return;
            try {
              const res = await apiFetch('/mapel/dapodik/lepas', 'POST', {
                mapel_master_id: this.dataset.id
              });
              const data = await res.json().catch(() => ({}));
              if (!res.ok) throw new Error(data.message ?? `Gagal (${res.status}).`);
              Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: data.message,
                timer: 2000,
                showConfirmButton: false
              });
              loadData();
            } catch (err) {
              Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: err.message
              });
            }
          });
        });
      }

      $('#petakan_pilihan').select2({
        placeholder: 'Ketik nama atau kode mapel Dapodik…',
        minimumInputLength: 2,
        dropdownParent: $('#modal_petakan'),
        ajax: {
          url: '/mapel/dapodik/cari',
          dataType: 'json',
          delay: 300,
          data: function(params) {
            return {
              q: params.term,
              master_id: petakanMasterId
            };
          },
          processResults: function(data) {
            return {
              results: data.results ?? []
            };
          },
          cache: true
        }
      });

      document.getElementById('btn-petakan-simpan').addEventListener('click', async function() {
        const kode = $('#petakan_pilihan').val();
        if (!kode) {
          Swal.fire({
            icon: 'warning',
            title: 'Perhatian',
            text: 'Pilih dulu mapel Dapodiknya.'
          });
          return;
        }
        this.disabled = true;
        try {
          const res = await apiFetch('/mapel/dapodik/petakan', 'POST', {
            mapel_master_id: petakanMasterId,
            kode_dapodik: parseInt(kode)
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.message ?? `Gagal (${res.status}).`);
          bootstrap.Modal.getInstance(document.getElementById('modal_petakan'))?.hide();
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          loadData();
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: err.message
          });
        } finally {
          this.disabled = false;
        }
      });

      // ─── Jenjang rows ──────────────────────────────────────────────────────────
      function buildJenjangRow(data = {}) {
        const opts = jenjangOptions.map(j =>
          `<option value="${j}" ${data.jenjang === j ? 'selected' : ''}>${j}</option>`
        ).join('');

        const div = document.createElement('div');
        div.className = 'row g-2 align-items-center mb-2 jenjang-row';
        div.innerHTML = `
      <div class="col-4">
        <select class="form-select form-select-sm">
          <option value="">Jenjang</option>${opts}
        </select>
      </div>
      <div class="col-3">
        <input type="number" class="form-control form-control-sm" placeholder="Kls Mulai"
          min="1" max="12" value="${escHtml(data.kelas_mulai ?? '')}">
      </div>
      <div class="col-3">
        <input type="number" class="form-control form-control-sm" placeholder="Kls Selesai"
          min="1" max="12" value="${escHtml(data.kelas_selesai ?? '')}">
      </div>
      <div class="col-2 text-end">
        <button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-remove-jenjang">
          <i class="icon-base ri ri-delete-bin-line"></i>
        </button>
      </div>`;

        div.querySelector('.btn-remove-jenjang').addEventListener('click', () => div.remove());
        return div;
      }

      document.getElementById('btn-add-jenjang').addEventListener('click', () => {
        document.getElementById('jenjang_rows').appendChild(buildJenjangRow());
      });

      function getJenjangPayload() {
        return [...document.querySelectorAll('.jenjang-row')].map(row => {
          const [sel, mulai, selesai] = row.querySelectorAll('select, input');
          return {
            jenjang: sel.value,
            kelas_mulai: parseInt(mulai.value),
            kelas_selesai: parseInt(selesai.value),
          };
        });
      }

      function clearJenjangRows() {
        document.getElementById('jenjang_rows').innerHTML = '';
      }

      // ─── Switch aktif label ────────────────────────────────────────────────────
      document.getElementById('mapel_aktif').addEventListener('change', function() {
        document.getElementById('label_aktif').innerText = this.checked ? 'Aktif' : 'Tidak Aktif';
      });

      // ─── Tombol Tambah ─────────────────────────────────────────────────────────
      document.getElementById('btn-tambah').addEventListener('click', () => {
        saveMode = 'add';
        globalId = null;
        form.reset();
        clearJenjangRows();
        document.getElementById('offcanvas_label').innerText = 'Tambah Mata Pelajaran';
        document.getElementById('label_aktif').innerText = 'Aktif';
        document.getElementById('mapel_aktif').checked = true;
        aturJenisMapel('biasa');
        isiPilihanInduk(null);
      });

      // Pilihan mapel induk: hanya master tertanda gabungan,
      // dan bukan mapel yang sedang disunting itu sendiri.
      function isiPilihanInduk(terpilih) {
        const sel = document.getElementById('mapel_induk_id');
        sel.innerHTML = '<option value="">— Tidak dimasukkan ke mapel induk —</option>';
        tableData.filter(r => r.is_gabungan && String(r.id) !== String(globalId)).forEach(r => {
          const opt = document.createElement('option');
          opt.value = r.id;
          opt.textContent = r.nama + (r.nama_sub_mapel ? ' — ' + r.nama_sub_mapel : '');
          sel.appendChild(opt);
        });
        sel.value = terpilih ?? '';
      }

      // Jenis mapel terpilih (radio di bagian atas formulir).
      function jenisMapel() {
        return document.querySelector('input[name="mapel_jenis"]:checked')?.value ?? 'biasa';
      }

      // Mode jenis mapel: gabungan menampilkan isian Nama Grup
      // Induk dan menyembunyikan Sub Nama + pilihan induk (induk
      // bersifat netral); biasa sebaliknya — grupnya otomatis
      // mengikuti induk yang dipilih (ditegakkan server).
      function aturModeJenis() {
        const gabungan = jenisMapel() === 'gabungan';
        document.getElementById('bungkus-induk').classList.toggle('d-none', gabungan);
        document.getElementById('bungkus-sub').classList.toggle('d-none', gabungan);
        document.getElementById('bungkus-grup').classList.toggle('d-none', !gabungan);
      }
      document.querySelectorAll('input[name="mapel_jenis"]').forEach(r => r.addEventListener('change', aturModeJenis));

      function aturJenisMapel(jenis) {
        document.getElementById(jenis === 'gabungan' ? 'jenis_gabungan' : 'jenis_biasa').checked = true;
        aturModeJenis();
      }

      // ─── Bind edit & hapus ──────────────────────────────────────────────────────
      function bindEditHapus() {

        // Edit
        document.querySelectorAll('.btn-edit').forEach(btn => {
          btn.addEventListener('click', function() {
            const data = tableData.find(r => String(r.id) === String(this.dataset.id));
            if (!data) return;

            saveMode = 'edit';
            globalId = data.id;

            document.getElementById('offcanvas_label').innerText = 'Edit Mata Pelajaran';
            document.getElementById('mapel_id').value = data.id;
            document.getElementById('mapel_kelompok_id').value = data.kelompok_id ?? '';
            document.getElementById('mapel_nama').value = data.nama ?? '';
            document.getElementById('mapel_singkat').value = data.nama_singkat ?? '';
            document.getElementById('mapel_sub').value = data.nama_sub_mapel ?? '';
            document.getElementById('mapel_grup_induk').value = data.grup_induk ?? '';
            aturJenisMapel(data.is_gabungan ? 'gabungan' : 'biasa');
            isiPilihanInduk(data.induk_id);
            document.getElementById('mapel_aktif').checked = !!data.is_aktif;
            document.getElementById('label_aktif').innerText = data.is_aktif ? 'Aktif' : 'Tidak Aktif';

            clearJenjangRows();
            const container = document.getElementById('jenjang_rows');
            data.jenjang_detail.forEach(j => container.appendChild(buildJenjangRow(j)));

            bootstrap.Modal.getOrCreateInstance(canvas).show();
          });
        });

        // Hapus
        document.querySelectorAll('.btn-hapus').forEach(btn => {
          btn.addEventListener('click', async function() {
            const {
              id,
              nama
            } = this.dataset;
            const konfirm = await Swal.fire({
              icon: 'warning',
              title: 'Hapus Mata Pelajaran?',
              html: `<strong>${escHtml(nama)}</strong> akan dihapus permanen.`,
              showCancelButton: true,
              confirmButtonText: 'Ya, Hapus',
              cancelButtonText: 'Batal',
              customClass: {
                confirmButton: 'btn btn-danger me-3',
                cancelButton: 'btn btn-outline-secondary',
              },
              buttonsStyling: false,
            });
            if (!konfirm.isConfirmed) return;

            try {
              const res = await apiFetch(`/mapel/${id}`, 'DELETE');
              const data = await res.json();
              if (res.ok) {
                Swal.fire({
                  icon: 'success',
                  title: 'Berhasil',
                  text: data.message,
                  timer: 2000,
                  showConfirmButton: false
                });
                loadData();
              } else throw new Error(data.message);
            } catch (err) {
              Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: err.message
              });
            }
          });
        });
      }

      // ─── Submit form ───────────────────────────────────────────────────────────
      form.addEventListener('submit', async function(e) {
        e.preventDefault();

        const btn = document.getElementById('btn-simpan');
        const payload = {
          mapel_kelompok_id: document.getElementById('mapel_kelompok_id').value,
          nama: document.getElementById('mapel_nama').value.trim(),
          nama_singkat: document.getElementById('mapel_singkat').value.trim() || null,
          nama_sub_mapel: document.getElementById('mapel_sub').value.trim() || null,
          grup_induk: document.getElementById('mapel_grup_induk').value.trim() || null,
          is_gabungan: jenisMapel() === 'gabungan',
          induk_id: jenisMapel() === 'gabungan' ? null : (document.getElementById('mapel_induk_id').value || null),
          is_aktif: document.getElementById('mapel_aktif').checked,
          jenjang: getJenjangPayload(),
        };

        // Validasi sederhana sisi klien
        if (!payload.mapel_kelompok_id || !payload.nama) {
          Swal.fire({
            icon: 'warning',
            title: 'Perhatian',
            text: 'Kelompok, dan nama wajib diisi.'
          });
          return;
        }
        if (!payload.jenjang.length) {
          Swal.fire({
            icon: 'warning',
            title: 'Perhatian',
            text: 'Minimal satu jenjang harus ditambahkan.'
          });
          return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';

        try {
          const url = saveMode === 'add' ? '/mapel' : `/mapel/${globalId}`;
          const method = saveMode === 'add' ? 'POST' : 'PUT';
          const res = await apiFetch(url, method, payload);
          const data = await res.json();

          if (res.ok) {
            Swal.fire({
              icon: 'success',
              title: 'Berhasil',
              text: data.message,
              timer: 2000,
              showConfirmButton: false
            });
            bootstrap.Modal.getInstance(canvas)?.hide();
            form.reset();
            clearJenjangRows();
            loadData();
          } else if (res.status === 422) {
            const errors = Object.values(data.errors).flat().join('\n');
            Swal.fire({
              icon: 'error',
              title: 'Validasi Gagal',
              text: errors
            });
          } else {
            throw new Error(data.message ?? 'Terjadi kesalahan.');
          }
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: err.message
          });
        } finally {
          btn.disabled = false;
          btn.innerHTML = 'Simpan';
        }
      });

    });
  </script>
@endsection
