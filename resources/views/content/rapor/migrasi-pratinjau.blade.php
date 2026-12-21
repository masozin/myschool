@extends('layouts/layoutMaster')

@section('title', 'Pratinjau Migrasi eRapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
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
    <a href="{{ route('rapor.migrasi') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali</a>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Hasil Pencocokan</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Angka di bawah memakai saran pemetaan mapel. Bila pemetaan di formulir bawah diubah, hasil terapan mengikuti pilihan terakhir. <strong>Terhubung</strong> = akan dibuat/diisi saat Terapkan; <strong>Sudah ada</strong> = sudah tersimpan di MySchool dan tidak ditimpa; <strong>Dilewati</strong> = siswa/anggota/mapel/semester pasangannya tidak ditemukan.</p>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th>Jenis Data</th>
              <th>Semester</th>
              <th class="text-end">Total</th>
              <th class="text-end">Terhubung</th>
              <th class="text-end">Sudah Ada</th>
              <th class="text-end">Dilewati</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($statistik as $jenis => $perSemester)
              @foreach ($perSemester as $kodeSem => $s)
                <tr>
                  <td>{{ $labelJenis[$jenis] ?? $jenis }}</td>
                  <td>
                    {{ $semester[$kodeSem]['label'] ?? $kodeSem }}
                    @if (($semester[$kodeSem]['model'] ?? null) === null)
                      <span class="badge bg-danger">semester tidak ada di MySchool</span>
                    @endif
                  </td>
                  <td class="text-end">{{ number_format($s['total']) }}</td>
                  <td class="text-end">{{ number_format($s['terhubung']) }}</td>
                  <td class="text-end">{{ number_format($s['sudah_ada']) }}</td>
                  <td class="text-end">{{ number_format($s['lewati']) }}</td>
                </tr>
              @endforeach
            @endforeach
          </tbody>
        </table>
      </div>
      @if (($siswaLuarSekolahTotal ?? 0) > 0)
        <div class="alert alert-danger mt-3 mb-0">
          <strong>{{ $siswaLuarSekolahTotal }} siswa</strong> di berkas sumber tidak pernah terdaftar di sekolah tujuan
          <strong>{{ $sekolahTujuan?->detailTerbaru?->nama_sekolah ?? '' }}</strong> — baris mereka dilewati dan tidak masuk ke sekolah mana pun.
          Bila berkas ini memang milik sekolah lain, batalkan dan unggah dari akun operator sekolah itu (Admin: ganti sekolah tujuan dulu).
          Contoh: {{ implode(', ', $siswaLuarSekolah) }}.
        </div>
      @endif
      @if ($siswaTakDikenalTotal > 0)
        <div class="alert alert-warning mt-3 mb-0">
          <strong>{{ $siswaTakDikenalTotal }} siswa</strong> di berkas sumber tidak dikenal di MySchool (GUID Dapodik &amp; NISN tidak cocok) — baris mereka ikut dilewati.
          Contoh: {{ implode(', ', $siswaTakDikenal) }}.
        </div>
      @endif
    </div>
  </div>

  @if (!empty($fondasi))
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title mb-0">Fondasi Semester dari Backup (eRapor SP)</h5>
      </div>
      <div class="card-body">
        <p class="text-muted mb-2">Backup ini membawa daftar kelas &amp; anggota kelasnya sendiri. Yang belum ada di MySchool akan dibuat dari data itu saat <strong>Terapkan</strong> — angka di bawah adalah rencana hasil simulasi pratinjau (belum ada yang disimpan). Angka <strong>Terhubung</strong> pada tabel di atas sudah menghitung fondasi ini.</p>
        <ul class="mb-0">
          <li>Semester dibuat: <strong>{{ number_format($fondasi['semester_dibuat']) }}</strong>;
            rombel dibuat: <strong>{{ number_format($fondasi['rombel_dibuat']) }}</strong>
            ({{ number_format($fondasi['rombel_diadopsi']) }} rombel lama dilengkapi GUID-nya);
            anggota dibuat: <strong>{{ number_format($fondasi['anggota_dibuat']) }}</strong>
            ({{ number_format($fondasi['anggota_diadopsi']) }} anggota lama dilengkapi GUID-nya).</li>
          @if (($fondasi['siswa_luar_sekolah'] ?? 0) > 0)
            <li><strong>{{ number_format($fondasi['siswa_luar_sekolah']) }} siswa</strong> di daftar anggota backup tidak pernah terdaftar di sekolah tujuan — fondasi mereka tidak dibuat di sini.</li>
          @endif
          @if (($fondasi['siswa_tak_terhubung'] ?? 0) > 0)
            <li><strong>{{ number_format($fondasi['siswa_tak_terhubung']) }} siswa</strong> di daftar anggota backup tidak dikenal di MySchool — anggota mereka tidak dibuat.</li>
          @endif
        </ul>
      </div>
    </div>
  @endif

  <form method="POST" action="{{ route('rapor.migrasi.terapkan') }}" class="form-proses">
    @csrf
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="card-title mb-0">Pemetaan Mata Pelajaran</h5>
      </div>
      <div class="card-body">
        <p class="text-muted">Setiap kode mapel eRapor harus diarahkan ke master mapel MySchool. Saran terisi otomatis dari kode Dapodik / kemiripan nama — periksa terutama baris bertanda <span class="badge bg-warning text-dark">perlu dipilih</span>. Pemetaan tunggal (satu kode ke satu master) akan disimpan sebagai kode Dapodik master tersebut untuk seterusnya.</p>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>Kode eRapor</th>
                <th>Nama di eRapor</th>
                <th class="text-end">Baris Nilai</th>
                <th>Saran</th>
                <th style="min-width:16rem">Master Mapel MySchool</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($saran as $kode => $s)
                <tr>
                  <td><code>{{ $kode }}</code></td>
                  <td>{{ $s['nama_ref'] ?? '-' }}</td>
                  <td class="text-end">{{ number_format($s['jumlah']) }}</td>
                  <td>
                    @if ($s['alasan'] === 'kode_dapodik')
                      <span class="badge bg-success">kode Dapodik</span>
                    @endif
                    @if ($s['alasan'] === 'nama')
                      <span class="badge bg-success">nama sama</span>
                    @endif
                    @if ($s['alasan'] === 'mengandung')
                      <span class="badge bg-info">nama mirip</span>
                    @endif
                    @if ($s['alasan'] === '')
                      <span class="badge bg-warning text-dark">perlu dipilih</span>
                    @endif
                  </td>
                  <td>
                    <select class="form-select form-select-sm select2" name="mapel[{{ $kode }}]">
                      <option value="0">— Lewati mapel ini —</option>
                      @foreach ($masters as $m)
                        <option value="{{ $m->id }}" @if ((int) $s['master_id'] === (int) $m->id) selected @endif>{{ $m->nama }}{{ $m->nama_sub_mapel ? ' — ' . $m->nama_sub_mapel : '' }}</option>
                      @endforeach
                    </select>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
      <button type="submit" class="btn btn-primary">Terapkan Migrasi</button>
      <button type="submit" class="btn btn-outline-danger" form="form-batal-migrasi">Batalkan &amp; Hapus Dump</button>
    </div>
  </form>

  <form method="POST" action="{{ route('rapor.migrasi.batal') }}" id="form-batal-migrasi">
    @csrf
  </form>

@endsection

@section('page-script')
  <script>
    // Select2 untuk pemilih panjang — standar UI Fase 1 (myschool-standar-ui.md §5.3)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $('.select2').length) {
        $('.select2').each(function () {
          $(this).select2({
            placeholder: '-- pilih --',
            dropdownParent: $(this).parent()
          });
        });
      }
    });
  </script>
@endsection
