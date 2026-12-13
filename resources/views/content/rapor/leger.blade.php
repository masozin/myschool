@extends('layouts/layoutMaster')

@section('title', 'Leger Rapor')

@section('content')

  <style>
    /* Kolom No & Nama Siswa dibekukan (perintah pemilik
       2026-12-13): tetap terlihat saat tabel leger digeser
       mendatar, pola sama dengan kisi sumatif. Latar solid
       mengikuti kartu agar tema terang/gelap tetap benar. */
    .leger-scroll .kolom-no { position: sticky; left: 0; z-index: 2; width: 3rem; min-width: 3rem; max-width: 3rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); }
    .leger-scroll .kolom-nama { position: sticky; left: 3rem; z-index: 2; background-color: var(--bs-card-bg, var(--bs-body-bg)); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .leger-scroll thead .kolom-no, .leger-scroll thead .kolom-nama { z-index: 3; }
    .leger-scroll tfoot .kolom-nama { left: 0; }
  </style>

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
        <div class="table-responsive leger-scroll">
          <table class="table table-sm table-bordered align-middle text-center">
            <thead>
              <tr>
                <th class="kolom-no">No</th>
                <th class="text-start kolom-nama" style="min-width:13rem">Nama Siswa</th>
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
                  <td class="kolom-no">{{ $loop->iteration }}</td>
                  <td class="text-start kolom-nama">{{ $a->siswa?->nama_siswa ?? '-' }}</td>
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
                      <span class="badge bg-success">{{ ($sudahFinalisasi ?? false) ? 'FINAL' : 'Dikirim' }}</span>
                    @else
                      <span class="badge bg-label-warning">Draf</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
            <tfoot>
              <tr class="fw-bold">
                <td colspan="2" class="text-start kolom-nama">Rata-rata Kelas</td>
                @foreach ($kolom as $m)
                  <td>{{ $rataMapel[$m->id] !== null ? number_format($rataMapel[$m->id], 2) : '' }}</td>
                @endforeach
                <td colspan="4"></td>
              </tr>
            </tfoot>
          </table>
        </div>
        <p class="text-muted mb-0 mt-3">Status Dikirim berarti seluruh nilai rapor siswa itu sudah dikirim gurunya dan terkunci; sesudah rombel difinalisasi wali kelas, statusnya menjadi FINAL. Draf berarti masih ada yang belum dikirim.</p>
      @endif
    </div>
  </div>

@endsection
