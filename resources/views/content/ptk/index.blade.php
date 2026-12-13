@extends('layouts/layoutMaster')

@section('title', 'Data PTK')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/animate-css/animate.scss', 'resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/flatpickr/flatpickr.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/flatpickr/flatpickr.js'])
@endsection

@section('page-style')
  <style>
    .ptk-tab-bungkus { overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none;
      -webkit-mask-image: linear-gradient(to right, black calc(100% - 2rem), transparent);
      mask-image: linear-gradient(to right, black calc(100% - 2rem), transparent); }
    .ptk-tab-bungkus::-webkit-scrollbar { display: none; }
    .ptk-tab-bungkus .btn-group { flex-wrap: nowrap; }
    .ptk-tab-bungkus .tab-ptk { white-space: nowrap; }
    .ptk-tabel-bungkus { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    #tabel-ptk td, #tabel-ptk th { vertical-align: middle; }
    .ptk-nama-teks { min-width: 0; overflow-wrap: break-word; word-break: normal; }
    .ptk-petunjuk-geser { display: none; }
    @media (max-width: 767.98px) {
      .ptk-toolbar .btn-tambah { width: 100%; }
      .ptk-petunjuk-geser { display: block; }
      /* Layar sempit: tabel digeser mendatar (scroll-x) dengan lebar
         kolom tetap yang wajar, bukan dipaksa muat sampai nama
         membungkus huruf per huruf. */
      #tabel-ptk { width: 720px; min-width: 720px; }
      #tabel-ptk th, #tabel-ptk td { padding: .5rem .6rem; }
      #tabel-ptk .kolom-nomor { width: 44px; }
      #tabel-ptk .kolom-nama { width: 260px; min-width: 260px; }
      #tabel-ptk .kolom-jk { width: 56px; }
      #tabel-ptk .kolom-jabatan { width: 190px; min-width: 190px; }
      #tabel-ptk .kolom-sekolah { width: 200px; min-width: 200px; }
      #tabel-ptk .kolom-aksi { width: 96px; min-width: 96px; }
      #tabel-ptk .badge { white-space: normal; text-align: left; line-height: 1.25; }
      #tabel-ptk .ptk-aksi { gap: .1rem !important; }
    }
  </style>
@endsection

@section('content')
  {{-- Info header, pola sama seperti Data Rombel --}}
  <div class="row mb-4 g-4">
    <div class="col-12">
      <div class="card h-100">
        <div class="card-body d-flex align-items-center gap-4 py-4">
          <div class="avatar avatar-xl flex-shrink-0">
            <span class="avatar-initial rounded-circle bg-label-primary">
              <i class="icon-base ri ri-team-line ri-28px"></i>
            </span>
          </div>
          <div>
            <h4 class="mb-1">Manajemen Data PTK</h4>
            <div class="d-flex gap-4 flex-wrap">
              <span class="text-muted"><i class="icon-base ri ri-group-line me-1"></i><span
                  id="info-jumlah-ptk">{{ $daftarPtk->count() }}</span> PTK</span>
              <span class="text-muted">Guru, tenaga kependidikan, dan pembina ekskul.</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- Toolbar: tab, lalu cari di kiri dan tambah di kanan --}}
  <div class="card mb-4 ptk-toolbar">
    <div class="card-body py-3">
      <div class="ptk-tab-bungkus">
        <div class="btn-group" role="group" aria-label="Tab PTK">
          <a href="{{ route('ptk.index', array_filter(['tab' => 'semua', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            data-tab="semua" class="btn tab-ptk {{ $tab === 'semua' ? 'btn-primary' : 'btn-outline-primary' }}">Semua</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'guru', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            data-tab="guru" class="btn tab-ptk {{ $tab === 'guru' ? 'btn-primary' : 'btn-outline-primary' }}">Guru</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'tendik', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            data-tab="tendik" class="btn tab-ptk {{ $tab === 'tendik' ? 'btn-primary' : 'btn-outline-primary' }}">Tendik</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'pembina', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            data-tab="pembina" class="btn tab-ptk {{ $tab === 'pembina' ? 'btn-primary' : 'btn-outline-primary' }}">Pembina Ekskul</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'tidak_aktif', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            data-tab="tidak_aktif" class="btn tab-ptk {{ $tab === 'tidak_aktif' ? 'btn-primary' : 'btn-outline-primary' }}">Tidak Aktif</a>
        </div>
      </div>
      <small class="text-muted d-block mt-2">Tab Guru berisi Kepala Sekolah &amp; Guru. Pembina Ekskul adalah pelatih dari luar sekolah — terpisah dan tidak ikut rekap Guru/Tendik. PTK tidak aktif dan pensiun hanya tampil di tab Tidak Aktif; aktifkan kembali lewat menu Ubah Status.</small>
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mt-2">
        <form method="GET" action="{{ route('ptk.index') }}" class="d-flex flex-wrap gap-2 align-items-center"
          id="form-saring-ptk">
          <input type="hidden" name="tab" id="saring-tab" value="{{ $tab }}">
          <input type="search" name="cari" id="saring-cari" value="{{ $cari }}" class="form-control form-control-sm"
            style="max-width:220px" placeholder="Cari nama / NIP…" aria-label="Cari nama atau NIP">
          @if ($isAdmin)
            <select name="sekolah_id" id="saring-sekolah" class="form-select form-select-sm" style="max-width:260px"
              aria-label="Saring sekolah">
              <option value="">Semua Sekolah</option>
              @foreach ($dataSekolah as $sekolah)
                <option value="{{ $sekolah->id }}" @selected((string) $sekolahTerpilih === (string) $sekolah->id)>
                  {{ $sekolah->detailTerbaru->nama_sekolah ?? $sekolah->npsn }} ({{ $sekolah->npsn }})
                </option>
              @endforeach
            </select>
          @endif
          <button type="submit" class="btn btn-sm btn-outline-primary">
            <i class="ri ri-search-line me-1"></i> Cari
          </button>
          <a href="{{ route('ptk.index', ['tab' => $tab]) }}" id="tombol-reset-ptk"
            class="btn btn-sm btn-outline-secondary {{ $cari !== '' || $sekolahTerpilih ? '' : 'd-none' }}">Reset</a>
        </form>
        <a href="{{ route('ptk.create') }}" id="tambah-ptk" class="btn btn-primary btn-sm btn-tambah">
          <i class="ri ri-add-line me-1"></i> Tambah PTK
        </a>
      </div>
    </div>
  </div>

  {{-- Tabel PTK --}}
  <div class="card">
    <small class="text-muted ptk-petunjuk-geser px-4 pt-3"><i class="ri ri-arrow-left-right-line me-1"></i>Geser tabel ke samping untuk melihat jabatan dan aksi.</small>
    <div class="ptk-tabel-bungkus mt-3">
      <table class="table table-bordered table-hover mb-0" id="tabel-ptk">
        <thead>
          <tr>
            <th class="kolom-nomor">#</th>
            <th class="kolom-nama">Nama / NIP</th>
            <th class="kolom-jk">JK</th>
            <th class="kolom-jabatan">Jabatan</th>
            @if ($isAdmin)
              <th class="kolom-sekolah">Sekolah</th>
            @endif
            <th class="kolom-aksi">Aksi</th>
          </tr>
        </thead>
        <tbody id="ptk-tbody">
          @include('content.ptk.partials.baris-tabel')
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3">
      <small class="text-muted" id="ptk-jumlah">{{ $jumlahTampil }} data</small>
    </div>
  </div>

  {{-- ── Modal Ubah Status PTK ─────────────────────────────────────── --}}
  <div class="modal fade" id="modal-status-ptk" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Ubah Status PTK</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="status_ptk_id">
          <p class="mb-3">Status untuk <strong id="status_ptk_nama">-</strong></p>
          <div class="mb-3">
            <label class="form-label" for="status_ptk_pilihan">Status</label>
            <select class="form-select" id="status_ptk_pilihan">
              <option value="aktif">Aktif</option>
              <option value="tidak_aktif">Tidak Aktif</option>
              <option value="pensiun">Pensiun</option>
            </select>
          </div>
          <div class="mb-1" id="status_ptk_tanggal_wrap">
            <label class="form-label" for="status_ptk_tanggal">Tanggal Keluar</label>
            <input type="text" class="form-control flatpickr-date" id="status_ptk_tanggal" placeholder="DD/MM/YYYY">
            <small class="text-muted">Wajib diisi untuk status Tidak Aktif dan Pensiun.
              Mengubah kembali ke Aktif akan mengosongkan tanggal ini.</small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary btn-sm" id="btn-simpan-status">Simpan Status</button>
        </div>
      </div>
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      if (window.flatpickr) {
        document.querySelectorAll('.flatpickr-date').forEach(function (el) {
          flatpickr(el, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true
          });
        });
      }


      // ─── Tab dan pencarian menyaring di browser ─────────────────
      // Seluruh PTK dalam lingkup pengguna sudah termuat sekali;
      // pindah tab dan mencari hanya menyembunyikan/menampilkan
      // baris, tanpa permintaan server. Hanya saringan sekolah
      // Admin yang memuat ulang data dari server. Alamat tetap
      // membawa tab/cari/sekolah_id agar muat ulang manual dan
      // tombol kembali peramban tetap di keadaan yang sama.
      const tbodyPtk = document.getElementById('ptk-tbody');
      const jumlahPtk = document.getElementById('ptk-jumlah');
      const formSaring = document.getElementById('form-saring-ptk');
      const inputTab = document.getElementById('saring-tab');
      const inputCari = document.getElementById('saring-cari');
      const selectSekolah = document.getElementById('saring-sekolah');
      const tombolReset = document.getElementById('tombol-reset-ptk');
      // Sekolah yang datanya sedang termuat (Admin); bila alamat
      // berubah ke sekolah lain, data harus dimuat ulang server.
      const sekolahTermuat = selectSekolah ? selectSekolah.value : '';
      let urutanMuat = 0;

      function keadaanDariAlamat() {
        const q = new URLSearchParams(window.location.search);
        return {
          tab: q.get('tab') || 'semua',
          cari: q.get('cari') || '',
          sekolah_id: q.get('sekolah_id') || ''
        };
      }

      function alamatDariKeadaan(k) {
        const q = new URLSearchParams();
        q.set('tab', k.tab);
        if (k.cari) q.set('cari', k.cari);
        if (k.sekolah_id) q.set('sekolah_id', k.sekolah_id);
        return window.location.pathname + '?' + q.toString();
      }

      function tampilkanKeadaan(k) {
        inputTab.value = k.tab;
        inputCari.value = k.cari;
        if (selectSekolah) selectSekolah.value = k.sekolah_id;
        document.querySelectorAll('.tab-ptk').forEach(function (el) {
          const aktif = el.dataset.tab === k.tab;
          el.classList.toggle('btn-primary', aktif);
          el.classList.toggle('btn-outline-primary', !aktif);
        });
        tombolReset.classList.toggle('d-none', !(k.cari || k.sekolah_id));
        tombolReset.href = alamatDariKeadaan({ tab: k.tab, cari: '', sekolah_id: '' });
      }

      // Saring baris yang sudah termuat: tab dari data-kelompok,
      // pencarian dari data-cari (nama/NIP/jabatan huruf kecil).
      function saringPtk(k, riwayat) {
        const kata = k.cari.trim().toLowerCase();
        let tampil = 0;
        let totalPtk = 0;
        tbodyPtk.querySelectorAll('.baris-ptk').forEach(function (baris) {
          totalPtk++;
          const cocokTab = (baris.dataset.kelompok || '').split(' ').includes(k.tab);
          const cocokCari = !kata || (baris.dataset.cari || '').includes(kata);
          const cocok = cocokTab && cocokCari;
          baris.classList.toggle('d-none', !cocok);
          if (cocok) {
            tampil++;
            baris.querySelector('.kolom-nomor').textContent = tampil;
          }
        });
        const barisKosong = document.getElementById('ptk-kosong');
        if (barisKosong) {
          barisKosong.classList.toggle('d-none', tampil > 0);
          document.getElementById('ptk-kosong-teks').textContent =
            'Tidak ada PTK pada tab ini' +
            (k.cari ? ' untuk pencarian "' + k.cari + '"' : '') + '.';
        }
        jumlahPtk.textContent = tampil + ' data';
        document.getElementById('info-jumlah-ptk').textContent = totalPtk;
        tampilkanKeadaan(k);
        if (riwayat === 'dorong') history.pushState(k, '', alamatDariKeadaan(k));
        if (riwayat === 'ganti') history.replaceState(k, '', alamatDariKeadaan(k));
      }

      function keadaanSekarang() {
        return {
          tab: inputTab.value,
          cari: inputCari.value.trim(),
          sekolah_id: selectSekolah ? selectSekolah.value : ''
        };
      }

      // Dipakai sesudah aksi baris berhasil: muat segar seluruh data
      // lingkup ini dari server, lalu terapkan lagi tab/cari aktif.
      window.segarkanTabelPtk = async function () {
        const k = keadaanDariAlamat();
        const urutan = ++urutanMuat;
        tbodyPtk.style.opacity = '.45';
        tbodyPtk.setAttribute('aria-busy', 'true');
        try {
          const res = await fetch(alamatDariKeadaan(k), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
          });
          if (!res.ok) {
            throw new Error('Server menjawab ' + res.status +
              (res.status === 419 ? ' (sesi kedaluwarsa)' : '') + '.');
          }
          const data = await res.json();
          if (urutan !== urutanMuat) return;
          tbodyPtk.innerHTML = data.html;
          saringPtk(k, null);
        } catch (error) {
          if (urutan !== urutanMuat) return;
          await Swal.fire({
            icon: 'error',
            title: 'Gagal Memuat Data PTK',
            text: (error.message || 'Terjadi kesalahan jaringan.') +
              ' Halaman akan dimuat ulang dengan cara biasa.',
            customClass: { confirmButton: 'btn btn-primary' }
          });
          window.location.reload();
        } finally {
          if (urutan === urutanMuat) {
            tbodyPtk.style.opacity = '';
            tbodyPtk.removeAttribute('aria-busy');
          }
        }
      };

      document.querySelectorAll('.tab-ptk').forEach(function (el) {
        el.addEventListener('click', function (e) {
          e.preventDefault();
          const k = keadaanSekarang();
          k.tab = el.dataset.tab;
          saringPtk(k, 'dorong');
        });
      });

      // Mencari menyaring seketika saat mengetik; tombol Cari dan
      // Enter tetap bekerja dan mencatat riwayat.
      inputCari.addEventListener('input', function () {
        saringPtk(keadaanSekarang(), 'ganti');
      });

      formSaring.addEventListener('submit', function (e) {
        e.preventDefault();
        saringPtk(keadaanSekarang(), 'dorong');
      });

      // Ganti sekolah (Admin): data sekolah itu dimuat ulang server,
      // tab dan pencarian yang sedang aktif tetap terbawa.
      if (selectSekolah) {
        selectSekolah.addEventListener('change', function () {
          window.location.href = alamatDariKeadaan(keadaanSekarang());
        });
      }

      tombolReset.addEventListener('click', function (e) {
        e.preventDefault();
        if (sekolahTermuat) {
          // Melepas saringan sekolah berarti memuat ulang semua data.
          window.location.href = alamatDariKeadaan(
            { tab: inputTab.value, cari: '', sekolah_id: '' });
          return;
        }
        saringPtk({ tab: inputTab.value, cari: '', sekolah_id: '' }, 'dorong');
      });

      window.addEventListener('popstate', function () {
        const k = keadaanDariAlamat();
        if (k.sekolah_id !== sekolahTermuat) {
          window.location.reload();
          return;
        }
        saringPtk(k, null);
      });

      // Samakan nomor urut dan jumlah dengan tab/cari dari alamat.
      saringPtk(keadaanDariAlamat(), null);

      // Aksi baris: hapus, generate akun, ubah status, reset password
      document.addEventListener('click', async function(e) {
        // Tombol Hapus
        const hapusBtn = e.target.closest('.hapus-ptk');
        if (hapusBtn) {
          const id = hapusBtn.dataset.id;
          // Ambil nama PTK dari atribut data-nama pada tombol (opsional, fallback ke 'data ini')
          const namaPtk = hapusBtn.dataset.name || 'data ini';

          Swal.fire({
            title: `Hapus ${namaPtk}?`,
            html: `Data PTK <b>${namaPtk}</b> beserta <b>akun user terhubung</b> akan dihapus dari sistem.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal',
            customClass: {
              confirmButton: 'btn btn-danger me-3',
              cancelButton: 'btn btn-outline-secondary'
            },
            buttonsStyling: false
          }).then(async result => {
            if (result.isConfirmed) {
              try {
                const response = await fetch(`/ptk/${id}`, {
                  method: 'DELETE',
                  headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json'
                  }
                });
                const res = await response.json();

                if (!response.ok) {
                  // Lempar pesan dari backend (termasuk error 403 / 500)
                  throw new Error(res.message || 'Gagal menghapus data.');
                }

                Swal.fire({
                  icon: 'success',
                  title: 'Berhasil!',
                  text: res.message, // Menampilkan pesan dari controller
                  customClass: {
                    confirmButton: 'btn btn-success'
                  }
                }).then(() => segarkanTabelPtk());
              } catch (error) {
                Swal.fire({
                  icon: 'error',
                  title: 'Gagal Menghapus',
                  text: error.message ||
                    'Terjadi kesalahan saat menghubungi server.', // Menampilkan pesan error spesifik
                  customClass: {
                    confirmButton: 'btn btn-primary'
                  }
                });
              }
            }
          });
        }

        const akunBtn = e.target.closest('.generate-akun');
        if (akunBtn) {
          const id = akunBtn.dataset.id;

          const result = await Swal.fire({
            title: 'Generate Akun?',
            text: 'User akan dibuatkan akun login default.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Generate!'
          });

          if (result.isConfirmed) {
            try {
              const response = await fetch(`/ptk/${id}/generate-akun`, {
                method: 'POST',
                headers: {
                  'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                  Accept: 'application/json'
                }
              });

              const res = await response.json();

              if (response.ok) {
                Swal.fire({
                  icon: 'success',
                  title: 'Berhasil',
                  html: `Username: <b>${res.data.username}</b><br>Password: <b>${res.data.password}</b>`
                }).then(() => segarkanTabelPtk());
              } else {
                Swal.fire('Gagal', res.message, 'error');
              }
            } catch (error) {
              Swal.fire('Error', 'Terjadi kesalahan sistem', 'error');
            }
          }
        }

        const statusBtn = e.target.closest('.ubah-status');
        if (statusBtn) {
          document.getElementById('status_ptk_id').value = statusBtn.dataset.id;
          document.getElementById('status_ptk_nama').textContent = statusBtn.dataset.name;
          const pilihan = document.getElementById('status_ptk_pilihan');
          pilihan.value = statusBtn.dataset.status || 'aktif';
          const elTanggalKeluar = document.getElementById('status_ptk_tanggal');
          const tglKeluar = statusBtn.dataset.tanggal || '';
          if (elTanggalKeluar._flatpickr) {
            if (tglKeluar) {
              elTanggalKeluar._flatpickr.setDate(tglKeluar, false);
            } else {
              elTanggalKeluar._flatpickr.clear();
            }
          } else {
            elTanggalKeluar.value = tglKeluar;
          }
          document.getElementById('status_ptk_tanggal_wrap').style.display =
            pilihan.value === 'aktif' ? 'none' : '';
          if (window.bootstrap) new bootstrap.Modal(document.getElementById('modal-status-ptk')).show();
        }

        const resetBtn = e.target.closest('.reset-password');
        if (resetBtn) {
          const id = resetBtn.dataset.id;
          const nama = resetBtn.dataset.name;

          Swal.fire({
            title: 'Reset Password?',
            html: `Password untuk <b>${nama}</b> akan dikembalikan ke default.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Reset!',
            cancelButtonText: 'Batal',
            customClass: {
              confirmButton: 'btn btn-danger me-3',
              cancelButton: 'btn btn-outline-secondary'
            },
            buttonsStyling: false,
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: async () => {
              try {
                const response = await fetch(`/user/reset-password/${id}?type=ptk`, {
                  method: 'POST',
                  headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    Accept: 'application/json'
                  }
                });

                if (!response.ok) {
                  const errorData = await response.json();
                  throw new Error(errorData.message || 'Gagal mereset password');
                }

                return await response.json();
              } catch (error) {
                Swal.showValidationMessage(`Gagal: ${error.message}`);
              }
            }
          }).then(result => {
            if (result.isConfirmed) {
              const res = result.value;
              Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                html: `${res.message}<br>Password baru: <code>${res.data.password}</code>`,
                customClass: {
                  confirmButton: 'btn btn-primary'
                }
              });
            }
          });
        }
      });

      // ─── Ubah Status PTK: tanggal keluar hanya untuk non-aktif ────
      document.getElementById('status_ptk_pilihan')?.addEventListener('change', function() {
        document.getElementById('status_ptk_tanggal_wrap').style.display =
          this.value === 'aktif' ? 'none' : '';
      });

      document.getElementById('btn-simpan-status')?.addEventListener('click', async function() {
        const id = document.getElementById('status_ptk_id').value;
        const status = document.getElementById('status_ptk_pilihan').value;
        const tanggal = document.getElementById('status_ptk_tanggal').value;

        if (status !== 'aktif' && !tanggal) {
          Swal.fire('Perhatian', 'Tanggal keluar wajib diisi untuk status Tidak Aktif dan Pensiun.', 'warning');
          return;
        }

        try {
          const res = await fetch(`/ptk/${id}/status`, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
              Accept: 'application/json'
            },
            body: JSON.stringify({
              status: status,
              tanggal_keluar: status === 'aktif' ? null : tanggal
            })
          });
          const data = await res.json();
          if (!res.ok) throw new Error(data.message || 'Gagal mengubah status.');

          window.bootstrap?.Modal.getInstance(document.getElementById('modal-status-ptk'))?.hide();
          Swal.fire('Berhasil', data.message, 'success')
            .then(() => segarkanTabelPtk());
        } catch (error) {
          Swal.fire('Gagal', error.message, 'error');
        }
      });

    });
  </script>
@endsection
