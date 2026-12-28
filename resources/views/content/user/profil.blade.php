@extends('layouts/layoutMaster')

@section('title', 'Profil Pengguna')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/flatpickr/flatpickr.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/flatpickr/flatpickr.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  @php($tabAktif = old('_tab', session('tab', 'akun')))
  @php($tabAktif = in_array($tabAktif, ['akun', 'data-diri', 'kepangkatan'], true) && ($tabAktif === 'akun' || $user->Ptk) ? $tabAktif : 'akun')
  <div class="row">

    @if (session('success'))
      <div class="col-12 mb-4">
        <div class="alert alert-success alert-dismissible" role="alert">
          {{ session('success') }}
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      </div>
    @endif

    @if ($errors->any())
      <div class="col-12 mb-4">
        <div class="alert alert-danger alert-dismissible" role="alert">
          <ul class="mb-0">
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      </div>
    @endif

    <!-- User Sidebar -->
    <div class="col-xl-4 col-lg-5 col-md-5 order-1 order-md-0">
      <div class="card mb-6">
        <div class="card-body pt-12">
          <div class="user-avatar-section">
            <div class="d-flex align-items-center flex-column">
              @php($avatarPath = $user->Ptk && $user->Ptk->photo ? route('ptk.foto', $user->Ptk->id) : asset('assets/img/avatars/1.png'))
              @if ($user->Ptk)
                {{-- Klik gambar untuk mengganti foto --}}
                <div id="wadah-foto" class="position-relative mb-2" role="button" tabindex="0"
                  title="Klik untuk mengganti foto" style="cursor: pointer;">
                  <img class="img-fluid rounded object-fit-cover" id="photo-preview" src="{{ $avatarPath }}"
                    height="120" width="120" alt="User avatar" style="height: 120px; width: 120px;" />
                  <span class="position-absolute bottom-0 end-0 badge rounded-pill bg-primary p-2"
                    style="transform: translate(25%, 25%);">
                    <i class="icon-base ri ri-camera-line"></i>
                  </span>
                </div>
                <small class="text-muted mb-2">Klik foto untuk mengganti</small>
                @if ($user->Ptk->photo)
                  <button type="button" id="btn-hapus-foto" class="btn btn-link btn-sm text-danger p-0 mb-2">Hapus foto</button>
                @endif
                <input type="file" id="photo-cepat" class="crop-foto d-none" accept="image/png, image/jpeg, image/jpg"
                  data-preview="#photo-preview" />
              @else
                <img class="img-fluid rounded mb-4 object-fit-cover" id="photo-preview" src="{{ $avatarPath }}"
                  height="120" width="120" alt="User avatar" style="height: 120px; width: 120px;" />
              @endif
              <div class="user-info text-center">
                <h5>{{ $user->Ptk->nama_ptk ?? $user->name }}</h5>
                @forelse ($user->roles->pluck('name') as $namaPeran)
                  <span class="badge bg-label-primary rounded-pill">{{ $namaPeran }}</span>
                @empty
                  <span class="badge bg-label-primary rounded-pill">User</span>
                @endforelse
              </div>
            </div>
          </div>

          <h5 class="pb-4 border-bottom mb-4 mt-6">Detail Profil</h5>
          <div class="info-container">
            <ul class="list-unstyled mb-6">
              <li class="mb-2">
                <span class="fw-medium text-heading me-2">Username:</span>
                <span>{{ $user->user_name }}</span>
              </li>
              <li class="mb-2">
                <span class="fw-medium text-heading me-2">Email:</span>
                <span>{{ $user->email }}</span>
              </li>
              <li class="mb-2">
                <span class="fw-medium text-heading me-2">Status:</span>
                <span class="badge bg-label-success rounded-pill">Aktif</span>
              </li>

              @if ($user->Ptk)
                <hr>
                <li class="mb-2">
                  <span class="fw-medium text-heading me-2">NIP/NUPTK:</span>
                  <span>{{ $user->Ptk->nip ?? '-' }}</span>
                </li>
                <li class="mb-2">
                  <span class="fw-medium text-heading me-2">Gender:</span>
                  <span>{{ $user->Ptk->jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan' }}</span>
                </li>
                <li class="mb-2">
                  <span class="fw-medium text-heading me-2">Jabatan:</span>
                  <span>{{ $user->Ptk->jabatan ?? '-' }}</span>
                </li>
                @if (!empty($user->Ptk->peran_tambahan))
                  <li class="mb-2">
                    <span class="fw-medium text-heading me-2">Peran Tambahan:</span>
                    <span>{{ implode(', ', $user->Ptk->peran_tambahan) }}</span>
                  </li>
                @endif
                <li class="mb-2">
                  <span class="fw-medium text-heading me-2">Kepegawaian:</span>
                  <span>{{ $user->Ptk->jenis_kepegawaian ?? '-' }}</span>
                </li>
                @php($pangkatTerakhir = $user->Ptk->riwayatPangkat->first())
                @if ($pangkatTerakhir)
                  <li class="mb-2">
                    <span class="fw-medium text-heading me-2">Pangkat/Golongan:</span>
                    <span>{{ $pangkatTerakhir->pangkat }} / {{ $pangkatTerakhir->golongan }}</span>
                  </li>
                @endif
              @endif
            </ul>
          </div>
        </div>
      </div>
    </div>
    <!--/ User Sidebar -->

    <!-- User Content -->
    <div class="col-xl-8 col-lg-7 col-md-7 order-0 order-md-1">
      <div class="card mb-6">
        <div class="card-header pb-0">
          <ul class="nav nav-tabs" role="tablist">
            <li class="nav-item">
              <button type="button" class="nav-link {{ $tabAktif === 'akun' ? 'active' : '' }}" data-bs-toggle="tab"
                data-bs-target="#tab-akun" role="tab">
                <i class="icon-base ri ri-user-settings-line me-1"></i> Akun
              </button>
            </li>
            @if ($user->Ptk)
              <li class="nav-item">
                <button type="button" class="nav-link {{ $tabAktif === 'data-diri' ? 'active' : '' }}" data-bs-toggle="tab"
                  data-bs-target="#tab-data-diri" role="tab">
                  <i class="icon-base ri ri-id-card-line me-1"></i> Data Diri
                </button>
              </li>
              <li class="nav-item">
                <button type="button" class="nav-link {{ $tabAktif === 'kepangkatan' ? 'active' : '' }}" data-bs-toggle="tab"
                  data-bs-target="#tab-kepangkatan" role="tab">
                  <i class="icon-base ri ri-award-line me-1"></i> Kepangkatan
                </button>
              </li>
            @endif
          </ul>
        </div>
        <div class="card-body pt-6">
          <div class="tab-content p-0">

            {{-- ── Tab Akun ─────────────────────────────────── --}}
            <div class="tab-pane fade {{ $tabAktif === 'akun' ? 'show active' : '' }}" id="tab-akun" role="tabpanel">
              <form method="POST" action="{{ route('user.profil.akun') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_tab" value="akun" />
                <div class="row">
                  @unless ($user->Ptk)
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="name" name="name"
                          value="{{ old('name', $user->name) }}" required />
                        <label for="name">Nama Lengkap</label>
                      </div>
                    </div>
                  @endunless
                  <div class="col-md-6 mb-4">
                    <div class="form-floating form-floating-outline">
                      <input class="form-control" type="text" id="user_name" name="user_name"
                        value="{{ old('user_name', $user->user_name) }}" required />
                      <label for="user_name">Username</label>
                    </div>
                  </div>
                  <div class="col-md-6 mb-4">
                    <div class="form-floating form-floating-outline">
                      <input class="form-control" type="email" id="email" name="email"
                        value="{{ old('email', $user->email) }}" required />
                      <label for="email">Email</label>
                    </div>
                  </div>
                  @unless ($user->Ptk)
                    <div class="col-12 mb-4">
                      <div class="alert alert-warning mb-0" role="alert">
                        Akun ini belum ditautkan dengan data PTK, jadi tab Data Diri dan Kepangkatan belum tersedia.
                      </div>
                    </div>
                  @endunless
                  <div class="col-12">
                    <button type="submit" class="btn btn-primary me-2">Simpan Akun</button>
                  </div>
                </div>
              </form>

              <hr class="my-6">
              <h6 class="fw-medium mb-4">Ganti Password</h6>
              <form method="POST" action="{{ route('user.profil.password') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_tab" value="akun" />
                <div class="alert alert-warning alert-dismissible" role="alert">
                  <h5 class="alert-heading mb-1">Penting!</h5>
                  <span>Pastikan password Anda panjang, acak, dan unik untuk menjaga keamanan akun.</span>
                  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <div class="row gx-5">
                  <div class="mb-4 col-12 form-password-toggle">
                    <div class="input-group input-group-merge">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="password" id="current_password" name="current_password"
                          placeholder="············" required />
                        <label for="current_password">Password Saat Ini</label>
                      </div>
                      <span class="input-group-text cursor-pointer"><i class="icon-base ri ri-eye-off-line icon-20px"></i></span>
                    </div>
                  </div>
                  <div class="mb-4 col-12 col-sm-6 form-password-toggle">
                    <div class="input-group input-group-merge">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="password" id="password" name="password"
                          placeholder="············" required />
                        <label for="password">Password Baru</label>
                      </div>
                      <span class="input-group-text cursor-pointer"><i class="icon-base ri ri-eye-off-line icon-20px"></i></span>
                    </div>
                  </div>
                  <div class="mb-4 col-12 col-sm-6 form-password-toggle">
                    <div class="input-group input-group-merge">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="password" name="password_confirmation"
                          id="password_confirmation" placeholder="············" required />
                        <label for="password_confirmation">Konfirmasi Password Baru</label>
                      </div>
                      <span class="input-group-text cursor-pointer"><i class="icon-base ri ri-eye-off-line icon-20px"></i></span>
                    </div>
                  </div>
                  <div>
                    <button type="submit" class="btn btn-primary me-2">Update Password</button>
                  </div>
                </div>
              </form>
            </div>

            @if ($user->Ptk)
              {{-- ── Tab Data Diri ──────────────────────────── --}}
              <div class="tab-pane fade {{ $tabAktif === 'data-diri' ? 'show active' : '' }}" id="tab-data-diri" role="tabpanel">
                <form method="POST" action="{{ route('user.profil.update') }}">
                  @csrf
                  @method('PUT')
                  <input type="hidden" name="_tab" value="data-diri" />
                  <div class="row">
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="nama_ptk" name="nama_ptk"
                          value="{{ old('nama_ptk', $user->Ptk->nama_ptk) }}" required />
                        <label for="nama_ptk">Nama Lengkap (tanpa gelar)</label>
                      </div>
                      <small class="text-muted">Nama ini juga menjadi nama akun Anda.</small>
                    </div>
                    <div class="col-md-3 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="gelar_depan" name="gelar_depan"
                          value="{{ old('gelar_depan', $user->Ptk->gelar_depan) }}" />
                        <label for="gelar_depan">Gelar Depan</label>
                      </div>
                    </div>
                    <div class="col-md-3 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="gelar_belakang" name="gelar_belakang"
                          value="{{ old('gelar_belakang', $user->Ptk->gelar_belakang) }}" />
                        <label for="gelar_belakang">Gelar Belakang</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="nip" name="nip" inputmode="numeric"
                          value="{{ old('nip', $user->Ptk->nip) }}" />
                        <label for="nip">NIP / NUPTK</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="nik" name="nik" inputmode="numeric"
                          value="{{ old('nik', $user->Ptk->nik) }}" />
                        <label for="nik">NIK</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <select id="jenis_kelamin" name="jenis_kelamin" class="form-select">
                          <option value="L" @selected(old('jenis_kelamin', $user->Ptk->jenis_kelamin) === 'L')>Laki-laki</option>
                          <option value="P" @selected(old('jenis_kelamin', $user->Ptk->jenis_kelamin) === 'P')>Perempuan</option>
                        </select>
                        <label for="jenis_kelamin">Jenis Kelamin</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <select id="jenis_kepegawaian" name="jenis_kepegawaian" class="form-select">
                          <option value="">pilih jenis kepegawaian</option>
                          @foreach (['PNS', 'PPPK', 'Honorer'] as $jk)
                            <option value="{{ $jk }}" @selected(old('jenis_kepegawaian', $user->Ptk->jenis_kepegawaian) === $jk)>{{ $jk }}</option>
                          @endforeach
                          @if ($user->Ptk->jenis_kepegawaian && !in_array($user->Ptk->jenis_kepegawaian, ['PNS', 'PPPK', 'Honorer'], true))
                            <option value="{{ $user->Ptk->jenis_kepegawaian }}" @selected(old('jenis_kepegawaian', $user->Ptk->jenis_kepegawaian) === $user->Ptk->jenis_kepegawaian)>{{ $user->Ptk->jenis_kepegawaian }}</option>
                          @endif
                        </select>
                        <label for="jenis_kepegawaian">Jenis Kepegawaian</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="tempat_lahir" name="tempat_lahir"
                          value="{{ old('tempat_lahir', $user->Ptk->tempat_lahir) }}" />
                        <label for="tempat_lahir">Tempat Lahir</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input type="text" class="form-control flatpickr-date" id="tanggal_lahir" name="tanggal_lahir"
                          placeholder="DD/MM/YYYY"
                          value="{{ old('tanggal_lahir', $user->Ptk->tanggal_lahir ? $user->Ptk->tanggal_lahir->format('Y-m-d') : '') }}" />
                        <label for="tanggal_lahir">Tanggal Lahir</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="kode" name="kode"
                          value="{{ old('kode', $user->Ptk->kode) }}" />
                        <label for="kode">Kode PTK</label>
                      </div>
                    </div>
                    <div class="col-md-12 mb-4">
                      <div class="form-floating form-floating-outline">
                        <textarea class="form-control" id="alamat" name="alamat" rows="2">{{ old('alamat', $user->Ptk->alamat) }}</textarea>
                        <label for="alamat">Alamat</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" id="no_rekening" name="no_rekening" inputmode="numeric"
                          value="{{ old('no_rekening', $user->Ptk->no_rekening) }}" />
                        <label for="no_rekening">No. Rekening</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      @include('_partials.pilihan-bank', [
                        'id' => 'nama_bank',
                        'nama' => 'nama_bank',
                        'label' => 'Nama Bank',
                        'nilai' => old('nama_bank', $user->Ptk->nama_bank),
                      ])
                    </div>

                    <div class="col-md-12 mt-3 mb-4">
                      <hr>
                      <h6 class="fw-medium">Penugasan (diubah oleh Admin/Operator)</h6>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text" value="{{ $user->Ptk->jabatan ?? '-' }}" disabled />
                        <label>Jabatan</label>
                      </div>
                    </div>
                    <div class="col-md-6 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text"
                          value="{{ !empty($user->Ptk->peran_tambahan) ? implode(', ', $user->Ptk->peran_tambahan) : '-' }}" disabled />
                        <label>Peran Tambahan</label>
                      </div>
                    </div>
                    <div class="col-md-12 mb-4">
                      <div class="form-floating form-floating-outline">
                        <input class="form-control" type="text"
                          value="{{ $user->Ptk->sekolah?->detailTerbaru?->nama_sekolah ?? '-' }}" disabled />
                        <label>Sekolah</label>
                      </div>
                      <small class="text-muted">Jabatan, peran tambahan, dan sekolah diubah oleh Admin/Operator lewat menu Data PTK. Foto diganti dengan mengklik gambar profil.</small>
                    </div>

                    <div class="col-12 mt-2">
                      <button type="submit" class="btn btn-primary me-2">Simpan Data Diri</button>
                      <button type="reset" class="btn btn-outline-secondary">Reset</button>
                    </div>
                  </div>
                </form>
              </div>

              {{-- ── Tab Kepangkatan ────────────────────────── --}}
              <div class="tab-pane fade {{ $tabAktif === 'kepangkatan' ? 'show active' : '' }}" id="tab-kepangkatan" role="tabpanel">
                <div class="table-responsive mb-4">
                  <table class="table table-sm align-middle mb-0">
                    <thead>
                      <tr>
                        <th>Pangkat</th>
                        <th>Golongan</th>
                        <th>TMT</th>
                        <th>Nomor SK</th>
                        <th>Tanggal SK</th>
                        <th class="text-end">Aksi</th>
                      </tr>
                    </thead>
                    <tbody>
                      @forelse ($user->Ptk->riwayatPangkat as $r)
                        <tr>
                          <td>{{ $r->pangkat }}</td>
                          <td>{{ $r->golongan }}</td>
                          <td>{{ $r->tmt?->format('d/m/Y') }}</td>
                          <td>{{ $r->nomor_sk ?? '-' }}</td>
                          <td>{{ $r->tanggal_sk?->format('d/m/Y') ?? '-' }}</td>
                          <td class="text-end">
                            <button type="button" class="btn btn-icon btn-text-danger btn-sm rounded-pill hapus-pangkat"
                              data-id="{{ $r->id }}" title="Hapus">
                              <i class="icon-base ri ri-delete-bin-line"></i>
                            </button>
                          </td>
                        </tr>
                      @empty
                        <tr>
                          <td colspan="6" class="text-center text-muted">Belum ada riwayat kepangkatan.</td>
                        </tr>
                      @endforelse
                    </tbody>
                  </table>
                </div>

                <h6 class="fw-medium mb-3">Tambah Riwayat</h6>
                <div class="row">
                  <div class="col-md-6 mb-3">
                    <label class="form-label" for="pangkat-baru">Pangkat</label>
                    <input type="text" class="form-control" id="pangkat-baru" placeholder="mis. Penata" />
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label" for="golongan-baru">Golongan</label>
                    <input type="text" class="form-control" id="golongan-baru" placeholder="mis. III/c" />
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label" for="tmt-baru">TMT</label>
                    <input type="text" class="form-control flatpickr-date" id="tmt-baru" placeholder="DD/MM/YYYY" />
                  </div>
                  <div class="col-md-6 mb-3">
                    <label class="form-label" for="tanggal-sk-baru">Tanggal SK (opsional)</label>
                    <input type="text" class="form-control flatpickr-date" id="tanggal-sk-baru" placeholder="DD/MM/YYYY" />
                  </div>
                  <div class="col-md-12 mb-3">
                    <label class="form-label" for="nomor-sk-baru">Nomor SK (opsional)</label>
                    <input type="text" class="form-control" id="nomor-sk-baru" />
                  </div>
                </div>
                <button type="button" id="btn-tambah-pangkat" class="btn btn-outline-primary">
                  <i class="icon-base ri ri-add-line me-1"></i> Tambah Riwayat
                </button>
                <small class="text-muted d-block mt-2">Pangkat/golongan yang berlaku adalah entri dengan TMT terbaru.</small>
              </div>
            @endif

          </div>
        </div>
      </div>
    </div>
    <!--/ User Content -->
  </div>

  @include('_partials.crop-foto')
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
      const notyf = typeof Notyf !== 'undefined'
        ? new Notyf({ duration: 3000, ripple: true, dismissible: true, position: { x: 'right', y: 'top' } })
        : null;
      const toast = (pesan, sukses = true) => {
        if (notyf) {
          sukses ? notyf.success(pesan) : notyf.error(pesan);
        }
      };

      // Pesan sesudah muat ulang (tambah/hapus pangkat, hapus foto)
      const pesanTertunda = sessionStorage.getItem('profilPesan');
      if (pesanTertunda) {
        sessionStorage.removeItem('profilPesan');
        toast(pesanTertunda);
      }

      // Tab: hash di URL menang, klik tab memperbarui hash
      const dariHash = location.hash.replace('#', '');
      if (['akun', 'data-diri', 'kepangkatan'].includes(dariHash) && typeof bootstrap !== 'undefined') {
        const tombol = document.querySelector('[data-bs-target="#tab-' + dariHash + '"]');
        if (tombol) bootstrap.Tab.getOrCreateInstance(tombol).show();
      }
      document.querySelectorAll('[data-bs-toggle="tab"]').forEach(function(tombol) {
        tombol.addEventListener('shown.bs.tab', function() {
          history.replaceState(null, '', '#' + tombol.getAttribute('data-bs-target').replace('#tab-', ''));
        });
      });

      if (window.flatpickr) {
        document.querySelectorAll('.flatpickr-date').forEach(function(el) {
          flatpickr(el, { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true });
        });
      }

      // ── Foto: klik gambar untuk mengganti ──
      const wadahFoto = document.getElementById('wadah-foto');
      const inputFoto = document.getElementById('photo-cepat');
      if (wadahFoto && inputFoto) {
        wadahFoto.addEventListener('click', () => inputFoto.click());
        wadahFoto.addEventListener('keydown', (e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            inputFoto.click();
          }
        });

        // Sesudah modal potong ditutup: berkas yang tersisa di input
        // berarti pengguna memilih foto (hasil potong atau asli);
        // tombol Batal mengosongkan input sehingga tidak terunggah.
        const modalCrop = document.getElementById('modalCropFoto');
        modalCrop?.addEventListener('hidden.bs.modal', async function() {
          const berkas = inputFoto.files && inputFoto.files[0];
          if (!berkas) return;
          const muatan = new FormData();
          muatan.append('photo', berkas);
          inputFoto.value = '';
          try {
            const response = await fetch(@json(route('user.profil.foto')), {
              method: 'POST',
              headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
              body: muatan
            });
            const res = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(res.message || 'Gagal mengunggah foto.');
            document.getElementById('photo-preview').src = res.url;
            toast(res.message);
          } catch (err) {
            toast(err.message, false);
          }
        });
      }

      document.getElementById('btn-hapus-foto')?.addEventListener('click', async function() {
        const hasil = await Swal.fire({
          title: 'Hapus foto profil?',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Ya, hapus',
          cancelButtonText: 'Batal'
        });
        if (!hasil.isConfirmed) return;
        try {
          const response = await fetch(@json(route('user.profil.foto.hapus')), {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
          });
          const res = await response.json().catch(() => ({}));
          if (!response.ok) throw new Error(res.message || 'Gagal menghapus foto.');
          sessionStorage.setItem('profilPesan', res.message);
          location.reload();
        } catch (err) {
          toast(err.message, false);
        }
      });

      // ── Kepangkatan: tambah & hapus ──
      document.getElementById('btn-tambah-pangkat')?.addEventListener('click', async function() {
        const muatan = {
          pangkat: document.getElementById('pangkat-baru').value.trim(),
          golongan: document.getElementById('golongan-baru').value.trim(),
          tmt: document.getElementById('tmt-baru').value,
          nomor_sk: document.getElementById('nomor-sk-baru').value.trim() || null,
          tanggal_sk: document.getElementById('tanggal-sk-baru').value || null
        };
        if (!muatan.pangkat || !muatan.golongan || !muatan.tmt) {
          Swal.fire('Perhatian', 'Pangkat, golongan, dan TMT wajib diisi.', 'warning');
          return;
        }
        try {
          const response = await fetch(@json(route('user.profil.pangkat.store')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(muatan)
          });
          const res = await response.json().catch(() => ({}));
          if (!response.ok) throw new Error(res.message || 'Gagal menambah riwayat kepangkatan.');
          sessionStorage.setItem('profilPesan', res.message);
          location.hash = 'kepangkatan';
          location.reload();
        } catch (err) {
          toast(err.message, false);
        }
      });

      document.querySelectorAll('.hapus-pangkat').forEach(function(tombol) {
        tombol.addEventListener('click', async function() {
          const hasil = await Swal.fire({
            title: 'Hapus riwayat kepangkatan ini?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus',
            cancelButtonText: 'Batal'
          });
          if (!hasil.isConfirmed) return;
          try {
            const response = await fetch(@json(url('/user/profile/pangkat')) + '/' + tombol.dataset.id, {
              method: 'DELETE',
              headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
            });
            const res = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(res.message || 'Gagal menghapus riwayat kepangkatan.');
            sessionStorage.setItem('profilPesan', res.message);
            location.hash = 'kepangkatan';
            location.reload();
          } catch (err) {
            toast(err.message, false);
          }
        });
      });
    });
  </script>
@endsection
