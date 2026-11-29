@extends('layouts/layoutMaster')

@section('title', 'Target Dimensi Kokurikuler')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="alert alert-info">
    Tetapkan target untuk kegiatan <strong>{{ $kegiatan->nama }}</strong> (kelompok {{ $kelompok->nama }}):
    centang subdimensi profil lulusan yang dikembangkan kegiatan ini. Hanya subdimensi tercentang
    yang muncul di kisi input nilai.
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="alert-link">Kembali ke Tema &amp; Kegiatan</a>
  </div>

  <div class="card">
    <div class="card-header"><h5 class="card-title mb-0">Target Dimensi Profil Lulusan</h5></div>
    <div class="card-body">
      <form method="POST" action="{{ route('rapor.koku.nilai.target.simpan', $kegiatan->id) }}">
        @csrf
        <div class="row">
          @foreach ($dimensi as $d)
            <div class="col-md-6 col-lg-4 mb-4">
              <h6 class="mb-2">{{ $d->nama }}</h6>
              @foreach ($d->subdimensi as $sub)
                <label class="form-check d-block mb-1">
                  <input type="checkbox" class="form-check-input" name="subdimensi_ids[]" value="{{ $sub->id }}" @if (in_array($sub->id, $terpilih, true)) checked @endif>
                  <span class="form-check-label">{{ $sub->nama }}</span>
                </label>
              @endforeach
              @if ($d->subdimensi->isEmpty())
                <p class="text-muted mb-0" style="font-size:.85rem">Belum ada subdimensi — tambahkan lewat Pengaturan Rapor.</p>
              @endif
            </div>
          @endforeach
        </div>
        <button type="submit" class="btn btn-primary">Simpan Target</button>
        <a href="{{ route('rapor.koku.nilai.grid', $kegiatan->id) }}" class="btn btn-outline-primary ms-2">Lanjut ke Input Nilai</a>
      </form>
    </div>
  </div>

@endsection
