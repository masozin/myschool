@extends('layouts/layoutMaster')

@section('title', 'Impor Kehadiran')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
  @include('content.rapor.partials.penanda-proses')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.kelas.kehadiran', $rombel->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Kehadiran</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Impor Kehadiran — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li><strong>Unduh template</strong> — berkas Excel berisi daftar siswa dan kolom Sakit, Izin, Tanpa Keterangan (sudah terisi timpaan yang tersimpan saat ini; kolom abu-abu di kanan adalah hitungan presensi sebagai acuan dan tidak ikut terimpor).</li>
        <li>Isi angkanya di Excel. <strong>Jangan mengubah dua baris pertama</strong> (judul + baris kode kolom) dan jangan mengubah NISN/nama siswa.</li>
        <li><strong>Unggah</strong> berkasnya di sini, periksa pratinjau per sel, lalu tekan <strong>Terapkan Impor</strong>.</li>
      </ol>
      @if (!$adaPresensi)
        <div class="alert alert-warning">Belum ada data Presensi untuk rombel ini pada semester ini, jadi kolom acuan “(presensi)” di template akan berisi 0 semua. Isi kolom Sakit/Izin/Tanpa Keterangan dengan angka sebenarnya — angka itulah yang tercetak di rapor.</div>
      @endif
      <p class="text-muted">
        Aturan: angka yang diterapkan menjadi <strong>timpaan</strong> di rapor, sama seperti mengisi kotak di halaman Kehadiran.
        Sel yang dikosongkan <strong>tidak mengubah</strong> data — kosong tetap berarti rapor memakai hitungan presensi.
        Angka harus bilangan bulat 0 atau lebih. Siswa dicocokkan lewat NISN (cadangan: nama persis).
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('rapor.kelas.kehadiran.impor.template', $rombel->id) }}" class="btn btn-outline-primary">
          <i class="ri ri-download-2-line me-1"></i>Unduh Template
        </a>
      </div>
      @if ($bolehUbah)
        <form method="POST" action="{{ route('rapor.kelas.kehadiran.impor.pratinjau', $rombel->id) }}" enctype="multipart/form-data" class="mt-3 form-proses">
          @csrf
          <div class="form-floating form-floating-outline mb-3" style="max-width:26rem">
            <input type="file" name="file_excel" id="file-excel" class="form-control" accept=".xlsx,.xls" required placeholder="Berkas Excel kehadiran">
            <label for="file-excel">Berkas Excel kehadiran (.xlsx)</label>
          </div>
          <div class="form-text mb-3">Format berkas: .xlsx atau .xls — pakai berkas dari tombol Unduh Template di atas.</div>
          <button type="submit" class="btn btn-primary"><i class="ri ri-upload-2-line me-1"></i>Unggah &amp; Pratinjau</button>
        </form>
      @else
        <div class="alert alert-info mt-3 mb-0">Hanya wali kelas rombel ini yang dapat mengunggah dan menerapkan impor kehadiran.</div>
      @endif
    </div>
  </div>

  @if (!empty($pratinjau))
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Pratinjau Impor</h5>
        @if ($bolehUbah)
          <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.kelas.kehadiran.impor.terapkan', $rombel->id) }}" data-judul="Terapkan Kehadiran" data-pesan="Terapkan kehadiran sesuai pratinjau ini?" data-tombol="Ya, Terapkan">
            @csrf
            <button type="submit" class="btn btn-success btn-sm"><i class="ri ri-check-line me-1"></i>Terapkan Impor</button>
          </form>
        @endif
      </div>
      <div class="card-body">
        <p class="mb-2">
          <span class="badge bg-label-info">Baru</span>
          <span class="badge bg-label-warning">Berubah (lama → baru)</span>
          <span class="badge bg-label-secondary">Sama / Kosong</span>
          <span class="badge bg-label-danger">Ralat (dilewati)</span>
        </p>
        @if ($adaPresensi)
          <p class="text-muted">“Lama” adalah timpaan yang tersimpan saat ini; angka kecil di bawah sel adalah hitungan presensi siswa itu.</p>
        @endif
        @if (!$adaPresensi)
          <p class="text-muted">“Lama” adalah timpaan yang tersimpan saat ini. Rombel ini belum punya data presensi semester ini, jadi angka yang diterapkan adalah angka yang tercetak di rapor.</p>
        @endif
        @if (!empty($pratinjau['tak_ditemukan']))
          <div class="alert alert-warning">Baris berikut tidak ditemukan di rombel ini dan dilewati: {{ implode(', ', $pratinjau['tak_ditemukan']) }}</div>
        @endif
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                <th>Sakit</th>
                <th>Izin</th>
                <th>Tanpa Keterangan</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($pratinjau['tampilan'] as $baris)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $baris['nama'] }}</td>
                  @foreach (['sakit', 'izin', 'alpa'] as $jenis)
                    <td>
                      @if (($baris['sel'][$jenis]['status'] ?? 'kosong') === 'baru')
                        <span class="badge bg-label-info">{{ $baris['sel'][$jenis]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$jenis]['status'] ?? 'kosong') === 'berubah')
                        <span class="badge bg-label-warning">{{ $baris['sel'][$jenis]['lama'] }} → {{ $baris['sel'][$jenis]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$jenis]['status'] ?? 'kosong') === 'sama')
                        <span class="badge bg-label-secondary">{{ $baris['sel'][$jenis]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$jenis]['status'] ?? 'kosong') === 'kosong')
                        <span class="text-muted">—</span>
                      @endif
                      @if (($baris['sel'][$jenis]['status'] ?? 'kosong') === 'ralat')
                        <span class="badge bg-label-danger">{{ $baris['sel'][$jenis]['nilai'] }}</span>
                      @endif
                      @if ($adaPresensi)
                        <small class="text-muted d-block">presensi: {{ $hadirHitung[$baris['anggota_id']][$jenis] ?? 0 }}</small>
                      @endif
                    </td>
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif

@endsection
