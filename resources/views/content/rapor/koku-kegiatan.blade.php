@extends('layouts/layoutMaster')

@section('title', 'Tema & Kegiatan Kokurikuler')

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

  <div class="mb-3">
    <a href="{{ route('rapor.koku.nilai') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Daftar Kelompok Saya</a>
  </div>

  @if ($kelompokTerkunci)
    <div class="alert alert-warning">Kelompok ini memiliki anggota dari rombel yang rapornya sudah <strong>difinalisasi</strong> — kegiatan tidak bisa dihapus karena akan menghapus nilai kokurikuler siswa. Buka kunci finalisasi rombel terkait dulu bila memang perlu mengubah struktur.</div>
  @endif
  <div class="alert alert-info">
    Anda sedang mengelola kokurikuler kelompok <strong>{{ $kelompok->nama }}</strong>.
    Alurnya: susun <strong>Tema &amp; Kegiatan</strong> di halaman ini, tetapkan <strong>Target Dimensi</strong>
    tiap kegiatan, isi <strong>Nilai</strong>, lalu susun <strong>Deskripsi</strong>.
    <a href="{{ route('rapor.koku.nilai.deskripsi', $kelompok->id) }}" class="alert-link">Ke halaman Deskripsi</a>
    · <a href="{{ route('rapor.koku.nilai') }}" class="alert-link">Kembali ke daftar kelompok saya</a>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Tema Kokurikuler</h5></div>
    <div class="card-body">
      <form method="POST" action="{{ route('rapor.koku.nilai.tema.store', $kelompok->id) }}" class="d-flex flex-wrap gap-2 mb-3 form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <input type="text" name="nama" class="form-control" style="max-width:26rem" required maxlength="200" placeholder="Nama tema baru, mis. Keagamaan">
        <button type="submit" class="btn btn-primary btn-sm">Tambah Tema</button>
      </form>
      @if ($temas->isEmpty())
        <p class="text-muted mb-0">Belum ada tema. Tema bersifat pilihan — kegiatan boleh tanpa tema.</p>
      @endif
      @if ($temas->isNotEmpty())
        <div class="d-flex flex-wrap gap-1">
          @foreach ($temas as $t)
            <span class="badge bg-light text-dark border d-inline-flex align-items-center gap-1">
              {{ $t->nama }}
              <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.nilai.tema.destroy', [$kelompok->id, $t->id]) }}" data-judul="Hapus Tema" data-pesan="Hapus tema ini?" data-tombol="Ya, Hapus" data-bahaya="1">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-icon p-0" title="Hapus tema"><i class="ri ri-close-line"></i></button>
              </form>
            </span>
          @endforeach
        </div>
      @endif
    </div>
  </div>

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Kegiatan Kokurikuler</h5>
      <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-kegiatan"><i class="ri ri-add-line me-1"></i>Tambah Kegiatan</button>
    </div>
    <div class="card-body">
      @if ($kegiatans->isEmpty())
        <p class="text-muted mb-0">Belum ada kegiatan untuk kelompok ini. Tekan Tambah Kegiatan untuk membuat yang pertama.</p>
      @endif
      @if ($kegiatans->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kegiatan</th>
                <th>Tema</th>
                <th style="width:8rem">Target</th>
                <th style="width:17rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kegiatans as $g)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>
                    <span class="fw-semibold">{{ $g->nama }}</span>
                    @if ($g->tujuan)
                      <div class="text-muted" style="font-size:.8rem">{{ $g->tujuan }}</div>
                    @endif
                  </td>
                  <td>{{ $g->tema?->nama ?? '-' }}</td>
                  <td>{{ $g->target_count }} subdimensi</td>
                  <td>
                    <div class="d-flex flex-wrap gap-1">
                      <a href="{{ route('rapor.koku.nilai.target', $g->id) }}" class="btn btn-outline-primary btn-sm text-nowrap">Target Dimensi</a>
                      <a href="{{ route('rapor.koku.nilai.grid', $g->id) }}" class="btn btn-primary btn-sm text-nowrap">Input Nilai</a>
                      <button type="button" class="btn btn-outline-secondary btn-sm btn-ubah-kegiatan" title="Ubah kegiatan"
                        data-id="{{ $g->id }}" data-nama="{{ $g->nama }}" data-tema="{{ $g->tema_id ?? '' }}" data-tujuan="{{ $g->tujuan ?? '' }}"><i class="ri ri-pencil-line"></i></button>
                      <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.nilai.kegiatan.destroy', $g->id) }}" data-judul="Hapus Kegiatan" data-pesan="Hapus kegiatan ini beserta target & nilainya?" data-tombol="Ya, Hapus" data-bahaya="1">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus kegiatan" @if ($kelompokTerkunci) disabled @endif><i class="ri ri-delete-bin-line"></i></button>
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

  <div class="modal fade" id="modal-tambah-kegiatan" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.koku.nilai.kegiatan.store', $kelompok->id) }}" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Tambah Kegiatan Kokurikuler</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <input type="text" name="nama" id="koku-kegiatan-nama" class="form-control" required maxlength="250" placeholder="Nama Kegiatan">
            <label for="koku-kegiatan-nama">Nama Kegiatan</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <select name="tema_id" id="koku-kegiatan-tema" class="form-select select2">
              <option value="">— tanpa tema —</option>
              @foreach ($temas as $t)
                <option value="{{ $t->id }}">{{ $t->nama }}</option>
              @endforeach
            </select>
            <label for="koku-kegiatan-tema">Tema</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <textarea name="tujuan" id="koku-kegiatan-tujuan" class="form-control" rows="2" maxlength="500" placeholder="Tujuan Akhir Kegiatan" style="height:4.5rem"></textarea>
            <label for="koku-kegiatan-tujuan">Tujuan Akhir Kegiatan</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Kegiatan</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="modal-ubah-kegiatan" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" id="form-ubah-kegiatan" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        @method('PUT')
        <div class="modal-header">
          <h5 class="modal-title">Ubah Kegiatan Kokurikuler</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <input type="text" name="nama" id="ubah-nama" class="form-control" required maxlength="250" placeholder="Nama Kegiatan">
            <label for="ubah-nama">Nama Kegiatan</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <select name="tema_id" id="ubah-tema" class="form-select select2">
              <option value="">— tanpa tema —</option>
              @foreach ($temas as $t)
                <option value="{{ $t->id }}">{{ $t->nama }}</option>
              @endforeach
            </select>
            <label for="ubah-tema">Tema</label>
          </div>
          <div class="form-floating form-floating-outline mb-3">
            <textarea name="tujuan" id="ubah-tujuan" class="form-control" rows="2" maxlength="500" placeholder="Tujuan Akhir Kegiatan" style="height:4.5rem"></textarea>
            <label for="ubah-tujuan">Tujuan Akhir Kegiatan</label>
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
    document.querySelectorAll('.btn-ubah-kegiatan').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var form = document.getElementById('form-ubah-kegiatan');
        form.action = '{{ url('rapor/koku/nilai/kegiatan') }}/' + btn.dataset.id;
        document.getElementById('ubah-nama').value = btn.dataset.nama;
        document.getElementById('ubah-tema').value = btn.dataset.tema;
        document.getElementById('ubah-tujuan').value = btn.dataset.tujuan;
        new bootstrap.Modal(document.getElementById('modal-ubah-kegiatan')).show();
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
