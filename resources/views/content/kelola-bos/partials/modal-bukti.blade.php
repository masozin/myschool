{{-- Modal Bukti Lampiran grup BKU: daftar berkas bukti
     satu grup transaksi (foto nota, bukti transfer, foto
     barang, PDF), unggah banyak berkas sekaligus, buka,
     dan hapus. Paling banyak 10 berkas per grup. Foto
     dikecilkan otomatis di JavaScript sebelum dikirim
     (bertahap sampai maks 1 MB); server tetap memeriksa
     ukuran akhir dan mengecilkan lagi sebagai pengaman
     bila foto yang datang masih di atas 1 MB, jadi yang
     tersimpan tetap maks 1 MB. PDF tidak disentuh
     JavaScript, maks 1 MB apa adanya. Unggah/hapus hanya
     Admin, Operator Sekolah & Bendahara (bisa_kelola
     dari server); Kepala Sekolah hanya melihat. --}}
<div class="modal fade" id="modal-bukti" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="icon-base ri ri-attachment-line me-1"></i>Bukti Lampiran</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div id="bukti-info-grup" class="mb-3"></div>

        <div id="bukti-daftar"></div>

        <div id="bukti-unggah-bagian" class="mt-3 d-none">
          <label class="form-label" for="bukti-berkas">Tambah bukti</label>
          <div class="d-flex flex-wrap gap-2">
            <input class="form-control" type="file" id="bukti-berkas" multiple
              accept="image/jpeg,image/png,application/pdf" style="max-width: 420px;">
            <button type="button" class="btn btn-primary" id="btn-bukti-unggah">
              <i class="icon-base ri ri-upload-2-line me-1"></i>Unggah
            </button>
          </div>
          <div class="form-text">Foto JPG/PNG atau PDF, satu grup paling banyak 10 berkas. Foto
            dikecilkan otomatis sebelum dikirim, hasil tersimpan paling besar 1 MB. PDF paling besar 1 MB.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

@include('_partials.kompres-foto-js')

<script>
  (function() {
    'use strict';

    var barisId = null;
    var bisaKelola = false;
    var maksBerkas = 10;

    function $(id) {
      return document.getElementById(id);
    }

    function csrfToken() {
      return document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    }

    function lolosHtml(teks) {
      return String(teks ?? '').replace(/[&<>"']/g, function(huruf) {
        return {
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;'
        }[huruf];
      });
    }

    function fmtRp(v) {
      return 'Rp ' + Math.round(Number(v) || 0).toLocaleString('id-ID');
    }

    function fmtUkuran(bita) {
      var n = Number(bita) || 0;
      if (n < 1024) return n + ' B';
      if (n < 1024 * 1024) return Math.round(n / 1024) + ' KB';
      return (n / (1024 * 1024)).toLocaleString('id-ID', {
        maximumFractionDigits: 1
      }) + ' MB';
    }

    async function kirim(url, method, isi) {
      var selesaiProses = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
      try {
        var pilihan = {
          method: method,
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest'
          }
        };
        if (isi !== undefined) pilihan.body = isi;
        var res = await fetch(url, pilihan);
        var json = await res.json().catch(function() {
          return {};
        });
        if (!res.ok) {
          var pesan = json.message || ('Terjadi kesalahan (HTTP ' + res.status + ').');
          if (json.errors) {
            var pertama = Object.values(json.errors)[0];
            if (Array.isArray(pertama) && pertama[0]) pesan = pertama[0];
          }
          throw new Error(pesan);
        }
        return json;
      } finally {
        if (selesaiProses) selesaiProses();
      }
    }

    function gagal(e) {
      Swal.fire('Gagal', (e && e.message) || 'Terjadi kesalahan.', 'error');
    }

    // Segarkan tanda Bukti pada baris tabel tanpa muat
    // ulang: jumlah berkas bila sudah ada, tulisan
    // "belum ada" bila kosong.
    function segarkanTanda(jml) {
      var btn = document.querySelector('[data-bukti-baris][data-id="' + barisId + '"]');
      if (!btn) return;
      btn.classList.toggle('btn-outline-primary', jml > 0);
      btn.classList.toggle('btn-outline-secondary', jml <= 0);
      var lencana = btn.querySelector('.lencana-bukti');
      var belum = btn.querySelector('.lencana-bukti-belum');
      if (jml > 0) {
        if (belum) belum.remove();
        if (!lencana) {
          lencana = document.createElement('span');
          lencana.className = 'badge rounded-pill bg-primary lencana-bukti';
          lencana.style.cssText = 'font-size: .6rem; vertical-align: super;';
          btn.appendChild(lencana);
        }
        lencana.textContent = jml;
      } else {
        if (lencana) lencana.remove();
        if (!belum) {
          belum = document.createElement('span');
          belum.className = 'small text-muted lencana-bukti-belum';
          belum.textContent = 'belum ada';
          btn.appendChild(belum);
        }
      }
    }

    function gambarDaftar(daftar) {
      var wadah = $('bukti-daftar');
      if (!daftar || !daftar.length) {
        wadah.innerHTML = '<div class="text-muted">Belum ada berkas bukti pada grup ini.</div>';
      } else {
        var html = '<div class="list-group">';
        daftar.forEach(function(b) {
          var ikon = b.mime === 'application/pdf' ? 'ri-file-pdf-2-line' : 'ri-image-line';
          html += '<div class="list-group-item d-flex align-items-center gap-2 flex-wrap">' +
            '<i class="icon-base ri ' + ikon + '"></i>' +
            '<span class="fw-semibold text-break">' + lolosHtml(b.nama_asli) + '</span>' +
            '<span class="small text-muted">' + fmtUkuran(b.ukuran) +
            (b.diunggah_pada ? ' &middot; ' + lolosHtml(b.diunggah_pada) : '') + '</span>' +
            '<span class="ms-auto d-flex gap-1">' +
            '<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="' +
            lolosHtml(b.url_lihat) + '"><i class="icon-base ri ri-eye-line me-1"></i>Buka</a>' +
            (bisaKelola ?
              '<button type="button" class="btn btn-sm btn-outline-danger" data-bukti-hapus="' + b.id +
              '" data-nama="' + lolosHtml(b.nama_asli) +
              '"><i class="icon-base ri ri-delete-bin-line me-1"></i>Hapus</button>' : '') +
            '</span></div>';
        });
        html += '</div>';
        wadah.innerHTML = html;
      }
      $('bukti-unggah-bagian').classList.toggle('d-none', !bisaKelola);
      segarkanTanda(daftar ? daftar.length : 0);
    }

    async function buka(id) {
      barisId = id;
      $('bukti-info-grup').innerHTML = '<span class="text-muted">Memuat&hellip;</span>';
      $('bukti-daftar').innerHTML = '';
      if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance($('modal-bukti')).show();
      }
      try {
        var data = await kirim('/kelola-bos/bku/' + id + '/bukti', 'GET');
        bisaKelola = !!data.bisa_kelola;
        maksBerkas = data.maks_berkas || 10;
        var g = data.grup || {};
        $('bukti-info-grup').innerHTML =
          '<div class="fw-semibold">' + lolosHtml(g.uraian || '-') + '</div>' +
          '<div class="small text-muted">No bukti: ' + lolosHtml(g.no_bukti || '-') +
          ' &middot; Tanggal: ' + lolosHtml(g.tanggal || '-') +
          ' &middot; Total grup: <span class="fw-semibold text-body">' + fmtRp(g.total) +
          '</span></div>';
        gambarDaftar(data.bukti || []);
      } catch (e) {
        $('bukti-info-grup').innerHTML = '';
        gagal(e);
      }
    }

    document.addEventListener('click', function(e) {
      var btn = e.target.closest('[data-bukti-baris]');
      if (btn) buka(btn.getAttribute('data-id'));
    });

    $('bukti-daftar').addEventListener('click', async function(e) {
      var btn = e.target.closest('[data-bukti-hapus]');
      if (!btn || !barisId) return;
      var r = await Swal.fire({
        title: 'Hapus berkas bukti?',
        text: '"' + btn.getAttribute('data-nama') + '" akan dihapus permanen dari grup ini.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      });
      if (!r.isConfirmed) return;
      try {
        var data = await kirim(
          '/kelola-bos/bku/' + barisId + '/bukti/' + btn.getAttribute('data-bukti-hapus'),
          'DELETE'
        );
        gambarDaftar(data.bukti || []);
        Swal.fire({
          icon: 'success',
          title: 'Terhapus',
          text: data.message || 'Berkas bukti dihapus.',
          timer: 1600,
          showConfirmButton: false
        });
      } catch (err) {
        gagal(err);
      }
    });

    $('btn-bukti-unggah').addEventListener('click', async function() {
      if (!barisId) return;
      var masukan = $('bukti-berkas');
      if (!masukan.files || !masukan.files.length) {
        Swal.fire('Belum ada berkas', 'Pilih dulu berkas buktinya.', 'warning');
        return;
      }
      // PDF tidak disentuh JavaScript: periksa ukurannya
      // di sini agar penolakannya seketika dan menyebut
      // berkas yang kebesaran; server tetap memeriksa
      // ulang. Foto dikecilkan dulu di sini sebelum
      // dikirim, jadi ukuran aslinya tidak ditolak di
      // muka — foto HP di atas 10 MB pun dicoba
      // dikecilkan dulu.
      var maksSimpan = 1024 * 1024;
      var maksTerimaFoto = 10 * 1024 * 1024;
      var daftarPilih = Array.prototype.slice.call(masukan.files);
      for (var i = 0; i < daftarPilih.length; i++) {
        var berkasPilih = daftarPilih[i];
        var pdf = berkasPilih.type === 'application/pdf' ||
          berkasPilih.name.toLowerCase().endsWith('.pdf');
        if (pdf && berkasPilih.size > maksSimpan) {
          Swal.fire('Berkas terlalu besar',
            '"' + berkasPilih.name + '" ukurannya ' + fmtUkuran(berkasPilih.size) +
            '. PDF paling besar 1 MB. Kecilkan dulu berkasnya, lalu unggah lagi.',
            'warning');
          return;
        }
      }

      var tombol = $('btn-bukti-unggah');
      var labelTombol = tombol.innerHTML;
      // Penanda proses tampil sejak mengecilkan foto,
      // bukan hanya saat mengirim (kirim() menambah
      // penandanya sendiri, hitungannya berlapis).
      var selesaiProses = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
      tombol.disabled = true;
      masukan.disabled = true;
      tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" ' +
        'aria-hidden="true"></span>Mengecilkan &amp; mengunggah&hellip;';
      try {
        var isi = new FormData();
        for (var j = 0; j < daftarPilih.length; j++) {
          var berkasKirim = daftarPilih[j];
          var namaKecil = berkasKirim.name.toLowerCase();
          var foto = berkasKirim.type.indexOf('image/') === 0 ||
            /\.(jpe?g|png)$/.test(namaKecil);
          if (foto && window.kompresFotoKeUkuran) {
            // Gagal mengecilkan tidak menggagalkan
            // unggahan: berkas asli dikirim apa adanya
            // dan server yang mengecilkan sebagai
            // pengaman, selama di bawah 10 MB.
            berkasKirim = await window.kompresFotoKeUkuran(berkasKirim, maksSimpan)
              .catch(function() {
                return daftarPilih[j];
              });
          }
          if (foto && berkasKirim.size > maksTerimaFoto) {
            throw new Error('"' + daftarPilih[j].name + '" ukurannya ' +
              fmtUkuran(daftarPilih[j].size) +
              ' dan tidak bisa dikecilkan otomatis. Foto paling besar 10 MB. ' +
              'Kecilkan dulu berkasnya, lalu unggah lagi.');
          }
          isi.append('berkas[]', berkasKirim);
        }
        var data = await kirim('/kelola-bos/bku/' + barisId + '/bukti', 'POST', isi);
        masukan.value = '';
        gambarDaftar(data.bukti || []);
        Swal.fire({
          icon: 'success',
          title: 'Terunggah',
          text: data.message || 'Berkas bukti terunggah.',
          timer: 1600,
          showConfirmButton: false
        });
      } catch (err) {
        gagal(err);
      } finally {
        tombol.disabled = false;
        masukan.disabled = false;
        tombol.innerHTML = labelTombol;
        if (selesaiProses) selesaiProses();
      }
    });
  })();
</script>
