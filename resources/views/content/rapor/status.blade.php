@extends('layouts/layoutMaster')

@section('title', 'Status Nilai Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/datatables-bs5/datatables.bootstrap5.scss', 'resources/assets/vendor/libs/datatables-responsive-bs5/responsive.bootstrap5.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/datatables-bs5/datatables-bootstrap5.js'])
@endsection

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
          <table id="tabel-status" class="table table-sm align-middle">
            <thead>
              <tr><th>Mapel</th><th>Guru Pengampu</th><th style="width:16rem">Kelengkapan Isian</th><th style="width:9rem">Nilai Rapor Draf</th><th style="width:9rem">{{ ($sudahFinalisasi ?? false) ? 'Nilai Rapor Final' : 'Nilai Rapor Dikirim' }}</th><th style="width:12rem">Status</th></tr>
            </thead>
            <tbody>
              @foreach ($baris as $b)
                <tr>
                  <td>{{ $b['pengampu']->namaMapelTampil() }}</td>
                  <td>{{ $b['pengampu']->ptk?->nama_ptk ?? '-' }}</td>
                  <td>
                    @if (($b['persen_sel'] ?? null) !== null)
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height:6px">
                          <div class="progress-bar" role="progressbar" style="width:{{ $b['persen_sel'] }}%"></div>
                        </div>
                        <span class="small text-muted text-nowrap">{{ $b['sel_terisi'] }}/{{ $b['sel_total'] }} sel ({{ $b['persen_sel'] }}%)</span>
                      </div>
                    @else
                      <span class="text-muted">—</span>
                    @endif
                  </td>
                  <td>{{ $b['draf'] }}</td>
                  <td>{{ $b['final'] }}</td>
                  <td>
                    @if ($b['status'] === 'Final')
                      <span class="badge bg-success">{{ ($sudahFinalisasi ?? false) ? 'Final' : 'Dikirim' }}</span>
                    @endif
                    @if ($b['status'] === 'Lengkap, belum final')
                      <span class="badge bg-info">Lengkap, belum final</span>
                    @endif
                    @if (in_array($b['status'], ['Masih ada penilaian kosong', 'Nilai rapor terbentuk, SA belum lengkap', 'Masih ada penilaian kosong, SA belum lengkap'], true))
                      <span class="badge bg-label-warning text-wrap text-start">{{ $b['status'] }}</span>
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
        <p class="text-muted mb-0 mt-3">"Kelengkapan Isian" menghitung sel nilai yang sudah terisi dari seluruh sel penilaian sumatif + sumatif akhir, hanya untuk siswa yang berhak atas mapel itu (siswa beda agama tidak dihitung pada varian agama lain). "Nilai Rapor" terbentuk sesudah guru mengisi nilai di halamannya. Status "Lengkap, belum final" berarti seluruh sel penilaian dan sumatif akhir sudah terisi sehingga nilai siap dikirim guru.</p>
      @endif
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    // DataTables client-side — standar UI Fase 1 (myschool-standar-ui.md §5.7)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $.fn.DataTable) {
        $('#tabel-status').DataTable({
          order: [],
          pageLength: 25,
          lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'Semua']],
          language: {
            search: 'Cari:',
            lengthMenu: 'Tampilkan _MENU_ baris',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ mapel',
            infoEmpty: 'Tidak ada data',
            zeroRecords: 'Tidak ada data yang cocok',
            paginate: { previous: 'Sebelumnya', next: 'Berikutnya' }
          }
        });
      }
    });
  </script>
@endsection
