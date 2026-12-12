@extends('layouts/layoutMaster')

@section('title', 'Kelompok Kokurikuler')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
  @include('content.rapor.partials.simpan-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Kelompok Kokurikuler — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
      <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-kelompok"><i class="ri ri-add-line me-1"></i>Tambah Kelompok</button>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Di halaman ini operator hanya mengatur <strong>kelompok, anggota, dan koordinatornya</strong>.
        Tema, kegiatan, target dimensi, nilai, dan deskripsi diisi oleh koordinator masing-masing
        lewat menu <strong>Nilai Kokurikuler</strong>.
      </p>

      @if (count($sekolahList) > 1)
        <form method="GET" class="mb-3" style="max-width:24rem">
          <div class="form-floating form-floating-outline">
          <select name="sekolah" id="koku-pilih-sekolah" class="form-select select2" onchange="this.form.submit()">
            @foreach ($sekolahList as $s)
              <option value="{{ $s['id'] }}" @if (($sekolah?->id ?? 0) === $s['id']) selected @endif>{{ $s['nama'] }}</option>
            @endforeach
          </select>
          <label for="koku-pilih-sekolah">Sekolah</label>
          </div>
        </form>
      @endif

      @if ($kelompoks->isEmpty())
        <p class="text-muted mb-0">Belum ada kelompok kokurikuler pada semester aktif. Tekan Tambah Kelompok untuk membuat yang pertama.</p>
      @endif
      @if ($kelompoks->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Nama Kelompok</th>
                <th>Koordinator</th>
                <th style="width:8rem">Anggota</th>
                <th style="width:15rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelompoks as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $k->nama }}</span></td>
                  <td>{{ $k->koordinator?->nama_ptk ?? '— belum ditunjuk —' }}</td>
                  <td>{{ $k->anggota_count }} siswa</td>
                  <td>
                    <div class="d-flex flex-wrap gap-1">
                      <a href="{{ route('rapor.koku.kelompok.anggota', $k->id) }}" class="btn btn-outline-primary btn-sm text-nowrap"><i class="ri ri-group-line me-1"></i>Anggota</a>
                      <button type="button" class="btn btn-outline-secondary btn-sm btn-ubah-kelompok" title="Ubah kelompok"
                        data-id="{{ $k->id }}" data-nama="{{ $k->nama }}" data-koordinator="{{ $k->koordinator_ptk_id ?? '' }}"><i class="ri ri-pencil-line"></i></button>
                      <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.kelompok.destroy', $k->id) }}" data-judul="Hapus Kelompok" data-pesan="Hapus kelompok ini beserta kegiatan & nilainya?" data-tombol="Ya, Hapus" data-bahaya="1">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus kelompok" @if (in_array($k->id, $kelompokTerkunci ?? [], true)) disabled @endif><i class="ri ri-delete-bin-line"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

  <div class="modal fade" id="modal-tambah-kelompok" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.koku.kelompok.store') }}" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <input type="hidden" name="sekolah" value="{{ $sekolah?->id }}">
        <div class="modal-header">
          <h5 class="modal-title">Tambah Kelompok Kokurikuler</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <input type="text" name="nama" id="koku-nama" class="form-control" required maxlength="150" placeholder="Nama Kelompok">
            <label for="koku-nama">Nama Kelompok</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <select name="koordinator_ptk_id" id="koku-koordinator" class="form-select select2">
              <option value="">— belum ditunjuk —</option>
              @foreach ($ptkList as $p)
                <option value="{{ $p->id }}">{{ $p->nama_ptk }}</option>
              @endforeach
            </select>
            <label for="koku-koordinator">Koordinator (guru penanggung jawab)</label>
          </div>
          <div class="form-text mb-3">Koordinator inilah yang akan mengisi tema, kegiatan, nilai, dan deskripsi kelompok ini.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Kelompok</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="modal-ubah-kelompok" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" id="form-ubah-kelompok" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        @method('PUT')
        <div class="modal-header">
          <h5 class="modal-title">Ubah Kelompok Kokurikuler</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <input type="text" name="nama" id="ubah-nama" class="form-control" required maxlength="150" placeholder="Nama Kelompok">
            <label for="ubah-nama">Nama Kelompok</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <select name="koordinator_ptk_id" id="ubah-koordinator" class="form-select select2">
              <option value="">— belum ditunjuk —</option>
              @foreach ($ptkList as $p)
                <option value="{{ $p->id }}">{{ $p->nama_ptk }}</option>
              @endforeach
            </select>
            <label for="ubah-koordinator">Koordinator (guru penanggung jawab)</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    document.querySelectorAll('.btn-ubah-kelompok').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var form = document.getElementById('form-ubah-kelompok');
        form.action = '{{ url('rapor/koku/kelompok') }}/' + btn.dataset.id;
        document.getElementById('ubah-nama').value = btn.dataset.nama;
        document.getElementById('ubah-koordinator').value = btn.dataset.koordinator;
        if (window.jQuery) {
          $('#ubah-koordinator').trigger('change');
        }
        new bootstrap.Modal(document.getElementById('modal-ubah-kelompok')).show();
      });
    });
  </script>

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
