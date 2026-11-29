@extends('layouts/layoutMaster')

@section('title', 'Status Nilai Rapor')

@section('content')

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Status Nilai Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Pantau kemajuan pengisian nilai per rombel. Halaman ini hanya untuk memantau; pengisian nilai dilakukan guru pengampu masing-masing. Wali kelas hanya melihat rombel bimbingannya.</p>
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
                  <td><a href="{{ route('rapor.status.show', $r->id) }}" class="btn btn-primary btn-sm">Lihat Status</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
