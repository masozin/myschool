@extends('layouts/layoutMaster')

@section('title', 'Anggota Kelompok Kokurikuler')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Anggota — {{ $kelompok->nama }}</h5>
      <a href="{{ route('rapor.koku.kelompok') }}" class="btn btn-outline-secondary btn-sm">Kembali ke Daftar Kelompok</a>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Koordinator: <strong>{{ $kelompok->koordinator?->nama_ptk ?? '— belum ditunjuk —' }}</strong>.
        Pilih rombel, centang siswa yang menjadi anggota kelompok ini, lalu simpan. Siswa boleh
        diambil dari beberapa rombel — pengisian per rombel tidak menghapus anggota dari rombel lain.
        Saat ini kelompok berisi <strong>{{ count($terpilih) }} siswa</strong>.
      </p>

      <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-5">
          <div class="form-floating form-floating-outline">
          <select name="rombel" id="koku-pilih-rombel" class="form-select select2" onchange="this.form.submit()">
            @foreach ($rombels as $r)
              <option value="{{ $r->id }}" @if (($rombel?->id ?? 0) === $r->id) selected @endif>{{ $r->nama_rombel }}</option>
            @endforeach
          </select>
          <label for="koku-pilih-rombel">Rombel</label>
          </div>
        </div>
      </form>

      @if ($rombel)
        <form method="POST" action="{{ route('rapor.koku.kelompok.anggota.simpan', $kelompok->id) }}">
          @csrf
          <input type="hidden" name="rombel_id" value="{{ $rombel->id }}">
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
              <thead>
                <tr>
                  <th style="width:10rem">
                    <label class="form-check d-inline-flex align-items-center gap-1 mb-0">
                      <input type="checkbox" class="form-check-input mt-0" id="centang-semua">
                      <span style="font-size:.8rem">Centang semua</span>
                    </label>
                  </th>
                  <th>Nama Siswa</th>
                  <th style="width:12rem">NISN</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($anggotaRombel as $a)
                  <tr>
                    @php($sudahAnggotaBaris = in_array($a->id, $terpilih, true))
                    @php($aktifBaris = ($a->siswa?->registrasiTerbaru?->status ?? null) === 'aktif')
                    <td><input type="checkbox" class="form-check-input centang-anggota" name="anggota_ids[]" value="{{ $a->id }}" @if ($sudahAnggotaBaris) checked @endif @if (!$aktifBaris && !$sudahAnggotaBaris) disabled @endif></td>
                    <td>{{ $a->siswa?->nama_siswa ?? '-' }} @if (!$aktifBaris) <span class="badge bg-label-secondary">Sudah tidak aktif</span> @endif</td>
                    <td>{{ $a->siswa?->nisn ?? '-' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          @if ($rombelTerkunci)
            <div class="alert alert-warning py-2">Rapor rombel ini sudah <strong>difinalisasi</strong> — anggota tidak bisa diubah. Buka kunci finalisasi rombel ini dulu bila memang perlu mengubahnya.</div>
          @endif
          <button type="submit" class="btn btn-primary" @if ($rombelTerkunci) disabled @endif>Simpan Anggota ({{ $rombel->nama_rombel }})</button>
          <span class="ms-2 text-muted" id="info-terpilih"></span>
        </form>
      @endif
      @if (!$rombel)
        <p class="text-muted mb-0">Tidak ada rombel pada semester kelompok ini.</p>
      @endif
    </div>
  </div>

  @if ($anggotaSaatIni->isNotEmpty())
    <div class="card">
      <div class="card-header"><h5 class="card-title mb-0">Anggota Saat Ini</h5></div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr><th style="width:3.5rem">No</th><th>Nama Siswa</th><th>Rombel Asal</th></tr>
            </thead>
            <tbody>
              @foreach ($anggotaSaatIni as $ka)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $ka->anggotaRombel?->siswa?->nama_siswa ?? '-' }}</td>
                  <td>{{ $ka->anggotaRombel?->rombel?->nama_rombel ?? '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif

  <script>
    (function () {
      var semua = document.getElementById('centang-semua');
      var kotak = document.querySelectorAll('.centang-anggota');
      var info = document.getElementById('info-terpilih');
      function segarkan() {
        var n = 0;
        kotak.forEach(function (k) { if (k.checked) n++; });
        if (info) info.textContent = n + ' dari ' + kotak.length + ' siswa rombel ini terpilih';
        if (semua) semua.checked = kotak.length > 0 && n === kotak.length;
      }
      if (semua) {
        semua.addEventListener('change', function () {
          kotak.forEach(function (k) { k.checked = semua.checked; });
          segarkan();
        });
      }
      kotak.forEach(function (k) { k.addEventListener('change', segarkan); });
      segarkan();
    })();
  </script>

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
