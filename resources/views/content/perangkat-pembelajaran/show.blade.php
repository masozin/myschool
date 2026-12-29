@extends('layouts/layoutMaster')

@section('title', 'Perangkat Pembelajaran')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-start gap-3">
        <span class="bg-label-primary rounded p-2 d-inline-flex">
          <i class="icon-base ri ri-folder-open-line icon-28px"></i>
        </span>
        <div class="flex-grow-1">
          <h4 class="mb-1">{{ $master->nama }} — {{ $pengampu->rombel?->nama_rombel ?? '-' }}</h4>
          <div class="small text-body-secondary">
            Fase {{ $fase }} (kelas {{ $tingkat }}), guru {{ $pengampu->ptk?->nama_ptk ?? '-' }},
            semester {{ $semester->semester }} {{ $semester->tahun_pelajaran }}.
            TP di sini adalah TP yang sama dengan bank TP Input Nilai Rapor tingkat ini.
          </div>
          @if ($terkunci)
            <div class="small text-warning mt-1">
              Semester ini terkunci, perangkat hanya dapat dilihat dan dicetak.
            </div>
          @endif
          @if (!$bisaUbah && !$terkunci && !$indukPayung)
            <div class="small text-body-secondary mt-1">
              Anda melihat perangkat ini; yang mengubah hanya guru pengampunya.
            </div>
          @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
          @if (!$indukPayung)
            <a class="btn btn-primary btn-sm" target="_blank"
              href="{{ route('perangkat-pembelajaran.cetak', [$pengampu->id, 'paket', 'semester_ke' => $semesterKe]) }}">
              <i class="ri ri-printer-line me-1"></i>Cetak Satu Paket
            </a>
          @endif
          <a href="{{ route('perangkat-pembelajaran.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="ri ri-arrow-left-line me-1"></i>Daftar Pengampu
          </a>
        </div>
      </div>

      <ul class="nav nav-pills mt-3" role="tablist">
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'atp') active @endif"
            href="{{ route('perangkat-pembelajaran.show', [$pengampu->id, 'tab' => 'atp']) }}">ATP</a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'prota') active @endif"
            href="{{ route('perangkat-pembelajaran.show', [$pengampu->id, 'tab' => 'prota']) }}">Program Tahunan</a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'prosem') active @endif"
            href="{{ route('perangkat-pembelajaran.show', [$pengampu->id, 'tab' => 'prosem']) }}">Program Semester</a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'minggu') active @endif"
            href="{{ route('perangkat-pembelajaran.show', [$pengampu->id, 'tab' => 'minggu']) }}">Minggu Efektif</a>
        </li>
        <li class="nav-item">
          <a class="nav-link @if ($tab === 'rencana') active @endif"
            href="{{ route('perangkat-pembelajaran.show', [$pengampu->id, 'tab' => 'rencana']) }}">Rencana Pembelajaran</a>
        </li>
      </ul>
    </div>
  </div>

  @if ($indukPayung)
    <div class="alert alert-warning">
      Mata pelajaran ini adalah induk payung. Susun perangkat pembelajaran pada pengampu
      cabang agama atau cabang seni yang diajarkan di kelas ini, sama seperti mengisi nilai rapor.
    </div>
  @endif

  @foreach ($peringatan as $pesanPeringatan)
    <div class="alert alert-warning py-2">{{ $pesanPeringatan }}</div>
  @endforeach

  @if ($tab === 'atp' && !$indukPayung)
    <div class="card mb-4">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <h5 class="card-title mb-1">Alur Tujuan Pembelajaran</h5>
          <div class="small text-body-secondary">
            Pecah CP resmi menjadi TP berurutan per elemen. TP tersimpan ke bank TP rapor
            kelas {{ $tingkat }}, jadi langsung tersedia saat mengisi nilai sumatif.
          </div>
        </div>
        @if ($bisaUbah)
          <button type="button" class="btn btn-primary btn-sm" data-tambah-tp>
            <i class="ri ri-add-line me-1"></i>Tambah TP
          </button>
        @endif
      </div>
      <div class="card-body">
        @if ($cp->isEmpty())
          <div class="alert alert-info">
            CP resmi mata pelajaran ini tidak ditemukan untuk Fase {{ $fase }}.
            Muatan lokal memang tidak mempunyai CP dari pusat, atau master mata pelajaran
            ini belum terhubung ke CP. TP tetap dapat ditulis manual dengan tombol Tambah TP.
          </div>
        @endif

        @if ($cp->isNotEmpty())
          <div class="table-responsive">
            <table class="table table-sm align-top">
              <thead>
                <tr>
                  <th style="width:20%">Elemen CP</th>
                  <th>Capaian Pembelajaran</th>
                  <th style="width:22%">TP dari Elemen Ini</th>
                  @if ($bisaUbah)
                    <th style="width:12rem" class="text-end">Aksi</th>
                  @endif
                </tr>
              </thead>
              <tbody>
                @foreach ($cp as $barisCp)
                  <tr>
                    <td>
                      <div class="fw-semibold">{{ $barisCp->elemen }}</div>
                      @if ($barisCp->subelemen)
                        <div class="small text-body-secondary">{{ $barisCp->subelemen }}</div>
                      @endif
                      <div class="small text-body-secondary mt-1">{{ $barisCp->sumber }}</div>
                    </td>
                    <td>
                      @if (trim((string) $barisCp->teks) === '-')
                        <span class="text-body-secondary">Tidak ada capaian pada fase ini.</span>
                      @endif
                      @if (trim((string) $barisCp->teks) !== '-')
                        {!! nl2br(e($barisCp->teks)) !!}
                      @endif
                    </td>
                    <td>
                      @php($tpElemen = $tp[1]->merge($tp[2])->where('capaian_pembelajaran_id', $barisCp->id))
                      @if ($tpElemen->isEmpty())
                        <span class="text-body-secondary small">Belum ada TP.</span>
                      @endif
                      @foreach ($tpElemen as $t)
                        <div class="small mb-1">
                          <span class="badge bg-label-secondary">{{ $t->semester_ke === 1 ? 'Ganjil' : 'Genap' }}</span>
                          {{ $t->teks }}
                        </div>
                      @endforeach
                    </td>
                    @if ($bisaUbah)
                      <td class="text-end">
                        <button type="button" class="btn btn-outline-primary btn-sm mb-1"
                          data-tambah-tp data-cp="{{ $barisCp->id }}" data-elemen="{{ $barisCp->elemen }}">
                          <i class="ri ri-add-line me-1"></i>TP
                        </button>
                        @if ($aiSiap && trim((string) $barisCp->teks) !== '-')
                          <button type="button" class="btn btn-outline-info btn-sm mb-1"
                            data-ai-tp="{{ $barisCp->id }}">
                            <i class="ri ri-sparkling-line me-1"></i>Draf AI
                          </button>
                        @endif
                      </td>
                    @endif
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>

    @foreach ([1, 2] as $ke)
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="card-title mb-1">TP Semester {{ $ke === 1 ? 'Ganjil' : 'Genap' }}</h5>
          <div class="small text-body-secondary">
            {{ $tp[$ke]->count() }} TP, alokasi {{ $tp[$ke]->sum('alokasi_jam') }} jam,
            jam tersedia {{ $mingguEfektif[$ke]['total_jam_tersedia'] }} jam
            dari {{ $mingguEfektif[$ke]['total_minggu_efektif'] }} minggu efektif.
          </div>
        </div>
        <div class="card-body">
          @if ($tp[$ke]->isEmpty())
            <p class="text-body-secondary mb-0">Belum ada TP semester ini.</p>
          @endif
          @if ($tp[$ke]->isNotEmpty())
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th style="width:3rem">No</th>
                    <th style="width:20%">Elemen</th>
                    <th>Tujuan Pembelajaran</th>
                    <th style="width:6rem" class="text-center">Jam</th>
                    <th style="width:16rem" class="text-end">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($tp[$ke] as $t)
                    <tr>
                      <td>{{ $loop->iteration }}</td>
                      <td>{{ $t->elemen ?: '-' }}</td>
                      <td>
                        {{ $t->teks }}
                        @if (in_array($t->id, $terpakaiPenilaian, true))
                          <span class="badge bg-label-success ms-1">Dipakai penilaian</span>
                        @endif
                        @if ($t->relationLoaded('rencana') && $t->rencana)
                          <span class="badge bg-label-info ms-1">Ada rencana</span>
                        @endif
                      </td>
                      <td class="text-center">{{ $t->alokasi_jam }}</td>
                      <td class="text-end">
                        <button type="button" class="btn btn-outline-info btn-sm" title="Rencana pembelajaran TP ini"
                          data-rencana-tp="{{ $t->id }}">
                          <i class="ri ri-file-list-3-line me-1"></i>Rencana
                        </button>
                        @if ($bisaUbah)
                          <button type="button" class="btn btn-outline-secondary btn-sm" title="Naikkan urutan"
                            data-geser-tp="{{ $t->id }}" data-arah="-1" data-semester="{{ $ke }}">
                            <i class="ri ri-arrow-up-line"></i>
                          </button>
                          <button type="button" class="btn btn-outline-secondary btn-sm" title="Turunkan urutan"
                            data-geser-tp="{{ $t->id }}" data-arah="1" data-semester="{{ $ke }}">
                            <i class="ri ri-arrow-down-line"></i>
                          </button>
                          <button type="button" class="btn btn-outline-primary btn-sm" title="Ubah TP"
                            data-ubah-tp="{{ $t->id }}" data-teks="{{ $t->teks }}"
                            data-elemen="{{ $t->elemen }}" data-jam="{{ $t->alokasi_jam }}">
                            <i class="ri ri-edit-2-line"></i>
                          </button>
                          <button type="button" class="btn btn-outline-danger btn-sm" title="Hapus TP"
                            data-hapus-tp="{{ $t->id }}">
                            <i class="ri ri-delete-bin-line"></i>
                          </button>
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    @endforeach
  @endif

  @if ($tab === 'prota' && !$indukPayung)
    <div class="d-flex justify-content-end mb-3">
      <a class="btn btn-primary btn-sm" target="_blank"
        href="{{ route('perangkat-pembelajaran.cetak', [$pengampu->id, 'prota']) }}">
        <i class="ri ri-printer-line me-1"></i>Cetak Program Tahunan
      </a>
    </div>
    <div class="row g-4">
      @foreach ([1, 2] as $ke)
        <div class="col-lg-6">
          <div class="card h-100">
            <div class="card-header">
              <h5 class="card-title mb-1">Semester {{ $ke === 1 ? 'Ganjil' : 'Genap' }}</h5>
              <div class="small text-body-secondary">
                Alokasi {{ $tp[$ke]->sum('alokasi_jam') }} jam dari jam tersedia
                {{ $mingguEfektif[$ke]['total_jam_tersedia'] }} jam
                ({{ $mingguEfektif[$ke]['total_minggu_efektif'] }} minggu efektif,
                {{ $mingguEfektif[$ke]['jp_per_minggu'] }} JP per minggu).
                @if ($jpPerkiraan[$ke])
                  Jadwal semester ini belum ada, jam tersedia memakai pola jadwal semester yang sedang dibuka.
                @endif
              </div>
            </div>
            <div class="card-body">
              @if ($tp[$ke]->isEmpty())
                <p class="text-body-secondary mb-0">
                  Belum ada TP semester ini. Susun di tab ATP atau pindah TP dari semester sebelah.
                </p>
              @endif
              @foreach ($tp[$ke] as $t)
                <div class="border rounded p-2 mb-2">
                  <div class="small text-body-secondary">{{ $t->elemen ?: 'Tanpa elemen' }}</div>
                  <div>{{ $t->teks }}</div>
                  @if ($bisaUbah)
                    <div class="d-flex flex-wrap align-items-end gap-2 mt-2">
                      <div>
                        <label class="form-label small mb-1" for="jam-tp-{{ $t->id }}">Alokasi jam</label>
                        <input type="number" min="0" max="500" class="form-control form-control-sm"
                          id="jam-tp-{{ $t->id }}" value="{{ $t->alokasi_jam }}" style="width:7rem">
                      </div>
                      <button type="button" class="btn btn-outline-primary btn-sm"
                        data-simpan-jam="{{ $t->id }}" data-teks="{{ $t->teks }}"
                        data-elemen="{{ $t->elemen }}">
                        <i class="ri ri-save-line me-1"></i>Simpan Jam
                      </button>
                      <button type="button" class="btn btn-outline-secondary btn-sm"
                        data-pindah-tp="{{ $t->id }}" data-ke="{{ $ke === 1 ? 2 : 1 }}">
                        <i class="ri ri-arrow-left-right-line me-1"></i>
                        Pindah ke {{ $ke === 1 ? 'Genap' : 'Ganjil' }}
                      </button>
                    </div>
                  @endif
                  @if (!$bisaUbah)
                    <div class="small mt-1">Alokasi {{ $t->alokasi_jam }} jam</div>
                  @endif
                </div>
              @endforeach
            </div>
          </div>
        </div>
      @endforeach
    </div>
  @endif

  @if ($tab === 'prosem' && !$indukPayung)
    <div class="d-flex justify-content-end mb-3">
      <a class="btn btn-primary btn-sm" target="_blank"
        href="{{ route('perangkat-pembelajaran.cetak', [$pengampu->id, 'prosem', 'semester_ke' => $semesterKe]) }}">
        <i class="ri ri-printer-line me-1"></i>Cetak Program Semester
      </a>
    </div>
    <div class="card">
      <div class="card-header">
        <h5 class="card-title mb-1">
          Program Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }} {{ $semester->tahun_pelajaran }}
        </h5>
        <div class="small text-body-secondary">
          Bagikan TP ke minggu efektif. Alokasi {{ $tp[$semesterKe]->sum('alokasi_jam') }} jam,
          jam tersedia {{ $mingguEfektif[$semesterKe]['total_jam_tersedia'] }} jam.
        </div>
      </div>
      <div class="card-body">
        @if ($tp[$semesterKe]->isEmpty())
          <p class="text-body-secondary mb-0">
            Belum ada TP semester ini. Susun dulu di tab ATP.
          </p>
        @endif
        @if ($tp[$semesterKe]->isNotEmpty())
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th style="width:3rem">No</th>
                  <th>Tujuan Pembelajaran</th>
                  <th style="width:6rem" class="text-center">Jam</th>
                  <th style="width:22rem">Minggu</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($tp[$semesterKe] as $t)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>
                      <div class="small text-body-secondary">{{ $t->elemen ?: 'Tanpa elemen' }}</div>
                      {{ $t->teks }}
                    </td>
                    <td class="text-center">{{ $t->alokasi_jam }}</td>
                    <td>
                      @if ($bisaUbah)
                        <select class="form-select form-select-sm" data-jadwal-tp="{{ $t->id }}">
                          <option value="">Belum terjadwal</option>
                          @foreach ($mingguEfektif[$semesterKe]['minggu'] as $m)
                            <option value="{{ $m['mulai']->format('Y-m-d') }}"
                              @selected($t->prosem_minggu && $t->prosem_minggu->format('Y-m-d') === $m['mulai']->format('Y-m-d'))>
                              Minggu {{ $m['nomor'] }} — {{ $m['mulai']->format('d/m/Y') }}
                              @if (!$m['efektif'])
                                (tidak efektif)
                              @endif
                            </option>
                          @endforeach
                        </select>
                      @endif
                      @if (!$bisaUbah)
                        @if ($t->prosem_minggu)
                          Minggu mulai {{ $t->prosem_minggu->format('d/m/Y') }}
                        @endif
                        @if (!$t->prosem_minggu)
                          <span class="text-body-secondary">Belum terjadwal</span>
                        @endif
                      @endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>
  @endif

  @if ($tab === 'minggu')
    @foreach ([1, 2] as $ke)
      <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <h5 class="card-title mb-1">
              Rincian Minggu Efektif Semester {{ $ke === 1 ? 'Ganjil' : 'Genap' }}
              {{ $semester->tahun_pelajaran }}
            </h5>
            <div class="small text-body-secondary">
              {{ $mingguEfektif[$ke]['mulai']->format('d/m/Y') }} sampai
              {{ $mingguEfektif[$ke]['selesai']->format('d/m/Y') }}:
              {{ $mingguEfektif[$ke]['total_minggu_efektif'] }} minggu efektif dari
              {{ $mingguEfektif[$ke]['total_minggu'] }} minggu,
              {{ $mingguEfektif[$ke]['total_hari_efektif'] }} hari efektif,
              jam tersedia mata pelajaran ini {{ $mingguEfektif[$ke]['total_jam_tersedia'] }} jam.
              Dihitung dari Kalender Pendidikan dan libur mingguan sekolah;
              minggu yang kaldiknya belum lengkap dapat ditandai manual beserta alasannya.
            </div>
          </div>
          <a class="btn btn-primary btn-sm" target="_blank"
            href="{{ route('perangkat-pembelajaran.cetak', [$pengampu->id, 'minggu', 'semester_ke' => $ke]) }}">
            <i class="ri ri-printer-line me-1"></i>Cetak
          </a>
        </div>
        <div class="card-body">
          <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
              <thead>
                <tr>
                  <th>Bulan</th>
                  <th class="text-center">Minggu</th>
                  <th class="text-center">Minggu Efektif</th>
                  <th class="text-center">Hari Efektif</th>
                  <th class="text-center">Jam Tersedia</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($mingguEfektif[$ke]['per_bulan'] as $bulan)
                  <tr>
                    <td>{{ $bulan['label'] }}</td>
                    <td class="text-center">{{ $bulan['minggu'] }}</td>
                    <td class="text-center">{{ $bulan['minggu_efektif'] }}</td>
                    <td class="text-center">{{ $bulan['hari_efektif'] }}</td>
                    <td class="text-center">{{ $bulan['jam_tersedia'] }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>

          <div class="table-responsive">
            <table class="table table-sm align-top mb-0">
              <thead>
                <tr>
                  <th style="width:4rem">Minggu</th>
                  <th style="width:13rem">Tanggal</th>
                  <th style="width:7rem" class="text-center">Hari Efektif</th>
                  <th style="width:7rem" class="text-center">Jam</th>
                  <th>Keterangan</th>
                  <th style="width:9rem">Keadaan</th>
                  @if ($bisaTandaiMinggu && !$terkunci)
                    <th style="width:11rem" class="text-end">Aksi</th>
                  @endif
                </tr>
              </thead>
              <tbody>
                @foreach ($mingguEfektif[$ke]['minggu'] as $m)
                  <tr>
                    <td>{{ $m['nomor'] }}</td>
                    <td>{{ $m['mulai']->format('d/m/Y') }} – {{ $m['selesai']->format('d/m/Y') }}</td>
                    <td class="text-center">{{ $m['hari_efektif'] }} dari {{ $m['hari_sekolah'] }}</td>
                    <td class="text-center">{{ $m['jam_tersedia'] }}</td>
                    <td>
                      @foreach ($m['pengurang'] as $nama)
                        <div class="small">{{ $nama }}</div>
                      @endforeach
                      @foreach ($m['kegiatan'] as $nama)
                        <div class="small text-body-secondary">{{ $nama }}</div>
                      @endforeach
                      @if ($m['manual'])
                        <div class="small">Ditandai manual: {{ $m['alasan_manual'] }}</div>
                      @endif
                    </td>
                    <td>
                      @if ($m['efektif'])
                        <span class="badge bg-label-success">Efektif</span>
                      @endif
                      @if (!$m['efektif'])
                        <span class="badge bg-label-secondary">Tidak efektif</span>
                      @endif
                    </td>
                    @if ($bisaTandaiMinggu && !$terkunci)
                      <td class="text-end">
                        @if (!$m['manual'])
                          <button type="button" class="btn btn-outline-secondary btn-sm"
                            data-tandai-minggu="{{ $m['mulai']->format('Y-m-d') }}"
                            data-semester="{{ $ke }}">
                            Tandai Tidak Efektif
                          </button>
                        @endif
                        @if ($m['manual'])
                          <button type="button" class="btn btn-outline-primary btn-sm"
                            data-cabut-minggu="{{ $m['mulai']->format('Y-m-d') }}"
                            data-semester="{{ $ke }}">
                            Cabut Tanda
                          </button>
                        @endif
                      </td>
                    @endif
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </div>
    @endforeach
  @endif

  @if ($tab === 'rencana' && !$indukPayung)
    <div class="d-flex justify-content-end mb-3">
      <a class="btn btn-primary btn-sm" target="_blank"
        href="{{ route('perangkat-pembelajaran.cetak', [$pengampu->id, 'paket', 'semester_ke' => $semesterKe]) }}">
        <i class="ri ri-printer-line me-1"></i>Cetak Satu Paket Perangkat
      </a>
    </div>
    @foreach ([1, 2] as $ke)
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="card-title mb-1">Rencana Pembelajaran Semester {{ $ke === 1 ? 'Ganjil' : 'Genap' }}</h5>
          <div class="small text-body-secondary">
            Tiap TP mempunyai satu rencana: tujuan, profil lulusan, kegiatan awal, inti,
            dan penutup, beserta asesmen dan rubriknya. Asesmen TP semester yang sedang
            berjalan dapat dijadikan penilaian sumatif dari tombol Rencana, jadi TP tidak
            ditulis dua kali di Input Nilai Rapor.
          </div>
        </div>
        <div class="card-body">
          @if ($tp[$ke]->isEmpty())
            <p class="text-body-secondary mb-0">
              Belum ada TP semester ini. Susun dulu di tab ATP.
            </p>
          @endif
          @foreach ($tp[$ke] as $t)
            <div class="border rounded p-2 mb-2">
              <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div class="flex-grow-1">
                  <div class="small text-body-secondary">
                    {{ $t->elemen ?: 'Tanpa elemen' }} — alokasi {{ $t->alokasi_jam }} jam
                  </div>
                  <div>{{ $t->teks }}</div>
                  <div class="mt-1">
                    @if ($t->relationLoaded('rencana') && $t->rencana)
                      <span class="badge bg-label-info">Ada rencana</span>
                    @endif
                    @if (!($t->relationLoaded('rencana') && $t->rencana))
                      <span class="badge bg-label-secondary">Belum ada rencana</span>
                    @endif
                    @if ($t->relationLoaded('rencana') && $t->rencana && $t->rencana->asesmenTerisi())
                      <span class="badge bg-label-primary">Asesmen terisi</span>
                    @endif
                    @if (isset($penilaianPengampu[$t->id]))
                      <span class="badge bg-label-success">Sudah jadi penilaian sumatif</span>
                    @endif
                  </div>
                </div>
                <button type="button" class="btn btn-outline-info btn-sm"
                  data-rencana-tp="{{ $t->id }}">
                  <i class="ri ri-file-list-3-line me-1"></i>Rencana
                </button>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    @endforeach
  @endif

  {{-- Modal tambah dan ubah TP --}}
  <div class="modal fade" id="modal-tp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="modal-tp-judul">Tambah TP</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="tp-id">
          <input type="hidden" id="tp-cp-id">
          <div class="mb-3">
            <label class="form-label" for="tp-teks">Tujuan Pembelajaran</label>
            <textarea class="form-control" id="tp-teks" rows="3" maxlength="160"
              placeholder="mis. membaca dan memahami isi teks narasi sederhana"></textarea>
            <div class="form-text">
              Tulis frasa kompetensi dan konten, maksimal 160 karakter.
              Teks ini menjadi bahan deskripsi rapor.
            </div>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="tp-elemen">Elemen</label>
              <input type="text" class="form-control" id="tp-elemen" maxlength="120">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="tp-semester">Semester</label>
              <select class="form-select" id="tp-semester">
                <option value="1">Ganjil</option>
                <option value="2">Genap</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="tp-jam">Alokasi jam</label>
              <input type="number" class="form-control" id="tp-jam" min="0" max="500" value="0">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="tp-simpan">
            <i class="ri ri-save-line me-1"></i>Simpan TP
          </button>
        </div>
      </div>
    </div>
  </div>

  {{-- Modal draf TP dari AI --}}
  <div class="modal fade" id="modal-ai-tp" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Draf TP dari AI</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="small text-body-secondary">
            Draf ini belum tersimpan. Centang yang dipakai, sesuaikan teksnya bila perlu,
            lalu terapkan. TP yang sama persis dengan yang sudah ada akan dilewati.
          </p>
          <div class="mb-3" style="max-width:14rem">
            <label class="form-label" for="ai-semester">Masuk semester</label>
            <select class="form-select" id="ai-semester">
              <option value="1" @selected($semesterKe === 1)>Ganjil</option>
              <option value="2" @selected($semesterKe === 2)>Genap</option>
            </select>
          </div>
          <div id="ai-daftar"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="ai-terapkan">
            <i class="ri ri-check-line me-1"></i>Terapkan Terpilih
          </button>
        </div>
      </div>
    </div>
  </div>
  {{-- Modal rencana pembelajaran satu TP --}}
  <div class="modal fade" id="modal-rencana" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Rencana Pembelajaran</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="rencana-tp-id">
          <div class="alert alert-light border py-2">
            <div class="small text-body-secondary">Tujuan Pembelajaran</div>
            <div id="rencana-tp-teks" class="fw-semibold"></div>
          </div>
          <div id="rencana-catatan-ai" class="alert alert-info py-2 d-none">
            Ini draf dari AI dan belum tersimpan. Periksa dan ubah seperlunya, lalu tekan Simpan Rencana.
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-tujuan">Tujuan</label>
            <textarea class="form-control" id="rencana-tujuan" rows="2" maxlength="2000"
              data-rencana-isi="tujuan"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-profil">Profil Lulusan</label>
            <input type="text" class="form-control" id="rencana-profil" maxlength="500"
              data-rencana-isi="profil_lulusan"
              placeholder="mis. penalaran kritis, kolaborasi, komunikasi">
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-awal">Kegiatan Awal</label>
            <textarea class="form-control" id="rencana-awal" rows="3" maxlength="5000"
              data-rencana-isi="kegiatan_awal"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-inti">Kegiatan Inti</label>
            <textarea class="form-control" id="rencana-inti" rows="5" maxlength="5000"
              data-rencana-isi="kegiatan_inti"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-penutup">Kegiatan Penutup</label>
            <textarea class="form-control" id="rencana-penutup" rows="3" maxlength="5000"
              data-rencana-isi="kegiatan_penutup"></textarea>
          </div>
          <hr>
          <h6>Asesmen</h6>
          <div class="mb-3">
            <label class="form-label" for="rencana-asesmen-bentuk">Bentuk Asesmen</label>
            <input type="text" class="form-control" id="rencana-asesmen-bentuk" maxlength="120"
              data-rencana-isi="asesmen_bentuk" list="daftar-bentuk-asesmen"
              placeholder="mis. tes tertulis">
            <datalist id="daftar-bentuk-asesmen">
              <option value="Tes tertulis"></option>
              <option value="Tes lisan"></option>
              <option value="Unjuk kerja"></option>
              <option value="Proyek"></option>
              <option value="Portofolio"></option>
              <option value="Observasi"></option>
              <option value="Penugasan"></option>
            </datalist>
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-asesmen-teks">Uraian Asesmen</label>
            <textarea class="form-control" id="rencana-asesmen-teks" rows="3" maxlength="5000"
              data-rencana-isi="asesmen_teks"></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label" for="rencana-rubrik">Rubrik</label>
            <textarea class="form-control" id="rencana-rubrik" rows="4" maxlength="5000"
              data-rencana-isi="rubrik"></textarea>
            @if ($bisaUbah)
              <div class="form-text">
                Simpan rencana dulu. Sesudah asesmen tersimpan, TP semester yang sedang
                berjalan dapat dijadikan penilaian sumatif dari jendela ini.
              </div>
            @endif
          </div>
          @if ($bisaUbah)
            <div id="rencana-penilaian" class="border rounded p-3 d-none">
              <h6 class="mb-1">Jadikan Penilaian Sumatif</h6>
              <p class="small text-body-secondary">
                Asesmen TP ini menjadi satu penilaian sumatif di Input Nilai Rapor kelas ini,
                dengan batas dan bobot yang Anda tentukan. Sesudah terbentuk, batas, bobot,
                dan nilainya dikelola dari Input Nilai Rapor.
              </p>
              <div class="row g-3 align-items-end">
                <div class="col-md-4">
                  <label class="form-label" for="rencana-batas">Batas</label>
                  <input type="number" class="form-control" id="rencana-batas"
                    min="0" max="100" step="0.01" placeholder="mis. 70">
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="rencana-bobot">Bobot</label>
                  <input type="number" class="form-control" id="rencana-bobot"
                    min="0.01" max="100" step="0.01" value="1">
                </div>
                <div class="col-md-4">
                  <button type="button" class="btn btn-outline-success w-100" id="rencana-buat-penilaian">
                    <i class="ri ri-check-line me-1"></i>Buat Penilaian
                  </button>
                </div>
              </div>
            </div>
            <div id="rencana-sudah-penilaian" class="alert alert-success py-2 d-none">
              TP ini sudah mempunyai penilaian sumatif di kelas ini. Kelola dari Input Nilai Rapor.
            </div>
          @endif
        </div>
        <div class="modal-footer">
          @if ($bisaUbah && $aiSiap)
            <button type="button" class="btn btn-outline-info me-auto" id="rencana-draf-ai">
              <i class="ri ri-sparkling-line me-1"></i>Draf AI
            </button>
          @endif
          @if ($bisaUbah)
            <button type="button" class="btn btn-outline-danger d-none" id="rencana-hapus">
              <i class="ri ri-delete-bin-line me-1"></i>Hapus Rencana
            </button>
          @endif
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          @if ($bisaUbah)
            <button type="button" class="btn btn-primary" id="rencana-simpan">
              <i class="ri ri-save-line me-1"></i>Simpan Rencana
            </button>
          @endif
        </div>
      </div>
    </div>
  </div>
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const dasar = @json(url('perangkat-pembelajaran/' . $pengampu->id));
      const urutanTp = {
        1: @json($tp[1]->pluck('id')->all()),
        2: @json($tp[2]->pluck('id')->all())
      };
      const rencanaTp = @json($rencanaTp);
      const bisaUbah = @json($bisaUbah);
      const semesterKeSesi = @json($semesterKe);
      let notyf = null;
      if (typeof Notyf !== 'undefined') {
        notyf = new Notyf({ duration: 3000, ripple: true, dismissible: true, position: { x: 'right', y: 'top' } });
      }

      function tampilGalat(pesan) {
        if (window.Swal) {
          Swal.fire({ icon: 'error', title: 'Belum Bisa Dilanjutkan', text: pesan, confirmButtonText: 'OK' });
        } else {
          alert(pesan);
        }
      }

      function tampilSukses(pesan, muatUlang) {
        if (notyf) {
          notyf.success(pesan);
        } else if (window.Swal) {
          Swal.fire({ icon: 'success', title: 'Berhasil', text: pesan, confirmButtonText: 'OK' });
        }
        if (muatUlang !== false) {
          setTimeout(function () { window.location.reload(); }, 900);
        }
      }

      async function kirim(url, method, isi) {
        const res = await fetch(url, {
          method: method,
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token
          },
          body: isi ? JSON.stringify(isi) : undefined
        });
        const data = await res.json().catch(function () { return null; });
        if (!res.ok) {
          let pesan = (data && data.message) || ('Permintaan gagal (kode ' + res.status + ').');
          if (data && data.errors) {
            const pertama = Object.values(data.errors)[0];
            if (pertama && pertama[0]) pesan = pertama[0];
          }
          throw new Error(pesan);
        }
        return data;
      }

      async function konfirmasi(judul, teks, tombol) {
        if (window.Swal) {
          const hasil = await Swal.fire({
            icon: 'warning', title: judul, text: teks,
            showCancelButton: true, confirmButtonText: tombol, cancelButtonText: 'Batal'
          });
          return hasil.isConfirmed;
        }
        return confirm(judul + ' ' + teks);
      }

      function bukaModal(id) {
        const el = document.getElementById(id);
        if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
          bootstrap.Modal.getOrCreateInstance(el).show();
        }
      }

      function tutupModal(id) {
        const el = document.getElementById(id);
        if (el && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
          const modal = bootstrap.Modal.getInstance(el);
          if (modal) modal.hide();
        }
      }

      // Tambah TP, dari tombol umum atau per elemen CP.
      document.querySelectorAll('[data-tambah-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
          document.getElementById('modal-tp-judul').textContent = 'Tambah TP';
          document.getElementById('tp-id').value = '';
          document.getElementById('tp-cp-id').value = tombol.dataset.cp || '';
          document.getElementById('tp-teks').value = '';
          document.getElementById('tp-elemen').value = tombol.dataset.elemen || '';
          document.getElementById('tp-semester').value = @json((string) $semesterKe);
          document.getElementById('tp-semester').disabled = false;
          document.getElementById('tp-jam').value = '0';
          bukaModal('modal-tp');
        });
      });

      // Ubah TP yang sudah ada.
      document.querySelectorAll('[data-ubah-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
          document.getElementById('modal-tp-judul').textContent = 'Ubah TP';
          document.getElementById('tp-id').value = tombol.dataset.ubahTp;
          document.getElementById('tp-cp-id').value = '';
          document.getElementById('tp-teks').value = tombol.dataset.teks || '';
          document.getElementById('tp-elemen').value = tombol.dataset.elemen || '';
          document.getElementById('tp-semester').disabled = true;
          document.getElementById('tp-jam').value = tombol.dataset.jam || '0';
          bukaModal('modal-tp');
        });
      });

      document.getElementById('tp-simpan').addEventListener('click', async function () {
        const id = document.getElementById('tp-id').value;
        const isi = {
          teks: document.getElementById('tp-teks').value,
          elemen: document.getElementById('tp-elemen').value || null,
          alokasi_jam: parseInt(document.getElementById('tp-jam').value || '0', 10)
        };
        try {
          let data;
          if (id) {
            data = await kirim(dasar + '/tp/' + id, 'PUT', isi);
          } else {
            isi.semester_ke = parseInt(document.getElementById('tp-semester').value, 10);
            isi.capaian_pembelajaran_id = document.getElementById('tp-cp-id').value
              ? parseInt(document.getElementById('tp-cp-id').value, 10)
              : null;
            data = await kirim(dasar + '/tp', 'POST', isi);
          }
          tutupModal('modal-tp');
          tampilSukses(data.message);
        } catch (e) {
          tampilGalat(e.message);
        }
      });

      // Hapus TP.
      document.querySelectorAll('[data-hapus-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          if (!(await konfirmasi('Hapus TP', 'TP ini dihapus dari bank TP rapor. Lanjutkan?', 'Ya, Hapus'))) return;
          try {
            const data = await kirim(dasar + '/tp/' + tombol.dataset.hapusTp, 'DELETE', null);
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      // Geser urutan TP naik atau turun.
      document.querySelectorAll('[data-geser-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          const semester = parseInt(tombol.dataset.semester, 10);
          const ids = urutanTp[semester].slice();
          const posisi = ids.indexOf(parseInt(tombol.dataset.geserTp, 10));
          const tujuan = posisi + parseInt(tombol.dataset.arah, 10);
          if (posisi < 0 || tujuan < 0 || tujuan >= ids.length) return;
          const tukar = ids[tujuan];
          ids[tujuan] = ids[posisi];
          ids[posisi] = tukar;
          try {
            const data = await kirim(dasar + '/tp/urutan', 'POST', { semester_ke: semester, ids: ids });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      // Simpan alokasi jam dari Prota.
      document.querySelectorAll('[data-simpan-jam]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          const id = tombol.dataset.simpanJam;
          const jam = document.getElementById('jam-tp-' + id);
          try {
            const data = await kirim(dasar + '/tp/' + id, 'PUT', {
              teks: tombol.dataset.teks,
              elemen: tombol.dataset.elemen || null,
              alokasi_jam: parseInt((jam && jam.value) || '0', 10)
            });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      // Pindah TP antar semester dari Prota.
      document.querySelectorAll('[data-pindah-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          try {
            const data = await kirim(
              dasar + '/tp/' + tombol.dataset.pindahTp + '/pindah-semester',
              'POST',
              { semester_ke: parseInt(tombol.dataset.ke, 10) }
            );
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      // Jadwalkan TP pada minggu Prosem.
      document.querySelectorAll('[data-jadwal-tp]').forEach(function (pilihan) {
        pilihan.addEventListener('change', async function () {
          try {
            const data = await kirim(
              dasar + '/tp/' + pilihan.dataset.jadwalTp + '/jadwalkan',
              'POST',
              { minggu: pilihan.value || null }
            );
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            setTimeout(function () { window.location.reload(); }, 1200);
          }
        });
      });

      // Tandai dan cabut tanda minggu tidak efektif.
      document.querySelectorAll('[data-tandai-minggu]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          let alasan = '';
          if (window.Swal) {
            const hasil = await Swal.fire({
              icon: 'question',
              title: 'Tandai Minggu Tidak Efektif',
              text: 'Tulis alasannya, misalnya kegiatan sekolah atau ujian yang belum ada di kaldik.',
              input: 'text',
              inputPlaceholder: 'Alasan minggu tidak efektif',
              showCancelButton: true,
              confirmButtonText: 'Tandai',
              cancelButtonText: 'Batal'
            });
            if (!hasil.isConfirmed) return;
            alasan = (hasil.value || '').trim();
          } else {
            alasan = (prompt('Alasan minggu tidak efektif:') || '').trim();
          }
          if (!alasan) {
            tampilGalat('Alasan wajib diisi supaya tanda minggu ini jelas sebabnya.');
            return;
          }
          try {
            const data = await kirim(dasar + '/minggu-manual', 'POST', {
              semester_ke: parseInt(tombol.dataset.semester, 10),
              tanggal_mulai: tombol.dataset.tandaiMinggu,
              alasan: alasan
            });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      document.querySelectorAll('[data-cabut-minggu]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          try {
            const data = await kirim(dasar + '/minggu-manual/hapus', 'POST', {
              semester_ke: parseInt(tombol.dataset.semester, 10),
              tanggal_mulai: tombol.dataset.cabutMinggu
            });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      // Draf TP dari AI: tampil bercentang, guru memilih.
      let drafAi = [];
      document.querySelectorAll('[data-ai-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', async function () {
          tombol.disabled = true;
          try {
            const data = await kirim(dasar + '/ai-tp', 'POST', {
              capaian_pembelajaran_id: parseInt(tombol.dataset.aiTp, 10)
            });
            drafAi = data.items || [];
            const daftar = document.getElementById('ai-daftar');
            daftar.textContent = '';
            drafAi.forEach(function (item, i) {
              const baris = document.createElement('div');
              baris.className = 'd-flex gap-2 align-items-start border rounded p-2 mb-2';
              const centang = document.createElement('input');
              centang.type = 'checkbox';
              centang.className = 'form-check-input mt-1';
              centang.checked = true;
              centang.dataset.aiPilih = String(i);
              const teks = document.createElement('textarea');
              teks.className = 'form-control form-control-sm';
              teks.rows = 2;
              teks.maxLength = 160;
              teks.value = item.teks;
              teks.dataset.aiTeks = String(i);
              baris.appendChild(centang);
              baris.appendChild(teks);
              daftar.appendChild(baris);
            });
            bukaModal('modal-ai-tp');
          } catch (e) {
            tampilGalat(e.message);
          } finally {
            tombol.disabled = false;
          }
        });
      });

      document.getElementById('ai-terapkan').addEventListener('click', async function () {
        const terpilih = [];
        document.querySelectorAll('[data-ai-pilih]').forEach(function (centang) {
          if (!centang.checked) return;
          const i = parseInt(centang.dataset.aiPilih, 10);
          const teks = document.querySelector('[data-ai-teks="' + i + '"]');
          terpilih.push({
            teks: teks ? teks.value : drafAi[i].teks,
            elemen: drafAi[i].elemen,
            capaian_pembelajaran_id: drafAi[i].capaian_pembelajaran_id
          });
        });
        if (!terpilih.length) {
          tampilGalat('Centang dulu draf TP yang ingin diterapkan.');
          return;
        }
        try {
          const data = await kirim(dasar + '/ai-tp/terapkan', 'POST', {
            semester_ke: parseInt(document.getElementById('ai-semester').value, 10),
            items_json: JSON.stringify(terpilih)
          });
          tutupModal('modal-ai-tp');
          tampilSukses(data.message);
        } catch (e) {
          tampilGalat(e.message);
        }
      });

      // Rencana pembelajaran satu TP: buka, simpan, hapus,
      // draf AI, dan jadikan asesmennya penilaian sumatif.
      function isiRencana(rencana) {
        document.querySelectorAll('[data-rencana-isi]').forEach(function (el) {
          el.value = (rencana && rencana[el.dataset.rencanaIsi]) || '';
          el.disabled = !bisaUbah;
        });
      }

      document.querySelectorAll('[data-rencana-tp]').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
          const id = tombol.dataset.rencanaTp;
          const data = rencanaTp[id] || {};
          document.getElementById('rencana-tp-id').value = id;
          document.getElementById('rencana-tp-teks').textContent = data.teks || '';
          document.getElementById('rencana-catatan-ai').classList.add('d-none');
          isiRencana(data.rencana);
          const hapus = document.getElementById('rencana-hapus');
          if (hapus) {
            hapus.classList.toggle('d-none', !data.rencana);
          }
          const kotakPenilaian = document.getElementById('rencana-penilaian');
          if (kotakPenilaian) {
            const asesmenAda = !!(data.rencana
              && ((data.rencana.asesmen_bentuk || '').trim()
                || (data.rencana.asesmen_teks || '').trim()));
            kotakPenilaian.classList.toggle(
              'd-none',
              !(asesmenAda && !data.penilaian && data.semester_ke === semesterKeSesi)
            );
          }
          const sudahPenilaian = document.getElementById('rencana-sudah-penilaian');
          if (sudahPenilaian) {
            sudahPenilaian.classList.toggle('d-none', !data.penilaian);
          }
          bukaModal('modal-rencana');
        });
      });

      const tombolSimpanRencana = document.getElementById('rencana-simpan');
      if (tombolSimpanRencana) {
        tombolSimpanRencana.addEventListener('click', async function () {
          const id = document.getElementById('rencana-tp-id').value;
          const isi = {};
          document.querySelectorAll('[data-rencana-isi]').forEach(function (el) {
            isi[el.dataset.rencanaIsi] = el.value || null;
          });
          try {
            const data = await kirim(dasar + '/tp/' + id + '/rencana', 'POST', isi);
            tutupModal('modal-rencana');
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      }

      const tombolHapusRencana = document.getElementById('rencana-hapus');
      if (tombolHapusRencana) {
        tombolHapusRencana.addEventListener('click', async function () {
          if (!(await konfirmasi('Hapus Rencana', 'Rencana pembelajaran TP ini dihapus. TP dan penilaiannya tidak ikut terhapus. Lanjutkan?', 'Ya, Hapus'))) return;
          const id = document.getElementById('rencana-tp-id').value;
          try {
            const data = await kirim(dasar + '/tp/' + id + '/rencana', 'DELETE', null);
            tutupModal('modal-rencana');
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      }

      const tombolDrafAiRencana = document.getElementById('rencana-draf-ai');
      if (tombolDrafAiRencana) {
        tombolDrafAiRencana.addEventListener('click', async function () {
          const id = document.getElementById('rencana-tp-id').value;
          tombolDrafAiRencana.disabled = true;
          try {
            const data = await kirim(dasar + '/tp/' + id + '/rencana/ai', 'POST', {});
            isiRencana(data.rencana);
            document.getElementById('rencana-catatan-ai').classList.remove('d-none');
            if (notyf) notyf.success(data.message);
          } catch (e) {
            tampilGalat(e.message);
          } finally {
            tombolDrafAiRencana.disabled = false;
          }
        });
      }

      const tombolBuatPenilaian = document.getElementById('rencana-buat-penilaian');
      if (tombolBuatPenilaian) {
        tombolBuatPenilaian.addEventListener('click', async function () {
          const id = document.getElementById('rencana-tp-id').value;
          const batas = document.getElementById('rencana-batas').value;
          const bobot = document.getElementById('rencana-bobot').value;
          if (batas === '' || bobot === '') {
            tampilGalat('Isi batas dan bobot penilaian dulu.');
            return;
          }
          try {
            const data = await kirim(dasar + '/tp/' + id + '/asesmen/penilaian', 'POST', {
              batas: parseFloat(batas),
              bobot: parseFloat(bobot)
            });
            tutupModal('modal-rencana');
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      }
    });
  </script>
@endsection
