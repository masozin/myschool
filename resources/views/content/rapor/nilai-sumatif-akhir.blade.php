@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Sumatif Akhir')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif


  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Sumatif Akhir</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        Input Nilai Sumatif Akhir — {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
      </h5>
      <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Satu nilai Sumatif Akhir Semester (SAS) per siswa. Nilai ini digabung rata dengan rata-rata
        sumatif menjadi nilai rapor. Kosongkan sel untuk menghapus nilainya.
      </p>
    </div>
  </div>

  <form method="POST" action="{{ route('rapor.nilai.sumatif_akhir.simpan', $pengampu->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Nama</th>
                <th style="width:12rem">Nilai Sumatif Akhir</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  <td>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                      name="sumatif_akhir[{{ $a->id }}]" value="{{ $nilai[$a->id]['SA'] ?? '' }}">
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Nilai Sumatif Akhir</button>
      </div>
    </div>
  </form>

@endsection
