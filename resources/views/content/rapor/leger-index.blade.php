@extends('layouts/layoutMaster')

@section('title', 'Leger Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/rapor/leger') }}">
          <select name="sekolah_id" class="form-select form-select-sm select2" onchange="this.form.submit()">
            @foreach ($daftarSekolah as $ds)
              <option value="{{ $ds->id }}" {{ $ds->id === $sekolahId ? 'selected' : '' }}>
                {{ $ds->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $ds->id }}</option>
            @endforeach
          </select>
        </form>
      </div>
    </div>
    @if (!$sekolahId)
      <div class="alert alert-warning">Pilih sekolah dulu lewat pemilih di atas — daftar rombel mengikuti sekolah yang
        dipilih.</div>
    @endif
  @endhasanyrole

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Leger Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Pilih rombel untuk melihat rekap nilai rapor semua mapel dalam satu tabel. Guru hanya melihat rombel bimbingannya.</p>
      @if ($rombels->isEmpty())
        <p class="text-muted mb-0">Tidak ada rombel untuk tampilan ini pada semester aktif.</p>
      @endif
      @if ($rombels->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr><th>Rombel</th><th>Wali Kelas</th><th style="width:10rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($rombels as $r)
                <tr>
                  <td>{{ $r->nama_rombel }}</td>
                  <td>{{ $r->ptk?->nama_ptk ?? '-' }}</td>
                  <td><a href="{{ route('rapor.leger.show', $r->id) }}" class="btn btn-primary btn-sm">Lihat Leger</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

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
