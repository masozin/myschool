{{--
  Helper escape global: SATU-satunya cara teks pengguna (nama
  siswa/PTK/mapel/rombel/sekolah, keterangan, label, pesan server)
  masuk ke innerHTML, atribut berkutip, atau html: SweetAlert.
  Meng-escape & < > " ' sehingga aman di isi elemen maupun di
  dalam atribut "..." / '...'. Dimuat sebelum page-script di
  semua layout (scripts, scriptsFront, layout web sekolah).

  Sekalian: cadangan avatar inisial untuk <img data-avatar-inisial>
  yang fotonya gagal dimuat — menggantikan onerror inline yang
  dulu menyisipkan inisial mentah ke string JavaScript. Inisial
  dipasang lewat textContent, jadi nama berawalan "<" pun tampil
  sebagai teks.
--}}
<script>
  window.escHtml = function (teks) {
    return String(teks ?? '').replace(/[&<>"']/g, function (c) {
      return {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
      }[c];
    });
  };

  (function () {
    function gantiAvatar(img) {
      var span = document.createElement('span');
      span.className = img.getAttribute('data-avatar-kelas') || '';
      span.style.cssText = img.getAttribute('data-avatar-gaya') || '';
      span.textContent = img.getAttribute('data-avatar-inisial') || '';
      img.replaceWith(span);
    }
    // Galat muat gambar tidak menggelembung: dengarkan fase capture.
    document.addEventListener('error', function (e) {
      var img = e.target;
      if (img && img.tagName === 'IMG' && img.hasAttribute('data-avatar-inisial')) {
        gantiAvatar(img);
      }
    }, true);
    // Gambar yang sudah gagal SEBELUM skrip ini jalan (mis. foto
    // guru di web sekolah, helper dimuat di akhir body).
    document.querySelectorAll('img[data-avatar-inisial]').forEach(function (img) {
      if (img.complete && img.naturalWidth === 0) gantiAvatar(img);
    });
  })();
</script>
