@extends('layouts/layoutMaster')

@section('title', 'Pantauan Anak')

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-parent-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Pantauan Anak</h4>
        <small class="text-body-secondary">{{ $labelSemester }}</small>
        <div class="small text-body-secondary">
          Poin prestasi dan poin pelanggaran anak Anda, dihitung terpisah.
          Catatan baru tampil sesudah 1 hari, memberi waktu guru memeriksa
          dan memperbaikinya lebih dulu.
        </div>
      </div>
      <a class="btn btn-outline-secondary" href="{{ route('pantau-anak.ganti-sandi') }}">
        <i class="icon-base ri ri-lock-line me-1"></i>Ganti Kata Sandi
      </a>
    </div>
  </div>

  @if (session('success'))
    <div class="alert alert-success" role="alert">
      <i class="icon-base ri ri-checkbox-circle-line me-1"></i>
      {{ session('success') }}
    </div>
  @endif

  <div class="card mb-4">
    <div class="card-body">
      <form method="GET" action="{{ route('pantau-anak.index') }}" class="row g-3 align-items-end">
        <div class="col-md-6">
          <label class="form-label" for="saring-semester">Semester</label>
          <select class="form-select" name="semester_id" id="saring-semester"
            onchange="this.form.submit()">
            @foreach ($daftarSemester as $s)
              <option value="{{ $s->id }}" @selected($semester && $s->id === $semester->id)>
                Semester {{ $s->semester }} {{ $s->tahun_pelajaran }}
                @if ($s->is_active)
                  (berjalan)
                @endif
              </option>
            @endforeach
          </select>
        </div>
      </form>
    </div>
  </div>

  @if (!$punyaHubungan)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Akun Anda belum terhubung ke anak mana pun. Hubungi operator sekolah
      anak Anda untuk menghubungkannya.
    </div>
  @endif

  @if ($punyaHubungan && count($anak) === 0)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Pantauan poin anak Anda sedang tidak ditampilkan karena fitur poin
      di sekolah anak Anda dimatikan. Hubungi sekolah bila Anda merasa
      ini keliru.
    </div>
  @endif

  @if ($adaYangDisembunyikan && count($anak) > 0)
    <div class="alert alert-info" role="alert">
      <i class="icon-base ri ri-information-line me-1"></i>
      Sebagian anak tidak ditampilkan karena fitur poin di sekolahnya
      sedang dimatikan.
    </div>
  @endif

  @foreach ($anak as $a)
    <div class="card mb-4">
      <div class="card-body">
        <div class="d-flex flex-wrap align-items-start gap-3">
          <div class="flex-grow-1">
            <h5 class="mb-1">{{ $a['nama'] }}</h5>
            <div class="small text-body-secondary">
              {{ $a['nama_sekolah'] }} — Kelas {{ $a['nama_rombel'] }}
              @if ($a['hubungan'])
                — Anda terhubung sebagai {{ $a['hubungan'] }}
              @endif
            </div>
          </div>
          <a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener"
            href="{{ route('pantau-anak.cetak', ['hubunganId' => $a['hubungan_id'], 'semester_id' => $semester?->id]) }}">
            <i class="icon-base ri ri-printer-line me-1"></i>Cetak Riwayat
          </a>
        </div>

        <div class="row g-3 mt-2">
          <div class="col-6">
            <div class="border rounded p-3 text-center">
              <div class="small text-body-secondary">Poin Prestasi</div>
              <div class="fs-3 fw-bold text-success">{{ $a['poin_prestasi'] }}</div>
            </div>
          </div>
          <div class="col-6">
            <div class="border rounded p-3 text-center">
              <div class="small text-body-secondary">Poin Pelanggaran</div>
              <div class="fs-3 fw-bold text-danger">{{ $a['poin_pelanggaran'] }}</div>
            </div>
          </div>
        </div>

        @if ($a['tindak_lanjut'])
          <div class="alert alert-warning mt-3 mb-0" role="alert">
            <i class="icon-base ri ri-alarm-warning-line me-1"></i>
            Poin pelanggaran sudah mencapai batas tindak lanjut:
            <strong>{{ $a['tindak_lanjut']['label'] }}</strong>
            (wali kelas {{ $a['pengaturan']->batas_wali_kelas }} poin,
            guru BK {{ $a['pengaturan']->batas_guru_bk }} poin,
            panggil orang tua {{ $a['pengaturan']->batas_orang_tua }} poin).
          </div>
        @endif
        @if (!$a['tindak_lanjut'])
          <div class="small text-body-secondary mt-3">
            Batas tindak lanjut pelanggaran: wali kelas
            {{ $a['pengaturan']->batas_wali_kelas }} poin, guru BK
            {{ $a['pengaturan']->batas_guru_bk }} poin, panggil orang tua
            {{ $a['pengaturan']->batas_orang_tua }} poin. Belum ada batas
            yang tercapai.
          </div>
        @endif

        @if ($a['wali_nama'])
          <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
            <span class="small text-body-secondary">
              Wali kelas: <strong class="text-body">{{ $a['wali_nama'] }}</strong>
            </span>
            @if ($a['wali_wa'])
              <a class="btn btn-success btn-sm" target="_blank" rel="noopener"
                href="{{ $a['wali_wa'] }}">
                <i class="icon-base ri ri-whatsapp-line me-1"></i>Hubungi Wali Kelas
              </a>
            @endif
            @if (!$a['wali_wa'])
              <span class="small text-body-secondary">
                (nomor WhatsApp wali kelas belum ada di data sekolah)
              </span>
            @endif
          </div>
        @endif

        <h6 class="mt-4 mb-2">Riwayat Kejadian</h6>
        @if (count($a['catatan']) === 0)
          <div class="text-body-secondary small">
            Belum ada catatan yang tampil pada semester ini.
          </div>
        @endif
        @if (count($a['catatan']) > 0)
          <div class="list-group">
            @foreach ($a['catatan'] as $c)
              <div class="list-group-item px-0">
                <div class="d-flex flex-wrap align-items-center gap-2">
                  @if ($c['kategori'] === 'prestasi')
                    <span class="badge bg-label-success">Prestasi</span>
                  @endif
                  @if ($c['kategori'] === 'pelanggaran')
                    <span class="badge bg-label-danger">Pelanggaran</span>
                  @endif
                  <span class="fw-semibold flex-grow-1">{{ $c['nama_kejadian'] }}</span>
                  <span class="fw-bold">{{ $c['poin'] }} poin</span>
                </div>
                <div class="small text-body-secondary mt-1">
                  {{ $c['tanggal_label'] }} — dicatat oleh {{ $c['pencatat'] }}
                </div>
                @if ($c['keterangan'])
                  <div class="small mt-1">{{ $c['keterangan'] }}</div>
                @endif
                @if ($c['bukti_url'])
                  <a class="btn btn-outline-secondary btn-sm mt-2" target="_blank" rel="noopener"
                    href="{{ $c['bukti_url'] }}">
                    <i class="icon-base ri ri-image-line me-1"></i>Lihat Foto Bukti
                  </a>
                @endif
              </div>
            @endforeach
          </div>
        @endif
      </div>
    </div>
  @endforeach
@endsection
