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
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Leger {{ $rombel->nama_rombel }} — {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }} (Wali: {{ $rombel->ptk?->nama_ptk ?? '-' }})</h5>
      <div class="d-flex gap-2">
        <a href="{{ route('rapor.leger.excel', $rombel->id) }}" class="btn btn-success btn-sm">Unduh Excel</a>
        <a href="{{ route('rapor.leger') }}" class="btn btn-outline-secondary btn-sm">Daftar Rombel</a>
      </div>
    </div>
    <div class="card-body">
      @if ($kolom->isEmpty())
        <p class="text-muted mb-0">Belum ada nilai rapor untuk rombel ini. Leger terisi sesudah guru menghitung nilai rapor di Input Nilai Rapor.</p>
      @endif
      @if ($kolom->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle text-center">
            <thead>
              <tr>
                <th style="min-width:3rem">No</th>
                <th class="text-start" style="min-width:13rem">Nama Siswa</th>
                @foreach ($kolom as $m)
                  <th title="{{ $m->nama }}">{{ $m->nama_singkat ?: $m->nama }}</th>
                @endforeach
                <th>Jumlah</th>
                <th>Rata-rata</th>
                <th>Peringkat</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td class="text-start">{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  @foreach ($kolom as $m)
                    <td>{{ isset($matriks[$a->id][$m->id]) && $matriks[$a->id][$m->id] !== null ? (int) round($matriks[$a->id][$m->id]) : '' }}</td>
                  @endforeach
                  <td>{{ $jumlahSiswa[$a->id] !== null ? (int) round($jumlahSiswa[$a->id]) : '' }}</td>
                  <td>{{ $rataSiswa[$a->id] !== null ? number_format($rataSiswa[$a->id], 2) : '' }}</td>
                  <td>{{ $peringkat[$a->id] ?? '' }}</td>
                  <td>
                    @if (!isset($statusFinal[$a->id]))
                      <span class="badge bg-label-secondary">Belum ada nilai</span>
                    @elseif ($statusFinal[$a->id] === true)
                      <span class="badge bg-success">FINAL</span>
                    @else
                      <span class="badge bg-label-warning">Draf</span>
                    @endif
                  </td>
                </tr>
              @endforeach
              <tr class="fw-bold">
                <td colspan="2" class="text-start">Rata-rata Kelas</td>
                @foreach ($kolom as $m)
                  <td>{{ $rataMapel[$m->id] !== null ? number_format($rataMapel[$m->id], 2) : '' }}</td>
                @endforeach
                <td colspan="4"></td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="text-muted mb-0">Status FINAL berarti seluruh nilai rapor siswa itu sudah dikunci lewat finalisasi Rapor Kelas; Draf berarti masih ada yang belum final.</p>
      @endif
    </div>
  </div>

@endsection
