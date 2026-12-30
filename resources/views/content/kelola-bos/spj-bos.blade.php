@extends('layouts/layoutMaster')

@section('title', 'SPJ BOS')

@section('content')

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/kelola-bos/spj-bos') }}">
          <select name="sekolah_id" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach ($daftarSekolah as $ds)
              <option value="{{ $ds->id }}" {{ $ds->id === $sekolahId ? 'selected' : '' }}>
                {{ $ds->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $ds->id }}</option>
            @endforeach
          </select>
        </form>
      </div>
    </div>
  @endhasanyrole

  @if (!$sekolahId)
    <div class="alert alert-warning">Pilih sekolah dulu lewat pemilih di atas — data BOS mengikuti sekolah yang
      dipilih.</div>
  @else
    {{-- Kepala halaman --}}
    <div class="card mb-4">
      <div class="card-body py-4 d-flex align-items-center gap-4 flex-wrap">
        <div class="avatar avatar-xl flex-shrink-0">
          <span class="avatar-initial rounded-circle bg-label-primary">
            <i class="icon-base ri ri-file-text-line ri-28px"></i>
          </span>
        </div>
        <div class="flex-grow-1">
          <h5 class="mb-1">SPJ BOS — Laporan Singkat per Tahap</h5>
          <p class="mb-0 text-muted">{{ $sekolah->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $sekolah->id }}
            &middot; dokumen pertanggungjawaban dana BOS disusun otomatis dari BKU
            @if ($sinkronTerakhir)
              &middot; Data per sinkron terakhir: {{ $sinkronTerakhir->created_at->format('d-m-Y H:i') }}
            @endif
          </p>
        </div>
      </div>
    </div>

    {{-- Pilihan tahun, tahap & sumber dana --}}
    <div class="card mb-4">
      <div class="card-body py-3">
        <form method="GET" action="{{ url('/kelola-bos/spj-bos') }}" class="row g-3 align-items-end">
          @if ($sekolahId && request('sekolah_id'))
            <input type="hidden" name="sekolah_id" value="{{ request('sekolah_id') }}">
          @endif
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahun" id="spj-tahun" class="form-select" onchange="this.form.submit()">
                @foreach ($daftarTahun as $th)
                  <option value="{{ $th }}" {{ $tahunTerpilih === $th ? 'selected' : '' }}>{{ $th }}</option>
                @endforeach
              </select>
              <label for="spj-tahun">Tahun Anggaran</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahap" id="spj-tahap" class="form-select" onchange="this.form.submit()">
                <option value="1" {{ $tahapTerpilih === 1 ? 'selected' : '' }}>Tahap I (Jan–Jun)</option>
                <option value="2" {{ $tahapTerpilih === 2 ? 'selected' : '' }}>Tahap II (Jul–Des)</option>
              </select>
              <label for="spj-tahap">Tahap</label>
            </div>
          </div>
          <div class="col-12 col-md-3">
            <div class="form-floating form-floating-outline">
              <select name="sumber_dana" id="spj-sumber" class="form-select" onchange="this.form.submit()">
                @foreach ($daftarSumber as $sd)
                  <option value="{{ $sd->id_ref_sumber_dana }}"
                    {{ $sumberTerpilih === (int) $sd->id_ref_sumber_dana ? 'selected' : '' }}>
                    {{ $sd->nama_sumber_dana }}</option>
                @endforeach
              </select>
              <label for="spj-sumber">Sumber Dana</label>
            </div>
          </div>
        </form>
      </div>
    </div>

    @if (!$dataSpj)
      <div class="alert alert-info">Belum ada data anggaran BOS untuk sekolah ini. Sinkronkan dulu dari ARKAS
        lewat agen sinkron.</div>
    @else
      @php
        $rp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
        $saldoAwalTotal = $dataSpj['saldo_awal']['tunai'] + $dataSpj['saldo_awal']['bank'];
        $saldoAkhirTotal = $dataSpj['saldo_akhir']['tunai'] + $dataSpj['saldo_akhir']['bank'];
        $penerimaanTotal = $dataSpj['agregat']['pendapatan_bos'] + $dataSpj['agregat']['bunga_bank'];
        $paramCetak = array_filter([
            'sekolah_id' => request('sekolah_id'),
            'tahun' => $tahunTerpilih,
            'tahap' => $tahapTerpilih,
            'sumber_dana' => $sumberTerpilih,
        ], fn($v) => $v !== null && $v !== '');
        $urlCetak = fn($jenis) => url('/kelola-bos/spj-bos/cetak/' . $jenis) . '?' . http_build_query($paramCetak);
        $dokumen = [
            'sampul' => ['Sampul', 'Halaman muka Laporan Singkat Penggunaan Dana BOS.', 'ri-booklet-line'],
            'pengantar' => ['Surat Pengantar', 'Surat pengantar laporan ke Kepala Dinas c.q. Tim BOS Kabupaten, beserta daftar lampirannya.', 'ri-mail-send-line'],
            'pernyataan' => ['Surat Pernyataan Tanggung Jawab', 'Pernyataan Kepala Sekolah atas realisasi pendapatan dan belanja tahap ini.', 'ri-shield-check-line'],
            'sp3b' => ['SP3B', 'Surat Permohonan Pengesahan Pendapatan dan Belanja Sekolah.', 'ri-file-check-line'],
            'realisasi' => ['Realisasi', 'Rincian pendapatan dan belanja dana BOS per tahap beserta rincian belanja per rekening.', 'ri-table-line'],
        ];
      @endphp

      {{-- Kartu ringkasan tahap terpilih --}}
      <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="card h-100 bg-label-secondary">
            <div class="card-body py-3">
              <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-secondary text-white"><i class="icon-base ri ri-wallet-3-line"></i></span></span>
                <div>
                  <div class="small">Saldo Awal Tahap {{ $dataSpj['tahap_romawi'] }}</div>
                  <div class="fw-semibold">{{ $rp($saldoAwalTotal) }}</div>
                  <div class="small">Tunai {{ $rp($dataSpj['saldo_awal']['tunai']) }} · Bank
                    {{ $rp($dataSpj['saldo_awal']['bank']) }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card h-100 bg-label-success">
            <div class="card-body py-3">
              <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-success text-white"><i class="icon-base ri ri-hand-coin-line"></i></span></span>
                <div>
                  <div class="small">Penerimaan</div>
                  <div class="fw-semibold">{{ $rp($penerimaanTotal) }}</div>
                  <div class="small">BOS {{ $rp($dataSpj['agregat']['pendapatan_bos']) }} · Bunga
                    {{ $rp($dataSpj['agregat']['bunga_bank']) }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card h-100 bg-label-danger">
            <div class="card-body py-3">
              <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-danger text-white"><i class="icon-base ri ri-shopping-cart-line"></i></span></span>
                <div>
                  <div class="small">Belanja</div>
                  <div class="fw-semibold">{{ $rp($dataSpj['agregat']['belanja_total']) }}</div>
                  <div class="small">Pegawai {{ $rp($dataSpj['agregat']['belanja']['pegawai']) }} · Barang/Jasa
                    {{ $rp($dataSpj['agregat']['belanja']['barang_jasa']) }} · Modal
                    {{ $rp($dataSpj['agregat']['belanja']['modal']) }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div class="col-6 col-md-3">
          <div class="card h-100 bg-label-primary">
            <div class="card-body py-3">
              <div class="d-flex align-items-center gap-2">
                <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-primary text-white"><i class="icon-base ri ri-safe-2-line"></i></span></span>
                <div>
                  <div class="small">Saldo Akhir Tahap {{ $dataSpj['tahap_romawi'] }}</div>
                  <div class="fw-semibold">{{ $rp($saldoAkhirTotal) }}</div>
                  <div class="small">Tunai {{ $rp($dataSpj['saldo_akhir']['tunai']) }} · Bank
                    {{ $rp($dataSpj['saldo_akhir']['bank']) }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {{-- Daftar dokumen --}}
      <div class="card mb-4">
        <div class="card-header py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h6 class="mb-0">Dokumen Laporan Singkat — Tahap {{ $dataSpj['tahap_romawi'] }} {{ $tahunTerpilih }}
            ({{ $dataSpj['label_periode'] }})</h6>
          <a href="{{ $urlCetak('paket') }}" target="_blank" class="btn btn-primary btn-sm" data-cetak-spj="paket">
            <i class="icon-base ri ri-printer-line me-1"></i>Cetak Semua (1 PDF)</a>
        </div>
        <div class="list-group list-group-flush">
          @foreach ($dokumen as $jenis => $info)
            <div class="list-group-item d-flex align-items-center gap-3 py-3">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-primary text-primary"><i class="icon-base ri {{ $info[2] }}"></i></span></span>
              <div class="flex-grow-1">
                <div class="fw-semibold">{{ $info[0] }}</div>
                <div class="text-muted small">{{ $info[1] }}</div>
                @if (in_array($jenis, ['pengantar', 'pernyataan', 'sp3b'], true))
                  <div data-wadah-nomor="{{ $jenis }}">
                    @if (!empty($nomorTersimpan[$jenis]))
                      <div class="input-group input-group-sm mt-2" style="max-width: 360px;">
                        <input type="text" class="form-control" value="{{ $nomorTersimpan[$jenis] }}" readonly>
                        <span class="input-group-text bg-label-success text-success">
                          <i class="icon-base ri ri-lock-line me-1"></i>Terbit</span>
                      </div>
                    @endif
                    @if (empty($nomorTersimpan[$jenis]))
                      <div class="input-group input-group-sm mt-2" style="max-width: 440px;">
                        <input type="text" class="form-control" data-nomor-untuk="{{ $jenis }}"
                          placeholder="Nomor surat (kosong = pola titik)">
                        @if ($nomorAktif)
                          <button type="button" class="btn btn-outline-secondary" data-generate-nomor="{{ $jenis }}"
                            title="Isi nomor berikutnya dari penomoran surat sekolah (pratinjau, belum tersimpan)">
                            <i class="icon-base ri ri-refresh-line me-1"></i>Generate</button>
                          <button type="button" class="btn btn-primary" data-terapkan-nomor="{{ $jenis }}" disabled
                            title="Generate dulu, lalu terapkan: nomor diterbitkan resmi ke daftar Surat Keluar dan terkunci">
                            Terapkan</button>
                        @endif
                      </div>
                    @endif
                  </div>
                @endif
              </div>
              <a href="{{ $urlCetak($jenis) }}" target="_blank" class="btn btn-outline-primary btn-sm"
                data-cetak-spj="{{ $jenis }}">
                <i class="icon-base ri ri-printer-line me-1"></i>Cetak PDF</a>
            </div>
          @endforeach
        </div>
      </div>

      {{-- Dokumen Fase 2: inventaris, pajak, BPK --}}
      @php
        $dokumen2 = [
            'kib-b' => ['KIB B — Peralatan dan Mesin', 'Kartu Inventaris Barang peralatan dan mesin dari belanja modal tahap ini (mendatar).', 'ri-tools-line'],
            'kib-e' => ['KIB E — Buku', 'Kartu Inventaris Barang buku dan aset tetap lainnya dari belanja modal tahap ini (mendatar).', 'ri-book-2-line'],
            'rekap-kib' => ['Rekap KIB B dan KIB E', 'Rekapitulasi nilai KIB B dan KIB E tahap ini.', 'ri-archive-line'],
            'rekap-pajak' => ['Rekap Pajak', 'Rekap pajak belanja per grup belanja pada tahap ini, lengkap dengan tanggal transaksi dan jenis PPh-nya (PPh 21, 23, dan lainnya).', 'ri-percent-line'],
            'rekon-pajak' => ['Rekon Pajak', 'Kertas Kerja Rekonsiliasi atas Penyetoran Pajak Pusat tahap ini, satu baris per jenis pajak lengkap dengan kode akun pajaknya. Tanggal bayar, NTPN, ID billing, dan kode e-Bupot diisi lewat tombol Isi Data dan ikut tampil di Excel.', 'ri-scales-3-line'],
            'bpk-2022' => ['BPK Format v2022', 'Format BPK versi 2022 untuk laporan ke kabupaten (mendatar).', 'ri-government-line'],
            'bpk-2024' => ['BPK Format v2024', 'Format BPK versi 2024 untuk laporan ke kabupaten (mendatar).', 'ri-government-line'],
        ];
      @endphp
      <div class="card mb-4">
        <div class="card-header py-3">
          <h6 class="mb-0">Dokumen Inventaris, Pajak &amp; BPK — Tahap {{ $dataSpj['tahap_romawi'] }}
            {{ $tahunTerpilih }}</h6>
        </div>
        <div class="list-group list-group-flush">
          @foreach ($dokumen2 as $jenis => $info)
            <div class="list-group-item d-flex align-items-center gap-3 py-3">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-info text-info"><i class="icon-base ri {{ $info[2] }}"></i></span></span>
              <div class="flex-grow-1">
                <div class="fw-semibold">{{ $info[0] }}</div>
                <div class="text-muted small">{{ $info[1] }}</div>
              </div>
              @if ($jenis === 'rekon-pajak')
                <a href="{{ url('/kelola-bos/spj-bos/rekon-pajak') . '?' . http_build_query($paramCetak) }}"
                  class="btn btn-outline-primary btn-sm">
                  <i class="icon-base ri ri-edit-line me-1"></i>Isi Data</a>
              @endif
              @if (in_array($jenis, ['kib-b', 'kib-e', 'rekap-kib', 'rekap-pajak', 'rekon-pajak'], true))
                <a href="{{ url('/kelola-bos/spj-bos/excel/' . $jenis) . '?' . http_build_query($paramCetak) }}"
                  class="btn btn-outline-success btn-sm">
                  <i class="icon-base ri ri-file-excel-2-line me-1"></i>Unduh Excel</a>
              @endif
              @if ($jenis !== 'rekon-pajak')
                <a href="{{ $urlCetak($jenis) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                  <i class="icon-base ri ri-printer-line me-1"></i>Cetak PDF</a>
              @endif
            </div>
          @endforeach
        </div>
      </div>

      {{-- Dokumen Fase 3: kas bulanan --}}
      @php
        $dokumen3 = [
            'data-kas' => ['Data KAS', 'Data penutupan BKU per bulan pada tahap ini: penerimaan, pengeluaran, saldo tunai & bank, tanggal penutupan (mendatar).', 'ri-safe-2-line'],
            'k7b' => ['K7B — Register Penutupan Kas', 'Register penutupan kas untuk setiap bulan pada tahap ini (satu register per halaman). Rincian pecahan uang dapat diisi otomatis dari saldo tunai, atau dikosongkan untuk ditulis manual.', 'ri-booklet-line'],
            'k7c' => ['K7C — Berita Acara Pemeriksaan Kas', 'Berita acara pemeriksaan kas untuk setiap bulan pada tahap ini (satu berita acara per halaman).', 'ri-file-search-line'],
        ];
      @endphp
      <div class="card mb-4">
        <div class="card-header py-3">
          <h6 class="mb-0">Dokumen Kas Bulanan — Tahap {{ $dataSpj['tahap_romawi'] }}
            {{ $tahunTerpilih }}</h6>
        </div>
        <div class="list-group list-group-flush">
          @foreach ($dokumen3 as $jenis => $info)
            <div class="list-group-item d-flex align-items-center gap-3 py-3">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-success text-success"><i class="icon-base ri {{ $info[2] }}"></i></span></span>
              <div class="flex-grow-1">
                <div class="fw-semibold">{{ $info[0] }}</div>
                <div class="text-muted small">{{ $info[1] }}</div>
              </div>
              @if ($jenis === 'k7b')
                <a href="{{ $urlCetak($jenis) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                  <i class="icon-base ri ri-printer-line me-1"></i>Cetak (Pecahan Manual)</a>
                <a href="{{ $urlCetak($jenis) }}&pecahan=otomatis" target="_blank" class="btn btn-outline-primary btn-sm">
                  <i class="icon-base ri ri-printer-line me-1"></i>Cetak (Pecahan Otomatis)</a>
              @else
                <a href="{{ $urlCetak($jenis) }}" target="_blank" class="btn btn-outline-primary btn-sm">
                  <i class="icon-base ri ri-printer-line me-1"></i>Cetak PDF</a>
              @endif
            </div>
          @endforeach
        </div>
      </div>

      {{-- Rincian belanja tahap terpilih per rekening --}}
      <div class="card">
        <div class="card-header py-3">
          <h6 class="mb-0">Rincian Belanja Tahap {{ $dataSpj['tahap_romawi'] }} per Rekening</h6>
        </div>
        <div class="table-responsive">
          <table class="table table-hover mb-0">
            <thead>
              <tr>
                <th>Rekening</th>
                <th class="text-end">Jumlah</th>
              </tr>
            </thead>
            <tbody>
              @foreach (['pegawai' => 'Belanja Pegawai', 'barang_jasa' => 'Belanja Barang dan Jasa', 'modal' => 'Belanja Modal'] as $kel => $labelKel)
                <tr class="table-light">
                  <td class="fw-semibold">{{ $labelKel }}</td>
                  <td class="text-end fw-semibold">{{ $rp($dataSpj['agregat']['belanja'][$kel]) }}</td>
                </tr>
                @forelse ($dataSpj['agregat']['rincian'][$kel] as $r)
                  <tr>
                    <td><span class="text-muted small">{{ $r['kode'] }}</span> {{ $r['nama'] }}</td>
                    <td class="text-end">{{ number_format($r['jumlah'], 0, ',', '.') }}</td>
                  </tr>
                @empty
                  <tr>
                    <td class="text-muted small ps-4">Tidak ada belanja pada kelompok ini.</td>
                    <td class="text-end text-muted">-</td>
                  </tr>
                @endforelse
              @endforeach
            </tbody>
            <tfoot>
              <tr>
                <td class="text-end fw-semibold">Total Belanja</td>
                <td class="text-end fw-bold">{{ $rp($dataSpj['agregat']['belanja_total']) }}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    @endif
  @endif

  <script>
    (function () {
      var JENIS_NOMOR = ['pengantar', 'pernyataan', 'sp3b'];
      function nilaiNomor(jenis) {
        var inp = document.querySelector('[data-nomor-untuk="' + jenis + '"]');
        return inp ? inp.value.trim() : '';
      }
      // Sisipkan nomor surat dari isian ke URL cetak saat
      // tombol cetak dokumen bernomor / paket diklik.
      document.querySelectorAll('[data-cetak-spj]').forEach(function (tautan) {
        tautan.addEventListener('click', function (e) {
          var jenis = tautan.getAttribute('data-cetak-spj');
          if (JENIS_NOMOR.indexOf(jenis) === -1 && jenis !== 'paket') return;
          e.preventDefault();
          var url = tautan.getAttribute('href');
          if (jenis === 'paket') {
            JENIS_NOMOR.forEach(function (j) {
              var v = nilaiNomor(j);
              if (v) url += '&nomor_' + j + '=' + encodeURIComponent(v);
            });
          } else {
            var v2 = nilaiNomor(jenis);
            if (v2) url += '&nomor=' + encodeURIComponent(v2);
          }
          window.open(url, '_blank');
        });
      });
      // Tombol Generate: isi nomor berikutnya dari
      // penomoran surat sekolah (pratinjau, tidak terpakai)
      // dan aktifkan Terapkan untuk nomor hasil generate.
      function tombolTerapkan(jenis) {
        var wadah = document.querySelector('[data-wadah-nomor="' + jenis + '"]');
        return wadah ? wadah.querySelector('[data-terapkan-nomor]') : null;
      }
      var urlNomorBerikutnya = @json(url('/kelola-bos/spj-bos/nomor-berikutnya'))
        + '?tahun=' + @json($tahunTerpilih) + '&tahap=' + @json($tahapTerpilih)
        + '&sumber_dana=' + @json($sumberTerpilih);
      document.querySelectorAll('[data-generate-nomor]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
          var jenis = tombol.getAttribute('data-generate-nomor');
          var inp = document.querySelector('[data-nomor-untuk="' + jenis + '"]');
          if (!inp) return;
          tombol.disabled = true;
          fetch(urlNomorBerikutnya, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
              if (d && d.nomor) {
                inp.value = d.nomor;
                inp.setAttribute('data-digenerate', d.nomor);
                var tb = tombolTerapkan(jenis);
                if (tb) tb.disabled = false;
              }
            })
            .catch(function () {})
            .finally(function () { tombol.disabled = false; });
        });
      });
      // Isian yang diubah tangan sesudah Generate menonaktifkan
      // Terapkan lagi — terapkan hanya untuk nomor hasil Generate.
      document.querySelectorAll('[data-nomor-untuk]').forEach(function (inp) {
        inp.addEventListener('input', function () {
          var wadah = inp.closest('[data-wadah-nomor]');
          var tb = wadah ? wadah.querySelector('[data-terapkan-nomor]') : null;
          if (tb) tb.disabled = inp.value !== inp.getAttribute('data-digenerate');
        });
      });
      // Tombol Terapkan: terbitkan nomor resmi ke daftar
      // Surat Keluar; sesudahnya isian terkunci.
      function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]').getAttribute('content');
      }
      document.querySelectorAll('[data-terapkan-nomor]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
          var jenis = tombol.getAttribute('data-terapkan-nomor');
          var inp = document.querySelector('[data-nomor-untuk="' + jenis + '"]');
          if (!inp || !inp.value) return;
          if (!window.confirm('Terbitkan nomor resmi untuk dokumen ini? Nomor tersimpan di daftar Surat Keluar dan tidak bisa diganti lagi.')) return;
          tombol.disabled = true;
          fetch(@json(url('/kelola-bos/spj-bos/nomor-terapkan')), {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': csrfToken()
            },
            body: JSON.stringify({
              jenis: jenis,
              nomor: inp.value,
              tahun: @json($tahunTerpilih),
              tahap: @json($tahapTerpilih),
              sumber_dana: @json($sumberTerpilih)
            })
          })
            .then(function (r) {
              return r.json().then(function (d) { return { ok: r.ok, d: d }; });
            })
            .then(function (h) {
              var d = h.d;
              if (!h.ok) {
                // Nomor berubah sejak Generate (ada surat lain
                // terbit lebih dulu): segarkan isian ke nomor
                // terbaru dan minta periksa sebelum terapkan lagi.
                if (d && d.nomor_baru) {
                  inp.value = d.nomor_baru;
                  inp.setAttribute('data-digenerate', d.nomor_baru);
                  tombol.disabled = false;
                  window.alert('Nomor berubah karena ada surat lain yang terbit lebih dulu. Nomor terbaru: '
                    + d.nomor_baru + ' — silakan periksa, lalu tekan Terapkan lagi.');
                } else {
                  window.alert('Nomor belum bisa diterapkan. Coba Generate lagi.');
                }
                return;
              }
              if (!d || !d.nomor) return;
              var wadah = document.querySelector('[data-wadah-nomor="' + jenis + '"]');
              if (!wadah) return;
              wadah.innerHTML = '<div class="input-group input-group-sm mt-2" style="max-width: 360px;">'
                + '<input type="text" class="form-control" readonly value="">'
                + '<span class="input-group-text bg-label-success text-success">'
                + '<i class="icon-base ri ri-lock-line me-1"></i>Terbit</span></div>';
              wadah.querySelector('input').value = d.nomor;
            })
            .catch(function () {})
            .finally(function () { tombol.disabled = false; });
        });
      });
    })();
  </script>

@endsection
