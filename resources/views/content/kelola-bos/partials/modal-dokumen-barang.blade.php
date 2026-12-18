{{--
  Modal Dokumen Pembelian Barang — dibuka dari tombol
  dokumen di baris grup BKU berkategori barang.
  Nomor Pesanan & nomor BA Serah Terima bisa:
  - diisi manual (boleh kosong = bertitik di dokumen), atau
  - diterbitkan resmi bila fitur Surat Keluar aktif:
    Generate (pratinjau) lalu Terapkan (terbit ke daftar
    Surat Keluar, kategori 900, lalu terkunci) — pola
    yang sama dengan nomor SPJ BOS. Nomor terkunci
    selalu menang saat cetak.
  Dokumen dicetak per jenis atau sebagai paket lewat
  rute kelola-bos.bku.dokumen-barang.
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
          ditulis tangan. Bila fitur Surat Keluar aktif, nomor juga bisa diterbitkan resmi dengan
          Generate lalu Terapkan; sesudah terbit nomor terkunci.</p>
        <div class="mb-3" data-wadah-dokumen="pesanan"></div>
        <div class="mb-3" data-wadah-dokumen="bast"></div>
        <div class="d-grid gap-2">
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="pesanan">
            <i class="ri ri-mail-line me-1"></i>Surat Pesanan</a>
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="negosiasi">
            <i class="ri ri-discuss-line me-1"></i>Berita Acara Negosiasi</a>
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="bast">
            <i class="ri ri-shake-hands-line me-1"></i>Berita Acara Serah Terima</a>
          <a href="#" target="_blank" class="btn btn-outline-primary" data-tautan-dokumen="nota">
            <i class="ri ri-receipt-line me-1"></i>Nota</a>
          <a href="#" target="_blank" class="btn btn-outline-success" data-tautan-nota-docx>
            <i class="ri ri-file-word-2-line me-1"></i>Nota (Word)</a>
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
    var nomorAktif = false;
    var urlDasar = @json(url('/kelola-bos/bku/dokumen-barang'));
    var labelJenis = {
      pesanan: 'Nomor Surat Pesanan',
      bast: 'Nomor BA Serah Terima'
    };

    function csrfToken() {
      return document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    }

    function wadah(jenis) {
      return document.querySelector('[data-wadah-dokumen="' + jenis + '"]');
    }

    function tampilIsian(jenis) {
      var w = wadah(jenis);
      if (!w) return;
      var tombol = '';
      if (nomorAktif) {
        tombol = '<button type="button" class="btn btn-outline-secondary" data-generate-dokumen="' + jenis + '">Generate</button>' +
          '<button type="button" class="btn btn-primary" data-terapkan-dokumen="' + jenis + '" disabled>Terapkan</button>';
      }
      w.innerHTML = '<label class="form-label small mb-1">' + labelJenis[jenis] + '</label>' +
        '<div class="input-group">' +
        '<input type="text" class="form-control" maxlength="80" data-nomor-dokumen="' + jenis +
        '" placeholder="Boleh kosong = bertitik di dokumen">' + tombol + '</div>';
    }

    function tampilTerkunci(jenis, nomor) {
      var w = wadah(jenis);
      if (!w) return;
      w.innerHTML = '<label class="form-label small mb-1">' + labelJenis[jenis] + '</label>' +
        '<div class="input-group">' +
        '<input type="text" class="form-control" readonly data-nomor-dokumen="' + jenis + '">' +
        '<span class="input-group-text bg-label-success text-success">' +
        '<i class="icon-base ri ri-lock-line me-1"></i>Terbit</span></div>';
      w.querySelector('input').value = nomor;
    }

    function segarkanTautan() {
      var params = new URLSearchParams();
      ['pesanan', 'bast'].forEach(function(jenis) {
        var inp = document.querySelector('[data-nomor-dokumen="' + jenis + '"]');
        if (inp && !inp.readOnly && inp.value.trim() !== '') {
          params.set(jenis === 'pesanan' ? 'nomor_pesanan' : 'nomor_bast', inp.value.trim());
        }
      });
      var query = params.toString();
      document.querySelectorAll('[data-tautan-dokumen]').forEach(function(a) {
        a.href = urlDasar + '/' + idGrup + '/' + a.getAttribute('data-tautan-dokumen') +
          (query !== '' ? '?' + query : '');
      });
      var tautanDocx = document.querySelector('[data-tautan-nota-docx]');
      if (tautanDocx) {
        tautanDocx.href = urlDasar + '/' + idGrup + '/nota-docx';
      }
    }

    function muatStatus() {
      var selesaiProses = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
      fetch(urlDasar + '/' + idGrup + '/nomor-status', {
          headers: {
            'Accept': 'application/json'
          }
        })
        .then(function(r) {
          return r.json();
        })
        .then(function(d) {
          nomorAktif = !!(d && d.nomor_aktif);
          ['pesanan', 'bast'].forEach(function(jenis) {
            if (d && d[jenis] && d[jenis].terkunci) tampilTerkunci(jenis, d[jenis].nomor);
            else tampilIsian(jenis);
          });
          segarkanTautan();
        })
        .catch(function() {
          nomorAktif = false;
          tampilIsian('pesanan');
          tampilIsian('bast');
          segarkanTautan();
        })
        .finally(function() {
          if (selesaiProses) selesaiProses();
        });
    }

    document.addEventListener('click', function(e) {
      var tombol = e.target.closest('[data-dokumen-barang]');
      if (tombol) {
        idGrup = tombol.getAttribute('data-id');
        nomorAktif = false;
        tampilIsian('pesanan');
        tampilIsian('bast');
        segarkanTautan();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-dokumen-barang')).show();
        muatStatus();
        return;
      }

      var gen = e.target.closest('[data-generate-dokumen]');
      if (gen) {
        var jenisG = gen.getAttribute('data-generate-dokumen');
        var inpG = document.querySelector('[data-nomor-dokumen="' + jenisG + '"]');
        if (!inpG) return;
        gen.disabled = true;
        var selesaiProsesGen = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
        fetch(urlDasar + '/' + idGrup + '/nomor-berikutnya?jenis=' + jenisG, {
            headers: {
              'Accept': 'application/json'
            }
          })
          .then(function(r) {
            return r.json();
          })
          .then(function(d) {
            if (d && d.terkunci && d.nomor) {
              tampilTerkunci(jenisG, d.nomor);
              segarkanTautan();
              return;
            }
            if (d && d.nomor) {
              inpG.value = d.nomor;
              inpG.setAttribute('data-digenerate', d.nomor);
              var tb = document.querySelector('[data-terapkan-dokumen="' + jenisG + '"]');
              if (tb) tb.disabled = false;
              segarkanTautan();
            }
          })
          .catch(function() {})
          .finally(function() {
            gen.disabled = false;
            if (selesaiProsesGen) selesaiProsesGen();
          });
        return;
      }

      var terp = e.target.closest('[data-terapkan-dokumen]');
      if (terp) {
        var jenisT = terp.getAttribute('data-terapkan-dokumen');
        var inpT = document.querySelector('[data-nomor-dokumen="' + jenisT + '"]');
        if (!inpT || !inpT.value) return;
        if (!window.confirm('Terbitkan nomor resmi untuk dokumen ini? Nomor tersimpan di daftar Surat Keluar dan tidak bisa diganti lagi.')) return;
        terp.disabled = true;
        var selesaiProsesTerp = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
        fetch(urlDasar + '/' + idGrup + '/nomor-terapkan', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify({
              jenis: jenisT,
              nomor: inpT.value
            })
          })
          .then(function(r) {
            return r.json().then(function(d) {
              return {
                ok: r.ok,
                d: d
              };
            });
          })
          .then(function(h) {
            var d = h.d;
            if (!h.ok) {
              if (d && d.nomor_baru) {
                inpT.value = d.nomor_baru;
                inpT.setAttribute('data-digenerate', d.nomor_baru);
                terp.disabled = false;
                segarkanTautan();
                window.alert('Nomor berubah karena ada surat lain yang terbit lebih dulu. Nomor terbaru: ' +
                  d.nomor_baru + ' — silakan periksa, lalu tekan Terapkan lagi.');
              } else {
                window.alert('Nomor belum bisa diterapkan. Coba Generate lagi.');
              }
              return;
            }
            if (d && d.nomor) {
              tampilTerkunci(jenisT, d.nomor);
              segarkanTautan();
            }
          })
          .catch(function() {})
          .finally(function() {
            terp.disabled = false;
            if (selesaiProsesTerp) selesaiProsesTerp();
          });
      }
    });

    document.addEventListener('input', function(e) {
      var inp = e.target.closest('[data-nomor-dokumen]');
      if (!inp) return;
      var jenis = inp.getAttribute('data-nomor-dokumen');
      var tb = document.querySelector('[data-terapkan-dokumen="' + jenis + '"]');
      if (tb) tb.disabled = inp.value !== inp.getAttribute('data-digenerate');
      segarkanTautan();
    });
  })();
</script>
