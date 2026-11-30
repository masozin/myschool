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
        Isi predikat dan keterangan tiap peserta — keterangan itulah yang tampil di rapor siswa.
        Bagian pertama berisi kelas ekskul yang Anda bina; bagian kedua berisi ekskul yang diikuti
        siswa rombel Anda sebagai wali kelas (di sana Anda hanya mengisi siswa rombel Anda sendiri).
      </p>
      @if (!$ptk)
        <p class="text-muted mb-0">Akun Anda belum terhubung ke data PTK, jadi belum ada kelas ekskul yang berkaitan dengan Anda.</p>
      @endif
      @if ($ptk && $kelasList->isEmpty() && $kelasWaliList->isEmpty() && $nilaiLama->isEmpty())
        <p class="text-muted mb-0">Belum ada kelas ekskul yang Anda bina, dan belum ada siswa rombel Anda yang mengikuti ekskul pada semester ini. Penunjukan pembina dan peserta dilakukan operator lewat menu Kelas Ekskul.</p>
      @endif
      @if ($nilaiLama->isNotEmpty())
        <div class="alert alert-info">
          Semester ini tidak memakai kelas ekskul di MySchool (nilai berasal dari Migrasi eRapor).
          Daftar di bawah hanya untuk dilihat — nilai yang sama tampil di cetak rapor siswa.
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th style="width:15rem">Siswa</th>
                <th style="width:9rem">Rombel</th>
                <th style="width:11rem">Ekstrakurikuler</th>
                <th style="width:9rem">Predikat</th>
                <th>Keterangan</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($nilaiLama as $n)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $n['siswa'] }}</td>
                  <td>{{ $n['rombel'] }}</td>
                  <td>{{ $n['ekskul'] }}</td>
                  <td>{{ $n['predikat'] }}</td>
                  <td>{{ $n['keterangan'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      @if ($kelasList->isNotEmpty())
        <h6 class="mt-2">Kelas yang Anda bina</h6>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kelas Ekskul</th>
                <th style="width:9rem">Anggota</th>
                <th style="width:11rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelasList as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $k->nama }}</span></td>
                  <td>{{ $k->peserta_count }} siswa</td>
                  <td><a href="{{ route('rapor.ekskul.nilai.grid', $k->id) }}" class="btn btn-primary btn-sm text-nowrap"><i class="ri ri-edit-line me-1"></i>Input Nilai</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      @if ($kelasWaliList->isNotEmpty())
        <h6 class="mt-4">Ekskul yang diikuti siswa rombel Anda</h6>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kelas Ekskul</th>
                <th>Pembina</th>
                <th style="width:11rem">Siswa Rombel Anda</th>
                <th style="width:11rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelasWaliList as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $k->nama }}</span></td>
                  <td>{{ $k->pembina?->nama_ptk ?? '-' }}</td>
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
