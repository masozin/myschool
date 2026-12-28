@extends('layouts/layoutMaster')

@section('title', 'BKU BOS')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/animate-css/animate.scss', 'resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('page-style')
  <style>
    /* Penanda proses AJAX BKU: bilah progres tipis di
       atas halaman (semua pemuatan AJAX) + lapisan
       spinner halus di atas tabel (pemuatan daftar). */
    #bku-progres {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 3px;
      z-index: 2000;
      overflow: hidden;
      opacity: 0;
      pointer-events: none;
      transition: opacity .2s ease;
    }

    #bku-progres::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 40%;
      height: 100%;
      border-radius: 0 3px 3px 0;
      background: var(--bs-primary);
      transform: translateX(-100%);
    }

    #bku-progres.aktif {
      opacity: 1;
    }

    #bku-progres.aktif::before {
      animation: bku-progres-jalan 1.1s ease-in-out infinite;
    }

    @keyframes bku-progres-jalan {
      0% {
        transform: translateX(-100%);
      }

      55% {
        transform: translateX(160%);
      }

      100% {
        transform: translateX(260%);
      }
    }

    #bku-ringkasan {
      transition: opacity .2s ease;
    }

    #bku-overlay {
      position: absolute;
      inset: 0;
      z-index: 5;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: var(--bs-border-radius);
      background: rgba(var(--bs-body-bg-rgb), .55);
      -webkit-backdrop-filter: blur(2px);
      backdrop-filter: blur(2px);
      opacity: 0;
      visibility: hidden;
      transition: opacity .2s ease, visibility .2s ease;
    }

    #bku-overlay.aktif {
      opacity: 1;
      visibility: visible;
    }

    #bku-overlay .bku-overlay-kotak {
      display: flex;
      align-items: center;
      gap: .75rem;
      padding: .75rem 1.25rem;
      border-radius: var(--bs-border-radius);
      background: var(--bs-body-bg);
      box-shadow: var(--bs-box-shadow);
      font-weight: 500;
    }

    @media (prefers-reduced-motion: reduce) {
      #bku-progres,
      #bku-ringkasan,
      #bku-overlay {
        transition: none;
      }

      #bku-progres.aktif::before {
        animation: none;
        width: 100%;
        transform: none;
      }
    }
  </style>
@endsection

@section('content')

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/kelola-bos/bku') }}">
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

  @if (!$sekolahId)
    <div class="alert alert-warning">Pilih sekolah dulu lewat pemilih di atas — data BOS mengikuti sekolah yang
      dipilih.</div>
  @else
    <div id="bku-progres" aria-hidden="true"></div>
    <div id="bku-ringkasan">
    {{-- Kepala halaman --}}
    <div class="card mb-4">
      <div class="card-body py-4 d-flex align-items-center gap-4 flex-wrap">
        <div class="avatar avatar-xl flex-shrink-0">
          <span class="avatar-initial rounded-circle bg-label-primary">
            <i class="icon-base ri ri-book-2-line ri-28px"></i>
          </span>
        </div>
        <div class="flex-grow-1">
          <h5 class="mb-1">Buku Kas Umum (BKU) BOS</h5>
          <p class="mb-0 text-muted">{{ $sekolah->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $sekolah->id }}
            &middot; cermin data ARKAS (hanya baca)
            @if ($sinkronTerakhir)
              &middot; Data per sinkron terakhir: {{ $sinkronTerakhir->created_at->format('d-m-Y H:i') }}
            @else
              &middot; <span class="text-warning">Belum pernah disinkronkan dari ARKAS</span>
            @endif
          </p>
        </div>
        <div class="text-end">
          <div class="text-muted small">Anggaran {{ $tahunAnggaran ?? now()->format('Y') }} &middot;
            {{ $namaSumberTerpilih ?? 'Semua Sumber Dana' }}</div>
          <h5 class="mb-0">Rp {{ number_format($totalAnggaran ?? 0, 0, ',', '.') }}</h5>
        </div>
      </div>
    </div>

    {{-- Kartu dana & anggaran --}}
    @php
      $namaBulanKartu = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
      $rp = fn($v) => 'Rp ' . number_format($v, 0, ',', '.');
      $merah = fn($v) => $v < 0 ? 'text-danger' : '';
      $bulanDana = $kartuDana['bulan'] ?? null;
      $labelDana = $kartuDana['tahun'] === null
          ? 'belum ada transaksi'
          : ($bulanDana
              ? 's.d. akhir ' . $namaBulanKartu[$bulanDana] . ' ' . $kartuDana['tahun']
              : ($kartuDana['tahun'] < (int) now()->format('Y') ? 'akhir tahun ' : 'posisi terakhir tahun ') . $kartuDana['tahun']);
      $bulanAng = $kartuAnggaran['bulan'];
      $labelAng = $bulanAng >= 1 ? 's.d. ' . $namaBulanKartu[$bulanAng] . ' ' . $kartuAnggaran['tahun'] : $kartuAnggaran['tahun'];
      $ketBulanIni = $bulanAng >= 1 && $kartuAnggaran['ada']
          ? 'Anggaran terjadwal s.d. ' . $namaBulanKartu[$bulanAng] . ' ' . $kartuAnggaran['tahun'] . ': ' . $rp($kartuAnggaran['terjadwal']) . ' (versi RKAS disetujui terakhir, semua sumber dana).'
          : ($bulanAng < 1
              ? 'Belum ada bulan berjalan pada tahun ' . $kartuAnggaran['tahun'] . '.'
              : 'Belum ada RKAS untuk tahun ' . $kartuAnggaran['tahun'] . '.');
    @endphp

    <h6 class="mb-2">Posisi Dana <span class="text-muted fw-normal">&middot; {{ $labelDana }}</span></h6>
    <div class="row g-3 mb-2">
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-primary">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-primary position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Total Dana Tersedia" data-bs-content="Dana tersedia = tunai + non tunai. Dihitung per anggaran dari saldo awal bulan terakhir (saldo penutup bulan sebelumnya) ditambah transaksi sesudahnya. Tidak ikut saringan pencarian.">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-primary text-white"><i class="icon-base ri ri-wallet-3-line"></i></span></span>
              <div>
                <div class="small">Total Dana Tersedia</div>
                <div class="fw-bold {{ $merah($kartuDana['tersedia']) }}">{{ $rp($kartuDana['tersedia']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-success">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-success position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Dana Tunai" data-bs-content="Tunai dihitung dari saldo awal tunai + pergeseran tunai − kas keluar tunai, sampai posisi ini.">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-success text-white"><i class="icon-base ri ri-cash-line"></i></span></span>
              <div>
                <div class="small">Dana Tunai</div>
                <div class="fw-semibold {{ $merah($kartuDana['tunai']) }}">{{ $rp($kartuDana['tunai']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-info">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-info position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Dana Non Tunai (Bank)" data-bs-content="Non tunai dihitung dari saldo awal bank + terima dana + bunga bank − pajak bunga − tarik tunai − kas keluar non tunai, sampai posisi ini.">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-info text-white"><i class="icon-base ri ri-bank-line"></i></span></span>
              <div>
                <div class="small">Dana Non Tunai (Bank)</div>
                <div class="fw-semibold {{ $merah($kartuDana['bank']) }}">{{ $rp($kartuDana['bank']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-warning">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-warning position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Jumlah Pajak Belanja" data-bs-content="Pajak belanja yang tercatat sejak Januari s.d. posisi ini, dikurangi pajak belanja SIPLah (diselesaikan marketplace), ditambah pajak isian penerima yang belum tercatat di BKU. Pajak tidak memengaruhi dana.">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-warning text-white"><i class="icon-base ri ri-percent-line"></i></span></span>
              <div>
                <div class="small">Jumlah Pajak Belanja</div>
                <div class="fw-semibold {{ $merah($kartuDana['pajak']) }}">{{ $rp($kartuDana['pajak']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      @if (!empty($kartuDana['takDikenal']['jml']))
        <div class="col-12">
          <div class="small text-warning"><i class="icon-base ri ri-error-warning-line me-1"></i>{{ $kartuDana['takDikenal']['jml'] }}
            transaksi dengan jenis BKU #{{ implode(', #', $kartuDana['takDikenal']['ids']) }} belum dipetakan dan tidak
            ikut dihitung pada kartu dana.</div>
        </div>
      @endif
    </div>

    <h6 class="mb-2 mt-4">Anggaran <span class="text-muted fw-normal">&middot; {{ $labelAng }}</span></h6>
    <div class="row g-3 mb-4">
      <div class="col-12 col-sm-4">
        <div class="card h-100 bg-label-dark">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-dark position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Bisa Dibelanjakan" data-bs-content="Bisa dibelanjakan = sisa jadwal baris RKAS yang belum terpenuhi realisasinya. Realisasi dijumlah lintas versi RKAS dalam tahun dan sumber dana yang sama, dipasangkan berkunci kegiatan, rekening, dan uraian. Memakai versi RKAS disetujui terakhir, semua sumber dana — sama dengan Kertas Kerja.{{ !empty($kartuAnggaran['tanpaPasangan']) ? ' Ada realisasi tanpa pasangan di versi terpilih sebesar ' . $rp($kartuAnggaran['tanpaPasangan']) . ' yang tetap ikut kartu Sudah Dibelanjakan.' : '' }}">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-dark text-white"><i class="icon-base ri ri-shopping-basket-line"></i></span></span>
              <div>
                <div class="small">Bisa Dibelanjakan</div>
                <div class="fw-semibold">{{ $rp($kartuAnggaran['bisa']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-sm-4">
        <div class="card h-100 bg-label-danger">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-danger position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="Sudah Dibelanjakan" data-bs-content="Sudah dibelanjakan = realisasi BKU belanja lintas versi RKAS dalam tahun dan sumber dana yang sama, termasuk yang barisnya tidak ada lagi di versi terpilih.">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-danger text-white"><i class="icon-base ri ri-shopping-cart-line"></i></span></span>
              <div>
                <div class="small">Sudah Dibelanjakan</div>
                <div class="fw-semibold">{{ $rp($kartuAnggaran['sudah']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-12 col-sm-4">
        <div class="card h-100 bg-label-secondary">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm text-secondary position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="left"
              title="{{ !empty($kartuAnggaran['bulanDipilih']) && $bulanAng >= 1 ? 'Anggaran Bulan ' . $namaBulanKartu[$bulanAng] : 'Anggaran Bulan Ini' }}" data-bs-content="{{ $ketBulanIni }}">
              <i class="icon-base ri ri-information-line"></i>
            </button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-secondary text-white"><i class="icon-base ri ri-calendar-line"></i></span></span>
              <div>
                <div class="small">{{ !empty($kartuAnggaran['bulanDipilih']) && $bulanAng >= 1 ? 'Anggaran Bulan ' . $namaBulanKartu[$bulanAng] : 'Anggaran Bulan Ini' . ($bulanAng >= 1 ? ' (' . $namaBulanKartu[$bulanAng] . ')' : '') }}</div>
                <div class="fw-semibold">{{ $rp($kartuAnggaran['bulanIni']) }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    </div>

    {{-- Saringan --}}
    <div class="card mb-4">
      <div class="card-body py-3">
        <form method="GET" action="{{ url('/kelola-bos/bku') }}" class="row g-3 align-items-end" id="form-saring-bku">
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahun" id="saring-tahun" class="form-select">
                <option value="">Semua tahun</option>
                @foreach ($daftarTahun as $th)
                  <option value="{{ $th }}" {{ ($tahunTerpilih ?? null) === $th ? 'selected' : '' }}>{{ $th }}</option>
                @endforeach
              </select>
              <label for="saring-tahun">Tahun</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahap" id="saring-tahap" class="form-select">
                <option value="">Semua tahap</option>
                <option value="1" {{ ($tahapTerpilih ?? null) === 1 ? 'selected' : '' }}>Tahap 1</option>
                <option value="2" {{ ($tahapTerpilih ?? null) === 2 ? 'selected' : '' }}>Tahap 2</option>
              </select>
              <label for="saring-tahap">Tahap</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="bulan" id="saring-bulan" class="form-select">
                <option value="">{{ ($tahapTerpilih ?? null) ? 'Semua bulan Tahap ' . $tahapTerpilih : 'Semua bulan' }}</option>
                @foreach (['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $i => $namaBulan)
                  @if (!($tahapTerpilih ?? null) || ($tahapTerpilih === 1 && $i < 6) || ($tahapTerpilih === 2 && $i >= 6))
                    <option value="{{ $i + 1 }}" {{ ($bulanTerpilih ?? null) === $i + 1 ? 'selected' : '' }}>{{ $namaBulan }}</option>
                  @endif
                @endforeach
              </select>
              <label for="saring-bulan">Bulan</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="sumber_dana" id="saring-sumber" class="form-select">
                <option value="0">Semua</option>
                @foreach ($daftarSumberDana ?? [] as $sd)
                  <option value="{{ $sd->id_ref_sumber_dana }}"
                    {{ ($sumberTerpilih ?? null) === (int) $sd->id_ref_sumber_dana ? 'selected' : '' }}>
                    {{ $sd->nama_sumber_dana }}</option>
                @endforeach
              </select>
              <label for="saring-sumber">Sumber Dana</label>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="form-floating form-floating-outline">
              <input type="text" name="cari" id="saring-cari" class="form-control" value="{{ request('cari') }}"
                placeholder="Uraian, no bukti, nama toko…">
              <label for="saring-cari">Pencarian</label>
            </div>
          </div>
          <div class="col-12 d-flex gap-2">
            <a href="{{ url('/kelola-bos/bku') }}" class="btn btn-outline-secondary" id="btn-atur-ulang">Atur Ulang</a>
            <button type="button" id="btn-kwitansi-massal"
              data-url-dasar="{{ route('kelola-bos.bku.kwitansi-massal') }}"
              data-url-docx="{{ route('kelola-bos.bku.kwitansi-docx') }}"
              data-judul="Cetak Kwitansi Semua" data-label="Cetak Kwitansi" data-bs-toggle="modal"
              data-bs-target="#modal-kwitansi-massal" class="btn btn-outline-primary"><i
                class="icon-base ri ri-receipt-line me-1"></i>Cetak Kwitansi</button>
            <button type="button" id="btn-tanda-terima-massal"
              data-url-dasar="{{ route('kelola-bos.bku.tanda-terima-massal') }}"
              data-url-docx="{{ route('kelola-bos.bku.tanda-terima-docx') }}"
              data-judul="Cetak Tanda Terima Semua" data-label="Cetak Tanda Terima" data-bs-toggle="modal"
              data-bs-target="#modal-kwitansi-massal" class="btn btn-outline-success"><i
                class="icon-base ri ri-hand-coin-line me-1"></i>Cetak Tanda Terima</button>
            <button type="button" id="btn-nota-massal"
              data-url-dasar="{{ route('kelola-bos.bku.nota-massal') }}"
              data-url-docx="{{ route('kelola-bos.bku.nota-docx') }}" data-judul="Cetak Nota Semua"
              data-label="Cetak Nota" data-bs-toggle="modal" data-bs-target="#modal-kwitansi-massal"
              class="btn btn-outline-info"><i class="icon-base ri ri-file-text-line me-1"></i>Cetak
              Nota</button>
            <button type="button" class="btn btn-success" id="btn-ekspor-bku"
              data-url-dasar="{{ route('kelola-bos.bku.ekspor-excel') }}" data-mode="unduh"
              data-judul="Download Excel BKU" data-label="Download Excel" data-bs-toggle="modal"
              data-bs-target="#modal-kwitansi-massal">
              <i class="icon-base ri ri-file-excel-2-line me-1"></i>Download Excel
            </button>
            <div class="ms-auto d-flex align-items-center gap-2">
              <label for="saring-per-halaman" class="form-label mb-0 text-nowrap">Baris per halaman</label>
              <select name="per_page" id="saring-per-halaman" class="form-select form-select-sm"
                style="width: auto;">
                @foreach ([25, 50, 100, 200] as $pp)
                  <option value="{{ $pp }}" {{ (int) request('per_page', 25) === $pp ? 'selected' : '' }}>{{ $pp }}
                  </option>
                @endforeach
              </select>
            </div>
          </div>
        </form>
      </div>
    </div>

    {{-- Modal pilihan cakupan Cetak Kwitansi massal --}}
    <div class="modal fade" id="modal-kwitansi-massal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="icon-base ri ri-printer-line me-1"></i><span
                id="judul-modal-massal">Cetak Kwitansi Semua</span></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted small mb-3">Pilih cakupan dokumen yang dicetak. Tahun, sumber dana, dan pencarian
              mengikuti saringan halaman BKU saat ini. Tanda Terima hanya memuat grup non-barang berpenerima
              orang; Nota hanya memuat grup belanja barang.</p>
            <div class="form-check mb-2">
              <input class="form-check-input" type="radio" name="cakupan-kwitansi" id="cakupan-semua" value="semua"
                checked>
              <label class="form-check-label" for="cakupan-semua">Semua (sesuai saringan halaman)</label>
            </div>
            <div class="form-check mb-2">
              <input class="form-check-input" type="radio" name="cakupan-kwitansi" id="cakupan-tahap" value="tahap">
              <label class="form-check-label" for="cakupan-tahap">Per tahap</label>
            </div>
            <div id="pilihan-tahap-kwitansi" class="mb-3 ps-4 d-none">
              <select id="kwitansi-tahap" class="form-select">
                <option value="1">Tahap I — Januari s.d. Juni</option>
                <option value="2">Tahap II — Juli s.d. Desember</option>
              </select>
            </div>
            <div class="form-check mb-2">
              <input class="form-check-input" type="radio" name="cakupan-kwitansi" id="cakupan-bulan" value="bulan">
              <label class="form-check-label" for="cakupan-bulan">Per bulan</label>
            </div>
            <div id="pilihan-bulan-kwitansi" class="ps-4 d-none">
              <select id="kwitansi-bulan" class="form-select">
                @foreach (['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $i => $namaBulan)
                  <option value="{{ $i + 1 }}">{{ $namaBulan }}</option>
                @endforeach
              </select>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="button" class="btn btn-outline-success" id="btn-docx-pilihan"><i
                class="icon-base ri ri-file-word-2-line me-1"></i>Download Word</button>
            <button type="button" class="btn btn-success d-none" id="btn-unduh-pilihan"><i
                class="icon-base ri ri-file-excel-2-line me-1"></i>Download Excel</button>
            <button type="button" class="btn btn-primary" id="btn-cetak-kwitansi-pilihan"><i
                class="icon-base ri ri-printer-line me-1"></i><span id="label-cetak-massal">Cetak
                Kwitansi</span></button>
          </div>
        </div>
      </div>
    </div>

    {{-- Bilah aksi pengelompokan SPJ (gabung / pecah nota) --}}
    @if ($bisaTulisPenerima)
      <div class="card mb-4" id="bilah-grup-manual">
        <div class="card-body py-2 d-flex align-items-center gap-2 flex-wrap">
          <span class="fw-semibold"><i class="icon-base ri ri-layout-grid-line me-1"></i>Pengelompokan SPJ</span>
          <span class="text-muted small" id="info-pilihan-grup">Centang baris belanja untuk menggabung atau memecah
            nota.</span>
          <span class="ms-auto d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary" id="btn-gabung-nota" disabled><i
                class="icon-base ri ri-link me-1"></i>Gabung Nota</button>
            <button type="button" class="btn btn-sm btn-outline-warning" id="btn-pecah-nota" disabled><i
                class="icon-base ri ri-scissors-line me-1"></i>Pecah Nota</button>
          </span>
        </div>
      </div>
    @endif

    {{-- Tabel --}}
    <div class="position-relative">
    <div id="bku-tabel">
    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              @php
                $kepala = function ($kunci, $label) use ($urut, $arah) {
                  $dirBaru = $urut === $kunci && $arah === 'asc' ? 'desc' : 'asc';
                  $panah = $urut === $kunci ? ($arah === 'asc' ? ' ↑' : ' ↓') : '';
                  $url = url('/kelola-bos/bku') . '?' . http_build_query(request()->except(['page', 'urut', 'dir']) + ['urut' => $kunci, 'dir' => $dirBaru]);
                  return '<a href="' . e($url) . '" class="text-reset text-decoration-none">' . e($label) . $panah . '</a>';
                };
              @endphp
              <th style="width: 1%;">
                @if ($bisaTulisPenerima)
                  <input class="form-check-input" type="checkbox" id="centang-semua-baris"
                    title="Pilih semua baris belanja di halaman ini">
                @endif
              </th>
              <th>{!! $kepala('tanggal', 'Tanggal') !!}</th>
              <th>{!! $kepala('bukti', 'No Bukti') !!}</th>
              <th>{!! $kepala('rekening', 'Rekening') !!}</th>
              <th>{!! $kepala('uraian', 'Uraian') !!}</th>
              <th>Toko / Penerima</th>
              <th>Pajak</th>
              <th class="text-end">{!! $kepala('nominal', 'Nominal') !!}</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($barisTampil as $item)
              @php
                $b = $item['b'];
                $gm = $item['gm'] ?? null;
                $grupTampil = $item['grup'] ?? null;
              @endphp
              @if ($grupTampil)
                {{-- Baris ringkas grup SPJ (per nota / nomor bukti,
                     atau grup manual gabung/pecah nota): satu baris
                     tampilan untuk seluruh grup — nominal = total
                     seluruh anggota; rincian dibuka lewat modal isi
                     grup. Grup manual beralias dan berwarna khusus. --}}
                <tr @if ($gm) class="table-primary" @endif>
                  <td>
                    @if ($bisaTulisPenerima)
                      {{-- Nota SIPLah boleh dicentang untuk
                           digabung sesama nota SIPLah (satu
                           pembelian marketplace, satu VA);
                           campuran dengan belanja biasa
                           ditolak di tampilan dan server. --}}
                      <input class="form-check-input centang-baris" type="checkbox" value="{{ $b->id }}"
                        data-kunci="{{ $grupTampil['kunci'] }}"
                        data-siplah="{{ !empty($b->is_beli_di_siplah) ? '1' : '0' }}"
                        data-anggota="{{ collect($grupTampil['anggota'])->pluck('id')->implode(',') }}"
                        @if ($gm) data-grup-manual="{{ $gm['id'] }}" @endif>
                    @endif
                  </td>
                  <td class="text-nowrap">
                    {{ $grupTampil['anggota'][0]->tanggal_transaksi->format('d-m-Y') }}
                    @if ($grupTampil['anggota'][count($grupTampil['anggota']) - 1]->tanggal_transaksi->format('Y-m-d') !== $grupTampil['anggota'][0]->tanggal_transaksi->format('Y-m-d'))
                      <div class="small text-muted">s.d.
                        {{ $grupTampil['anggota'][count($grupTampil['anggota']) - 1]->tanggal_transaksi->format('d-m-Y') }}</div>
                    @endif
                  </td>
                  <td>
                    @php
                      $buktiUnikGrup = collect($grupTampil['anggota'])->pluck('no_bukti')->filter()->unique()->values();
                      // Kanal pembayaran dari jenis BKU anggota
                      // (ref ARKAS: 4/24 Kas Keluar = tunai,
                      // 15/35 Kas Keluar Non Tunai).
                      $kanalGrup = collect($grupTampil['anggota'])->pluck('id_ref_bku')
                        ->map(fn($j) => in_array((int) $j, [4, 24], true) ? 'tunai' : (in_array((int) $j, [15, 35], true) ? 'non_tunai' : null))
                        ->filter()->unique()->values();
                    @endphp
                    @if ($buktiUnikGrup->count() === 1)
                      {{ $buktiUnikGrup->first() }}
                    @elseif ($buktiUnikGrup->count() > 1)
                      <span class="text-muted">{{ $buktiUnikGrup->count() }} nota/bukti</span>
                    @else
                      -
                    @endif
                    @if ($kanalGrup->isNotEmpty())
                      <div class="mt-1 d-flex flex-wrap gap-1">
                        @foreach ($kanalGrup as $kanal)
                          @if ($kanal === 'tunai')
                            <span class="badge bg-success">Tunai</span>
                          @else
                            <span class="badge bg-primary">Non Tunai</span>
                          @endif
                        @endforeach
                      </div>
                    @endif
                  </td>
                  <td>
                    @php
                      $rekUnikGrup = collect($grupTampil['anggota'])->pluck('kode_rekening')->filter()->unique()->values();
                      $kegGrup = collect($grupTampil['anggota'])
                        ->map(fn($r) => $kegiatanPerBaris[$r->id] ?? null)
                        ->filter()
                        ->unique('kode')
                        ->values();
                    @endphp
                    @if ($kegGrup->count() === 1)
                      <div>
                        <span title="{{ $kegGrup->first()['nama'] ?? '' }}"
                          style="text-decoration: underline dotted; text-underline-offset: 3px; cursor: help;">{{ $kegGrup->first()['kode'] }}</span>
                      </div>
                    @elseif ($kegGrup->count() > 1)
                      <div class="text-muted">Keg. Beragam</div>
                    @endif
                    <div>
                      @if ($rekUnikGrup->count() === 1)
                        {{ $rekUnikGrup->first() }}
                      @elseif ($rekUnikGrup->count() > 1)
                        <span class="text-muted">Beragam</span>
                      @else
                        -
                      @endif
                    </div>
                  </td>
                  <td>
                    @if ($gm)
                      <button type="button" class="btn btn-link p-0 text-start fw-semibold text-decoration-none"
                        data-grup-anggota data-id="{{ $b->id }}" title="Lihat isi grup">{{ $gm['nama'] }}</button>
                      <a href="{{ route('kelola-bos.bku.kwitansi', $b->id) }}" target="_blank"
                        class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                        title="Cetak kwitansi grup ini"><i class="icon-base ri ri-receipt-line"></i></a>
                      <a href="{{ route('kelola-bos.bku.kwitansi.docx', $b->id) }}"
                        class="btn btn-sm btn-icon btn-text-primary p-0 ms-1 align-baseline"
                        title="Unduh kwitansi (Word)"><i class="icon-base ri ri-file-word-2-line"></i></a>
                      @if (($metaGrup[$b->id]['kategori'] ?? 'barang') !== 'non_barang')
                        <button type="button" class="btn btn-sm btn-icon btn-text-primary p-0 ms-1 align-baseline"
                          title="Dokumen pembelian barang" data-dokumen-barang data-id="{{ $b->id }}">
                          <i class="icon-base ri ri-file-text-line"></i></button>
                      @endif
                      @if (($metaGrup[$b->id]['kategori'] ?? 'barang') === 'non_barang' && ($metaGrup[$b->id]['jumlah_penerima_orang'] ?? 0) > 0)
                        <a href="{{ route('kelola-bos.bku.tanda-terima', $b->id) }}" target="_blank"
                          class="btn btn-sm btn-icon btn-text-success"
                          title="Cetak Tanda Terima"><i class="icon-base ri ri-hand-coin-line"></i></a>
                        <a href="{{ route('kelola-bos.bku.tanda-terima.docx', $b->id) }}"
                          class="btn btn-sm btn-icon btn-text-primary"
                          title="Unduh Tanda Terima (Word)"><i class="icon-base ri ri-file-word-2-line"></i></a>
                      @endif
                      <div class="mt-1 d-flex flex-wrap align-items-center gap-1">
                        <span class="badge bg-primary">Grup Manual</span>
                        <span class="badge bg-label-secondary">{{ $gm['jenis'] === 'gabungan' ? 'Gabungan' : 'Pecahan' }}</span>
                        <span class="small text-muted">{{ count($grupTampil['anggota']) }} baris</span>
                      </div>
                    @else
                      @php $aliasUraian = $petaAlias[$b->uraian] ?? null; @endphp
                      <button type="button" class="btn btn-link p-0 text-start text-decoration-none"
                        data-grup-anggota data-id="{{ $b->id }}"
                        title="Lihat rincian grup ini">{{ $metaGrup[$b->id]['nama'] ?? $aliasUraian ?? $b->uraian }}</button>
                      @if ($bisaTulisAlias)
                        <button type="button" class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                          title="Ubah nama tampilan grup" data-nama-grup data-id="{{ $b->id }}">
                          <i class="icon-base ri ri-pencil-line"></i></button>
                      @endif
                      <a href="{{ route('kelola-bos.bku.kwitansi', $b->id) }}" target="_blank"
                        class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                        title="Cetak kwitansi (per nota)"><i class="icon-base ri ri-receipt-line"></i></a>
                      <a href="{{ route('kelola-bos.bku.kwitansi.docx', $b->id) }}"
                        class="btn btn-sm btn-icon btn-text-primary p-0 ms-1 align-baseline"
                        title="Unduh kwitansi (Word)"><i class="icon-base ri ri-file-word-2-line"></i></a>
                      @if (($metaGrup[$b->id]['kategori'] ?? 'barang') !== 'non_barang')
                        <button type="button" class="btn btn-sm btn-icon btn-text-primary p-0 ms-1 align-baseline"
                          title="Dokumen pembelian barang" data-dokumen-barang data-id="{{ $b->id }}">
                          <i class="icon-base ri ri-file-text-line"></i></button>
                      @endif
                      @if (($metaGrup[$b->id]['kategori'] ?? 'barang') === 'non_barang' && ($metaGrup[$b->id]['jumlah_penerima_orang'] ?? 0) > 0)
                        <a href="{{ route('kelola-bos.bku.tanda-terima', $b->id) }}" target="_blank"
                          class="btn btn-sm btn-icon btn-text-success"
                          title="Cetak Tanda Terima"><i class="icon-base ri ri-hand-coin-line"></i></a>
                        <a href="{{ route('kelola-bos.bku.tanda-terima.docx', $b->id) }}"
                          class="btn btn-sm btn-icon btn-text-primary"
                          title="Unduh Tanda Terima (Word)"><i class="icon-base ri ri-file-word-2-line"></i></a>
                      @endif
                      <div class="mt-1">
                        <span class="badge bg-label-secondary">{{ count($grupTampil['anggota']) }} baris</span>
                      </div>
                    @endif
                  </td>
                  <td>
                    @php
                      $namaGrupBaris = $namaPenerima[$b->id] ?? [];
                      $metaBaris = $metaGrup[$b->id] ?? ['status' => 'belum', 'status_tampil' => 'belum', 'nomor_va' => null, 'kategori' => 'barang', 'jumlah_penerima_orang' => 0];
                    @endphp
                    <span class="nama-tampil-baris" data-nama-toko="{{ $b->nama_toko ?? '' }}">
                      @if ($namaGrupBaris)
                        {{ $namaGrupBaris[0] }}
                        @if (count($namaGrupBaris) > 1)
                          <span class="text-muted small">+{{ count($namaGrupBaris) - 1 }} lainnya</span>
                        @endif
                      @else
                        {{ $b->nama_toko ?? '-' }}
                      @endif
                    </span>
                    <div class="meta-grup-baris mt-1 d-flex flex-wrap align-items-center gap-1">
                      @if (!empty($b->is_beli_di_siplah))
                        @if ($bisaTulisPenerima || $bisaUbahStatus)
                          <button type="button" class="badge bg-info border-0" data-va-siplah
                            data-id="{{ $b->id }}" title="{{ $bisaTulisPenerima ? 'Klik untuk keterangan SIPLah: nomor VA, toko penerima, status selesai' : 'Klik untuk status selesai dan melihat nomor VA' }}">SIPLah</button>
                        @else
                          <span class="badge bg-info">SIPLah</span>
                        @endif
                      @endif
                      @if (($metaBaris['kategori'] ?? 'barang') === 'non_barang')
                        <span class="badge bg-warning text-dark lencana-kategori-grup">Non-barang</span>
                      @elseif (($metaBaris['kategori'] ?? 'barang') === 'barang_konsumsi')
                        <span class="badge bg-info lencana-kategori-grup">Barang Konsumsi</span>
                      @endif
                      @if (($metaBaris['status_tampil'] ?? 'belum') === 'selesai')
                        <span class="badge bg-success lencana-status-grup">Selesai</span>
                      @elseif (($metaBaris['status_tampil'] ?? 'belum') === 'sebagian')
                        <span class="badge bg-warning text-dark lencana-status-grup">Selesai Sebagian</span>
                      @else
                        <span class="badge bg-secondary lencana-status-grup">Belum Selesai</span>
                      @endif
                      @if (!empty($metaBaris['nomor_va']))
                        <span class="small text-muted lencana-va-grup">VA: {{ $metaBaris['nomor_va'] }}</span>
                      @endif
                    </div>
                    <div class="mt-1">
                      <button type="button" class="btn btn-sm py-0 px-2 {{ ($jumlahBukti[$b->id] ?? 0) > 0 ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                        title="Bukti lampiran grup ini (foto nota, bukti transfer, foto barang, PDF)" data-bukti-baris data-id="{{ $b->id }}">
                        <i class="icon-base ri ri-attachment-line me-1"></i>Bukti
                        @if (($jumlahBukti[$b->id] ?? 0) > 0)
                          <span class="badge rounded-pill bg-primary lencana-bukti"
                            style="font-size: .6rem; vertical-align: super;">{{ $jumlahBukti[$b->id] }}</span>
                        @else
                          <span class="small text-muted lencana-bukti-belum">belum ada</span>
                        @endif
                      </button>
                    </div>
                    @if (!empty($b->is_beli_di_siplah))
                      {{-- Grup SIPLah tidak memakai editor penerima:
                           nomor VA, toko penerima, dan saklar
                           Selesai diatur lewat klik lencana
                           SIPLah (atau modal isi grup). --}}
                    @else
                      <div class="mt-1">
                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2"
                          title="Penerima SPJ (per nota)" data-penerima-baris data-id="{{ $b->id }}">
                          <i class="icon-base ri ri-team-line me-1"></i>Penerima
                          @if (($jumlahPenerima[$b->id] ?? 0) > 0)
                            <span class="badge rounded-pill bg-success lencana-penerima"
                              style="font-size: .6rem; vertical-align: super;">{{ $jumlahPenerima[$b->id] }}</span>
                          @endif
                        </button>
                      </div>
                    @endif
                  </td>
                  <td class="small">
                    @if (!empty($pajakGrup[$b->id]))
                      @foreach ($pajakGrup[$b->id] as $pj)
                        <div>{{ $pj['label'] }} {{ number_format($pj['jumlah'], 0, ',', '.') }}</div>
                      @endforeach
                    @else
                      @php
                        $labelPajakGrup = collect($grupTampil['anggota'])->map(fn($r) => $r->labelPajak())->filter()->unique()->values();
                      @endphp
                      {{ $labelPajakGrup->count() === 1 ? $labelPajakGrup->first() : '-' }}
                    @endif
                  </td>
                  <td class="text-end fw-semibold">{{ number_format($grupTampil['total'], 0, ',', '.') }}</td>
                </tr>
              @else
              <tr>
                <td>
                  @if ($bisaTulisPenerima && in_array((int) $b->id_ref_bku, [4, 15, 24, 35], true))
                    <input class="form-check-input centang-baris" type="checkbox" value="{{ $b->id }}"
                      data-kunci="{{ $kunciPerBaris[$b->id] ?? '' }}"
                      data-siplah="{{ !empty($b->is_beli_di_siplah) ? '1' : '0' }}"
                      data-anggota="{{ $b->id }}">
                  @endif
                </td>
                <td class="text-nowrap">{{ $b->tanggal_transaksi->format('d-m-Y') }}</td>
                <td>
                  {{ $b->no_bukti ?? '-' }}
                  {{-- Kanal pembayaran dari jenis BKU (ref ARKAS:
                       4/24 Kas Keluar = tunai, 15/35 Kas Keluar
                       Non Tunai). --}}
                  <div class="mt-1">
                    @if (in_array((int) $b->id_ref_bku, [4, 24], true))
                      <span class="badge bg-success">Tunai</span>
                    @elseif (in_array((int) $b->id_ref_bku, [15, 35], true))
                      <span class="badge bg-primary">Non Tunai</span>
                    @endif
                  </div>
                </td>
                <td>
                  @if (!empty($kegiatanPerBaris[$b->id]))
                    <div>
                      <span title="{{ $kegiatanPerBaris[$b->id]['nama'] ?? '' }}"
                        style="text-decoration: underline dotted; text-underline-offset: 3px; cursor: help;">{{ $kegiatanPerBaris[$b->id]['kode'] }}</span>
                    </div>
                  @endif
                  <div>
                    @if ($b->kode_rekening)
                      <span title="{{ $b->nama_rekening ?? '' }}"
                        style="text-decoration: underline dotted; text-underline-offset: 3px; cursor: help;">{{ $b->kode_rekening }}</span>
                    @else
                      -
                    @endif
                  </div>
                </td>
                <td>
                  @php $aliasUraian = $petaAlias[$b->uraian] ?? null; @endphp
                  @if (in_array((int) $b->id_ref_bku, [4, 15, 24, 35], true))
                    {{-- Semua baris belanja: uraian bisa diklik
                         untuk membuka modal isi grup (rincian
                         belanja grup ini, keterangan SPJ, dan
                         nomor VA untuk grup SIPLah). Baris
                         tunggal memakai nama uraian BKU-nya
                         sendiri lebih dulu (nama khusus baris
                         ini saja), lalu nama tampilan grup,
                         alias teks (cadangan tampilan —
                         mengeditnya hanya dari Kertas Kerja),
                         terakhir uraian asli ARKAS. --}}
                    <button type="button" class="btn btn-link p-0 text-start text-decoration-none"
                      data-grup-anggota data-id="{{ $b->id }}"
                      title="Lihat rincian grup ini">{{ $petaNamaBaris[$b->id] ?? $metaGrup[$b->id]['nama'] ?? $aliasUraian ?? $b->uraian }}</button>
                  @else
                    <span @if ($aliasUraian) title="{{ $b->uraian }}" @endif>{{ $aliasUraian ?? $b->uraian }}</span>
                  @endif
                  @if ($bisaTulisAlias && in_array((int) $b->id_ref_bku, [4, 15, 24, 35], true))
                    <button type="button" class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                      title="Ubah nama uraian BKU (khusus baris ini)" data-nama-baris data-dari="tabel"
                      data-id="{{ $b->id }}" data-nama="{{ $petaNamaBaris[$b->id] ?? '' }}"
                      data-uraian="{{ $b->uraian }}">
                      <i class="icon-base ri ri-pencil-line"></i></button>
                  @endif
                  @if (in_array((int) $b->id_ref_bku, [4, 15, 24, 35], true))
                    <a href="{{ route('kelola-bos.bku.kwitansi', $b->id) }}" target="_blank"
                      class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                      title="Cetak kwitansi (per nota)"><i class="icon-base ri ri-receipt-line"></i></a>
                    @if (($metaGrup[$b->id]['kategori'] ?? 'barang') !== 'non_barang')
                      <button type="button" class="btn btn-sm btn-icon btn-text-primary p-0 ms-1 align-baseline"
                        title="Dokumen pembelian barang" data-dokumen-barang data-id="{{ $b->id }}">
                        <i class="icon-base ri ri-file-text-line"></i></button>
                    @endif
                    @if (($metaGrup[$b->id]['kategori'] ?? 'barang') === 'non_barang' && ($metaGrup[$b->id]['jumlah_penerima_orang'] ?? 0) > 0)
                      <a href="{{ route('kelola-bos.bku.tanda-terima', $b->id) }}" target="_blank"
                        class="btn btn-sm btn-icon btn-text-success"
                        title="Cetak Tanda Terima"><i class="icon-base ri ri-hand-coin-line"></i></a>
                    @endif
                  @endif
                </td>
                <td>
                  @php
                    $namaGrupBaris = $namaPenerima[$b->id] ?? [];
                  @endphp
                  <span class="nama-tampil-baris" data-nama-toko="{{ $b->nama_toko ?? '' }}">
                    @if ($namaGrupBaris)
                      {{ $namaGrupBaris[0] }}
                      @if (count($namaGrupBaris) > 1)
                        <span class="text-muted small">+{{ count($namaGrupBaris) - 1 }} lainnya</span>
                      @endif
                    @else
                      {{ $b->nama_toko ?? '-' }}
                    @endif
                  </span>
                  @if (in_array((int) $b->id_ref_bku, [4, 15, 24, 35], true))
                    @php
                      $metaBaris = $metaGrup[$b->id] ?? ['status' => 'belum', 'status_tampil' => 'belum', 'nomor_va' => null, 'kategori' => 'barang', 'jumlah_penerima_orang' => 0];
                    @endphp
                    {{-- Lencana meta grup: SIPLah (dari nota), status
                         tampil (Selesai / Selesai Sebagian / Belum
                         Selesai), dan nomor VA. Wadah selalu dirender
                         untuk baris belanja agar JS modal bisa
                         memperbaruinya tanpa muat ulang. --}}
                    <div class="meta-grup-baris mt-1 d-flex flex-wrap align-items-center gap-1">
                      @if (!empty($b->is_beli_di_siplah))
                        @if ($bisaTulisPenerima || $bisaUbahStatus)
                          <button type="button" class="badge bg-info border-0" data-va-siplah
                            data-id="{{ $b->id }}" title="{{ $bisaTulisPenerima ? 'Klik untuk keterangan SIPLah: nomor VA, toko penerima, status selesai' : 'Klik untuk status selesai dan melihat nomor VA' }}">SIPLah</button>
                        @else
                          <span class="badge bg-info">SIPLah</span>
                        @endif
                      @endif
                      @if (($metaBaris['kategori'] ?? 'barang') === 'non_barang')
                        <span class="badge bg-warning text-dark lencana-kategori-grup">Non-barang</span>
                      @elseif (($metaBaris['kategori'] ?? 'barang') === 'barang_konsumsi')
                        <span class="badge bg-info lencana-kategori-grup">Barang Konsumsi</span>
                      @endif
                      @if (($metaBaris['status_tampil'] ?? 'belum') === 'selesai')
                        <span class="badge bg-success lencana-status-grup">Selesai</span>
                      @elseif (($metaBaris['status_tampil'] ?? 'belum') === 'sebagian')
                        <span class="badge bg-warning text-dark lencana-status-grup">Selesai Sebagian</span>
                      @else
                        <span class="badge bg-secondary lencana-status-grup">Belum Selesai</span>
                      @endif
                      @if (!empty($metaBaris['nomor_va']))
                        <span class="small text-muted lencana-va-grup">VA: {{ $metaBaris['nomor_va'] }}</span>
                      @endif
                    </div>
                    <div class="mt-1">
                      <button type="button" class="btn btn-sm py-0 px-2 {{ ($jumlahBukti[$b->id] ?? 0) > 0 ? 'btn-outline-primary' : 'btn-outline-secondary' }}"
                        title="Bukti lampiran grup ini (foto nota, bukti transfer, foto barang, PDF)" data-bukti-baris data-id="{{ $b->id }}">
                        <i class="icon-base ri ri-attachment-line me-1"></i>Bukti
                        @if (($jumlahBukti[$b->id] ?? 0) > 0)
                          <span class="badge rounded-pill bg-primary lencana-bukti"
                            style="font-size: .6rem; vertical-align: super;">{{ $jumlahBukti[$b->id] }}</span>
                        @else
                          <span class="small text-muted lencana-bukti-belum">belum ada</span>
                        @endif
                      </button>
                    </div>
                    @if (!empty($b->is_beli_di_siplah))
                      {{-- Baris SIPLah tidak memakai editor penerima:
                           nomor VA, toko penerima, dan saklar
                           Selesai diatur lewat klik lencana
                           SIPLah (atau modal isi grup). --}}
                    @else
                      <div class="mt-1">
                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-2"
                          title="Penerima SPJ (per nota)" data-penerima-baris data-id="{{ $b->id }}">
                          <i class="icon-base ri ri-team-line me-1"></i>Penerima
                          @if (($jumlahPenerima[$b->id] ?? 0) > 0)
                            <span class="badge rounded-pill bg-success lencana-penerima"
                              style="font-size: .6rem; vertical-align: super;">{{ $jumlahPenerima[$b->id] }}</span>
                          @endif
                        </button>
                      </div>
                    @endif
                  @endif
                </td>
                <td class="small">
                  @if (!empty($pajakGrup[$b->id]))
                    @foreach ($pajakGrup[$b->id] as $pj)
                      <div>{{ $pj['label'] }} {{ number_format($pj['jumlah'], 0, ',', '.') }}</div>
                    @endforeach
                  @else
                    {{ $b->labelPajak() ?: '-' }}
                  @endif
                </td>
                <td class="text-end fw-semibold">{{ number_format($b->saldo, 0, ',', '.') }}</td>
              </tr>
              @endif
            @empty
              <tr>
                <td colspan="8" class="text-center text-muted py-4">Tidak ada transaksi yang cocok dengan saringan
                  ini.</td>
              </tr>
            @endforelse
          </tbody>
          <tfoot>
            <tr>
              <td colspan="7" class="text-end fw-semibold">Total sesuai saringan</td>
              <td class="text-end fw-bold">Rp {{ number_format($totalNominal, 0, ',', '.') }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
      <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-muted small">Menampilkan {{ $baris->count() }} dari {{ number_format($baris->total(), 0, ',', '.') }} transaksi</span>
        {{ $baris->links('pagination::bootstrap-5') }}
      </div>
    </div>
    </div>
    <div id="bku-overlay" role="status" aria-live="polite" aria-hidden="true">
      <div class="bku-overlay-kotak">
        <span class="spinner-border text-primary" aria-hidden="true"></span>
        <span>Memuat data BKU&hellip;</span>
      </div>
    </div>
    </div>

    @include('content.kelola-bos.partials.modal-penerima')

    @include('content.kelola-bos.partials.modal-grup-manual')

    @include('content.kelola-bos.partials.modal-dokumen-barang')

    @include('content.kelola-bos.partials.modal-bukti')

  <script>
    (function() {
      'use strict';

      var form = document.getElementById('form-saring-bku');
      var wadahRingkasan = document.getElementById('bku-ringkasan');
      var wadahTabel = document.getElementById('bku-tabel');
      if (!form || !wadahRingkasan || !wadahTabel) return;

      function mulaiPopover() {
        if (typeof bootstrap === 'undefined' || !bootstrap.Popover) return;
        document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function(el) {
          if (el.dataset.popoverAktif) return;
          el.dataset.popoverAktif = '1';
          new bootstrap.Popover(el);
        });
      }
      mulaiPopover();

      function sekolahIdAktif() {
        var pemilih = document.querySelector('select[name="sekolah_id"]');
        return pemilih && pemilih.value ? pemilih.value : null;
      }

      function urlDariForm() {
        // Dibaca manual, bukan FormData: kontrol yang
        // dinonaktifkan selama proses AJAX tidak ikut
        // FormData, padahal antrean pencarian harus
        // tetap membawa pilihan saringan yang sama.
        var params = new URLSearchParams();
        Array.prototype.forEach.call(form.elements, function(el) {
          if (!el.name || el.type === 'button' || el.type === 'submit') return;
          if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) return;
          if (el.value !== null && String(el.value).trim() !== '') params.set(el.name, el.value);
        });
        if (!params.has('sekolah_id')) {
          var sid = sekolahIdAktif();
          if (sid) params.set('sekolah_id', sid);
        }
        var qs = params.toString();
        return form.action + (qs ? '?' + qs : '');
      }

      // Penanda proses AJAX: bilah progres di atas
      // halaman untuk SEMUA pemuatan AJAX di halaman
      // BKU (termasuk simpan modal, lewat
      // window.bkuMulaiProses), ditambah lapisan
      // spinner di atas tabel untuk pemuatan daftar.
      // Ditampilkan sesudah jeda singkat agar muatan
      // yang sangat cepat tidak berkedip, dan selalu
      // hilang saat selesai maupun gagal.
      var bilahProgres = document.getElementById('bku-progres');
      var lapisanTabel = document.getElementById('bku-overlay');
      var prosesAktif = 0;
      var prosesTabelAktif = 0;
      var timerProses = null;

      function segarkanPenandaProses() {
        if (bilahProgres) bilahProgres.classList.toggle('aktif', prosesAktif > 0);
        if (lapisanTabel) {
          lapisanTabel.classList.toggle('aktif', prosesTabelAktif > 0);
          lapisanTabel.setAttribute('aria-hidden', prosesTabelAktif > 0 ? 'false' : 'true');
        }
      }

      function mulaiProses(untukTabel) {
        prosesAktif++;
        if (untukTabel) prosesTabelAktif++;
        if (prosesAktif === 1 && prosesTabelAktif <= 1) {
          clearTimeout(timerProses);
          timerProses = setTimeout(segarkanPenandaProses, 150);
        } else if (prosesAktif > 1) {
          segarkanPenandaProses();
        }
        var selesai = false;
        return function() {
          if (selesai) return;
          selesai = true;
          prosesAktif = Math.max(0, prosesAktif - 1);
          if (untukTabel) prosesTabelAktif = Math.max(0, prosesTabelAktif - 1);
          if (prosesAktif === 0) clearTimeout(timerProses);
          segarkanPenandaProses();
        };
      }
      window.bkuMulaiProses = function() { return mulaiProses(false); };

      // Selama daftar dimuat, pilihan saringan dan
      // tombol-tombolnya dinonaktifkan agar tidak
      // diklik ganda; kotak pencarian tetap hidup
      // supaya mengetik tidak terputus (muatannya
      // mengantre). Tabel tertutup lapisan spinner,
      // jadi tautan urut/halaman dan centang baris
      // juga tidak bisa diklik.
      function kunciSaringan(kunci) {
        form.querySelectorAll('select, button').forEach(function(el) {
          el.disabled = kunci;
        });
        form.querySelectorAll('a.btn').forEach(function(el) {
          el.classList.toggle('disabled', kunci);
          if (kunci) el.setAttribute('aria-disabled', 'true');
          else el.removeAttribute('aria-disabled');
        });
      }

      var sedangMuat = false;
      var antreanUrl = null;

      function muat(url, dorong) {
        if (dorong === undefined) dorong = true;
        if (sedangMuat) {
          antreanUrl = { url: url, dorong: dorong };
          return;
        }
        sedangMuat = true;
        var selesaiProses = mulaiProses(true);
        kunciSaringan(true);
        wadahRingkasan.style.opacity = '0.55';
        wadahTabel.setAttribute('aria-busy', 'true');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function(res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.text();
          })
          .then(function(html) {
            var dok = new DOMParser().parseFromString(html, 'text/html');
            var ringkasanBaru = dok.getElementById('bku-ringkasan');
            var tabelBaru = dok.getElementById('bku-tabel');
            if (!ringkasanBaru || !tabelBaru) {
              location.href = url;
              return;
            }
            wadahRingkasan.innerHTML = ringkasanBaru.innerHTML;
            wadahTabel.innerHTML = tabelBaru.innerHTML;
            var btnMassal = document.getElementById('btn-kwitansi-massal');
            if (btnMassal) {
              var dasar = btnMassal.getAttribute('data-url-dasar');
              var cari = new URL(url, location.href).search;
              if (dasar) btnMassal.href = dasar + cari;
            }
            if (dorong) history.pushState(null, '', url);
            mulaiPopover();
            document.dispatchEvent(new CustomEvent('bku:tabel-dimuat'));
          })
          .catch(function() {
            // Gagal memuat lewat AJAX: buka alamat yang
            // sama secara penuh agar pesan galat aslinya
            // yang tampil, bukan daftar kosong.
            location.href = url;
          })
          .finally(function() {
            sedangMuat = false;
            if (antreanUrl) {
              var berikut = antreanUrl;
              antreanUrl = null;
              muat(berikut.url, berikut.dorong);
            } else {
              kunciSaringan(false);
              wadahRingkasan.style.opacity = '';
              wadahTabel.removeAttribute('aria-busy');
            }
            selesaiProses();
          });
      }

      var selTahap = document.getElementById('saring-tahap');
      var selBulan = document.getElementById('saring-bulan');
      var namaBulanSaring = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
      ];

      // Pilihan bulan hanya bulan-bulan tahap terpilih
      // (tahap 1: Januari–Juni, tahap 2: Juli–
      // Desember); bulan terpilih yang berada di luar
      // tahap baru direset ke "Semua bulan tahap itu".
      function segarkanPilihanBulan() {
        if (!selTahap || !selBulan) return;
        var tahap = parseInt(selTahap.value, 10);
        var bulanKini = parseInt(selBulan.value, 10);
        var awal = tahap === 1 ? 1 : (tahap === 2 ? 7 : 1);
        var akhir = tahap === 1 ? 6 : (tahap === 2 ? 12 : 12);
        selBulan.innerHTML = '';
        var semua = document.createElement('option');
        semua.value = '';
        semua.textContent = tahap ? 'Semua bulan Tahap ' + tahap : 'Semua bulan';
        selBulan.appendChild(semua);
        for (var b = awal; b <= akhir; b++) {
          var pilihan = document.createElement('option');
          pilihan.value = String(b);
          pilihan.textContent = namaBulanSaring[b - 1];
          selBulan.appendChild(pilihan);
        }
        selBulan.value = (bulanKini >= awal && bulanKini <= akhir) ? String(bulanKini) : '';
      }
      if (selTahap) {
        selTahap.addEventListener('change', function() {
          segarkanPilihanBulan();
          muat(urlDariForm());
        });
      }

      form.querySelectorAll('select').forEach(function(sel) {
        if (sel === selTahap) return;
        sel.addEventListener('change', function() {
          muat(urlDariForm());
        });
      });

      var inputCari = form.querySelector('input[name="cari"]');
      var jedaCari = null;
      if (inputCari) {
        inputCari.addEventListener('input', function() {
          clearTimeout(jedaCari);
          jedaCari = setTimeout(function() {
            muat(urlDariForm());
          }, 400);
        });
      }

      form.addEventListener('submit', function(e) {
        e.preventDefault();
        muat(urlDariForm());
      });

      wadahTabel.addEventListener('click', function(e) {
        if (!e.target.closest) return;
        var tautanHalaman = e.target.closest('.pagination a');
        var tautanUrut = e.target.closest('thead a');
        if (!tautanHalaman && !tautanUrut) return;
        e.preventDefault();
        var u = new URL(urlDariForm(), location.href);
        if (tautanUrut) {
          var paramUrut = new URL(tautanUrut.href, location.href).searchParams;
          ['urut', 'dir'].forEach(function(k) {
            if (paramUrut.get(k)) u.searchParams.set(k, paramUrut.get(k));
          });
          u.searchParams.delete('page');
        } else {
          var kini = new URLSearchParams(location.search);
          ['urut', 'dir'].forEach(function(k) {
            if (kini.get(k)) u.searchParams.set(k, kini.get(k));
          });
          var halaman = new URL(tautanHalaman.href, location.href).searchParams.get('page');
          if (halaman) u.searchParams.set('page', halaman);
        }
        muat(u.toString());
      });

      // Modal Cetak Kwitansi massal: pilihan cakupan
      // (semua / per tahap / per bulan) digabungkan ke
      // saringan halaman saat ini, lalu PDF dibuka di
      // tab baru lewat rute kwitansi-massal yang sama.
      var modalKwitansi = document.getElementById('modal-kwitansi-massal');
      if (modalKwitansi) {
        var wadahTahap = document.getElementById('pilihan-tahap-kwitansi');
        var wadahBulan = document.getElementById('pilihan-bulan-kwitansi');
        var selTahapKwitansi = document.getElementById('kwitansi-tahap');
        var selBulanKwitansi = document.getElementById('kwitansi-bulan');

        function segarkanPilihanKwitansi() {
          var mode = modalKwitansi.querySelector('input[name="cakupan-kwitansi"]:checked');
          var nilai = mode ? mode.value : 'semua';
          if (wadahTahap) wadahTahap.classList.toggle('d-none', nilai !== 'tahap');
          if (wadahBulan) wadahBulan.classList.toggle('d-none', nilai !== 'bulan');
        }

        modalKwitansi.querySelectorAll('input[name="cakupan-kwitansi"]').forEach(function(radio) {
          radio.addEventListener('change', segarkanPilihanKwitansi);
        });

        modalKwitansi.addEventListener('show.bs.modal', function(ev) {
          // Satu modal dipakai tiga tombol (Kwitansi /
          // Tanda Terima / Nota): URL tujuan, judul, dan
          // label tombol cetak mengikuti tombol pemicu.
          var pemicu = ev.relatedTarget;
          if (pemicu) {
            modalKwitansi.dataset.urlDasar = pemicu.getAttribute('data-url-dasar') || '';
            modalKwitansi.dataset.urlDocx = pemicu.getAttribute('data-url-docx') || '';
            var modeUnduh = pemicu.getAttribute('data-mode') === 'unduh';
            var btnCetakM = document.getElementById('btn-cetak-kwitansi-pilihan');
            var btnDocxM = document.getElementById('btn-docx-pilihan');
            var btnUnduhM = document.getElementById('btn-unduh-pilihan');
            if (btnCetakM) btnCetakM.classList.toggle('d-none', modeUnduh);
            if (btnDocxM) btnDocxM.classList.toggle('d-none', modeUnduh);
            if (btnUnduhM) btnUnduhM.classList.toggle('d-none', !modeUnduh);
            var elJudul = document.getElementById('judul-modal-massal');
            if (elJudul && pemicu.getAttribute('data-judul')) elJudul.textContent = pemicu.getAttribute('data-judul');
            var elLabel = document.getElementById('label-cetak-massal');
            if (elLabel && pemicu.getAttribute('data-label')) elLabel.textContent = pemicu.getAttribute('data-label');
          }
          // Bawaan mengikuti saringan halaman: satu
          // bulan terpilih = mode Per bulan; tahap
          // terpilih tanpa bulan = mode Per tahap;
          // selain itu Semua (sesuai saringan halaman,
          // termasuk tahap+bulan bila keduanya dipilih
          // lewat mode Semua).
          var bulanHalaman = document.getElementById('saring-bulan');
          var tahapHalaman = document.getElementById('saring-tahap');
          var radioSemua = document.getElementById('cakupan-semua');
          var radioTahap = document.getElementById('cakupan-tahap');
          var radioBulan = document.getElementById('cakupan-bulan');
          if (bulanHalaman && bulanHalaman.value && radioBulan && selBulanKwitansi) {
            radioBulan.checked = true;
            selBulanKwitansi.value = bulanHalaman.value;
          } else if (tahapHalaman && tahapHalaman.value && radioTahap && selTahapKwitansi) {
            radioTahap.checked = true;
            selTahapKwitansi.value = tahapHalaman.value;
          } else if (radioSemua) {
            radioSemua.checked = true;
          }
          segarkanPilihanKwitansi();
        });

        // Bangun URL massal (PDF atau Word) dari
        // cakupan terpilih + saringan halaman saat ini.
        function urlMassal(dasar) {
          var params = new URL(urlDariForm(), location.href).searchParams;
          var mode = modalKwitansi.querySelector('input[name="cakupan-kwitansi"]:checked');
          var nilai = mode ? mode.value : 'semua';
          if (nilai === 'tahap') {
            params.set('tahap', selTahapKwitansi ? selTahapKwitansi.value : '1');
            params.delete('bulan');
          } else if (nilai === 'bulan') {
            params.set('bulan', selBulanKwitansi ? selBulanKwitansi.value : '1');
            params.delete('tahap');
          }
          // Mode Semua: tahap dan bulan saringan
          // halaman dipertahankan apa adanya.
          var qs = params.toString();
          return dasar + (qs ? '?' + qs : '');
        }

        function tutupModalMassal() {
          var instansi = bootstrap.Modal.getInstance(modalKwitansi);
          if (instansi) instansi.hide();
        }

        var btnCetakPilihan = document.getElementById('btn-cetak-kwitansi-pilihan');
        if (btnCetakPilihan) {
          btnCetakPilihan.addEventListener('click', function() {
            var btnMassal = document.getElementById('btn-kwitansi-massal');
            var dasar = modalKwitansi.dataset.urlDasar ||
              (btnMassal ? btnMassal.getAttribute('data-url-dasar') : null);
            if (!dasar) return;
            window.open(urlMassal(dasar), '_blank');
            tutupModalMassal();
          });
        }

        var btnDocxPilihan = document.getElementById('btn-docx-pilihan');
        if (btnDocxPilihan) {
          btnDocxPilihan.addEventListener('click', function() {
            var dasar = modalKwitansi.dataset.urlDocx;
            if (!dasar) return;
            var a = document.createElement('a');
            a.href = urlMassal(dasar);
            document.body.appendChild(a);
            a.click();
            a.remove();
            tutupModalMassal();
          });
        }

        var btnUnduhPilihan = document.getElementById('btn-unduh-pilihan');
        if (btnUnduhPilihan) {
          btnUnduhPilihan.addEventListener('click', function() {
            var dasar = modalKwitansi.dataset.urlDasar;
            if (!dasar) return;
            var u = new URL(urlMassal(dasar), location.href);
            // Ikuti urutan tabel saat ini dari URL
            // halaman (pola yang sama dengan penomoran
            // halaman di atas).
            var kini = new URLSearchParams(location.search);
            ['urut', 'dir'].forEach(function(k) {
              if (kini.get(k)) u.searchParams.set(k, kini.get(k));
            });
            var a = document.createElement('a');
            a.href = u.toString();
            document.body.appendChild(a);
            a.click();
            a.remove();
            tutupModalMassal();
          });
        }
      }

      var btnAturUlang = document.getElementById('btn-atur-ulang');
      if (btnAturUlang) {
        btnAturUlang.addEventListener('click', function(e) {
          e.preventDefault();
          // Atur ulang = kembali ke keadaan buka halaman
          // (bawaan server: bulan berjalan + BOS Reguler),
          // jadi navigasi penuh, bukan muatan AJAX —
          // muatan AJAX menghormati pilihan formulir apa
          // adanya dan tidak menerapkan bawaan itu.
          mulaiProses(true);
          kunciSaringan(true);
          var sid = sekolahIdAktif();
          location.href = form.action + (sid ? '?sekolah_id=' + encodeURIComponent(sid) : '');
        });
      }

      window.addEventListener('popstate', function() {
        location.reload();
      });
    })();
  </script>
  @endif

@endsection
