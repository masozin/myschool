@extends('layouts/layoutMaster')

@section('title', 'Status Nilai Rapor')

@section('content')

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Status Nilai {{ $rombel->nama_rombel }} — {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }} ({{ $jumlahSiswa }} siswa, Wali: {{ $rombel->ptk?->nama_ptk ?? '-' }})</h5>
      <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm">Daftar Rapor Kelas</a>
    </div>
    <div class="card-body">
      @if ($baris === [])
        <p class="text-muted mb-0">Belum ada pengampu maupun nilai rapor untuk rombel ini pada semester ini.</p>
      @endif
      @if ($baris !== [])
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr><th>Mapel</th><th>Guru Pengampu</th><th style="width:9rem">Siswa Terisi Nilai</th><th style="width:9rem">Nilai Rapor Draf</th><th style="width:9rem">Nilai Rapor Final</th><th style="width:12rem">Status</th></tr>
            </thead>
            <tbody>
              @foreach ($baris as $b)
                <tr>
                  <td>{{ $b['pengampu']->mapping?->masterMapel?->nama ?? '-' }}</td>
                  <td>{{ $b['pengampu']->ptk?->nama_ptk ?? '-' }}</td>
                  <td>{{ $b['sudah_isi'] }} / {{ $jumlahSiswa }}</td>
                  <td>{{ $b['draf'] }}</td>
                  <td>{{ $b['final'] }}</td>
                  <td>
                    @if ($b['status'] === 'Final')
                      <span class="badge bg-success">Final</span>
                    @endif
                    @if ($b['status'] === 'Lengkap, belum final')
                      <span class="badge bg-info">Lengkap, belum final</span>
                    @endif
                    @if ($b['status'] === 'Sedang diisi')
                      <span class="badge bg-warning">Sedang diisi</span>
                    @endif
                    @if ($b['status'] === 'Belum diisi')
                      <span class="badge bg-label-secondary">Belum diisi</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <p class="text-muted mb-0">"Siswa Terisi Nilai" menghitung siswa yang sudah punya nilai formatif/sumatif apa pun; "Nilai Rapor" terisi sesudah guru menekan Hitung Nilai Rapor di halamannya.</p>
      @endif
    </div>
  </div>

@endsection
