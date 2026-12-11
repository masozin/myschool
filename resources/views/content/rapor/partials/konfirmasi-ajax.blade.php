{{--
  Konfirmasi AJAX bersama untuk modul rapor
  (perintah pemilik 2026-12-03: tampilan konsisten mengikuti
  standar template — SweetAlert2 + Notyf).

  Standar umpan balik modul rapor:
  - Konfirmasi & pesan penting/error  -> SweetAlert2 (modal)
  - Hasil sukses                     -> Notyf (toast pojok kanan atas)
  - Kirim form                       -> AJAX (fetch), tanpa muat ulang
    halaman untuk bertanya; sesudah sukses halaman dimuat ulang
    sekali agar keadaan terbaru tampil.

  Pakai: form diberi class "form-konfirmasi-ajax" dan atribut
  data-judul, data-pesan, data-tombol, data-bahaya="1" (opsional,
  tombol konfirmasi jadi merah). Halaman yang memakai partial ini
  WAJIB memuat section vendor-style/vendor-script berisi
  sweetalert2 + notyf (lihat pola @vite di bawah).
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
      var form = e.target.closest ? e.target.closest('form.form-konfirmasi-ajax') : null;
      if (!form) return;
      e.preventDefault();

      var judul = form.getAttribute('data-judul') || 'Konfirmasi';
      var pesan = form.getAttribute('data-pesan') || 'Lanjutkan?';
      var tombol = form.getAttribute('data-tombol') || 'Ya, Lanjutkan';
      var bahaya = form.getAttribute('data-bahaya') === '1';

      Swal.fire({
        title: judul,
        text: pesan,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: tombol,
        cancelButtonText: 'Batal',
        customClass: {
          confirmButton: bahaya ? 'btn btn-danger me-3' : 'btn btn-primary me-3',
          cancelButton: 'btn btn-outline-secondary'
        },
        buttonsStyling: false
      }).then(function (hasil) {
        if (!hasil.isConfirmed) return;

        Swal.fire({
          title: 'Memproses...',
          allowOutsideClick: false,
          allowEscapeKey: false,
          didOpen: function () { Swal.showLoading(); }
        });

        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin'
        }).then(function (resp) {
          return resp.text();
        }).then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var elError = doc.querySelector('.alert-danger');
          var elSukses = doc.querySelector('.alert-success');
          if (elError && elError.textContent.trim()) {
            Swal.fire({
              icon: 'error',
              title: 'Belum Bisa Dilanjutkan',
              text: elError.textContent.trim(),
              customClass: { confirmButton: 'btn btn-primary' },
              buttonsStyling: false
            });
          } else {
            var teks = (elSukses && elSukses.textContent.trim()) ? elSukses.textContent.trim() : 'Berhasil disimpan.';
            Swal.close();
            if (notyf) {
              notyf.success(teks);
            }
            setTimeout(function () { location.reload(); }, 1400);
          }
        }).catch(function () {
          Swal.fire({
            icon: 'error',
            title: 'Belum Bisa Dilanjutkan',
            text: 'Gagal menghubungi server. Periksa koneksi lalu coba lagi.',
            customClass: { confirmButton: 'btn btn-primary' },
            buttonsStyling: false
          });
        });
      });
    });
  });
</script>
