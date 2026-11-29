@extends('layouts/layoutMaster')

@section('title', 'Leger Rapor')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Leger Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Pilih rombel untuk melihat rekap nilai akhir semua mapel dalam satu tabel. Guru hanya melihat rombel bimbingannya.</p>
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
