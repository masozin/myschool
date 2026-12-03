@extends('layouts/layoutMaster')

@section('title', 'Target Capaian')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if ($untukGuru)
    {{-- ================= TAMPILAN GURU: tanpa panel saringan ================= --}}
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0">Target Capaian Saya — Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5>
        @if ($bisaKelola)
          <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-salin-target">Salin Target</button>
            <button type="button" class="btn btn-primary btn-sm" id="btn-tambah-target">Tambah Target</button>
          </div>
        @endif
      </div>
      <div class="card-body">
        @if (!$bisaKelola)
          <p class="text-muted mb-0">Tidak ada pengampu atas nama Anda pada semester aktif, jadi belum ada target capaian yang dapat dikelola. Pastikan data PTK Anda terhubung ke akun login ini.</p>
        @endif
        @if ($bisaKelola && $targets->isEmpty())
          <p class="text-muted mb-0">Belum ada target capaian untuk semester ini. Tekan Tambah Target untuk mulai menyusun.</p>
        @endif
        @if ($targets->isNotEmpty())
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead>
                <tr><th style="width:3rem">No</th><th style="width:14%">Mapel</th><th style="width:7rem">Tingkat</th><th style="width:6rem">Kode</th><th>Target Capaian</th><th style="width:6rem">Aksi</th></tr>
              </thead>
              <tbody>
                @foreach ($targets as $t)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $t->mapelMaster?->nama ?? '-' }}</td>
                    <td>Kelas {{ $t->tingkat }}</td>
                    <td>{{ $t->kode ?? '-' }}</td>
                    <td>{{ $t->teks }}</td>
                    <td><div class="d-flex gap-1"><button type="button" class="btn btn-icon btn-outline-primary btn-sm btn-ubah-target" title="Ubah"
                        data-id="{{ $t->id }}" data-urutan="{{ $t->urutan }}" data-kode="{{ $t->kode ?? '' }}"
                        data-teks="{{ $t->teks }}"><i class="ri ri-pencil-line"></i></button>
                      <form method="POST" action="{{ route('rapor.target.destroy', $t->id) }}" class="form-konfirmasi-ajax d-inline" data-judul="Hapus Target Capaian" data-pesan="Hapus target capaian ini?" data-tombol="Ya, Hapus" data-bahaya="1">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-icon btn-outline-danger btn-sm" title="Hapus"><i class="ri ri-delete-bin-line"></i></button>
                      </form></div></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
        <p class="text-muted mb-0 mt-2">Nilai sumatif diisi per target capaian ini di halaman Input Nilai. Teks target menjadi bahan deskripsi capaian pada rapor, jadi tulislah sebagai potongan kalimat, misalnya "memahami pesan dalam teks narasi".</p>
      </div>
    </div>

    @if ($bisaKelola)
      {{-- Modal tambah / ubah target --}}
      <div class="modal fade" id="modal-target" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
          <form method="POST" id="form-target" action="{{ route('rapor.target.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="_method" id="target-method" value="POST">
            <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
            <input type="hidden" name="semester_ke" value="{{ $semesterKe }}">
            <div class="modal-header">
              <h5 class="modal-title" id="modal-target-judul">Tambah Target Capaian</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
              <div id="target-konteks-wrap">
                @if ($masters->count() > 1)
                  <div class="mb-3">
                    <label class="form-label">Mapel</label>
                    <select name="mapel_master_id" class="form-select select2">
                      @foreach ($masters as $m)
                        <option value="{{ $m->id }}">{{ $m->nama }}</option>
                      @endforeach
                    </select>
                  </div>
                @endif
                @if ($masters->count() <= 1)
                  <input type="hidden" name="mapel_master_id" value="{{ $masters->first()?->id }}">
                @endif
                @if (count($tingkatPilihan) > 1)
                  <div class="mb-3">
                    <label class="form-label">Kelas</label>
                    <select name="tingkat" class="form-select">
                      @foreach ($tingkatPilihan as $t)
                        <option value="{{ $t }}">Kelas {{ $t }}</option>
                      @endforeach
                    </select>
                  </div>
                @endif
                @if (count($tingkatPilihan) <= 1)
                  <input type="hidden" name="tingkat" value="{{ $tingkatPilihan[0] ?? 1 }}">
                @endif
              </div>
              <div class="mb-3">
                <label class="form-label">Kode (boleh kosong, mis. KD.1)</label>
                <input type="text" name="kode" id="target-kode" class="form-control" maxlength="20">
              </div>
              <div class="mb-3">
                <label class="form-label">Teks Target Capaian</label>
                <textarea name="teks" id="target-teks" class="form-control" rows="3" maxlength="500" required placeholder="memahami pesan dalam teks narasi"></textarea>
              </div>
              </div>
              <div class="mb-0" id="target-urutan-wrap" style="display:none">
                <label class="form-label">Urutan</label>
                <input type="number" name="urutan" id="target-urutan" class="form-control" min="0" value="0">
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary">Simpan Target</button>
            </div>
          </form>
        </div>
      </div>

      {{-- Modal salin target --}}
      <div class="modal fade" id="modal-salin-target" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
          <form method="POST" action="{{ route('rapor.target.salin') }}" class="modal-content">
            @csrf
            <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
            <div class="modal-header">
              <h5 class="modal-title">Salin Target Capaian</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
              @if ($masters->count() > 1)
                <div class="mb-3">
                  <label class="form-label">Mapel</label>
                  <select name="mapel_master_id" class="form-select select2">
                    @foreach ($masters as $m)
                      <option value="{{ $m->id }}">{{ $m->nama }}</option>
                    @endforeach
                  </select>
                </div>
              @endif
              @if ($masters->count() <= 1)
                <input type="hidden" name="mapel_master_id" value="{{ $masters->first()?->id }}">
              @endif
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label">Dari Kelas</label>
                  <select name="tingkat_sumber" class="form-select">
                    @foreach ([1, 2, 3, 4, 5, 6] as $t)
                      <option value="{{ $t }}">Kelas {{ $t }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Dari Semester</label>
                  <select name="semester_sumber" class="form-select">
                    <option value="1">Ganjil</option>
                    <option value="2">Genap</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Ke Kelas</label>
                  <select name="tingkat_tujuan" class="form-select">
                    @foreach (($tingkatPilihan !== [] ? $tingkatPilihan : [1, 2, 3, 4, 5, 6]) as $t)
                      <option value="{{ $t }}">Kelas {{ $t }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Ke Semester</label>
                  <select name="semester_tujuan" class="form-select">
                    <option value="1" @if ($semesterKe === 1) selected @endif>Ganjil</option>
                    <option value="2" @if ($semesterKe === 2) selected @endif>Genap</option>
                  </select>
                </div>
              </div>
              <p class="text-muted mt-3 mb-0">Target yang teksnya sudah ada di tujuan dilewati, jadi penyalinan aman diulang.</p>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary">Salin</button>
            </div>
          </form>
        </div>
      </div>

      <script>
        document.addEventListener('DOMContentLoaded', function () {
          var modalEl = document.getElementById('modal-target');
          var form = document.getElementById('form-target');
          var methodEl = document.getElementById('target-method');
          var judul = document.getElementById('modal-target-judul');
          var kode = document.getElementById('target-kode');
          var teks = document.getElementById('target-teks');
          var konteksWrap = document.getElementById('target-konteks-wrap');
          var urutanWrap = document.getElementById('target-urutan-wrap');
          var urutan = document.getElementById('target-urutan');
          var storeUrl = @json(route('rapor.target.store'));
          var updateTpl = @json(route('rapor.target.update', ['id' => '__ID__']));

          document.getElementById('btn-tambah-target').addEventListener('click', function () {
            form.action = storeUrl;
            methodEl.value = 'POST';
            judul.textContent = 'Tambah Target Capaian';
            kode.value = '';
            teks.value = '';
            konteksWrap.style.display = '';
            urutanWrap.style.display = 'none';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
          });

          document.querySelectorAll('.btn-ubah-target').forEach(function (btn) {
            btn.addEventListener('click', function () {
              form.action = updateTpl.replace('__ID__', btn.dataset.id);
              methodEl.value = 'PUT';
              judul.textContent = 'Ubah Target Capaian';
              kode.value = btn.dataset.kode;
              teks.value = btn.dataset.teks;
              urutan.value = btn.dataset.urutan;
              konteksWrap.style.display = 'none';
              urutanWrap.style.display = '';
              bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
          });
        });
      </script>
    @endif
  @endif

  @if (!$untukGuru)
    {{-- ================= TAMPILAN PEMANTAU: dengan panel saringan ================= --}}
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title mb-0">Saringan</h5>
      </div>
      <div class="card-body">
        <form method="GET" action="{{ route('rapor.target') }}" class="row g-3">
          <div class="col-md-5">
            <label class="form-label">Mapel</label>
            <select name="mapel" class="form-select select2" onchange="this.form.submit()">
              @foreach ($masters as $m)
                <option value="{{ $m->id }}" @if ($m->id === $mapelId) selected @endif>{{ $m->nama }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Tingkat</label>
            <select name="tingkat" class="form-select" onchange="this.form.submit()">
              @foreach ([1, 2, 3, 4, 5, 6] as $t)
                <option value="{{ $t }}" @if ($t === $tingkat) selected @endif>Kelas {{ $t }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Semester</label>
            <select name="semester_ke" class="form-select" onchange="this.form.submit()">
              <option value="1" @if ($semesterKe === 1) selected @endif>Ganjil</option>
              <option value="2" @if ($semesterKe === 2) selected @endif>Genap</option>
            </select>
          </div>
        </form>
        <p class="text-muted mt-3 mb-0">Anda membuka halaman ini sebagai pemantau: target capaian hanya dapat ditambah dan diubah oleh guru pengampu mapel ini.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h5 class="card-title mb-0">Daftar Target — {{ $masters->firstWhere('id', $mapelId)?->nama ?? '-' }}, Kelas {{ $tingkat }}, Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5>
      </div>
      <div class="card-body">
        @if ($targets->isEmpty())
          <p class="text-muted mb-0">Belum ada target capaian untuk kombinasi ini.</p>
        @endif
        @if ($targets->isNotEmpty())
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead>
                <tr><th style="width:3rem">No</th><th style="width:6rem">Kode</th><th>Target Capaian</th></tr>
              </thead>
              <tbody>
                @foreach ($targets as $t)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $t->kode ?? '-' }}</td>
                    <td>{{ $t->teks }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>
  @endif

@endsection

@section('page-script')
  <script>
    // Select2 untuk pemilih panjang — standar UI Fase 1 (myschool-standar-ui.md §5.3)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $('.select2').length) {
        $('.select2').each(function () {
          $(this).select2({
            placeholder: '-- pilih --',
            dropdownParent: $(this).parent()
          });
        });
      }
    });
  </script>
@endsection
