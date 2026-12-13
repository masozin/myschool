@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Ekskul')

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

  <div class="mb-3 d-flex flex-wrap gap-2">
    <a href="{{ route('rapor.ekskul.nilai') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Daftar Kelas Binaan</a>
    <a href="{{ route('rapor.ekskul.nilai.impor', $kelas->id) }}" class="btn btn-outline-primary btn-sm"><i class="ri ri-upload-2-line me-1"></i>Impor Nilai</a>
  </div>

  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Ekskul</strong> untuk kelas
    <strong>{{ $kelas->nama }}</strong>.
    Pilih predikat dan tulis keterangan tiap peserta; keterangan inilah yang tercetak di rapor.
    Kosongkan keduanya untuk menghapus nilai siswa. Dropdown <strong>Terapkan</strong> di kepala
    kolom Predikat mengisi predikat semua baris sekaligus.
    @if (($peran ?? 'pembina') === 'wali')
      <br>Anda masuk sebagai <strong>wali kelas</strong>: yang tampil hanya siswa rombel Anda yang mengikuti ekskul ini, dan hanya mereka yang Anda nilai di sini.
    @endif
  </div>

  <div class="card">
    <div class="card-header"><h5 class="card-title mb-0">Input Nilai Ekskul</h5></div>
    <div class="card-body">
      @if ($peserta->isEmpty())
        <p class="text-muted mb-0">Kelas ini belum punya peserta. Peserta diatur operator lewat menu Kelas Ekskul.</p>
      @endif
      @if ($peserta->isNotEmpty())
        @php($semuaTerkunciEkskul = $peserta->isNotEmpty() && count($terkunci ?? []) >= $peserta->count())
      @if (!empty($terkunci))
        @if ($semuaTerkunciEkskul)
          <div class="alert alert-danger">Semua siswa di halaman ini berasal dari rombel yang sudah difinalisasi — isiannya terkunci dan tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi rombel terkait bila memang perlu mengubahnya.</div>
        @else
          <div class="alert alert-warning">Sebagian siswa berasal dari rombel yang sudah difinalisasi — isian mereka terkunci (bertanda &quot;Terkunci&quot;) dan akan dilewati saat menyimpan.</div>
        @endif
      @endif
      <form method="POST" action="{{ route('rapor.ekskul.nilai.simpan', $kelas->id) }}" class="form-simpan-ajax">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th style="width:3rem">No</th>
                  <th style="min-width:12rem">Siswa</th>
                  <th style="min-width:11rem">
                    <div>Predikat</div>
                    <select class="form-select form-select-sm mt-1" id="terapkan-predikat" title="Terapkan predikat ke semua baris" @if ($semuaTerkunciEkskul ?? false) disabled @endif>
                      <option value="">Terapkan ▾</option>
                      @foreach ($predikatList as $kode => $label)
                        <option value="{{ $kode }}">{{ $label }} semua</option>
                      @endforeach
                      <option value="__kosong">Kosongkan semua</option>
                    </select>
                  </th>
                  <th style="min-width:22rem">Keterangan (tampil di rapor, terisi otomatis dari predikat)</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($peserta as $a)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $a->siswa?->nama_siswa ?? '-' }}@if (isset($terkunci[$a->id]))<span class="badge bg-label-danger d-block mt-1">Terkunci — rombel terfinalisasi</span>@endif</td>
                    <td>
                      <select class="form-select form-select-sm predikat-baris" name="predikat[{{ $a->id }}]" @if (isset($terkunci[$a->id])) disabled @endif>
                        <option value="">—</option>
                        @foreach ($predikatList as $kode => $label)
                          <option value="{{ $kode }}" @if (($nilai[$a->id]->predikat ?? '') === $kode) selected @endif>{{ $label }}</option>
                        @endforeach
                      </select>
                    </td>
                    <td><textarea class="form-control form-control-sm" rows="2" maxlength="500" name="keterangan[{{ $a->id }}]" @if (isset($terkunci[$a->id])) disabled @endif placeholder="Terisi otomatis saat predikat dipilih — boleh diedit bebas.">{{ $nilai[$a->id]->keterangan ?? '' }}</textarea></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary mt-3" @if ($semuaTerkunciEkskul ?? false) disabled @endif>Simpan Nilai</button>
        </form>
      @endif
    </div>
  </div>

  <script>
    (function () {
      var pemilih = document.getElementById('terapkan-predikat');
      if (!pemilih) return;
      pemilih.addEventListener('change', function () {
        if (pemilih.value === '') return;
        var isi = pemilih.value === '__kosong' ? '' : pemilih.value;
        document.querySelectorAll('.predikat-baris').forEach(function (sel) {
          sel.value = isi;
          if (window.sinkronKeteranganEkskul) window.sinkronKeteranganEkskul(sel);
        });
        pemilih.value = '';
      });
    })();
  </script>

  <script>
    (function () {
      // Keterangan ekskul tersusun OTOMATIS dari predikat: saat
      // dropdown terisi (termasuk dari data tersimpan) atau berubah,
      // keterangan mengikuti templat predikatnya — KECUALI bila
      // pembina sudah mengetik keterangan sendiri (tidak ditimpa).
      var namaEkskul = @json($kelas->nama);
      var templateKeterangan = {
        'SB': 'Sangat aktif mengikuti kegiatan ' + namaEkskul + ' dan menunjukkan keterampilan yang sangat baik pada semester ini.',
        'B': 'Aktif mengikuti kegiatan ' + namaEkskul + ' dengan keterampilan yang baik pada semester ini.',
        'C': 'Cukup aktif mengikuti kegiatan ' + namaEkskul + ' pada semester ini dan keterampilannya masih perlu ditingkatkan.',
        'K': 'Kurang aktif mengikuti kegiatan ' + namaEkskul + ' pada semester ini dan perlu bimbingan lebih lanjut agar keterampilannya meningkat.'
      };
      var semuaTemplate = Object.values(templateKeterangan);

      function sinkron(sel) {
        var baris = sel.closest('tr');
        var teks = baris ? baris.querySelector('textarea') : null;
        if (!teks) return;
        var isi = teks.value.trim();
        var tpl = templateKeterangan[sel.value];
        if (!tpl) {
          // Predikat dikosongkan: bersihkan hanya bila isinya templat.
          if (semuaTemplate.indexOf(isi) >= 0) teks.value = '';
          return;
        }
        if (isi === '' || semuaTemplate.indexOf(isi) >= 0) teks.value = tpl;
      }

      window.sinkronKeteranganEkskul = sinkron;
      document.querySelectorAll('.predikat-baris').forEach(function (sel) {
        sel.addEventListener('change', function () { sinkron(sel); });
        sinkron(sel);
      });
    })();
  </script>

@endsection
