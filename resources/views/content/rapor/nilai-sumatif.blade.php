@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Sumatif')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif


  <style>
    /* Kisi melekat (Gelombang tampilan 1): kepala tabel serta
       kolom No & Nama tetap terlihat saat kisi digulir. */
    .kisi-scroll { max-height: 68vh; overflow: auto; }
    .kisi-scroll thead th { position: sticky; top: 0; z-index: 3; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-no { position: sticky; left: 0; z-index: 2; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-nama { position: sticky; left: 3rem; z-index: 2; background-color: var(--bs-body-bg); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .kisi-scroll thead .kolom-no, .kisi-scroll thead .kolom-nama { z-index: 4; }
  </style>

  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Sumatif</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        Input Nilai Sumatif — {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
        <span class="badge bg-label-primary ms-2">{{ $penilaians->count() }} Penilaian Sumatif</span>
      </h5>
      <div class="d-flex gap-2">
        <a href="{{ route('rapor.nilai.impor', $pengampu->id) }}" class="btn btn-outline-primary btn-sm">Impor Nilai</a>
        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-konversi"><i class="ri ri-exchange-line me-1"></i>Konversi Nilai</button>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-penilaian">Tambah Penilaian</button>
        <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Setiap kolom adalah satu <strong>penilaian</strong> (satu target capaian, dengan batas dan bobotnya sendiri).
        Tekan <strong>Tambah Penilaian</strong> untuk menambah kolom. Nilai akhir di kolom paling kanan
        ter-update otomatis setiap kali Anda menyimpan.
      </p>
      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">Belum ada penilaian. Tekan Tambah Penilaian untuk membuat yang pertama.</div>
      @endif
    </div>
  </div>

  @if ($penilaians->isNotEmpty())
    <form method="POST" id="form-kisi-ajax" action="{{ route('rapor.nilai.sumatif.simpan', $pengampu->id) }}">
      @csrf
      <div class="card mb-4">
        <div class="card-body">
          <div class="d-flex align-items-center mb-3">
            <button type="submit" class="btn btn-primary btn-simpan-kisi">Simpan Nilai Sumatif</button>
            <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
          </div>
          <div class="table-responsive kisi-scroll">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th class="kolom-no" style="width:3rem">No</th>
                  <th class="kolom-nama" style="min-width:13rem">Nama</th>
                  @foreach ($penilaians as $p)
                    <th style="min-width:8rem" title="{{ $p->target_teks }}">
                      <div>{{ $p->target?->kode ?: 'Penilaian ' . $loop->iteration }}</div>
                      <div class="fw-normal text-muted" style="font-size:.75rem">
                        Batas: {{ $p->batas !== null ? rtrim(rtrim(number_format((float) $p->batas, 2, '.', ''), '0'), '.') : '-' }}
                        · Bobot: {{ rtrim(rtrim(number_format((float) $p->bobot, 2, '.', ''), '0'), '.') }}
                      </div>
                      <div class="mt-1 d-flex gap-1">
                        <button type="button" class="btn btn-icon btn-outline-primary btn-sm btn-ubah-penilaian" title="Ubah penilaian"
                          data-id="{{ $p->id }}" data-target="{{ $p->target_id ?? '' }}"
                          data-batas="{{ $p->batas ?? '' }}" data-bobot="{{ $p->bobot }}"><i class="ri ri-pencil-line"></i></button>
                        <button type="submit" class="btn btn-icon btn-outline-danger btn-sm" title="Hapus penilaian"
                          form="form-hapus-penilaian-{{ $p->id }}"><i class="ri ri-delete-bin-line"></i></button>
                      </div>
                    </th>
                  @endforeach
                  <th class="text-end" style="min-width:6.5rem">Nilai Akhir</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  @php($bedaAgama = isset($blokirAgama[$a->id]))
                  <tr @if ($bedaAgama) class="table-secondary" @endif>
                    <td class="kolom-no">{{ $loop->iteration }}</td>
                    <td class="kolom-nama">
                      {{ $a->siswa?->nama_siswa ?? '-' }}
                      @if ($bedaAgama)
                        <span class="badge bg-secondary d-block mt-1" style="white-space:normal">Agama: {{ $blokirAgama[$a->id] }} — tidak diisi di mapel ini</span>
                      @endif
                    </td>
                    @foreach ($penilaians as $p)
                      <td>
                        <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                          name="nilai[{{ $a->id }}][{{ $p->id }}]"
                          value="{{ $nilai[$a->id]['P'][$p->id] ?? '' }}" @if ($bedaAgama) disabled @endif>
                      </td>
                    @endforeach
                    <td class="text-end fw-semibold" data-na-untuk="{{ $a->id }}">{{ isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null ? (int) round((float) $akhir[$a->id]->nilai_akhir) : '–' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          @if (!empty($blokirAgama))
            <div class="alert alert-info py-2">Baris kelabu adalah siswa yang agamanya berbeda dengan mapel ini — selnya dikunci supaya tidak salah isi. Bila agama siswa itu yang keliru, perbaiki dulu data agamanya di menu Siswa.</div>
          @endif
          <button type="submit" class="btn btn-primary btn-simpan-kisi">Simpan Nilai Sumatif</button>
          <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
        </div>
      </div>
    </form>

    @foreach ($penilaians as $p)
      <form method="POST" id="form-hapus-penilaian-{{ $p->id }}" action="{{ route('rapor.nilai.penilaian.destroy', [$pengampu->id, $p->id]) }}"
        onsubmit="return confirm('Hapus penilaian ini beserta semua nilainya?')">
        @csrf
        @method('DELETE')
      </form>
    @endforeach
  @endif

  {{-- Modal tambah penilaian --}}
  <div class="modal fade" id="modal-tambah-penilaian" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.nilai.penilaian.store', $pengampu->id) }}" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Tambah Penilaian Sumatif</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Target Capaian</label>
            <select name="target_id" id="penilaian-target" class="form-select">
              <option value="">— Buat target baru (isi di bawah) —</option>
              @foreach ($targets as $t)
                <option value="{{ $t->id }}">{{ $t->kode ? $t->kode . ' — ' : '' }}{{ \Illuminate\Support\Str::limit($t->teks, 70) }}</option>
              @endforeach
            </select>
          </div>
          <div id="target-baru-wrap">
            <div class="mb-3">
              <label class="form-label">Kode Target Baru (boleh kosong)</label>
              <input type="text" name="target_baru_kode" class="form-control" maxlength="20" placeholder="mis. KD.1">
            </div>
            <div class="mb-3">
              <label class="form-label">Teks Target Baru</label>
              <textarea name="target_baru_teks" class="form-control" rows="2" placeholder="memahami pesan dalam teks narasi"></textarea>
              <div class="form-text">Diisi hanya bila targetnya belum ada di daftar. Target baru tersimpan ke bank Target Capaian mapel ini.</div>
            </div>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Batas Ketercapaian (wajib diisi)</label>
              <input type="number" name="batas" class="form-control" min="0" max="100" step="0.01" placeholder="mis. 70" required>
              <div class="form-text">Nilai di bawah batas ini ditulis "perlu penguatan" di deskripsi; nilai jauh di atas batas menjadi capaian terkuat.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bobot</label>
              <input type="number" name="bobot" class="form-control" min="0.01" max="100" step="0.01" value="1" required>
              <div class="form-text">Penilaian berbobot lebih besar lebih menentukan rata-rata sumatif.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Penilaian</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Modal ubah penilaian --}}
  <div class="modal fade" id="modal-ubah-penilaian" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" id="form-ubah-penilaian" action="" class="modal-content">
        @csrf
        @method('PUT')
        <div class="modal-header">
          <h5 class="modal-title">Ubah Penilaian Sumatif</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Target Capaian</label>
            <select name="target_id" id="ubah-target" class="form-select" required>
              @foreach ($targets as $t)
                <option value="{{ $t->id }}">{{ $t->kode ? $t->kode . ' — ' : '' }}{{ \Illuminate\Support\Str::limit($t->teks, 70) }}</option>
              @endforeach
            </select>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Batas Ketercapaian (wajib diisi)</label>
              <input type="number" name="batas" id="ubah-batas" class="form-control" min="0" max="100" step="0.01" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bobot</label>
              <input type="number" name="bobot" id="ubah-bobot" class="form-control" min="0.01" max="100" step="0.01" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var pilih = document.getElementById('penilaian-target');
      var baruWrap = document.getElementById('target-baru-wrap');
      function segar() {
        baruWrap.style.display = pilih.value === '' ? '' : 'none';
      }
      pilih.addEventListener('change', segar);
      segar();

      var updateTpl = @json(route('rapor.nilai.penilaian.update', [$pengampu->id, '__ID__']));
      var formUbah = document.getElementById('form-ubah-penilaian');
      document.querySelectorAll('.btn-ubah-penilaian').forEach(function (btn) {
        btn.addEventListener('click', function () {
          formUbah.action = updateTpl.replace('__ID__', btn.dataset.id);
          document.getElementById('ubah-target').value = btn.dataset.target;
          document.getElementById('ubah-batas').value = btn.dataset.batas;
          document.getElementById('ubah-bobot').value = btn.dataset.bobot;
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ubah-penilaian')).show();
        });
      });
    });
  </script>

  <script>
    // Simpan kisi TANPA muat ulang halaman (Optimalisasi A):
    // posisi dan fokus guru tidak hilang setiap kali menyimpan.
    // Bila jalur cepat ini gagal, formulir dikirim cara biasa.
    document.addEventListener('DOMContentLoaded', function () {
      var form = document.getElementById('form-kisi-ajax');
      if (!form) return;
      var btns = form.querySelectorAll('.btn-simpan-kisi');
      var statusEls = form.querySelectorAll('.status-simpan-kisi');
      function setStatus(t) { statusEls.forEach(function (s) { s.textContent = t; }); }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        btns.forEach(function (b) { b.disabled = true; });
        setStatus('Menyimpan…');
        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
          if (!r.ok) throw new Error('gagal');
          return r.json();
        }).then(function (j) {
          setStatus('✓ ' + (j.pesan || 'Tersimpan.'));
          if (j.na) {
            Object.keys(j.na).forEach(function (id) {
              var sel = form.querySelector('[data-na-untuk="' + id + '"]');
              if (sel) sel.textContent = (j.na[id] === null || j.na[id] === undefined) ? '–' : Math.round(parseFloat(j.na[id]));
            });
          }
          btns.forEach(function (b) { b.disabled = false; });
        }).catch(function () {
          form.submit();
        });
      });
    });
  </script>

  {{-- Modal konversi nilai (interpolasi linier) --}}
  <div class="modal fade" id="modal-konversi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Konversi Nilai — Interpolasi Linier</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small">
            Menyesuaikan sebaran nilai satu kolom secara adil: nilai terendah saat ini dipetakan ke batas
            bawah baru, nilai tertinggi ke batas atas baru, dan nilai di antaranya digeser sebanding.
            Urutan siswa tidak berubah. Siswa yang nilainya sudah FINAL atau beda agama tidak diubah.
          </p>
          <div class="mb-3">
            <label class="form-label" for="konv-target">Nilai yang dikonversi</label>
            <select id="konv-target" class="form-select">
              @foreach ($penilaians as $p)
                <option value="{{ $p->id }}">Penilaian {{ $loop->iteration }} @if ($p->target_teks) — {{ $p->target_teks }} @endif</option>
              @endforeach
              <option value="sa">Sumatif Akhir</option>
            </select>
            <div class="form-text" id="konv-info">Memuat data kolom…</div>
          </div>
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label" for="konv-bawah-lama">Nilai bawah saat ini</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-bawah-lama">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-atas-lama">Nilai atas saat ini</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-atas-lama">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-bawah-baru">Batas bawah baru</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-bawah-baru">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-atas-baru">Batas atas baru</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-atas-baru">
            </div>
          </div>
          <div class="alert alert-danger py-2 mt-3" id="konv-galat" style="display:none"></div>
          <div id="konv-pratinjau" class="mt-3" style="display:none">
            <h6 class="mb-2">Pratinjau — belum tersimpan</h6>
            <div class="table-responsive" style="max-height:40vh; overflow:auto">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th>Nama</th>
                    <th class="text-end">Nilai Sekarang</th>
                    <th class="text-end">Nilai Baru</th>
                    <th class="text-end">Nilai Akhir Sekarang</th>
                    <th class="text-end">Nilai Akhir Baru</th>
                  </tr>
                </thead>
                <tbody id="konv-baris"></tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="button" class="btn btn-outline-primary" id="konv-proses">Proses / Pratinjau</button>
          <form method="POST" action="{{ route('rapor.nilai.konversi.terapkan', $pengampu->id) }}" class="d-inline" id="form-konv-terapkan">
            @csrf
            <input type="hidden" name="target" id="konv-h-target">
            <input type="hidden" name="bawah_lama" id="konv-h-bawah-lama">
            <input type="hidden" name="atas_lama" id="konv-h-atas-lama">
            <input type="hidden" name="bawah_baru" id="konv-h-bawah-baru">
            <input type="hidden" name="atas_baru" id="konv-h-atas-baru">
            <button type="submit" class="btn btn-primary" id="konv-terapkan" disabled>Terapkan Konversi</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Konversi nilai (interpolasi linier): muat statistik kolom
    // (min/maks terisi otomatis), buat pratinjau, lalu terapkan
    // lewat formulir biasa — server menghitung ulang dari
    // parameter yang sama, bukan dari angka pratinjau.
    document.addEventListener('DOMContentLoaded', function () {
      var modal = document.getElementById('modal-konversi');
      if (!modal) return;
      var token = document.querySelector('#form-konv-terapkan input[name="_token"]').value;
      var urlData = @json(route('rapor.nilai.konversi.data', $pengampu->id));
      var urlPratinjau = @json(route('rapor.nilai.konversi.pratinjau', $pengampu->id));
      var target = document.getElementById('konv-target');
      var info = document.getElementById('konv-info');
      var galat = document.getElementById('konv-galat');
      var btnProses = document.getElementById('konv-proses');
      var btnTerapkan = document.getElementById('konv-terapkan');
      var kotakPratinjau = document.getElementById('konv-pratinjau');
      var tbody = document.getElementById('konv-baris');
      var kolomAda = false;

      function kirim(url, data) {
        var fd = new FormData();
        fd.append('_token', token);
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json().then(function (j) { return { okHttp: r.ok, j: j }; }); });
      }
      function fmt(v) {
        if (v === null || v === undefined) return '–';
        return (Math.round(parseFloat(v) * 100) / 100).toString();
      }
      function tampilGalat(t) {
        if (t) { galat.textContent = t; galat.style.display = ''; }
        else { galat.style.display = 'none'; }
      }
      function parameter() {
        return {
          target: target.value,
          bawah_lama: document.getElementById('konv-bawah-lama').value,
          atas_lama: document.getElementById('konv-atas-lama').value,
          bawah_baru: document.getElementById('konv-bawah-baru').value,
          atas_baru: document.getElementById('konv-atas-baru').value
        };
      }
      function muatData() {
        tampilGalat(null);
        btnTerapkan.disabled = true;
        kotakPratinjau.style.display = 'none';
        info.textContent = 'Memuat data kolom…';
        kirim(urlData, { target: target.value }).then(function (h) {
          if (!h.j.ok) { info.textContent = ''; tampilGalat(h.j.pesan || 'Gagal memuat data.'); kolomAda = false; return; }
          if (!h.j.jumlah) { info.textContent = 'Kolom ini belum memiliki nilai — tidak ada yang dapat dikonversi.'; kolomAda = false; return; }
          kolomAda = true;
          info.textContent = 'Terisi ' + h.j.jumlah + ' nilai — terendah ' + fmt(h.j.min) + ', tertinggi ' + fmt(h.j.max) + '. Nilai bawah/atas saat ini terisi otomatis dari data ini.';
          document.getElementById('konv-bawah-lama').value = h.j.min;
          document.getElementById('konv-atas-lama').value = h.j.max;
          document.getElementById('konv-bawah-baru').value = h.j.min;
          document.getElementById('konv-atas-baru').value = h.j.max;
        }).catch(function () { tampilGalat('Gagal memuat data kolom.'); });
      }
      modal.addEventListener('shown.bs.modal', muatData);
      target.addEventListener('change', muatData);
      ['konv-bawah-lama', 'konv-atas-lama', 'konv-bawah-baru', 'konv-atas-baru'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () { btnTerapkan.disabled = true; });
      });
      btnProses.addEventListener('click', function () {
        if (!kolomAda) { tampilGalat('Kolom ini belum memiliki nilai.'); return; }
        tampilGalat(null);
        btnProses.disabled = true;
        kirim(urlPratinjau, parameter()).then(function (h) {
          btnProses.disabled = false;
          if (!h.j.ok) { tampilGalat(h.j.pesan || 'Parameter tidak sah.'); return; }
          tbody.innerHTML = '';
          h.j.baris.forEach(function (b) {
            var tr = document.createElement('tr');
            if (b.dilewati) tr.className = 'table-secondary';
            tr.innerHTML = '<td></td><td class="text-end"></td><td class="text-end fw-semibold"></td><td class="text-end"></td><td class="text-end fw-semibold"></td>';
            tr.children[0].textContent = b.nama + (b.dilewati ? ' (' + b.dilewati + ' — tidak diubah)' : '');
            tr.children[1].textContent = fmt(b.lama);
            tr.children[2].textContent = fmt(b.baru);
            tr.children[3].textContent = fmt(b.na_lama);
            tr.children[4].textContent = fmt(b.na_baru);
            tbody.appendChild(tr);
          });
          kotakPratinjau.style.display = '';
          var par = parameter();
          document.getElementById('konv-h-target').value = par.target;
          document.getElementById('konv-h-bawah-lama').value = par.bawah_lama;
          document.getElementById('konv-h-atas-lama').value = par.atas_lama;
          document.getElementById('konv-h-bawah-baru').value = par.bawah_baru;
          document.getElementById('konv-h-atas-baru').value = par.atas_baru;
          btnTerapkan.disabled = false;
        }).catch(function () {
          btnProses.disabled = false;
          tampilGalat('Gagal membuat pratinjau.');
        });
      });
    });
  </script>

@endsection
