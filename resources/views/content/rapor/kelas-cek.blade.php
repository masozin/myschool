@extends('layouts/layoutMaster')

@section('title', 'Cek Kelengkapan Rapor')

@section('content')

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Cek Kelengkapan Rapor {{ $rombel->nama_rombel }} — {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}</h5>
      <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm">Daftar Rapor Kelas</a>
    </div>
    <div class="card-body">
      <p class="mb-3">
        <span class="badge bg-label-success">{{ $jmlSiap }} siswa lengkap</span>
        <span class="badge bg-label-danger">{{ count($cek) - $jmlSiap }} siswa belum lengkap</span>
        <span class="text-muted small ms-2">Pemeriksaan isian rapor per siswa sebelum finalisasi. Halaman ini hanya memeriksa — tidak mengubah data apa pun.</span>
      </p>
      @if (($belumDikirim ?? []) === [])
        <div class="alert alert-success py-2">
          <i class="ri ri-send-plane-line me-1"></i>Semua mapel sudah dikirim guru — syarat terkirim untuk finalisasi terpenuhi.
        </div>
      @endif
      @if (($belumDikirim ?? []) !== [])
        <div class="alert alert-warning py-2">
          <i class="ri ri-send-plane-line me-1"></i><strong>Belum bisa difinalisasi:</strong> mapel berikut belum dikirim guru —
          @foreach ($belumDikirim as $m)
            <strong>{{ $m['nama'] }}</strong>@if ($m['guru'] !== []) ({{ implode(', ', $m['guru']) }})@endif{{ $loop->last ? '.' : '; ' }}
          @endforeach
          Ingatkan guru pengampunya untuk menekan Kirim pada mapel itu.
        </div>
      @endif
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Nama Siswa</th>
              <th>Nilai Rapor</th>
              <th>Kehadiran</th>
              <th>Catatan Wali</th>
              <th>Kokurikuler</th>
              <th>Ekskul</th>
              @if ($semesterGenap)
                <th>Kenaikan/Kelulusan</th>
              @endif
              <th>Kesimpulan</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($cek as $c)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td><span class="fw-semibold">{{ $c['anggota']->siswa?->nama_siswa ?? '-' }}</span></td>
                <td>
                  @if ($c['nilai_ok'])
                    <span class="badge bg-success">Lengkap</span>
                    @if ($c['semua_final'])
                      <span class="small text-muted">semua final</span>
                    @else
                      <span class="small text-muted">masih draf</span>
                    @endif
                  @else
                    <span class="badge bg-danger">Belum</span>
                    @if ($c['kurang_mapel'] !== [])
                      <div class="small text-danger">Kurang: {{ implode(', ', $c['kurang_mapel']) }}</div>
                    @endif
                    @if (($c['deskripsi_kurang'] ?? []) !== [])
                      <div class="small text-danger">Deskripsi kosong: {{ implode(', ', $c['deskripsi_kurang']) }}</div>
                    @endif
                  @endif
                </td>
                <td>
                  @if ($c['hadir_ok'])
                    <span class="badge bg-success">Terisi</span>
                  @else
                    <span class="badge bg-danger">Belum</span>
                  @endif
                </td>
                <td>
                  @if ($c['catatan_ok'])
                    <span class="badge bg-success">Terisi</span>
                  @else
                    <span class="badge bg-danger">Belum</span>
                  @endif
                </td>
                <td>
                  @if ($c['koku_ok'])
                    <span class="badge bg-success">Terisi</span>
                  @else
                    <span class="badge bg-danger">Belum</span>
                  @endif
                </td>
                <td>
                  @if ($c['ekskul'] === 'ok')
                    <span class="badge bg-success">Terisi</span>
                  @elseif ($c['ekskul'] === 'belum')
                    <span class="badge bg-danger">Belum dinilai</span>
                    @if (($c['ekskul_kurang'] ?? []) !== [])
                      <div class="small text-danger">Belum: {{ implode(', ', $c['ekskul_kurang']) }}</div>
                    @endif
                  @else
                    <span class="text-muted">Tidak ikut</span>
                  @endif
                </td>
                @if ($semesterGenap)
                  <td>
                    @if ($c['naik_ok'])
                      <span class="badge bg-success">{{ $c['keputusan_label'] ?? 'Terisi' }}</span>
                    @else
                      <span class="badge bg-danger">Belum diputuskan</span>
                    @endif
                  </td>
                @endif
                <td>
                  @if ($c['siap'])
                    <span class="badge bg-success">Siap</span>
                  @else
                    <span class="badge bg-warning">Belum lengkap</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="text-muted mb-0 mt-3">Kehadiran dianggap terisi bila ada rekap presensi semester ini atau angka ketidakhadiran diisi manual di halaman Kehadiran. Nilai Rapor "Lengkap" berarti nilai rapor sudah terbentuk untuk semua mapel yang wajib bagi siswa itu (varian agama lain tidak dihitung) DAN deskripsi capaiannya terisi — nilai dari sumatif akhir saja belum punya deskripsi, jadi belum dianggap lengkap. Kenaikan/Kelulusan terisi bila keputusannya sudah dipilih wali kelas — teks keterangan boleh kosong. Kokurikuler terisi bila narasi/deskripsi kokurikuler siswa sudah ditulis koordinator. Selain isian lengkap, finalisasi hanya bisa berjalan bila semua mapel sudah dikirim guru pengampunya.</p>
    </div>
  </div>

@endsection
