@extends('layouts/layoutMaster')

@section('title', 'Rekap Absensi Guru')

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-user-location-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Rekap Absensi Guru</h4>
        <small class="text-body-secondary">
          {{ $sekolah?->detailTerbaru?->nama_sekolah ?? 'Sekolah konteks belum dipilih' }}
          — {{ $labelPeriode }}
        </small>
      </div>
      <a class="btn btn-outline-success"
         href="{{ route('absen-rekap.excel', request()->only(['mode', 'tanggal', 'bulan'])) }}">
        <i class="icon-base ri ri-file-excel-2-line me-1"></i>Unduh Excel
      </a>
    </div>
  </div>

  @if (!$sekolah)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks belum dipilih, sehingga rekap absensi belum dapat ditampilkan.
      Pilih sekolah terlebih dahulu lewat pemilih sekolah.
    </div>
  @else
    <div class="card mb-4">
      <div class="card-body">
        <form method="GET" action="{{ route('absen-rekap.index') }}" class="row g-3 align-items-end">
          <div class="col-md-3">
            <label class="form-label" for="saring-mode">Saringan</label>
            <select class="form-select" name="mode" id="saring-mode">
              <option value="tanggal" @selected($mode === 'tanggal')>Per Tanggal</option>
              <option value="bulan" @selected($mode === 'bulan')>Per Bulan</option>
            </select>
          </div>
          <div class="col-md-3" id="kolom-tanggal">
            <label class="form-label" for="saring-tanggal">Tanggal</label>
            <input type="date" class="form-control" name="tanggal" id="saring-tanggal"
                   value="{{ $tanggal->format('Y-m-d') }}">
          </div>
          <div class="col-md-3" id="kolom-bulan">
            <label class="form-label" for="saring-bulan">Bulan</label>
            <input type="month" class="form-control" name="bulan" id="saring-bulan"
                   value="{{ $bulan->format('Y-m') }}">
          </div>
          <div class="col-md-3">
            <button type="submit" class="btn btn-primary">
              <i class="icon-base ri ri-filter-3-line me-1"></i>Tampilkan
            </button>
          </div>
        </form>
      </div>
    </div>

    @if ($liburTanggal)
      <div class="alert alert-info" role="alert">
        <i class="icon-base ri ri-calendar-event-line me-1"></i>
        Tanggal ini hari libur ({{ $liburTanggal }}) — guru tidak dituntut absen.
        Catatan yang terlanjur tercatat tetap tampil apa adanya.
      </div>
    @endif

    <div class="card">
      <div class="table-responsive text-nowrap">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              @if ($mode === 'bulan')
                <th>Tanggal</th>
              @endif
              <th>Nama PTK</th>
              <th>Jam Masuk</th>
              <th>Jarak Masuk</th>
              <th>Jam Pulang</th>
              <th>Jarak Pulang</th>
              <th>Status</th>
              <th>Lokasi Palsu</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($baris as $r)
              @php($absen = $r['absen'])
              <tr>
                @if ($mode === 'bulan')
                  <td>{{ $absen->tanggal->format('d-m-Y') }}</td>
                @endif
                <td>{{ $r['ptk']?->nama_ptk ?? '-' }}</td>
                <td>{{ $absen?->jam_masuk ? substr($absen->jam_masuk, 0, 5) : '—' }}</td>
                <td>{{ $absen?->jarak_masuk_meter !== null ? number_format($absen->jarak_masuk_meter, 0, ',', '.') . ' m' : '—' }}</td>
                <td>{{ $absen?->jam_pulang ? substr($absen->jam_pulang, 0, 5) : '—' }}</td>
                <td>{{ $absen?->jarak_pulang_meter !== null ? number_format($absen->jarak_pulang_meter, 0, ',', '.') . ' m' : '—' }}</td>
                <td>
                  @if ($absen?->status === 'terlambat')
                    <span class="badge bg-label-danger">Terlambat</span>
                  @elseif ($absen?->status === 'tepat')
                    <span class="badge bg-label-success">Tepat</span>
                  @elseif ($absen?->jam_masuk)
                    <span class="badge bg-label-secondary">Hadir</span>
                  @elseif ($r['libur'])
                    <span class="badge bg-label-info" title="{{ $r['libur'] }}">Libur</span>
                  @else
                    <span class="badge bg-label-secondary">Belum Absen</span>
                  @endif
                  @if ($r['libur'] && $absen?->jam_masuk)
                    <span class="badge bg-label-info" title="{{ $r['libur'] }}">Hari Libur</span>
                  @endif
                </td>
                <td>
                  @if ($absen?->adaLokasiPalsu())
                    <span class="badge bg-danger">
                      <i class="icon-base ri ri-alarm-warning-line me-1"></i>Pernah Dicoba
                    </span>
                  @else
                    —
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="{{ $mode === 'bulan' ? 8 : 7 }}" class="text-center text-body-secondary py-4">
                  @if ($mode === 'bulan')
                    Belum ada absensi guru tercatat pada bulan ini.
                  @else
                    Belum ada PTK aktif di sekolah ini.
                  @endif
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="card-body pt-3">
        <small class="text-body-secondary">
          Jarak adalah jarak posisi guru dari titik sekolah saat absen.
          Tanda <strong>Pernah Dicoba</strong> berarti ada percobaan absen dengan lokasi palsu
          (fake GPS) pada hari itu — percobaannya ditolak dan tidak tercatat sebagai jam absen.
          @if ($mode === 'tanggal')
            PTK yang belum absen tetap tampil pada daftar ini,
            kecuali hari libur yang ditandai <strong>Libur</strong>.
          @else
            Hari libur tidak menuntut kehadiran; catatan yang terlanjur
            tercatat pada hari libur tetap tampil berpenanda <strong>Hari Libur</strong>.
          @endif
        </small>
      </div>
    </div>
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const mode = document.getElementById('saring-mode');
      if (!mode) return;

      function sesuaikan() {
        document.getElementById('kolom-tanggal').style.display = mode.value === 'tanggal' ? '' : 'none';
        document.getElementById('kolom-bulan').style.display = mode.value === 'bulan' ? '' : 'none';
      }

      mode.addEventListener('change', sesuaikan);
      sesuaikan();
    });
  </script>
@endsection
