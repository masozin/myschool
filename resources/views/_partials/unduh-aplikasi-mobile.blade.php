{{-- Kartu unduhan aplikasi MySchool Mobile (Android).
     Dashboard: kartu lengkap. Login: mode 'ringkas' — tampilan
     kecil yang membuka modal berisi kartu lengkap yang sama.
     Tautan tombol: aset APK rilis terbaru bila terbaca dari
     GitHub, selain itu halaman rilis tetapnya. --}}
@php($rilisMobile = \App\Support\AplikasiMobile::rilisTerbaru())
@php($modeMobile = $mode ?? 'lengkap')
@php($kelasKartuMobile = $modeMobile === 'ringkas' ? '' : ($kelasKartu ?? ''))
@php($urlUnduhMobile = $rilisMobile['url_unduh'] ?? \App\Support\AplikasiMobile::URL_RILIS)
@php($qrUnduhMobile = \App\Support\AplikasiMobile::qrUnduh($urlUnduhMobile))
@php($namaBerkasMobile = basename((string) parse_url($urlUnduhMobile, PHP_URL_PATH)))
<style>
  .kartu-aplikasi-mobile {
    position: relative;
    overflow: hidden;
    border: 0;
    border-radius: 1rem;
    color: #fff;
    background: linear-gradient(135deg, #696cff 0%, #5a4fcf 45%, #28c76f 130%);
    box-shadow: 0 0.75rem 1.5rem rgba(105, 108, 255, 0.35);
  }
  .kartu-aplikasi-mobile::before,
  .kartu-aplikasi-mobile::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.12);
    pointer-events: none;
  }
  .kartu-aplikasi-mobile::before {
    width: 220px; height: 220px;
    top: -110px; right: -60px;
  }
  .kartu-aplikasi-mobile::after {
    width: 140px; height: 140px;
    bottom: -80px; left: 12%;
    background: rgba(255, 255, 255, 0.08);
  }
  .kartu-aplikasi-mobile .isi { position: relative; z-index: 1; }
  .kartu-aplikasi-mobile .ubin-ikon {
    width: 64px; height: 64px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 1.1rem;
    font-size: 2rem; color: #fff;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.35);
    backdrop-filter: blur(4px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.35);
  }
  .kartu-aplikasi-mobile .lencana-versi {
    background: rgba(255, 255, 255, 0.22);
    border: 1px solid rgba(255, 255, 255, 0.35);
    color: #fff;
    font-weight: 600;
  }
  .kartu-aplikasi-mobile .fitur {
    display: inline-flex; align-items: center; gap: 0.35rem;
    padding: 0.3rem 0.7rem;
    border-radius: 999px;
    font-size: 0.78rem; font-weight: 600;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.25);
    color: #fff;
    white-space: nowrap;
  }
  .kartu-aplikasi-mobile .btn-unduh {
    background: #fff;
    color: #4b3fb8;
    border: 0;
    font-weight: 700;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.22);
  }
  .kartu-aplikasi-mobile .btn-unduh:hover,
  .kartu-aplikasi-mobile .btn-unduh:focus {
    background: #f2f1ff;
    color: #3d3296;
  }
  .kartu-aplikasi-mobile .langkah {
    display: flex; flex-wrap: wrap; gap: 0.4rem 1.1rem;
    margin: 0; padding: 0; list-style: none;
    font-size: 0.8rem; color: rgba(255, 255, 255, 0.88);
  }
  .kartu-aplikasi-mobile .langkah li {
    display: inline-flex; align-items: center; gap: 0.45rem;
  }
  .kartu-aplikasi-mobile .nomor {
    width: 20px; height: 20px; flex-shrink: 0;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 50%;
    font-size: 0.72rem; font-weight: 700;
    background: rgba(255, 255, 255, 0.25);
    border: 1px solid rgba(255, 255, 255, 0.4);
    color: #fff;
  }
  /* Tampilan kecil di login: satu baris, membuka modal info lengkap. */
  .kartu-aplikasi-mobile-ringkas {
    display: block; width: 100%;
    font: inherit;
    padding: 0.7rem 0.9rem;
    border-radius: 0.85rem;
    text-align: left; cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .kartu-aplikasi-mobile-ringkas:hover,
  .kartu-aplikasi-mobile-ringkas:focus-visible {
    transform: translateY(-1px);
    box-shadow: 0 0.9rem 1.6rem rgba(105, 108, 255, 0.42);
  }
  .kartu-aplikasi-mobile-ringkas .ubin-ikon {
    width: 44px; height: 44px;
    border-radius: 0.8rem;
  }
  .kartu-aplikasi-mobile-ringkas .judul-ringkas {
    display: block; font-weight: 700; line-height: 1.25;
  }
  .kartu-aplikasi-mobile-ringkas .keterangan-ringkas {
    display: block; font-size: 0.8rem; line-height: 1.3;
    color: rgba(255, 255, 255, 0.88);
  }
  /* Modal QR: muncul saat tombol Unduh diklik dari PC/laptop. */
  .modal-qr-unduh .kotak-qr {
    display: inline-block;
    padding: 0.9rem;
    border: 1px solid rgba(75, 63, 184, 0.18);
    border-radius: 1rem;
    background: #fff;
    box-shadow: 0 0.5rem 1.25rem rgba(75, 63, 184, 0.14);
  }
  .modal-qr-unduh .kotak-qr img {
    width: 220px; height: 220px; display: block;
    max-width: 70vw; max-height: 70vw;
  }
  .kartu-aplikasi-mobile-ringkas .tombol-lihat {
    display: inline-flex; align-items: center; gap: 0.15rem;
    padding: 0.32rem 0.7rem;
    border-radius: 999px;
    font-size: 0.8rem; font-weight: 700;
    background: #fff; color: #4b3fb8;
    white-space: nowrap;
  }
</style>
@if ($modeMobile === 'ringkas')
  <button type="button"
    class="kartu-aplikasi-mobile kartu-aplikasi-mobile-ringkas {{ $kelasKartu ?? '' }}"
    data-bs-toggle="modal" data-bs-target="#modalAplikasiMobile"
    aria-haspopup="dialog" title="Lihat info Aplikasi MySchool Mobile">
    <span class="isi d-flex align-items-center gap-3">
      <span class="ubin-ikon flex-shrink-0">
        @include('_partials.logo-myschool', ['ukuran' => 30, 'varian' => 'putih'])
      </span>
      <span class="flex-grow-1" style="min-width: 0;">
        <span class="judul-ringkas">Aplikasi MySchool Mobile</span>
        <span class="keterangan-ringkas">Absen, presensi &amp; jadwal dari HP Android</span>
      </span>
      <span class="tombol-lihat flex-shrink-0">Lihat <i class="ri ri-arrow-right-s-line"></i></span>
    </span>
  </button>

  <div class="modal fade" id="modalAplikasiMobile" tabindex="-1"
    aria-labelledby="modalAplikasiMobileJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content bg-transparent border-0 shadow-none">
        <div class="modal-body p-0 position-relative">
          <h2 class="visually-hidden" id="modalAplikasiMobileJudul">Aplikasi MySchool Mobile</h2>
          <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3"
            style="z-index: 3;" data-bs-dismiss="modal" aria-label="Tutup"></button>
@endif
<div class="card kartu-aplikasi-mobile {{ $kelasKartuMobile }}">
  <div class="card-body isi p-4">
    <div class="d-flex flex-wrap align-items-center gap-3">
      <span class="ubin-ikon flex-shrink-0">
        @include('_partials.logo-myschool', ['ukuran' => 44, 'varian' => 'putih'])
      </span>
      <div class="flex-grow-1" style="min-width: 220px;">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <h5 class="fw-bold mb-0 text-white">Aplikasi MySchool Mobile</h5>
          @if ($rilisMobile && $rilisMobile['versi'] !== '')
            <span class="badge rounded-pill lencana-versi">
              Versi {{ $rilisMobile['versi'] }}@if ($rilisMobile['ukuran_mb']) &bull; {{ number_format($rilisMobile['ukuran_mb'], 1, ',', '.') }} MB @endif
            </span>
          @endif
        </div>
        <p class="mb-0" style="color: rgba(255, 255, 255, 0.88);">
          Semua keperluan guru dalam genggaman, langsung dari HP Android.
        </p>
      </div>
      <a href="{{ $urlUnduhMobile }}"
        target="_blank" rel="noopener"
        class="btn btn-unduh btn-lg rounded-pill px-4 flex-shrink-0 js-unduh-mobile">
        <i class="ri ri-download-2-line me-1"></i> Unduh untuk Android
      </a>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
      <span class="fitur"><i class="ri ri-map-pin-line"></i> Absen guru dengan lokasi</span>
      <span class="fitur"><i class="ri ri-checkbox-circle-line"></i> Presensi siswa</span>
      <span class="fitur"><i class="ri ri-calendar-schedule-line"></i> Jadwal pelajaran</span>
      <span class="fitur"><i class="ri ri-fingerprint-line"></i> Kunci sidik jari</span>
    </div>

    <ol class="langkah mt-3">
      <li><span class="nomor">1</span> Unduh berkas APK-nya, lalu buka untuk memasang.</li>
      <li><span class="nomor">2</span> Bila diminta, izinkan pemasangan dari sumber ini.</li>
      <li><span class="nomor">3</span> Masuk dengan email/NIP dan kata sandi yang sama seperti di web.</li>
    </ol>
  </div>
</div>
@if ($modeMobile === 'ringkas')
        </div>
      </div>
    </div>
  </div>
@endif
@if ($qrUnduhMobile)
  {{-- Modal QR: dibuka klik Unduh dari PC/laptop, agar APK
       langsung terunduh di HP yang memindainya. Di HP tombol
       Unduh tetap mengunduh langsung tanpa modal ini. --}}
  <div class="modal fade modal-qr-unduh" id="modalQrUnduhMobile" tabindex="-1"
    aria-labelledby="modalQrUnduhMobileJudul" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0" style="border-radius: 1.1rem;">
        <div class="modal-body text-center p-4">
          <button type="button" class="btn-close position-absolute top-0 end-0 m-3"
            data-bs-dismiss="modal" aria-label="Tutup"></button>
          <span class="d-inline-flex align-items-center justify-content-center mb-2"
            style="width: 52px; height: 52px; border-radius: 0.9rem; font-size: 1.5rem; color: #4b3fb8; background: rgba(105, 108, 255, 0.12);">
            <i class="ri ri-qr-code-line"></i>
          </span>
          <h5 class="fw-bold mb-1" id="modalQrUnduhMobileJudul">Unduh Aplikasi MySchool Mobile</h5>
          <p class="text-muted mb-3">
            Pindai kode QR ini dengan kamera HP Anda, unduhan aplikasinya
            langsung mulai di HP tersebut.
          </p>
          <span class="kotak-qr">
            <img src="{{ $qrUnduhMobile }}" alt="Kode QR unduhan Aplikasi MySchool Mobile">
          </span>
          @if ($rilisMobile && $rilisMobile['versi'] !== '')
            <p class="small text-muted mt-3 mb-0">
              Versi {{ $rilisMobile['versi'] }}@if ($rilisMobile['ukuran_mb']) &bull; {{ number_format($rilisMobile['ukuran_mb'], 1, ',', '.') }} MB @endif
              @if (str_ends_with(strtolower($namaBerkasMobile), '.apk'))
                <br>{{ $namaBerkasMobile }}
              @endif
            </p>
          @endif
          <div class="d-grid gap-2 mt-4">
            <button type="button" class="btn btn-primary rounded-pill" data-bs-dismiss="modal">
              <i class="ri ri-smartphone-line me-1"></i> Sudah saya pindai
            </button>
            <a href="{{ $urlUnduhMobile }}" target="_blank" rel="noopener" class="small">
              Tetap unduh di PC ini
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
@endif
<script>
  // Klik Unduh dari PC/laptop membuka modal QR, dari HP
  // mengunduh langsung. Deteksi gabungan: user-agent mobile,
  // atau sentuh kasar + layar sempit (HP mode desktop tetap
  // terbaca HP, laptop layar sentuh yang lebar tetap PC).
  // Bila QR/modal/bootstrap tidak tersedia, klik dibiarkan
  // mengunduh langsung agar tidak buntu.
  (function () {
    function apakahHp() {
      var uaHp = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
      var sentuhKasar = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
      var lebar = Math.min(window.innerWidth || 9999, (window.screen && window.screen.width) || 9999);
      return uaHp || (sentuhKasar && lebar <= 1024);
    }
    document.querySelectorAll('.kartu-aplikasi-mobile .js-unduh-mobile').forEach(function (tombol) {
      tombol.addEventListener('click', function (peristiwa) {
        var modalQr = document.getElementById('modalQrUnduhMobile');
        if (apakahHp() || !modalQr || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
          return;
        }
        peristiwa.preventDefault();
        var tampilkanQr = function () {
          bootstrap.Modal.getOrCreateInstance(modalQr).show();
        };
        // Di login kartu berada di dalam modal info: tutup dulu
        // modal itu, baru tampilkan modal QR sesudahnya.
        var modalInduk = tombol.closest('.modal');
        var instansInduk = modalInduk ? bootstrap.Modal.getInstance(modalInduk) : null;
        if (instansInduk) {
          modalInduk.addEventListener('hidden.bs.modal', tampilkanQr, { once: true });
          instansInduk.hide();
        } else {
          tampilkanQr();
        }
      });
    });
  })();
</script>
