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
    .ptk-kepala { flex-wrap: wrap; gap: .75rem; }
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
      .ptk-kepala .btn-tambah { width: 100%; }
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
  <div class="card">
    <div class="card-header border-bottom d-flex justify-content-between align-items-center ptk-kepala">
      <div>
        <h5 class="card-title mb-1">Manajemen Data PTK</h5>
        <small class="text-muted">Guru, tenaga kependidikan, dan pembina ekskul.</small>
      </div>
      <a href="{{ route('ptk.create') }}" id="tambah-ptk" class="btn btn-primary btn-tambah">
        <i class="ri ri-add-line me-1"></i> Tambah PTK
      </a>
    </div>
    <div class="px-4 pt-3">
      <div class="ptk-tab-bungkus">
        <div class="btn-group" role="group" aria-label="Tab PTK">
          <a href="{{ route('ptk.index', array_filter(['tab' => 'semua', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            class="btn tab-ptk {{ $tab === 'semua' ? 'btn-primary' : 'btn-outline-primary' }}">Semua</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'guru', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            class="btn tab-ptk {{ $tab === 'guru' ? 'btn-primary' : 'btn-outline-primary' }}">Guru</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'tendik', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            class="btn tab-ptk {{ $tab === 'tendik' ? 'btn-primary' : 'btn-outline-primary' }}">Tendik</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'pembina', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            class="btn tab-ptk {{ $tab === 'pembina' ? 'btn-primary' : 'btn-outline-primary' }}">Pembina Ekskul</a>
          <a href="{{ route('ptk.index', array_filter(['tab' => 'tidak_aktif', 'cari' => $cari, 'sekolah_id' => $sekolahTerpilih])) }}"
            class="btn tab-ptk {{ $tab === 'tidak_aktif' ? 'btn-primary' : 'btn-outline-primary' }}">Tidak Aktif</a>
        </div>
      </div>
      <small class="text-muted d-block mt-2">Tab Guru berisi Kepala Sekolah &amp; Guru. Pembina Ekskul adalah pelatih dari luar sekolah — terpisah dan tidak ikut rekap Guru/Tendik. PTK tidak aktif dan pensiun hanya tampil di tab Tidak Aktif; aktifkan kembali lewat menu Ubah Status.</small>
      <form method="GET" action="{{ route('ptk.index') }}" class="row g-2 mt-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="col-12 col-md-5">
          <input type="search" name="cari" value="{{ $cari }}" class="form-control"
            placeholder="Cari nama / NIP…" aria-label="Cari nama atau NIP">
        </div>
        @if ($isAdmin)
          <div class="col-12 col-md-4">
            <select name="sekolah_id" class="form-select" aria-label="Saring sekolah"
              onchange="this.form.submit()">
              <option value="">Semua Sekolah</option>
              @foreach ($dataSekolah as $sekolah)
                <option value="{{ $sekolah->id }}" @selected((string) $sekolahTerpilih === (string) $sekolah->id)>
                  {{ $sekolah->detailTerbaru->nama_sekolah ?? $sekolah->npsn }} ({{ $sekolah->npsn }})
                </option>
              @endforeach
            </select>
          </div>
        @endif
        <div class="col-12 col-md-auto">
          <button type="submit" class="btn btn-outline-primary">
            <i class="ri ri-search-line me-1"></i> Cari
          </button>
          @if ($cari !== '' || $sekolahTerpilih)
            <a href="{{ route('ptk.index', ['tab' => $tab]) }}" class="btn btn-outline-secondary">Reset</a>
          @endif
        </div>
      </form>
    </div>
    <small class="text-muted ptk-petunjuk-geser px-4 pt-2"><i class="ri ri-arrow-left-right-line me-1"></i>Geser tabel ke samping untuk melihat jabatan dan aksi.</small>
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
        <tbody>
          @forelse ($daftarPtk as $ptk)
            <tr>
              <td class="kolom-nomor">{{ $loop->iteration }}</td>
              <td class="kolom-nama">
                <div class="d-flex align-items-center gap-2">
                  @if ($ptk->photo)
                    <img src="{{ route('ptk.foto', $ptk->id) }}" alt="" class="rounded-circle flex-shrink-0"
                      style="width:38px;height:38px;object-fit:cover">
                  @endif
                  @if (!$ptk->photo)
                    <span class="flex-shrink-0"
                      style="width:38px;height:38px;border-radius:50%;background:{{ $ptk->warna_avatar }};color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem">{{ $ptk->inisial }}</span>
                  @endif
                  <div class="ptk-nama-teks">
                    <span class="fw-medium">{{ $ptk->nama_lengkap ?: $ptk->nama_ptk }}</span><br>
                    <small class="text-muted">{{ $ptk->nip ?: '-' }}<span class="d-md-none"> &middot; {{ $ptk->jenis_kelamin ?: '-' }}</span></small>
                  </div>
                </div>
              </td>
              <td class="kolom-jk">{{ $ptk->jenis_kelamin ?: '-' }}</td>
              <td class="kolom-jabatan">
                <span class="badge bg-label-primary">{{ $ptk->jabatan ?: '-' }}</span>
                @foreach ((array) $ptk->peran_tambahan as $peran)
                  <span class="badge bg-label-info">{{ $peran }}</span>
                @endforeach
                <br>
                @if ($ptk->status === 'tidak_aktif')
                  <span class="badge bg-label-secondary mt-1">Tidak Aktif</span>
                @endif
                @if ($ptk->status === 'pensiun')
                  <span class="badge bg-label-warning mt-1">Pensiun</span>
                @endif
                @if ($ptk->status === 'aktif' || !$ptk->status)
                  <span class="badge bg-label-success mt-1">Aktif</span>
                @endif
                @if ($ptk->status !== 'aktif' && $ptk->tanggal_keluar)
                  <br><small class="text-muted">Keluar: {{ \Illuminate\Support\Carbon::parse($ptk->tanggal_keluar)->format('d/m/Y') }}</small>
                @endif
              </td>
              @if ($isAdmin)
                <td class="kolom-sekolah">
                  @if ($ptk->sekolah)
                    {{ $ptk->sekolah->detailTerbaru->nama_sekolah ?? $ptk->sekolah->npsn }}
                    @if ($ptk->sekolah->detailTerbaru)
                      ({{ $ptk->sekolah->npsn }})
                    @endif
                  @endif
                  @if (!$ptk->sekolah)
                    -
                  @endif
                </td>
              @endif
              <td class="kolom-aksi">
                <div class="d-flex align-items-center gap-4 ptk-aksi">
                  <a class="btn btn-icon btn-text-secondary btn-sm rounded-pill edit-data"
                    href="{{ url('/ptk') }}/{{ $ptk->id }}/ubah" title="Ubah">
                    <i class="icon-base ri ri-edit-box-line icon-22px"></i>
                  </a>
                  <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill dropdown-toggle hide-arrow"
                    data-bs-toggle="dropdown" title="Aksi lain">
                    <i class="icon-base ri ri-more-2-line icon-22px"></i>
                  </button>
                  <div class="dropdown-menu dropdown-menu-end m-0">
                    <button class="dropdown-item hapus-ptk" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}">
                      <i class="icon-base ri ri-delete-bin-7-line icon-22px me-2"></i>Hapus
                    </button>
                    <button class="dropdown-item ubah-status" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}"
                      data-status="{{ $ptk->status ?? 'aktif' }}"
                      data-tanggal="{{ $ptk->tanggal_keluar ? \Illuminate\Support\Carbon::parse($ptk->tanggal_keluar)->format('Y-m-d') : '' }}">
                      <i class="icon-base ri ri-user-follow-line icon-22px me-2"></i>Ubah Status
                    </button>
                    @if ($ptk->user_id && ($isAdmin || $ptk->jabatan !== 'Operator Sekolah'))
                      <a href="javascript:;" class="dropdown-item reset-password" data-id="{{ $ptk->id }}"
                        data-name="{{ $ptk->nama_ptk }}">
                        <i class="icon-base ri ri-lock-password-line me-2"></i> Reset Password
                      </a>
                    @endif
                    @if (!$ptk->user_id)
                      <button class="dropdown-item generate-akun" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}">
                        <i class="icon-base ri ri-user-add-line icon-22px me-2"></i>Generate Akun
                      </button>
                    @endif
                  </div>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="{{ $isAdmin ? 6 : 5 }}" class="text-center text-muted py-4">
                Tidak ada PTK pada tab ini{{ $cari !== '' ? ' untuk pencarian "' . $cari . '"' : '' }}.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3">
      <small class="text-muted">{{ $daftarPtk->count() }} data</small>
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
                }).then(() => window.location.reload());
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
                }).then(() => window.location.reload());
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
            .then(() => window.location.reload());
        } catch (error) {
          Swal.fire('Gagal', error.message, 'error');
        }
      });

    });
  </script>
@endsection
