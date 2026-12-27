@extends('layouts/layoutMaster')

@section('title', 'Perangkat Pembelajaran')

@section('content')
  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-1">Perangkat Pembelajaran</h5>
      <div class="small text-body-secondary">
        ATP, Program Tahunan, Program Semester, dan rincian minggu efektif.
        @if ($semester)
          Semester {{ $semester->semester }} {{ $semester->tahun_pelajaran }}.
        @endif
        TP yang disusun di sini adalah TP yang sama dengan yang dipakai Input Nilai Rapor.
      </div>
    </div>
    <div class="card-body">
      @if (!$sekolahId)
        <div class="alert alert-warning mb-0">
          Sekolah belum dipilih. Pilih sekolah lebih dulu, lalu buka halaman ini lagi.
        </div>
      @endif

      @if ($sekolahId && $pengampu->isEmpty())
        <div class="alert alert-info mb-0">
          Belum ada pengampu yang dapat dibuka pada semester ini.
          Guru hanya melihat mata pelajaran yang diampunya sendiri;
          pastikan data PTK terhubung ke akun login dan pengampu semester ini sudah dibuat operator.
        </div>
      @endif

      @if ($pengampu->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Mata Pelajaran</th>
                <th>Kelas</th>
                <th>Guru</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($pengampu as $p)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td class="fw-semibold">{{ $p->namaMapelTampil() }}</td>
                  <td>{{ $p->rombel?->nama_rombel ?? '-' }}</td>
                  <td>{{ $p->ptk?->nama_ptk ?? '-' }}</td>
                  <td class="text-end">
                    <a href="{{ route('perangkat-pembelajaran.show', $p->id) }}"
                      class="btn btn-primary btn-sm">
                      <i class="ri ri-folder-open-line me-1"></i>Buka
                    </a>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>
@endsection
