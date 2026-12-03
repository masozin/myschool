@extends('layouts/layoutMaster')

@section('title', 'Pratinjau Nilai Rapor')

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

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">
        {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
        (Fase {{ $fase }}, {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})
      </h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Guru: {{ $pengampu->ptk?->nama_ptk ?? '-' }}. Halaman ini adalah <strong>pratinjau</strong> nilai.
        Pengisian dilakukan lewat tombol di bawah. Nilai rapor adalah gabungan tertimbang dari nilai
        sumatif dan nilai sumatif akhir dengan bobot
        <strong>{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }} : {{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}</strong>
        — ubah lewat tombol Atur Bobot.
      </p>
      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="border rounded p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary rounded-pill">1</span>
              <strong>Nilai Sumatif</strong>
              @php($semuaTerkirimLangkah = ($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0))
              @if ($langkah['total'] > 0 && $langkah['sumatif'] >= $langkah['total'] && $langkah['penilaian_lengkap'])
                <span class="badge {{ $semuaTerkirimLangkah ? 'bg-secondary' : 'bg-success' }} ms-auto">{{ $semuaTerkirimLangkah ? 'Terkunci' : 'Selesai' }}</span>
              @endif
            </div>
            <p class="text-muted small mb-2">{{ $langkah['sumatif'] }} dari {{ $langkah['total'] }} siswa sudah punya nilai sumatif.</p>
            <div class="mb-2"><span class="badge bg-label-info">{{ $penilaians->count() }} Penilaian Sumatif</span></div>
            @if (($langkah['sel_kosong'] ?? 0) > 0)
              <p class="text-warning small mb-2">{{ $langkah['sel_kosong'] }} sel penilaian masih kosong.</p>
            @endif
            <a href="{{ route('rapor.nilai.sumatif', $pengampu->id) }}" class="btn btn-primary btn-sm @if ($semuaTerkirimLangkah || ($sudahFinalisasi ?? false)) disabled @endif" @if ($semuaTerkirimLangkah || ($sudahFinalisasi ?? false)) aria-disabled="true" tabindex="-1" @endif><i class="ri ri-edit-line me-1"></i>Isi Sumatif</a>
          </div>
        </div>
        <div class="col-md-4">
          <div class="border rounded p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary rounded-pill">2</span>
              <strong>Sumatif Akhir</strong>
              @if ($langkah['total'] > 0 && $langkah['sa'] >= $langkah['total'])
                <span class="badge {{ $semuaTerkirimLangkah ? 'bg-secondary' : 'bg-success' }} ms-auto">{{ $semuaTerkirimLangkah ? 'Terkunci' : 'Selesai' }}</span>
              @endif
            </div>
            <p class="text-muted small mb-2">{{ $langkah['sa'] }} dari {{ $langkah['total'] }} siswa sudah punya nilai sumatif akhir.</p>
            <a href="{{ route('rapor.nilai.sumatif_akhir', $pengampu->id) }}" class="btn btn-primary btn-sm @if ($semuaTerkirimLangkah || ($sudahFinalisasi ?? false)) disabled @endif" @if ($semuaTerkirimLangkah || ($sudahFinalisasi ?? false)) aria-disabled="true" tabindex="-1" @endif><i class="ri ri-edit-line me-1"></i>Isi Sumatif Akhir</a>
          </div>
        </div>
        <div class="col-md-4">
          <div class="border rounded p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary rounded-pill">3</span>
              <strong>Deskripsi &amp; Kirim</strong>
              @if ($langkah['total'] > 0 && $langkah['final'] >= $langkah['total'])
                <span class="badge bg-success ms-auto">{{ ($sudahFinalisasi ?? false) ? 'Sudah FINAL' : 'Sudah Dikirim' }}</span>
              @elseif ($langkah['total'] > 0 && $langkah['na'] >= $langkah['total'] && $langkah['sa'] >= $langkah['total'] && $langkah['penilaian_lengkap'])
                <span class="badge bg-label-primary ms-auto">Siap dikirim</span>
              @endif
            </div>
            <p class="text-muted small mb-2">Nilai rapor terbentuk untuk {{ $langkah['na'] }} dari {{ $langkah['total'] }} siswa @if ($langkah['final'] > 0) — {{ $langkah['final'] }} {{ ($sudahFinalisasi ?? false) ? 'sudah FINAL' : 'sudah dikirim' }} @endif. Periksa deskripsinya, lalu kunci dengan tombol Kirim di sana.</p>
            <a href="{{ route('rapor.nilai.deskripsi', $pengampu->id) }}" class="btn btn-primary btn-sm"><i class="ri ri-file-text-line me-1"></i>Periksa &amp; Kirim</a>
          </div>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-bobot" @if ((($langkah['final'] ?? 0) > 0) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-scales-line me-1"></i>Atur Bobot</button>
        <a href="{{ route('rapor.nilai.impor', $pengampu->id) }}" class="btn btn-outline-primary @if ((($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0)) || ($sudahFinalisasi ?? false)) disabled @endif" @if ((($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0)) || ($sudahFinalisasi ?? false)) aria-disabled="true" tabindex="-1" @endif><i class="ri ri-upload-2-line me-1"></i>Impor Nilai</a>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-konversi" @if ((($langkah['final'] ?? 0) > 0) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-exchange-line me-1"></i>Konversi Nilai</button>
      </div>
      @if (($langkah['final'] ?? 0) > 0)
        <div class="alert alert-info mt-3 mb-0 py-2">Bobot dan Konversi dikunci karena pengampu ini sudah dikirim. Batalkan kirim dulu di halaman Deskripsi &amp; Nilai Rapor bila perlu mengubahnya.</div>
      @endif
      @if ($sudahFinalisasi ?? false)
        <div class="alert alert-danger mt-3 mb-0 py-2">Rombel ini sudah <strong>difinalisasi</strong> wali kelas — seluruh isian pengampu ini terkunci. Minta admin/operator membuka kunci finalisasi di halaman Rapor Kelas bila memang perlu mengubah nilai.</div>
      @endif

      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada penilaian sumatif untuk pengampu ini. Tekan <strong>Input Nilai Sumatif</strong> lalu
          <strong>Tambah Penilaian</strong> untuk membuat penilaian pertama (pilih target capaiannya di sana).
        </div>
      @endif
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Pratinjau Nilai</h5></div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Nama</th>
              <th class="text-end" style="width:7rem">Sumatif</th>
              <th class="text-end" style="width:7.5rem">Sumatif Akhir</th>
              <th class="text-end" style="width:8rem">Nilai Rapor</th>
              <th style="min-width:24rem">Deskripsi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sumatif'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sumatif'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sa'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sa'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">
                  @if (isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null)
                    <strong>{{ rtrim(rtrim(number_format((float) $akhir[$a->id]->nilai_akhir, 2, '.', ''), '0'), '.') }}</strong>
                    @if ($akhir[$a->id]->status === 'final')
                      <span class="badge bg-success">{{ ($sudahFinalisasi ?? false) ? 'FINAL' : 'Dikirim' }}</span>
                    @endif
                  @endif
                  @if (!isset($akhir[$a->id]) || $akhir[$a->id]->nilai_akhir === null)
                    @if (isset($ringkasan[$a->id]) && $ringkasan[$a->id]['na'] !== null)
                      <span class="text-muted">{{ round($ringkasan[$a->id]['na']) }} (pratinjau)</span>
                    @endif
                    @if (!isset($ringkasan[$a->id]) || $ringkasan[$a->id]['na'] === null)
                      -
                    @endif
                  @endif
                </td>
                <td>
                  @if (isset($akhir[$a->id]) && $akhir[$a->id]->deskripsi)
                    <span class="text-muted" title="{{ $akhir[$a->id]->deskripsi }}">{{ \Illuminate\Support\Str::limit($akhir[$a->id]->deskripsi, 260) }}</span>
                  @endif
                  @if (!isset($akhir[$a->id]) || !$akhir[$a->id]->deskripsi)
                    <span class="text-muted">-</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="text-muted mb-0">
        Nilai Sumatif adalah rata-rata tertimbang bobot dari semua penilaian sumatif siswa.
        Nilai Rapor tersimpan dan dihitung ulang otomatis setiap kali nilai atau bobot disimpan —
        tanda "pratinjau" hanya muncul bila nilai rapor belum tersimpan. Kunci nilai dengan
        tombol Kirim di halaman <strong>Deskripsi &amp; Nilai Rapor</strong>.
      </p>
    </div>
  </div>

  {{-- Modal atur bobot --}}
  <div class="modal fade" id="modal-bobot" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.nilai.bobot', $pengampu->id) }}" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Atur Bobot Nilai</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted">
            Perbandingan antara nilai sumatif dan nilai sumatif akhir dalam membentuk nilai rapor
            untuk pengampu ini. Contoh: 60 dan 40 berarti nilai rapor = 60% nilai sumatif + 40% nilai sumatif akhir.
          </p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif</label>
              <input type="number" name="bobot_sumatif" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif Akhir</label>
              <input type="number" name="bobot_sumatif_akhir" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Bobot</button>
        </div>
      </form>
    </div>
  </div>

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
            Urutan siswa tidak berubah. Siswa yang nilainya sudah dikirim atau beda agama tidak diubah.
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
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-bawah-lama" readonly tabindex="-1">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-atas-lama">Nilai atas saat ini</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-atas-lama" readonly tabindex="-1">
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
          <p class="form-text mt-2 mb-0">Nilai bawah/atas saat ini terbaca otomatis dari nilai siswa dan tidak dapat diubah, agar konversi selalu berangkat dari data sebenarnya.</p>
          <div class="alert alert-danger py-2 mt-3" id="konv-galat" style="display:none"></div>
          <div id="konv-pratinjau" class="mt-3" style="display:none">
            <h6 class="mb-2">Pratinjau — belum tersimpan</h6>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th>Nama</th>
                    <th class="text-end">Nilai Sekarang</th>
                    <th class="text-end">Nilai Baru</th>
                    <th class="text-end">Nilai Rapor Sekarang</th>
                    <th class="text-end">Nilai Rapor Baru</th>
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
    // (min/maks terisi otomatis dan hanya-baca), buat pratinjau,
    // lalu terapkan lewat formulir biasa — server menghitung
    // ulang dari parameter yang sama, bukan dari angka pratinjau.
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
          info.textContent = 'Terisi ' + h.j.jumlah + ' nilai — terendah ' + fmt(h.j.min) + ', tertinggi ' + fmt(h.j.max) + '.';
          document.getElementById('konv-bawah-lama').value = h.j.min;
          document.getElementById('konv-atas-lama').value = h.j.max;
          document.getElementById('konv-bawah-baru').value = h.j.min;
          document.getElementById('konv-atas-baru').value = h.j.max;
        }).catch(function () { tampilGalat('Gagal memuat data kolom.'); });
      }
      modal.addEventListener('shown.bs.modal', muatData);
      target.addEventListener('change', muatData);
      ['konv-bawah-baru', 'konv-atas-baru'].forEach(function (id) {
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
