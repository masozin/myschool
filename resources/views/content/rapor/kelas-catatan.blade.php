@extends('layouts/layoutMaster')

@section('title', 'Catatan Wali Kelas')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.simpan-ajax')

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
    <div class="card-header">
      <h5 class="card-title mb-0">Catatan Wali Kelas — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ route('rapor.kelas.pelengkap', $rombel->id) }}" class="form-simpan-ajax">
        @csrf
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th style="min-width:12rem">Siswa</th>
                <th>Catatan Wali Kelas</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  <td>
                    <textarea class="form-control form-control-sm" rows="2" maxlength="1000" name="lengkap[{{ $a->id }}][catatan]"
                      placeholder="Catatan untuk {{ $a->siswa?->nama_siswa ?? 'siswa' }}…" @if (!$bolehUbah) disabled @endif>{{ $pelengkap[$a->id]->catatan_wali ?? '' }}</textarea>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary mt-3" @if (!$bolehUbah) disabled @endif>Simpan Catatan</button>
      </form>
    </div>
  </div>

@endsection
