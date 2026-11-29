{{--
  Modal Dokumen Pembelian Barang — dibuka dari tombol
  dokumen di baris grup BKU berkategori barang. Nomor
  Pesanan & nomor BA Serah Terima diisi manual di sini
  (boleh kosong = bertitik di dokumen), lalu dokumen
  dicetak per jenis atau sebagai paket lewat rute
  kelola-bos.bku.dokumen-barang.
--}}
<div class="modal fade" id="modal-dokumen-barang" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-file-text-line me-2"></i>Dokumen Pembelian Barang</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">Nomor boleh dikosongkan — di dokumen tampil sebagai titik-titik untuk
          ditulis tangan.</p>
        <div class="mb-3">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" id="dokumen-nomor-pesanan" maxlength="80"
              placeholder="cth. 420/099/SDN01.TTR/2025">
            <label for="dokumen-nomor-pesanan">Nomor Surat Pesanan</label>
          </div>
        </div>
        <div class="mb-3">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" id="dokumen-nomor-bast" maxlength="80"
              placeholder="cth. 420/108/SDN01.TTR/2025">
            <label for="dokumen-nomor-bast">Nomor BA Serah Terima</label>
          </div>
        </div>
        <div class="d-grid gap-2">
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="pesanan">
            <i class="ri ri-mail-line me-1"></i>Surat Pesanan</a>
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="negosiasi">
            <i class="ri ri-discuss-line me-1"></i>Berita Acara Negosiasi</a>
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="bast">
            <i class="ri ri-handshake-line me-1"></i>Berita Acara Serah Terima</a>
          <a href="#" target="_blank" class="btn btn-primary" data-tautan-dokumen="paket">
            <i class="ri ri-file-copy-line me-1"></i>Paket Semua Dokumen</a>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  (function() {
    'use strict';

    var idGrup = null;
    var urlDasar = @json(url('/kelola-bos/bku/dokumen-barang'));
    var inpPesanan = document.getElementById('dokumen-nomor-pesanan');
    var inpBast = document.getElementById('dokumen-nomor-bast');

    function segarkanTautan() {
      var params = new URLSearchParams();
      if (inpPesanan.value.trim() !== '') params.set('nomor_pesanan', inpPesanan.value.trim());
      if (inpBast.value.trim() !== '') params.set('nomor_bast', inpBast.value.trim());
      var query = params.toString();
      document.querySelectorAll('[data-tautan-dokumen]').forEach(function(a) {
        a.href = urlDasar + '/' + idGrup + '/' + a.getAttribute('data-tautan-dokumen') +
          (query !== '' ? '?' + query : '');
      });
    }

    document.addEventListener('click', function(e) {
      var tombol = e.target.closest('[data-dokumen-barang]');
      if (!tombol) return;
      idGrup = tombol.getAttribute('data-id');
      inpPesanan.value = '';
      inpBast.value = '';
      segarkanTautan();
      bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-dokumen-barang')).show();
    });

    inpPesanan.addEventListener('input', segarkanTautan);
    inpBast.addEventListener('input', segarkanTautan);
  })();
</script>
