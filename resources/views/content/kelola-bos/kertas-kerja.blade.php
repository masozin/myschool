@extends('layouts/layoutMaster')

@section('title', 'Kertas Kerja BOS')

@section('content')

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/kelola-bos/kertas-kerja') }}">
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
    <div id="kk-ringkasan">
    {{-- Kepala halaman --}}
    <div class="card mb-4">
      <div class="card-body py-4 d-flex align-items-center gap-4 flex-wrap">
        <div class="avatar avatar-xl flex-shrink-0">
          <span class="avatar-initial rounded-circle bg-label-primary">
            <i class="icon-base ri ri-file-list-3-line ri-28px"></i>
          </span>
        </div>
        <div class="flex-grow-1">
          <h5 class="mb-1">Kertas Kerja BOS</h5>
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
          <div class="text-muted small">Total sesuai saringan</div>
          <h5 class="mb-0">Rp {{ number_format($totalJumlah, 0, ',', '.') }}</h5>
        </div>
      </div>
    </div>

    {{-- Kartu ringkasan anggaran, jadwal & realisasi (Fase 1.6, tiga tampilan Fase 1.8) --}}
    @php
      $labelPotong =
          $bulanPotong >= 1 ? 's.d. ' . $daftarBulan[$bulanPotong] : '(belum ada bulan berjalan)';
    @endphp
    @php
      // Penjelasan tiap kartu kini tinggal di popover
      // tombol info pada kartunya (dulu paragraf terbuka
      // di bawah kartu).
      $ketTerjadwal = $tampilan === 'rencana'
          ? 'Rencana anggaran bulan ' . $daftarBulan[$bulan] . ' ' . $tahunAcuan . ': hanya baris yang punya jadwal di bulan ini. Tandanya mengikuti pembayaran yang terhubung ke jadwal bulan tersebut — jadwal bulan lalu boleh dibayar terlambat, jadwal bulan depan tidak bisa dibayar lebih dulu.'
          : 'Anggaran terjadwal kumulatif dari Januari s.d. ' . ($bulanPotong >= 1 ? $daftarBulan[$bulanPotong] : '—') . ' ' . $tahunAcuan . ' pada versi terpilih.'
              . ($tampilan === 'posisi' ? ' Status membandingkan jadwal Januari s.d. bulan ini dengan seluruh realisasi BKU baris ini — realisasi dapat berasal dari bulan-bulan sebelumnya. Baris yang jadwalnya baru mulai setelah bulan ini berstatus Belum Terjadwal.' : '');
      $ketSisa = $tampilan === 'belanja'
          ? 'Daftar kerja: hanya baris yang terjadwal s.d. ' . ($bulanPotong >= 1 ? $daftarBulan[$bulanPotong] : '—') . ' ' . $tahunAcuan . ' dan masih punya sisa. Realisasi dijumlah lintas versi RKAS dalam tahun dan sumber dana yang sama, dipasangkan berkunci kegiatan, rekening, dan uraian, karena pembayaran menempel versi yang aktif saat dicatat. Kolom Tertua Belum Lunas menunjukkan bulan jadwal paling awal yang belum lunas pada baris itu.'
          : 'Selisih antara yang terjadwal/direncanakan dengan realisasi BKU lintas versi RKAS dalam tahun dan sumber dana yang sama.';
    @endphp
    <div class="row g-3 mb-4">
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-primary">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm btn-text-primary position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" title="Total Anggaran"
              data-bs-content="Total jumlah seluruh baris kertas kerja pada versi RKAS terpilih, mengikuti saringan yang aktif."><i class="icon-base ri ri-information-line"></i></button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-primary text-white"><i class="icon-base ri ri-file-list-3-line"></i></span></span>
              <div>
                <div class="small">Total Anggaran (versi terpilih)</div>
                <div class="fw-semibold">Rp {{ number_format($totalJumlah, 0, ',', '.') }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-info">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm btn-text-info position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus"
              title="{{ $tampilan === 'rencana' ? 'Total Rencana' : 'Terjadwal' }}"
              data-bs-content="{{ $ketTerjadwal }}"><i class="icon-base ri ri-information-line"></i></button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-info text-white"><i class="icon-base ri ri-calendar-line"></i></span></span>
              <div>
                @if ($tampilan === 'rencana')
                  <div class="small">Total Rencana {{ $daftarBulan[$bulan] }} {{ $tahunAcuan }}</div>
                  <div class="fw-semibold">Rp {{ number_format($totalRencana, 0, ',', '.') }}</div>
                @else
                  <div class="small">Terjadwal {{ $labelPotong }}</div>
                  <div class="fw-semibold">Rp {{ number_format($kartu['terjadwal'], 0, ',', '.') }}</div>
                @endif
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-success">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm btn-text-success position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus" title="Realisasi BKU"
              data-bs-content="Realisasi BKU dijumlah lintas versi RKAS dalam tahun dan sumber dana yang sama, lalu dipasangkan ke baris versi terpilih berkunci kegiatan, rekening, dan uraian — pembayaran versi lama tetap terhitung. Kartu ini menjumlah seluruh cakupan saringan, termasuk realisasi yang barisnya tidak ada lagi di versi terpilih."><i class="icon-base ri ri-information-line"></i></button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-success text-white"><i class="icon-base ri ri-shopping-cart-line"></i></span></span>
              <div>
                <div class="small">Realisasi BKU</div>
                <div class="fw-semibold">Rp {{ number_format($kartu['realisasi'], 0, ',', '.') }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="col-6 col-md-3">
        <div class="card h-100 bg-label-warning">
          <div class="card-body py-3 position-relative">
            <button type="button" class="btn btn-icon btn-sm btn-text-warning position-absolute top-0 end-0 mt-1 me-1"
              data-bs-toggle="popover" data-bs-trigger="focus"
              title="{{ $tampilan === 'belanja' ? 'Bisa Dibelanjakan' : 'Sisa' }}"
              data-bs-content="{{ $ketSisa }}"><i class="icon-base ri ri-information-line"></i></button>
            <div class="d-flex align-items-center gap-2">
              <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-warning text-white"><i class="icon-base ri ri-cash-line"></i></span></span>
              <div>
                @if ($tampilan === 'belanja')
                  <div class="small">Bisa Dibelanjakan</div>
                @elseif ($tampilan === 'rencana')
                  <div class="small">Belum Dibelanjakan (Rencana − Realisasi)</div>
                @else
                  <div class="small">Sisa (Terjadwal − Realisasi)</div>
                @endif
                <div class="fw-semibold">Rp {{ number_format($kartu['sisa'], 0, ',', '.') }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Ringkasan per sumber dana --}}
    @if ($ringkasan->isNotEmpty())
      <div class="row g-3 mb-4">
        @foreach ($ringkasan as $r)
          <div class="col-12 col-md-4">
            <div class="card h-100 bg-label-secondary">
              <div class="card-body py-3">
                <div class="d-flex align-items-center gap-2">
                  <span class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-secondary text-white"><i class="icon-base ri ri-bank-line"></i></span></span>
                  <div>
                    <div class="small">{{ $r->nama_sumber_dana ?? 'Sumber dana #' . $r->id_ref_sumber_dana }}</div>
                    <div class="fw-semibold">Rp {{ number_format($r->total, 0, ',', '.') }}</div>
                    <div class="small">{{ number_format($r->baris, 0, ',', '.') }} baris kertas kerja</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        @endforeach
      </div>
    @endif

    {{-- Pengalih tiga tampilan (Fase 1.8) --}}
    @php
      $queryDasar = request()->only(['sekolah_id', 'tahun', 'sumber_dana', 'versi', 'kegiatan', 'cari']);
      $tabTampilan = [
          'posisi' => 'Posisi s.d. Bulan Ini',
          'belanja' => 'Bisa Dibelanjakan',
          'rencana' => 'Rencana Bulanan',
      ];
    @endphp
    <div class="btn-group mb-4" role="group" aria-label="Tampilan kertas kerja">
      @foreach ($tabTampilan as $kunciTab => $labelTab)
        <a href="{{ url('/kelola-bos/kertas-kerja') . '?' . http_build_query($queryDasar + ['tampilan' => $kunciTab]) }}"
          class="btn {{ $tampilan === $kunciTab ? 'btn-primary' : 'btn-outline-primary' }}">{{ $labelTab }}</a>
      @endforeach
    </div>
    </div>

    {{-- Saringan --}}
    <div class="card mb-4">
      <div class="card-body py-3">
        <form method="GET" action="{{ url('/kelola-bos/kertas-kerja') }}" class="row g-3 align-items-end" id="form-saring-kk">
          <input type="hidden" name="tampilan" value="{{ $tampilan }}">
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahun" id="kk-tahun" class="form-select">
                <option value="">Semua tahun</option>
                @foreach ($daftarTahun as $th)
                  <option value="{{ $th }}" {{ ($tahunTerpilih ?? null) === $th ? 'selected' : '' }}>{{ $th }}</option>
                @endforeach
              </select>
              <label for="kk-tahun">Tahun Anggaran</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="sumber_dana" id="kk-sumber" class="form-select">
                <option value="">Semua</option>
                @foreach ($daftarSumberDana as $sd)
                  <option value="{{ $sd->id_ref_sumber_dana }}"
                    {{ ($sumberTerpilih ?? null) === (int) $sd->id_ref_sumber_dana ? 'selected' : '' }}>
                    {{ $sd->nama_sumber_dana }}</option>
                @endforeach
              </select>
              <label for="kk-sumber">Sumber Dana</label>
            </div>
          </div>
          @if (($sumberTerpilih ?? null) !== null)
            <div class="col-6 col-md-2">
              <div class="form-floating form-floating-outline">
                <select name="versi" id="kk-versi" class="form-select">
                  <option value="" {{ !request('versi') ? 'selected' : '' }}>Terakhir disetujui (bawaan)</option>
                  @foreach ($daftarVersi as $v)
                    <option value="{{ $v['id_arkas'] }}" {{ request('versi') === $v['id_arkas'] ? 'selected' : '' }}>
                      {{ $v['label'] }} ({{ $v['disetujui'] ? 'Disetujui' : 'Draf' }})</option>
                  @endforeach
                  <option value="semua" {{ request('versi') === 'semua' ? 'selected' : '' }}>Semua versi</option>
                </select>
                <label for="kk-versi">Versi RKAS</label>
              </div>
            </div>
          @endif
          @if ($tampilan === 'rencana')
            <div class="col-6 col-md-2">
              <div class="form-floating form-floating-outline">
                <select name="bulan" id="kk-bulan" class="form-select">
                  @foreach ($daftarBulan as $angkaBulan => $namaBulan)
                    <option value="{{ $angkaBulan }}" {{ $bulan === $angkaBulan ? 'selected' : '' }}>{{ $namaBulan }}
                    </option>
                  @endforeach
                </select>
                <label for="kk-bulan">Bulan Rencana</label>
              </div>
            </div>
          @endif
          @if ($tampilan === 'posisi')
            <div class="col-6 col-md-2">
              <div class="form-floating form-floating-outline">
                <select name="status" id="kk-status" class="form-select">
                  <option value="" {{ $statusFilter === '' ? 'selected' : '' }}>Semua status</option>
                  <option value="sudah" {{ $statusFilter === 'sudah' ? 'selected' : '' }}>Sudah Masuk BKU</option>
                  <option value="sebagian" {{ $statusFilter === 'sebagian' ? 'selected' : '' }}>Sebagian</option>
                  <option value="belum" {{ $statusFilter === 'belum' ? 'selected' : '' }}>Belum Masuk BKU</option>
                  <option value="belum_terjadwal" {{ $statusFilter === 'belum_terjadwal' ? 'selected' : '' }}>Belum
                    Terjadwal</option>
                </select>
                <label for="kk-status">Status BKU</label>
              </div>
            </div>
          @elseif ($tampilan === 'rencana')
            <div class="col-6 col-md-2">
              <div class="form-floating form-floating-outline">
                <select name="status" id="kk-status" class="form-select">
                  <option value="" {{ $statusFilter === '' ? 'selected' : '' }}>Semua tanda</option>
                  <option value="sudah" {{ $statusFilter === 'sudah' ? 'selected' : '' }}>Sudah Dibelanjakan</option>
                  <option value="sebagian" {{ $statusFilter === 'sebagian' ? 'selected' : '' }}>Sebagian</option>
                  <option value="belum" {{ $statusFilter === 'belum' ? 'selected' : '' }}>Belum Dibelanjakan</option>
                </select>
                <label for="kk-status">Tanda Belanja</label>
              </div>
            </div>
          @endif
          <div class="col-12 col-md-3">
            <div class="form-floating form-floating-outline">
              <select name="kegiatan" id="kk-kegiatan" class="form-select">
                <option value="">Semua kegiatan</option>
                @foreach ($daftarKegiatan as $k)
                  <option value="{{ $k->id_ref_kode }}" {{ request('kegiatan') === $k->id_ref_kode ? 'selected' : '' }}>
                    {{ $k->id_kode }} {{ $k->uraian_kode }}</option>
                @endforeach
              </select>
              <label for="kk-kegiatan">Kegiatan</label>
            </div>
          </div>
          <div class="col-12 col-md-3">
            <div class="form-floating form-floating-outline">
              <input type="text" name="cari" id="kk-cari" class="form-control" value="{{ request('cari') }}"
                placeholder="Uraian, rekening, kegiatan…">
              <label for="kk-cari">Pencarian</label>
            </div>
          </div>
          <div class="col-12 col-md-2 d-flex gap-2">
            <a href="{{ url('/kelola-bos/kertas-kerja') }}" class="btn btn-outline-secondary" id="btn-atur-ulang-kk">Atur Ulang</a>
          </div>
        </form>
      </div>
    </div>

    {{-- Tabel --}}
    <div id="kk-tabel">
    @if (!empty($tanpaPasangan['jumlah']))
      <div class="alert alert-warning">
        <div class="fw-semibold"><i class="icon-base ri ri-error-warning-line me-1"></i>
          Realisasi BKU tanpa pasangan di versi terpilih: Rp {{ number_format($tanpaPasangan['jumlah'], 0, ',', '.') }}
          ({{ $tanpaPasangan['kelompok'] }} kelompok baris)</div>
        <div class="small mt-1">Belanja ini tercatat di BKU pada versi RKAS lain, tetapi baris berkunci kegiatan,
          rekening, dan uraian yang sama tidak ada di versi terpilih, jadi tidak bisa dipasangkan ke baris tabel.
          Jumlahnya tetap ikut kartu Realisasi BKU agar bisa direkonsiliasi.</div>
        <ul class="small mb-0 mt-2">
          @foreach (array_slice($tanpaPasangan['rincian'], 0, 10) as $tp)
            <li>{{ $tp['uraian'] }} ({{ $tp['kode_rekening'] }}) — Rp {{ number_format($tp['jumlah'], 0, ',', '.') }}
              dari {{ $tp['jumlah_bku'] }} BKU</li>
          @endforeach
        </ul>
        @if ($tanpaPasangan['kelompok'] > 10)
          <div class="small mt-1">…dan {{ $tanpaPasangan['kelompok'] - 10 }} kelompok lainnya.</div>
        @endif
      </div>
    @endif
    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              @php
                $kepala = function ($kunci, $label) use ($urut, $arah) {
                  $dirBaru = $urut === $kunci && $arah === 'asc' ? 'desc' : 'asc';
                  $panah = $urut === $kunci ? ($arah === 'asc' ? ' ↑' : ' ↓') : '';
                  $url = url('/kelola-bos/kertas-kerja') . '?' . http_build_query(request()->except(['page', 'urut', 'dir']) + ['urut' => $kunci, 'dir' => $dirBaru]);
                  return '<a href="' . e($url) . '" class="text-reset text-decoration-none">' . e($label) . $panah . '</a>';
                };
              @endphp
              <th>{!! $kepala('kegiatan', 'Kegiatan') !!}</th>
              <th>{!! $kepala('rekening', 'Rekening') !!}</th>
              <th>{!! $kepala('uraian', 'Uraian') !!}</th>
              <th class="text-end">{!! $kepala('volume', 'Volume') !!}</th>
              <th>Satuan</th>
              <th class="text-end">{!! $kepala('harga', 'Harga Satuan') !!}</th>
              <th class="text-end">{!! $kepala('jumlah', 'Jumlah') !!}</th>
              <th class="text-end">{!! $kepala('jadwal', 'Jadwal') !!}</th>
              <th class="text-end">{!! $kepala('realisasi', 'Realisasi BKU') !!}</th>
              <th class="text-end">{!! $kepala('sisa', 'Sisa') !!}</th>
              @if ($tampilan === 'belanja')
                <th>{!! $kepala('tertua', 'Tertua Belum Lunas') !!}</th>
              @endif
              <th>{{ $tampilan === 'rencana' ? 'Status Belanja' : 'Status BKU' }}</th>
              <th>Rincian Tahap</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($baris as $b)
              <tr>
                <td>
                  <span title="{{ $b->nama_kegiatan ?? '' }}"
                    style="text-decoration: underline dotted; text-underline-offset: 3px; cursor: help;">{{ $b->kode_kegiatan ?? '-' }}</span>
                </td>
                <td>
                  <span title="{{ $b->nama_rekening ?? '' }}"
                    style="text-decoration: underline dotted; text-underline-offset: 3px; cursor: help;">{{ $b->kode_rekening }}</span>
                </td>
                <td>
                  @php $aliasUraian = $petaAlias[$b->uraian] ?? null; @endphp
                  <span @if ($aliasUraian) title="{{ $b->uraian }}" @endif>{{ $aliasUraian ?? $b->uraian }}</span>
                  @if ($bisaTulisAlias)
                    <button type="button" class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1 align-baseline"
                      title="Beri nama alias" data-alias-edit data-nama-asli="{{ $b->uraian }}"
                      data-alias="{{ $aliasUraian ?? '' }}">
                      <i class="icon-base ri ri-pencil-line"></i></button>
                  @endif
                  @if (($b->jumlah_baris_gabungan ?? 1) > 1)
                    <div class="small text-muted mt-1"><span class="badge bg-label-secondary">Gabungan
                        {{ $b->jumlah_baris_gabungan }} baris</span></div>
                  @endif
                </td>
                <td class="text-end">
                  @if (!empty($b->satuan_campuran))
                    -
                  @endif
                  @if (empty($b->satuan_campuran))
                    {{ $b->volume == (int) $b->volume ? (int) $b->volume : $b->volume }}
                  @endif
                </td>
                <td>{{ $b->satuan }}</td>
                <td class="text-end">
                  @if (!empty($b->satuan_campuran))
                    -
                  @endif
                  @if (empty($b->satuan_campuran))
                    {{ number_format($b->harga_satuan, 0, ',', '.') }}
                  @endif
                </td>
                <td class="text-end fw-semibold">{{ number_format($b->jumlah, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($b->jadwal, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($b->realisasi, 0, ',', '.') }}</td>
                <td class="text-end">{{ number_format($b->sisa, 0, ',', '.') }}</td>
                @if ($tampilan === 'belanja')
                  <td>{{ $b->tertua_periode ? $daftarBulan[$b->tertua_periode - 80] : '-' }}</td>
                @endif
                <td>
                  @php
                    if ($tampilan === 'rencana') {
                        $lencana = [
                            'sudah' => ['bg-label-success', 'Sudah Dibelanjakan'],
                            'sebagian' => ['bg-label-warning', 'Sebagian'],
                            'belum' => ['bg-label-danger', 'Belum Dibelanjakan'],
                            'belum_terjadwal' => ['bg-label-secondary', 'Belum Dibelanjakan'],
                        ][$b->status_kelas] ?? ['bg-label-secondary', $b->status_kelas];
                    } elseif ($tampilan === 'belanja') {
                        $lencana = [
                            'sebagian' => ['bg-label-warning', 'Sebagian'],
                            'belum' => ['bg-label-danger', 'Belum Masuk BKU'],
                        ][$b->status_kelas] ?? ['bg-label-secondary', $b->status_kelas];
                    } else {
                        $lencana = [
                            'sudah' => ['bg-label-success', 'Sudah Masuk BKU'],
                            'sebagian' => ['bg-label-warning', 'Sebagian'],
                            'belum' => ['bg-label-danger', 'Belum Masuk BKU'],
                            'belum_terjadwal' => ['bg-label-secondary', 'Belum Terjadwal'],
                        ][$b->status_kelas] ?? ['bg-label-secondary', $b->status_kelas];
                    }
                  @endphp
                  <span class="badge {{ $lencana[0] }}">{{ $lencana[1] }}</span>
                  @if ($b->realisasi_terakhir)
                    <div class="small text-muted mt-1">{{ $tampilan === 'rencana' ? 'dibayar terakhir: ' : 'terakhir: ' }}
                      {{ \Carbon\Carbon::parse($b->realisasi_terakhir)->locale('id')->translatedFormat('d M Y') }}
                    </div>
                  @endif
                </td>
                <td class="small text-muted">
                  @php $tahap = collect([1 => $b->v1, 2 => $b->v2, 3 => $b->v3, 4 => $b->v4])->filter(fn($v) => $v !== null); @endphp
                  @if ($tahap->isEmpty())
                    -
                  @else
                    @foreach ($tahap as $t => $v)
                      T{{ $t }}: {{ $v == (int) $v ? (int) $v : $v }}{{ !$loop->last ? ' · ' : '' }}
                    @endforeach
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="{{ $tampilan === 'belanja' ? 13 : 12 }}" class="text-center text-muted py-4">Tidak ada
                  baris kertas kerja yang cocok dengan
                  saringan ini.</td>
              </tr>
            @endforelse
          </tbody>
          <tfoot>
            <tr>
              <td colspan="6" class="text-end fw-semibold">Total sesuai saringan</td>
              <td class="text-end fw-bold">Rp {{ number_format($totalJumlah, 0, ',', '.') }}</td>
              <td class="text-end fw-bold">Rp {{ number_format($kartu['terjadwal'], 0, ',', '.') }}</td>
              <td class="text-end fw-bold">Rp {{ number_format($kartu['realisasi'], 0, ',', '.') }}</td>
              <td class="text-end fw-bold">Rp {{ number_format($kartu['sisa'], 0, ',', '.') }}</td>
              <td colspan="{{ $tampilan === 'belanja' ? 3 : 2 }}"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-muted small">Menampilkan {{ $baris->count() }} dari {{ number_format($baris->total(), 0, ',', '.') }} baris</span>
        {{ $baris->links('pagination::bootstrap-5') }}
      </div>
    </div>
    </div>

    @if ($bisaTulisAlias)
      @include('content.kelola-bos.partials.modal-alias')
    @endif
  @endif

@endsection

@section('page-script')
  <script>
    (function() {
      // Popover penjelasan pada kartu ringkasan.
      function mulaiPopover() {
        if (typeof bootstrap === 'undefined' || !bootstrap.Popover) return;
        document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function(el) {
          if (el.dataset.popoverAktif) return;
          el.dataset.popoverAktif = '1';
          new bootstrap.Popover(el);
        });
      }
      mulaiPopover();
      document.addEventListener('DOMContentLoaded', mulaiPopover);

      // Saringan otomatis tanpa tombol Saring (pola yang
      // sama dengan halaman BKU): ubah pilihan atau ketik
      // pencarian -> ringkasan + tabel dimuat ulang via
      // AJAX, hanya dua wadah itu yang diganti isinya.
      var form = document.getElementById('form-saring-kk');
      if (!form) return;
      var sedangMuat = false;
      var antreUrl = null;

      function bangunUrl(tambahan) {
        var params = new URLSearchParams();
        new FormData(form).forEach(function(nilai, kunci) {
          if (nilai !== '' && nilai !== null) params.set(kunci, nilai);
        });
        var pemilih = document.querySelector('select[name="sekolah_id"]');
        if (pemilih && pemilih.value) params.set('sekolah_id', pemilih.value);
        if (tambahan) {
          Object.keys(tambahan).forEach(function(k) {
            if (tambahan[k] === null) params.delete(k);
            else params.set(k, tambahan[k]);
          });
        }
        var qs = params.toString();
        return form.action + (qs ? '?' + qs : '');
      }

      async function muat(url) {
        if (sedangMuat) {
          antreUrl = url;
          return;
        }
        sedangMuat = true;
        try {
          var res = await fetch(url, {
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });
          if (!res.ok) throw new Error('gagal');
          var doc = new DOMParser().parseFromString(await res.text(), 'text/html');
          var ringkasanBaru = doc.getElementById('kk-ringkasan');
          var tabelBaru = doc.getElementById('kk-tabel');
          var ringkasan = document.getElementById('kk-ringkasan');
          var tabel = document.getElementById('kk-tabel');
          if (!ringkasanBaru || !tabelBaru || !ringkasan || !tabel) throw new Error('wadah');
          ringkasan.innerHTML = ringkasanBaru.innerHTML;
          tabel.innerHTML = tabelBaru.innerHTML;
          history.pushState(null, '', url);
          mulaiPopover();
        } catch (e) {
          window.location.href = url;
        } finally {
          sedangMuat = false;
          if (antreUrl) {
            var berikut = antreUrl;
            antreUrl = null;
            muat(berikut);
          }
        }
      }

      form.querySelectorAll('select').forEach(function(sel) {
        sel.addEventListener('change', function() {
          muat(bangunUrl({
            page: null
          }));
        });
      });
      var cari = form.querySelector('input[name="cari"]');
      var jedaKetik = null;
      if (cari) {
        cari.addEventListener('input', function() {
          clearTimeout(jedaKetik);
          jedaKetik = setTimeout(function() {
            muat(bangunUrl({
              page: null
            }));
          }, 400);
        });
      }
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        muat(bangunUrl({
          page: null
        }));
      });

      // Pagination + tautan urutan kolom di dalam tabel
      // ikut dimuat via AJAX.
      document.getElementById('kk-tabel').addEventListener('click', function(e) {
        var tautan = e.target.closest('a[href]');
        if (!tautan) return;
        if (tautan.getAttribute('href').charAt(0) === '#') return;
        e.preventDefault();
        muat(tautan.href);
      });

      // Atur Ulang: navigasi penuh ke keadaan awal
      // halaman (konteks sekolah Admin dipertahankan).
      var btnReset = document.getElementById('btn-atur-ulang-kk');
      if (btnReset) {
        btnReset.addEventListener('click', function(e) {
          e.preventDefault();
          var pemilih = document.querySelector('select[name="sekolah_id"]');
          window.location.href = form.action + (pemilih && pemilih.value ? '?sekolah_id=' + encodeURIComponent(pemilih.value) : '');
        });
      }

      window.addEventListener('popstate', function() {
        window.location.reload();
      });
    })();
  </script>
@endsection
