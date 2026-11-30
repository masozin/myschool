@extends('layouts/layoutMaster')

@section('title', 'Peserta Kelas Ekskul')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Peserta — {{ $kelas->nama }} ({{ $kelas->rombel?->nama_rombel ?? '-' }})</h5>
      <a href="{{ route('rapor.ekskul.kelas') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Daftar Kelas Ekskul</a>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Pembina: <strong>{{ $kelas->pembina?->nama_ptk ?? '— belum ditunjuk —' }}</strong>.
        Centang siswa rombel ini yang mengikuti ekskul, lalu simpan.
        Saat ini kelas berisi <strong>{{ count($terpilih) }} peserta</strong>.
      </p>
      <form method="POST" action="{{ route('rapor.ekskul.kelas.peserta.simpan', $kelas->id) }}">
        @csrf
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
                  <td><input type="checkbox" class="form-check-input centang-peserta" name="anggota_ids[]" value="{{ $a->id }}" @if (in_array($a->id, $terpilih, true)) checked @endif></td>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  <td>{{ $a->siswa?->nisn ?? '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Peserta</button>
        <span class="ms-2 text-muted" id="info-terpilih"></span>
      </form>
    </div>
  </div>

  <script>
    (function () {
      var semua = document.getElementById('centang-semua');
      var kotak = document.querySelectorAll('.centang-peserta');
      var info = document.getElementById('info-terpilih');
      function segarkan() {
        var n = 0;
        kotak.forEach(function (k) { if (k.checked) n++; });
        if (info) info.textContent = n + ' dari ' + kotak.length + ' siswa terpilih';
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
