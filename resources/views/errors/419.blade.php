@php
  $customizerHidden = 'customizer-hide';
  $configData = Helper::appClasses();
@endphp

@extends('layouts/layoutMaster')

@section('title', 'Sesi Berakhir')

@section('page-style')
  <!-- Page -->
  @vite(['resources/assets/vendor/scss/pages/page-misc.scss'])
@endsection


@section('content')
  <!-- Sesi Berakhir -->
  <div class="misc-wrapper">
    <h1 class="mb-2 mx-2" style="font-size: 6rem;line-height: 6rem;">419</h1>
    <h4 class="mb-2">Sesi Telah Berakhir ⏰</h4>
    <p class="mb-1 mx-2">Halaman ini dibiarkan terlalu lama, sehingga sesi Anda berakhir demi keamanan.</p>
    <p class="mb-6 mx-2 text-muted">Data yang sudah tersimpan tidak hilang. Silakan masuk kembali, lalu ulangi tindakan terakhir Anda.</p>
    <div class="d-flex justify-content-center mt-9">
      <img src="{{ asset('assets/img/illustrations/misc-error-object.png') }}" alt="sesi-berakhir"
        class="img-fluid misc-object d-none d-lg-inline-block" width="160" />
      <img src="{{ asset('assets/img/illustrations/misc-bg-' . $configData['theme'] . '.png') }}" alt="sesi-berakhir"
        class="misc-bg d-none d-lg-inline-block" data-app-light-img="illustrations/misc-bg-light.png"
        data-app-dark-img="illustrations/misc-bg-dark.png" />
      <div class="d-flex flex-column align-items-center">
        <img src="{{ asset('assets/img/illustrations/misc-error-illustration.png') }}" alt="sesi-berakhir"
          class="img-fluid z-1" width="190" />
        <div class="d-flex gap-2 my-10">
          <a href="{{ route('login') }}" class="btn btn-primary text-center">Masuk Kembali</a>
          <a href="{{ url('/') }}" class="btn btn-outline-secondary text-center">Ke Halaman Utama</a>
        </div>
      </div>
    </div>
  </div>
  <!-- /Sesi Berakhir -->
@endsection
