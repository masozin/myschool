@extends('layouts/layoutMaster')

@section('title', 'Surat Keterangan Lulus (SKL)')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])
@endsection

@section('page-style')
  <style>
    /* Tabel biasa tanpa DataTables (keputusan pemilik
       2026-12-13): semua siswa kelas akhir tampil sekaligus,
       pencarian + saringan status menyaring di browser.
       Kolom centang, No & Nama Siswa dibekukan seperti Leger
       agar tetap terlihat saat tabel digeser mendatar. */
    .skl-scroll .kolom-centang { position: sticky; left: 0; z-index: 2; width: 2.75rem; min-width: 2.75rem; max-width: 2.75rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); }
    .skl-scroll .kolom-no { position: sticky; left: 2.75rem; z-index: 2; width: 3rem; min-width: 3rem; max-width: 3rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); }
    .skl-scroll .kolom-nama { position: sticky; left: 5.75rem; z-index: 2; min-width: 13rem; background-color: var(--bs-card-bg, var(--bs-body-bg)); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .skl-scroll thead .kolom-centang, .skl-scroll thead .kolom-no, .skl-scroll thead .kolom-nama { z-index: 3; }
  </style>
@endsection

@section('content')

  @if ((int) session('semester_id') !== (int) $semester->id)
    <div class="alert alert-info">
      <i class="icon-base ri ri-information-line me-1"></i>
      Anda login pada semester <strong>{{ $namaSemester }}</strong>. Dokumen kelulusan selalu milik semester
      <strong>Genap</strong>, jadi yang ditampilkan di sini adalah data
      <strong>{{ $semester->tahun_pelajaran }} — {{ $semester->semester }}</strong>.
    </div>
  @endif

  @if ($terkunci ?? false)
    <div class="alert alert-danger d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><i class="icon-base ri ri-lock-line me-1"></i>
        <strong>Angkatan terkunci.</strong> Musim kelulusan berikutnya telah dimulai — angkatan ini hanya dapat
        dilihat dan dicetak, tidak dapat diubah atau dihapus.</span>
      @if (auth()->user()->hasRole('Admin'))
        <form method="POST" action="{{ route('skl.kunci') }}" class="m-0">
          @csrf
          <input type="hidden" name="aksi" value="buka">
          <button type="submit" class="btn btn-sm btn-danger">Buka Kunci</button>
        </form>
      @endif
    </div>
  @elseif (($terkunciOtomatis ?? false) && ($kunciDibuka ?? false))
    <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><i class="icon-base ri ri-lock-unlock-line me-1"></i>
        Kunci otomatis angkatan ini sedang <strong>dibuka manual oleh Admin</strong> — perubahan kembali diizinkan.</span>
      @if (auth()->user()->hasRole('Admin'))
        <form method="POST" action="{{ route('skl.kunci') }}" class="m-0">
          @csrf
          <input type="hidden" name="aksi" value="tutup">
          <button type="submit" class="btn btn-sm btn-warning">Terapkan Kunci Lagi</button>
        </form>
      @endif
    </div>
  @endif

  @if (!$konfigurasi && auth()->user()->hasAnyRole(['Admin', 'Kepala Sekolah']))
    <div class="alert alert-info d-flex gap-2 py-2 mb-4">
      <i class="icon-base ri ri-information-line"></i>
      <span>Konfigurasi SKL sekolah ini (mode input nilai) <strong>belum diatur oleh Operator Sekolah</strong>.
        Daftar di bawah ditampilkan untuk pemantauan — dokumen SKL baru dapat dibuat setelah konfigurasi diatur.</span>
    </div>
  @endif

  {{-- ── Info Header ──────────────────────────────────────────────────────── --}}
  <div class="row mb-4 g-4">
    <div class="col-12 col-md-7">
      <div class="card h-100">
        <div class="card-body d-flex align-items-center gap-4 py-4">
          <div class="avatar avatar-xl flex-shrink-0">
            <span class="avatar-initial rounded-circle bg-label-success">
              <i class="icon-base ri ri-file-text-line ri-28px"></i>
            </span>
          </div>
          <div>
            <h4 class="mb-1">Surat Keterangan Lulus (SKL)</h4>
            <div class="d-flex gap-4 flex-wrap">
              <span class="text-muted">
                <i class="icon-base ri ri-calendar-line me-1"></i>
                {{ $semester->tahun_pelajaran ?? '-' }}
              </span>
              <span class="text-muted">
                <i class="icon-base ri ri-group-line me-1"></i>
                {{ $daftarSiswa->count() }} Siswa Kelas Akhir (Tingkat {{ $tingkatAkhir }})
              </span>
              <span class="text-muted">
                <i class="icon-base ri ri-school-line me-1"></i>
                {{ $sekolah->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $sekolahId }}
              </span>
              <span class="text-muted">
                <i class="icon-base ri ri-equalizer-line me-1"></i>
                Mode input:
                {{ $konfigurasi
                  ? ($konfigurasi->mode_input === 'manual'
                      ? 'Manual (per komponen)'
                      : 'Jadi (nilai akhir langsung)')
                  : 'belum diatur Operator' }}
              </span>
              @if ($konfigurasi?->tempat_terbit ?? 'Tempat terbit belum diatur')
                <span class="text-muted">
                  <i class="icon-base ri ri-map-pin-line me-1"></i>
                  {{ $konfigurasi?->lokasiTanggalTerbit() ?? 'Lokasi, tanggal terbit belum diatur' }}
                </span>
              @endif
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- Statistik Status --}}
    <div class="col-12 col-md-5">
      <div class="card h-100">
        <div class="card-body py-4">
          <h6 class="mb-3">Rekap Status SKL</h6>
          <div class="d-flex flex-column gap-2">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small">Belum Dibuat</span>
              <span class="badge bg-label-secondary">{{ $statBelum ?? 0 }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small">Draft</span>
              <span class="badge bg-label-info">{{ $statDraft ?? 0 }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small">Pengajuan</span>
              <span class="badge bg-label-warning">{{ $statPengajuan ?? 0 }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small">Disetujui</span>
              <span class="badge bg-label-success">{{ $statDisetujui ?? 0 }}</span>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted small">Ditolak</span>
              <span class="badge bg-label-danger">{{ $statDitolak ?? 0 }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/skl') }}">
          <select name="sekolah_id" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach ($daftarSekolah as $ds)
              <option value="{{ $ds->id }}" {{ $ds->id === $sekolahId ? 'selected' : '' }}>
                {{ $ds->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $ds->id }}</option>
            @endforeach
          </select>
        </form>
        <span class="ms-auto d-flex gap-2">
          <a href="{{ route('skl.komponen.index') }}" class="btn btn-label-secondary btn-sm">
            <i class="icon-base ri ri-scales-3-line me-1"></i>Komponen Nilai
          </a>
          <a href="{{ url('/skl/template') }}" class="btn btn-label-secondary btn-sm">
            <i class="icon-base ri ri-layout-line me-1"></i>Kelola Template Cetak
          </a>
        </span>
      </div>
    </div>
  @endhasanyrole

  {{-- ── Toolbar ──────────────────────────────────────────────────────────── --}}
  <div class="card mb-4">
    <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
      <div class="d-flex gap-2 flex-wrap">
        {{-- Angkatan terkunci: tombol pengubah data disembunyikan --}}
        @unless ($terkunci ?? false)
        @hasanyrole('Operator Sekolah|Guru')
          {{-- Konfigurasi adalah wewenang Operator; Guru cukup menerima pemberitahuan bila belum diatur --}}
          @hasanyrole('Operator Sekolah')
            <a href="{{ route('skl.konfigurasi.edit') }}" class="btn btn-label-secondary btn-sm" title="Konfigurasi SKL">
              <i class="icon-base ri ri-equalizer-line"></i>
            </a>
          @endhasanyrole
          @hasanyrole('Operator Sekolah')
            <a href="{{ route('skl.pengaturan-nomor') }}" class="btn btn-label-info btn-sm">
              <i class="icon-base ri ri-calendar-2-line me-1"></i><span class="d-none d-md-block">Tanggal &amp;
                Penomoran</span>
            </a>
          @endhasanyrole
          <button class="btn btn-label-secondary btn-sm" id="btn-sync-skl" title="Sinkronisasi Data & Bobot">
            <i class="ri ri-refresh-line "></i>
          </button>
          {{-- Tombol Trigger Modal Import (gaya disamakan dengan SKHU) --}}
          <button type="button" class="btn btn-label-secondary btn-sm" data-bs-toggle="modal"
            data-bs-target="#modal-import">
            <i class="icon-base ri ri-upload-2-line me-1"></i><span class="d-none d-md-block">Import Nilai</span>
          </button>
        @endhasanyrole
        @endunless
        {{-- Leger: unduhan bersifat bacaan (bentuk template impor
             berisi nilai), tetap tersedia saat angkatan terkunci --}}
        @hasanyrole('Operator Sekolah|Guru')
          <a href="{{ route('skl.leger.download') }}" class="btn btn-label-success btn-sm">
            <i class="icon-base ri ri-file-excel-2-line me-1"></i><span class="d-none d-md-block">Leger</span>
          </a>
        @endhasanyrole
      </div>
      <div class="d-flex gap-2 flex-wrap align-items-center">
        {{-- PANEL AKSI MASAL (Disembunyikan secara default) --}}
        <div id="bulk-action-container"
          class="d-none bg-label-primary px-3 py-1 rounded d-flex align-items-center gap-2 me-2">
          <span class="text-primary small fw-semibold"><span id="selected-count">0</span> terpilih</span>
          <div class="vr mx-1"></div>

          @unless ($terkunci ?? false)
            @hasanyrole('Operator Sekolah|Guru')
              <button class="btn btn-sm btn-warning btn-bulk" data-action="ajukan" title="Ajukan Masal"><i
                  class="ri ri-send-plane-line"></i></button>
              <button class="btn btn-sm btn-danger btn-bulk" data-action="hapus" title="Hapus Masal"><i
                  class="ri ri-delete-bin-line"></i></button>
            @endhasanyrole

            @hasanyrole('Kepala Sekolah')
              <button class="btn btn-sm btn-success btn-bulk" data-action="setujui" title="Setujui Masal"><i
                  class="ri ri-checkbox-circle-line"></i></button>
              <button class="btn btn-sm btn-danger btn-bulk" data-action="tolak" title="Tolak Masal"><i
                  class="ri ri-close-circle-line"></i></button>
              <button class="btn btn-sm btn-secondary btn-bulk" data-action="batal-setujui" title="Batal Setujui Masal">
                <i class="ri ri-arrow-go-back-line"></i>
              </button>
            @endhasanyrole
          @endunless
          <button class="btn btn-sm btn-info" id="btn-bulk-print" title="Cetak ZIP Masal">
            <i class="ri ri-printer-line"></i>
          </button>
        </div>
        {{-- Pencarian + saringan status menyaring baris yang sudah
             termuat di browser (semua siswa kelas akhir dimuat
             sekali), tanpa memuat ulang halaman --}}
        <input type="search" class="form-control form-control-sm" id="cari-skl"
          placeholder="Cari nama / NISN..." aria-label="Cari nama atau NISN" style="width:14rem">
        {{-- Filter Status --}}
        <select class="form-select form-select-sm" id="filter-status" style="width:auto">
          <option value="">Semua Status</option>
          <option value="belum" {{ request('status') === 'belum' ? 'selected' : '' }}>Belum Dibuat</option>
          <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Draft</option>
          <option value="pengajuan" {{ request('status') === 'pengajuan' ? 'selected' : '' }}>Pengajuan</option>
          <option value="disetujui" {{ request('status') === 'disetujui' ? 'selected' : '' }}>Disetujui</option>
          <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
        </select>
      </div>
    </div>
  </div>

  {{-- ── Tabel Daftar Siswa ───────────────────────────────────────────────── --}}
  <div class="card">
    <div class="card-header border-bottom">
      <h5 class="card-title mb-0">Daftar Siswa Kelas Akhir — SKL</h5>
    </div>
    <div class="table-responsive skl-scroll">
      <table class="table table-bordered table-hover align-middle mb-0 text-nowrap" id="tabel-skl">
        <thead>
          <tr>
            <th class="kolom-centang"><input type="checkbox" class="form-check-input" id="check-all"></th>
            <th class="kolom-no">#</th>
            <th class="kolom-nama">Nama Siswa</th>
            <th>Kelas / Rombel</th>
            <th>Nomor SKL</th>
            <th>Status</th>
            <th>Kelengkapan Nilai</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($daftarSiswa as $item)
            @php
              $siswa = $item['siswa'];
              $skl = $item['skl'];
              $words = explode(' ', $siswa->nama_siswa);
              $initials = strtoupper(substr($words[0], 0, 1) . (count($words) > 1 ? substr(end($words), 0, 1) : ''));
              $avatarColor = $siswa->jenis_kelamin === 'L' ? 'primary' : 'danger';
              $rombel = $siswa->rombelAnggota->last()?->rombel?->nama_rombel ?? '-';
              $statusBaris = $skl?->status ?? 'belum';
              $teksCari = mb_strtolower(trim($siswa->nama_siswa . ' ' . $siswa->nisn . ' ' . $rombel . ' ' . ($skl?->nomor_skl ?? '')));

              // Reset Variabel Kelengkapan Nilai
              $persen = 0;
              $textKelengkapan = '-';

              if ($skl) {
                  if ($skl->mode_input === 'jadi') {
                      // Mode Jadi: Dihitung berdasarkan jumlah MAPEL yang terisi nilai_akhir
                      $totalMapel = $skl->nilais->count();
                      $sudahDiisi = $skl->nilais->whereNotNull('nilai_akhir')->count();

                      $persen = $totalMapel > 0 ? round(($sudahDiisi / $totalMapel) * 100) : 0;
                      $textKelengkapan = $sudahDiisi . '/' . $totalMapel;
                  } else {
                      // Mode Manual: Dihitung berdasarkan jumlah KOTAK INPUT yang terisi nilai
                      $totalInput = 0;
                      $sudahInput = 0;

                      foreach ($skl->nilais as $sklNilai) {
                          foreach ($sklNilai->komponens as $kn) {
                              // Jika komponen memiliki sub-komponen, hitung jumlah sub-komponennya
                              if ($kn->komponen && $kn->komponen->komponenSub->isNotEmpty()) {
                                  foreach ($kn->nilaiKomponenSub as $nsk) {
                                      $totalInput++;
                                      if ($nsk->nilai !== null) {
                                          $sudahInput++;
                                      }
                                  }
                              } else {
                                  // Jika komponen tidak punya sub-komponen, hitung komponen itu sendiri
                                  $totalInput++;
                                  if ($kn->nilai !== null) {
                                      $sudahInput++;
                                  }
                              }
                          }
                      }

                      $persen = $totalInput > 0 ? round(($sudahInput / $totalInput) * 100) : 0;
                      $textKelengkapan = $sudahInput . '/' . $totalInput;
                  }
              }
            @endphp
            <tr class="baris-skl" data-status="{{ $statusBaris }}" data-cari="{{ $teksCari }}">
              <td class="kolom-centang">
                @if ($skl)
                  <input type="checkbox" class="form-check-input check-item" value="{{ $skl->id }}"
                    data-status="{{ $skl->status }}">
                @else
                  <input type="checkbox" class="form-check-input" disabled title="SKL belum dibuat">
                @endif
              </td>
              <td class="kolom-no">{{ $loop->iteration }}</td>
              <td class="kolom-nama">
                <a href="{{ route('siswa.show', $siswa->id) }}" class="text-decoration-none text-reset">
                  <div class="d-flex align-items-center gap-2">
                    <div class="avatar avatar-sm">
                      @if ($siswa->photo)
                        <img src="{{ asset('storage/' . $siswa->photo) }}" class="rounded-circle"
                          style="object-fit:cover;width:32px;height:32px;">
                      @else
                        <span
                          class="avatar-initial rounded-circle bg-label-{{ $avatarColor }}">{{ $initials }}</span>
                      @endif
                    </div>
                    <div>
                      <span class="fw-medium d-block text-heading">{{ $siswa->nama_siswa }}</span>
                      <small class="text-muted">{{ $siswa->nisn }}</small>
                    </div>
                  </div>
                </a>
              </td>
              <td>{{ $rombel }}</td>
              <td>{{ $skl?->nomor_skl ?? '-' }}</td>
              <td>
                @if (!$skl)
                  <span class="badge bg-label-secondary">Belum Dibuat</span>
                @else
                  @php
                    $statusMap = [
                        'draft' => ['info', 'Draft'],
                        'pengajuan' => ['warning', 'Pengajuan'],
                        'disetujui' => ['success', 'Disetujui'],
                        'ditolak' => ['danger', 'Ditolak'],
                    ];
                    [$color, $label] = $statusMap[$skl->status] ?? ['secondary', $skl->status];
                  @endphp
                  <span class="badge bg-label-{{ $color }}">{{ $label }}</span>
                @endif
              </td>
              {{-- Kolom Progress Kelengkapan Nilai yang Baru --}}
              <td style="min-width:130px">
                @if ($skl)
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height:6px">
                      <div class="progress-bar bg-{{ $persen === 100 ? 'success' : 'primary' }}"
                        style="width:{{ $persen }}%"></div>
                    </div>
                    <small class="text-muted">{{ $textKelengkapan }}</small>
                  </div>
                @else
                  <span class="text-muted small">-</span>
                @endif
              </td>
              <td>
                <div class="d-flex gap-1">
                  @if (!$skl)
                    @unless ($terkunci ?? false)
                      @hasanyrole('Operator Sekolah|Guru')
                        <button class="btn btn-sm btn-icon btn-text-primary rounded-pill btn-buat-skl"
                          data-siswa-id="{{ $siswa->id }}" data-nama="{{ $siswa->nama_siswa }}"
                          title="Input Nilai (SKL dibuat otomatis)">
                          <i class="icon-base ri ri-pencil-line icon-18px"></i>
                        </button>
                      @endhasanyrole
                    @endunless
                  @else
                    @hasanyrole('Operator Sekolah|Guru')
                      @if (in_array($skl->status, ['draft', 'ditolak']) && !($terkunci ?? false))
                        <a href="{{ route('skl.nilai.edit', $skl) }}"
                          class="btn btn-sm btn-icon btn-text-primary rounded-pill" title="Input Nilai">
                          <i class="icon-base ri ri-edit-line icon-18px"></i>
                        </a>
                      @endif

                      @if ($skl->status == 'disetujui')
                        <a href="{{ route('skl.preview', $skl->id) }}" target="_blank"
                          class="btn btn-sm btn-icon btn-text-secondary rounded-pill" title="Preview SKL">
                          <i class="ri ri-printer-line text-info icon-18px"></i>
                        </a>

                        {{-- Button Download Langsung --}}
                        <a href="{{ route('skl.download', $skl->id) }}"
                          class="btn btn-sm btn-icon btn-text-primary rounded-pill" title="Unduh PDF">
                          <i class="ri ri-download-2-line text-primary icon-18px"></i>
                        </a>
                      @endif
                    @endhasanyrole

                    <a href="{{ route('skl.show', $skl) }}" class="btn btn-sm btn-icon btn-text-info rounded-pill"
                      title="Lihat Detail">
                      <i class="icon-base ri ri-eye-line icon-18px"></i>
                    </a>

                    {{-- Aksi langsung Kepala Sekolah per baris, tampil
                         mengikuti status baris ini (persetujuan memakai
                         penangan kelas yang sama dengan menu titik tiga) --}}
                    @unless ($terkunci ?? false)
                      @hasanyrole('Kepala Sekolah')
                        @if ($skl->status === 'pengajuan')
                          <button class="btn btn-sm btn-icon btn-text-success rounded-pill btn-setujui"
                            data-id="{{ $skl->id }}" title="Setujui SKL">
                            <i class="icon-base ri ri-check-line icon-18px"></i>
                          </button>
                          <button class="btn btn-sm btn-icon btn-text-danger rounded-pill btn-tolak"
                            data-id="{{ $skl->id }}" title="Tolak SKL">
                            <i class="icon-base ri ri-close-line icon-18px"></i>
                          </button>
                        @elseif ($skl->status === 'disetujui')
                          <button class="btn btn-sm btn-icon btn-text-secondary rounded-pill btn-batal-setujui"
                            data-id="{{ $skl->id }}" title="Batalkan Persetujuan">
                            <i class="icon-base ri ri-arrow-go-back-line icon-18px"></i>
                          </button>
                        @endif
                      @endhasanyrole
                    @endunless

                    {{-- Tombol titik tiga hanya tampil bila menunya benar-benar berisi
                         untuk peran + status baris ini (mis. Admin tidak punya isi sama
                         sekali; SKL disetujui tidak menyisakan aksi bagi Operator/Guru) --}}
                    @php
                      $adaIsiMenu = !($terkunci ?? false)
                        && ((auth()->user()->hasAnyRole(['Operator Sekolah', 'Guru']) && $skl->status !== 'disetujui')
                          || (auth()->user()->hasRole('Kepala Sekolah') && $skl->status === 'pengajuan'));
                    @endphp
                    @if ($adaIsiMenu)
                    <div class="dropdown">
                      <button class="btn btn-sm btn-icon btn-text-secondary rounded-pill" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="icon-base ri ri-more-2-fill icon-18px"></i>
                      </button>
                      <ul class="dropdown-menu dropdown-menu-end">
                        @hasanyrole('Operator Sekolah|Guru')
                          @if ($skl->status !== 'disetujui')
                          <li>
                            <button class="dropdown-item btn-nomor-skl" data-id="{{ $skl->id }}"
                              data-keterangan="{{ $skl->keterangan ?? 'LULUS' }}"
                              data-nomor="{{ $skl->nomor_skl ?? '' }}"
                              data-tanggal="{{ $skl->tanggal_terbit?->format('Y-m-d') ?? '' }}"
                              data-nama="{{ $siswa->nama_siswa }}">
                              <i class="ri ri-hashtag me-2"></i> Input Nomor
                            </button>
                          </li>
                          @endif

                          @if (in_array($skl->status, ['draft', 'ditolak']))
                            <li>
                              <button class="dropdown-item btn-ajukan" data-id="{{ $skl->id }}"
                                data-nama="{{ $siswa->nama_siswa }}">
                                <i class="ri ri-send-plane-line me-2"></i> Ajukan
                              </button>
                            </li>
                          @endif


                          @if ($skl->status !== 'disetujui')
                            <li>
                              <hr class="dropdown-divider">
                            </li>
                            <li>
                              <button class="dropdown-item text-danger btn-hapus" data-id="{{ $skl->id }}"
                                data-nama="{{ $siswa->nama_siswa }}">
                                <i class="ri ri-delete-bin-line me-2"></i> Hapus
                              </button>
                            </li>
                          @endif
                        @endhasanyrole

                        @hasanyrole('Kepala Sekolah')
                          @if ($skl->status === 'pengajuan')
                            <li>
                              <hr class="dropdown-divider">
                            </li>
                            <li>
                              <button class="dropdown-item text-success btn-setujui" data-id="{{ $skl->id }}">
                                <i class="ri ri-checkbox-circle-line me-2"></i> Setujui
                              </button>
                            </li>
                            <li>
                              <button class="dropdown-item text-danger btn-tolak" data-id="{{ $skl->id }}">
                                <i class="ri ri-close-circle-line me-2"></i> Tolak
                              </button>
                            </li>
                          @endif
                        @endhasanyrole
                      </ul>
                    </div>
                    @endif
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
          <tr id="skl-kosong" class="d-none">
            <td colspan="8" class="text-center text-muted py-4" id="skl-kosong-teks">Tidak ada siswa yang cocok.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3 border-top">
      <small class="text-muted" id="skl-jumlah">{{ $daftarSiswa->count() }} dari {{ $daftarSiswa->count() }} siswa</small>
    </div>
  </div>

  {{-- ── Modal Tolak ─────────────────────────────────────────────────────── --}}
  <div class="modal fade" id="modal-tolak" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title"><i class="icon-base ri ri-close-circle-line me-1"></i>Tolak Pengajuan SKL</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="form-label">Catatan / Alasan Penolakan <span class="text-danger">*</span></label>
          <textarea id="catatan-tolak" class="form-control" rows="3" placeholder="Tuliskan alasan penolakan..."></textarea>
          <div id="error-catatan" class="text-danger small mt-1 d-none">Catatan wajib diisi.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-danger" id="btn-konfirm-tolak">
            <i class="icon-base ri ri-close-circle-line me-1"></i>Tolak
          </button>
        </div>
      </div>
    </div>
  </div>

  {{-- ── Modal Input Nomor SKL ────────────────────────────────────────────── --}}
  <div class="modal fade" id="modal-nomor-skl" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">
            <i class="icon-base ri ri-hashtag me-1"></i>Input Nomor &amp; Keterangan SKL
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small mb-3" id="nomor-skl-nama-siswa"></p>

          <div class="mb-3">
            <label class="form-label fw-semibold">Nomor SKL</label>
            <input type="text" id="input-nomor-skl" class="form-control" placeholder="Contoh: SKL/001/JUNI/2025">
            <div class="form-text">Isi nomor secara manual. Penomoran massal berpola tersedia di halaman
              Tanggal &amp; Penomoran.
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Keterangan Kelulusan</label>
            <select id="input-keterangan-skl" class="form-select">
              <option value="LULUS">LULUS</option>
              <option value="TIDAK LULUS">TIDAK LULUS</option>
            </select>
            <div class="form-text">Putusan rapat kelulusan siswa ini — tercetak sebagai putusan di tengah SKL.</div>
          </div>

          <div class="form-text">
            Tanggal terbit mengikuti konfigurasi angkatan
            ({{ $konfigurasi?->tanggal_terbit?->translatedFormat('d F Y') ?? 'belum diatur' }}) —
            ubah di halaman Tanggal &amp; Penomoran.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="btn-simpan-nomor">
            <i class="icon-base ri ri-save-line me-1"></i>Simpan
          </button>
        </div>
      </div>
    </div>
  </div>

  {{-- ── Modal Import SKL ────────────────────────────────────────────── --}}
  <div class="modal fade" id="modal-import" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">

        <div class="modal-header">
          <h5 class="modal-title"><i class="icon-base ri ri-upload-2-line me-1"></i>Import Nilai SKL</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">

          <div class="alert alert-info d-flex gap-2 py-2 mb-4">
            <i class="icon-base ri ri-information-line mt-1 flex-shrink-0"></i>
            <div class="small">
              <strong>Cara import:</strong><br>
              Download template → isi kolom nilai dan nomor surat → upload kembali.<br>
              Kolom <em>No, Nama Siswa, NISN, tidak perlu diubah (terkunci).<br>
                Nilai kosong tidak menghapus data lama. Jika sudah ada data SKL, nilai <strong>ditimpa</strong>.<br>
                Pastikan Anda menggunakan template Excel terbaru yang diunduh dari sistem agar format kolom sesuai dengan
                mata pelajaran.
            </div>
          </div>

          {{-- Download Template --}}
          <div class="mb-6">
            <button type="button" class="btn btn-outline-success btn-sm" id="btn-download-template">
              <i class="icon-base ri ri-download-2-line me-1"></i>Download Template
            </button>
          </div>

          {{-- Upload --}}
          <div class="mb-3">
            <div class="upload-area-import" id="upload-area-import">
              <input type="file" id="import-file-excel" accept=".xlsx,.xls" class="d-none">
              <div id="import-placeholder" class="text-center py-3">
                <i class="icon-base ri ri-file-excel-2-line ri-28px text-success mb-1"></i>
                <p class="mb-0 small fw-semibold">Klik atau drag file ke sini</p>
                <small class="text-muted">.xlsx / .xls — Maks. 10 MB</small>
              </div>
              <div id="import-preview" class="d-none d-flex align-items-center gap-3 py-2 px-3">
                <i class="icon-base ri ri-file-excel-2-line ri-24px text-success flex-shrink-0"></i>
                <div class="flex-grow-1 overflow-hidden">
                  <div id="import-filename" class="fw-semibold text-truncate"></div>
                  <small id="import-filesize" class="text-muted"></small>
                </div>
                <button type="button" class="btn btn-sm btn-icon btn-text-danger flex-shrink-0" id="btn-hapus-import">
                  <i class="icon-base ri ri-close-line"></i>
                </button>
              </div>
            </div>
          </div>

          {{-- Panel hasil --}}
          <div id="import-hasil" class="d-none">
            <hr>
            <div id="import-sukses" class="d-none">
              <div class="alert alert-success py-2">
                <i class="icon-base ri ri-checkbox-circle-line me-1"></i>
                <span id="import-sukses-msg"></span>
              </div>
            </div>
            <div id="import-error" class="d-none">
              <div class="alert alert-danger py-2">
                <i class="icon-base ri ri-error-warning-line me-1"></i>
                <span id="import-error-msg"></span>
              </div>
              <div class="table-responsive" style="max-height: 200px; overflow-y: auto;">
                <table class="table table-sm table-bordered mb-0">
                  <thead class="table-danger sticky-top">
                    <tr>
                      <th width="55">Baris</th>
                      <th width="120">Kolom</th>
                      <th width="100">Nilai</th>
                      <th>Pesan</th>
                    </tr>
                  </thead>
                  <tbody id="import-tbody-error"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="button" class="btn btn-primary" id="btn-proses-import" disabled>
            <i class="icon-base ri ri-upload-2-line me-1"></i>Proses Import
          </button>
        </div>

      </div>
    </div>
  </div>

  <style>
    .upload-area-import {
      border: 2px dashed #cbd5e1;
      border-radius: .6rem;
      cursor: pointer;
      transition: border-color .2s, background .2s;
    }

    .upload-area-import:hover,
    .upload-area-import.dragover {
      border-color: var(--bs-primary);
      background: rgba(var(--bs-primary-rgb), .04);
    }
  </style>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const csrf = document.querySelector('meta[name="csrf-token"]').content;

      // ── Logika Checkbox All & Item ─────────────────────────────────────────────────────────────
      const checkAll = document.getElementById('check-all');
      const bulkContainer = document.getElementById('bulk-action-container');
      const selectedCount = document.getElementById('selected-count');

      function checkItemTerlihat() {
        return Array.from(document.querySelectorAll('.baris-skl:not(.d-none) .check-item'));
      }

      function getSelectedIds() {
        return checkItemTerlihat().filter(cb => cb.checked).map(cb => cb.value);
      }

      function toggleBulkPanel() {
        const ids = getSelectedIds();
        const total = checkItemTerlihat().length;

        if (checkAll) {
          checkAll.checked = ids.length > 0 && ids.length === total;
          checkAll.indeterminate = ids.length > 0 && ids.length < total;
        }

        if (ids.length > 0) {
          bulkContainer.classList.remove('d-none');
          selectedCount.textContent = ids.length;
        } else {
          bulkContainer.classList.add('d-none');
        }

        // Tombol Kepala Sekolah mengikuti status pilihan: hanya
        // yang relevan yang tampil — Setujui/Tolak untuk baris
        // berstatus pengajuan, Batal Setujui untuk yang disetujui
        const statusTerpilih = checkItemTerlihat().filter(cb => cb.checked)
          .map(cb => cb.dataset.status);
        const adaPengajuan = statusTerpilih.includes('pengajuan');
        const adaDisetujui = statusTerpilih.includes('disetujui');
        document.querySelectorAll('.btn-bulk[data-action="setujui"], .btn-bulk[data-action="tolak"]')
          .forEach(b => b.style.display = adaPengajuan ? '' : 'none');
        document.querySelectorAll('.btn-bulk[data-action="batal-setujui"]')
          .forEach(b => b.style.display = adaDisetujui ? '' : 'none');
      }

      if (checkAll) {
        checkAll.addEventListener('change', function() {
          checkItemTerlihat().forEach(cb => {
            cb.checked = this.checked;
          });
          toggleBulkPanel();
        });
      }

      document.getElementById('tabel-skl').addEventListener('change', function(e) {
        if (e.target.classList.contains('check-item')) {
          toggleBulkPanel();
        }
      });

      // ── Pencarian + saringan status di browser ─────────────────────────────
      // Seluruh siswa kelas akhir sudah termuat sekali (urutan dari
      // server: nomor SKL bagi yang sudah bernomor, lalu nama);
      // mencari/menyaring hanya menyembunyikan baris, tanpa
      // permintaan server. Nilai awal saringan status mengikuti
      // alamat (?status=...) dan alamat disamakan lagi setiap
      // saringan berubah agar muat ulang manual tetap sama.
      const inputCariSkl = document.getElementById('cari-skl');
      const selectStatusSkl = document.getElementById('filter-status');

      function saringSkl() {
        const kata = (inputCariSkl?.value ?? '').trim().toLowerCase();
        const status = selectStatusSkl?.value ?? '';
        let tampil = 0;
        document.querySelectorAll('.baris-skl').forEach(function(baris) {
          const cocokStatus = !status || baris.dataset.status === status;
          const cocokCari = !kata || (baris.dataset.cari || '').includes(kata);
          const cocok = cocokStatus && cocokCari;
          baris.classList.toggle('d-none', !cocok);
          if (cocok) {
            tampil++;
            baris.querySelector('.kolom-no').textContent = tampil;
          }
        });
        const totalSkl = document.querySelectorAll('.baris-skl').length;
        const barisKosong = document.getElementById('skl-kosong');
        barisKosong.classList.toggle('d-none', tampil > 0);
        if (tampil === 0) {
          document.getElementById('skl-kosong-teks').textContent =
            'Tidak ada siswa' +
            (status ? ' berstatus ' + selectStatusSkl.options[selectStatusSkl.selectedIndex].text : '') +
            (kata ? ' untuk pencarian "' + inputCariSkl.value.trim() + '"' : '') + '.';
        }
        document.getElementById('skl-jumlah').textContent =
          tampil + ' dari ' + totalSkl + ' siswa';
        toggleBulkPanel();
      }

      inputCariSkl?.addEventListener('input', saringSkl);
      selectStatusSkl?.addEventListener('change', function() {
        const url = new URL(window.location.href);
        if (this.value) url.searchParams.set('status', this.value);
        else url.searchParams.delete('status');
        history.replaceState(null, '', url);
        saringSkl();
      });
      saringSkl();

      // 3. Eksekusi Aksi Masal
      document.querySelectorAll('.btn-bulk').forEach(btn => {
        btn.addEventListener('click', async function() {
          const action = this.dataset.action;
          const ids = getSelectedIds();
          if (ids.length === 0) return;

          let payload = {
            ids: ids
          };
          let url = `/skl/bulk/${action}`;
          let konfirmText = `Anda akan memproses ${ids.length} data SKL secara masal.`;

          // Khusus tolak butuh input catatan
          if (action === 'tolak') {
            const {
              value: catatan,
              isConfirmed
            } = await Swal.fire({
              title: 'Tolak Masal SKL',
              input: 'textarea',
              inputLabel: 'Alasan Penolakan',
              inputPlaceholder: 'Masukkan catatan untuk semua siswa...',
              showCancelButton: true,
              confirmButtonColor: '#dc3545',
              inputValidator: (value) => value ? null : 'Catatan wajib diisi!'
            });
            if (!isConfirmed) return;
            payload.catatan = catatan;
          } else {
            // Konfirmasi standar untuk Ajukan, Setujui, Hapus
            const isDanger = action === 'hapus';
            const konfirm = await Swal.fire({
              title: action.toUpperCase() + ' MASAL?',
              text: konfirmText,
              icon: isDanger ? 'warning' : 'question',
              showCancelButton: true,
              confirmButtonColor: isDanger ? '#dc3545' : '#0d6efd',
              confirmButtonText: 'Ya, Proses Masal'
            });
            if (!konfirm.isConfirmed) return;
          }

          Swal.fire({
            title: 'Memproses...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
          });

          try {
            const method = action === 'hapus' ? 'DELETE' : 'POST';
            const res = await apiFetch(url, payload, method);
            const data = await res.json();

            if (res.ok) {
              Swal.fire('Selesai', data.message, 'success').then(() => location.reload());
            } else {
              Swal.fire('Gagal', data.message, 'error');
            }
          } catch (err) {
            Swal.fire('Error Sistem', err.message, 'error');
          }
        });
      });

      // ── Cetak ZIP Masal ─────────────────────────────────────────────────────
      // Tombol ini sebelumnya tidak punya penangan klik sama sekali,
      // padahal endpoint skl.bulk.cetak sudah ada. ZIP hanya memuat
      // SKL yang dicentang; cakupannya dibatasi lagi di server
      // (sekolah konteks, dan untuk Guru hanya rombel walinya).
      document.getElementById('btn-bulk-print')?.addEventListener('click', async function() {
        const ids = getSelectedIds();
        if (ids.length === 0) return;

        const konfirm = await Swal.fire({
          icon: 'question',
          title: 'Cetak ZIP Masal?',
          text: ids.length + ' SKL terpilih akan diunduh sebagai satu berkas ZIP berisi PDF per siswa.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Unduh ZIP',
          cancelButtonText: 'Batal'
        });
        if (!konfirm.isConfirmed) return;

        const tombol = this;
        const ikonAsli = tombol.innerHTML;
        tombol.disabled = true;
        tombol.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
          const res = await fetch('{{ route('skl.bulk.cetak') }}?ids=' + ids.join(','), {
            headers: {
              'Accept': 'application/zip, application/json'
            }
          });

          if (!res.ok) {
            let pesan = 'Server menjawab ' + res.status + '.';
            if (res.status === 419) {
              pesan = 'Sesi telah berakhir. Muat ulang halaman lalu coba lagi.';
            } else if (res.status === 403) {
              pesan = 'Anda tidak berwenang mengunduh SKL terpilih.';
            } else {
              try {
                const data = await res.json();
                if (data.message) pesan = data.message;
              } catch (e) {
                // Badan jawaban bukan JSON; pesan status di atas dipakai.
              }
            }
            Swal.fire({
              icon: 'error',
              title: 'ZIP Belum Bisa Dibuat',
              text: pesan
            });
            return;
          }

          const blob = await res.blob();
          let namaBerkas = 'BULK_SKL.zip';
          const disposisi = res.headers.get('Content-Disposition') || '';
          const cocokNama = disposisi.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
          if (cocokNama) namaBerkas = decodeURIComponent(cocokNama[1]);

          const urlUnduh = URL.createObjectURL(blob);
          const tautan = document.createElement('a');
          tautan.href = urlUnduh;
          tautan.download = namaBerkas;
          document.body.appendChild(tautan);
          tautan.click();
          tautan.remove();
          setTimeout(() => URL.revokeObjectURL(urlUnduh), 1000);

          Swal.fire({
            icon: 'success',
            title: 'ZIP Diunduh',
            text: ids.length + ' SKL sudah dikemas dalam ' + namaBerkas + '.'
          });
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: 'Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.'
          });
        } finally {
          tombol.disabled = false;
          tombol.innerHTML = ikonAsli;
        }
      });

      // ── Helper fetch ──────────────────────────────────────────────────────────
      async function apiFetch(url, body = null, method = 'POST') {
        return fetch(url, {
          method,
          headers: {
            'X-CSRF-TOKEN': csrf,
            'Accept': 'application/json',
            'Content-Type': 'application/json',
          },
          body: body ? JSON.stringify(body) : null,
        });
      }

      // ── Input nilai siswa yang belum punya SKL ─────────────────────────
      // Seperti SKHU: satu klik langsung membuka form nilai; baris SKL
      // beserta struktur nilainya dibuat otomatis oleh endpoint store.
      document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-buat-skl');
        if (!btn || btn.disabled) return;

        btn.disabled = true;
        const ikonAsli = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

        try {
          const res = await apiFetch('{{ route('skl.store') }}', {
            siswa_id: btn.dataset.siswaId
          });
          const data = await res.json();

          if (res.ok && data.edit_url) {
            window.location = data.edit_url;
            return;
          }

          Swal.fire({
            icon: 'error',
            title: 'Belum Bisa Dibuat',
            text: data.message ?? 'Terjadi kesalahan.'
          });
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: 'Tidak dapat menghubungi server.'
          });
        }

        btn.disabled = false;
        btn.innerHTML = ikonAsli;
      });

      // ── Modal Nomor SKL ───────────────────────────────────────────────────────
      let nomorSklId = null;
      const modalNomor = new bootstrap.Modal(document.getElementById('modal-nomor-skl'));
      const inputNomor = document.getElementById('input-nomor-skl');

      document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-nomor-skl');
        if (!btn) return;
        nomorSklId = btn.dataset.id;
        inputNomor.value = btn.dataset.nomor || '';
        document.getElementById('input-keterangan-skl').value = btn.dataset.keterangan || 'LULUS';
        document.getElementById('nomor-skl-nama-siswa').textContent = 'Siswa: ' + btn.dataset.nama;
        modalNomor.show();
      });

      // Simpan nomor SKL
      document.getElementById('btn-simpan-nomor')?.addEventListener('click', async function() {
        if (!nomorSklId) return;
        this.disabled = true;
        const res = await apiFetch(`/skl/${nomorSklId}/nomor`, {
          nomor_skl: inputNomor.value,
          keterangan: document.getElementById('input-keterangan-skl').value,
        }, 'PUT');
        const data = await res.json();
        this.disabled = false;

        if (res.ok) {
          modalNomor.hide();
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message
          });
        }
      });

      // ── Ajukan ────────────────────────────────────────────────────────────────
      document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-ajukan');
        if (!btn) return;
        const konfirm = await Swal.fire({
          icon: 'question',
          title: 'Ajukan SKL?',
          text: `SKL ${btn.dataset.nama} akan diajukan untuk persetujuan.`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Ajukan',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-warning me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
        });
        if (!konfirm.isConfirmed) return;

        const res = await apiFetch(`/skl/${btn.dataset.id}/ajukan`);
        const data = await res.json();
        if (res.ok) {
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message ?? data.errors?.nilai ?? 'Terjadi kesalahan.'
          });
        }
      });

      // ── Setujui ───────────────────────────────────────────────────────────────
      document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-setujui');
        if (!btn) return;
        const konfirm = await Swal.fire({
          icon: 'question',
          title: 'Setujui SKL?',
          showCancelButton: true,
          confirmButtonText: 'Ya, Setujui',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-success me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
        });
        if (!konfirm.isConfirmed) return;

        const res = await apiFetch(`/skl/${btn.dataset.id}/setujui`);
        const data = await res.json();
        if (res.ok) {
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message
          });
        }
      });

      // ── Batal Setujui (per baris, Kepala Sekolah) ──────────────────────────
      // Memakai endpoint masal yang sama dengan satu id
      document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-batal-setujui');
        if (!btn) return;

        const konfirm = await Swal.fire({
          icon: 'question',
          title: 'Batalkan Persetujuan?',
          text: 'SKL akan kembali ke status pengajuan.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Batalkan',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-secondary me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false
        });
        if (!konfirm.isConfirmed) return;

        const res = await apiFetch('/skl/bulk/batal-setujui', {
          ids: [btn.dataset.id]
        });
        const data = await res.json();
        if (res.ok) {
          Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message
          });
        }
      });

      // ── Tolak ─────────────────────────────────────────────────────────────────
      let tolakId = null;
      const modalTolak = new bootstrap.Modal(document.getElementById('modal-tolak'));
      const inputCatatan = document.getElementById('catatan-tolak');
      const errorCatatan = document.getElementById('error-catatan');

      document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-tolak');
        if (!btn) return;
        tolakId = btn.dataset.id;
        inputCatatan.value = '';
        errorCatatan.classList.add('d-none');
        modalTolak.show();
      });

      document.getElementById('btn-konfirm-tolak')?.addEventListener('click', async function() {
        const catatan = inputCatatan.value.trim();
        if (!catatan) {
          errorCatatan.classList.remove('d-none');
          return;
        }
        errorCatatan.classList.add('d-none');
        this.disabled = true;

        const res = await apiFetch(`/skl/${tolakId}/tolak`, {
          catatan
        });
        const data = await res.json();
        this.disabled = false;

        if (res.ok) {
          modalTolak.hide();
          Swal.fire({
            icon: 'success',
            title: 'Ditolak',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message
          });
        }
      });

      // ── Hapus ─────────────────────────────────────────────────────────────────
      document.addEventListener('click', async function(e) {
        const btn = e.target.closest('.btn-hapus');
        if (!btn) return;
        const konfirm = await Swal.fire({
          icon: 'warning',
          title: 'Hapus Data SKL?',
          text: `Data SKL ${btn.dataset.nama} akan dihapus permanen.`,
          showCancelButton: true,
          confirmButtonText: 'Ya, Hapus',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-danger me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
        });
        if (!konfirm.isConfirmed) return;

        const res = await fetch(`/skl/${btn.dataset.id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': csrf,
            'Accept': 'application/json'
          },
        });
        const data = await res.json();
        if (res.ok) {
          Swal.fire({
            icon: 'success',
            title: 'Dihapus',
            text: data.message,
            timer: 2000,
            showConfirmButton: false
          });
          setTimeout(() => location.reload(), 2100);
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: data.message
          });
        }
      });

      document.addEventListener('click', function(e) {
        const btn = e.target.closest('#btn-sync-skl')
        if (!btn) return;
        Swal.fire({
          title: 'Sinkronisasi SKL?',
          text: "Sistem akan menyesuaikan mata pelajaran baru/terhapus dan menghitung ulang seluruh nilai siswa berdasarkan bobot terbaru.",
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#3085d6',
          cancelButtonColor: '#d33',
          confirmButtonText: 'Ya, Sinkronkan!',
          showLoaderOnConfirm: true,
          preConfirm: async () => { // WAJIB tambah async di sini karena ada await di dalam
            try {
              const response = await fetch("{{ route('skl.sync') }}", {
                method: 'POST',
                headers: {
                  'Content-Type': 'application/json',
                  'X-CSRF-TOKEN': "{{ csrf_token() }}"
                }
              });

              // Jika HTTP status bukan 200-299
              if (!response.ok) {
                const errorData = await response.json();
                throw new Error(errorData.message || 'Terjadi kesalahan sistem');
              }

              return await response.json(); // Mengembalikan data sukses
            } catch (error) {
              Swal.showValidationMessage(`Gagal: ${escHtml(error.message)}`);
            }
          },
          allowOutsideClick: () => !Swal.isLoading()
        }).then((result) => {
          if (result.isConfirmed && result.value) {
            Swal.fire('Berhasil!', result.value.message || 'Data berhasil disinkronkan', 'success')
              .then(() => {
                window.location.reload();
              });
          }
        });
      });

      // Reset modal import saat ditutup
      document.getElementById('modal-import')?.addEventListener('hidden.bs.modal', () => {
        document.getElementById('import-file-excel').value = '';
        document.getElementById('import-placeholder').classList.remove('d-none');
        document.getElementById('import-preview').classList.add('d-none');
        document.getElementById('import-hasil').classList.add('d-none');
        document.getElementById('import-sukses').classList.add('d-none');
        document.getElementById('import-error').classList.add('d-none');
        document.getElementById('btn-proses-import').disabled = true;
      });

      // Download Template
      document.getElementById('btn-download-template')?.addEventListener('click', async function() {
        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>';
        try {
          const res = await fetch('/skl/template/download', {
            headers: {
              'X-CSRF-TOKEN': csrf
            }
          });
          if (!res.ok) {
            const data = await res.json().catch(() => ({}));
            throw new Error(data.message ?? 'Gagal generate template.');
          }
          const blob = await res.blob();
          const url = URL.createObjectURL(blob);
          const a = document.createElement('a');
          const cd = res.headers.get('Content-Disposition') ?? '';
          const filename = cd.match(/filename="?([^"]+)"?/)?.[1] ?? 'template-skhu.xlsx';
          a.href = url;
          a.download = filename;
          a.click();
          URL.revokeObjectURL(url);
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: err.message
          });
        } finally {
          this.disabled = false;
          this.innerHTML = '<i class="icon-base ri ri-download-2-line me-1"></i>Download Template';
        }
      });

      // Upload area
      const uploadArea = document.getElementById('upload-area-import');
      const fileInput = document.getElementById('import-file-excel');
      const placeholder = document.getElementById('import-placeholder');
      const preview = document.getElementById('import-preview');
      const btnHapus = document.getElementById('btn-hapus-import');
      const btnProses = document.getElementById('btn-proses-import');

      uploadArea?.addEventListener('click', e => {
        if (!e.target.closest('#btn-hapus-import')) fileInput.click();
      });
      uploadArea?.addEventListener('dragover', e => {
        e.preventDefault();
        uploadArea.classList.add('dragover');
      });
      uploadArea?.addEventListener('dragleave', () => uploadArea.classList.remove('dragover'));
      uploadArea?.addEventListener('drop', e => {
        e.preventDefault();
        uploadArea.classList.remove('dragover');
        if (e.dataTransfer.files.length) setFile(e.dataTransfer.files[0]);
      });
      fileInput?.addEventListener('change', () => {
        if (fileInput.files.length) setFile(fileInput.files[0]);
      });
      btnHapus?.addEventListener('click', () => {
        fileInput.value = '';
        placeholder.classList.remove('d-none');
        preview.classList.add('d-none');
        btnProses.disabled = true;
      });

      function setFile(file) {
        document.getElementById('import-filename').textContent = file.name;
        document.getElementById('import-filesize').textContent = (file.size / 1024).toFixed(1) + ' KB';
        placeholder.classList.add('d-none');
        preview.classList.remove('d-none');
        btnProses.disabled = false;
        document.getElementById('import-hasil').classList.add('d-none');
        document.getElementById('import-sukses').classList.add('d-none');
        document.getElementById('import-error').classList.add('d-none');
      }

      // Proses Import
      btnProses?.addEventListener('click', async function() {
        if (!fileInput.files.length) return;

        const konfirm = await Swal.fire({
          icon: 'question',
          title: 'Mulai Import?',
          text: 'Sistem akan memvalidasi seluruh data terlebih dahulu. Jika ada error, tidak ada yang disimpan.',
          showCancelButton: true,
          confirmButtonText: 'Ya, Import',
          cancelButtonText: 'Batal',
          customClass: {
            confirmButton: 'btn btn-primary me-3',
            cancelButton: 'btn btn-outline-secondary'
          },
          buttonsStyling: false,
        });
        if (!konfirm.isConfirmed) return;

        this.disabled = true;
        this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses...';

        const formData = new FormData();
        formData.append('file_excel', fileInput.files[0]);
        formData.append('_token', csrf);

        try {
          const res = await fetch('/skl/import', {
            method: 'POST',
            body: formData
          });
          const data = await res.json();

          document.getElementById('import-hasil').classList.remove('d-none');
          document.getElementById('import-sukses').classList.add('d-none');
          document.getElementById('import-error').classList.add('d-none');

          if (res.ok) {
            document.getElementById('import-sukses').classList.remove('d-none');
            document.getElementById('import-sukses-msg').textContent = data.message;
            setTimeout(() => location.reload(), 2500);
          } else {
            document.getElementById('import-error').classList.remove('d-none');
            document.getElementById('import-error-msg').textContent = data.message;
            document.getElementById('import-tbody-error').innerHTML = (data.errors ?? []).map(e => `
          <tr>
            <td class="text-center">${escHtml(e.baris)}</td>
            <td>${escHtml(e.kolom)}</td>
            <td><code>${escHtml(e.nilai)}</code></td>
            <td class="text-danger small">${escHtml(e.pesan)}</td>
          </tr>
        `).join('');
          }
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: 'Gagal menghubungi server: ' + err.message
          });
        } finally {
          this.disabled = false;
          this.innerHTML = '<i class="icon-base ri ri-upload-2-line me-1"></i>Proses Import';
        }
      });

    });
  </script>
@endsection
