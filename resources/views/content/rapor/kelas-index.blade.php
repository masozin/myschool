@extends('layouts/layoutMaster')

@section('title', 'Rapor Kelas')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="d-flex justify-content-between align-items-center mb-2">
    <h4 class="mb-0">Rapor Kelas — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h4>
  </div>
  <p class="text-muted">Ruang kerja wali kelas: pantau status nilai, isi kehadiran, catatan, dan keputusan per rombel, lalu finalisasi. Guru hanya melihat rombel bimbingannya.</p>

  @if ($rombels->isEmpty())
    <div class="alert alert-info">Tidak ada rombel untuk tampilan ini pada semester aktif.</div>
  @endif

  <div class="row">
    @foreach ($rombels as $r)
      <div class="col-md-6 col-xl-4 mb-4">
        <div class="card h-100 shadow-sm">
          <div class="card-body pb-2">
            <div class="d-flex align-items-center gap-3 mb-3">
              <span class="flex-shrink-0" style="width:46px;height:46px;border-radius:50%;background:#00cfe8;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:1.05rem">{{ $r->tingkat }}</span>
              <div class="flex-grow-1">
                <div class="fw-semibold" style="font-size:1.05rem">{{ $r->nama_rombel }}</div>
                <small class="text-muted">Wali: {{ $r->ptk?->nama_ptk ?? '-' }}</small>
              </div>
              @if ($ringkasan[$r->id]['kelas_akhir'] ?? false)
                <span class="badge bg-label-warning">Kelas Akhir</span>
              @endif
            </div>
            <div class="d-flex flex-wrap gap-1">
              <span class="badge bg-label-primary">{{ $ringkasan[$r->id]['siswa'] ?? 0 }} Siswa</span>
              <span class="badge bg-label-info">Nilai Akhir Draf {{ $ringkasan[$r->id]['draf'] ?? 0 }}</span>
              <span class="badge bg-label-success">Nilai Akhir Final {{ $ringkasan[$r->id]['final'] ?? 0 }}</span>
            </div>
          </div>
          <div class="card-footer">
            <div class="d-flex flex-wrap gap-1">
              <a href="{{ route('rapor.kelas.status', $r->id) }}" class="btn btn-outline-info btn-sm"><i class="ri ri-pulse-line me-1"></i>Status</a>
              <a href="{{ route('rapor.kelas.kehadiran', $r->id) }}" class="btn btn-outline-primary btn-sm"><i class="ri ri-calendar-check-line me-1"></i>Kehadiran</a>
              <a href="{{ route('rapor.kelas.catatan', $r->id) }}" class="btn btn-outline-primary btn-sm"><i class="ri ri-sticky-note-line me-1"></i>Catatan Wali Kelas</a>
              @if ($semesterGenap && !($ringkasan[$r->id]['kelas_akhir'] ?? false))
                <a href="{{ route('rapor.kelas.kenaikan', $r->id) }}" class="btn btn-outline-success btn-sm"><i class="ri ri-arrow-up-circle-line me-1"></i>Kenaikan Kelas</a>
              @endif
              @if ($semesterGenap && ($ringkasan[$r->id]['kelas_akhir'] ?? false))
                <a href="{{ route('rapor.kelas.kelulusan', $r->id) }}" class="btn btn-outline-success btn-sm"><i class="ri ri-graduation-cap-line me-1"></i>Kelulusan</a>
              @endif
              <a href="{{ route('rapor.kelas.cetak', $r->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="ri ri-printer-line me-1"></i>Cetak Massal</a>
              @if ($ringkasan[$r->id]['bisa_isi'] ?? false)
                <form method="POST" action="{{ route('rapor.kelas.finalisasi', $r->id) }}" class="d-inline" onsubmit="return confirm('Kunci semua nilai akhir draf rombel ini? Sesudah final, guru tidak bisa mengubahnya lagi.')">
                  @csrf
                  <button type="submit" class="btn btn-success btn-sm"><i class="ri ri-lock-line me-1"></i>Finalisasi</button>
                </form>
              @endif
              @if (auth()->user()->hasAnyRole(['Admin', 'Operator Sekolah']))
                <form method="POST" action="{{ route('rapor.kelas.buka-kunci', $r->id) }}" class="d-inline" onsubmit="return confirm('Buka kunci finalisasi rombel ini?')">
                  @csrf
                  <button type="submit" class="btn btn-outline-warning btn-sm"><i class="ri ri-lock-unlock-line me-1"></i>Buka Kunci</button>
                </form>
              @endif
            </div>
          </div>
        </div>
      </div>
    @endforeach
  </div>

@endsection
