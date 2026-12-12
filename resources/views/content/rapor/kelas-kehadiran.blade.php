@extends('layouts/layoutMaster')

@section('title', 'Kehadiran Rapor')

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

  <div class="mb-3 d-flex flex-wrap gap-2">
    <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Rapor Kelas</a>
    @if ($bolehUbah)
      <a href="{{ route('rapor.kelas.kehadiran.impor', $rombel->id) }}" class="btn btn-outline-primary btn-sm"><i class="ri ri-upload-2-line me-1"></i>Impor Kehadiran</a>
    @endif
  </div>

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Kehadiran — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
    </div>
    <div class="card-body">
      @if (!$adaPresensi)
        <div class="alert alert-warning">Belum ada data Presensi untuk rombel ini pada semester ini. Angka ketidakhadiran harus diisi sendiri — lewat halaman ini atau Impor Kehadiran — karena kotak yang kosong akan tercetak “-” di rapor.</div>
        <p class="text-muted">Isi jumlah hari Sakit, Izin, dan Tanpa Keterangan tiap siswa sesuai catatan semester ini.</p>
      @endif
      @if ($adaPresensi)
        <p class="text-muted">Angka kecil di bawah kolom adalah hitungan otomatis dari presensi. Isi kotaknya hanya bila ingin menimpa angka itu di rapor; kosong = pakai hitungan presensi.</p>
      @endif
      <form method="POST" action="{{ route('rapor.kelas.pelengkap', $rombel->id) }}" class="form-simpan-ajax">
        @csrf
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                <th style="width:11rem">Sakit</th>
                <th style="width:11rem">Izin</th>
                <th style="width:11rem">Tanpa Keterangan</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  <td>
                    <input type="number" min="0" class="form-control form-control-sm" name="lengkap[{{ $a->id }}][sakit]"
                      value="{{ $pelengkap[$a->id]->hadir_sakit ?? '' }}" @if (!$bolehUbah) disabled @endif>
                    @if ($adaPresensi)
                      <small class="text-muted">presensi: {{ $hadirHitung[$a->id]['sakit'] }}</small>
                    @endif
                  </td>
                  <td>
                    <input type="number" min="0" class="form-control form-control-sm" name="lengkap[{{ $a->id }}][izin]"
                      value="{{ $pelengkap[$a->id]->hadir_izin ?? '' }}" @if (!$bolehUbah) disabled @endif>
                    @if ($adaPresensi)
                      <small class="text-muted">presensi: {{ $hadirHitung[$a->id]['izin'] }}</small>
                    @endif
                  </td>
                  <td>
                    <input type="number" min="0" class="form-control form-control-sm" name="lengkap[{{ $a->id }}][alpa]"
                      value="{{ $pelengkap[$a->id]->hadir_alpa ?? '' }}" @if (!$bolehUbah) disabled @endif>
                    @if ($adaPresensi)
                      <small class="text-muted">presensi: {{ $hadirHitung[$a->id]['alpa'] }}</small>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary mt-3" @if (!$bolehUbah) disabled @endif>Simpan Kehadiran</button>
      </form>
    </div>
  </div>

@endsection
