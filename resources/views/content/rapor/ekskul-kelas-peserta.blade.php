@extends('layouts/layoutMaster')

@section('title', 'Anggota Kelas Ekskul')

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

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Anggota — {{ $kelas->nama }}</h5>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-anggota" @if ($rombels->isEmpty()) disabled @endif>
          <i class="ri ri-user-add-line me-1"></i>Tambah Anggota
        </button>
        <a href="{{ route('rapor.ekskul.kelas') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Daftar Kelas Ekskul</a>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Pembina: <strong>{{ $kelas->pembina?->nama_ptk ?? '— belum ditunjuk —' }}</strong>.
        Saat ini kelas berisi <strong id="jumlah-anggota">{{ $anggotaSaatIni->count() }}</strong> siswa.
        Mengeluarkan anggota memakai tombol Hapus pada barisnya; anggota dari rombel yang rapornya
        sudah difinalisasi tidak bisa diubah keanggotaannya.
      </p>

      <p id="anggota-kosong" class="text-muted mb-0 @if ($anggotaSaatIni->isNotEmpty()) d-none @endif">Belum ada anggota. Klik <strong>Tambah Anggota</strong> untuk memilih siswa dari rombel mana pun.</p>
      <div id="wadah-tabel-anggota" @if ($anggotaSaatIni->isEmpty()) class="d-none" @endif>
        <div class="mb-3">
          <button type="button" class="btn btn-danger btn-sm" id="btn-hapus-terpilih" disabled><i class="ri ri-delete-bin-line me-1"></i>Hapus Terpilih (<span id="jumlah-terpilih-hapus">0</span>)</button>
        </div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0" id="tabel-anggota">
            <thead>
              <tr><th style="width:3rem"><input type="checkbox" class="form-check-input" id="centang-semua-anggota"></th><th style="width:3.5rem">No</th><th>Nama Siswa</th><th>Rombel Asal</th><th style="width:7rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($anggotaSaatIni as $p)
                @php($terkunciBaris = in_array((int) ($p->anggotaRombel?->rombel_id ?? 0), $rombelFinalisasi, true))
                <tr data-peserta-id="{{ $p->id }}">
                  <td><input type="checkbox" class="form-check-input centang-anggota" value="{{ $p->id }}" @if ($terkunciBaris) disabled @endif></td>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $p->anggotaRombel?->siswa?->nama_siswa ?? '-' }}</td>
                  <td>{{ $p->anggotaRombel?->rombel?->nama_rombel ?? '-' }}</td>
                  <td>
                    @if ($terkunciBaris)
                      <button type="button" class="btn btn-outline-secondary btn-sm" disabled title="Rapor rombel ini sudah difinalisasi"><i class="ri ri-lock-line"></i></button>
                    @else
                      <form class="form-hapus-anggota d-inline" method="POST" action="{{ route('rapor.ekskul.kelas.peserta.hapus', [$kelas->id, $p->id]) }}" data-nama="{{ $p->anggotaRombel?->siswa?->nama_siswa ?? 'siswa ini' }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Keluarkan dari kelas ekskul"><i class="ri ri-delete-bin-line"></i></button>
                      </form>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  {{-- MODAL TAMBAH ANGGOTA --}}
  <div class="modal fade" id="modal-tambah-anggota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <form method="POST" action="{{ route('rapor.ekskul.kelas.peserta.simpan', $kelas->id) }}" id="form-tambah-anggota" class="form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Tambah Anggota — {{ $kelas->nama }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <div class="form-floating form-floating-outline mb-3">
              <select id="modal-pilih-rombel" class="form-select">
                @foreach ($rombels as $r)
                  <option value="{{ $r->id }}">{{ $r->nama_rombel }}</option>
                @endforeach
              </select>
              <label for="modal-pilih-rombel">Rombel</label>
            </div>
            <div id="modal-info-kunci" class="alert alert-warning py-2 d-none">Rapor rombel ini sudah <strong>difinalisasi</strong> — pesertanya tidak bisa diubah.</div>
            <div id="modal-daftar-siswa" style="max-height:320px;overflow-y:auto">
              <p class="text-muted mb-0">Memuat daftar siswa…</p>
            </div>
            <div id="modal-wadah-input"></div>
          </div>
          <div class="modal-footer d-flex justify-content-between align-items-center">
            <span class="text-muted"><strong id="jumlah-terpilih">0</strong> siswa dipilih</span>
            <div class="d-flex gap-2">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary" id="btn-simpan-anggota" disabled>Simpan Anggota</button>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    (function () {
      var urlRombel = @json(route('rapor.ekskul.kelas.peserta.rombel', ['id' => $kelas->id, 'rombelId' => 'ROMBELID']));
      var pilihan = new Map();
      var selRombel = document.getElementById('modal-pilih-rombel');
      var wadah = document.getElementById('modal-daftar-siswa');
      var infoKunci = document.getElementById('modal-info-kunci');
      function kotakSemua() { return wadah.querySelector('#modal-centang-semua'); }
      var jumlahEl = document.getElementById('jumlah-terpilih');
      var btnSimpan = document.getElementById('btn-simpan-anggota');

      function escapeHtml(teks) {
        var d = document.createElement('div');
        d.textContent = teks == null ? '' : String(teks);
        return d.innerHTML;
      }

      function segarkanJumlah() {
        jumlahEl.textContent = pilihan.size;
        btnSimpan.disabled = pilihan.size === 0;
      }

      function segarkanCentangSemua() {
        var semua = kotakSemua();
        if (!semua) return;
        var aktif = wadah.querySelectorAll('.centang-siswa:not([disabled])');
        var n = 0;
        aktif.forEach(function (k) { if (k.checked) n++; });
        semua.checked = aktif.length > 0 && n === aktif.length;
      }

      function muatRombel(rombelId) {
        wadah.innerHTML = '<p class="text-muted mb-0">Memuat daftar siswa…</p>';
        infoKunci.classList.add('d-none');
        fetch(urlRombel.replace('ROMBELID', rombelId), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.terkunci) infoKunci.classList.remove('d-none');
            if (!data.siswa || !data.siswa.length) {
              wadah.innerHTML = '<p class="text-muted mb-0">Tidak ada siswa di rombel ini.</p>';
              return;
            }
            var html = '<table class="table table-sm table-hover align-middle mb-0"><thead><tr><th style="width:3rem"><input type="checkbox" class="form-check-input" id="modal-centang-semua"' + (data.terkunci ? ' disabled' : '') + '></th><th>Nama Siswa</th><th style="width:10rem">NISN</th><th style="width:9rem"></th></tr></thead><tbody>';
            data.siswa.forEach(function (s) {
              var nonaktif = s.sudah_anggota || data.terkunci;
              var dicentang = s.sudah_anggota || pilihan.has(s.anggota_id);
              html += '<tr>' +
                '<td><input type="checkbox" class="form-check-input centang-siswa" value="' + s.anggota_id + '"' + (dicentang ? ' checked' : '') + (nonaktif ? ' disabled' : '') + '></td>' +
                '<td>' + escapeHtml(s.nama) + '</td>' +
                '<td>' + escapeHtml(s.nisn) + '</td>' +
                '<td>' + (s.sudah_anggota ? '<span class="badge bg-label-success">Anggota</span>' : '') + '</td>' +
                '</tr>';
            });
            html += '</tbody></table>';
            wadah.innerHTML = html;
            var semuaBaru = kotakSemua();
            if (semuaBaru) {
              semuaBaru.addEventListener('change', function () {
                wadah.querySelectorAll('.centang-siswa:not([disabled])').forEach(function (k) {
                  k.checked = semuaBaru.checked;
                  var idK = parseInt(k.value, 10);
                  if (k.checked) pilihan.set(idK, true); else pilihan.delete(idK);
                });
                segarkanJumlah();
              });
            }
            wadah.querySelectorAll('.centang-siswa').forEach(function (k) {
              k.addEventListener('change', function () {
                var id = parseInt(k.value, 10);
                if (k.checked) pilihan.set(id, true); else pilihan.delete(id);
                segarkanJumlah();
                segarkanCentangSemua();
              });
            });
            segarkanCentangSemua();
          })
          .catch(function () {
            wadah.innerHTML = '<p class="text-danger mb-0">Gagal memuat daftar siswa. Coba ganti rombel lalu kembali lagi.</p>';
          });
      }

      if (selRombel) {
        selRombel.addEventListener('change', function () { muatRombel(selRombel.value); });
        document.getElementById('modal-tambah-anggota').addEventListener('shown.bs.modal', function () {
          if (selRombel.value) muatRombel(selRombel.value);
        });
      }

      document.getElementById('form-tambah-anggota').addEventListener('submit', function () {
        var wadahInput = document.getElementById('modal-wadah-input');
        wadahInput.innerHTML = '';
        pilihan.forEach(function (_, id) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'anggota_ids[]';
          inp.value = id;
          wadahInput.appendChild(inp);
        });
      });

      // ── Daftar anggota: hapus tanpa muat ulang ──────────────────
      var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
      var urlHapusMassal = @json(route('rapor.ekskul.kelas.peserta.hapus_massal', $kelas->id));
      var tombolMassal = document.getElementById('btn-hapus-terpilih');
      var jumlahMassal = document.getElementById('jumlah-terpilih-hapus');
      var kepalaCentang = document.getElementById('centang-semua-anggota');

      function swalBerhasil(teks) {
        if (window.Swal) {
          Swal.fire({ title: 'Berhasil', text: teks, icon: 'success', confirmButtonText: 'OK', customClass: { confirmButton: 'btn btn-primary' }, buttonsStyling: false });
        }
      }
      function swalGagal(teks) {
        if (window.Swal) {
          Swal.fire({ title: 'Tidak Bisa', text: teks, icon: 'error', confirmButtonText: 'OK', customClass: { confirmButton: 'btn btn-primary' }, buttonsStyling: false });
        } else {
          window.alert(teks);
        }
      }
      function konfirmasiHapus(teks) {
        if (window.Swal) {
          return Swal.fire({
            title: 'Keluarkan Anggota', text: teks, icon: 'warning',
            showCancelButton: true, confirmButtonText: 'Ya, Keluarkan', cancelButtonText: 'Batal',
            customClass: { confirmButton: 'btn btn-danger me-2', cancelButton: 'btn btn-outline-secondary' },
            buttonsStyling: false
          }).then(function (h) { return h.isConfirmed; });
        }
        return Promise.resolve(window.confirm(teks));
      }
      function bacaJson(r) {
        return r.json().then(function (j) { return { okHttp: r.ok, j: j }; });
      }

      function segarkanTombolMassal() {
        var kotakAktif = document.querySelectorAll('.centang-anggota:not([disabled])');
        var dipilih = document.querySelectorAll('.centang-anggota:checked');
        if (jumlahMassal) jumlahMassal.textContent = dipilih.length;
        if (tombolMassal) tombolMassal.disabled = dipilih.length === 0;
        if (kepalaCentang) {
          var n = 0;
          kotakAktif.forEach(function (k) { if (k.checked) n++; });
          kepalaCentang.checked = kotakAktif.length > 0 && n === kotakAktif.length;
          kepalaCentang.indeterminate = n > 0 && n < kotakAktif.length;
        }
      }

      function segarkanDaftar() {
        var baris = document.querySelectorAll('#tabel-anggota tbody tr');
        baris.forEach(function (tr, i) { tr.children[1].textContent = i + 1; });
        var elJumlah = document.getElementById('jumlah-anggota');
        if (elJumlah) elJumlah.textContent = baris.length;
        var kosong = baris.length === 0;
        var wadahTabel = document.getElementById('wadah-tabel-anggota');
        var elKosong = document.getElementById('anggota-kosong');
        if (wadahTabel) wadahTabel.classList.toggle('d-none', kosong);
        if (elKosong) elKosong.classList.toggle('d-none', !kosong);
        segarkanTombolMassal();
      }

      if (kepalaCentang) {
        kepalaCentang.addEventListener('change', function () {
          document.querySelectorAll('.centang-anggota:not([disabled])').forEach(function (k) { k.checked = kepalaCentang.checked; });
          segarkanTombolMassal();
        });
      }
      document.querySelectorAll('.centang-anggota').forEach(function (k) {
        k.addEventListener('change', segarkanTombolMassal);
      });

      document.querySelectorAll('.form-hapus-anggota').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          var nama = form.getAttribute('data-nama') || 'siswa ini';
          konfirmasiHapus('Keluarkan ' + nama + ' dari kelas ekskul ini?').then(function (jadi) {
            if (!jadi) return;
            fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }, body: new FormData(form) })
              .then(bacaJson)
              .then(function (hasil) {
                if (!hasil.okHttp || !hasil.j.ok) { swalGagal(hasil.j.pesan || 'Gagal mengeluarkan anggota.'); return; }
                var tr = form.closest('tr');
                if (tr) tr.remove();
                segarkanDaftar();
                swalBerhasil('Anggota dikeluarkan: ' + (hasil.j.nama || nama) + '.');
              })
              .catch(function () { swalGagal('Gagal menghubungi server.'); });
          });
        });
      });

      if (tombolMassal) {
        tombolMassal.addEventListener('click', function () {
          var ids = [];
          document.querySelectorAll('.centang-anggota:checked').forEach(function (k) { ids.push(parseInt(k.value, 10)); });
          if (!ids.length) return;
          konfirmasiHapus('Keluarkan ' + ids.length + ' anggota terpilih dari kelas ekskul ini?').then(function (jadi) {
            if (!jadi) return;
            fetch(urlHapusMassal, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
              body: JSON.stringify({ peserta_ids: ids })
            })
              .then(bacaJson)
              .then(function (hasil) {
                if (!hasil.okHttp || !hasil.j.ok) { swalGagal(hasil.j.pesan || 'Gagal mengeluarkan anggota.'); return; }
                ids.forEach(function (id) {
                  var tr = document.querySelector('tr[data-peserta-id="' + id + '"]');
                  if (tr) tr.remove();
                });
                segarkanDaftar();
                swalBerhasil(hasil.j.terhapus + ' anggota dikeluarkan.');
              })
              .catch(function () { swalGagal('Gagal menghubungi server.'); });
          });
        });
      }

      segarkanJumlah();
    })();
  </script>

@endsection
