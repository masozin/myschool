@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Kokurikuler')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.simpan-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3 d-flex flex-wrap gap-2">
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Tema &amp; Kegiatan</a>
    <a href="{{ route('rapor.koku.nilai.impor', $kegiatan->id) }}" class="btn btn-outline-primary btn-sm"><i class="ri ri-upload-2-line me-1"></i>Impor Nilai</a>
  </div>

  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Kokurikuler</strong> untuk kegiatan
    <strong>{{ $kegiatan->nama }}</strong>, kelompok <strong>{{ $kelompok->nama }}</strong>.
    Predikat per subdimensi: <strong>Berkembang</strong>, <strong>Cakap</strong>, <strong>Mahir</strong>;
    kosongkan yang tidak dinilai. Dropdown <strong>Terapkan</strong> di kepala kolom mengisi satu kolom sekaligus untuk semua siswa.
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="alert-link">Kembali ke Tema &amp; Kegiatan</a>
  </div>

  <div class="card">
    <div class="card-header"><h5 class="card-title mb-0">Input Nilai Kokurikuler</h5></div>
    <div class="card-body">
      @if ($targets->isEmpty())
        <p class="text-muted mb-0">Kegiatan ini belum punya target dimensi. <a href="{{ route('rapor.koku.nilai.target', $kegiatan->id) }}">Tetapkan target dulu</a> agar kisi nilai muncul.</p>
      @endif
      @if ($anggota->isEmpty())
        <p class="text-muted mb-0">Kelompok ini belum punya anggota. Anggota diatur operator lewat menu Kelompok Kokurikuler.</p>
      @endif
      @if ($targets->isNotEmpty() && $anggota->isNotEmpty())
        @php($semuaTerkunciKoku = $anggota->isNotEmpty() && count($terkunci ?? []) >= $anggota->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciKoku)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <form method="POST" action="{{ route('rapor.koku.nilai.grid.simpan', $kegiatan->id) }}" class="form-simpan-ajax">
          @csrf
          <div class="mb-3">
            <button type="submit" class="btn btn-primary" @if ($semuaTerkunciKoku ?? false) disabled @endif>Simpan Nilai</button>
            <a href="{{ route('rapor.koku.nilai.deskripsi', $kelompok->id) }}" class="btn btn-outline-primary ms-2">Lanjut ke Deskripsi</a>
          </div>
          <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th style="width:3rem">No</th>
                  <th style="min-width:12rem">Siswa</th>
                  @foreach ($targets as $t)
                    <th style="min-width:10rem" title="{{ $t->subdimensi?->dimensi?->nama }}">
                      <div>{{ $t->subdimensi?->nama }}</div>
                      <select class="form-select form-select-sm mt-1 terapkan-kolom" data-kolom="{{ $t->subdimensi_id }}" @if ($semuaTerkunciKoku ?? false) disabled @endif title="Terapkan predikat ke semua baris kolom ini">
                        <option value="">Terapkan ▾</option>
                        @foreach ($predikatList as $p)
                          <option value="{{ $p }}">{{ $p }} semua</option>
                        @endforeach
                        <option value="__kosong">Kosongkan semua</option>
                      </select>
                    </th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $a->siswa?->nama_siswa ?? '-' }}@if (isset($terkunci[$a->id]))<span class="badge bg-label-danger d-block mt-1">Terkunci — rombel terfinalisasi</span>@endif</td>
                    @foreach ($targets as $t)
                      <td>
                        <select class="form-select form-select-sm" name="nilai[{{ $a->id }}][{{ $t->subdimensi_id }}]" @if (isset($terkunci[$a->id])) disabled @endif>
                          <option value="">—</option>
                          @foreach ($predikatList as $p)
                            <option value="{{ $p }}" @if (($nilai[$a->id][$t->subdimensi_id] ?? '') === $p) selected @endif>{{ $p }}</option>
                          @endforeach
                        </select>
                      </td>
                    @endforeach
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="mt-3">
            <button type="submit" class="btn btn-primary" @if ($semuaTerkunciKoku ?? false) disabled @endif>Simpan Nilai</button>
            <a href="{{ route('rapor.koku.nilai.deskripsi', $kelompok->id) }}" class="btn btn-outline-primary ms-2">Lanjut ke Deskripsi</a>
          </div>
        </form>
      @endif
    </div>
  </div>

  <script>
    document.querySelectorAll('.terapkan-kolom').forEach(function (pemilih) {
      pemilih.addEventListener('change', function () {
        if (pemilih.value === '') return;
        var isi = pemilih.value === '__kosong' ? '' : pemilih.value;
        document.querySelectorAll('select[name$="[' + pemilih.dataset.kolom + ']"]').forEach(function (sel) {
          sel.value = isi;
        });
        pemilih.value = '';
      });
    });
  </script>

@endsection
