@extends('layouts/layoutMaster')

@section('title', 'Kirim Nilai ke Dapodik')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/rapor/kirim-dapodik') }}">
          <select name="sekolah_id" class="form-select form-select-sm select2" onchange="this.form.submit()">
            @foreach ($daftarSekolah as $ds)
              <option value="{{ $ds->id }}" {{ $ds->id === $sekolahId ? 'selected' : '' }}>
                {{ $ds->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $ds->id }}</option>
            @endforeach
          </select>
        </form>
      </div>
    </div>
    @if (!$sekolahId)
      <div class="alert alert-warning">Pilih sekolah dulu lewat pemilih di atas — daftar mengikuti sekolah yang
        dipilih.</div>
    @endif
  @endhasanyrole

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Kirim Nilai ke Dapodik — {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}</h5>
    </div>
    <div class="card-body">
      <div class="alert alert-info">
        Halaman ini adalah <strong>pantauan kesiapan & status</strong>. Pengiriman nilai dilakukan oleh
        <strong>agen sinkron-dapodik di komputer sekolah</strong> dengan perintah <code>kirim-nilai</code>
        (MySchool di hosting tidak dapat menjangkau WebService Dapodik di jaringan sekolah).
        Hanya nilai yang sudah <strong>dikirim guru</strong> (terkunci) yang bisa diteruskan ke Dapodik. Baris yang "Belum Siap" perlu dilengkapi
        jembatan Dapodik-nya lewat Sinkron Dapodik / Pemetaan Mapel Dapodik.
      </div>

      @if ($daftar === [])
        <p class="text-muted mb-0">Belum ada pengampu dengan nilai yang sudah dikirim pada semester ini.</p>
      @endif
      @if ($daftar !== [])
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Rombel</th>
                <th>Mata Pelajaran</th>
                <th>Guru</th>
                <th class="text-center">Nilai Dikirim</th>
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

@section('page-script')
  <script>
    // Select2 untuk pemilih panjang — standar UI Fase 1 (myschool-standar-ui.md §5.3)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $('.select2').length) {
        $('.select2').each(function () {
          $(this).select2({
            placeholder: '-- pilih --',
            dropdownParent: $(this).parent()
          });
        });
      }
    });
  </script>
@endsection
