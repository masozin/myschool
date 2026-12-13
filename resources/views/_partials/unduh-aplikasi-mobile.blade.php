{{-- Kartu unduhan aplikasi MySchool Mobile (Android).
     Dipakai di halaman login (sebelum masuk) dan dashboard.
     Tautan tombol: aset APK rilis terbaru bila terbaca dari
     GitHub, selain itu halaman rilis tetapnya. --}}
@php($rilisMobile = \App\Support\AplikasiMobile::rilisTerbaru())
<div class="card border shadow-none {{ $kelasKartu ?? '' }}">
  <div class="card-body">
    <div class="d-flex align-items-start gap-3">
      <span class="avatar avatar-md flex-shrink-0">
        <span class="avatar-initial rounded-3 bg-label-success text-success">
          <i class="ri ri-smartphone-line fs-4"></i>
        </span>
      </span>
      <div class="flex-grow-1 min-w-0">
        <h6 class="fw-bold mb-1">Aplikasi MySchool Mobile</h6>
        <p class="text-muted small mb-3">
          Absen guru dengan lokasi, presensi siswa, data siswa, dan jadwal
          pelajaran langsung dari HP Android.
          @if ($rilisMobile && $rilisMobile['versi'] !== '')
            <span class="badge bg-label-success rounded-pill ms-1">
              Versi {{ $rilisMobile['versi'] }}@if ($rilisMobile['ukuran_mb']) &bull; {{ number_format($rilisMobile['ukuran_mb'], 1, ',', '.') }} MB @endif
            </span>
          @endif
        </p>
        <a href="{{ $rilisMobile['url_unduh'] ?? \App\Support\AplikasiMobile::URL_RILIS }}"
          target="_blank" rel="noopener" class="btn btn-success btn-sm fw-semibold shadow-sm">
          <i class="ri ri-download-2-line me-1"></i> Unduh untuk Android
        </a>
        <ol class="text-muted small mt-3 mb-0 ps-3">
          <li>Unduh berkas APK-nya, lalu buka untuk memasang.</li>
          <li>Bila diminta, izinkan pemasangan dari sumber ini.</li>
          <li>Masuk dengan email/NIP dan kata sandi yang sama seperti di web.</li>
        </ol>
      </div>
    </div>
  </div>
</div>
