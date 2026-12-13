@extends('layouts/layoutMaster')

@section('title', 'Target Dimensi Kokurikuler')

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

  <div class="mb-3">
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Tema &amp; Kegiatan</a>
  </div>

  @if ($kelompokTerkunci ?? false)
    <div class="alert alert-danger">Kelompok kegiatan ini terkunci: ada rombel anggotanya yang sudah <strong>difinalisasi</strong> — target tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait lebih dulu.</div>
  @endif

  <div class="alert alert-info">
    Tetapkan target untuk kegiatan <strong>{{ $kegiatan->nama }}</strong> (kelompok {{ $kelompok->nama }}):
    centang subdimensi profil lulusan yang dikembangkan kegiatan ini. Hanya subdimensi tercentang
    yang muncul di kisi input nilai.
  </div>

  <form method="POST" action="{{ route('rapor.koku.nilai.target.simpan', $kegiatan->id) }}" class="form-simpan-ajax">
    @csrf
    <div class="row">
      @foreach ($dimensi as $d)
        <div class="col-md-6 col-lg-4 mb-4">
          <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center gap-2 py-2">
              <span class="fw-semibold" style="font-size:.9rem">{{ $d->nama }}</span>
              @if ($d->subdimensi->isNotEmpty())
                <label class="form-check d-inline-flex align-items-center gap-1 mb-0">
                  <input type="checkbox" class="form-check-input mt-0 centang-dimensi" data-dimensi="{{ $d->id }}">
                  <span class="text-muted" style="font-size:.75rem">Semua</span>
                </label>
              @endif
            </div>
            <div class="card-body py-2">
              @foreach ($d->subdimensi as $sub)
                <label class="form-check d-block mb-2">
                  <input type="checkbox" class="form-check-input sub-dimensi-{{ $d->id }}" name="subdimensi_ids[]" value="{{ $sub->id }}" @if (in_array($sub->id, $terpilih, true)) checked @endif @if ($kelompokTerkunci ?? false) disabled @endif>
                  <span class="form-check-label">{{ $sub->nama }}</span>
                </label>
              @endforeach
              @if ($d->subdimensi->isEmpty())
                <p class="text-muted mb-0" style="font-size:.85rem">Belum ada subdimensi — tambahkan lewat Pengaturan Rapor.</p>
              @endif
            </div>
          </div>
        </div>
      @endforeach
    </div>
    <div class="d-flex flex-wrap gap-2">
      <button type="submit" class="btn btn-primary" @if ($kelompokTerkunci ?? false) disabled @endif>Simpan Target</button>
      <a href="{{ route('rapor.koku.nilai.grid', $kegiatan->id) }}" class="btn btn-outline-primary">Lanjut ke Input Nilai</a>
    </div>
  </form>

  <script>
    document.querySelectorAll('.centang-dimensi').forEach(function (kotakSemua) {
      var kotak = document.querySelectorAll('.sub-dimensi-' + kotakSemua.dataset.dimensi);
      function segarkan() {
        var n = 0;
        kotak.forEach(function (k) { if (k.checked) n++; });
        kotakSemua.checked = kotak.length > 0 && n === kotak.length;
      }
      kotakSemua.addEventListener('change', function () {
        kotak.forEach(function (k) { k.checked = kotakSemua.checked; });
      });
      kotak.forEach(function (k) { k.addEventListener('change', segarkan); });
      segarkan();
    });
  </script>

@endsection
