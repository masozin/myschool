@extends('layouts/layoutMaster')

@section('title', 'Pengaturan Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/select2/select2.scss', 'resources/assets/vendor/libs/flatpickr/flatpickr.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/select2/select2.js', 'resources/assets/vendor/libs/flatpickr/flatpickr.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
  @include('content.rapor.partials.simpan-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Pengaturan Rapor</h5>
      @if (count($sekolahList) > 1)
        <form method="GET" action="{{ route('rapor.pengaturan') }}" class="d-flex gap-2">
          <select name="sekolah" class="form-select form-select-sm select2">
            @foreach ($sekolahList as $s)
              <option value="{{ $s['id'] }}" @if ($sekolah && $s['id'] === $sekolah->id) selected @endif>{{ $s['nama'] }}</option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-outline-primary btn-sm">Lihat</button>
        </form>
      @endif
    </div>
    <div class="card-body">
      @if ($semester)
        <p class="text-muted mb-0">
          Semester aktif: <strong>{{ $semester->semester }} {{ $semester->tahun_pelajaran }}</strong>.
          Tanggal &amp; tempat tanda tangan di bawah berlaku untuk semester ini.
        </p>
      @endif
      @if (!$semester)
        <p class="text-danger mb-0">Belum ada data semester di MySchool.</p>
      @endif
    </div>
  </div>

  @if ($semester)
    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">Tanggal &amp; Tempat Tanda Tangan</h5></div>
      <div class="card-body">
        <form method="POST" action="{{ route('rapor.pengaturan.simpan') }}" class="row g-3 form-simpan-ajax">
          @csrf
          <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
          <input type="hidden" name="semester_id" value="{{ $semester->id }}">
          <div class="col-md-4">
            <label class="form-label">Tanggal Rapor</label>
            <input type="text" name="tanggal_rapor" class="form-control flatpickr-date" value="{{ $pengaturan?->tanggal_rapor?->format('Y-m-d') }}" @if ($pengaturanTerkunci ?? false) disabled @endif>
          </div>
          <div class="col-md-8">
            <label class="form-label">Tempat Tanda Tangan</label>
            <input type="text" name="tempat" class="form-control" maxlength="100" value="{{ $pengaturan?->tempat }}" placeholder="mis. Toto Rejo" @if ($pengaturanTerkunci ?? false) disabled @endif>
          </div>
          <div class="col-12">
            @if ($pengaturanTerkunci ?? false)
              <div class="alert alert-warning py-2 mb-3">Pengaturan terkunci: sudah ada rombel terfinalisasi pada semester ini — tanggal &amp; tempat tercetak di rapor resmi mereka. Buka kunci finalisasi lebih dulu bila memang perlu mengubahnya.</div>
            @endif
            <button type="submit" class="btn btn-primary" @if ($pengaturanTerkunci ?? false) disabled @endif>Simpan Pengaturan</button>
          </div>
        </form>
      </div>
    </div>

  @endif

  @if (auth()->user()->hasRole('Admin'))
  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Dimensi Profil Lulusan (Kokurikuler) — Khusus Admin</h5></div>
    <div class="card-body">
      <p class="text-muted">Referensi baku nasional — berlaku untuk semua sekolah dan hanya diubah bila panduan Profil Lulusan dari pemerintah berubah. Hati-hati: menghapus subdimensi yang sudah dipakai akan menghapus nilai kokurikuler yang terkait dengannya.</p>
      @foreach ($dimensi as $d)
        <div class="border rounded p-3 mb-3">
          <div class="d-flex justify-content-between align-items-center">
            <strong>{{ $d->urutan }}. {{ $d->nama }}</strong>
            <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.pengaturan.dimensi.destroy', $d->id) }}" data-judul="Hapus Dimensi" data-pesan="Hapus dimensi ini beserta subdimensinya?" data-tombol="Ya, Hapus" data-bahaya="1">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn btn-outline-danger btn-sm">Hapus Dimensi</button>
            </form>
          </div>
          <ul class="mb-2 mt-2">
            @foreach ($d->subdimensi as $sub)
              <li>
                {{ $sub->nama }}
                <form method="POST" action="{{ route('rapor.pengaturan.subdimensi.destroy', $sub->id) }}" class="form-konfirmasi-ajax d-inline" data-judul="Hapus Subdimensi" data-pesan="Hapus subdimensi ini?" data-tombol="Ya, Hapus" data-bahaya="1">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-1">hapus</button>
                </form>
              </li>
            @endforeach
            @if ($d->subdimensi->isEmpty())
              <li class="text-muted">Belum ada subdimensi — tambahkan lewat formulir di bawah ini.</li>
            @endif
          </ul>
          <form method="POST" action="{{ route('rapor.pengaturan.subdimensi.store') }}" class="d-flex gap-2 form-simpan-ajax" data-muat-ulang="1">
            @csrf
            <input type="hidden" name="dimensi_id" value="{{ $d->id }}">
            <input type="text" name="nama" class="form-control form-control-sm" maxlength="255" placeholder="Nama subdimensi baru" required>
            <button type="submit" class="btn btn-outline-primary btn-sm">Tambah</button>
          </form>
        </div>
      @endforeach
      <form method="POST" action="{{ route('rapor.pengaturan.dimensi.store') }}" class="d-flex gap-2 form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <input type="text" name="nama" class="form-control" maxlength="150" placeholder="Nama dimensi baru" required>
        <button type="submit" class="btn btn-primary">Tambah Dimensi</button>
      </form>
    </div>
  </div>
  @endif

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Master Ekstrakurikuler</h5></div>
    <div class="card-body">
      @if ($ekskul->isEmpty())
        <p class="text-muted">Belum ada ekstrakurikuler untuk sekolah terpilih.</p>
      @endif
      @if ($ekskul->isNotEmpty())
        <ul class="mb-3">
          @foreach ($ekskul as $e)
            <li>
              {{ $e->nama }}
              <form method="POST" action="{{ route('rapor.pengaturan.ekskul.destroy', $e->id) }}" class="form-konfirmasi-ajax d-inline" data-judul="Hapus Ekstrakurikuler" data-pesan="Hapus ekstrakurikuler ini?" data-tombol="Ya, Hapus" data-bahaya="1">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-1">hapus</button>
              </form>
            </li>
          @endforeach
        </ul>
      @endif
      <form method="POST" action="{{ route('rapor.pengaturan.ekskul.store') }}" class="d-flex gap-2 form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
        <input type="text" name="nama" class="form-control" maxlength="150" placeholder="mis. Pramuka" required>
        <button type="submit" class="btn btn-primary">Tambah</button>
      </form>
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    // Select2 + flatpickr — standar UI Fase 1 (myschool-standar-ui.md §5.3, §5.4)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $('.select2').length) {
        $('.select2').each(function () {
          $(this).select2({
            placeholder: '-- pilih --',
            dropdownParent: $(this).parent()
          });
        });
      }
      if (window.flatpickr) {
        document.querySelectorAll('.flatpickr-date').forEach(function (el) {
          flatpickr(el, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true
          });
        });
      }
    });
  </script>
@endsection
