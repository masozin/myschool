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
      <h5 class="card-title mb-0"><i class="ri ri-edit-line me-2"></i>Input Nilai Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Daftar ini hanya berisi pengampu yang Anda ampu sendiri. Pilih satu untuk mengisi nilai sumatif, sumatif akhir, dan mengatur deskripsi capaian.</p>
      @if ($pengampu->isEmpty())
        <p class="text-muted mb-0">Tidak ada pengampu atas nama Anda pada semester aktif. Pastikan data PTK Anda terhubung ke akun login ini.</p>
      @endif
      @if ($pengampu->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Mata Pelajaran</th>
                <th>Kelas</th>
                <th style="width:15rem">Progres Nilai Rapor</th>
                <th style="width:11rem">Status</th>
                <th style="width:10rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($pengampu as $p)
                @php($pr = $progres[$p->id] ?? null)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $p->mapping?->masterMapel?->nama ?? '-' }}</span></td>
                  <td>{{ $p->rombel?->nama_rombel ?? '-' }}</td>
                  <td>
                    @if ($pr)
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height:6px">
                          <div class="progress-bar" role="progressbar" style="width:{{ $pr['persen'] }}%"></div>
                        </div>
                        <span class="small text-muted text-nowrap">{{ $pr['sel_terisi'] }}/{{ $pr['sel_total'] }} sel ({{ $pr['persen'] }}%)</span>
                      </div>
                    @endif
                  </td>
                  <td>
                    @if ($pr)
                      <span class="badge {{ $pr['kelas'] }}">{{ $pr['status'] }}</span>
                    @endif
                  </td>
                  <td><a href="{{ route('rapor.nilai.grid', $p->id) }}" class="btn btn-primary btn-sm text-nowrap"><i class="ri ri-edit-line me-1"></i>Isi Nilai</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
