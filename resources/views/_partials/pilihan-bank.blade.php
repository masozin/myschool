{{-- Pilihan nama bank: dropdown daftar bank Indonesia
     (App\Support\DaftarBank) dengan pilihan "Bank lain"
     untuk ketik bebas. Isian teks tersembunyi di bawah
     dropdown memegang nilai sebenarnya dan nama field
     formulirnya, jadi pengiriman formulir dan pembacaan
     nilai lewat JavaScript tidak berubah. Nilai lama
     yang tidak ada di daftar tampil sebagai "Bank lain"
     dengan teksnya utuh, tidak hilang saat dibuka.
     Parameter: id, label, nilai, nama (boleh kosong
     untuk isian yang dibaca JavaScript saja). --}}
<div class="pilihan-bank" data-pilihan-bank="{{ $id }}">
  <div class="form-floating form-floating-outline">
    <select class="form-select pilihan-bank-select" id="{{ $id }}-pilihan"
      data-bank-target="{{ $id }}" aria-label="{{ $label }}">
      <option value="">— Pilih bank —</option>
      @foreach (\App\Support\DaftarBank::kelompok() as $kelompokBank => $daftarBank)
        <optgroup label="{{ $kelompokBank }}">
          @foreach ($daftarBank as $namaBankPilihan)
            <option value="{{ $namaBankPilihan }}"
              @selected(\App\Support\DaftarBank::cocok($nilai ?? '') === $namaBankPilihan)>{{ $namaBankPilihan }}</option>
          @endforeach
        </optgroup>
      @endforeach
      <option value="__lainnya__"
        @selected(trim((string) ($nilai ?? '')) !== '' && \App\Support\DaftarBank::cocok($nilai ?? '') === null)>Bank lain (ketik sendiri)</option>
    </select>
    <label for="{{ $id }}-pilihan">{{ $label }}</label>
  </div>
  <div class="mt-2 @if (trim((string) ($nilai ?? '')) === '' || \App\Support\DaftarBank::cocok($nilai ?? '') !== null) d-none @endif"
    id="{{ $id }}-lainnya-wadah">
    <input type="text" class="form-control" id="{{ $id }}"
      @if (!empty($nama)) name="{{ $nama }}" @endif
      maxlength="100" autocomplete="off" placeholder="Nama bank lain"
      value="{{ $nilai ?? '' }}">
  </div>
</div>
<script>
  (function() {
    if (window.__pilihanBankSiap) return;
    window.__pilihanBankSiap = true;

    // Samakan nama bank untuk mencocokkan nilai lama
    // dengan daftar: huruf kecil, awalan PT/Bank/BPD
    // dibuang, nama panjang yang umum dipetakan ke
    // singkatannya. Jadi "bri" dan "Bank Rakyat
    // Indonesia" memilih BRI, "BPD Sumsel Babel"
    // memilih Bank Sumsel Babel.
    function samakan(nama) {
      var s = String(nama || '').toLowerCase()
        .replace(/[^a-z0-9 ]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/^pt /, '')
        .replace(/^bank /, '')
        .replace(/^bpd /, '');
      var peta = {
        'rakyat indonesia': 'bri',
        'negara indonesia': 'bni',
        'central asia': 'bca',
        'tabungan negara': 'btn',
        'syariah indonesia': 'bsi',
        'sumsel babel': 'sumselbabel',
        'sumatera selatan dan bangka belitung': 'sumselbabel',
        'sumsel dan babel': 'sumselbabel',
        'pembangunan daerah jawa barat dan banten': 'bjb',
        'jawa barat dan banten': 'bjb',
        'pembangunan daerah jawa tengah': 'jateng',
        'pembangunan daerah jawa timur': 'jatim',
        'pembangunan daerah di yogyakarta': 'diy',
        'daerah istimewa yogyakarta': 'diy',
        'pembangunan daerah bali': 'bali',
        'sumatera utara': 'sumut',
        'sumatera barat': 'nagari',
        'riau kepulauan riau': 'riaukeprisyariah',
        'riau kepri': 'riaukeprisyariah',
        'kalimantan barat': 'kalbar',
        'kalimantan tengah': 'kalteng',
        'kalimantan selatan': 'kalsel',
        'kalimantan timur dan utara': 'kaltimtara',
        'sulawesi utara dan gorontalo': 'sulutgo',
        'sulawesi tengah': 'sulteng',
        'sulawesi selatan dan barat': 'sulselbar',
        'sulawesi tenggara': 'sultra',
        'nusa tenggara barat': 'ntbsyariah',
        'nusa tenggara timur': 'ntt',
        'maluku dan maluku utara': 'malukumalut'
      };
      return peta[s] || s.replace(/ /g, '');
    }

    function pilihanCocok(select, nilai) {
      var kunci = samakan(nilai);
      if (!kunci) return '';
      for (var i = 0; i < select.options.length; i++) {
        var opsi = select.options[i];
        if (opsi.value && opsi.value !== '__lainnya__' &&
          samakan(opsi.value) === kunci) {
          return opsi.value;
        }
      }
      return null;
    }

    function segarkanTampilan(select) {
      var wadah = document.getElementById(
        select.getAttribute('data-bank-target') + '-lainnya-wadah');
      if (wadah) {
        wadah.classList.toggle('d-none', select.value !== '__lainnya__');
      }
      if (window.jQuery && window.jQuery.fn && window.jQuery.fn.select2 &&
        window.jQuery(select).hasClass('select2-hidden-accessible')) {
        window.jQuery(select).trigger('change.select2');
      }
    }

    // Samakan dropdown dengan nilai isian teksnya.
    // Dipanggil saat halaman dibuka dan sesudah kode
    // lain mengisi nilai bank lewat JavaScript, mis.
    // formulir penerima yang memilih penerima tersimpan.
    window.sinkronPilihanBank = function(id) {
      var teks = document.getElementById(id);
      var select = document.getElementById(id + '-pilihan');
      if (!teks || !select) return;
      var nilai = teks.value.trim();
      if (!nilai) {
        select.value = '';
      } else {
        var cocok = pilihanCocok(select, nilai);
        if (cocok) {
          select.value = cocok;
          teks.value = cocok;
        } else {
          select.value = '__lainnya__';
        }
      }
      segarkanTampilan(select);
    };

    function pasang(select) {
      if (select.dataset.bankTerpasang) return;
      select.dataset.bankTerpasang = '1';
      var id = select.getAttribute('data-bank-target');
      var teks = document.getElementById(id);
      // Select2 memicu change lewat jQuery, dan
      // pendengar native addEventListener tidak
      // menangkapnya — isian teks tersembunyi yang
      // dikirim formulir jadi tidak pernah terisi dan
      // nama bank hilang saat disimpan. Pasang lewat
      // jQuery bila ada; native hanya cadangan bila
      // jQuery belum termuat (dropdown tampil biasa).
      var saatBerubah = function() {
        if (!teks) return;
        if (select.value === '__lainnya__') {
          // Beralih dari bank terdaftar ke ketik bebas:
          // kosongkan teksnya agar tidak menyimpan nama
          // bank yang baru saja ditinggalkan. Nilai lama
          // di luar daftar tidak dikosongkan karena
          // pilihan cocoknya memang tidak ada.
          if (pilihanCocok(select, teks.value)) teks.value = '';
          segarkanTampilan(select);
          teks.focus();
        } else {
          teks.value = select.value;
          segarkanTampilan(select);
        }
        teks.dispatchEvent(new Event('input', { bubbles: true }));
        teks.dispatchEvent(new Event('change', { bubbles: true }));
      };
      if (window.jQuery) {
        window.jQuery(select).on('change', saatBerubah);
      } else {
        select.addEventListener('change', saatBerubah);
      }
      // Nilai tersimpan dipasang ke dropdown SEBELUM
      // Select2 diinisialisasi, agar tampilan Select2
      // langsung membaca pilihan yang benar.
      window.sinkronPilihanBank(id);
      if (window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
        var modal = select.closest ? select.closest('.modal') : null;
        window.jQuery(select).select2({
          placeholder: '— Pilih bank —',
          allowClear: true,
          width: '100%',
          dropdownParent: modal ? window.jQuery(modal) : window.jQuery(document.body)
        });
        // Wadah Select2 membawa kelas "select2" polos.
        // Skrip halaman yang menginisialisasi $('.select2')
        // sesudahnya akan ikut menangkap wadah ini dan
        // menginisialisasi ulang wadahnya (tanpa opsi),
        // sehingga daftar bank tampil kosong "No results
        // found" dengan placeholder halaman. Lepas kelas
        // polosnya; gaya tema memakai .select2-container.
        window.jQuery(select).next('.select2-container').removeClass('select2');
      }
      window.sinkronPilihanBank(id);
    }

    function pasangSemua() {
      document.querySelectorAll('.pilihan-bank-select').forEach(pasang);
    }

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', pasangSemua);
    } else {
      pasangSemua();
    }
  })();
</script>
