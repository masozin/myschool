@extends('layouts/layoutMaster')

@section('title', 'Deskripsi Kokurikuler')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.simpan-ajax')
  @include('content.rapor.partials.konfirmasi-ajax')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Tema &amp; Kegiatan</a>
  </div>

  <div class="alert alert-info">
    Deskripsi kokurikuler kelompok <strong>{{ $kelompok->nama }}</strong>. Deskripsi disusun dari
    <strong>semua</strong> nilai kokurikuler siswa semester ini (lintas kelompok &amp; kegiatan) dan
    inilah narasi yang tampil di rapor siswa. Deskripsi tersusun otomatis setiap nilai disimpan;
    suntingan manual tidak ditimpa. Tombol <strong>Generate</strong> menyusun ulang semuanya,
    ikon reset per baris mengembalikan satu siswa ke susunan otomatis.
    <a href="{{ route('rapor.koku.nilai.kegiatan', $kelompok->id) }}" class="alert-link">Kembali ke Tema &amp; Kegiatan</a>
  </div>

  @php($semuaTerkunciKoku = $anggota->isNotEmpty() && count($terkunci ?? []) >= $anggota->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciKoku)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta admin/operator membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Deskripsi Kokurikuler per Siswa</h5>
      <div class="d-flex gap-2">
      @if ($aiAktif)
        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-ai-semua" @if ($semuaTerkunciKoku ?? false) disabled @endif><i class="ri ri-sparkling-line me-1"></i>Rapikan Deskripsi dengan AI</button>
      @endif
      <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.koku.nilai.deskripsi.generate', $kelompok->id) }}" data-judul="Susun Ulang Deskripsi" data-pesan="Susun ulang deskripsi semua siswa kelompok ini dari nilai terkininya? Suntingan manual akan tertimpa." data-tombol="Ya, Susun Ulang" data-bahaya="1">
        @csrf
        <button type="submit" class="btn btn-success btn-sm" @if ($semuaTerkunciKoku ?? false) disabled @endif><i class="ri ri-magic-line me-1"></i>Generate Otomatis dari Nilai</button>
      </form>
      </div>
    </div>
    <div class="card-body">
      @if ($anggota->isEmpty())
        <p class="text-muted mb-0">Kelompok ini belum punya anggota. Anggota diatur operator lewat menu Kelompok Kokurikuler.</p>
      @endif
      @if ($anggota->isNotEmpty())
        <form method="POST" action="{{ route('rapor.koku.nilai.deskripsi.simpan', $kelompok->id) }}" class="form-simpan-ajax">
          @csrf
          @foreach ($anggota as $a)
            <div class="mb-3">
              <div class="d-flex align-items-center gap-2 mb-1">
                <label class="form-label fw-semibold mb-0">{{ $loop->iteration }}. {{ $a->siswa?->nama_siswa ?? '-' }}</label>
                @if (isset($manual[$a->id]))<span class="badge bg-label-warning badge-disunting">Disunting</span>@endif
                @if (isset($terkunci[$a->id]))<span class="badge bg-label-danger">Terkunci — rombel terfinalisasi</span>@endif
                @if (!isset($terkunci[$a->id]))
                  <button type="button" class="btn btn-outline-secondary btn-sm btn-reset-deskripsi" title="Reset ke susunan otomatis"
                          data-url="{{ route('rapor.koku.nilai.deskripsi.reset_satu', [$kelompok->id, $a->id]) }}"
                          data-nama="{{ $a->siswa?->nama_siswa ?? 'siswa ini' }}"><i class="ri ri-restart-line"></i></button>
                  @if ($aiAktif)
                    <button type="button" class="btn btn-outline-primary btn-sm btn-ai-satu" title="Rapikan dengan AI"
                            data-url="{{ route('rapor.koku.nilai.deskripsi.ai', [$kelompok->id, $a->id]) }}"
                            data-nama="{{ $a->siswa?->nama_siswa ?? 'siswa ini' }}"><i class="ri ri-sparkling-line"></i></button>
                  @endif
                @endif
              </div>
              <textarea class="form-control" rows="3" maxlength="1000" name="narasi[{{ $a->id }}]" @if (isset($terkunci[$a->id])) disabled @endif placeholder="Belum ada deskripsi — tersusun otomatis sesudah nilai disimpan, atau tulis di sini.">{{ $narasi[$a->id] ?? '' }}</textarea>
            </div>
          @endforeach
          <button type="submit" class="btn btn-primary" @if ($semuaTerkunciKoku ?? false) disabled @endif>Simpan Deskripsi</button>
        </form>
      @endif
    </div>
  </div>

  <script>
    document.querySelectorAll('.btn-reset-deskripsi').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var jalan = function () {
          btn.disabled = true;
          fetch(btn.getAttribute('data-url'), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
          }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, data: j }; });
          }).then(function (hasil) {
            btn.disabled = false;
            if (!hasil.ok || !hasil.data.ok) {
              Swal.fire({ icon: 'error', title: 'Gagal', text: hasil.data.message || 'Terjadi gangguan.' });
              return;
            }
            var wadah = btn.closest('.mb-3');
            wadah.querySelector('textarea').value = hasil.data.teks || '';
            var lencana = wadah.querySelector('.badge-disunting');
            if (lencana) lencana.remove();
            if (typeof Notyf !== 'undefined') new Notyf().success(hasil.data.message);
          }).catch(function () {
            btn.disabled = false;
            Swal.fire({ icon: 'error', title: 'Gagal', text: 'Terjadi gangguan. Coba lagi.' });
          });
        };
        if (typeof Swal === 'undefined') { jalan(); return; }
        Swal.fire({
          icon: 'question',
          title: 'Reset Deskripsi',
          text: 'Kembalikan deskripsi ' + btn.getAttribute('data-nama') + ' ke susunan otomatis? Suntingan manualnya hilang.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Reset',
          cancelButtonText: 'Batal'
        }).then(function (hasil) { if (hasil.isConfirmed) jalan(); });
      });
    });
  </script>


  {{-- Modal hasil rapikan AI satu siswa: sebelum vs sesudah,
       diterapkan hanya bila koordinator menekan Terapkan. --}}
  <div class="modal fade" id="modal-ai-satu" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Hasil Rapikan AI — <span id="ai-satu-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <h6 class="text-muted">Sebelum</h6>
          <p class="border rounded p-3" id="ai-satu-sebelum"></p>
          <h6 class="text-muted">Sesudah (draf AI)</h6>
          <p class="border rounded p-3 mb-0" id="ai-satu-sesudah"></p>
          <p class="text-muted small mt-2 mb-0">Terapkan hanya mengisi kotak deskripsi; belum tersimpan sampai Anda menekan Simpan Deskripsi.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="ai-satu-terapkan">Terapkan</button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modal-draf-ai" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Draf Deskripsi AI</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted" id="draf-ai-pesan"></p>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="ai-semua-pilih-semua" checked>
            <label class="form-check-label" for="ai-semua-pilih-semua"><strong>Pilih Semua</strong></label>
          </div>
          <div id="draf-ai-daftar"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="ai-semua-terapkan">Terapkan Terpilih</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    (function () {
      var csrf = '{{ csrf_token() }}';
      function galat(pesan) { Swal.fire({ icon: 'error', title: 'Gagal', text: pesan || 'Terjadi gangguan. Coba lagi.' }); }
      function spinner(judul) {
        Swal.fire({ title: judul, text: 'AI sedang menyusun deskripsi, mohon tunggu...',
          allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
          didOpen: function () { Swal.showLoading(); } });
      }
      function tandaiDisunting(wadah) {
        if (!wadah.querySelector('.badge-disunting')) {
          var b = document.createElement('span');
          b.className = 'badge bg-label-warning badge-disunting';
          b.textContent = 'Disunting';
          wadah.querySelector('.d-flex').appendChild(b);
        }
      }
      var drafSatu = null;
      document.querySelectorAll('.btn-ai-satu').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var wadah = btn.closest('.mb-3');
          var area = wadah.querySelector('textarea');
          var sebelum = area.value;
          btn.disabled = true;
          spinner('Merapikan Deskripsi');
          var fd = new FormData();
          fd.append('teks', sebelum);
          fetch(btn.getAttribute('data-url'), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            body: fd
          }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); })
          .then(function (hasil) {
            btn.disabled = false;
            Swal.close();
            if (!hasil.ok || !hasil.data.ok) { galat(hasil.data.pesan); return; }
            drafSatu = { area: area, teks: hasil.data.teks || sebelum };
            document.getElementById('ai-satu-nama').textContent = btn.getAttribute('data-nama') || '';
            document.getElementById('ai-satu-sebelum').textContent = sebelum || '(kosong)';
            document.getElementById('ai-satu-sesudah').textContent = drafSatu.teks;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ai-satu')).show();
          }).catch(function () { btn.disabled = false; Swal.close(); galat(); });
        });
      });
      document.getElementById('ai-satu-terapkan').addEventListener('click', function () {
        if (drafSatu) {
          drafSatu.area.value = drafSatu.teks;
          drafSatu = null;
          if (typeof Notyf !== 'undefined') new Notyf().success('Draf AI diterapkan ke kotak deskripsi. Tekan Simpan Deskripsi untuk menyimpan.');
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ai-satu')).hide();
      });
      var btnSemua = document.getElementById('btn-ai-semua');
      if (btnSemua) {
        btnSemua.addEventListener('click', function () {
          btnSemua.disabled = true;
          spinner('Merapikan Deskripsi');
          fetch(@json(route('rapor.koku.nilai.deskripsi.ai_semua', $kelompok->id)), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
          }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); })
          .then(function (hasil) {
            btnSemua.disabled = false;
            Swal.close();
            if (!hasil.ok || !hasil.data.ok) { galat(hasil.data.pesan); return; }
            document.getElementById('draf-ai-pesan').textContent = hasil.data.pesan;
            var daftar = document.getElementById('draf-ai-daftar');
            daftar.innerHTML = '';
            hasil.data.items.forEach(function (item) {
              var div = document.createElement('div');
              div.className = 'border rounded p-3 mb-2';
              div.innerHTML = '<div class="form-check"><input class="form-check-input cek-draf" type="checkbox" checked>' +
                '<label class="form-check-label fw-semibold"></label></div><p class="mb-0 mt-1"></p>';
              div.querySelector('label').textContent = item.nama;
              if (item.pernah_disunting) {
                var b = document.createElement('span');
                b.className = 'badge bg-label-warning ms-2';
                b.textContent = 'Pernah Disunting';
                div.querySelector('label').appendChild(b);
              }
              div.querySelector('p').textContent = item.teks;
              div.querySelector('.cek-draf').dataset.item = JSON.stringify(item);
              daftar.appendChild(div);
            });
            document.getElementById('ai-semua-pilih-semua').checked = true;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-draf-ai')).show();
          }).catch(function () { btnSemua.disabled = false; Swal.close(); galat(); });
        });
        document.getElementById('ai-semua-pilih-semua').addEventListener('change', function () {
          var cek = this.checked;
          document.querySelectorAll('.cek-draf').forEach(function (c) { c.checked = cek; });
        });
        document.getElementById('ai-semua-terapkan').addEventListener('click', function () {
          var terpilih = [];
          document.querySelectorAll('.cek-draf:checked').forEach(function (c) {
            terpilih.push(JSON.parse(c.dataset.item));
          });
          if (!terpilih.length) { galat('Belum ada deskripsi yang dipilih.'); return; }
          var btn = this;
          btn.disabled = true;
          var fd = new FormData();
          fd.append('items_json', JSON.stringify(terpilih));
          fetch(@json(route('rapor.koku.nilai.deskripsi.ai_semua.simpan', $kelompok->id)), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            body: fd
          }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); })
          .then(function (hasil) {
            btn.disabled = false;
            if (!hasil.ok || !hasil.data.ok) { galat(hasil.data.pesan); return; }
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-draf-ai')).hide();
            (hasil.data.items || []).forEach(function (item) {
              var area = document.querySelector('textarea[name="narasi[' + item.anggota_id + ']"]');
              if (area) {
                area.value = item.teks;
                tandaiDisunting(area.closest('.mb-3'));
              }
            });
            Swal.fire({ icon: 'success', title: 'Berhasil', text: hasil.data.pesan });
          }).catch(function () { btn.disabled = false; galat(); });
        });
      }
    })();
  </script>

@endsection
