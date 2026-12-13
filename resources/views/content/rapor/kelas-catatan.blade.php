@extends('layouts/layoutMaster')

@section('title', 'Catatan Wali Kelas')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.simpan-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Rapor Kelas</a>
  </div>

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Catatan Wali Kelas — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
      @if ($aiAktif && $bolehUbah)
        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-catatan-ai-semua"><i class="ri ri-sparkling-line me-1"></i>Susun Catatan dengan AI</button>
      @endif
    </div>
    <div class="card-body">
      @if ($aiAktif && $adalahWali)
        <div class="alert alert-info">
          Tombol <strong>AI</strong> per siswa menyusun catatan dari data (kotak kosong) atau merapikan
          catatan yang sudah Anda tulis. Hasilnya selalu ditampilkan dulu sebagai draf dan baru
          tersimpan sesudah Anda menekan <strong>Terapkan</strong>. Nama siswa tidak dikirim ke AI.
          <strong>Pesan khusus</strong> per siswa dan <strong>pesan umum sekelas</strong> diisi di
          modal yang muncul saat tombol AI ditekan — hanya untuk AI, tidak tercetak di rapor.
        </div>
      @endif
      <form method="POST" action="{{ route('rapor.kelas.pelengkap', $rombel->id) }}" class="form-simpan-ajax" id="form-catatan">
        @csrf
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th style="min-width:12rem">Siswa</th>
                <th>Catatan Wali Kelas</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr class="baris-catatan" data-anggota="{{ $a->id }}">
                  <td>{{ $loop->iteration }}</td>
                  <td>
                    {{ $a->siswa?->nama_siswa ?? '-' }}
                    @if ($pelengkap[$a->id]->catatan_ai ?? false)<span class="badge bg-label-warning badge-disunting">Disunting</span>@endif
                    @if ($pelengkap[$a->id]->catatan_nilai_berubah ?? false)<span class="badge bg-label-danger badge-nilai-berubah" title="Nilai berubah sesudah catatan AI dibuat — catatan belum mengikuti nilai terbaru. Susun ulang dengan AI atau sunting manual.">Nilai Berubah</span>@endif
                  </td>
                  <td>
                    <div class="d-flex gap-2 align-items-start">
                      <textarea class="form-control form-control-sm teks-catatan" rows="2" maxlength="1000" name="lengkap[{{ $a->id }}][catatan]"
                        placeholder="Catatan untuk {{ $a->siswa?->nama_siswa ?? 'siswa' }}…" @if (!$bolehUbah) disabled @endif>{{ $pelengkap[$a->id]->catatan_wali ?? '' }}</textarea>
                      @if ($aiAktif && $bolehUbah)
                        <button type="button" class="btn btn-outline-primary btn-sm btn-catatan-ai-satu" title="Susun/rapikan catatan dengan AI"
                                data-url="{{ route('rapor.kelas.catatan.ai', [$rombel->id, $a->id]) }}"
                                data-nama="{{ $a->siswa?->nama_siswa ?? 'siswa ini' }}"><i class="ri ri-sparkling-line"></i></button>
                      @endif
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary mt-3" @if (!$bolehUbah) disabled @endif>Simpan Catatan</button>
      </form>
    </div>
  </div>

  @if ($aiAktif && $bolehUbah)
    {{-- Modal persiapan AI massal: pesan umum di atas, pesan khusus per siswa di bawah. --}}
    <div class="modal fade" id="modal-catatan-ai-persiapan" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Susun Catatan dengan AI</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted">Pesan di bawah ini hanya untuk AI, tidak tercetak di rapor.
              Pesan khusus per siswa menang atas pesan umum sekelas. Keduanya boleh dikosongkan.
              Pesan tersimpan saat <strong>Generate</strong> ditekan.</p>
            <div class="mb-3">
              <label class="form-label" for="persiapan-pesan-umum"><strong>Pesan Umum Sekelas</strong></label>
              <textarea class="form-control form-control-sm" rows="2" maxlength="1000" id="persiapan-pesan-umum"
                placeholder="Mis. semester ini kelas banyak mengikuti kegiatan literasi…">{{ $pesanUmum }}</textarea>
            </div>
            <h6 class="mt-4">Pesan Khusus per Siswa</h6>
            @foreach ($anggota as $a)
              <div class="row g-2 align-items-start mb-2">
                <div class="col-sm-4">
                  <label class="form-label mb-0 pt-1" for="persiapan-khusus-{{ $a->id }}">{{ $loop->iteration }}. {{ $a->siswa?->nama_siswa ?? '-' }}</label>
                </div>
                <div class="col-sm-8">
                  <textarea class="form-control form-control-sm persiapan-pesan-khusus" rows="1" maxlength="1000"
                    id="persiapan-khusus-{{ $a->id }}" data-anggota="{{ $a->id }}"
                    placeholder="Mis. semester ini sering membantu teman…">{{ $pelengkap[$a->id]->pesan_khusus ?? '' }}</textarea>
                </div>
              </div>
            @endforeach
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-primary" id="btn-catatan-generate-semua"><i class="ri ri-sparkling-line me-1"></i>Generate</button>
          </div>
        </div>
      </div>
    </div>

    {{-- Modal persiapan AI satu siswa. --}}
    <div class="modal fade" id="modal-catatan-ai-persiapan-satu" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Catatan AI — <span id="persiapan-satu-nama"></span></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted">Pesan di bawah ini hanya untuk AI, tidak tercetak di rapor.
              Pesan khusus menang atas pesan umum sekelas. Keduanya boleh dikosongkan.
              Pesan tersimpan saat <strong>Generate</strong> ditekan.</p>
            <div class="mb-3">
              <label class="form-label" for="persiapan-satu-pesan-khusus"><strong>Pesan Khusus Siswa Ini</strong></label>
              <textarea class="form-control form-control-sm" rows="2" maxlength="1000" id="persiapan-satu-pesan-khusus"
                placeholder="Mis. baru pindah semester ini; orang tua minta ditekankan kedisiplinan…"></textarea>
            </div>
            <div class="mb-0">
              <label class="form-label" for="persiapan-satu-pesan-umum"><strong>Pesan Umum Sekelas</strong></label>
              <textarea class="form-control form-control-sm" rows="2" maxlength="1000" id="persiapan-satu-pesan-umum"
                placeholder="Berlaku untuk semua siswa…"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-primary" id="btn-catatan-generate-satu"><i class="ri ri-sparkling-line me-1"></i>Generate</button>
          </div>
        </div>
      </div>
    </div>
  @endif

  {{-- Modal hasil AI satu siswa: sebelum vs sesudah. --}}
  <div class="modal fade" id="modal-catatan-ai-satu" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Draf Catatan AI — <span id="catatan-ai-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="alert alert-warning d-none" id="catatan-ai-kurang"></p>
          <h6 class="text-muted">Sebelum</h6>
          <p class="border rounded p-3" id="catatan-ai-sebelum"></p>
          <h6 class="text-muted">Sesudah (draf AI)</h6>
          <p class="border rounded p-3 mb-0" id="catatan-ai-sesudah"></p>
          <p class="text-muted small mt-2 mb-0">Terapkan menyimpan draf ini sebagai catatan wali siswa (berpenanda Disunting).</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="catatan-ai-terapkan">Terapkan</button>
        </div>
      </div>
    </div>
  </div>

  {{-- Modal draf AI massal: centang + Pilih Semua. --}}
  <div class="modal fade" id="modal-catatan-draf-ai" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Draf Catatan AI</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted" id="catatan-draf-pesan"></p>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="catatan-pilih-semua" checked>
            <label class="form-check-label" for="catatan-pilih-semua"><strong>Pilih Semua</strong></label>
          </div>
          <div id="catatan-draf-daftar"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="catatan-draf-terapkan">Terapkan Terpilih</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (function () {
      var csrf = '{{ csrf_token() }}';
      var urlTerapkan = @json(route('rapor.kelas.catatan.ai_terapkan', $rombel->id));
      var urlSimpanPesan = @json(route('rapor.kelas.catatan.ai_pesan', $rombel->id));
      function galat(pesan) { Swal.fire({ icon: 'error', title: 'Gagal', text: pesan || 'Terjadi gangguan. Coba lagi.' }); }
      function spinner() {
        Swal.fire({ title: 'Menyusun Catatan', text: 'AI sedang menyusun catatan, mohon tunggu...',
          allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
          didOpen: function () { Swal.showLoading(); } });
      }
      function minta(url, fd) {
        return fetch(url, {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
          body: fd
        }).then(function (r) {
          return r.json().catch(function () { return {}; })
            .then(function (j) { return { ok: r.ok, status: r.status, data: j }; });
        });
      }
      // Keadaan pesan tinggal di modal persiapan massal; modal
      // satu siswa membaca/menulis ke tempat yang sama agar
      // keduanya selalu sinkron tanpa memuat ulang halaman.
      function pesanUmum() {
        var el = document.getElementById('persiapan-pesan-umum');
        return el ? el.value : '';
      }
      function khususDariModal(anggotaId) {
        var el = document.querySelector('.persiapan-pesan-khusus[data-anggota="' + anggotaId + '"]');
        return el ? el.value : '';
      }
      function simpanPesan(items, umum) {
        var fd = new FormData();
        fd.append('items_json', JSON.stringify(items));
        fd.append('pesan_umum', umum);
        return minta(urlSimpanPesan, fd).then(function (hasil) {
          if (!hasil.ok || !hasil.data.ok) {
            galat(hasil.data.pesan || hasil.data.message || 'Pesan untuk AI gagal disimpan.');
            return false;
          }
          return true;
        }).catch(function () { galat('Pesan untuk AI gagal disimpan karena gangguan jaringan.'); return false; });
      }
      function tandaiDisunting(wadah) {
        if (!wadah.querySelector('.badge-disunting')) {
          var b = document.createElement('span');
          b.className = 'badge bg-label-warning badge-disunting';
          b.textContent = 'Disunting';
          wadah.children[1].appendChild(b);
        }
        var nb = wadah.querySelector('.badge-nilai-berubah');
        if (nb) nb.remove();
      }
      function terapkanItems(items, selesai) {
        var fd = new FormData();
        fd.append('items_json', JSON.stringify(items));
        return minta(urlTerapkan, fd).then(function (hasil) {
          if (!hasil.ok || !hasil.data.ok) { galat(hasil.data.pesan); return false; }
          (hasil.data.items || []).forEach(function (item) {
            var wadah = document.querySelector('.baris-catatan[data-anggota="' + item.anggota_id + '"]');
            if (wadah) {
              wadah.querySelector('.teks-catatan').value = item.teks;
              tandaiDisunting(wadah);
            }
          });
          if (selesai) selesai(hasil.data);
          return true;
        }).catch(function () { galat(); return false; });
      }

      var drafSatu = null;
      function generateSatu(btn, paksa, khusus, umum) {
        var wadah = btn.closest('.baris-catatan');
        var sebelum = wadah.querySelector('.teks-catatan').value.trim();
        btn.disabled = true;
        spinner();
        var fd = new FormData();
        fd.append('catatan', sebelum);
        fd.append('pesan_khusus', khusus);
        fd.append('pesan_umum', umum);
        if (paksa) fd.append('paksa', '1');
        minta(btn.getAttribute('data-url'), fd).then(function (hasil) {
          btn.disabled = false;
          Swal.close();
          if (!hasil.ok || !hasil.data.ok) {
            if (hasil.data.perlu_konfirmasi) {
              Swal.fire({
                icon: 'warning',
                title: 'Data Pelengkap Belum Lengkap',
                text: hasil.data.pesan + ' Lanjut menyusun catatan, atau lengkapi dulu datanya?',
                showCancelButton: true,
                confirmButtonText: 'Lanjut Susun',
                cancelButtonText: 'Lengkapi Dulu'
              }).then(function (pilih) { if (pilih.isConfirmed) generateSatu(btn, true, khusus, umum); });
              return;
            }
            galat(hasil.data.pesan);
            return;
          }
          drafSatu = {
            anggota_id: parseInt(wadah.getAttribute('data-anggota'), 10),
            teks: hasil.data.teks,
            pesan_khusus: khusus
          };
          document.getElementById('catatan-ai-nama').textContent = btn.getAttribute('data-nama') || '';
          document.getElementById('catatan-ai-sebelum').textContent = sebelum || '(kosong — disusun dari data)';
          document.getElementById('catatan-ai-sesudah').textContent = hasil.data.teks;
          var kurangEl = document.getElementById('catatan-ai-kurang');
          if (hasil.data.kurang && hasil.data.kurang.length) {
            kurangEl.textContent = 'Data pelengkap yang belum ada: ' + hasil.data.kurang.join(', ') + '.';
            kurangEl.classList.remove('d-none');
          } else {
            kurangEl.classList.add('d-none');
          }
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-satu')).show();
        }).catch(function () { btn.disabled = false; Swal.close(); galat(); });
      }
      var btnSatuAktif = null;
      document.querySelectorAll('.btn-catatan-ai-satu').forEach(function (btn) {
        btn.addEventListener('click', function () {
          btnSatuAktif = btn;
          var anggotaId = btn.closest('.baris-catatan').getAttribute('data-anggota');
          document.getElementById('persiapan-satu-nama').textContent = btn.getAttribute('data-nama') || '';
          document.getElementById('persiapan-satu-pesan-khusus').value = khususDariModal(anggotaId);
          document.getElementById('persiapan-satu-pesan-umum').value = pesanUmum();
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-persiapan-satu')).show();
        });
      });
      var btnGenerateSatu = document.getElementById('btn-catatan-generate-satu');
      if (btnGenerateSatu) {
        btnGenerateSatu.addEventListener('click', function () {
          if (!btnSatuAktif) return;
          var btn = btnSatuAktif;
          var anggotaId = parseInt(btn.closest('.baris-catatan').getAttribute('data-anggota'), 10);
          var khusus = document.getElementById('persiapan-satu-pesan-khusus').value;
          var umum = document.getElementById('persiapan-satu-pesan-umum').value;
          // Sinkronkan kembali ke modal massal.
          var khususMassal = document.querySelector('.persiapan-pesan-khusus[data-anggota="' + anggotaId + '"]');
          if (khususMassal) khususMassal.value = khusus;
          var umumMassal = document.getElementById('persiapan-pesan-umum');
          if (umumMassal) umumMassal.value = umum;
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-persiapan-satu')).hide();
          spinner();
          simpanPesan([{ anggota_id: anggotaId, pesan_khusus: khusus }], umum).then(function (tersimpan) {
            if (!tersimpan) { Swal.close(); return; }
            generateSatu(btn, false, khusus, umum);
          });
        });
      }
      document.getElementById('catatan-ai-terapkan').addEventListener('click', function () {
        if (!drafSatu) return;
        var btn = this;
        btn.disabled = true;
        terapkanItems([drafSatu], function () {
          drafSatu = null;
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-satu')).hide();
          if (typeof Notyf !== 'undefined') new Notyf().success('Catatan hasil AI tersimpan.');
        }).then(function () { btn.disabled = false; });
      });

      var btnSemua = document.getElementById('btn-catatan-ai-semua');
      if (btnSemua) {
        btnSemua.addEventListener('click', function () {
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-persiapan')).show();
        });
        document.getElementById('btn-catatan-generate-semua').addEventListener('click', function () {
          var isian = [];
          document.querySelectorAll('.baris-catatan').forEach(function (wadah) {
            var anggotaId = parseInt(wadah.getAttribute('data-anggota'), 10);
            isian.push({
              anggota_id: anggotaId,
              catatan: wadah.querySelector('.teks-catatan').value,
              pesan_khusus: khususDariModal(anggotaId)
            });
          });
          var umum = pesanUmum();
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-ai-persiapan')).hide();
          btnSemua.disabled = true;
          spinner();
          simpanPesan(isian.map(function (i) {
            return { anggota_id: i.anggota_id, pesan_khusus: i.pesan_khusus };
          }), umum).then(function (tersimpan) {
            if (!tersimpan) { btnSemua.disabled = false; Swal.close(); return; }
            var fd = new FormData();
            fd.append('items_json', JSON.stringify(isian));
            fd.append('pesan_umum', umum);
            minta(@json(route('rapor.kelas.catatan.ai_semua', $rombel->id)), fd).then(function (hasil) {
              btnSemua.disabled = false;
              Swal.close();
              if (!hasil.ok || !hasil.data.ok) { galat(hasil.data.pesan); return; }
              document.getElementById('catatan-draf-pesan').textContent = hasil.data.pesan;
              var daftar = document.getElementById('catatan-draf-daftar');
              daftar.innerHTML = '';
              hasil.data.items.forEach(function (item) {
                var div = document.createElement('div');
                div.className = 'border rounded p-3 mb-2';
                div.innerHTML = '<div class="form-check"><input class="form-check-input cek-catatan-draf" type="checkbox" checked>' +
                  '<label class="form-check-label fw-semibold"></label></div><p class="mb-0 mt-1"></p>';
                div.querySelector('label').textContent = item.nama;
                if (item.pernah_disunting) {
                  var b = document.createElement('span');
                  b.className = 'badge bg-label-warning ms-2';
                  b.textContent = 'Pernah Disunting';
                  div.querySelector('label').appendChild(b);
                }
                if (item.kurang && item.kurang.length) {
                  var k = document.createElement('span');
                  k.className = 'badge bg-label-danger ms-2';
                  k.textContent = 'Data kurang: ' + item.kurang.join(', ');
                  div.querySelector('label').appendChild(k);
                }
                div.querySelector('p').textContent = item.teks;
                div.querySelector('.cek-catatan-draf').dataset.item = JSON.stringify({
                  anggota_id: item.anggota_id,
                  teks: item.teks,
                  pesan_khusus: khususDariModal(item.anggota_id)
                });
                daftar.appendChild(div);
              });
              document.getElementById('catatan-pilih-semua').checked = true;
              bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-draf-ai')).show();
            }).catch(function () { btnSemua.disabled = false; Swal.close(); galat(); });
          });
        });
        document.getElementById('catatan-pilih-semua').addEventListener('change', function () {
          var cek = this.checked;
          document.querySelectorAll('.cek-catatan-draf').forEach(function (c) { c.checked = cek; });
        });
        document.getElementById('catatan-draf-terapkan').addEventListener('click', function () {
          var terpilih = [];
          document.querySelectorAll('.cek-catatan-draf:checked').forEach(function (c) {
            terpilih.push(JSON.parse(c.dataset.item));
          });
          if (!terpilih.length) { galat('Belum ada catatan yang dipilih.'); return; }
          var btn = this;
          btn.disabled = true;
          terapkanItems(terpilih, function (data) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-catatan-draf-ai')).hide();
            Swal.fire({ icon: 'success', title: 'Berhasil', text: data.pesan });
          }).then(function () { btn.disabled = false; });
        });
      }
    })();
  </script>

@endsection
