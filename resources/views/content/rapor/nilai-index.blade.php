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
      <form method="GET" action="{{ route('rapor.nilai') }}" class="d-flex gap-2">
        <select name="sekolah" class="form-select form-select-sm">
          <option value="0">Semua Sekolah</option>
          @foreach ($sekolahList as $s)
            <option value="{{ $s['id'] }}" @if ($s['id'] === $sekolahId) selected @endif>{{ $s['nama'] }}</option>
          @endforeach
        </select>
        <button type="submit" class="btn btn-outline-primary btn-sm">Saring</button>
      </form>
    </div>
    <div class="card-body">
      <p class="text-muted">Pilih pengampu untuk mengisi nilai formatif per TP, sumatif, dan sumatif akhir rombel itu. Guru hanya melihat pengampu yang diampunya sendiri.</p>
      @if ($pengampu->isEmpty())
        <p class="text-muted mb-0">Tidak ada pengampu pada semester aktif untuk tampilan ini.</p>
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
