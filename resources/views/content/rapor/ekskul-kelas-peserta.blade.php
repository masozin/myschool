@extends('layouts/layoutMaster')

@section('title', 'Anggota Kelas Ekskul')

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
        Saat ini kelas berisi <strong>{{ $anggotaSaatIni->count() }} siswa</strong>.
        Mengeluarkan anggota memakai tombol Hapus pada barisnya; anggota dari rombel yang rapornya
        sudah difinalisasi tidak bisa diubah keanggotaannya.
      </p>

      @if ($anggotaSaatIni->isEmpty())
        <p class="text-muted mb-0">Belum ada anggota. Klik <strong>Tambah Anggota</strong> untuk memilih siswa dari rombel mana pun.</p>
      @else
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr><th style="width:3.5rem">No</th><th>Nama Siswa</th><th>Rombel Asal</th><th style="width:7rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($anggotaSaatIni as $p)
                @php($terkunciBaris = in_array((int) ($p->anggotaRombel?->rombel_id ?? 0), $rombelFinalisasi, true))
                <tr>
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
      @endif
    </div>
  </div>

  {{-- MODAL TAMBAH ANGGOTA --}}
  <div class="modal fade" id="modal-tambah-anggota" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <form method="POST" action="{{ route('rapor.ekskul.kelas.peserta.simpan', $kelas->id) }}" id="form-tambah-anggota">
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
            <div class="form-check mb-2">
              <input type="checkbox" class="form-check-input" id="modal-centang-semua">
              <label class="form-check-label" for="modal-centang-semua">Centang semua</label>
            </div>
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
      var centangSemua = document.getElementById('modal-centang-semua');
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
        var aktif = wadah.querySelectorAll('.centang-siswa:not([disabled])');
        var n = 0;
        aktif.forEach(function (k) { if (k.checked) n++; });
        centangSemua.checked = aktif.length > 0 && n === aktif.length;
      }

      function muatRombel(rombelId) {
        wadah.innerHTML = '<p class="text-muted mb-0">Memuat daftar siswa…</p>';
        infoKunci.classList.add('d-none');
        centangSemua.checked = false;
        centangSemua.disabled = true;
        fetch(urlRombel.replace('ROMBELID', rombelId), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.terkunci) infoKunci.classList.remove('d-none');
            if (!data.siswa || !data.siswa.length) {
              wadah.innerHTML = '<p class="text-muted mb-0">Tidak ada siswa di rombel ini.</p>';
              return;
            }
            var html = '<table class="table table-sm table-hover align-middle mb-0"><thead><tr><th style="width:3rem"></th><th>Nama Siswa</th><th style="width:10rem">NISN</th><th style="width:9rem"></th></tr></thead><tbody>';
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
            centangSemua.disabled = data.terkunci;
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

      centangSemua.addEventListener('change', function () {
        wadah.querySelectorAll('.centang-siswa:not([disabled])').forEach(function (k) {
          k.checked = centangSemua.checked;
          var id = parseInt(k.value, 10);
          if (k.checked) pilihan.set(id, true); else pilihan.delete(id);
        });
        segarkanJumlah();
      });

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

      document.querySelectorAll('.form-hapus-anggota').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          var nama = form.getAttribute('data-nama') || 'siswa ini';
          if (window.Swal) {
            Swal.fire({
              title: 'Keluarkan Anggota',
              text: 'Keluarkan ' + nama + ' dari kelas ekskul ini?',
              icon: 'warning',
              showCancelButton: true,
              confirmButtonText: 'Ya, Keluarkan',
              cancelButtonText: 'Batal',
              customClass: { confirmButton: 'btn btn-danger me-2', cancelButton: 'btn btn-outline-secondary' },
              buttonsStyling: false
            }).then(function (hasil) { if (hasil.isConfirmed) form.submit(); });
          } else if (window.confirm('Keluarkan ' + nama + ' dari kelas ekskul ini?')) {
            form.submit();
          }
        });
      });

      segarkanJumlah();
    })();
  </script>

@endsection
