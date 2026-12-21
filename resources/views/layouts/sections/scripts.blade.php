<!-- BEGIN: Vendor JS-->

@include('layouts/sections/escape-helper')

@vite(['resources/assets/vendor/libs/jquery/jquery.js', 'resources/assets/vendor/libs/popper/popper.js', 'resources/assets/vendor/js/bootstrap.js', 'resources/assets/vendor/libs/node-waves/node-waves.js', 'resources/assets/vendor/libs/@algolia/autocomplete-js.js'])

@if ($configData['hasCustomizer'])
  @vite('resources/assets/vendor/libs/pickr/pickr.js')
@endif

<script>
  window.Auth = {
    // Mengambil semua role user (jika pakai Spatie) atau role tunggal
    roles: @json(auth()->user() ? auth()->user()->getRoleNames() : []),
    // Anda juga bisa menambah data lain yang sering dibutuhkan di JS
    id: {{ auth()->id() ?? 'null' }},
  };

  // Helper function global
  window.hasRole = (role) => window.Auth.roles.includes(role);

  window.Sekolah = @json($sekolahGlobal ?? []);
</script>

@vite(['resources/assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js', 'resources/assets/vendor/libs/hammer/hammer.js', 'resources/assets/vendor/js/menu.js'])

@yield('vendor-script')
<!-- END: Page Vendor JS-->

<!-- BEGIN: Theme JS-->
@vite(['resources/assets/js/main.js'])
<!-- END: Theme JS-->

<!-- Pricing Modal JS-->
@stack('pricing-script')
<!-- END: Pricing Modal JS-->

<!-- BEGIN: Page JS-->
@yield('page-script')
<!-- END: Page JS-->

<!-- app JS -->
@vite(['resources/js/app.js'])
<!-- END: app JS-->

@stack('modals')
@livewireScripts

<script>
  // Cegah roda tetikus mengubah nilai input angka saat halaman
  // digulir: bila elemen yang sedang fokus adalah input angka,
  // fokusnya dilepas begitu roda digerakkan — nilai tidak lagi
  // berubah tanpa disadari. Berlaku untuk semua halaman.
  document.addEventListener('wheel', function () {
    var aktif = document.activeElement;
    if (aktif && aktif.tagName === 'INPUT' && aktif.type === 'number') {
      aktif.blur();
    }
  }, { passive: true });
</script>

<script>
  // Penjaga sesi: selama ada halaman aplikasi yang terbuka
  // (termasuk halaman masuk), sesi diperpanjang berkala agar
  // tidak kedaluwarsa saat aplikasi lama dibiarkan — kedaluwarsa
  // itulah yang memunculkan Page Expired ketika pengguna
  // akhirnya menekan tombol Masuk/Keluar atau menyimpan.
  setInterval(function () {
    fetch('{{ route('sesi.ping') }}', { credentials: 'same-origin' }).catch(function () {});
  }, 15 * 60 * 1000);
</script>

<script>
  // Masker ketik untuk semua pemilih tanggal flatpickr yang tampil
  // dd/mm/yyyy: pengguna boleh mengetik angka saja (25122026) dan
  // garis miring disisipkan otomatis menjadi 25/12/2026 selagi
  // mengetik, sehingga isian lolos uraian flatpickr saat Enter atau
  // pindah kolom. Tanpa masker ini flatpickr hanya menerima ketikan
  // yang sudah bergaris miring persis. Berlaku untuk semua halaman,
  // termasuk pemilih yang dibuat belakangan (modal & baris dinamis).
  (function () {
    function pasangMasker(inst) {
      var alt = inst && inst.altInput;
      if (!alt || alt.dataset.maskerTanggal) return;
      if (!inst.config || inst.config.altFormat !== 'd/m/Y') return;
      alt.dataset.maskerTanggal = '1';
      alt.setAttribute('inputmode', 'numeric');
      alt.addEventListener('input', function () {
        var mentah = alt.value;
        var iso = mentah.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (iso) mentah = iso[3] + '/' + iso[2] + '/' + iso[1];
        var angka = mentah.replace(/\D/g, '').slice(0, 8);
        var hasil = angka;
        if (angka.length > 4) {
          hasil = angka.slice(0, 2) + '/' + angka.slice(2, 4) + '/' + angka.slice(4);
        } else if (angka.length > 2) {
          hasil = angka.slice(0, 2) + '/' + angka.slice(2);
        }
        if (alt.value !== hasil) alt.value = hasil;
      });
    }
    function sapu() {
      document.querySelectorAll('input.flatpickr-input').forEach(function (el) {
        if (el._flatpickr) pasangMasker(el._flatpickr);
      });
    }
    var terjadwal = false;
    function sapuTerjadwal() {
      if (terjadwal) return;
      terjadwal = true;
      setTimeout(function () {
        terjadwal = false;
        sapu();
      }, 100);
    }
    document.addEventListener('DOMContentLoaded', sapu);
    new MutationObserver(sapuTerjadwal).observe(document.documentElement, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['class']
    });
  })();
</script>
