@extends('layouts/layoutMaster')

@section('title', 'Impor Nilai Kokurikuler')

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
    <a href="{{ route('rapor.koku.nilai.grid', $kegiatan->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Input Nilai</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Impor Nilai Kokurikuler — {{ $kegiatan->nama }} (Kelompok {{ $kelompok->nama }})</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li><strong>Unduh template</strong> — berkas Excel berisi daftar anggota kelompok, satu kolom per subdimensi target kegiatan ini (sudah terisi predikat yang tersimpan saat ini), plus kolom terakhir <strong>Deskripsi Kokurikuler</strong> per siswa (terisi narasi yang tersimpan saat ini).</li>
        <li>Isi predikat dan/atau deskripsinya di Excel. <strong>Jangan mengubah dua baris pertama</strong> (judul + baris kode kolom) dan jangan mengubah NISN/nama siswa.</li>
        <li><strong>Unggah</strong> berkasnya di sini, periksa pratinjau per sel, lalu tekan <strong>Terapkan Impor</strong>.</li>
      </ol>
      <p class="text-muted">
        Isian yang diterima per sel nilai: <strong>Berkembang</strong>, <strong>Cakap</strong>, atau <strong>Mahir</strong> —
        boleh juga angka <strong>1 / 2 / 3</strong> atau huruf <strong>B / C / M</strong>.
        Kolom Deskripsi berisi teks narasi yang tampil di rapor siswa semester ini; mengisinya di sini sama dengan mengisi di halaman Deskripsi.
        Sel yang dikosongkan <strong>tidak mengubah</strong> data tersimpan. Siswa dicocokkan lewat NISN (cadangan: nama persis).
      </p>
      @if ($targets->isEmpty())
        <div class="alert alert-warning">Kegiatan ini belum punya target dimensi, jadi template hanya berisi kolom Deskripsi. Untuk mengimpor nilai per subdimensi, <a href="{{ route('rapor.koku.nilai.target', $kegiatan->id) }}" class="alert-link">tetapkan target dulu</a>.</div>
      @endif
      @if ($anggota->isNotEmpty())
        <div class="d-flex flex-wrap gap-2">
          <a href="{{ route('rapor.koku.nilai.impor.template', $kegiatan->id) }}" class="btn btn-outline-primary">
            <i class="ri ri-download-2-line me-1"></i>Unduh Template
          </a>
        </div>
        @php($semuaTerkunciKoku = $anggota->isNotEmpty() && count($terkunci ?? []) >= $anggota->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciKoku)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <form method="POST" action="{{ route('rapor.koku.nilai.impor.pratinjau', $kegiatan->id) }}" enctype="multipart/form-data" class="mt-3 form-proses">
          @csrf
          <div class="form-floating form-floating-outline mb-3" style="max-width:26rem">
            <input type="file" name="file_excel" id="file-excel" class="form-control" accept=".xlsx,.xls" required placeholder="Berkas Excel nilai kokurikuler" @if ($semuaTerkunciKoku ?? false) disabled @endif>
            <label for="file-excel">Berkas Excel nilai kokurikuler (.xlsx)</label>
          </div>
          <div class="form-text mb-3">Format berkas: .xlsx atau .xls — pakai berkas dari tombol Unduh Template di atas.</div>
          <button type="submit" class="btn btn-primary" @if ($semuaTerkunciKoku ?? false) disabled @endif><i class="ri ri-upload-2-line me-1"></i>Unggah &amp; Pratinjau</button>
        </form>
      @endif
    </div>
  </div>

  @if (!empty($pratinjau))
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Pratinjau Impor</h5>
        <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.nilai.impor.terapkan', $kegiatan->id) }}" data-judul="Terapkan Nilai Kokurikuler" data-pesan="Terapkan nilai kokurikuler sesuai pratinjau ini?" data-tombol="Ya, Terapkan">
          @csrf
          <button type="submit" class="btn btn-success btn-sm" @if ($semuaTerkunciKoku ?? false) disabled @endif><i class="ri ri-check-line me-1"></i>Terapkan Impor</button>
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
                @if (!empty($pratinjau['ada_deskripsi']))
                  <th>Deskripsi Kokurikuler</th>
                @endif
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
                  @if (!empty($pratinjau['ada_deskripsi']))
                    <td>
                      @if (($baris['deskripsi']['status'] ?? 'kosong') === 'baru')
                        <span class="badge bg-label-info text-break">{{ $baris['deskripsi']['nilai'] }}</span>
                      @endif
                      @if (($baris['deskripsi']['status'] ?? 'kosong') === 'berubah')
                        <span class="badge bg-label-warning text-break">{{ $baris['deskripsi']['nilai'] }}</span>
                        <small class="text-muted d-block">lama: {{ $baris['deskripsi']['lama'] }}</small>
                      @endif
                      @if (($baris['deskripsi']['status'] ?? 'kosong') === 'sama')
                        <span class="badge bg-label-secondary text-break">{{ $baris['deskripsi']['nilai'] }}</span>
                      @endif
                      @if (($baris['deskripsi']['status'] ?? 'kosong') === 'kosong')
                        <span class="text-muted">—</span>
                      @endif
                    </td>
                  @endif
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif

@endsection
