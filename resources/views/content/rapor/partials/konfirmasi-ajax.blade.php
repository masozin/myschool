{{--
  Modal konfirmasi AJAX bersama untuk modul rapor
  (perintah pemilik 2026-12-03: ganti confirm() bawaan browser).

  Pakai: form diberi class "form-konfirmasi-ajax" dan atribut
  data-judul, data-pesan, data-tombol, data-bahaya="1" (opsional,
  tombol jadi merah). Saat form dikirim, modal menanyakan dulu;
  bila disetujui, form dikirim via fetch (AJAX) TANPA memuat ulang
  halaman, lalu pesan hasil dari server (flash sukses / error,
  mis. rincian penolakan Finalisasi) ditampilkan DI DALAM modal.
  Sesudah sukses, halaman dimuat ulang agar keadaan terbaru tampil.
--}}
<div class="modal fade" id="modalKonfirmasiAjax" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title" id="mka-judul">Konfirmasi</h5>
        <button type="button" class="btn-close" id="mka-silang" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body text-center pt-2">
        <div class="mb-3" id="mka-ikon-tanya">
          <span class="badge bg-label-warning rounded-circle p-3"><i class="icon-base ri ri-question-line fs-3"></i></span>
        </div>
        <div class="mb-3 d-none" id="mka-ikon-proses">
          <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Memproses...</span></div>
        </div>
        <div class="mb-3 d-none" id="mka-ikon-hasil"></div>
        <p class="mb-0" id="mka-pesan" style="white-space: pre-line;">Lanjutkan?</p>
      </div>
      <div class="modal-footer border-0 justify-content-center pt-0">
        <button type="button" class="btn btn-label-secondary" id="mka-batal" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="mka-ya">Ya, Lanjutkan</button>
        <button type="button" class="btn btn-primary d-none" id="mka-selesai" data-bs-dismiss="modal">Selesai</button>
      </div>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('modalKonfirmasiAjax');
    if (!modalEl || typeof bootstrap === 'undefined') return;
    var modal = new bootstrap.Modal(modalEl);
    var elJudul = document.getElementById('mka-judul');
    var elPesan = document.getElementById('mka-pesan');
    var elIkonTanya = document.getElementById('mka-ikon-tanya');
    var elIkonProses = document.getElementById('mka-ikon-proses');
    var elIkonHasil = document.getElementById('mka-ikon-hasil');
    var btnBatal = document.getElementById('mka-batal');
    var btnYa = document.getElementById('mka-ya');
    var btnSelesai = document.getElementById('mka-selesai');
    var btnSilang = document.getElementById('mka-silang');
    var formAktif = null;
    var suksesTerjadi = false;

    function tampil(tahap) {
      elIkonTanya.classList.toggle('d-none', tahap !== 'tanya');
      elIkonProses.classList.toggle('d-none', tahap !== 'proses');
      elIkonHasil.classList.toggle('d-none', tahap !== 'hasil');
      btnBatal.classList.toggle('d-none', tahap !== 'tanya');
      btnYa.classList.toggle('d-none', tahap !== 'tanya');
      btnSelesai.classList.toggle('d-none', tahap !== 'hasil');
      btnSilang.classList.toggle('d-none', tahap === 'proses');
    }

    document.addEventListener('submit', function (e) {
      var form = e.target.closest ? e.target.closest('form.form-konfirmasi-ajax') : null;
      if (!form) return;
      e.preventDefault();
      formAktif = form;
      suksesTerjadi = false;
      elJudul.textContent = form.getAttribute('data-judul') || 'Konfirmasi';
      elPesan.textContent = form.getAttribute('data-pesan') || 'Lanjutkan?';
      btnYa.textContent = form.getAttribute('data-tombol') || 'Ya, Lanjutkan';
      btnYa.className = 'btn ' + (form.getAttribute('data-bahaya') === '1' ? 'btn-danger' : 'btn-primary');
      tampil('tanya');
      modal.show();
    });

    btnYa.addEventListener('click', function () {
      if (!formAktif) return;
      tampil('proses');
      elPesan.textContent = 'Memproses...';
      fetch(formAktif.action, {
        method: 'POST',
        body: new FormData(formAktif),
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      }).then(function (resp) {
        return resp.text();
      }).then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var elError = doc.querySelector('.alert-danger');
        var elSukses = doc.querySelector('.alert-success');
        if (elError && elError.textContent.trim()) {
          elIkonHasil.innerHTML = '<span class="badge bg-label-danger rounded-circle p-3"><i class="icon-base ri ri-close-line fs-3"></i></span>';
          elJudul.textContent = 'Belum Bisa Dilanjutkan';
          elPesan.textContent = elError.textContent.trim();
          btnSelesai.textContent = 'Tutup';
          btnSelesai.className = 'btn btn-label-secondary';
        } else {
          suksesTerjadi = true;
          elIkonHasil.innerHTML = '<span class="badge bg-label-success rounded-circle p-3"><i class="icon-base ri ri-check-line fs-3"></i></span>';
          elJudul.textContent = 'Berhasil';
          elPesan.textContent = (elSukses && elSukses.textContent.trim()) ? elSukses.textContent.trim() : 'Berhasil disimpan.';
          btnSelesai.textContent = 'Selesai';
          btnSelesai.className = 'btn btn-primary';
        }
        tampil('hasil');
      }).catch(function () {
        elIkonHasil.innerHTML = '<span class="badge bg-label-danger rounded-circle p-3"><i class="icon-base ri ri-close-line fs-3"></i></span>';
        elJudul.textContent = 'Belum Bisa Dilanjutkan';
        elPesan.textContent = 'Gagal menghubungi server. Periksa koneksi lalu coba lagi.';
        btnSelesai.textContent = 'Tutup';
        btnSelesai.className = 'btn btn-label-secondary';
        tampil('hasil');
      });
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
      if (suksesTerjadi) location.reload();
    });
  });
</script>
