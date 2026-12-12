@extends('layouts/layoutMaster')

@section('title', 'Kenaikan Kelas')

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
      <h5 class="card-title mb-0">Kenaikan Kelas — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Teks keterangan boleh dikosongkan — rapor akan menulis otomatis, mis. "Naik ke kelas {{ ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'][(int) $rombel->tingkat] ?? '' }}". Isi hanya bila ingin kalimat lain.</p>
      <form method="POST" action="{{ route('rapor.kelas.pelengkap', $rombel->id) }}" class="form-simpan-ajax">
        @csrf
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                <th style="width:13rem">Keputusan</th>
                <th style="min-width:16rem">Teks Keterangan (opsional)</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  <td>
                    <select class="form-select form-select-sm" name="lengkap[{{ $a->id }}][kenaikan_status]" @if (!$bolehUbah) disabled @endif>
                      <option value="">— belum diputuskan —</option>
                      <option value="naik" @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'naik') selected @endif>Naik</option>
                      <option value="tidak_naik" @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'tidak_naik') selected @endif>Tidak Naik</option>
                    </select>
                  </td>
                  <td>
                    <input type="text" class="form-control form-control-sm" name="lengkap[{{ $a->id }}][kenaikan_teks]" maxlength="250"
                      value="{{ $pelengkap[$a->id]->kenaikan_teks ?? '' }}" @if (!$bolehUbah) disabled @endif>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary mt-3" @if (!$bolehUbah) disabled @endif>Simpan Keputusan</button>
      </form>
    </div>
  </div>

@endsection
