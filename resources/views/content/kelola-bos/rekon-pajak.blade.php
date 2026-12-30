@extends('layouts/layoutMaster')

@section('title', 'Rekon Pajak')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/flatpickr/flatpickr.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/flatpickr/flatpickr.js'])
@endsection

@section('content')

  @if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">{{ session('success') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">{{ session('error') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      Isian belum tersimpan: {{ $errors->first() }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
  @endif

  <div class="card mb-4">
    <div class="card-body py-4 d-flex align-items-center gap-4 flex-wrap">
      <div class="avatar avatar-xl flex-shrink-0">
        <span class="avatar-initial rounded-circle bg-label-primary">
          <i class="icon-base ri ri-scales-3-line ri-28px"></i>
        </span>
      </div>
      <div class="flex-grow-1">
        <h5 class="mb-1">Rekon Pajak — Isi Data Penyetoran</h5>
        <p class="mb-0 text-muted">
          @if ($dataSpj)
            {{ $sekolah->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $sekolah->id }}
            &middot; Tahap {{ $dataSpj['tahap_romawi'] }} {{ $tahunTerpilih }}
            ({{ $dataSpj['label_periode'] }})
          @endif
          &middot; isi tanggal bayar, nomor NTPN, ID billing, dan kode e-Bupot
          sesudah pajak disetor. Nomor NTPN dan ID billing hanya untuk PPh dan PPN,
          kode e-Bupot hanya untuk PPh. Isian tersimpan dan ikut tampil
          di unduhan Excel Rekon Pajak.
        </p>
      </div>
      <a href="{{ url('/kelola-bos/spj-bos') . '?' . http_build_query($paramKonteks) }}"
        class="btn btn-outline-secondary btn-sm">
        <i class="icon-base ri ri-arrow-left-line me-1"></i>Kembali ke SPJ BOS</a>
      @if ($dataSpj)
        <a href="{{ url('/kelola-bos/spj-bos/excel/rekon-pajak') . '?' . http_build_query($paramKonteks) }}"
          class="btn btn-outline-success btn-sm">
          <i class="icon-base ri ri-file-excel-2-line me-1"></i>Unduh Excel</a>
      @endif
    </div>
  </div>

  @if (!$sekolahId)
    <div class="alert alert-warning">Pilih sekolah dulu di halaman SPJ BOS — data BOS mengikuti sekolah yang
      dipilih.</div>
  @endif
  @if ($sekolahId && !$dataSpj)
    <div class="alert alert-info">Belum ada data anggaran BOS untuk sekolah ini. Sinkronkan dulu dari ARKAS
      lewat agen sinkron.</div>
  @endif

  @if ($dataSpj)
    {{-- Pilihan tahun, tahap & sumber dana, sama SPJ BOS --}}
    <div class="card mb-4">
      <div class="card-body py-3">
        <form method="GET" action="{{ url('/kelola-bos/spj-bos/rekon-pajak') }}"
          class="row g-3 align-items-end">
          @if (request('sekolah_id'))
            <input type="hidden" name="sekolah_id" value="{{ request('sekolah_id') }}">
          @endif
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahun" id="rekon-tahun" class="form-select" onchange="this.form.submit()">
                @foreach ($daftarTahun as $th)
                  <option value="{{ $th }}" {{ $tahunTerpilih === $th ? 'selected' : '' }}>{{ $th }}</option>
                @endforeach
              </select>
              <label for="rekon-tahun">Tahun Anggaran</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahap" id="rekon-tahap" class="form-select" onchange="this.form.submit()">
                <option value="1" {{ $tahapTerpilih === 1 ? 'selected' : '' }}>Tahap I (Jan–Jun)</option>
                <option value="2" {{ $tahapTerpilih === 2 ? 'selected' : '' }}>Tahap II (Jul–Des)</option>
              </select>
              <label for="rekon-tahap">Tahap</label>
            </div>
          </div>
          <div class="col-12 col-md-3">
            <div class="form-floating form-floating-outline">
              <select name="sumber_dana" id="rekon-sumber" class="form-select" onchange="this.form.submit()">
                @foreach ($daftarSumber as $sd)
                  <option value="{{ $sd->id_ref_sumber_dana }}"
                    {{ $sumberTerpilih === (int) $sd->id_ref_sumber_dana ? 'selected' : '' }}>
                    {{ $sd->nama_sumber_dana }}</option>
                @endforeach
              </select>
              <label for="rekon-sumber">Sumber Dana</label>
            </div>
          </div>
        </form>
      </div>
    </div>

    @if (!$bisaUbah)
      <div class="alert alert-info">Anda hanya bisa melihat isian ini. Yang mengubah Admin, Operator Sekolah,
        dan Bendahara.</div>
    @endif

    <form method="POST" action="{{ url('/kelola-bos/spj-bos/rekon-pajak') }}">
      @csrf
      @if (request('sekolah_id'))
        <input type="hidden" name="sekolah_id" value="{{ request('sekolah_id') }}">
      @endif
      <input type="hidden" name="tahun" value="{{ $tahunTerpilih }}">
      <input type="hidden" name="tahap" value="{{ $tahapTerpilih }}">
      <input type="hidden" name="sumber_dana" value="{{ $sumberTerpilih }}">

      <div class="card">
        <div class="card-header py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
          <h6 class="mb-0">Baris Pajak Tahap {{ $dataSpj['tahap_romawi'] }} {{ $tahunTerpilih }}</h6>
          @if ($bisaUbah && $barisRekon)
            <button type="submit" class="btn btn-primary btn-sm">
              <i class="icon-base ri ri-save-line me-1"></i>Simpan Isian</button>
          @endif
        </div>
        <div class="table-responsive">
          <table class="table table-hover mb-0 align-middle">
            <thead>
              <tr>
                <th class="text-center">No</th>
                <th>No Bukti</th>
                <th>Keterangan Belanja</th>
                <th class="text-center">Kode Akun</th>
                <th class="text-center">Jenis Pajak</th>
                <th class="text-end">Jumlah Pajak</th>
                <th style="min-width: 150px;">Tanggal Bayar</th>
                <th style="min-width: 180px;">Nomor NTPN</th>
                <th style="min-width: 180px;">ID Billing</th>
                <th style="min-width: 160px;">Kode E-Bupot</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($barisRekon as $i => $r)
                <tr>
                  <td class="text-center">{{ $i + 1 }}</td>
                  <td class="text-nowrap">{{ $r['no_bukti'] }}</td>
                  <td>
                    {{ $r['uraian'] }}
                    <div class="text-muted small">Nilai belanja
                      Rp {{ number_format($r['pengeluaran'], 0, ',', '.') }}</div>
                  </td>
                  <td class="text-center">{{ $r['kode_akun'] !== '' ? $r['kode_akun'] : '-' }}</td>
                  <td class="text-center text-nowrap">{{ $r['label'] }}</td>
                  <td class="text-end text-nowrap">{{ number_format($r['jumlah'], 0, ',', '.') }}</td>
                  <td>
                    <input type="hidden" name="baris[{{ $i }}][grup_kunci]" value="{{ $r['grup_kunci'] }}">
                    <input type="hidden" name="baris[{{ $i }}][jenis_pajak]" value="{{ $r['jenis_pajak'] }}">
                    @if ($bisaUbah)
                      <input type="text" name="baris[{{ $i }}][tanggal_bayar]"
                        class="form-control form-control-sm flatpickr-date"
                        value="{{ old('baris.' . $i . '.tanggal_bayar', $r['tanggal_bayar']) }}"
                        placeholder="DD/MM/YYYY" autocomplete="off">
                    @endif
                    @if (!$bisaUbah)
                      <input type="text" class="form-control form-control-sm"
                        value="{{ $r['tanggal_bayar_tampil'] }}" placeholder="-" readonly>
                    @endif
                  </td>
                  <td>
                    @if ($r['bisa_ntpn_billing'])
                      <input type="text" name="baris[{{ $i }}][nomor_ntpn]"
                        class="form-control form-control-sm" maxlength="100"
                        value="{{ old('baris.' . $i . '.nomor_ntpn', $r['nomor_ntpn']) }}"
                        placeholder="Nomor NTPN" {{ $bisaUbah ? '' : 'readonly' }}>
                    @endif
                    @if (!$r['bisa_ntpn_billing'])
                      <input type="text" class="form-control form-control-sm"
                        value="" placeholder="Hanya PPh dan PPN"
                        title="Nomor NTPN hanya untuk PPh dan PPN" disabled>
                    @endif
                  </td>
                  <td>
                    @if ($r['bisa_ntpn_billing'])
                      <input type="text" name="baris[{{ $i }}][id_billing]"
                        class="form-control form-control-sm" maxlength="100"
                        value="{{ old('baris.' . $i . '.id_billing', $r['id_billing']) }}"
                        placeholder="ID Billing" {{ $bisaUbah ? '' : 'readonly' }}>
                    @endif
                    @if (!$r['bisa_ntpn_billing'])
                      <input type="text" class="form-control form-control-sm"
                        value="" placeholder="Hanya PPh dan PPN"
                        title="ID Billing hanya untuk PPh dan PPN" disabled>
                    @endif
                  </td>
                  <td>
                    @if ($r['bisa_ebupot'])
                      <input type="text" name="baris[{{ $i }}][kode_ebupot]"
                        class="form-control form-control-sm" maxlength="100"
                        value="{{ old('baris.' . $i . '.kode_ebupot', $r['kode_ebupot']) }}"
                        placeholder="Kode E-Bupot" {{ $bisaUbah ? '' : 'readonly' }}>
                    @endif
                    @if (!$r['bisa_ebupot'])
                      <input type="text" class="form-control form-control-sm"
                        value="" placeholder="Hanya PPh"
                        title="Kode e-Bupot hanya untuk PPh" disabled>
                    @endif
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="10" class="text-center text-muted py-4">
                    Tidak ada belanja kena pajak pada tahap ini.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
        @if ($bisaUbah && $barisRekon)
          <div class="card-footer py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <span class="text-muted small">Mengosongkan keempat isian satu baris menghapus isian baris itu.</span>
            <button type="submit" class="btn btn-primary btn-sm">
              <i class="icon-base ri ri-save-line me-1"></i>Simpan Isian</button>
          </div>
        @endif
      </div>
    </form>
  @endif

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      if (!window.flatpickr) return;
      document.querySelectorAll('.flatpickr-date').forEach(function (el) {
        flatpickr(el, {
          dateFormat: 'Y-m-d',
          altInput: true,
          altFormat: 'd/m/Y',
          allowInput: true
        });
      });
    });
  </script>
@endsection
