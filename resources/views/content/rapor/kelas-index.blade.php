@extends('layouts/layoutMaster')

@section('title', 'Rapor Kelas')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Rapor Kelas — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Ruang kerja wali kelas: lengkapi kokurikuler, ekstrakurikuler, catatan &amp; kenaikan, lalu finalisasi nilai akhir rombel. Guru hanya melihat rombel bimbingannya.</p>
      @if ($rombels->isEmpty())
        <p class="text-muted mb-0">Tidak ada rombel untuk tampilan ini pada semester aktif.</p>
      @endif
      @if ($rombels->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr><th>Rombel</th><th>Wali Kelas</th><th>Siswa</th><th>Nilai Akhir (Draf/Final)</th><th style="width:19rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($rombels as $r)
                <tr>
                  <td>{{ $r->nama_rombel }}</td>
                  <td>{{ $r->ptk?->nama_ptk ?? '-' }}</td>
                  <td>{{ $ringkasan[$r->id]['siswa'] ?? 0 }}</td>
                  <td>{{ $ringkasan[$r->id]['draf'] ?? 0 }} / {{ $ringkasan[$r->id]['final'] ?? 0 }}</td>
                  <td>
                    <div class="d-flex flex-wrap gap-1">
                    @if ($ringkasan[$r->id]['bisa_isi'] ?? false)
                      <a href="{{ route('rapor.kelas.lengkapi', $r->id) }}" class="btn btn-primary btn-sm">Lengkapi</a>
                    @endif
                    @if (!($ringkasan[$r->id]['bisa_isi'] ?? false))
                      <a href="{{ route('rapor.kelas.lengkapi', $r->id) }}" class="btn btn-outline-primary btn-sm">Lihat</a>
                    @endif
                    <a href="{{ route('rapor.kelas.cetak', $r->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm">Cetak Massal</a>
                    @if ($ringkasan[$r->id]['bisa_isi'] ?? false)
                      <form method="POST" action="{{ route('rapor.kelas.finalisasi', $r->id) }}" class="d-inline" onsubmit="return confirm('Kunci semua nilai akhir draf rombel ini? Sesudah final, guru tidak bisa mengubahnya lagi.')">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm">Finalisasi</button>
                      </form>
                    @endif
                    @if (auth()->user()->hasAnyRole(['Admin', 'Operator Sekolah']))
                      <form method="POST" action="{{ route('rapor.kelas.buka-kunci', $r->id) }}" class="d-inline" onsubmit="return confirm('Buka kunci finalisasi rombel ini?')">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning btn-sm">Buka Kunci</button>
                      </form>
                    @endif
                    </div>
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
