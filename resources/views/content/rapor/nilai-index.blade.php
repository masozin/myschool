@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Rapor')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0"><i class="ri ri-edit-line me-2"></i>Input Nilai Rapor — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Daftar ini hanya berisi pengampu yang Anda ampu sendiri. Pilih satu untuk mengisi nilai sumatif, sumatif akhir, dan mengatur deskripsi capaian.</p>
      @if ($pengampu->isEmpty())
        <p class="text-muted mb-0">Tidak ada pengampu atas nama Anda pada semester aktif. Pastikan data PTK Anda terhubung ke akun login ini.</p>
      @endif
      @if ($pengampu->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Mata Pelajaran</th>
                <th>Kelas</th>
                <th style="width:15rem">Progres Nilai Rapor</th>
                <th style="width:11rem">Status</th>
                <th style="width:10rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($pengampu as $p)
                @php($pr = $progres[$p->id] ?? null)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td><span class="fw-semibold">{{ $p->namaMapelTampil() }}</span></td>
                  <td>{{ $p->rombel?->nama_rombel ?? '-' }}</td>
                  <td>
                    @if ($pr)
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height:6px">
                          <div class="progress-bar" role="progressbar" style="width:{{ $pr['persen'] }}%"></div>
                        </div>
                        <span class="small text-muted text-nowrap">{{ $pr['sel_terisi'] }}/{{ $pr['sel_total'] }} sel ({{ $pr['persen'] }}%)</span>
                      </div>
                    @endif
                  </td>
                  <td>
                    @if ($pr)
                      <span class="badge {{ $pr['kelas'] }}">{{ $pr['status'] }}</span>
                    @endif
                  </td>
                  <td><a href="{{ route('rapor.nilai.grid', $p->id) }}" class="btn btn-primary btn-sm text-nowrap btn-isi-nilai" @if (isset($pilihanAgama[$p->id])) data-pintu="agama" data-sumber="{{ $p->id }}" @elseif (isset($pilihanSeni[$p->id])) data-pintu="seni" data-sumber="{{ $p->id }}" @endif><i class="ri ri-edit-line me-1"></i>Isi Nilai</a></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

  {{-- Modal pintu masuk: pilih agama (kelas campuran) / cabang seni.
       Data pilihan disusun server di RaporNilaiController::index. --}}
  <div class="modal fade" id="modal-pintu-agama" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Pilih Agama yang Akan Diisi</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted" id="pintu-agama-konteks"></p>
          <div class="alert alert-danger py-2 d-none" id="pintu-agama-galat"></div>
          <div class="d-grid gap-2" id="pintu-agama-daftar"></div>
          <hr>
          <a href="#" class="btn btn-outline-secondary w-100" id="pintu-agama-umum">Tetap isi di mapel umum ini</a>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="modal-pintu-seni" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Pilih Cabang Seni</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted" id="pintu-seni-konteks"></p>
          <div class="alert alert-danger py-2 d-none" id="pintu-seni-galat"></div>
          <div class="d-grid gap-2" id="pintu-seni-daftar"></div>
          <div id="pintu-seni-terkunci" class="d-none">
            <div class="alert alert-warning py-2 mb-2" id="pintu-seni-info"></div>
            <a href="#" class="btn btn-primary w-100" id="pintu-seni-masuk">Masuk</a>
          </div>
          <hr>
          <a href="#" class="btn btn-outline-secondary w-100" id="pintu-seni-lewati">Masuk tanpa mengubah pilihan</a>
        </div>
      </div>
    </div>
  </div>

  <script type="application/json" id="data-pintu-agama">{!! json_encode($pilihanAgama) !!}</script>
  <script type="application/json" id="data-pintu-seni">{!! json_encode($pilihanSeni) !!}</script>
  <script>
    // Pintu masuk mapel bercabang (perintah pemilik 2026-12-09):
    // agama umum berkelas campuran memilih agama yang akan
    // diisi (pengampu khususnya dibuatkan otomatis bila belum
    // ada); seni gabungan memilih cabangnya (tersimpan lewat
    // endpoint cabang yang sama, lalu masuk ke halaman nilai).
    document.addEventListener('DOMContentLoaded', function () {
      var csrf = '{{ csrf_token() }}';
      var dataAgama = JSON.parse(document.getElementById('data-pintu-agama').textContent || '{}');
      var dataSeni = JSON.parse(document.getElementById('data-pintu-seni').textContent || '{}');
      var urlBuatTpl = @json(route('rapor.nilai.agama_pengampu', '__ID__'));
      var urlCabangTpl = @json(route('rapor.nilai.cabang', '__ID__'));

      function galat(idEl, msg) {
        var el = document.getElementById(idEl);
        el.textContent = msg;
        el.classList.remove('d-none');
      }

      document.querySelectorAll('.btn-isi-nilai[data-pintu]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          var sumber = btn.getAttribute('data-sumber');
          var tujuan = btn.getAttribute('href');
          if (btn.getAttribute('data-pintu') === 'agama') {
            bukaAgama(sumber, dataAgama[sumber]);
          } else {
            bukaSeni(sumber, dataSeni[sumber], tujuan);
          }
        });
      });

      function bukaAgama(sumber, data) {
        if (!data) return;
        document.getElementById('pintu-agama-konteks').textContent = data.konteks;
        document.getElementById('pintu-agama-galat').classList.add('d-none');
        var umum = document.getElementById('pintu-agama-umum');
        umum.setAttribute('href', data.umum_url);
        var daftar = document.getElementById('pintu-agama-daftar');
        daftar.innerHTML = '';
        data.pilihan.forEach(function (pil) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'btn btn-outline-primary d-flex justify-content-between align-items-center';
          b.innerHTML = '<span></span><span class="badge bg-label-primary"></span>';
          b.children[0].textContent = pil.label;
          b.children[1].textContent = pil.jumlah + ' siswa';
          if (pil.catatan) {
            b.disabled = true;
            b.title = pil.catatan;
            b.children[1].textContent = pil.catatan;
          } else if (pil.url) {
            b.addEventListener('click', function () { window.location.href = pil.url; });
          } else if (pil.master_id) {
            b.addEventListener('click', function () {
              b.disabled = true;
              fetch(urlBuatTpl.replace('__ID__', sumber), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ master_id: pil.master_id })
              }).then(function (r) {
                return r.json().then(function (j) { return { ok: r.ok, data: j }; });
              }).then(function (hasil) {
                if (!hasil.ok) {
                  b.disabled = false;
                  galat('pintu-agama-galat', hasil.data.message || 'Pengampu khusus belum bisa dibuat.');
                  return;
                }
                window.location.href = hasil.data.url;
              }).catch(function () {
                b.disabled = false;
                galat('pintu-agama-galat', 'Terjadi gangguan. Coba lagi.');
              });
            });
          }
          daftar.appendChild(b);
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-pintu-agama')).show();
      }

      function bukaSeni(sumber, data, tujuan) {
        if (!data) return;
        document.getElementById('pintu-seni-konteks').textContent = data.konteks;
        document.getElementById('pintu-seni-galat').classList.add('d-none');
        document.getElementById('pintu-seni-lewati').setAttribute('href', tujuan);
        var daftar = document.getElementById('pintu-seni-daftar');
        var kunci = document.getElementById('pintu-seni-terkunci');
        daftar.innerHTML = '';
        if (data.terkunci) {
          daftar.classList.add('d-none');
          kunci.classList.remove('d-none');
          document.getElementById('pintu-seni-info').textContent =
            'Cabang untuk kelas ini sudah terkunci pada ' + (data.saat_ini || data.umum) +
            ' karena nilai sudah dikirim atau rombel sudah difinalisasi.';
          document.getElementById('pintu-seni-masuk').setAttribute('href', tujuan);
        } else {
          daftar.classList.remove('d-none');
          kunci.classList.add('d-none');
          data.cabang.forEach(function (c) {
            daftar.appendChild(tombolSeni(sumber, c.id, c.nama + (data.saat_ini_id === c.id ? ' — sedang dipakai' : ''), tujuan));
          });
          daftar.appendChild(tombolSeni(sumber, null, 'Nama umum (' + data.umum + ')' + (data.saat_ini_id === null ? ' — sedang dipakai' : ''), tujuan));
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-pintu-seni')).show();
      }

      function tombolSeni(sumber, cabangId, label, tujuan) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-outline-primary';
        b.textContent = label;
        b.addEventListener('click', function () {
          b.disabled = true;
          fetch(urlCabangTpl.replace('__ID__', sumber), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ cabang_master_id: cabangId })
          }).then(function (r) {
            return r.json().then(function (j) { return { ok: r.ok, data: j }; });
          }).then(function (hasil) {
            if (!hasil.ok) {
              b.disabled = false;
              galat('pintu-seni-galat', hasil.data.message || 'Cabang belum bisa disimpan.');
              return;
            }
            window.location.href = tujuan;
          }).catch(function () {
            b.disabled = false;
            galat('pintu-seni-galat', 'Terjadi gangguan. Coba lagi.');
          });
        });
        return b;
      }
    });
  </script>

@endsection
