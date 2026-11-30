@extends('layouts/layoutMaster')

@section('title', 'Nilai Ekskul')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0"><i class="ri ri-trophy-line me-2"></i>Nilai Ekskul — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Halaman pembina ekskul: daftar ini hanya berisi kelas ekskul yang Anda bina.
        Isi predikat dan keterangan tiap peserta — keterangan itulah yang tampil di rapor siswa.
      </p>
      @if (!$ptk)
        <p class="text-muted mb-0">Akun Anda belum terhubung ke data PTK, jadi belum ada kelas ekskul yang Anda bina.</p>
      @endif
      @if ($ptk && $kelasList->isEmpty())
        <p class="text-muted mb-0">Belum ada kelas ekskul yang Anda bina pada semester aktif. Penunjukan pembina dilakukan operator lewat menu Kelas Ekskul.</p>
      @endif
      @if ($kelasList->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kelas Ekskul</th>
                <th>Rombel</th>
                <th style="width:9rem">Peserta</th>
                <th style="width:11rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelasList as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $k->nama }}</span></td>
                  <td>{{ $k->rombel?->nama_rombel ?? '-' }}</td>
                  <td>{{ $k->peserta_count }} siswa</td>
                  <td><a href="{{ route('rapor.ekskul.nilai.grid', $k->id) }}" class="btn btn-primary btn-sm text-nowrap"><i class="ri ri-edit-line me-1"></i>Input Nilai</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
