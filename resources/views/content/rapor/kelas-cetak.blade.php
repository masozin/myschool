@extends('layouts/layoutMaster')

@section('title', 'Cetak Rapor')

@section('content')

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
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h5 class="card-title mb-0">Cetak Rapor — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
      <div class="d-flex flex-wrap gap-1">
        @if ($p5Anggota !== [])
          <a href="{{ route('rapor.kelas.cetak.p5', $rombel->id) }}" target="_blank" class="btn btn-success btn-sm">
            <i class="ri ri-printer-line me-1"></i>Cetak Semua P5
          </a>
        @endif
        <a href="{{ route('rapor.kelas.cetak.penerimaan_pengembalian', $rombel->id) }}" target="_blank" class="btn btn-outline-primary btn-sm">
          <i class="ri ri-pen-nib-line me-1"></i>Penerimaan &amp; Pengembalian
        </a>
        <a href="{{ route('rapor.kelas.cetak.identitas', $rombel->id) }}" target="_blank" class="btn btn-outline-primary btn-sm">
          <i class="ri ri-id-card-line me-1"></i>Cetak Semua Identitas
        </a>
        <a href="{{ route('rapor.kelas.piagam', $rombel->id) }}" class="btn btn-outline-warning btn-sm">
          <i class="ri ri-award-line me-1"></i>Piagam 3 Teratas
        </a>
        <a href="{{ route('rapor.kelas.cetak', $rombel->id) }}" target="_blank" class="btn btn-primary btn-sm">
          <i class="ri ri-printer-line me-1"></i>Cetak Semua Rapor
        </a>
      </div>
    </div>
    <div class="card-body">
      @if (!$sudahFinalisasi)
        <div class="alert alert-warning">Rombel ini <strong>belum difinalisasi</strong> — rapor yang dicetak sekarang akan bercap <strong>DRAF — BELUM FINAL</strong> di halaman nilai dan lembar P5. Cap hilang otomatis sesudah wali kelas menekan Finalisasi di Rapor Kelas.</div>
      @endif
      <p class="text-muted">Cetak per siswa: <strong>Rapor</strong> (halaman Identitas Peserta Didik + isi nilai 2 halaman), <strong>Sampul</strong> (halaman sampul rapor), <strong>Identitas</strong> (lembar identitas saja), dan <strong>P5</strong> (lembar Projek Penguatan Profil Pelajar Pancasila dari migrasi eRapor — hanya bagi siswa yang memiliki datanya). Tombol di kanan atas mencetak semua siswa sekaligus dalam satu berkas, <strong>Cetak Semua Identitas</strong> mencetak lembar identitas seluruh siswa aktif rombel ini (satu halaman per siswa), dan <strong>Penerimaan &amp; Pengembalian</strong> mencetak lembar tanda tangan orang tua saat menerima dan mengembalikan rapor. <strong>Piagam 3 Teratas</strong> membuka pratinjau piagam penghargaan tiga capaian teratas rombel ini.</p>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Siswa</th>
              <th>NISN</th>
              <th style="width:21rem">Aksi Cetak</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>
                  {{ $a->siswa?->nama_siswa ?? '-' }}
                  @php($st = $naStatus[$a->id] ?? [])
                  @if (($st['final'] ?? 0) > 0 && ($st['draf'] ?? 0) === 0)
                    <span class="badge bg-success">{{ $sudahFinalisasi ? 'Sudah Final' : 'Semua Nilai Dikirim' }}</span>
                  @elseif (($st['final'] ?? 0) > 0)
                    <span class="badge bg-warning">{{ $sudahFinalisasi ? 'Sebagian Final' : 'Sebagian Dikirim' }}</span>
                  @elseif (($st['draf'] ?? 0) > 0)
                    <span class="badge bg-warning">Masih Draf</span>
                  @else
                    <span class="badge bg-label-secondary">Belum Ada Nilai</span>
                  @endif
                </td>
                <td>{{ $a->siswa?->nisn ?? '-' }}</td>
                <td>
                  <div class="d-flex flex-wrap gap-1">
                    <a href="{{ route('rapor.cetak.siswa', $a->id) }}" target="_blank" class="btn btn-primary btn-sm"><i class="ri ri-file-text-line me-1"></i>Rapor</a>
                    <a href="{{ route('rapor.cetak.sampul', $a->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="ri ri-booklet-line me-1"></i>Sampul</a>
                    <a href="{{ route('rapor.cetak.identitas', $a->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="ri ri-id-card-line me-1"></i>Identitas</a>
                    @if (in_array($a->id, $p5Anggota, true))
                      <a href="{{ route('rapor.cetak.p5', $a->id) }}" target="_blank" class="btn btn-success btn-sm"><i class="ri ri-leaf-line me-1"></i>P5</a>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

@endsection
