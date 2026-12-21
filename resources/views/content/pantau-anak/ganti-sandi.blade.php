@extends('layouts/layoutMaster')

@section('title', 'Ganti Kata Sandi')

@section('content')
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
      <div class="card">
        <div class="card-body">
          <div class="d-flex align-items-center gap-3 mb-3">
            <span class="bg-label-primary rounded p-2 d-inline-flex">
              <i class="icon-base ri ri-lock-line icon-28px"></i>
            </span>
            <div>
              <h4 class="mb-0">Ganti Kata Sandi</h4>
              <small class="text-body-secondary">Akun orang tua pantauan anak</small>
            </div>
          </div>

          @if ($wajib)
            <div class="alert alert-warning" role="alert">
              <i class="icon-base ri ri-error-warning-line me-1"></i>
              Ini kata sandi awal dari operator sekolah. Ganti dulu dengan
              kata sandi pilihan Anda sendiri, sesudah itu pantauan anak
              Anda terbuka. Kata sandi baru paling sedikit 8 huruf/angka.
            </div>
          @endif

          <form method="POST" action="{{ route('pantau-anak.ganti-sandi.simpan') }}">
            @csrf
            <div class="mb-3">
              <label class="form-label" for="kata-sandi-sekarang">Kata Sandi Sekarang</label>
              <input type="password" class="form-control" id="kata-sandi-sekarang"
                name="kata_sandi_sekarang" required autocomplete="current-password">
              @error('kata_sandi_sekarang')
                <div class="text-danger small mt-1">{{ $message }}</div>
              @enderror
            </div>
            <div class="mb-3">
              <label class="form-label" for="kata-sandi-baru">Kata Sandi Baru</label>
              <input type="password" class="form-control" id="kata-sandi-baru"
                name="kata_sandi_baru" required minlength="8" autocomplete="new-password">
              @error('kata_sandi_baru')
                <div class="text-danger small mt-1">{{ $message }}</div>
              @enderror
            </div>
            <div class="mb-4">
              <label class="form-label" for="kata-sandi-baru-ulang">Ulangi Kata Sandi Baru</label>
              <input type="password" class="form-control" id="kata-sandi-baru-ulang"
                name="kata_sandi_baru_confirmation" required minlength="8"
                autocomplete="new-password">
            </div>
            <div class="d-flex flex-wrap gap-2">
              <button type="submit" class="btn btn-primary">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan Kata Sandi Baru
              </button>
              @if (!$wajib)
                <a class="btn btn-outline-secondary" href="{{ route('pantau-anak.index') }}">
                  <i class="icon-base ri ri-arrow-left-line me-1"></i>Kembali ke Pantauan
                </a>
              @endif
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
@endsection
