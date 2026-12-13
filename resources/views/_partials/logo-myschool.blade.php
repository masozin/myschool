{{-- Logo MySchool pilihan pengguna (berkas logo-vektor.svg,
     bentuk path tidak diubah). Warna gradasi biru diikat ke warna utama
     tema --bs-primary (terang/tengah/gelap lewat color-mix) dan gradasi
     oranye ke --bs-warning, jadi ganti warna tema logo ikut berubah.
     Varian 'putih' untuk latar berwarna (kartu unduh aplikasi mobile).
     Pakai: @include('_partials.logo-myschool', ['ukuran' => 40])
            @include('_partials.logo-myschool', ['ukuran' => 44, 'varian' => 'putih']) --}}
@php($ukuranLogo = $ukuran ?? 34)
@php($tinggiLogo = round($ukuranLogo * 819 / 972))
@php($varianLogo = $varian ?? 'tema')
@php($idLogo = 'lg' . uniqid())
<svg width="{{ $ukuranLogo }}" height="{{ $tinggiLogo }}" viewBox="140 167 972 819" fill="none"
  xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Logo MySchool"
  @if ($varianLogo === 'putih')
    style="width:{{ $ukuranLogo }}px;height:auto;flex-shrink:0;--logo-utama:rgba(255,255,255,.92);--logo-cerah:#fff;--logo-gelap:rgba(255,255,255,.55);--logo-aksen:rgba(255,255,255,.85);--logo-aksen-terang:#fff;--logo-aksen-gelap:rgba(255,255,255,.6)"
  @else
    style="width:{{ $ukuranLogo }}px;height:auto;flex-shrink:0;--logo-utama:var(--bs-primary,#696cff);--logo-cerah:color-mix(in srgb,var(--bs-primary,#696cff) 45%,#38bdf8);--logo-gelap:color-mix(in srgb,var(--bs-primary,#696cff) 42%,#000);--logo-aksen:var(--bs-warning,#ff9f43);--logo-aksen-terang:color-mix(in srgb,var(--bs-warning,#ff9f43) 45%,#fde047);--logo-aksen-gelap:color-mix(in srgb,var(--bs-warning,#ff9f43) 70%,#c2410c)"
  @endif>
  <defs><linearGradient id="{{ $idLogo }}blue" x1="0" y1="0" x2="1" y2="1"><stop offset="0" style="stop-color:var(--logo-cerah)"/><stop offset="0.48" style="stop-color:var(--logo-utama)"/><stop offset="1" style="stop-color:var(--logo-gelap)"/></linearGradient><linearGradient id="{{ $idLogo }}orange" x1="0.1" y1="0" x2="0.85" y2="1"><stop offset="0" style="stop-color:var(--logo-aksen-terang)"/><stop offset="0.55" style="stop-color:var(--logo-aksen)"/><stop offset="1" style="stop-color:var(--logo-aksen-gelap)"/></linearGradient><linearGradient id="{{ $idLogo }}headblue" x1="0.15" y1="0" x2="0.9" y2="1"><stop offset="0" style="stop-color:var(--logo-cerah)"/><stop offset="1" style="stop-color:var(--logo-gelap)"/></linearGradient></defs>
  <path d="M 165,891 L 167,893 L 213,869 L 215,871 L 215,868 L 239,859 L 302,843 L 362,838 L 429,843 L 484,857 L 537,881 L 587,917 L 627,961 L 659,923 L 711,884 L 772,856 L 826,843 L 888,838 L 959,845 L 1008,857 L 1047,872 L 1085,892 L 1087,889 L 977,736 L 894,739 L 840,749 L 788,765 L 745,785 L 697,817 L 672,842 L 641,892 L 632,916 L 626,945 L 618,908 L 594,861 L 579,840 L 542,805 L 492,777 L 435,755 L 348,737 L 345,739 L 289,736 L 273,738 L 235,793 L 232,792 L 233,796 Z" fill="url(#{{ $idLogo }}blue)"/>
  <path d="M 266,496 L 267,499 L 295,502 L 335,512 L 407,544 L 455,576 L 509,626 L 549,678 L 548,683 L 550,681 L 578,729 L 608,802 L 622,853 L 662,715 L 669,674 L 666,630 L 657,608 L 641,584 L 599,550 L 540,516 L 490,496 L 445,485 L 393,479 L 358,479 L 309,485 Z" fill="url(#{{ $idLogo }}blue)"/>
  <path d="M 896,376 L 847,446 L 793,497 L 738,533 L 694,554 L 651,568 L 651,572 L 674,599 L 683,619 L 687,639 L 687,668 L 680,708 L 641,819 L 778,659 L 812,611 L 838,567 L 874,480 L 894,403 Z" fill="url(#{{ $idLogo }}orange)"/>
  <path d="M 595,361 L 565,381 L 556,392 L 545,416 L 542,449 L 549,479 L 579,515 L 595,523 L 632,529 L 659,525 L 687,509 L 710,479 L 718,451 L 718,432 L 712,408 L 698,386 L 684,372 L 659,359 L 641,355 L 618,355 Z" fill="url(#{{ $idLogo }}headblue)"/>
  <path d="M 924,192 L 921,192 L 907,235 L 883,265 L 857,280 L 819,291 L 865,306 L 885,319 L 905,343 L 922,390 L 934,354 L 955,323 L 988,302 L 1025,293 L 1023,289 L 1007,287 L 985,279 L 957,261 L 936,232 Z" fill="url(#{{ $idLogo }}orange)"/>
</svg>
