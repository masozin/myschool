{{-- resources/views/content/siswa/impor-dapodik-pratinjau.blade.php --}}
@extends('layouts/contentNavbarLayout')

@section('title', 'Pratinjau Impor Dapodik')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <h4 class="fw-bold mb-1">Pratinjau Sinkronisasi Dapodik</h4>
  <p class="text-muted mb-4">
    Periksa hasil pencocokan di bawah ini. Belum ada data yang berubah —
    perubahan baru tertulis setelah kamu menekan <strong>Terapkan Sinkronisasi</strong> di bagian bawah.
    Pratinjau ini berlaku 60 menit.
  </p>

  <div class="d-flex gap-2 flex-wrap mb-4">
    <span class="badge bg-label-primary">Total di file: {{ $ringkasan['total'] }}</span>
    <span class="badge bg-label-success">Baru: {{ $ringkasan['baru'] }}</span>
    <span class="badge bg-label-warning">Berubah: {{ $ringkasan['berubah'] }}</span>
    <span class="badge bg-label-secondary">Sama: {{ $ringkasan['sama'] }}</span>
    <span class="badge bg-label-danger">Konflik (dilewati): {{ $ringkasan['konflik'] }}</span>
    <span class="badge bg-label-info">Tidak ditemukan di file: {{ $ringkasan['tidak_ditemukan'] }}</span>
  </div>

  <form method="POST" action="{{ route('siswa.impor-dapodik.terapkan') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    <div class="card mb-4">
      <div class="card-header">
        <h5 class="mb-0">Pemetaan Rombel</h5>
      </div>
      <div class="card-body">
        <p class="text-muted">
          Nama rombel di file Dapodik dicocokkan dengan rombel semester ini. Bila rombelnya belum ada,
          pilih <strong>Buat rombel baru</strong> dan periksa tingkatnya.
        </p>
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Rombel di file</th>
                <th>Jumlah siswa</th>
                <th style="min-width: 260px;">Masuk ke rombel</th>
                <th style="width: 130px;">Tingkat (bila baru)</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($daftarRombelFile as $i => $rf)
              <tr>
                <td>{{ $rf['nama'] }}</td>
                <td>{{ $rf['jumlah'] }}</td>
                <td>
                  <select class="form-select form-select-sm" name="rombel_tujuan[{{ $i }}]">
                    <option value="baru">Buat rombel baru: {{ $rf['nama'] }}</option>
                    @foreach ($rombels as $rb)
                    <option value="{{ $rb->id }}" @if ($rf['cocok_id'] === $rb->id) selected @endif>
                      {{ $rb->nama_rombel }} (Tingkat {{ $rb->tingkat }})
                    </option>
                    @endforeach
                  </select>
                </td>
                <td>
                  <input type="number" class="form-control form-control-sm" name="tingkat_baru[{{ $i }}]"
                    value="{{ $rf['tingkat_tebakan'] }}" min="1" max="12">
                </td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="row mt-3">
          <div class="col-md-6">
            <label class="form-label" for="kurikulum_id">Kurikulum untuk rombel baru</label>
            <select class="form-select" id="kurikulum_id" name="kurikulum_id">
              @foreach ($kurikulums as $k)
              <option value="{{ $k->id }}" @if ($kurikulumBawaan === $k->id) selected @endif>{{ $k->nama }}</option>
              @endforeach
            </select>
          </div>
        </div>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-header">
        <h5 class="mb-0">Rincian per Siswa</h5>
      </div>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th style="width: 110px;">Status</th>
              <th>Siswa</th>
              <th>Rincian</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($baris as $b)
            <tr>
              <td>
                @if ($b['status'] === 'baru')
                <span class="badge bg-label-success">Baru</span>
                @endif
                @if ($b['status'] === 'berubah')
                <span class="badge bg-label-warning">Berubah</span>
                @endif
                @if ($b['status'] === 'sama')
                <span class="badge bg-label-secondary">Sama</span>
                @endif
                @if ($b['status'] === 'konflik')
                <span class="badge bg-label-danger">Konflik</span>
                @endif
              </td>
              <td>
                <div>{{ $b['nama'] }}</div>
                <div class="text-muted small">NISN {{ $b['nisn'] ?? '-' }}</div>
              </td>
              <td>
                @if ($b['status'] === 'konflik')
                <span class="text-danger">{{ $b['alasan'] }}</span>
                @endif
                @foreach ($b['perubahan_tampil'] as $ubah)
                <div class="small">{{ $ubah }}</div>
                @endforeach
                @if ($b['status'] === 'baru')
                <div class="small">Siswa baru, akan dibuat beserta registrasi di sekolah ini.</div>
                @endif
                @if ($b['rombel_aksi'] === 'masuk')
                <div class="small">Masuk rombel <strong>{{ $b['rombel_nama'] }}</strong></div>
                @endif
                @if ($b['rombel_aksi'] === 'pindah')
                <div class="small">Pindah rombel: {{ $b['rombel_dari'] ?? '-' }} &rarr; <strong>{{ $b['rombel_nama'] }}</strong></div>
                @endif
                @if ($b['peringatan'])
                <div class="small text-warning">{{ $b['peringatan'] }}</div>
                @endif
              </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>

    @if (!empty($tidakDitemukan))
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="mb-0">Siswa aktif yang tidak ada di file ({{ count($tidakDitemukan) }})</h5>
      </div>
      <div class="card-body">
        <p class="text-muted">
          Siswa berikut terdaftar aktif di sekolah ini tetapi tidak muncul di file Dapodik.
          Mereka <strong>tidak diubah dan tidak dihapus</strong> — daftar ini hanya untuk kamu periksa
          (mungkin sudah mutasi/lulus di Dapodik, atau file-nya belum lengkap).
        </p>
        <div class="d-flex gap-2 flex-wrap">
          @foreach ($tidakDitemukan as $td)
          <span class="badge bg-label-info">{{ $td['nama'] }} @if ($td['nis']) · NIS {{ $td['nis'] }} @endif</span>
          @endforeach
        </div>
      </div>
    </div>
    @endif

    <div class="d-flex gap-2">
      <button type="submit" class="btn btn-primary">
        <i class="ri ri-check-line me-1"></i> Terapkan Sinkronisasi
      </button>
      <a href="{{ route('siswa.impor-dapodik.index') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
  </form>
</div>
@endsection
