@extends('layouts/layoutMaster')

@section('title', 'Manajemen Akun')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-account-circle-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Manajemen Akun</h4>
        <small class="text-body-secondary">
          {{ $sekolah?->detailTerbaru?->nama_sekolah ?? 'Sekolah konteks belum dipilih' }}
        </small>
        <div class="small text-body-secondary">
          Satu tempat mengelola akun orang tua, PTK, dan siswa.
          Kata sandi awal dan hasil reset hanya ditampilkan sekali.
        </div>
      </div>
      @if ($isAdmin)
        <form method="GET" action="{{ route('manajemen-akun.index') }}" class="d-flex gap-2">
          <input type="hidden" name="tab" value="{{ $tab }}">
          <select class="form-select" name="sekolah_id" aria-label="Pilih sekolah">
            @foreach ($daftarSekolah as $s)
              <option value="{{ $s->id }}" @selected($sekolah && $sekolah->id === $s->id)>
                {{ $s->detailTerbaru?->nama_sekolah ?? 'Sekolah ' . $s->id }}
              </option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-outline-primary">Pilih</button>
        </form>
      @endif
    </div>
    <div class="card-body pt-0">
      <ul class="nav nav-tabs">
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'orang-tua') active @endif"
            href="{{ route('manajemen-akun.index', ['tab' => 'orang-tua']) }}">
            <i class="icon-base ri ri-parent-line me-1"></i>Orang Tua
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'ptk') active @endif"
            href="{{ route('manajemen-akun.index', ['tab' => 'ptk']) }}">
            <i class="icon-base ri ri-team-line me-1"></i>PTK
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'siswa') active @endif"
            href="{{ route('manajemen-akun.index', ['tab' => 'siswa']) }}">
            <i class="icon-base ri ri-graduation-cap-line me-1"></i>Siswa
          </a>
        </li>
        @if ($isAdmin)
          <li class="nav-item">
            <a class="nav-link @if ($tab === 'sekolah') active @endif"
              href="{{ route('manajemen-akun.index', ['tab' => 'sekolah']) }}">
              <i class="icon-base ri ri-school-line me-1"></i>Sekolah
            </a>
          </li>
        @endif
      </ul>
    </div>
  </div>

  @if (!$sekolah && $tab !== 'sekolah')
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks belum dipilih, sehingga akun belum dapat ditampilkan.
      Pilih sekolah terlebih dahulu.
    </div>
  @endif

  @if ($sekolah && $tab === 'orang-tua')
    <div class="card mb-4">
      <div class="card-body d-flex flex-wrap align-items-center gap-4 py-3">
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanOrangTua['total'] }}</div>
          <small class="text-body-secondary">akun orang tua terhubung</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanOrangTua['belum_ganti'] }}</div>
          <small class="text-body-secondary">belum ganti kata sandi awal</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanOrangTua['nonaktif'] }}</div>
          <small class="text-body-secondary">akun nonaktif</small>
        </div>
        <div class="ms-auto d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-primary"
            data-bs-toggle="modal" data-bs-target="#modal-massal">
            <i class="icon-base ri ri-download-line me-1"></i>Generate Massal
          </button>
          <button type="button" class="btn btn-primary"
            data-bs-toggle="modal" data-bs-target="#modal-buat-akun">
            <i class="icon-base ri ri-user-add-line me-1"></i>Buat Akun Baru
          </button>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <h5 class="mb-0 flex-grow-1">Akun Orang Tua Terhubung</h5>
        <input type="search" class="form-control w-auto cari-baris"
          data-target="tabel-orang-tua" placeholder="Cari nama atau anak...">
        <select class="form-select w-auto saring-status" data-target="tabel-orang-tua">
          <option value="">Semua status</option>
          <option value="aktif">Aktif</option>
          <option value="nonaktif">Nonaktif</option>
          <option value="belum-ganti">Belum ganti kata sandi awal</option>
        </select>
      </div>
      <div class="table-responsive">
            <table class="table table-hover mb-0" id="tabel-orang-tua">
              <thead>
                <tr>
                  <th>Orang Tua</th>
                  <th>Anak di Sekolah Ini</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($daftarAkunOrangTua as $akun)
                  <tr data-status="{{ $akun['nonaktif'] ? 'nonaktif' : 'aktif' }}"
                    data-belum-ganti="{{ $akun['wajib_ganti'] ? '1' : '0' }}">
                    <td>
                      <div class="fw-semibold">{{ $akun['nama'] }}</div>
                      <div class="small text-body-secondary">
                        Nama pengguna: {{ $akun['user_name'] }}
                        @if ($akun['no_hp'])
                          — {{ $akun['no_hp'] }}
                        @endif
                      </div>
                      @if ($akun['anak_sekolah_lain'] > 0)
                        <div class="small text-body-secondary">
                          Juga terhubung ke {{ $akun['anak_sekolah_lain'] }} anak di sekolah lain.
                        </div>
                      @endif
                      @if ($akun['juga_staf'])
                        <div class="small text-body-secondary">
                          Akun ini juga akun staf, jadi kata sandi dan statusnya
                          dikelola dari tab PTK.
                        </div>
                      @endif
                    </td>
                    <td>
                      @foreach ($akun['anak'] as $anak)
                        <div class="d-flex align-items-center gap-1 mb-1">
                          <span>
                            {{ $anak['nama'] }}
                            @if ($anak['hubungan'])
                              <span class="text-body-secondary">({{ $anak['hubungan'] }})</span>
                            @endif
                          </span>
                          <button type="button" class="btn btn-sm btn-icon btn-text-danger btn-lepas"
                            title="Lepas hubungan" data-id="{{ $anak['hubungan_id'] }}"
                            data-anak="{{ $anak['nama'] }}" data-orang-tua="{{ $akun['nama'] }}">
                            <i class="icon-base ri ri-close-line"></i>
                          </button>
                        </div>
                      @endforeach
                    </td>
                    <td>
                      @if ($akun['nonaktif'])
                        <span class="badge bg-label-secondary">Nonaktif</span>
                      @endif
                      @if (!$akun['nonaktif'])
                        <span class="badge bg-label-primary">Aktif</span>
                      @endif
                      @if ($akun['wajib_ganti'])
                        <div class="small text-body-secondary mt-1">
                          Belum ganti kata sandi awal
                        </div>
                      @endif
                      @if (!$akun['wajib_ganti'])
                        <div class="small text-body-secondary mt-1">
                          Kata sandi awal sudah diganti
                        </div>
                      @endif
                    </td>
                    <td class="text-end text-nowrap">
                      @if (!$akun['juga_staf'])
                        <button type="button" class="btn btn-sm btn-outline-primary btn-reset-orang-tua"
                          data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}">
                          <i class="icon-base ri ri-key-line me-1"></i>Reset
                        </button>
                        @if (!$akun['nonaktif'])
                          <button type="button" class="btn btn-sm btn-outline-danger btn-status-orang-tua"
                            data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}"
                            data-nonaktif="1">
                            Nonaktifkan
                          </button>
                        @endif
                        @if ($akun['nonaktif'])
                          <button type="button" class="btn btn-sm btn-outline-success btn-status-orang-tua"
                            data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}"
                            data-nonaktif="0">
                            Aktifkan Lagi
                          </button>
                        @endif
                      @endif
                    </td>
                  </tr>
                @endforeach
                @if (count($daftarAkunOrangTua) === 0)
                  <tr>
                    <td colspan="4" class="text-center text-body-secondary py-4">
                      Belum ada akun orang tua yang terhubung ke anak sekolah ini.
                    </td>
                  </tr>
                @endif
              </tbody>
            </table>
      </div>
    </div>
    <div class="modal fade" id="modal-massal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Generate Akun Orang Tua Massal per Rombel</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"
              aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <div class="alert alert-warning" role="alert">
              <i class="icon-base ri ri-error-warning-line me-1"></i>
              Berkas daftar akun berisi kata sandi awal dan hanya keluar
              satu kali. Simpan baik-baik, bagikan pribadi ke orang tua
              masing-masing, jangan di grup.
            </div>
        <div class="row g-3 align-items-end">
          <div class="col-md-5">
            <label class="form-label" for="massal-rombel">Rombel Semester Aktif</label>
            <select class="form-select" id="massal-rombel">
              <option value="">Pilih rombel...</option>
              @foreach ($daftarRombel as $rombel)
                <option value="{{ $rombel['id'] }}">
                  {{ $rombel['nama'] }} — {{ count($rombel['siswa']) }} siswa,
                  {{ $rombel['belum_punya_akun'] }} belum punya akun
                </option>
              @endforeach
            </select>
          </div>
          <div class="col-md-7">
            <button type="button" class="btn btn-primary" id="massal-jalankan" disabled>
              <i class="icon-base ri ri-download-line me-1"></i>
              Generate &amp; Unduh Daftar Akun
            </button>
            <div class="form-text mt-1">
              Siswa yang sudah punya akun orang tua dilewati. Hasilnya berkas
              daftar nama pengguna dan kata sandi awal per siswa.
              Bagikan pribadi ke orang tua masing-masing, jangan di grup.
            </div>
          </div>
        </div>
        <div class="table-responsive mt-3" id="massal-pratinjau" hidden>
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Siswa</th>
                <th>NISN</th>
                <th>Nama Wali</th>
                <th>Status Akun</th>
              </tr>
            </thead>
            <tbody id="massal-pratinjau-isi"></tbody>
          </table>
        </div>
          </div>
        </div>
      </div>
    </div>

    <div class="modal fade" id="modal-buat-akun" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Akun Orang Tua</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"
              aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <ul class="nav nav-pills mb-4" id="pilihan-buat-akun">
              <li class="nav-item">
                <button type="button" class="nav-link active" data-bagian="bagian-buat-baru">
                  Buat Akun Baru
                </button>
              </li>
              <li class="nav-item">
                <button type="button" class="nav-link" data-bagian="bagian-hubungkan">
                  Hubungkan Anak ke Akun yang Sudah Ada
                </button>
              </li>
            </ul>
            <div id="bagian-buat-baru">
            <form id="form-buat">
              <div class="mb-3">
                <label class="form-label" for="buat-siswa">Anak</label>
                <select class="form-select pilih-siswa" id="buat-siswa" required>
                  <option value="">Pilih siswa...</option>
                  @foreach ($daftarSiswa as $s)
                    <option value="{{ $s['id'] }}" data-nama-wali="{{ $s['nama_wali'] }}"
                      data-hubungan-wali="{{ $s['hubungan_wali'] }}"
                      data-no-hp-wali="{{ $s['no_hp_wali'] }}">
                      {{ $s['nama'] }}
                      @if ($s['nama_rombel'])
                        — {{ $s['nama_rombel'] }}
                      @endif
                    </option>
                  @endforeach
                </select>
                <div class="form-text">
                  Nama dan nomor orang tua terisi dari data wali siswa;
                  periksa dan ubah bila perlu sebelum membuat akun.
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-nama">Nama Orang Tua / Wali</label>
                <input type="text" class="form-control" id="buat-nama" maxlength="255" required>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-hubungan">Hubungan dengan Anak</label>
                <select class="form-select" id="buat-hubungan" required>
                  <option value="Ayah">Ayah</option>
                  <option value="Ibu">Ibu</option>
                  <option value="Wali">Wali</option>
                  <option value="Lainnya">Lainnya</option>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-no-hp">Nomor HP Orang Tua (opsional)</label>
                <input type="text" class="form-control" id="buat-no-hp" maxlength="30">
              </div>
              <button type="submit" class="btn btn-primary" id="buat-simpan">
                <i class="icon-base ri ri-user-add-line me-1"></i>Buat Akun &amp; Hubungkan Anak
              </button>
              <div class="form-text mt-2">
                Nama pengguna dibuat sistem dan kata sandi awal acak
                ditampilkan sekali untuk diteruskan ke orang tua.
              </div>
            </form>
            </div>
            <div id="bagian-hubungkan" hidden>
            <form id="form-hubungkan">
              <div class="mb-3">
                <label class="form-label" for="hubung-akun">Akun Orang Tua di Sekolah Ini</label>
                <select class="form-select" id="hubung-akun">
                  <option value="">Pilih akun, atau ketik nama pengguna di bawah...</option>
                  @foreach ($daftarAkunOrangTua as $akun)
                    <option value="{{ $akun['user_id'] }}" data-username="{{ $akun['user_name'] }}">
                      {{ $akun['nama'] }} ({{ $akun['user_name'] }})
                    </option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-username">
                  Atau Nama Pengguna Akun dari Sekolah Lain
                </label>
                <div class="input-group">
                  <input type="text" class="form-control" id="hubung-username"
                    placeholder="Orang tua menyebutkan nama penggunanya">
                  <button type="button" class="btn btn-outline-primary" id="hubung-periksa">
                    Periksa
                  </button>
                </div>
                <div class="form-text" id="hubung-hasil-periksa">
                  Untuk kakak-adik di sekolah berbeda: periksa nama
                  penggunanya, cocokkan nama akun dengan data wali anak
                  ini, baru hubungkan.
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-siswa">Anak</label>
                <select class="form-select pilih-siswa" id="hubung-siswa" required>
                  <option value="">Pilih siswa...</option>
                  @foreach ($daftarSiswa as $s)
                    <option value="{{ $s['id'] }}">
                      {{ $s['nama'] }}
                      @if ($s['nama_rombel'])
                        — {{ $s['nama_rombel'] }}
                      @endif
                    </option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-hubungan">Hubungan dengan Anak</label>
                <select class="form-select" id="hubung-hubungan" required>
                  <option value="Ayah">Ayah</option>
                  <option value="Ibu">Ibu</option>
                  <option value="Wali">Wali</option>
                  <option value="Lainnya">Lainnya</option>
                </select>
              </div>
              <button type="submit" class="btn btn-primary" id="hubung-simpan">
                <i class="icon-base ri ri-link me-1"></i>Hubungkan Anak
              </button>
            </form>
          </div>
        </div>
      </div>
            </div>
          </div>

  @endif

  @if ($sekolah && $tab === 'ptk')
    <div class="card mb-4">
      <div class="card-body d-flex flex-wrap align-items-center gap-4 py-3">
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanPtk['total'] }}</div>
          <small class="text-body-secondary">PTK di sekolah ini</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanPtk['punya_akun'] }}</div>
          <small class="text-body-secondary">sudah punya akun</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanPtk['belum_punya'] }}</div>
          <small class="text-body-secondary">belum punya akun</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $ringkasanPtk['belum_ganti'] }}</div>
          <small class="text-body-secondary">belum ganti kata sandi awal</small>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <h5 class="mb-0 flex-grow-1">Akun PTK</h5>
        <input type="search" class="form-control w-auto cari-baris"
          data-target="tabel-ptk" placeholder="Cari nama atau jabatan...">
        <select class="form-select w-auto saring-status" data-target="tabel-ptk">
          <option value="">Semua status</option>
          <option value="aktif">Akun aktif</option>
          <option value="nonaktif">Akun nonaktif</option>
          <option value="belum-ada">Belum punya akun</option>
        </select>
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0" id="tabel-ptk">
          <thead>
            <tr>
              <th>PTK</th>
              <th>Jabatan</th>
              <th>Akun Login</th>
              <th>Status</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($daftarPtk as $ptk)
              <tr data-status="{{ !$ptk['user_id'] ? 'belum-ada' : ($ptk['akun_nonaktif'] ? 'nonaktif' : 'aktif') }}"
                data-belum-ganti="{{ $ptk['wajib_ganti'] ? '1' : '0' }}">
                <td>
                  <div class="fw-semibold">{{ $ptk['nama'] }}</div>
                  <div class="small text-body-secondary">
                    Status PTK: {{ $ptk['status_ptk'] }}
                  </div>
                </td>
                <td>{{ $ptk['jabatan'] }}</td>
                <td>
                  @if ($ptk['user_name'])
                    {{ $ptk['user_name'] }}
                  @endif
                  @if (!$ptk['user_name'])
                    <span class="text-body-secondary">Belum punya akun</span>
                  @endif
                </td>
                <td>
                  @if (!$ptk['user_id'])
                    <span class="badge bg-label-warning">Belum ada akun</span>
                  @endif
                  @if ($ptk['user_id'] && $ptk['akun_nonaktif'])
                    <span class="badge bg-label-secondary">Nonaktif</span>
                  @endif
                  @if ($ptk['user_id'] && !$ptk['akun_nonaktif'])
                    <span class="badge bg-label-primary">Aktif</span>
                  @endif
                  @if ($ptk['wajib_ganti'])
                    <div class="small text-body-secondary mt-1">
                      Belum ganti kata sandi awal
                    </div>
                  @endif
                </td>
                <td class="text-end text-nowrap">
                  @if ($ptk['berkuasa'] && !$isAdmin)
                    <span class="small text-body-secondary">
                      Hanya dikelola Admin
                    </span>
                  @endif
                  @if (!$ptk['berkuasa'] || $isAdmin)
                    @if (!$ptk['user_id'])
                      <button type="button" class="btn btn-sm btn-outline-primary btn-generate-ptk"
                        data-id="{{ $ptk['id'] }}" data-nama="{{ $ptk['nama'] }}">
                        <i class="icon-base ri ri-user-add-line me-1"></i>Generate Akun
                      </button>
                    @endif
                    @if ($ptk['user_id'])
                      <button type="button" class="btn btn-sm btn-outline-primary btn-reset-ptk"
                        data-id="{{ $ptk['id'] }}" data-nama="{{ $ptk['nama'] }}">
                        <i class="icon-base ri ri-key-line me-1"></i>Reset
                      </button>
                      @if (!$ptk['akun_nonaktif'])
                        <button type="button" class="btn btn-sm btn-outline-danger btn-status-ptk"
                          data-id="{{ $ptk['id'] }}" data-nama="{{ $ptk['nama'] }}"
                          data-nonaktif="1">
                          Nonaktifkan
                        </button>
                      @endif
                      @if ($ptk['akun_nonaktif'])
                        <button type="button" class="btn btn-sm btn-outline-success btn-status-ptk"
                          data-id="{{ $ptk['id'] }}" data-nama="{{ $ptk['nama'] }}"
                          data-nonaktif="0">
                          Aktifkan Lagi
                        </button>
                      @endif
                    @endif
                  @endif
                </td>
              </tr>
            @endforeach
            @if (count($daftarPtk) === 0)
              <tr>
                <td colspan="5" class="text-center text-body-secondary py-4">
                  Belum ada data PTK di sekolah ini.
                </td>
              </tr>
            @endif
          </tbody>
        </table>
      </div>
    </div>
  @endif

  @if ($tab === 'siswa')
    <div class="card">
      <div class="card-body text-center py-5">
        <i class="icon-base ri ri-graduation-cap-line icon-40px text-body-secondary"></i>
        <h5 class="mt-3">Akun Siswa Belum Dipakai</h5>
        <p class="text-body-secondary mb-0">
          Tab ini disiapkan untuk nanti bila siswa membutuhkan akun sendiri.
          Saat ini siswa belum dibuatkan akun login.
        </p>
      </div>
    </div>
  @endif

  @if ($isAdmin && $tab === 'sekolah')
    <div class="card mb-4">
      <div class="card-body d-flex flex-wrap align-items-center gap-4 py-3">
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $totalSekolah['sekolah'] }}</div>
          <small class="text-body-secondary">sekolah</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $totalSekolah['akun_ptk'] }}</div>
          <small class="text-body-secondary">akun PTK</small>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1">{{ $totalSekolah['akun_orang_tua'] }}</div>
          <small class="text-body-secondary">akun orang tua</small>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <h5 class="mb-0 flex-grow-1">Daftar Akun per Sekolah</h5>
        <input type="search" class="form-control w-auto cari-baris"
          data-target="tabel-sekolah" placeholder="Cari sekolah...">
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0" id="tabel-sekolah">
          <thead>
            <tr>
              <th>Sekolah</th>
              <th>NPSN</th>
              <th class="text-end">Akun PTK</th>
              <th class="text-end">Akun Orang Tua</th>
              <th class="text-end">Akun Siswa</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($ringkasanSekolah as $ringkas)
              <tr data-status="aktif" data-belum-ganti="0">
                <td class="fw-semibold">{{ $ringkas['nama'] }}</td>
                <td>{{ $ringkas['npsn'] }}</td>
                <td class="text-end">{{ $ringkas['akun_ptk'] }}</td>
                <td class="text-end">{{ $ringkas['akun_orang_tua'] }}</td>
                <td class="text-end">{{ $ringkas['akun_siswa'] }}</td>
                <td class="text-end">
                  <a class="btn btn-sm btn-outline-primary"
                    href="{{ route('manajemen-akun.index', ['tab' => 'orang-tua', 'sekolah_id' => $ringkas['id']]) }}">
                    Kelola Akun
                  </a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="card-body pt-0">
        <small class="text-body-secondary">
          Akun orang tua yang terhubung ke anak di lebih dari satu sekolah
          dihitung di setiap sekolah anaknya.
        </small>
      </div>
    </div>
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const daftarRombel = @json($daftarRombel);

      function tampilGalat(pesan) {
        if (window.Swal) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: pesan, confirmButtonText: 'OK' });
        } else {
          alert(pesan);
        }
      }

      function tampilSukses(pesan) {
        if (window.Swal) {
          Swal.fire({ icon: 'success', title: 'Berhasil', text: pesan, confirmButtonText: 'OK' })
            .then(function() { window.location.reload(); });
        } else {
          alert(pesan);
          window.location.reload();
        }
      }

      async function bacaJson(res) {
        const data = await res.json().catch(function() { return null; });
        if (!res.ok) {
          let pesan = data?.message || ('Permintaan gagal (kode ' + res.status + ').');
          if (data?.errors) {
            const pertama = Object.values(data.errors)[0];
            if (pertama && pertama[0]) pesan = pertama[0];
          }
          throw new Error(pesan);
        }
        return data;
      }

      async function kirim(url, method, isi) {
        const res = await fetch(url, {
          method: method,
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token
          },
          body: isi ? JSON.stringify(isi) : undefined
        });
        return bacaJson(res);
      }

      async function konfirmasi(judul, teks, tombol) {
        if (window.Swal) {
          const hasil = await Swal.fire({
            icon: 'warning',
            title: judul,
            text: teks,
            showCancelButton: true,
            confirmButtonText: tombol,
            cancelButtonText: 'Batal'
          });
          return hasil.isConfirmed;
        }
        return confirm(judul + ' ' + teks);
      }

      function tampilKredensial(judul, data) {
        const teks = 'Nama pengguna: ' + data.username
          + '\nKata sandi awal: ' + data.password
          + '\n\nTeruskan ke ' + data.nama
          + '. Kata sandi ini hanya ditampilkan sekali.';
        if (window.Swal) {
          Swal.fire({
            icon: 'success',
            title: judul,
            text: teks,
            confirmButtonText: 'Sudah Dicatat'
          }).then(function() { window.location.reload(); });
        } else {
          alert(judul + '\n' + teks);
          window.location.reload();
        }
      }

      if (window.jQuery && jQuery.fn.select2) {
        jQuery('.pilih-siswa').each(function() {
          const modal = jQuery(this).closest('.modal');
          jQuery(this).select2({
            width: '100%',
            dropdownParent: modal.length ? modal : jQuery(document.body)
          });
        });
      }

      // Pilihan Buat Akun Baru / Hubungkan Anak di dalam modal.
      document.querySelectorAll('#pilihan-buat-akun [data-bagian]').forEach(function(btn) {
        btn.addEventListener('click', function() {
          document.querySelectorAll('#pilihan-buat-akun [data-bagian]').forEach(function(b) {
            b.classList.toggle('active', b === btn);
            document.getElementById(b.dataset.bagian).hidden = b !== btn;
          });
        });
      });

      // Pencarian dan saringan status tabel biasa.
      function saringTabel(tabelId) {
        const tabel = document.getElementById(tabelId);
        if (!tabel) return;
        const cari = document.querySelector('.cari-baris[data-target="' + tabelId + '"]');
        const saring = document.querySelector('.saring-status[data-target="' + tabelId + '"]');
        const kata = (cari?.value || '').toLowerCase();
        const status = saring?.value || '';
        tabel.querySelectorAll('tbody tr[data-status]').forEach(function(baris) {
          const cocokKata = baris.textContent.toLowerCase().includes(kata);
          let cocokStatus = true;
          if (status === 'belum-ganti') {
            cocokStatus = baris.dataset.belumGanti === '1';
          } else if (status) {
            cocokStatus = baris.dataset.status === status;
          }
          baris.hidden = !(cocokKata && cocokStatus);
        });
      }
      document.querySelectorAll('.cari-baris, .saring-status').forEach(function(el) {
        el.addEventListener('input', function() { saringTabel(el.dataset.target); });
        el.addEventListener('change', function() { saringTabel(el.dataset.target); });
      });

      // Pratinjau siswa rombel untuk generate massal.
      const massalRombel = document.getElementById('massal-rombel');
      const massalJalankan = document.getElementById('massal-jalankan');
      if (massalRombel && massalJalankan) {
        massalRombel.addEventListener('change', function() {
          const rombel = daftarRombel.find(function(r) {
            return String(r.id) === massalRombel.value;
          });
          const wadah = document.getElementById('massal-pratinjau');
          const isi = document.getElementById('massal-pratinjau-isi');
          isi.textContent = '';
          massalJalankan.disabled = !rombel;
          wadah.hidden = !rombel;
          if (!rombel) return;
          rombel.siswa.forEach(function(s) {
            const baris = document.createElement('tr');
            [s.nama, s.nisn || '-', s.nama_wali || '-',
              s.sudah_punya_akun ? 'Sudah punya akun, dilewati' : 'Belum punya akun'
            ].forEach(function(teks) {
              const sel = document.createElement('td');
              sel.textContent = teks;
              baris.appendChild(sel);
            });
            isi.appendChild(baris);
          });
        });

        massalJalankan.addEventListener('click', async function() {
          const rombel = daftarRombel.find(function(r) {
            return String(r.id) === massalRombel.value;
          });
          if (!rombel) return;
          const lanjut = await konfirmasi(
            'Generate akun orang tua rombel ' + rombel.nama + '?',
            rombel.belum_punya_akun + ' akun akan dibuat. Daftar nama pengguna '
              + 'dan kata sandi awalnya diunduh sebagai berkas. Bagikan pribadi '
              + 'ke orang tua masing-masing, jangan di grup.',
            'Generate'
          );
          if (!lanjut) return;

          massalJalankan.disabled = true;
          try {
            const res = await fetch('{{ route('manajemen-akun.orang-tua.massal') }}', {
              method: 'POST',
              headers: {
                'Accept': 'text/csv, application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token
              },
              body: JSON.stringify({ rombel_id: rombel.id })
            });
            if (!res.ok) {
              await bacaJson(res);
            }
            const dibuat = res.headers.get('X-Akun-Dibuat') || '0';
            const dilewati = res.headers.get('X-Akun-Dilewati') || '0';
            const blob = await res.blob();
            const tautan = document.createElement('a');
            tautan.href = URL.createObjectURL(blob);
            tautan.download = 'akun-orang-tua-' + rombel.nama + '.csv';
            document.body.appendChild(tautan);
            tautan.click();
            tautan.remove();
            URL.revokeObjectURL(tautan.href);
            tampilSukses('Selesai: ' + dibuat + ' akun dibuat, ' + dilewati
              + ' dilewati. Berkas daftar akun sudah diunduh. '
              + 'Bagikan pribadi ke orang tua masing-masing, jangan di grup.');
          } catch (e) {
            tampilGalat(e.message);
            massalJalankan.disabled = false;
          }
        });
      }

      const buatSiswa = document.getElementById('buat-siswa');
      if (buatSiswa) {
        buatSiswa.addEventListener('change', function() {
          const pilihan = buatSiswa.options[buatSiswa.selectedIndex];
          if (!pilihan || !pilihan.value) return;
          document.getElementById('buat-nama').value = pilihan.dataset.namaWali || '';
          document.getElementById('buat-hubungan').value = pilihan.dataset.hubunganWali || 'Wali';
          document.getElementById('buat-no-hp').value = pilihan.dataset.noHpWali || '';
        });
      }

      const formBuat = document.getElementById('form-buat');
      if (formBuat) {
        formBuat.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const tombol = document.getElementById('buat-simpan');
          tombol.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.simpan') }}', 'POST', {
              siswa_id: document.getElementById('buat-siswa').value,
              nama: document.getElementById('buat-nama').value,
              hubungan: document.getElementById('buat-hubungan').value,
              no_hp: document.getElementById('buat-no-hp').value
            });
            tampilKredensial(data.message, data.data);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
          }
        });
      }

      let akunDiperiksa = null;
      const btnPeriksa = document.getElementById('hubung-periksa');
      if (btnPeriksa) {
        btnPeriksa.addEventListener('click', async function() {
          const username = document.getElementById('hubung-username').value.trim();
          const hasilEl = document.getElementById('hubung-hasil-periksa');
          if (!username) {
            tampilGalat('Ketik dulu nama pengguna akun orang tua itu.');
            return;
          }
          btnPeriksa.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.cari-akun') }}', 'POST', {
              username: username
            });
            akunDiperiksa = data.data;
            hasilEl.textContent = 'Akun ditemukan: ' + data.data.nama
              + ' (' + data.data.username + '), sudah terhubung ke '
              + data.data.jumlah_anak + ' anak'
              + (data.data.nonaktif ? ', akunnya sedang nonaktif' : '')
              + '. Cocokkan nama ini dengan data wali anak, lalu hubungkan.';
          } catch (e) {
            akunDiperiksa = null;
            tampilGalat(e.message);
          } finally {
            btnPeriksa.disabled = false;
          }
        });
      }

      const formHubungkan = document.getElementById('form-hubungkan');
      if (formHubungkan) {
        formHubungkan.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const akunEl = document.getElementById('hubung-akun');
          const siswaEl = document.getElementById('hubung-siswa');
          let userId = akunEl.value;
          let usernameDiperiksa = '';
          let namaAkun = '';
          if (userId) {
            namaAkun = akunEl.options[akunEl.selectedIndex].textContent.trim();
          } else if (akunDiperiksa) {
            userId = akunDiperiksa.user_id;
            usernameDiperiksa = akunDiperiksa.username;
            namaAkun = akunDiperiksa.nama + ' (' + akunDiperiksa.username + ')';
          }
          if (!userId) {
            tampilGalat('Pilih akun orang tua di sekolah ini, atau periksa '
              + 'nama pengguna akun dari sekolah lain lebih dulu.');
            return;
          }
          const namaAnak = siswaEl.options[siswaEl.selectedIndex]?.textContent.trim() || '';
          const lanjut = await konfirmasi(
            'Hubungkan anak ini?',
            namaAnak + ' akan terhubung ke akun ' + namaAkun
              + ' dan orang tua itu bisa memantau poinnya.',
            'Hubungkan'
          );
          if (!lanjut) return;

          const tombol = document.getElementById('hubung-simpan');
          tombol.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.hubungkan') }}', 'POST', {
              user_id: userId,
              siswa_id: siswaEl.value,
              hubungan: document.getElementById('hubung-hubungan').value,
              username_diperiksa: usernameDiperiksa
            });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
          }
        });
      }

      document.querySelectorAll('.btn-lepas').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          const lanjut = await konfirmasi(
            'Lepas hubungan ini?',
            btn.dataset.orangTua + ' tidak lagi bisa memantau poin '
              + btn.dataset.anak + '. Akunnya tetap ada untuk anak lain.',
            'Lepas'
          );
          if (!lanjut) return;
          try {
            const data = await kirim(
              '{{ url('/poin-siswa/orang-tua/hubungan') }}/' + btn.dataset.id,
              'DELETE', null
            );
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      function pasangAksiKredensial(kelas, buatUrl, judulKonfirmasi, teksKonfirmasi, tombolKonfirmasi) {
        document.querySelectorAll(kelas).forEach(function(btn) {
          btn.addEventListener('click', async function() {
            const lanjut = await konfirmasi(
              judulKonfirmasi(btn), teksKonfirmasi(btn), tombolKonfirmasi
            );
            if (!lanjut) return;
            try {
              const data = await kirim(buatUrl(btn), 'POST', {});
              tampilKredensial(data.message, data.data);
            } catch (e) {
              tampilGalat(e.message);
            }
          });
        });
      }

      pasangAksiKredensial('.btn-reset-orang-tua',
        function(btn) { return '{{ url('/poin-siswa/orang-tua') }}/' + btn.dataset.id + '/reset-sandi'; },
        function(btn) { return 'Reset kata sandi ' + btn.dataset.nama + '?'; },
        function() {
          return 'Kata sandi lamanya berhenti berlaku dan kata sandi acak baru '
            + 'ditampilkan sekali untuk diteruskan ke orang tua itu.';
        },
        'Reset');

      pasangAksiKredensial('.btn-generate-ptk',
        function(btn) { return '{{ url('/manajemen-akun/ptk') }}/' + btn.dataset.id + '/generate'; },
        function(btn) { return 'Generate akun untuk ' + btn.dataset.nama + '?'; },
        function() {
          return 'Nama pengguna dibuat sistem dan kata sandi awal acak '
            + 'ditampilkan sekali untuk diteruskan ke PTK itu.';
        },
        'Generate');

      pasangAksiKredensial('.btn-reset-ptk',
        function(btn) { return '{{ url('/manajemen-akun/ptk') }}/' + btn.dataset.id + '/reset-sandi'; },
        function(btn) { return 'Reset kata sandi ' + btn.dataset.nama + '?'; },
        function() {
          return 'Kata sandi lamanya berhenti berlaku, sesi mobile dicabut, '
            + 'dan kata sandi acak baru ditampilkan sekali.';
        },
        'Reset');

      function pasangAksiStatus(kelas, buatUrl, sebutan) {
        document.querySelectorAll(kelas).forEach(function(btn) {
          btn.addEventListener('click', async function() {
            const nonaktifkan = btn.dataset.nonaktif === '1';
            const lanjut = await konfirmasi(
              (nonaktifkan ? 'Nonaktifkan' : 'Aktifkan lagi') + ' akun ' + btn.dataset.nama + '?',
              nonaktifkan
                ? sebutan + ' itu langsung dikeluarkan dan tidak bisa masuk lagi.'
                : sebutan + ' itu bisa masuk lagi dengan kata sandi terakhirnya.',
              nonaktifkan ? 'Nonaktifkan' : 'Aktifkan'
            );
            if (!lanjut) return;
            try {
              const data = await kirim(buatUrl(btn), 'POST', {
                nonaktif: nonaktifkan ? 1 : 0
              });
              tampilSukses(data.message);
            } catch (e) {
              tampilGalat(e.message);
            }
          });
        });
      }

      pasangAksiStatus('.btn-status-orang-tua',
        function(btn) { return '{{ url('/poin-siswa/orang-tua') }}/' + btn.dataset.id + '/status'; },
        'Orang tua');

      pasangAksiStatus('.btn-status-ptk',
        function(btn) { return '{{ url('/manajemen-akun/ptk') }}/' + btn.dataset.id + '/status'; },
        'PTK');
    });
  </script>
@endsection
