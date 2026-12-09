@extends('layouts/layoutMaster')

@section('title', 'Referensi Kode Barang BOS')

@section('content')

  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/kelola-bos/referensi/barang') }}">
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
    <div class="card mb-4">
      <div class="card-body py-4 d-flex align-items-center gap-4 flex-wrap">
        <div class="avatar avatar-xl flex-shrink-0">
          <span class="avatar-initial rounded-circle bg-label-primary">
            <i class="icon-base ri ri-barcode-line ri-28px"></i>
          </span>
        </div>
        <div class="flex-grow-1">
          <h5 class="mb-1">Referensi Kode Barang</h5>
          <p class="mb-0 text-muted">{{ $sekolah->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $sekolah->id }}
            &middot; acuan barang &amp; harga SSH dari ARKAS (hanya baca)
            @if ($sinkronTerakhir)
              &middot; Data per sinkron terakhir: {{ $sinkronTerakhir->created_at->format('d-m-Y H:i') }}
            @endif
          </p>
        </div>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-body py-3">
        <form method="GET" action="{{ url('/kelola-bos/referensi/barang') }}" class="row g-3 align-items-end">
          @if (request('semua') === '1')
            <input type="hidden" name="semua" value="1">
          @endif
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="tahun" id="rb-tahun" class="form-select">
                <option value="">Semua tahun</option>
                @foreach ($daftarTahun as $th)
                  <option value="{{ $th }}" {{ ($tahunTerpilih ?? null) === $th ? 'selected' : '' }}>{{ $th }}</option>
                @endforeach
              </select>
              <label for="rb-tahun">Tahun</label>
            </div>
          </div>
          <div class="col-6 col-md-2">
            <div class="form-floating form-floating-outline">
              <select name="blok" id="rb-blok" class="form-select">
                <option value="">Semua blok</option>
                @foreach ($daftarBlok as $bl)
                  <option value="{{ $bl }}" {{ request('blok') === $bl ? 'selected' : '' }}>{{ $bl }}</option>
                @endforeach
              </select>
              <label for="rb-blok">Blok Rekening</label>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="form-floating form-floating-outline">
              <select name="rekening" id="rb-rekening" class="form-select">
                <option value="">Semua rekening</option>
                @foreach ($daftarRekening as $rk)
                  <option value="{{ $rk['kode'] }}" {{ request('rekening') === $rk['kode'] ? 'selected' : '' }}>
                    {{ $rk['kode'] }}{{ $rk['nama'] ? ' — ' . $rk['nama'] : '' }}</option>
                @endforeach
              </select>
              <label for="rb-rekening">Kode Rekening</label>
            </div>
          </div>
          <div class="col-6 col-md-3">
            <div class="form-floating form-floating-outline">
              <select name="mode" id="rb-mode" class="form-select">
                <option value="kata-barang" {{ request('mode', 'kata-barang') === 'kata-barang' ? 'selected' : '' }}>
                  Berawalan kata — nama barang</option>
                <option value="substring-barang" {{ request('mode') === 'substring-barang' ? 'selected' : '' }}>
                  Mengandung — nama barang</option>
                <option value="kata-lengkap" {{ request('mode') === 'kata-lengkap' ? 'selected' : '' }}>
                  Berawalan kata — nama lengkap</option>
                <option value="substring-lengkap" {{ request('mode') === 'substring-lengkap' ? 'selected' : '' }}>
                  Mengandung — nama lengkap</option>
              </select>
              <label for="rb-mode">Cara Cari Nama</label>
            </div>
          </div>
          <div class="col-12 col-md-2 d-flex gap-2 flex-wrap">
            <button type="submit" class="btn btn-primary"><i class="icon-base ri ri-filter-3-line me-1"></i>Saring</button>
            <a href="{{ url('/kelola-bos/referensi/barang') }}" class="btn btn-outline-secondary">Atur Ulang</a>
          </div>
          <div class="col-12 col-md-6">
            <div class="form-floating form-floating-outline">
              <input type="text" name="cari" id="rb-cari" class="form-control" value="{{ request('cari') }}"
                placeholder="Nama barang, kode barang, kode rekening…">
              <label for="rb-cari">Pencarian</label>
            </div>
            <div class="form-text">Mengikuti Cara Cari Nama di atas; kode barang &amp; kode rekening selalu
              dicocokkan apa adanya. Sesudah mencari, daftar Kode Rekening menyempit ke rekening yang ada
              hasilnya. Kode khusus per kata: &quot;kata&quot; = kata utuh, kata* = berawalan,
              *kata = berakhiran, *kata* = mengandung, #kata = kecualikan. Kode bisa digabung: printer #tinta, print* #scan*, print*er (satu kata berawalan print berakhiran er).</div>
          </div>
          <div class="col-12 col-md-6">
            <div class="form-floating form-floating-outline">
              <input type="text" name="tanpa" id="rb-tanpa" class="form-control" value="{{ request('tanpa') }}"
                placeholder="Baris yang mengandung kata ini disembunyikan">
              <label for="rb-tanpa">Kecualikan Kata (opsional)</label>
            </div>
            <div class="form-text">Untuk pola "mengandung ini tapi tidak mengandung ini" — pengecualian
              melihat sasaran yang sama dengan Cara Cari Nama.</div>
          </div>
        </form>
      </div>
    </div>

    {{-- Keterangan pembatasan rekening (Fase 1.11) --}}
    @if ($terbatasRekening ?? false)
      <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <span><i class="icon-base ri ri-filter-3-line me-1"></i>Menampilkan barang pada rekening yang dipakai sekolah
          ini.</span>
        <a class="alert-link" href="{{ request()->fullUrlWithQuery(['semua' => '1', 'page' => null]) }}">Tampilkan
          semua rekening</a>
      </div>
    @elseif ($bisaDibatasiRekening ?? false)
      <div class="alert alert-secondary d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <span><i class="icon-base ri ri-filter-off-line me-1"></i>Menampilkan barang semua rekening.</span>
        <a class="alert-link" href="{{ request()->fullUrlWithQuery(['semua' => null, 'page' => null]) }}">Hanya
          rekening yang dipakai sekolah ini</a>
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
                  $url = url('/kelola-bos/referensi/barang') . '?' . http_build_query(request()->except(['page', 'urut', 'dir']) + ['urut' => $kunci, 'dir' => $dirBaru]);
                  return '<a href="' . e($url) . '" class="text-reset text-decoration-none">' . e($label) . $panah . '</a>';
                };
              @endphp
              <th>Kode Kegiatan</th>
              <th>{!! $kepala('nama', 'Nama Barang') !!}</th>
              <th>Kode Rekening</th>
              <th>Satuan</th>
              <th class="text-end">{!! $kepala('harga', 'Harga Acuan') !!}</th>
              <th class="text-end">Batas Bawah – Atas</th>
              <th>Tahun</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($baris as $b)
              <tr>
                <td class="small">
                  @if ($b->kegiatan_kode)
                    <span title="{{ $b->kegiatan_nama }}">{{ $b->kegiatan_kode }}</span>
                    <div class="text-muted">dipakai {{ number_format($b->kegiatan_jumlah, 0, ',', '.') }}&times; di kertas kerja</div>
                  @else
                    <span class="text-muted" title="Belum pernah dipakai di kertas kerja mana pun pada data ini">—</span>
                  @endif
                </td>
                <td>
                  <div>{!! $b->nama_tampil_html !!}</div>
                </td>
                <td>
                  @if ($b->nama_rekening)
                    <span title="{{ $b->nama_rekening }}">{!! $b->rekening_html !!}</span>
                  @else
                    {!! $b->rekening_html !!}
                  @endif
                  @if (!($b->rekening_ada ?? true))
                    <div><span class="badge bg-label-danger"
                        title="Kode rekening ini tidak ada di daftar rekening ARKAS tahun {{ $b->tahun }}. Barang tetap bisa dianggarkan: masukkan namanya di ARKAS di bawah rekening pengganti yang sesuai.">Tidak
                        ada di ARKAS</span></div>
                  @endif
                </td>
                <td>{{ $b->satuan ?? '-' }}</td>
                <td class="text-end fw-semibold">{{ $b->harga_barang !== null ? number_format($b->harga_barang, 0, ',', '.') : '-' }}</td>
                <td class="text-end text-muted small">
                  {{ $b->batas_bawah !== null ? number_format($b->batas_bawah, 0, ',', '.') : '–' }}
                  –
                  {{ $b->batas_atas !== null ? number_format($b->batas_atas, 0, ',', '.') : '–' }}
                </td>
                <td>{{ $b->tahun }}</td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="text-center text-muted py-4">Tidak ada barang yang cocok dengan saringan ini.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-muted small">Menampilkan {{ $baris->count() }} dari {{ number_format($baris->total(), 0, ',', '.') }} barang</span>
        {{ $baris->links('pagination::bootstrap-5') }}
      </div>
    </div>

  @endif

@endsection
