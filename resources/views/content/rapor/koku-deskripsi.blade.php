@extends('layouts/layoutMaster')

@section('title', 'Deskripsi Kokurikuler')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.simpan-ajax')
  @include('content.rapor.partials.konfirmasi-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Tema &amp; Kegiatan</a>
  </div>

  <div class="alert alert-info">
    Deskripsi kokurikuler kelompok <strong>{{ $kelompok->nama }}</strong>. Deskripsi disusun dari
    <strong>semua</strong> nilai kokurikuler siswa semester ini (lintas kelompok &amp; kegiatan) dan
    inilah narasi yang tampil di rapor siswa. Tombol <strong>Generate</strong> menyusunnya otomatis
    dari nilai; sesudah itu Anda dapat menyuntingnya per siswa lalu Simpan.
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="alert-link">Kembali ke Tema &amp; Kegiatan</a>
  </div>

  @php($semuaTerkunciKoku = $anggota->isNotEmpty() && count($terkunci ?? []) >= $anggota->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciKoku)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta admin/operator membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Deskripsi Kokurikuler per Siswa</h5>
      <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.nilai.deskripsi.generate', $kelompok->id) }}" data-judul="Susun Ulang Deskripsi" data-pesan="Susun ulang deskripsi semua siswa kelompok ini dari nilai terkininya? Suntingan manual akan tertimpa." data-tombol="Ya, Susun Ulang" data-bahaya="1">
        @csrf
        <button type="submit" class="btn btn-success btn-sm" @if ($semuaTerkunciKoku ?? false) disabled @endif><i class="ri ri-magic-line me-1"></i>Generate Otomatis dari Nilai</button>
      </form>
    </div>
    <div class="card-body">
      @if ($anggota->isEmpty())
        <p class="text-muted mb-0">Kelompok ini belum punya anggota. Anggota diatur operator lewat menu Kelompok Kokurikuler.</p>
      @endif
      @if ($anggota->isNotEmpty())
        <form method="POST" action="{{ route('rapor.koku.nilai.deskripsi.simpan', $kelompok->id) }}" class="form-simpan-ajax">
          @csrf
          @foreach ($anggota as $a)
            <div class="mb-3">
              <label class="form-label fw-semibold">{{ $loop->iteration }}. {{ $a->siswa?->nama_siswa ?? '-' }}@if (isset($terkunci[$a->id]))<span class="badge bg-label-danger ms-2">Terkunci — rombel terfinalisasi</span>@endif</label>
              <textarea class="form-control" rows="3" maxlength="1000" name="narasi[{{ $a->id }}]" @if (isset($terkunci[$a->id])) disabled @endif placeholder="Belum ada deskripsi — isi nilai lalu tekan Generate, atau tulis di sini.">{{ $narasi[$a->id] ?? '' }}</textarea>
            </div>
          @endforeach
          <button type="submit" class="btn btn-primary" @if ($semuaTerkunciKoku ?? false) disabled @endif>Simpan Deskripsi</button>
        </form>
      @endif
    </div>
  </div>

@endsection
