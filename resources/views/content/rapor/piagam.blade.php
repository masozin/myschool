@extends('layouts/layoutMaster')

@section('title', 'Piagam Penghargaan')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/flatpickr/flatpickr.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/flatpickr/flatpickr.js'])
@endsection

@section('content')

  <div class="mb-3">
    <a href="{{ route('rapor.kelas.cetak.halaman', $rombel->id) }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Cetak Rapor</a>
  </div>

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Piagam Penghargaan — {{ $rombel->nama_rombel }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">Penerima dihitung dari <strong>jumlah Nilai Akhir final</strong> mata pelajaran yang layak bagi tiap siswa aktif. Penerima piagam adalah tiga capaian teratas ini, sama dengan daftar siswa berprestasi di halaman publik. Pilihan cetak dan tanggal piagam dapat diubah dan langsung berlaku pada tombol cetak tanpa memuat ulang halaman. Kode QR pada piagam membuka <a href="{{ $urlPublik }}" target="_blank" rel="noopener">halaman publik daftar siswa berprestasi</a> semester ini.</p>

      @if (!$sudahFinalisasi)
        <div class="alert alert-warning">Rombel ini <strong>belum difinalisasi</strong> wali kelas, jadi piagam <strong>belum dapat dicetak</strong>. Daftar di bawah perkiraan sementara dari nilai yang sudah terkirim guru dan peringkatnya masih dapat berubah. Finalisasi dulu di Rapor Kelas; sesudah itu penerima piagam sama dengan daftar siswa berprestasi di halaman publik dan tombol cetak aktif.</div>
      @endif

      @if (!$adaBingkaiBawaan)
        <div class="alert alert-danger">Berkas bingkai bawaan piagam hilang (<code>public/assets/img/piagam-bingkai-merah.png</code> / <code>piagam-pembatas.png</code>). Cetak dengan Bingkai bawaan akan ditolak supaya piagam tidak polos; pasang paket pembaruan terbaru atau salin berkas itu ke folder tersebut.</div>
      @endif

      @if ($teratas === [])
        <div class="alert alert-warning mb-0">Belum ada Nilai Akhir final pada rombel ini, jadi penerima piagam belum dapat ditentukan. Piagam tersedia sesudah semua guru mengirim nilai dan wali kelas memfinalisasi rombel ini.</div>
      @endif

      @if ($teratas !== [])
        {{-- Formulir ini langsung menuju cetak: mengubah
             saklar/background/tanggal tidak memuat ulang
             halaman, parameter cetak mengikuti pilihan
             saat tombol cetak ditekan. Penerima selalu
             tiga teratas, tidak dapat diganti manual. --}}
        <form method="GET" action="{{ route('rapor.kelas.piagam.cetak', $rombel->id) }}" target="_blank">
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th style="width:8rem">Peringkat</th>
                  <th>Penerima Piagam</th>
                  <th style="width:10rem">Jumlah Nilai</th>
                  <th style="width:10rem">Mapel Terhitung</th>
                  <th style="width:11rem">Cetak Satuan</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($teratas as $r)
                  <tr>
                    <td><span class="badge bg-label-primary">Peringkat ke-{{ $r['peringkat'] }}</span></td>
                    <td>{{ $r['nama'] }}</td>
                    <td><strong>{{ $formatJumlah($r['jumlah']) }}</strong></td>
                    <td>{{ $r['mapel'] }} mapel</td>
                    <td>
                      <button type="submit" name="satuan" value="{{ $r['peringkat'] }}" class="btn btn-outline-primary btn-sm" @disabled(!$sudahFinalisasi) title="{{ $sudahFinalisasi ? 'Cetak piagam peringkat ini' : 'Finalisasi dulu di Rapor Kelas' }}"><i class="ri ri-award-line me-1"></i>Cetak Piagam</button>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="row g-3 mt-1">
            <div class="col-lg-8">
              <div class="border rounded p-3 h-100">
                <div class="fw-medium mb-3"><i class="ri ri-settings-3-line me-1"></i>Pilihan Cetak</div>
                <div class="row g-3">
                  <div class="col-md-6">
                    <div class="form-check form-switch mb-2">
                      <input type="checkbox" class="form-check-input" id="pakai-ttd-ks" name="pakai_ttd_ks" value="1" @checked($pakaiTtdKs) @disabled(!$adaTtdKs)>
                      <label class="form-check-label" for="pakai-ttd-ks">Tanda tangan Kepala Sekolah</label>
                    </div>
                    <div class="form-check form-switch">
                      <input type="checkbox" class="form-check-input" id="pakai-cap" name="pakai_cap" value="1" @checked($pakaiCap) @disabled(!$adaCap)>
                      <label class="form-check-label" for="pakai-cap">Cap sekolah</label>
                    </div>
                    @if (!$adaTtdKs || !$adaCap)
                      <div class="form-text mt-2">Gambar yang belum ada diunggah dulu di menu Logo (Tanda Tangan Kepala Sekolah / Stempel Sekolah).</div>
                    @endif
                  </div>
                  <div class="col-md-6">
                    <div class="form-label mb-2"><i class="ri ri-image-line me-1"></i>Background Piagam</div>
                    <div class="form-check">
                      <input type="radio" class="form-check-input" id="background-bawaan" name="background" value="bawaan" @checked(!$backgroundSekolah)>
                      <label class="form-check-label" for="background-bawaan">Bingkai bawaan</label>
                    </div>
                    <div class="form-check">
                      <input type="radio" class="form-check-input" id="background-sekolah" name="background" value="sekolah" @checked($backgroundSekolah) @disabled(!$adaBackground)>
                      <label class="form-check-label" for="background-sekolah">Background sekolah</label>
                    </div>
                    @if (!$adaBackground)
                      <div class="form-text mt-2">Background sendiri belum diunggah. Operator mengunggahnya di menu Logo (Background Piagam Penghargaan): bingkai kosong mendatar A4, tengah kosong, tanpa tulisan/logo.</div>
                    @endif
                  </div>
                </div>
              </div>
            </div>
            <div class="col-lg-4">
              <div class="border rounded p-3 h-100 d-flex flex-column">
                <label class="form-label"><i class="ri ri-calendar-line me-1"></i>Tanggal Piagam</label>
                <input type="text" id="tanggal-piagam" name="tanggal" value="{{ $tanggal }}" class="form-control flatpickr-date" autocomplete="off">
                <div class="form-text mb-3" id="tanggal-tertulis">Tertulis: {{ $tanggalTeks }}</div>
                <button type="submit" class="btn btn-primary w-100 mt-auto pt-2" @disabled(!$sudahFinalisasi) title="{{ $sudahFinalisasi ? 'Cetak tiga piagam dalam satu PDF' : 'Finalisasi dulu di Rapor Kelas' }}"><i class="ri ri-printer-line me-1"></i>Cetak Semua Piagam (1 PDF)</button>
              </div>
            </div>
          </div>
        </form>

        <hr>
        <h6>Urutan Capaian Seluruh Siswa Aktif</h6>
        <p class="text-muted small">Jumlah yang sama (seri) diurutkan nama. Siswa tanpa Nilai Akhir final berada di bawah dengan jumlah kosong.</p>
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:4rem">No</th>
                <th>Siswa</th>
                <th style="width:10rem">Jumlah Nilai</th>
                <th style="width:10rem">Mapel Terhitung</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($peringkatSemua as $r)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $r['anggota']->siswa?->nama_siswa ?? '-' }}</td>
                  <td>{{ $formatJumlah($r['jumlah']) }}</td>
                  <td>{{ $r['mapel'] }} mapel</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      // Tanggal piagam dd/mm/yyyy (flatpickr altInput,
      // standar tanggal aplikasi): nilai kirim tetap
      // Y-m-d, keterangan "Tertulis" berubah tanpa reload.
      var namaBulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      var tertulis = document.getElementById('tanggal-tertulis');
      function perbaruiTertulis(tanggal) {
        if (!tertulis || !tanggal) return;
        tertulis.textContent = 'Tertulis: ' + tanggal.getDate() + ' ' + namaBulan[tanggal.getMonth()] + ' ' + tanggal.getFullYear();
      }
      if (window.flatpickr) {
        document.querySelectorAll('.flatpickr-date').forEach(function (el) {
          flatpickr(el, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true,
            onChange: function (terpilih) {
              perbaruiTertulis(terpilih[0]);
            }
          });
        });
      }
    });
  </script>
@endsection
