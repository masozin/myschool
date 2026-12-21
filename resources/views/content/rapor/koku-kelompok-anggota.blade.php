@extends('layouts/layoutMaster')

@section('title', 'Anggota Kelompok Kokurikuler')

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

  <div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Anggota — {{ $kelompok->nama }}</h5>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-anggota" @if ($rombels->isEmpty()) disabled @endif><i class="ri ri-user-add-line me-1"></i>Tambah Anggota</button>
        <a href="{{ route('rapor.koku.kelompok') }}" class="btn btn-outline-secondary btn-sm">Kembali</a>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Koordinator: <strong>{{ $kelompok->koordinator?->nama_ptk ?? '— belum ditunjuk —' }}</strong>.
        Saat ini kelompok berisi <strong id="jumlah-anggota">{{ $anggotaSaatIni->count() }}</strong> siswa.
        Mengeluarkan anggota tidak menghapus nilai kokurikuler yang sudah tersimpan.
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
              @foreach ($anggotaSaatIni as $a)
                @php($terkunciBaris = in_array($a->anggotaRombel?->rombel_id, $rombelFinalisasi, true))
                <tr data-anggota-id="{{ $a->id }}">
                  <td><input type="checkbox" class="form-check-input centang-anggota" value="{{ $a->id }}" @if ($terkunciBaris) disabled @endif></td>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $a->anggotaRombel?->siswa?->nama_siswa ?? '-' }}</td>
                  <td>{{ $a->anggotaRombel?->rombel?->nama_rombel ?? '-' }}</td>
                  <td>
                    @if ($terkunciBaris)
                      <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Rapor rombel siswa ini sudah difinalisasi — keanggotaan tidak bisa diubah"><i class="ri ri-lock-line"></i></button>
                    @else
                      <form method="POST" action="{{ route('rapor.koku.kelompok.anggota.hapus', [$kelompok->id, $a->id]) }}" class="form-hapus-anggota d-inline" data-nama="{{ $a->anggotaRombel?->siswa?->nama_siswa ?? 'siswa ini' }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="ri ri-delete-bin-line me-1"></i>Hapus</button>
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

  {{-- Modal tambah anggota: pilih rombel tanpa muat ulang,
       centangan menumpuk lintas rombel. --}}
  <div class="modal fade" id="modal-tambah-anggota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <form method="POST" action="{{ route('rapor.koku.kelompok.anggota.simpan', $kelompok->id) }}" id="form-tambah-anggota" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Tambah Anggota — {{ $kelompok->nama }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted">
            Pilih rombel, centang siswanya, lalu ganti rombel lain bila perlu — centangan dari
            semua rombel terkumpul dan tersimpan sekali jalan. Siswa yang sudah menjadi anggota
            tampil tercentang terkunci; siswa yang sudah tidak aktif tidak bisa dipilih.
          </p>
          <div class="form-floating form-floating-outline mb-3">
            <select id="modal-rombel" class="form-select">
              @foreach ($rombels as $r)
                <option value="{{ $r->id }}">{{ $r->nama_rombel }}</option>
              @endforeach
            </select>
            <label for="modal-rombel">Rombel</label>
          </div>
          <div class="alert alert-warning py-2 d-none" id="modal-info-kunci">Rapor rombel ini sudah <strong>difinalisasi</strong> — siswa dari rombel ini tidak bisa ditambahkan. Buka kunci finalisasi rombel ini dulu bila memang perlu.</div>
          <div id="modal-daftar-siswa">
            <p class="text-muted mb-0">Memuat daftar siswa…</p>
          </div>
          <div id="modal-input-tersembunyi"></div>
        </div>
        <div class="modal-footer d-flex justify-content-between align-items-center">
          <span class="text-muted"><strong id="modal-jumlah-pilihan">0</strong> siswa dipilih</span>
          <div>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary" id="modal-btn-simpan" disabled>Simpan Anggota</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var urlRombel = @json(route('rapor.koku.kelompok.anggota.rombel', [$kelompok->id, '__ROMBEL__']));
      var pilihan = new Map();
      var pilihRombel = document.getElementById('modal-rombel');
      var wadah = document.getElementById('modal-daftar-siswa');
      var infoKunci = document.getElementById('modal-info-kunci');
      function kotakSemua() { return wadah.querySelector('#modal-centang-semua'); }

      function segarkanJumlah() {
        document.getElementById('modal-jumlah-pilihan').textContent = pilihan.size;
        document.getElementById('modal-btn-simpan').disabled = pilihan.size === 0;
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
        fetch(urlRombel.replace('__ROMBEL__', rombelId), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            infoKunci.classList.toggle('d-none', !data.terkunci);
            if (!data.siswa.length) {
              wadah.innerHTML = '<p class="text-muted mb-0">Rombel ini belum memiliki siswa pada semester ini.</p>';
              return;
            }
            var html = '<table class="table table-sm table-hover align-middle mb-0"><thead><tr><th style="width:3rem"><input type="checkbox" class="form-check-input" id="modal-centang-semua"' + (data.terkunci ? ' disabled' : '') + '></th><th>Nama Siswa</th><th style="width:10rem">NISN</th><th style="width:11rem"></th></tr></thead><tbody>';
            data.siswa.forEach(function (s) {
              var nonaktif = !s.aktif && !s.sudah_anggota;
              var dis = data.terkunci || s.sudah_anggota || nonaktif;
              var chk = s.sudah_anggota || pilihan.has(s.anggota_id);
              var lencana = '';
              if (s.sudah_anggota) lencana = '<span class="badge bg-label-success">Anggota</span>';
              else if (nonaktif) lencana = '<span class="badge bg-label-secondary">Sudah tidak aktif</span>';
              html += '<tr><td><input type="checkbox" class="form-check-input centang-siswa" value="' + s.anggota_id + '"' + (chk ? ' checked' : '') + (dis ? ' disabled' : '') + '></td><td>' + escHtml(s.nama) + '</td><td>' + escHtml(s.nisn) + '</td><td>' + lencana + '</td></tr>';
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
            wadah.innerHTML = '<p class="text-danger mb-0">Gagal memuat daftar siswa. Tutup modal lalu coba lagi.</p>';
          });
      }

      if (pilihRombel) {
        pilihRombel.addEventListener('change', function () { muatRombel(pilihRombel.value); });
        document.getElementById('modal-tambah-anggota').addEventListener('show.bs.modal', function () {
          muatRombel(pilihRombel.value);
        });
      }

      document.getElementById('form-tambah-anggota').addEventListener('submit', function (e) {
        var wadahInput = document.getElementById('modal-input-tersembunyi');
        wadahInput.innerHTML = '';
        pilihan.forEach(function (v, id) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = 'anggota_ids[]';
          inp.value = id;
          wadahInput.appendChild(inp);
        });
        if (!pilihan.size) e.preventDefault();
      });

      // ── Daftar anggota: hapus tanpa muat ulang ──────────────────
      var csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
      var urlHapusMassal = @json(route('rapor.koku.kelompok.anggota.hapus_massal', $kelompok->id));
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
          konfirmasiHapus('Keluarkan ' + nama + ' dari kelompok ini?').then(function (jadi) {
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
          konfirmasiHapus('Keluarkan ' + ids.length + ' anggota terpilih dari kelompok ini?').then(function (jadi) {
            if (!jadi) return;
            fetch(urlHapusMassal, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
              body: JSON.stringify({ anggota_ids: ids })
            })
              .then(bacaJson)
              .then(function (hasil) {
                if (!hasil.okHttp || !hasil.j.ok) { swalGagal(hasil.j.pesan || 'Gagal mengeluarkan anggota.'); return; }
                ids.forEach(function (id) {
                  var tr = document.querySelector('tr[data-anggota-id="' + id + '"]');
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
    });
  </script>

@endsection
