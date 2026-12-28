{{--
  Modal grup manual SPJ (gabung / pecah nota) — lapisan
  pengelompokan SPJ di atas pengelompokan bawaan ARKAS:
  - Modal Gabung Nota: beberapa grup (nota / bukti /
    grup manual) digabung menjadi satu grup manual
    bernama alias.
  - Modal Pecah Nota: satu grup dipecah menjadi
    beberapa grup manual, tiap bagian bernama alias.
  - Modal Isi Grup: daftar baris anggota satu grup
    manual (dibuka dari nama alias di tabel BKU), ganti
    nama alias, dan kembalikan ke pengelompokan ARKAS.
  Skrip di partial ini juga mengelola centang baris
  (.centang-baris) dan bilah aksi #bilah-grup-manual di
  tabel BKU. Semua data lewat endpoint JSON
  /kelola-bos/bku/... (grup-anggota & grup-manual) —
  konteks sekolah berasal dari baris BKU di sisi server.
  Kepala Sekolah & Bendahara boleh MELIHAT isi grup;
  aksi tulis hanya untuk Admin & Operator Sekolah
  ($bisaTulisPenerima) dan divalidasi ulang di server.
--}}

{{-- Modal Gabung Nota --}}
<div class="modal fade" id="modal-gabung-nota" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-link me-2"></i>Gabung Nota</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" id="gabung-galat"></div>
        <p class="small text-muted">Seluruh baris dari setiap nota/grup yang tersentuh pilihan akan ikut digabung
          menjadi satu grup SPJ. Penerima dari grup-grup asal ikut digabung. Nota SIPLah hanya dapat digabung
          sesama nota SIPLah menjadi satu grup dengan satu nomor VA dan satu toko penerima.</p>
        <p class="small" id="gabung-ringkasan"></p>
        <div class="mb-2">
          <div class="form-floating form-floating-outline">
            <input type="text" class="form-control" id="gabung-nama" maxlength="120"
              placeholder="cth. Belanja ATK gabungan Januari">
            <label for="gabung-nama">Nama alias grup gabungan</label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="btn-simpan-gabung">Gabungkan</button>
      </div>
    </div>
  </div>
</div>

{{-- Modal Pecah Nota --}}
<div class="modal fade" id="modal-pecah-nota" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-scissors-line me-2"></i>Pecah Nota</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" id="pecah-galat"></div>
        <p class="small text-muted" id="pecah-info">Memuat isi grup…</p>
        <div id="pecah-daftar"></div>
        <div id="pecah-nama-wadah" class="mt-3"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-warning" id="btn-simpan-pecah">Pecahkan</button>
      </div>
    </div>
  </div>
</div>

{{-- Modal Isi Grup --}}
<div class="modal fade" id="modal-isi-grup" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="isi-grup-judul">Isi Grup</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" id="isi-grup-galat"></div>
        <p class="small" id="isi-grup-info">Memuat…</p>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>No Bukti</th>
                <th>Uraian</th>
                <th class="text-end">Vol</th>
                <th class="text-end">Harga Satuan</th>
                <th class="text-end">Nominal</th>
              </tr>
            </thead>
            <tbody id="isi-grup-tbody"></tbody>
            <tfoot>
              <tr>
                <td colspan="5" class="text-end fw-semibold">Total</td>
                <td class="text-end fw-bold" id="isi-grup-total"></td>
              </tr>
            </tfoot>
          </table>
        </div>
        <div id="isi-grup-spj" class="mt-3 d-none">
          <div class="d-flex flex-wrap align-items-center gap-3">
            <span class="fw-semibold small">Keterangan SPJ</span>
            <span id="isi-grup-status-turunan" class="d-none"></span>
            <div class="form-check form-switch mb-0" id="isi-grup-status-wrap">
              <input class="form-check-input" type="checkbox" role="switch" id="isi-grup-status">
              <label class="form-check-label small" for="isi-grup-status">Selesai</label>
            </div>
          </div>
          <div id="isi-grup-nama-tampil-wrap" class="mt-2 d-none">
            <div class="form-floating form-floating-outline">
              <input type="text" id="isi-grup-nama-tampil" class="form-control"
                placeholder="Kosongkan untuk memakai uraian / alias" maxlength="255">
              <label for="isi-grup-nama-tampil">Nama Tampilan Grup</label>
            </div>
            <div class="small text-muted mt-1">Nama khusus grup ini saja — tampil di BKU, kwitansi,
              dan Tanda Terima menggantikan uraian, tanpa mengubah grup lain yang uraiannya sama.
              Berbeda dari alias teks yang berlaku untuk semua uraian yang sama persis.</div>
          </div>
          <div id="isi-grup-va" class="mt-2 d-none">
            <div class="form-floating form-floating-outline">
              <input type="text" id="isi-grup-va-input" class="form-control"
                placeholder="Nomor virtual account pembayaran SIPLah" maxlength="50">
              <label for="isi-grup-va-input">Nomor VA SIPLah</label>
            </div>
            <div class="small text-muted mt-1">Nomor VA tidak tercatat di ARKAS — isian manual ini tersimpan
              sebagai keterangan SPJ untuk nota ini.</div>
          </div>
          <div class="mt-2">
            <button type="button" id="isi-grup-spj-simpan" class="btn btn-sm btn-primary">Simpan Keterangan</button>
          </div>
          <div class="alert alert-danger py-2 px-3 mt-2 d-none" id="isi-grup-spj-gagal"></div>
        </div>
        <div id="isi-grup-tulis" class="d-none mt-4">
          <hr>
          <div class="mb-3">
            <label class="form-label" for="isi-grup-nama">Nama alias grup</label>
            <div class="input-group">
              <input type="text" class="form-control" id="isi-grup-nama" maxlength="120">
              <button type="button" class="btn btn-outline-primary" id="btn-simpan-nama-grup">Simpan Nama</button>
            </div>
          </div>
          <button type="button" class="btn btn-outline-danger" id="btn-batal-grup">Kembalikan ke Pengelompokan
            ARKAS</button>
          <p class="small text-muted mt-2 mb-0">Mengembalikan ke pengelompokan ARKAS akan memindahkan penerima
            &amp; status grup ini ke grup nota baris pertamanya.</p>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>
    </div>
  </div>
</div>

{{--
  Modal keterangan SIPLah cepat: dibuka dengan
  mengklik lencana SIPLah di tabel BKU — nomor VA,
  toko penerima, dan saklar Selesai grup dalam satu
  simpan, tanpa membuka modal isi grup. Peran tulis
  (Admin / Operator Sekolah) mengisi ketiganya;
  Bendahara hanya menggerakkan saklar Selesai, VA
  dan toko tampil lihat saja. Keadaan grup dibaca
  segar dari endpoint grup-anggota.
--}}
<div class="modal fade" id="modal-va-siplah" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-store-2-line me-2"></i>Keterangan SIPLah</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 px-3 d-none" id="va-siplah-gagal"></div>
        <p class="small text-muted" id="va-siplah-info">Memuat…</p>
        <div class="form-floating form-floating-outline">
          <input type="text" id="va-siplah-input" class="form-control"
            placeholder="mis. 8808xxxxxxxxxx" autocomplete="off">
          <label for="va-siplah-input">Nomor Virtual Account</label>
        </div>
        <div class="form-text" id="va-siplah-petunjuk">Nomor VA tidak tercatat di data ARKAS — isian manual ini tersimpan
          sebagai keterangan SPJ grup. Kosongkan untuk menghapus nomor VA.</div>
        <div class="mt-3">
          <label class="form-label" for="va-siplah-toko">Toko Penerima</label>
          <select id="va-siplah-toko" class="form-select">
            <option value="">— Belum dipilih —</option>
          </select>
          <div class="form-text" id="va-siplah-toko-petunjuk">Toko terpilih menjadi penerima SPJ grup ini.
            Kosongkan untuk melepas penerima toko.</div>
        </div>
        <div class="form-check form-switch mt-3 mb-0">
          <input class="form-check-input" type="checkbox" role="switch" id="va-siplah-selesai">
          <label class="form-check-label" for="va-siplah-selesai">Selesai</label>
          <div class="form-text">Berlaku untuk seluruh grup ini, termasuk semua penerimanya.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="va-siplah-simpan">Simpan</button>
      </div>
    </div>
  </div>
</div>

{{--
  Modal nama tampilan grup cepat: dibuka dari pensil
  di samping uraian pada tabel BKU. Pensil di BKU
  mengedit NAMA TAMPILAN GRUP (meta SPJ grup ini
  saja) — berbeda dari pensil di Kertas Kerja yang
  mengedit alias teks. Status meta dibaca segar dari
  grup-anggota lalu dikirim apa adanya bersama nama
  (endpoint meta grup mewajibkan status).
--}}
<div class="modal fade" id="modal-nama-grup" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-edit-line me-2"></i>Nama Tampilan Grup</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 px-3 d-none" id="nama-grup-gagal"></div>
        <p class="small text-muted" id="nama-grup-info">Memuat…</p>
        <div class="form-floating form-floating-outline">
          <input type="text" id="nama-grup-input" class="form-control" maxlength="255"
            placeholder="Kosongkan untuk memakai uraian asli" autocomplete="off">
          <label for="nama-grup-input">Nama tampilan grup ini</label>
        </div>
        <div class="form-text">Nama khusus grup/nota ini saja — tampil di BKU, kwitansi, dan
          Tanda Terima menggantikan uraian, tanpa mengubah grup lain yang uraiannya sama.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="nama-grup-simpan">Simpan</button>
      </div>
    </div>
  </div>
</div>

{{--
  Modal nama uraian BKU: dibuka dari pensil baris
  tunggal di tabel BKU dan dari pensil per item di
  modal isi grup. Nama yang disimpan melekat pada
  baris (item) itu sendiri — hanya berlaku untuk item
  tersebut, tidak untuk baris lain beruraian sama,
  dan ikut terbawa bila baris berpindah grup.
--}}
<div class="modal fade" id="modal-nama-baris" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="ri ri-edit-line me-2"></i>Nama Uraian BKU</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger py-2 px-3 d-none" id="nama-baris-gagal"></div>
        <p class="small text-muted" id="nama-baris-info">Memuat…</p>
        <div class="form-floating form-floating-outline">
          <input type="text" id="nama-baris-input" class="form-control" maxlength="255"
            placeholder="Kosongkan untuk memakai nama bawaan" autocomplete="off">
          <label for="nama-baris-input">Nama uraian untuk item ini</label>
        </div>
        <div class="form-text">Nama khusus item ini saja — tampil di BKU dan rincian
          kwitansi menggantikan uraian item ini, tanpa mengubah item lain yang
          uraiannya sama.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="button" class="btn btn-primary" id="nama-baris-simpan">Simpan</button>
      </div>
    </div>
  </div>
</div>

<style>
  /* Editor nama uraian BKU harus tampil di atas modal
     isi grup saat dibuka dari daftar anggota grup. */
  #modal-nama-baris {
    z-index: 1095;
  }
</style>

<script>
  (function() {
    var urlDasarGrup = @json(url('/kelola-bos/bku'));
    var bisaTulisGrup = @json($bisaTulisPenerima ?? false);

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

    // Volume ARKAS bisa desimal (mis. 2,5) — tampilkan
    // apa adanya tanpa nol ekor yang tidak perlu.
    function fmtVol(v) {
      var n = Number(v) || 0;
      return n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    async function kirimGrup(url, method, payload) {
      var selesaiProses = window.bkuMulaiProses ? window.bkuMulaiProses() : null;
      try {
      var res = await fetch(url, {
        method: method,
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': csrfToken(),
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: payload === undefined ? undefined : JSON.stringify(payload)
      });
      var json = await res.json().catch(function() {
        return {};
      });
      if (!res.ok) {
        var pesan = json.message || 'Terjadi kesalahan.';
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

    function tampilGalat(idEl, pesan) {
      var el = $(idEl);
      if (!el) return;
      el.textContent = pesan || '';
      el.classList.toggle('d-none', !pesan);
    }

    // ── Pilihan centang & bilah aksi ──────────────────
    // Tiap centang mewakili SATU grup tampilan: baris
    // biasa mewakili grup ARKAS-nya (data-anggota = id
    // sendiri), baris grup manual mewakili seluruh
    // anggotanya (data-anggota = daftar id anggota).
    function pilihanSaatIni() {
      var hasil = [];
      document.querySelectorAll('.centang-baris:checked').forEach(function(cb) {
        var anggota = (cb.getAttribute('data-anggota') || cb.value)
          .split(',')
          .map(function(s) {
            return parseInt(s, 10);
          })
          .filter(function(n) {
            return !isNaN(n);
          });
        hasil.push({
          id: parseInt(cb.value, 10),
          kunci: cb.getAttribute('data-kunci') || '',
          siplah: cb.getAttribute('data-siplah') === '1',
          anggota: anggota
        });
      });
      return hasil;
    }

    function kunciUnikPilihan(pilihan) {
      var peta = {};
      pilihan.forEach(function(p) {
        if (p.kunci) peta[p.kunci] = true;
      });
      return Object.keys(peta);
    }

    function segarkanBilah() {
      var info = $('info-pilihan-grup');
      var btnGabung = $('btn-gabung-nota');
      var btnPecah = $('btn-pecah-nota');
      if (!info || !btnGabung || !btnPecah) return;
      var pilihan = pilihanSaatIni();
      var jmlGrup = kunciUnikPilihan(pilihan).length;
      // Nota SIPLah hanya boleh digabung sesama nota
      // SIPLah (satu pembelian marketplace, satu VA);
      // campuran dengan belanja biasa ditolak server.
      var campuranSiplah = pilihan.some(function(p) { return p.siplah; }) &&
        pilihan.some(function(p) { return !p.siplah; });
      if (!pilihan.length) {
        info.textContent = 'Centang baris belanja untuk menggabung atau memecah nota. Nota SIPLah dapat digabung sesama nota SIPLah.';
      } else if (campuranSiplah) {
        info.textContent = 'Pilihan tercampur nota SIPLah dan belanja biasa — nota SIPLah hanya bisa digabung sesama nota SIPLah (satu VA). Lepas salah satu jenisnya.';
      } else if (jmlGrup < 2) {
        info.textContent = '1 grup dipilih (' + pilihan.length + ' baris tampilan) — baris-baris dalam satu ' +
          'nota sudah menjadi satu grup, jadi Gabung Nota perlu centang dari minimal 2 nota/grup berbeda. ' +
          'Untuk membagi grup ini, gunakan Pecah Nota.';
      } else {
        info.textContent = jmlGrup + ' grup dipilih (' + pilihan.length +
          ' baris tampilan) — siap digabung menjadi satu grup.';
      }
      btnGabung.disabled = jmlGrup < 2 || campuranSiplah;
      btnPecah.disabled = jmlGrup !== 1;
    }

    function ikatCentangBku() {
      document.querySelectorAll('.centang-baris').forEach(function(cb) {
        cb.addEventListener('change', segarkanBilah);
      });

      var centangSemua = $('centang-semua-baris');
      if (centangSemua && !centangSemua.dataset.terikat) {
        centangSemua.dataset.terikat = '1';
        centangSemua.addEventListener('change', function() {
          document.querySelectorAll('.centang-baris').forEach(function(cb) {
            cb.checked = centangSemua.checked;
          });
          segarkanBilah();
        });
      }
    }
    ikatCentangBku();
    document.addEventListener('bku:tabel-dimuat', ikatCentangBku);

    // ── Gabung nota ───────────────────────────────────
    var btnGabung = $('btn-gabung-nota');
    if (btnGabung) {
      btnGabung.addEventListener('click', function() {
        var pilihan = pilihanSaatIni();
        $('gabung-ringkasan').textContent = kunciUnikPilihan(pilihan).length +
          ' grup sumber dipilih — seluruh baris dari tiap grup ikut digabung, termasuk baris yang tidak tampil di halaman ini.';
        $('gabung-nama').value = '';
        tampilGalat('gabung-galat', '');
        bootstrap.Modal.getOrCreateInstance($('modal-gabung-nota')).show();
      });
    }

    var btnSimpanGabung = $('btn-simpan-gabung');
    if (btnSimpanGabung) {
      btnSimpanGabung.addEventListener('click', async function() {
        var nama = $('gabung-nama').value.trim();
        if (!nama) {
          tampilGalat('gabung-galat', 'Nama alias wajib diisi.');
          return;
        }
        var ids = pilihanSaatIni().map(function(p) {
          return p.id;
        });
        try {
          await kirimGrup(urlDasarGrup + '/grup-manual/gabung', 'POST', {
            nama: nama,
            baris_ids: ids
          });
          location.reload();
        } catch (e) {
          tampilGalat('gabung-galat', e.message);
        }
      });
    }

    // ── Pecah nota ────────────────────────────────────
    var pecahBarisId = null;
    var pecahNama = {}; // nomor bagian => nama yang diketik

    function bagianTerpakai() {
      var pakai = {};
      document.querySelectorAll('.pecah-bagian-sel').forEach(function(sel) {
        pakai[sel.value] = true;
      });
      return Object.keys(pakai).map(function(k) {
        return parseInt(k, 10);
      }).sort(function(a, b) {
        return a - b;
      });
    }

    function simpanNamaBagianDariInput() {
      document.querySelectorAll('.pecah-nama-input').forEach(function(inp) {
        pecahNama[inp.getAttribute('data-bagian')] = inp.value;
      });
    }

    function gambarNamaBagian() {
      var wadah = $('pecah-nama-wadah');
      if (!wadah) return;
      simpanNamaBagianDariInput();
      var html = '';
      bagianTerpakai().forEach(function(n) {
        html += '<div class="mb-2"><div class="form-floating form-floating-outline">' +
          '<input type="text" class="form-control pecah-nama-input" data-bagian="' + n +
          '" maxlength="120" placeholder="Nama Bagian ' + n + '" value="' + lolosHtml(pecahNama[n] || '') + '">' +
          '<label>Nama Bagian ' + n + '</label></div></div>';
      });
      wadah.innerHTML = html;
    }

    async function bukaPecah(barisId, idTerpilih) {
      pecahBarisId = barisId;
      pecahNama = {};
      tampilGalat('pecah-galat', '');
      $('pecah-info').textContent = 'Memuat isi grup…';
      $('pecah-daftar').innerHTML = '';
      $('pecah-nama-wadah').innerHTML = '';
      bootstrap.Modal.getOrCreateInstance($('modal-pecah-nota')).show();
      try {
        var res = await kirimGrup(urlDasarGrup + '/' + barisId + '/grup-anggota', 'GET');
        var g = res.grup || {};
        $('pecah-info').textContent = 'Grup berisi ' + (g.jumlah_baris || 0) + ' baris, total ' +
          fmtRp(g.total || 0) + '. Tentukan bagian tiap baris, lalu beri nama tiap bagian. ' +
          'Penerima & status grup asal diwariskan ke bagian yang memuat baris pertama.';
        var html = '';
        (res.baris || []).forEach(function(r) {
          // Penugasan awal: grup manual → semua Bagian 1;
          // grup ARKAS → baris tercentang Bagian 1, sisanya
          // Bagian 2.
          var awal = 1;
          if (!g.manual) {
            awal = idTerpilih.indexOf(r.id) >= 0 ? 1 : 2;
          }
          var opsi = '';
          [1, 2, 3, 4, 5].forEach(function(n) {
            opsi += '<option value="' + n + '"' + (n === awal ? ' selected' : '') + '>Bagian ' + n + '</option>';
          });
          html += '<div class="d-flex align-items-center gap-2 py-1 border-bottom">' +
            '<div class="flex-grow-1"><div>' + lolosHtml(r.uraian || '-') + '</div>' +
            '<div class="small text-muted">' + lolosHtml(r.no_bukti || '-') + ' &bull; ' +
            lolosHtml(r.tanggal || '') +
            (r.kode_rekening ? ' &bull; ' + lolosHtml(r.kode_rekening) : '') + '</div></div>' +
            '<div class="text-end fw-semibold text-nowrap">' + fmtRp(r.nominal) + '</div>' +
            '<select class="form-select form-select-sm pecah-bagian-sel" style="width: 128px;" data-baris-id="' +
            r.id + '">' + opsi + '</select></div>';
        });
        $('pecah-daftar').innerHTML = html;
        $('pecah-daftar').querySelectorAll('.pecah-bagian-sel').forEach(function(sel) {
          sel.addEventListener('change', gambarNamaBagian);
        });
        gambarNamaBagian();
      } catch (e) {
        tampilGalat('pecah-galat', e.message);
      }
    }

    var btnPecah = $('btn-pecah-nota');
    if (btnPecah) {
      btnPecah.addEventListener('click', function() {
        var pilihan = pilihanSaatIni();
        if (!pilihan.length) return;
        var idTerpilih = [];
        pilihan.forEach(function(p) {
          p.anggota.forEach(function(a) {
            if (idTerpilih.indexOf(a) < 0) idTerpilih.push(a);
          });
        });
        bukaPecah(pilihan[0].id, idTerpilih);
      });
    }

    var btnSimpanPecah = $('btn-simpan-pecah');
    if (btnSimpanPecah) {
      btnSimpanPecah.addEventListener('click', async function() {
        simpanNamaBagianDariInput();
        var perBagian = {};
        document.querySelectorAll('.pecah-bagian-sel').forEach(function(sel) {
          var n = sel.value;
          if (!perBagian[n]) perBagian[n] = [];
          perBagian[n].push(parseInt(sel.getAttribute('data-baris-id'), 10));
        });
        var nomor = Object.keys(perBagian);
        if (nomor.length < 2) {
          tampilGalat('pecah-galat', 'Pembagian harus menghasilkan minimal dua bagian.');
          return;
        }
        var bagian = [];
        for (var i = 0; i < nomor.length; i++) {
          var nama = (pecahNama[nomor[i]] || '').trim();
          if (!nama) {
            tampilGalat('pecah-galat', 'Nama Bagian ' + nomor[i] + ' wajib diisi.');
            return;
          }
          bagian.push({
            nama: nama,
            baris_ids: perBagian[nomor[i]]
          });
        }
        try {
          await kirimGrup(urlDasarGrup + '/grup-manual/pecah', 'POST', {
            baris_id: pecahBarisId,
            bagian: bagian
          });
          location.reload();
        } catch (e) {
          tampilGalat('pecah-galat', e.message);
        }
      });
    }

    // ── Isi grup ──────────────────────────────────────
    var isiGrupId = null; // id baris perwakilan grup yang sedang dibuka
    var isiGrupManualId = null;
    var isiGrupSpjBarisId = null; // id baris untuk simpan keterangan SPJ
    var isiGrupSpjStatus = 'belum'; // status meta terakhir dari payload grup
    var isiGrupSpjJumlahPenerima = 0; // jumlah penerima grup terakhir
    var isiGrupSpjSiplah = false; // grup terakhir SIPLah atau bukan
    var isiGrupNamaBawaan = ''; // nama bawaan grup (alias / uraian baris pertama)
    var isiGrupManualAktif = false; // grup yang sedang dibuka manual atau bukan
    var isiGrupStatusSaja = false; // Bendahara: keterangan SPJ hanya saklar status
    var isiGrupSatuBaris = false; // grup bawaan satu baris: tanpa nama tampilan grup

    async function bukaIsiGrup(barisId) {
      isiGrupId = barisId;
      isiGrupManualId = null;
      isiGrupSatuBaris = false;
      tampilGalat('isi-grup-galat', '');
      $('isi-grup-judul').textContent = 'Isi Grup';
      $('isi-grup-info').textContent = 'Memuat…';
      $('isi-grup-tbody').innerHTML = '';
      $('isi-grup-total').textContent = '';
      $('isi-grup-tulis').classList.add('d-none');
      $('isi-grup-spj').classList.add('d-none');
      isiGrupSpjBarisId = null;
      bootstrap.Modal.getOrCreateInstance($('modal-isi-grup')).show();
      try {
        var res = await kirimGrup(urlDasarGrup + '/' + barisId + '/grup-anggota', 'GET');
        var g = res.grup || {};
        isiGrupManualId = g.grup_manual_id || null;
        var barisPertamaGrup = res.baris && res.baris[0] ? res.baris[0] : null;
        isiGrupNamaBawaan = barisPertamaGrup ?
          (barisPertamaGrup.nama_baris || barisPertamaGrup.alias ||
            barisPertamaGrup.uraian || '') : '';
        var judulIsiGrup = g.nama_alias || g.nama || isiGrupNamaBawaan;
        // Grup satu baris: yang tampil adalah nama
        // uraiannya sendiri (nama uraian BKU baris itu).
        if (!g.manual && (g.jumlah_baris || 0) === 1 && barisPertamaGrup &&
          barisPertamaGrup.nama_baris) {
          judulIsiGrup = barisPertamaGrup.nama_baris;
        }
        $('isi-grup-judul').textContent = judulIsiGrup || 'Isi Grup';
        var lencana = '';
        if (g.manual) {
          lencana = '<span class="badge bg-primary">Grup Manual</span> ' +
            '<span class="badge bg-label-secondary">' + (g.jenis === 'gabungan' ? 'Gabungan' : 'Pecahan') + '</span> ';
        }
        var infoTeks = (g.jumlah_baris || 0) + ' baris';
        if (!g.manual && res.baris && res.baris[0] && res.baris[0].no_bukti) {
          infoTeks += ' &bull; No Bukti ' + lolosHtml(res.baris[0].no_bukti);
        }
        infoTeks += ' &bull; total ' + fmtRp(g.total || 0);
        $('isi-grup-info').innerHTML = lencana + infoTeks;
        var html = '';
        (res.baris || []).forEach(function(r) {
          // Nama anggota: nama uraian BKU baris itu
          // sendiri lebih dulu (nama khusus item ini,
          // diedit dari pensil per item di sini), lalu
          // alias teks, terakhir uraian asli ARKAS.
          var namaItem = r.nama_baris || r.alias || r.uraian || '-';
          var tombolNamaBaris = res.bisa_tulis ?
            ' <button type="button" class="btn btn-sm btn-icon btn-text-secondary p-0 align-baseline" ' +
            'title="Ubah nama uraian BKU (khusus item ini)" data-nama-baris data-dari="grup" ' +
            'data-id="' + r.id + '" data-nama="' + lolosHtml(r.nama_baris || '') +
            '" data-uraian="' + lolosHtml(r.uraian || '') +
            '"><i class="icon-base ri ri-pencil-line"></i></button>' :
            '';
          // Nama-nama rincian (nama asli, nama
          // kegiatan, nama rekening) DISembunyikan:
          // muncul sebagai tooltip saat teks nama /
          // kode kegiatan / kode rekening disorot,
          // dan sebagai blok rincian saat teks itu
          // diklik (data-rincian-item <-> isi).
          var uraianAsliItem = r.uraian || '';
          var judulAsliItem = namaItem !== uraianAsliItem ?
            ' title="Asli: ' + lolosHtml(uraianAsliItem) + '"' : '';
          var kodeItem = [];
          if (r.kode_kegiatan) {
            kodeItem.push('<span class="text-decoration-underline" style="cursor:pointer" ' +
              'data-rincian-item="' + r.id + '" title="' +
              lolosHtml(r.nama_kegiatan || '') + '">Keg. ' +
              lolosHtml(r.kode_kegiatan) + '</span>');
          }
          if (r.kode_rekening) {
            kodeItem.push('<span class="text-decoration-underline" style="cursor:pointer" ' +
              'data-rincian-item="' + r.id + '" title="' +
              lolosHtml(r.nama_rekening || '') + '">' +
              lolosHtml(r.kode_rekening) + '</span>');
          }
          var isiRincianItem = '<span data-item-asli="' + r.id + '">' +
            (namaItem !== uraianAsliItem ?
              '<div>Asli: ' + lolosHtml(uraianAsliItem) + '</div>' : '') +
            '</span>' +
            (r.kode_kegiatan ?
              '<div>Kegiatan: ' + lolosHtml(r.kode_kegiatan) + ' — ' +
              lolosHtml(r.nama_kegiatan || '-') + '</div>' : '') +
            (r.kode_rekening ?
              '<div>Rekening: ' + lolosHtml(r.kode_rekening) + ' — ' +
              lolosHtml(r.nama_rekening || '-') + '</div>' : '');
          html += '<tr><td class="text-nowrap">' + lolosHtml(r.tanggal || '') + '</td>' +
            '<td>' + lolosHtml(r.no_bukti || '-') + '</td>' +
            '<td><span data-item-nama="' + r.id + '" data-rincian-item="' + r.id + '"' +
            judulAsliItem + ' style="cursor:pointer">' + lolosHtml(namaItem) + '</span>' +
            tombolNamaBaris +
            (kodeItem.length ?
              '<div class="small text-muted">' + kodeItem.join(' &bull; ') + '</div>' :
              '') +
            '<div class="small text-muted d-none mt-1" data-rincian-isi="' + r.id + '">' +
            isiRincianItem + '</div>' +
            '</td>' +
            '<td class="text-end">' + fmtVol(r.volume) + '</td>' +
            '<td class="text-end">' + fmtRp(r.harga_satuan) + '</td>' +
            '<td class="text-end">' + fmtRp(r.nominal) + '</td></tr>';
        });
        $('isi-grup-tbody').innerHTML = html;
        $('isi-grup-total').textContent = fmtRp(g.total || 0);
        // Keterangan SPJ (status & VA) untuk peran yang
        // boleh menulis; Bendahara melihatnya dalam mode
        // status saja (tanpa VA & nama); peran baca murni
        // (Kepala Sekolah) melihat status dari lencana di
        // tabel BKU. Status grup
        // berpenerima diturunkan dari penanda selesai
        // penerima — saklar diganti teks turunan; grup
        // tanpa penerima memakai saklar meta seperti
        // biasa. Isian VA hanya untuk grup SIPLah.
        isiGrupSpjStatus = g.status || 'belum';
        isiGrupSpjJumlahPenerima = Number(g.jumlah_penerima || 0);
        isiGrupSpjSiplah = !!g.siplah;
        // Bendahara (bisa_status tanpa bisa_tulis)
        // melihat bagian yang sama dalam mode status
        // saja: tanpa isian VA & nama tampilan.
        isiGrupStatusSaja = !res.bisa_tulis && !!res.bisa_status;
        var tampilSpj = !!res.bisa_tulis || !!res.bisa_status;
        $('isi-grup-spj').classList.toggle('d-none', !tampilSpj);
        if (tampilSpj) {
          isiGrupSpjBarisId = g.baris_id;
          $('isi-grup-spj-gagal').classList.add('d-none');
          var turunanSpj = $('isi-grup-status-turunan');
          var bungkusStatusSpj = $('isi-grup-status-wrap');
          if (isiGrupSpjJumlahPenerima > 0) {
            var stSpj = g.status_tampil || 'belum';
            var teksSpj = stSpj === 'selesai' ? 'Selesai' :
              (stSpj === 'sebagian' ?
                'Selesai Sebagian — ' + Number(g.jumlah_selesai || 0) + ' dari ' +
                isiGrupSpjJumlahPenerima + ' penerima' :
                'Belum Selesai');
            var kelasSpj = stSpj === 'selesai' ? 'bg-success' :
              (stSpj === 'sebagian' ? 'bg-warning text-dark' : 'bg-secondary');
            turunanSpj.innerHTML = '<span class="badge ' + kelasSpj + '">' + lolosHtml(teksSpj) + '</span>' +
              ' <span class="small text-muted">diatur per penerima</span>';
            turunanSpj.classList.remove('d-none');
            bungkusStatusSpj.classList.add('d-none');
          } else {
            turunanSpj.classList.add('d-none');
            turunanSpj.innerHTML = '';
            bungkusStatusSpj.classList.remove('d-none');
            $('isi-grup-status').checked = (isiGrupSpjStatus === 'selesai');
          }
          $('isi-grup-va').classList.toggle('d-none', !isiGrupSpjSiplah || isiGrupStatusSaja);
          if (isiGrupSpjSiplah) {
            $('isi-grup-va-input').value = g.nomor_va || '';
          }
          // Nama tampilan grup hanya untuk grup bawaan
          // ARKAS berisi beberapa item — grup manual
          // sudah punya nama alias grupnya sendiri di
          // bagian bawah modal, dan grup satu baris
          // memakai nama uraian BKU barisnya sendiri
          // (pensil per item / pensil di tabel BKU).
          isiGrupManualAktif = !!g.manual;
          isiGrupSatuBaris = !isiGrupManualAktif && (g.jumlah_baris || 0) === 1;
          $('isi-grup-nama-tampil-wrap').classList.toggle('d-none',
            isiGrupManualAktif || isiGrupStatusSaja || isiGrupSatuBaris);
          if (!isiGrupManualAktif) {
            $('isi-grup-nama-tampil').value = g.nama || '';
          }
          // Tombol simpan selalu berguna: nama tampilan
          // bisa diubah pada semua grup bawaan, selain
          // saklar status (grup tanpa penerima) dan
          // isian VA (grup SIPLah).
          $('isi-grup-spj-simpan').classList.remove('d-none');
        } else {
          isiGrupSpjBarisId = null;
        }
        if (bisaTulisGrup && g.manual) {
          $('isi-grup-nama').value = g.nama_alias || '';
          $('isi-grup-tulis').classList.remove('d-none');
        }
      } catch (e) {
        tampilGalat('isi-grup-galat', e.message);
      }
    }

    document.addEventListener('click', function(e) {
      var btn = e.target.closest('[data-grup-anggota]');
      if (!btn) return;
      bukaIsiGrup(parseInt(btn.getAttribute('data-id'), 10));
    });

    // Perbarui lencana status & VA pada baris tabel grup
    // yang uraiannya diklik (tanpa muat ulang halaman):
    // status menurut status_tampil (Selesai / Selesai
    // Sebagian / Belum Selesai), VA seperti sebelumnya.
    function segarkanMetaDiBaris(barisId, statusTampil, nomorVa, namaPenerima) {
      var btn = document.querySelector('[data-grup-anggota][data-id="' + barisId + '"]');
      var tr = btn ? btn.closest('tr') : null;
      var wadah = tr ? tr.querySelector('.meta-grup-baris') : null;
      if (!wadah) return;
      // Nama penerima (bila dikirim pemanggil, mis.
      // simpan keterangan SIPLah): kolom Toko/Penerima
      // menampilkan nama penerima pertama + sisa
      // jumlahnya, atau nama toko nota bila penerima
      // sudah tidak ada — sama seperti gambar awal
      // tabel dan editor penerima.
      if (Array.isArray(namaPenerima)) {
        var elNama = tr.querySelector('.nama-tampil-baris');
        if (elNama) {
          var namaTokoAsli = elNama.getAttribute('data-nama-toko') || '';
          if (namaPenerima.length) {
            elNama.innerHTML = lolosHtml(namaPenerima[0]) +
              (namaPenerima.length > 1 ?
                ' <span class="text-muted small">+' + (namaPenerima.length - 1) + ' lainnya</span>' :
                '');
          } else {
            elNama.textContent = namaTokoAsli || '-';
          }
        }
      }
      var lencanaStatus = wadah.querySelector('.lencana-status-grup');
      if (!lencanaStatus) {
        lencanaStatus = document.createElement('span');
        var vaAda = wadah.querySelector('.lencana-va-grup');
        if (vaAda) {
          wadah.insertBefore(lencanaStatus, vaAda);
        } else {
          wadah.appendChild(lencanaStatus);
        }
      }
      if (statusTampil === 'selesai') {
        lencanaStatus.className = 'badge lencana-status-grup bg-success';
        lencanaStatus.textContent = 'Selesai';
      } else if (statusTampil === 'sebagian') {
        lencanaStatus.className = 'badge lencana-status-grup bg-warning text-dark';
        lencanaStatus.textContent = 'Selesai Sebagian';
      } else {
        lencanaStatus.className = 'badge lencana-status-grup bg-secondary';
        lencanaStatus.textContent = 'Belum Selesai';
      }
      var lencanaVa = wadah.querySelector('.lencana-va-grup');
      if (nomorVa) {
        if (!lencanaVa) {
          lencanaVa = document.createElement('span');
          lencanaVa.className = 'small text-muted lencana-va-grup';
          wadah.appendChild(lencanaVa);
        }
        lencanaVa.textContent = 'VA: ' + nomorVa;
      } else if (lencanaVa) {
        lencanaVa.remove();
      }
    }

    // Simpan keterangan SPJ grup lewat endpoint meta grup:
    // status dari saklar (grup tanpa penerima) atau status
    // payload terakhir apa adanya (grup berpenerima —
    // status tampilnya diturunkan dari penerima, bukan
    // dari meta); nomor VA hanya dikirim bila grup SIPLah;
    // nama tampilan dikirim untuk grup bawaan (bukan
    // grup manual).
    $('isi-grup-spj-simpan').addEventListener('click', async function() {
      if (!isiGrupSpjBarisId) return;
      var btn = $('isi-grup-spj-simpan');
      var kotakGagal = $('isi-grup-spj-gagal');
      kotakGagal.classList.add('d-none');
      btn.disabled = true;
      try {
        var payloadSpj = {
          status: isiGrupSpjJumlahPenerima > 0 ?
            isiGrupSpjStatus :
            ($('isi-grup-status').checked ? 'selesai' : 'belum')
        };
        // Mode status saja (Bendahara): hanya status
        // yang dikirim — VA & nama tidak ikut.
        if (isiGrupSpjSiplah && !isiGrupStatusSaja) {
          payloadSpj.nomor_va = $('isi-grup-va-input').value.trim() || null;
        }
        if (!isiGrupManualAktif && !isiGrupStatusSaja && !isiGrupSatuBaris) {
          payloadSpj.nama = $('isi-grup-nama-tampil').value.trim() || null;
        }
        var res = await kirimGrup(urlDasarGrup + '/' + isiGrupSpjBarisId + '/penerima-grup', 'PUT', payloadSpj);
        isiGrupSpjStatus = res.status || isiGrupSpjStatus;
        segarkanMetaDiBaris(isiGrupSpjBarisId, res.status_tampil, res.nomor_va);
        if (!isiGrupManualAktif && !isiGrupSatuBaris) {
          // Segarkan teks uraian baris tabel & judul
          // modal mengikuti nama tampilan tersimpan.
          var btnUraianGrup = document.querySelector(
            '[data-grup-anggota][data-id="' + isiGrupSpjBarisId + '"]');
          if (btnUraianGrup) {
            btnUraianGrup.textContent = res.nama || isiGrupNamaBawaan;
          }
          $('isi-grup-judul').textContent = res.nama || isiGrupNamaBawaan || 'Isi Grup';
        }
        btn.textContent = 'Tersimpan';
        setTimeout(function() { btn.textContent = 'Simpan Keterangan'; }, 1500);
      } catch (e) {
        kotakGagal.textContent = (e && e.message) || 'Gagal menyimpan keterangan SPJ.';
        kotakGagal.classList.remove('d-none');
      } finally {
        btn.disabled = false;
      }
    });

    // Rincian item modal isi grup: klik teks nama /
    // kode kegiatan / kode rekening membuka-tutup
    // blok rincian item itu (nama asli, nama
    // kegiatan, nama rekening). Menyorot teksnya
    // menampilkan nama lewat tooltip (atribut
    // title pada teks yang sama).
    document.addEventListener('click', function(e) {
      var pemicuRincian = e.target.closest('[data-rincian-item]');
      if (!pemicuRincian) return;
      var isiRincian = document.querySelector(
        '[data-rincian-isi="' + pemicuRincian.getAttribute('data-rincian-item') + '"]');
      if (isiRincian) {
        isiRincian.classList.toggle('d-none');
      }
    });

    // Keterangan SIPLah cepat dari lencana SIPLah di
    // tabel: klik lencana membuka modal berisi nomor
    // VA, pilihan toko penerima, dan saklar Selesai
    // grup. Keadaan grup dibaca segar dari
    // grup-anggota. Peran tulis mengisi ketiganya;
    // Bendahara (bisa_status tanpa bisa_tulis) hanya
    // menggerakkan saklar Selesai — VA dan toko
    // tampil lihat saja.
    var vaEditBarisId = null;
    var vaBisaTulis = true;
    var vaPetunjukBawaan = $('va-siplah-petunjuk').textContent;
    var vaTokoPetunjukBawaan = $('va-siplah-toko-petunjuk').textContent;

    document.addEventListener('click', async function(e) {
      var btnVa = e.target.closest('[data-va-siplah]');
      if (!btnVa) return;
      vaEditBarisId = parseInt(btnVa.getAttribute('data-id'), 10);
      vaBisaTulis = true;
      tampilGalat('va-siplah-gagal', '');
      $('va-siplah-info').textContent = 'Memuat…';
      $('va-siplah-input').value = '';
      $('va-siplah-input').readOnly = false;
      $('va-siplah-toko').innerHTML = '<option value="">— Belum dipilih —</option>';
      $('va-siplah-toko').disabled = false;
      $('va-siplah-selesai').checked = false;
      $('va-siplah-selesai').disabled = false;
      $('va-siplah-simpan').classList.remove('d-none');
      $('va-siplah-petunjuk').textContent = vaPetunjukBawaan;
      $('va-siplah-toko-petunjuk').textContent = vaTokoPetunjukBawaan;
      bootstrap.Modal.getOrCreateInstance($('modal-va-siplah')).show();
      try {
        var resVa = await kirimGrup(urlDasarGrup + '/' + vaEditBarisId + '/grup-anggota', 'GET');
        var gVa = resVa.grup || {};
        vaEditBarisId = gVa.baris_id || vaEditBarisId;
        $('va-siplah-input').value = gVa.nomor_va || '';
        $('va-siplah-info').textContent = (gVa.jumlah_baris || 1) + ' baris • total ' +
          fmtRp(gVa.total || 0) +
          (gVa.nama_toko_nota ? ' • toko pada nota: ' + gVa.nama_toko_nota : '');
        // Saklar Selesai mengikuti status tampil grup:
        // menyala hanya bila seluruh grup selesai.
        $('va-siplah-selesai').checked = (gVa.status_tampil === 'selesai');
        // Pilihan toko dari daftar induk toko; yang
        // terpasang terpilih. Bila belum ada snapshot
        // toko tetapi nama toko nota cocok persis
        // dengan satu induk toko, induk itu disarankan
        // terpilih (baru tersimpan saat Simpan).
        var daftarToko = gVa.daftar_toko || [];
        var tokoTerpasang = gVa.toko_penerima || null;
        var terpilih = tokoTerpasang ? String(tokoTerpasang.penerima_id || '') : '';
        if (!terpilih && gVa.nama_toko_nota) {
          var cocokNota = daftarToko.filter(function(t) {
            return (t.nama || '').trim().toLowerCase() ===
              String(gVa.nama_toko_nota).trim().toLowerCase();
          });
          if (cocokNota.length === 1) terpilih = String(cocokNota[0].id);
        }
        var opsiToko = '<option value="">— Belum dipilih —</option>';
        daftarToko.forEach(function(t) {
          opsiToko += '<option value="' + t.id + '"' +
            (String(t.id) === terpilih ? ' selected' : '') + '>' +
            lolosHtml(t.nama || '-') +
            (t.pemilik ? ' (' + lolosHtml(t.pemilik) + ')' : '') + '</option>';
        });
        // Snapshot toko lama yang induknya sudah tidak
        // ada di daftar tetap ditampilkan sebagai
        // pilihan terpilih agar tidak hilang diam-diam.
        if (tokoTerpasang && !terpilih) {
          opsiToko += '<option value="tersimpan" selected>' + lolosHtml(tokoTerpasang.nama || '-') +
            ' (tersimpan, tidak ada di daftar toko)</option>';
        }
        $('va-siplah-toko').innerHTML = opsiToko;
        if (!daftarToko.length && !tokoTerpasang) {
          $('va-siplah-toko-petunjuk').textContent =
            'Belum ada toko di daftar penerima — tambahkan dulu lewat Daftar Penerima pada baris belanja lain.';
        }
        // Mode Bendahara: VA dan toko lihat saja,
        // saklar Selesai tetap bisa digerakkan.
        vaBisaTulis = !!resVa.bisa_tulis;
        if (!vaBisaTulis) {
          $('va-siplah-input').readOnly = true;
          $('va-siplah-toko').disabled = true;
          $('va-siplah-petunjuk').textContent =
            'Mode lihat — nomor VA dan toko penerima hanya dapat diisi atau diubah Admin / Operator Sekolah.';
        }
      } catch (errVa) {
        $('va-siplah-info').textContent = '';
        tampilGalat('va-siplah-gagal', (errVa && errVa.message) || 'Gagal memuat data grup.');
      }
    });

    $('va-siplah-simpan').addEventListener('click', async function() {
      if (!vaEditBarisId) return;
      var btnSimpanVa = $('va-siplah-simpan');
      tampilGalat('va-siplah-gagal', '');
      btnSimpanVa.disabled = true;
      try {
        var payloadVa = {
          status: $('va-siplah-selesai').checked ? 'selesai' : 'belum'
        };
        // VA dan toko hanya dikirim peran tulis;
        // Bendahara mengirim status saja (server pun
        // mengabaikan kedua kunci itu untuknya).
        if (vaBisaTulis) {
          payloadVa.nomor_va = $('va-siplah-input').value.trim() || null;
          var tokoDipilih = $('va-siplah-toko').value;
          // 'tersimpan' = snapshot toko lama tanpa
          // induk: kunci toko tidak dikirim agar
          // snapshot itu tidak ikut terlepas.
          if (tokoDipilih !== 'tersimpan') {
            payloadVa.toko_penerima_id = tokoDipilih ? parseInt(tokoDipilih, 10) : null;
          }
        }
        var resSimpanVa = await kirimGrup(
          urlDasarGrup + '/' + vaEditBarisId + '/siplah', 'PUT', payloadVa);
        segarkanMetaDiBaris(vaEditBarisId, resSimpanVa.status_tampil, resSimpanVa.nomor_va,
          resSimpanVa.nama_penerima);
        bootstrap.Modal.getOrCreateInstance($('modal-va-siplah')).hide();
        if (typeof Swal !== 'undefined') {
          Swal.fire({
            icon: 'success',
            title: 'Tersimpan',
            text: resSimpanVa.message || 'Keterangan SIPLah diperbarui.',
            timer: 1600,
            showConfirmButton: false
          });
        }
      } catch (errSimpanVa) {
        tampilGalat('va-siplah-gagal', (errSimpanVa && errSimpanVa.message) ||
          'Gagal menyimpan keterangan SIPLah.');
      } finally {
        btnSimpanVa.disabled = false;
      }
    });

    // Nama Tampilan Grup cepat dari pensil di tabel
    // BKU: pensil di BKU mengedit nama tampilan grup
    // ini saja (bukan alias teks — alias hanya di
    // Kertas Kerja). Keadaan grup dibaca segar dari
    // grup-anggota agar status meta yang wajib
    // dikirim balik tidak basi.
    var namaEditBarisId = null;
    var namaEditStatus = 'belum';
    var namaEditBawaan = '';

    document.addEventListener('click', async function(e) {
      var btnNama = e.target.closest('[data-nama-grup]');
      if (!btnNama) return;
      namaEditBarisId = parseInt(btnNama.getAttribute('data-id'), 10);
      namaEditStatus = 'belum';
      namaEditBawaan = '';
      tampilGalat('nama-grup-gagal', '');
      $('nama-grup-info').textContent = 'Memuat…';
      $('nama-grup-input').value = '';
      bootstrap.Modal.getOrCreateInstance($('modal-nama-grup')).show();
      try {
        var resNama = await kirimGrup(urlDasarGrup + '/' + namaEditBarisId + '/grup-anggota', 'GET');
        var gNama = resNama.grup || {};
        namaEditBarisId = gNama.baris_id || namaEditBarisId;
        namaEditStatus = gNama.status || 'belum';
        namaEditBawaan = (resNama.baris && resNama.baris[0]) ?
          (resNama.baris[0].alias || resNama.baris[0].uraian || '') : '';
        $('nama-grup-input').value = gNama.nama || '';
        $('nama-grup-info').textContent = 'Uraian asli: ' +
          ((resNama.baris && resNama.baris[0] ? resNama.baris[0].uraian : '') || '-') +
          ' • ' + (gNama.jumlah_baris || 1) + ' baris • total ' + fmtRp(gNama.total || 0);
      } catch (errNama) {
        $('nama-grup-info').textContent = '';
        tampilGalat('nama-grup-gagal', (errNama && errNama.message) || 'Gagal memuat data grup.');
      }
    });

    $('nama-grup-simpan').addEventListener('click', async function() {
      if (!namaEditBarisId) return;
      var btnSimpanNama = $('nama-grup-simpan');
      tampilGalat('nama-grup-gagal', '');
      btnSimpanNama.disabled = true;
      try {
        var resSimpanNama = await kirimGrup(
          urlDasarGrup + '/' + namaEditBarisId + '/penerima-grup', 'PUT', {
            status: namaEditStatus,
            nama: $('nama-grup-input').value.trim() || null
          });
        var btnUraianNama = document.querySelector(
          '[data-grup-anggota][data-id="' + namaEditBarisId + '"]');
        if (btnUraianNama) {
          btnUraianNama.textContent = resSimpanNama.nama || namaEditBawaan;
        }
        bootstrap.Modal.getOrCreateInstance($('modal-nama-grup')).hide();
      } catch (errSimpanNama) {
        tampilGalat('nama-grup-gagal', (errSimpanNama && errSimpanNama.message) ||
          'Gagal menyimpan nama tampilan grup.');
      } finally {
        btnSimpanNama.disabled = false;
      }
    });

    // ── Nama uraian BKU per baris ──
    // Pensil baris tunggal di tabel BKU (data-dari=
    // "tabel") dan pensil per item di modal isi grup
    // (data-dari="grup") membuka modal yang sama. Nama
    // tersimpan melekat pada baris itu sendiri lewat
    // endpoint nama-baris; sesudah simpan, tampilan
    // asal pensil disegarkan tanpa muat ulang.
    var namaBarisId = null;
    var namaBarisDari = null;
    var namaBarisUraianAsli = '';
    var namaBarisTombol = null;

    document.addEventListener('click', function(e) {
      var btnBaris = e.target.closest('[data-nama-baris]');
      if (!btnBaris) return;
      namaBarisId = parseInt(btnBaris.getAttribute('data-id'), 10);
      namaBarisDari = btnBaris.getAttribute('data-dari') || 'tabel';
      namaBarisUraianAsli = btnBaris.getAttribute('data-uraian') || '';
      namaBarisTombol = btnBaris;
      tampilGalat('nama-baris-gagal', '');
      $('nama-baris-info').textContent = 'Uraian asli: ' + (namaBarisUraianAsli || '-');
      $('nama-baris-input').value = btnBaris.getAttribute('data-nama') || '';
      bootstrap.Modal.getOrCreateInstance($('modal-nama-baris')).show();
    });

    $('nama-baris-simpan').addEventListener('click', async function() {
      if (!namaBarisId) return;
      var btnSimpanBaris = $('nama-baris-simpan');
      tampilGalat('nama-baris-gagal', '');
      btnSimpanBaris.disabled = true;
      try {
        var resBaris = await kirimGrup(
          urlDasarGrup + '/' + namaBarisId + '/nama-baris', 'PUT', {
            nama: $('nama-baris-input').value.trim() || null
          });
        if (namaBarisTombol) {
          namaBarisTombol.setAttribute('data-nama', resBaris.nama || '');
        }
        if (namaBarisDari === 'tabel') {
          var btnUraianBaris = document.querySelector(
            '[data-grup-anggota][data-id="' + namaBarisId + '"]');
          if (btnUraianBaris) {
            btnUraianBaris.textContent = resBaris.nama_tampil || namaBarisUraianAsli;
          }
        } else {
          var spanNama = document.querySelector(
            '[data-item-nama="' + namaBarisId + '"]');
          var tampilBaruItem = resBaris.nama_tampil || namaBarisUraianAsli;
          if (spanNama) {
            spanNama.textContent = tampilBaruItem;
            spanNama.title = tampilBaruItem !== namaBarisUraianAsli ?
              'Asli: ' + namaBarisUraianAsli : '';
          }
          var spanAsli = document.querySelector(
            '[data-item-asli="' + namaBarisId + '"]');
          if (spanAsli) {
            spanAsli.innerHTML = tampilBaruItem !== namaBarisUraianAsli ?
              '<div>Asli: ' + lolosHtml(namaBarisUraianAsli) + '</div>' : '';
          }
        }
        bootstrap.Modal.getOrCreateInstance($('modal-nama-baris')).hide();
      } catch (errBaris) {
        tampilGalat('nama-baris-gagal', (errBaris && errBaris.message) ||
          'Gagal menyimpan nama uraian BKU.');
      } finally {
        btnSimpanBaris.disabled = false;
      }
    });

    var btnNamaGrup = $('btn-simpan-nama-grup');
    if (btnNamaGrup) {
      btnNamaGrup.addEventListener('click', async function() {
        if (!isiGrupManualId) return;
        var nama = $('isi-grup-nama').value.trim();
        if (!nama) {
          tampilGalat('isi-grup-galat', 'Nama alias wajib diisi.');
          return;
        }
        try {
          await kirimGrup(urlDasarGrup + '/grup-manual/' + isiGrupManualId + '/nama', 'POST', {
            nama: nama
          });
          location.reload();
        } catch (e) {
          tampilGalat('isi-grup-galat', e.message);
        }
      });
    }

    var btnBatalGrup = $('btn-batal-grup');
    if (btnBatalGrup) {
      btnBatalGrup.addEventListener('click', async function() {
        if (!isiGrupId) return;
        if (!confirm('Kembalikan grup ini ke pengelompokan ARKAS? Penerima & status grup ini akan dipindahkan ke grup nota baris pertamanya.')) return;
        try {
          await kirimGrup(urlDasarGrup + '/grup-manual/batal', 'POST', {
            baris_id: isiGrupId
          });
          location.reload();
        } catch (e) {
          tampilGalat('isi-grup-galat', e.message);
        }
      });
    }

    segarkanBilah();
  })();
</script>
