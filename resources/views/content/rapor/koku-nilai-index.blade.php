@extends('layouts/layoutMaster')

@section('title', 'Nilai Kokurikuler')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0"><i class="ri ri-award-line me-2"></i>Nilai Kokurikuler — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Halaman koordinator projek: daftar ini hanya berisi kelompok yang Anda koordinir.
        Di dalamnya Anda menyusun tema &amp; kegiatan, menetapkan target dimensi, mengisi nilai
        capaian (Berkembang, Cakap, Mahir), dan menyusun deskripsi kokurikuler siswa.
      </p>
      @if (!$ptk)
        <p class="text-muted mb-0">Akun Anda belum terhubung ke data PTK, jadi belum ada kelompok yang Anda koordinir.</p>
      @endif
      @if ($ptk && $kelompoks->isEmpty() && $narasiList->isEmpty())
        <p class="text-muted mb-0">Belum ada kelompok yang Anda koordinir pada semester ini. Penunjukan koordinator dilakukan operator lewat menu Kelompok Kokurikuler.</p>
      @endif
      @if ($narasiList->isNotEmpty())
        <div class="alert alert-info">
          Semester ini tidak memakai kelompok kokurikuler di MySchool (deskripsi berasal dari Migrasi eRapor).
          Daftar di bawah hanya untuk dilihat — deskripsi yang sama tampil di Rapor Kelas dan cetak rapor siswa.
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th style="width:16rem">Siswa</th>
                <th style="width:10rem">Rombel</th>
                <th>Deskripsi Kokurikuler</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($narasiList as $n)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $n['siswa'] }}</td>
                  <td>{{ $n['rombel'] }}</td>
                  <td>{{ $n['narasi'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      @if ($kelompoks->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kelompok</th>
                <th style="width:9rem">Anggota</th>
                <th style="width:9rem">Kegiatan</th>
                <th style="width:12rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelompoks as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $k->nama }}</span></td>
                  <td>{{ $k->anggota_count }} siswa</td>
                  <td>{{ $k->kegiatan_count }}</td>
                  <td><a href="{{ route('rapor.koku.nilai.kegiatan', $k->id) }}" class="btn btn-primary btn-sm text-nowrap"><i class="ri ri-edit-line me-1"></i>Kelola</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
