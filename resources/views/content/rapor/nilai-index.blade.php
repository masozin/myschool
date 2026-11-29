@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Rapor')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Input Nilai Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Daftar ini hanya berisi pengampu yang Anda ampu sendiri. Pilih satu untuk mengisi nilai formatif per TP, sumatif, dan sumatif akhir.</p>
      @if ($pengampu->isEmpty())
        <p class="text-muted mb-0">Tidak ada pengampu atas nama Anda pada semester aktif. Pastikan data PTK Anda terhubung ke akun login ini.</p>
      @endif
      @if ($pengampu->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr><th>Rombel</th><th>Mata Pelajaran</th><th>Guru</th><th style="width:9rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($pengampu as $p)
                <tr>
                  <td>{{ $p->rombel?->nama_rombel ?? '-' }}</td>
                  <td>{{ $p->mapping?->masterMapel?->nama ?? '-' }}</td>
                  <td>{{ $p->ptk?->nama_ptk ?? '-' }}</td>
                  <td><a href="{{ route('rapor.nilai.grid', $p->id) }}" class="btn btn-primary btn-sm">Isi Nilai</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
