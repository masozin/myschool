@extends('layouts/layoutMaster')

@section('title', 'Kirim Nilai ke Dapodik')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Kirim Nilai ke Dapodik — {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}</h5>
    </div>
    <div class="card-body">
      <div class="alert alert-info">
        Halaman ini adalah <strong>pantauan kesiapan & status</strong>. Pengiriman nilai dilakukan oleh
        <strong>agen sinkron-dapodik di komputer sekolah</strong> dengan perintah <code>kirim-nilai</code>
        (MySchool di hosting tidak dapat menjangkau WebService Dapodik di jaringan sekolah).
        Hanya nilai berstatus <strong>FINAL</strong> yang terkirim. Baris yang "Belum Siap" perlu dilengkapi
        jembatan Dapodik-nya lewat Sinkron Dapodik / Pemetaan Mapel Dapodik.
      </div>

      @if ($daftar === [])
        <p class="text-muted mb-0">Belum ada pengampu dengan nilai FINAL pada semester ini.</p>
      @endif
      @if ($daftar !== [])
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Rombel</th>
                <th>Mata Pelajaran</th>
                <th>Guru</th>
                <th class="text-center">Nilai FINAL</th>
                <th>Kesiapan</th>
                <th>Status Kirim</th>
                <th>Terakhir Kirim</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($daftar as $d)
                <tr>
                  <td>{{ $d['rombel'] }}</td>
                  <td>{{ $d['mapel'] }}</td>
                  <td>{{ $d['guru'] }}</td>
                  <td class="text-center">{{ $d['jumlah'] }}</td>
                  <td>
                    @if ($d['kurang'] === [])
                      <span class="badge bg-success">Siap</span>
                    @endif
                    @if ($d['kurang'] !== [])
                      <span class="badge bg-warning text-dark">Belum Siap</span>
                      <div class="small text-muted">{{ implode(', ', $d['kurang']) }}</div>
                    @endif
                  </td>
                  <td>
                    @if ($d['status'] === 'terkirim')
                      <span class="badge bg-success">Terkirim ({{ $d['jumlah_terkirim'] }})</span>
                    @endif
                    @if ($d['status'] === 'gagal')
                      <span class="badge bg-danger">Gagal</span>
                    @endif
                    @if ($d['status'] === 'belum')
                      <span class="badge bg-secondary">Belum Dikirim</span>
                    @endif
                    @if ($d['pesan'])
                      <div class="small text-muted">{{ $d['pesan'] }}</div>
                    @endif
                  </td>
                  <td>{{ $d['terakhir'] ? $d['terakhir']->format('d-m-Y H:i') : '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection
