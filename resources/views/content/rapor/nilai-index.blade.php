@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])
@endsection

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
                <th style="width:14rem">Aksi</th>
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
                      <span class="badge badge-status {{ $pr['kelas'] }}">{{ $pr['status'] }}</span>
                    @endif
                  </td>
                  <td>
                    <div class="d-flex gap-2">
                    @if (isset($pilihanSeni[$p->id]) && !empty($pilihanSeni[$p->id]['langsung']))
                      {{-- Cabang seni sudah dipilih: Isi langsung menuju
                           pengampu cabangnya; Ganti membuka modal pilihan. --}}
                      <div class="d-flex gap-2">
                        <a href="{{ $pilihanSeni[$p->id]['langsung'] }}" class="btn btn-primary btn-sm" title="Isi Nilai"><i class="ri ri-edit-line"></i></a>
                        <button type="button" class="btn btn-outline-secondary btn-sm btn-ganti-seni" data-sumber="{{ $p->id }}" title="Ganti cabang seni"><i class="ri ri-exchange-line"></i></button>
                      </div>
                    @else
                      <a href="{{ route('rapor.nilai.grid', $p->id) }}" class="btn btn-primary btn-sm btn-isi-nilai" title="Isi Nilai" @if (isset($pilihanAgama[$p->id])) data-pintu="agama" data-sumber="{{ $p->id }}" @elseif (isset($pilihanSeni[$p->id])) data-pintu="seni" data-sumber="{{ $p->id }}" @endif><i class="ri ri-edit-line"></i></a>
                    @endif
                    @php($kirimId = isset($pilihanSeni[$p->id]['langsung_pengampu_id']) ? $pilihanSeni[$p->id]['langsung_pengampu_id'] : $p->id)
                    @if (!isset($pilihanAgama[$p->id]) && (!isset($pilihanSeni[$p->id]) || !empty($pilihanSeni[$p->id]['langsung_pengampu_id'])))
                      @if (true)
                        <form method="POST" action="{{ route('rapor.nilai.kirim', $kirimId) }}" class="form-kirim-daftar{{ ($pr['bisa_kirim'] ?? false) ? '' : ' d-none' }}"
                              data-mapel="{{ $p->namaMapelTampil() }}" data-kelas="{{ $p->rombel?->nama_rombel ?? '' }}">
                          @csrf
                          <button type="submit" class="btn btn-success btn-sm" title="Kirim dan kunci nilai rapor">
                            <i class="ri ri-send-plane-line"></i>
                          </button>
                        </form>
                      @endif
                      @if (true)
                        <form method="POST" action="{{ route('rapor.nilai.batal_kirim', $kirimId) }}" class="form-batal-daftar{{ ($pr['bisa_batal'] ?? false) ? '' : ' d-none' }}"
                              data-mapel="{{ $p->namaMapelTampil() }}" data-kelas="{{ $p->rombel?->nama_rombel ?? '' }}">
                          @csrf
                          <button type="submit" class="btn btn-outline-warning btn-sm" title="Batalkan kirim nilai rapor">
                            <i class="ri ri-arrow-go-back-line"></i>
                          </button>
                        </form>
                      @endif
                    @endif
                    </div>
                  </td>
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
          <p class="text-muted small mb-0">Mapel induk hanya payung sehingga tidak diisi nilai — nilai agama tinggal di mapel khusus masing-masing siswa.</p>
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
          <div class="alert alert-warning py-2 d-none" id="pintu-seni-peringatan">
            <strong>Mengganti cabang tidak memindahkan nilai.</strong> Nilai yang sudah terisi di cabang lama tetap tercatat dan tercetak sebagai cabang lama — yang berubah hanya tujuan tombol Isi Nilai mulai sekarang. Bila cabang baru juga diisi untuk siswa yang sama, rapor, leger, dan SKL siswa itu dapat memuat dua baris seni. Ganti hanya bila pilihan sebelumnya memang keliru.
          </div>
          <div class="alert alert-danger py-2 d-none" id="pintu-seni-galat"></div>
          <div class="d-grid gap-2" id="pintu-seni-daftar"></div>
          <hr>
          <p class="text-muted small mb-0">Mapel induk hanya payung sehingga tidak diisi nilai — nilai seni tinggal di mapel cabangnya.</p>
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
      var urlSeniTpl = @json(route('rapor.nilai.seni_pengampu', '__ID__'));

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
            bukaSeni(sumber, dataSeni[sumber]);
          }
        });
      });

      // Satu tombol pilihan cabang (dipakai modal agama & seni):
      // ber-URL langsung menuju pengampu cabangnya; ber-master_id
      // membuatkan pengampunya dulu lewat endpoint pasangannya.
      function tombolPilihan(pil, buatTpl, sumber, galatId) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-outline-primary d-flex justify-content-between align-items-center';
        b.innerHTML = '<span></span><span class="badge bg-label-primary"></span>';
        b.children[0].textContent = pil.label;
        if (pil.terpilih) {
          b.children[1].textContent = 'Sedang dipakai';
          b.children[1].className = 'badge bg-label-success';
        } else {
          b.children[1].textContent = pil.jumlah ? pil.jumlah + ' siswa' : (pil.catatan || '');
        }
        if (pil.catatan) {
          b.disabled = true;
          b.title = pil.catatan;
        } else if (pil.url) {
          b.addEventListener('click', function () { window.location.href = pil.url; });
        } else if (pil.master_id) {
          b.addEventListener('click', function () {
            b.disabled = true;
            fetch(buatTpl.replace('__ID__', sumber), {
              method: 'POST',
              headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
              body: JSON.stringify({ master_id: pil.master_id })
            }).then(function (r) {
              return r.json().then(function (j) { return { ok: r.ok, data: j }; });
            }).then(function (hasil) {
              if (!hasil.ok) {
                b.disabled = false;
                galat(galatId, hasil.data.message || 'Pengampu cabangnya belum bisa dibuat.');
                return;
              }
              window.location.href = hasil.data.url;
            }).catch(function () {
              b.disabled = false;
              galat(galatId, 'Terjadi gangguan. Coba lagi.');
            });
          });
        }
        return b;
      }

      function bukaAgama(sumber, data) {
        if (!data) return;
        document.getElementById('pintu-agama-konteks').textContent = data.konteks;
        document.getElementById('pintu-agama-galat').classList.add('d-none');
        var daftar = document.getElementById('pintu-agama-daftar');
        daftar.innerHTML = '';
        data.pilihan.forEach(function (pil) {
          daftar.appendChild(tombolPilihan(pil, urlBuatTpl, sumber, 'pintu-agama-galat'));
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-pintu-agama')).show();
      }

      function bukaSeni(sumber, data, modeGanti) {
        if (!data) return;
        document.getElementById('pintu-seni-konteks').textContent = data.konteks;
        document.getElementById('pintu-seni-galat').classList.add('d-none');
        document.getElementById('pintu-seni-peringatan').classList.toggle('d-none', !modeGanti);
        var daftar = document.getElementById('pintu-seni-daftar');
        daftar.innerHTML = '';
        data.pilihan.forEach(function (pil) {
          daftar.appendChild(tombolPilihan(pil, urlSeniTpl, sumber, 'pintu-seni-galat'));
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-pintu-seni')).show();
      }

      // Kirim/Batal Kirim AJAX + SweetAlert (perintah pemilik
      // 2026-12-12): tanpa muat ulang; status & tombol baris
      // diperbarui dari jawaban server.
      function tanganiKirimBatal(selector, judul, teks, tombol) {
        document.querySelectorAll(selector).forEach(function (form) {
          form.addEventListener('submit', function (e) {
            e.preventDefault();
            var jalan = function () {
              var btn = form.querySelector('button');
              btn.disabled = true;
              fetch(form.action, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }
              }).then(function (r) {
                return r.json().then(function (j) { return { ok: r.ok, data: j }; });
              }).then(function (hasil) {
                btn.disabled = false;
                if (!hasil.ok || !hasil.data.ok) {
                  Swal.fire({ icon: 'error', title: 'Gagal', text: hasil.data.message || 'Terjadi gangguan. Coba lagi.' });
                  return;
                }
                Swal.fire({ icon: 'success', title: 'Berhasil', text: hasil.data.message });
                var baris = form.closest('tr');
                var badge = baris.querySelector('.badge-status');
                if (badge && hasil.data.status) {
                  badge.textContent = hasil.data.status;
                  badge.className = 'badge badge-status ' + hasil.data.kelas;
                }
                var formKirim = baris.querySelector('.form-kirim-daftar');
                var formBatal = baris.querySelector('.form-batal-daftar');
                if (formKirim) formKirim.classList.toggle('d-none', selector === '.form-kirim-daftar');
                if (formBatal) formBatal.classList.toggle('d-none', selector === '.form-batal-daftar');
              }).catch(function () {
                btn.disabled = false;
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Terjadi gangguan. Coba lagi.' });
              });
            };
            if (typeof Swal === 'undefined') { form.submit(); return; }
            Swal.fire({
              icon: 'question',
              title: judul,
              text: teks(form),
              showCancelButton: true,
              confirmButtonText: tombol,
              cancelButtonText: 'Batal'
            }).then(function (hasil) { if (hasil.isConfirmed) jalan(); });
          });
        });
      }
      tanganiKirimBatal('.form-kirim-daftar', 'Kirim Nilai Rapor', function (form) {
        return 'Kirim dan kunci nilai ' + form.getAttribute('data-mapel') + ' ' +
          form.getAttribute('data-kelas') + '? Nilai berstatus Draf menjadi terkirim dan terkunci.';
      }, 'Ya, Kirim & Kunci');
      tanganiKirimBatal('.form-batal-daftar', 'Batalkan Kirim', function (form) {
        return 'Batalkan kirim nilai ' + form.getAttribute('data-mapel') + ' ' +
          form.getAttribute('data-kelas') + '? Nilai kembali berstatus Draf dan dapat diubah lagi.';
      }, 'Ya, Batalkan');

      document.querySelectorAll('.btn-ganti-seni').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var sumber = btn.getAttribute('data-sumber');
          bukaSeni(sumber, dataSeni[sumber], true);
        });
      });

    });
  </script>

@endsection
