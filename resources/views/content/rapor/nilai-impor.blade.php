@extends('layouts/layoutMaster')

@section('title', 'Impor Nilai')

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
    <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Pratinjau</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Impor Nilai — {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li><strong>Unduh template</strong> — berkas Excel berisi daftar siswa, satu kolom per penilaian, dan kolom Sumatif Akhir (sudah terisi nilai yang tersimpan saat ini).</li>
        <li>Isi nilainya di Excel. <strong>Jangan mengubah dua baris pertama</strong> (judul + baris kode kolom) dan jangan mengubah NISN/nama siswa.</li>
        <li><strong>Unggah</strong> berkasnya di sini, periksa pratinjau per sel, lalu tekan <strong>Terapkan Impor</strong>.</li>
      </ol>
      <p class="text-muted">
        Aturan: sel yang dikosongkan <strong>tidak mengubah</strong> nilai tersimpan; siswa yang nilai rapornya sudah dikirim dilewati;
        nilai harus angka 0–100. Siswa dicocokkan lewat NISN (cadangan: nama persis).
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('rapor.nilai.impor.template', $pengampu->id) }}" class="btn btn-outline-primary">
          <i class="ri ri-download-2-line me-1"></i>Unduh Template
        </a>
      </div>
      @if ($semuaTerkunci ?? false)
        <div class="alert alert-warning mt-3 mb-0">Semua nilai rapor pengampu ini sudah <strong>dikirim</strong> (atau terblokir agama) — impor dikunci. Batalkan kirim dulu di halaman Deskripsi &amp; Nilai Rapor bila memang perlu mengubah nilai.</div>
      @endif
      @if ($sudahFinalisasi ?? false)
        <div class="alert alert-danger mt-3 mb-0">Rombel ini sudah <strong>difinalisasi</strong> wali kelas — impor dikunci. Minta admin/operator membuka kunci finalisasi di halaman Rapor Kelas bila memang perlu mengubah nilai.</div>
      @endif
      <form method="POST" action="{{ route('rapor.nilai.impor.pratinjau', $pengampu->id) }}" enctype="multipart/form-data" class="mt-3 form-proses">
        @csrf
        <div class="form-floating form-floating-outline mb-3" style="max-width:26rem">
          <input type="file" name="file_excel" id="file-excel" class="form-control" accept=".xlsx,.xls" required @if (($semuaTerkunci ?? false) || ($sudahFinalisasi ?? false)) disabled @endif placeholder="Berkas Excel nilai">
          <label for="file-excel">Berkas Excel nilai (.xlsx)</label>
        </div>
        <div class="form-text mb-3">Format berkas: .xlsx atau .xls — pakai berkas dari tombol Unduh Template di atas.</div>
        <button type="submit" class="btn btn-primary" @if (($semuaTerkunci ?? false) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-upload-2-line me-1"></i>Unggah &amp; Pratinjau</button>
      </form>
    </div>
  </div>

  @if (!empty($pratinjau))
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Pratinjau Impor</h5>
        <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.nilai.impor.terapkan', $pengampu->id) }}" data-judul="Terapkan Nilai" data-pesan="Terapkan nilai sesuai pratinjau ini?" data-tombol="Ya, Terapkan">
          @csrf
          <button type="submit" class="btn btn-success btn-sm" @if (($semuaTerkunci ?? false) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-check-line me-1"></i>Terapkan Impor</button>
        </form>
      </div>
      <div class="card-body">
        <p class="mb-2">
          <span class="badge bg-label-info">Baru</span>
          <span class="badge bg-label-warning">Berubah (lama → baru)</span>
          <span class="badge bg-label-secondary">Sama / Kosong</span>
          <span class="badge bg-label-danger">Ralat (dilewati)</span>
          <span class="badge bg-label-dark">Terkunci — sudah dikirim (dilewati)</span>
        </p>
        @if (!empty($pratinjau['tak_ditemukan']))
          <div class="alert alert-warning">Baris berikut tidak ditemukan di rombel ini dan dilewati: {{ implode(', ', $pratinjau['tak_ditemukan']) }}</div>
        @endif
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                @foreach ($pratinjau['kolom'] as $kunciKolom)
                  <th>
                    @if ($kunciKolom === 'SA')
                      Sumatif Akhir
                    @endif
                    @if ($kunciKolom !== 'SA')
                      {{ $penilaians->firstWhere('id', (int) substr($kunciKolom, 1))?->target?->kode ?? $kunciKolom }}
                    @endif
                  </th>
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($pratinjau['tampilan'] as $baris)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $baris['nama'] }}@if ($baris['terkunci']) <span class="badge bg-label-dark">Dikirim</span>@endif</td>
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
                      @if (($baris['sel'][$kunciKolom]['status'] ?? 'kosong') === 'terkunci')
                        <span class="badge bg-label-dark">{{ $baris['sel'][$kunciKolom]['nilai'] }}</span>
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
