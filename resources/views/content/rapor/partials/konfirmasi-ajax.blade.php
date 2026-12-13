{{--
  Konfirmasi AJAX bersama untuk modul rapor
  (perintah pemilik 2026-12-03: tampilan konsisten mengikuti
  standar template — SweetAlert2 + Notyf).

  Standar umpan balik modul rapor:
  - Konfirmasi & pesan penting/error  -> SweetAlert2 (modal)
  - Hasil sukses                     -> Notyf (toast pojok kanan atas),
    kecuali hasil yang di-flash sebagai pesan_dialog (mis.
    Finalisasi/Buka): dialog SweetAlert yang harus ditekan OK
  - Kirim form                       -> AJAX (fetch), tanpa muat ulang
    halaman untuk bertanya; sesudah sukses halaman dimuat ulang
    sekali agar keadaan terbaru tampil.

  Pakai: form diberi class "form-konfirmasi-ajax" dan atribut
  data-judul, data-pesan (atau data-pesan-html untuk isi
  berformat), data-tombol, data-bahaya="1" (opsional,
  tombol konfirmasi jadi merah), data-tanpa-lanjut="1"
  (opsional: dialog pemberitahuan saja, tanpa tombol lanjut
  dan form tidak dikirim — mis. Finalisasi yang terhalang
  mapel belum dikirim guru). Halaman yang memakai partial ini
  WAJIB memuat section vendor-style/vendor-script berisi
  sweetalert2 + notyf (lihat pola @vite di bawah).
--}}
<script>
  document.addEventListener('DOMContentLoaded', function () {
    // SweetAlert gagal termuat: konfirmasi TIDAK boleh dilewati
    // diam-diam — jatuh ke dialog bawaan peramban.
    if (typeof Swal === 'undefined') {
      var elDialogAwal = document.getElementById('pesan-dialog');
      if (elDialogAwal) {
        window.alert((elDialogAwal.getAttribute('data-judul') || 'Pemberitahuan') + '\n\n' + elDialogAwal.textContent.trim());
      }
      document.addEventListener('submit', function (e) {
        var form = e.target.closest ? e.target.closest('form.form-konfirmasi-ajax') : null;
        if (!form) return;
        var teks = (form.getAttribute('data-pesan-html') || form.getAttribute('data-pesan') || 'Lanjutkan?')
          .replace(/<[^>]*>/g, ' ');
        if (form.getAttribute('data-tanpa-lanjut') === '1') {
          e.preventDefault();
          window.alert(teks);
        } else if (!window.confirm(teks)) e.preventDefault();
      });
      return;
    }

    var notyf = null;
    if (typeof Notyf !== 'undefined') {
      notyf = new Notyf({
        duration: 3000,
        ripple: true,
        dismissible: true,
        position: { x: 'right', y: 'top' }
      });
    }

    // Dialog hasil (pesan_dialog dari server): harus ditekan OK,
    // tidak hilang sendiri seperti toast. sesudahTutup opsional.
    function tampilDialogHasil(el, sesudahTutup) {
      Swal.fire({
        icon: el.getAttribute('data-ikon') || 'success',
        title: el.getAttribute('data-judul') || 'Berhasil',
        html: el.innerHTML,
        confirmButtonText: 'OK',
        allowOutsideClick: false,
        allowEscapeKey: false,
        customClass: { confirmButton: 'btn btn-primary' },
        buttonsStyling: false
      }).then(function () {
        if (sesudahTutup) sesudahTutup();
      });
    }

    // Hasil dari kiriman non-AJAX (halaman baru dimuat): tampilkan
    // dialognya sekali; halaman sudah segar, tanpa muat ulang.
    var elDialogMuat = document.getElementById('pesan-dialog');
    if (elDialogMuat) tampilDialogHasil(elDialogMuat, null);

    document.addEventListener('submit', function (e) {
      var form = e.target.closest ? e.target.closest('form.form-konfirmasi-ajax') : null;
      if (!form) return;
      e.preventDefault();

      var judul = form.getAttribute('data-judul') || 'Konfirmasi';
      var pesan = form.getAttribute('data-pesan') || 'Lanjutkan?';
      var pesanHtml = form.getAttribute('data-pesan-html');
      var tombol = form.getAttribute('data-tombol') || 'Ya, Lanjutkan';
      var bahaya = form.getAttribute('data-bahaya') === '1';
      var tanpaLanjut = form.getAttribute('data-tanpa-lanjut') === '1';

      var opsi = {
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
      };
      if (pesanHtml) {
        delete opsi.text;
        opsi.html = pesanHtml;
      }
      if (tanpaLanjut) {
        opsi.showCancelButton = false;
        opsi.confirmButtonText = 'Mengerti';
        opsi.customClass = { confirmButton: 'btn btn-primary' };
      }
      Swal.fire(opsi).then(function (hasil) {
        if (tanpaLanjut || !hasil.isConfirmed) return;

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
          var elDialog = doc.querySelector('#pesan-dialog');
          if (elDialog) {
            var ikonDialog = elDialog.getAttribute('data-ikon') || 'success';
            tampilDialogHasil(elDialog, ikonDialog === 'success'
              ? function () { location.reload(); } : null);
            return;
          }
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
