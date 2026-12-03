{{--
  Penanda proses untuk form POST biasa (bukan AJAX) — standar UI Fase 1
  (myschool-standar-ui.md §5.9). Form diberi class "form-proses": saat
  submit, tombol submit di dalamnya dinonaktifkan dan diberi spinner +
  teks "Memproses..." supaya pengguna tidak menekan dua kali pada proses
  berat (unggah berkas, Hitung, Terapkan Migrasi, simpan massal).
  Form AJAX (form-konfirmasi-ajax) TIDAK memakai ini — sudah ada Swal
  loading di partial konfirmasi-ajax.
--}}
<script>
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form.form-proses').forEach(function (form) {
      form.addEventListener('submit', function () {
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
          if (btn.disabled) {
            return;
          }
          btn.disabled = true;
          var putar = document.createElement('span');
          putar.className = 'spinner-border spinner-border-sm me-1';
          putar.setAttribute('role', 'status');
          putar.setAttribute('aria-hidden', 'true');
          var ikon = btn.querySelector('i');
          if (ikon) {
            ikon.replaceWith(putar);
          } else {
            btn.prepend(putar);
          }
          Array.prototype.slice.call(btn.childNodes).forEach(function (node) {
            if (node.nodeType === 3) {
              node.remove();
            }
          });
          btn.appendChild(document.createTextNode('Memproses...'));
        });
      });
    });
  });
</script>
