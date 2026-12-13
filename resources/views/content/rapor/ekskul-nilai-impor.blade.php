@extends('layouts/layoutMaster')

@section('title', 'Impor Nilai Ekskul')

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
    <a href="{{ route('rapor.ekskul.nilai.grid', $kelas->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Input Nilai</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Impor Nilai Ekskul — {{ $kelas->nama }}</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li><strong>Unduh template</strong> — berkas Excel berisi daftar peserta kelas ini dengan kolom Predikat dan Keterangan (sudah terisi nilai yang tersimpan saat ini).</li>
        <li>Isi nilainya di Excel. <strong>Jangan mengubah dua baris pertama</strong> (judul + baris kode kolom) dan jangan mengubah NISN/nama siswa.</li>
        <li><strong>Unggah</strong> berkasnya di sini, periksa pratinjau, lalu tekan <strong>Terapkan Impor</strong>.</li>
      </ol>
      @if (($peran ?? 'pembina') === 'wali')
        <div class="alert alert-info">Anda mengimpor sebagai <strong>wali kelas</strong>: template hanya berisi siswa rombel Anda yang mengikuti ekskul ini, dan hanya mereka yang terimpor.</div>
      @endif
      <p class="text-muted">
        Predikat diisi kode <strong>SB / B / C / K</strong> atau teksnya (<strong>Sangat Baik / Baik / Cukup / Kurang</strong>).
        Bila predikat diisi tetapi keterangan dikosongkan, keterangan terisi <strong>templat otomatis dari predikat</strong> — sama seperti input manual.
        Sel yang dikosongkan dua-duanya <strong>tidak mengubah</strong> data. Siswa dicocokkan lewat NISN (cadangan: nama persis).
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('rapor.ekskul.nilai.impor.template', $kelas->id) }}" class="btn btn-outline-primary">
          <i class="ri ri-download-2-line me-1"></i>Unduh Template
        </a>
      </div>
      @php($semuaTerkunciEkskul = $peserta->isNotEmpty() && count($terkunci ?? []) >= $peserta->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciEkskul)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <form method="POST" action="{{ route('rapor.ekskul.nilai.impor.pratinjau', $kelas->id) }}" enctype="multipart/form-data" class="mt-3 form-proses">
        @csrf
        <div class="form-floating form-floating-outline mb-3" style="max-width:26rem">
          <input type="file" name="file_excel" id="file-excel" class="form-control" accept=".xlsx,.xls" required placeholder="Berkas Excel nilai ekskul" @if ($semuaTerkunciEkskul ?? false) disabled @endif>
          <label for="file-excel">Berkas Excel nilai ekskul (.xlsx)</label>
        </div>
        <div class="form-text mb-3">Format berkas: .xlsx atau .xls — pakai berkas dari tombol Unduh Template di atas.</div>
        <button type="submit" class="btn btn-primary" @if ($semuaTerkunciEkskul ?? false) disabled @endif><i class="ri ri-upload-2-line me-1"></i>Unggah &amp; Pratinjau</button>
      </form>
    </div>
  </div>

  @if (!empty($pratinjau))
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="card-title mb-0">Pratinjau Impor</h5>
        <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.ekskul.nilai.impor.terapkan', $kelas->id) }}" data-judul="Terapkan Nilai Ekskul" data-pesan="Terapkan nilai ekskul sesuai pratinjau ini?" data-tombol="Ya, Terapkan">
          @csrf
          <button type="submit" class="btn btn-success btn-sm" @if ($semuaTerkunciEkskul ?? false) disabled @endif><i class="ri ri-check-line me-1"></i>Terapkan Impor</button>
        </form>
      </div>
      <div class="card-body">
        <p class="mb-2">
          <span class="badge bg-label-info">Baru</span>
          <span class="badge bg-label-warning">Berubah (lama → baru)</span>
          <span class="badge bg-label-secondary">Sama / Kosong</span>
          <span class="badge bg-label-danger">Ralat (baris dilewati)</span>
        </p>
        @if (!empty($pratinjau['tak_ditemukan']))
          <div class="alert alert-warning">Baris berikut tidak ditemukan di kelas ini dan dilewati: {{ implode(', ', $pratinjau['tak_ditemukan']) }}</div>
        @endif
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Siswa</th>
                <th style="width:14rem">Predikat</th>
                <th>Keterangan</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($pratinjau['tampilan'] as $baris)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $baris['nama'] }}</td>
                  <td>
                    @if ($baris['predikat']['status'] === 'baru')
                      <span class="badge bg-label-info">{{ $predikatList[$baris['predikat']['nilai']] ?? $baris['predikat']['nilai'] }}</span>
                    @endif
                    @if ($baris['predikat']['status'] === 'berubah')
                      <span class="badge bg-label-warning">{{ $predikatList[$baris['predikat']['lama']] ?? $baris['predikat']['lama'] }} → {{ $predikatList[$baris['predikat']['nilai']] ?? $baris['predikat']['nilai'] }}</span>
                    @endif
                    @if ($baris['predikat']['status'] === 'sama')
                      <span class="badge bg-label-secondary">{{ $predikatList[$baris['predikat']['nilai']] ?? $baris['predikat']['nilai'] }}</span>
                    @endif
                    @if ($baris['predikat']['status'] === 'kosong')
                      <span class="text-muted">—</span>
                    @endif
                    @if ($baris['predikat']['status'] === 'ralat')
                      <span class="badge bg-label-danger">{{ $baris['predikat']['nilai'] }}</span>
                    @endif
                  </td>
                  <td>
                    @if ($baris['keterangan']['status'] === 'baru')
                      <span class="badge bg-label-info text-break">{{ $baris['keterangan']['nilai'] }}</span>
                    @endif
                    @if ($baris['keterangan']['status'] === 'berubah')
                      <span class="badge bg-label-warning text-break">{{ $baris['keterangan']['nilai'] }}</span>
                      <small class="text-muted d-block">lama: {{ $baris['keterangan']['lama'] }}</small>
                    @endif
                    @if ($baris['keterangan']['status'] === 'sama')
                      <span class="badge bg-label-secondary text-break">{{ $baris['keterangan']['nilai'] }}</span>
                    @endif
                    @if ($baris['keterangan']['status'] === 'kosong')
                      <span class="text-muted">—</span>
                    @endif
                    @if ($baris['keterangan']['otomatis'])
                      <small class="text-muted d-block">(terisi dari templat predikat)</small>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif

@endsection
