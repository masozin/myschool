@extends('layouts/layoutMaster')

@section('title', 'Impor Nilai Kokurikuler')

@section('content')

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
    <a href="{{ route('rapor.koku.nilai.grid', $kegiatan->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Input Nilai</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Impor Nilai Kokurikuler — {{ $kegiatan->nama }} (Kelompok {{ $kelompok->nama }})</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li><strong>Unduh template</strong> — berkas Excel berisi daftar anggota kelompok, satu kolom per subdimensi target kegiatan ini (sudah terisi predikat yang tersimpan saat ini).</li>
        <li>Isi predikatnya di Excel. <strong>Jangan mengubah dua baris pertama</strong> (judul + baris kode kolom) dan jangan mengubah NISN/nama siswa.</li>
        <li><strong>Unggah</strong> berkasnya di sini, periksa pratinjau per sel, lalu tekan <strong>Terapkan Impor</strong>.</li>
      </ol>
      <p class="text-muted">
        Isian yang diterima per sel: <strong>Berkembang</strong>, <strong>Cakap</strong>, atau <strong>Mahir</strong> —
        boleh juga angka <strong>1 / 2 / 3</strong> atau huruf <strong>B / C / M</strong>.
        Sel yang dikosongkan <strong>tidak mengubah</strong> nilai tersimpan. Siswa dicocokkan lewat NISN (cadangan: nama persis).
      </p>
      @if ($targets->isEmpty())
        <div class="alert alert-warning mb-0">Kegiatan ini belum punya target dimensi, jadi templatenya belum berisi kolom nilai. <a href="{{ route('rapor.koku.nilai.target', $kegiatan->id) }}" class="alert-link">Tetapkan target dulu</a>.</div>
      @endif
      @if ($targets->isNotEmpty())
        <div class="d-flex flex-wrap gap-2">
          <a href="{{ route('rapor.koku.nilai.impor.template', $kegiatan->id) }}" class="btn btn-outline-primary">
            <i class="ri ri-download-2-line me-1"></i>Unduh Template
          </a>
        </div>
        <form method="POST" action="{{ route('rapor.koku.nilai.impor.pratinjau', $kegiatan->id) }}" enctype="multipart/form-data" class="mt-3">
          @csrf
          <div class="form-floating form-floating-outline mb-3" style="max-width:26rem">
            <input type="file" name="file_excel" id="file-excel" class="form-control" accept=".xlsx,.xls" required placeholder="Berkas Excel nilai kokurikuler">
            <label for="file-excel">Berkas Excel nilai kokurikuler (.xlsx)</label>
          </div>
          <button type="submit" class="btn btn-primary"><i class="ri ri-upload-2-line me-1"></i>Unggah &amp; Pratinjau</button>
        </form>
      @endif
    </div>
  </div>

  @if (!empty($pratinjau))
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Pratinjau Impor</h5>
        <form method="POST" action="{{ route('rapor.koku.nilai.impor.terapkan', $kegiatan->id) }}" onsubmit="return confirm('Terapkan nilai kokurikuler sesuai pratinjau ini?')">
          @csrf
          <button type="submit" class="btn btn-success btn-sm"><i class="ri ri-check-line me-1"></i>Terapkan Impor</button>
        </form>
      </div>
      <div class="card-body">
        <p class="mb-2">
          <span class="badge bg-label-info">Baru</span>
          <span class="badge bg-label-warning">Berubah (lama → baru)</span>
          <span class="badge bg-label-secondary">Sama / Kosong</span>
          <span class="badge bg-label-danger">Ralat (dilewati)</span>
        </p>
        @if (!empty($pratinjau['tak_ditemukan']))
          <div class="alert alert-warning">Baris berikut tidak ditemukan di kelompok ini dan dilewati: {{ implode(', ', $pratinjau['tak_ditemukan']) }}</div>
        @endif
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                @foreach ($pratinjau['kolom'] as $kunciKolom)
                  <th>{{ $targets->firstWhere('subdimensi_id', (int) substr($kunciKolom, 1))?->subdimensi?->nama ?? $kunciKolom }}</th>
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($pratinjau['tampilan'] as $baris)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $baris['nama'] }}</td>
                  @foreach ($pratinjau['kolom'] as $kunciKolom)
                    <td>
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'baru')
                        <span class="badge bg-label-info">{{ $baris['sel'][$kunciKolom]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'berubah')
                        <span class="badge bg-label-warning">{{ $baris['sel'][$kunciKolom]['lama'] }} → {{ $baris['sel'][$kunciKolom]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'sama')
                        <span class="badge bg-label-secondary">{{ $baris['sel'][$kunciKolom]['nilai'] }}</span>
                      @endif
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'kosong')
                        <span class="text-muted">—</span>
                      @endif
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'ralat')
                        <span class="badge bg-label-danger">{{ $baris['sel'][$kunciKolom]['nilai'] }}</span>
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
