@extends('layouts/layoutMaster')

@section('title', 'Cetak Rapor')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Rapor Kelas</a>
  </div>

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h5 class="card-title mb-0">Cetak Rapor — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
      <a href="{{ route('rapor.kelas.cetak', $rombel->id) }}" target="_blank" class="btn btn-primary btn-sm">
        <i class="ri ri-printer-line me-1"></i>Cetak Semua Rapor
      </a>
    </div>
    <div class="card-body">
      <p class="text-muted">Cetak per siswa: <strong>Rapor</strong> (isi nilai 2 halaman), <strong>Sampul</strong> (halaman sampul rapor), dan <strong>Identitas</strong> (biodata peserta didik). Tombol di kanan atas mencetak rapor semua siswa sekaligus dalam satu berkas.</p>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Siswa</th>
              <th>NISN</th>
              <th style="width:21rem">Aksi Cetak</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                <td>{{ $a->siswa?->nisn ?? '-' }}</td>
                <td>
                  <div class="d-flex flex-wrap gap-1">
                    <a href="{{ route('rapor.cetak.siswa', $a->id) }}" target="_blank" class="btn btn-primary btn-sm"><i class="ri ri-file-text-line me-1"></i>Rapor</a>
                    <a href="{{ route('rapor.cetak.sampul', $a->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="ri ri-book-cover-line me-1"></i>Sampul</a>
                    <a href="{{ route('rapor.cetak.identitas', $a->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="ri ri-id-card-line me-1"></i>Identitas</a>
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

@endsection
