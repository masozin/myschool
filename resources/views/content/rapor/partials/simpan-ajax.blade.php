{{--
  Simpan AJAX bersama modul rapor (gelombang AJAX 2026-12-12):
  form class "form-simpan-ajax" dikirim fetch tanpa muat ulang;
  sukses -> Notyf (atau SweetAlert bila Notyf tidak dimuat),
  gagal -> SweetAlert berisi pesan server. Form dengan
  data-muat-ulang="1" memuat ulang halaman sesudah sukses
  (keadaan tampil berubah, mis. bobot/konversi menghitung
  ulang nilai rapor). Halaman pemakai WAJIB memuat
  sweetalert2 + notyf di vendor-style/vendor-script.
--}}
<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof Swal === 'undefined') return;

    var notyf = null;
    if (typeof Notyf !== 'undefined') {
      notyf = new Notyf({
        duration: 3000,
        ripple: true,
        dismissible: true,
        position: { x: 'right', y: 'top' }
      });
    }

    document.addEventListener('submit', function (e) {
      var form = e.target.closest ? e.target.closest('form.form-simpan-ajax') : null;
      if (!form || e.defaultPrevented) return;
      e.preventDefault();

      var tombol = form.querySelector('[type="submit"]');
      if (tombol) tombol.disabled = true;

      fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      }).then(function (resp) {
        return resp.text().then(function (teks) {
          var data = null;
          try { data = JSON.parse(teks); } catch (err) { data = null; }
          return { status: resp.status, data: data, html: teks };
        });
      }).then(function (hasil) {
        if (tombol) tombol.disabled = false;
        var pesan = null;
        var ok = false;
        if (hasil.data && typeof hasil.data.ok !== 'undefined') {
          ok = !!hasil.data.ok;
          pesan = hasil.data.message;
        } else if (hasil.data && hasil.data.errors) {
          ok = false;
          pesan = Object.values(hasil.data.errors).flat().join(' ');
        } else {
          // Penjaga lama yang masih redirect: baca pita pesan
          // dari halaman hasil, sama seperti konfirmasi-ajax.
          var doc = new DOMParser().parseFromString(hasil.html, 'text/html');
          var elError = doc.querySelector('.alert-danger');
          var elSukses = doc.querySelector('.alert-success');
          if (elError && elError.textContent.trim()) {
            pesan = elError.textContent.trim();
          } else {
            ok = hasil.status < 400;
            pesan = (elSukses && elSukses.textContent.trim())
              ? elSukses.textContent.trim() : 'Berhasil disimpan.';
          }
        }
        if (!ok) {
          Swal.fire({
            icon: 'error',
            title: 'Belum Bisa Disimpan',
            text: pesan || 'Terjadi gangguan. Coba lagi.',
            customClass: { confirmButton: 'btn btn-primary' },
            buttonsStyling: false
          });
          return;
        }
        var modalEl = form.closest('.modal');
        if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
          var inst = bootstrap.Modal.getInstance(modalEl);
          if (inst) inst.hide();
        }
        if (notyf) {
          notyf.success(pesan || 'Berhasil disimpan.');
        } else {
          Swal.fire({ icon: 'success', title: 'Berhasil', text: pesan || 'Berhasil disimpan.' });
        }
        if (form.getAttribute('data-muat-ulang') === '1') {
          setTimeout(function () { location.reload(); }, 1200);
        }
      }).catch(function () {
        if (tombol) tombol.disabled = false;
        Swal.fire({
          icon: 'error',
          title: 'Belum Bisa Disimpan',
          text: 'Gagal menghubungi server. Periksa koneksi lalu coba lagi.',
          customClass: { confirmButton: 'btn btn-primary' },
          buttonsStyling: false
        });
      });
    });
  });
</script>
