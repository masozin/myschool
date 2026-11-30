@extends('layouts/layoutMaster')

@section('title', 'Lengkapi Rapor Kelas')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">{{ $rombel->nama_rombel }} — Wali: {{ $rombel->ptk?->nama_ptk ?? '-' }} ({{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})</h5>
      <a href="{{ route('rapor.kelas') }}" class="btn btn-outline-secondary btn-sm">Daftar Rombel</a>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">1. Kegiatan Kokurikuler Rombel</h5></div>
    <div class="card-body">
      <form method="POST" action="{{ route('rapor.kelas.kegiatan', $rombel->id) }}" class="row g-3">
        @csrf
        <div class="col-md-5">
          <div class="form-floating form-floating-outline">
            <input type="text" name="nama_kegiatan" id="kegiatan-nama" class="form-control" maxlength="250" required
              value="{{ $kegiatan?->nama_kegiatan }}" placeholder="Nama Kegiatan">
            <label for="kegiatan-nama">Nama Kegiatan</label>
          </div>
        </div>
        <div class="col-md-7">
          <div class="form-floating form-floating-outline">
            <input type="text" name="deskripsi" id="kegiatan-deskripsi" class="form-control" value="{{ $kegiatan?->deskripsi }}" placeholder="Deskripsi Kegiatan (catatan internal)">
            <label for="kegiatan-deskripsi">Deskripsi Kegiatan (catatan internal)</label>
          </div>
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-primary" @if (!$bolehUbah) disabled @endif>Simpan Kegiatan</button>
        </div>
      </form>
    </div>
  </div>

  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Data per Siswa</h5>
    <small class="text-muted">Kokurikuler diisi koordinator &amp; ekstrakurikuler diisi pembina — di sini tampil hasilnya. Kehadiran, catatan, dan keputusan diisi lewat tombol pada kartu siswa.</small>
  </div>

  <div class="row">
    @foreach ($anggota as $a)
      <div class="col-md-6 col-xl-4 mb-4">
        <div class="card h-100 shadow-sm">
          <div class="card-body pb-2">
            <div class="d-flex align-items-center gap-3 mb-3">
              <span class="flex-shrink-0" style="width:44px;height:44px;border-radius:50%;background:#7367f0;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:1.05rem">{{ strtoupper(substr($a->siswa?->nama_siswa ?? '?', 0, 1)) }}</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">{{ $a->siswa?->nama_siswa ?? '-' }}</div>
                <small class="text-muted">NISN {{ $a->siswa?->nisn ?? '-' }}</small>
              </div>
              <a href="{{ route('rapor.cetak.siswa', $a->id) }}" target="_blank" class="btn btn-icon btn-outline-secondary btn-sm rounded-pill" title="Cetak Rapor">
                <i class="ri ri-printer-line"></i>
              </a>
            </div>

            <div class="mb-2">
              <small class="text-muted d-block fw-semibold">Kokurikuler</small>
              <small>{{ $narasi[$a->id] ?? '— belum ada deskripsi dari koordinator —' }}</small>
            </div>
            <div class="mb-3">
              <small class="text-muted d-block fw-semibold">Ekstrakurikuler</small>
              @if (!empty($nilaiEkskul[$a->id]))
                @foreach ($nilaiEkskul[$a->id] as $ne)
                  <small class="d-block"><strong>{{ $ne->kelasEkskul?->nama ?? $ne->ekskul?->nama ?? 'Ekskul' }}</strong>
                    @if ($ne->predikat)
                      <span class="badge bg-label-secondary">{{ $ne->predikat }}</span>
                    @endif
                    — {{ $ne->keterangan ?? 'belum ada keterangan dari pembina' }}</small>
                @endforeach
              @endif
              @if (empty($nilaiEkskul[$a->id]))
                <small>— tidak mengikuti ekskul / belum dinilai —</small>
              @endif
            </div>

            <div class="d-flex flex-wrap gap-1">
              <span class="badge bg-label-info">Sakit {{ $pelengkap[$a->id]->hadir_sakit ?? $hadirHitung[$a->id]['sakit'] }} · Izin {{ $pelengkap[$a->id]->hadir_izin ?? $hadirHitung[$a->id]['izin'] }} · Alpa {{ $pelengkap[$a->id]->hadir_alpa ?? $hadirHitung[$a->id]['alpa'] }}</span>
              @if (!empty($pelengkap[$a->id]->catatan_wali))
                <span class="badge bg-label-success">Catatan terisi</span>
              @endif
              @if (empty($pelengkap[$a->id]->catatan_wali))
                <span class="badge bg-label-secondary">Catatan kosong</span>
              @endif
              @if ($semesterGenap)
                @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'naik')
                  <span class="badge bg-label-success">Naik kelas</span>
                @endif
                @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'tidak_naik')
                  <span class="badge bg-label-danger">Tidak naik</span>
                @endif
                @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'lulus')
                  <span class="badge bg-label-success">Lulus</span>
                @endif
                @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'tidak_lulus')
                  <span class="badge bg-label-danger">Tidak lulus</span>
                @endif
                @if (empty($pelengkap[$a->id]->kenaikan_status))
                  <span class="badge bg-label-warning">Keputusan belum diisi</span>
                @endif
              @endif
            </div>
          </div>
          <div class="card-footer d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-primary btn-aksi-hadir" data-bs-toggle="modal" data-bs-target="#modal-kehadiran"
              data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '' }}"
              data-sakit="{{ $pelengkap[$a->id]->hadir_sakit ?? '' }}" data-izin="{{ $pelengkap[$a->id]->hadir_izin ?? '' }}" data-alpa="{{ $pelengkap[$a->id]->hadir_alpa ?? '' }}"
              data-hitung-sakit="{{ $hadirHitung[$a->id]['sakit'] }}" data-hitung-izin="{{ $hadirHitung[$a->id]['izin'] }}" data-hitung-alpa="{{ $hadirHitung[$a->id]['alpa'] }}"
              @if (!$bolehUbah) disabled @endif>
              <i class="ri ri-calendar-check-line me-1"></i>Kehadiran</button>
            <button type="button" class="btn btn-sm btn-outline-primary btn-aksi-catatan" data-bs-toggle="modal" data-bs-target="#modal-catatan"
              data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '' }}"
              data-catatan="{{ $pelengkap[$a->id]->catatan_wali ?? '' }}"
              @if (!$bolehUbah) disabled @endif>
              <i class="ri ri-sticky-note-line me-1"></i>Catatan Wali Kelas</button>
            @if ($semesterGenap && !$kelasAkhir)
              <button type="button" class="btn btn-sm btn-outline-success btn-aksi-keputusan" data-bs-toggle="modal" data-bs-target="#modal-kenaikan"
                data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '' }}"
                data-status="{{ $pelengkap[$a->id]->kenaikan_status ?? '' }}" data-teks="{{ $pelengkap[$a->id]->kenaikan_teks ?? '' }}"
                @if (!$bolehUbah) disabled @endif>
                <i class="ri ri-arrow-up-circle-line me-1"></i>Kenaikan Kelas</button>
            @endif
            @if ($semesterGenap && $kelasAkhir)
              <button type="button" class="btn btn-sm btn-outline-success btn-aksi-keputusan" data-bs-toggle="modal" data-bs-target="#modal-kelulusan"
                data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '' }}"
                data-status="{{ $pelengkap[$a->id]->kenaikan_status ?? '' }}" data-teks="{{ $pelengkap[$a->id]->kenaikan_teks ?? '' }}"
                @if (!$bolehUbah) disabled @endif>
                <i class="ri ri-graduation-cap-line me-1"></i>Kelulusan</button>
            @endif
          </div>
        </div>
      </div>
    @endforeach
  </div>

  {{-- ── Modal Kehadiran ─────────────────────────────────────────── --}}
  <div class="modal fade" id="modal-kehadiran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ route('rapor.kelas.pelengkap-satu', $rombel->id) }}">
        @csrf
        <input type="hidden" name="bagian" value="kehadiran">
        <input type="hidden" name="anggota_id" class="f-anggota">
        <div class="modal-header">
          <h5 class="modal-title">Kehadiran — <span class="f-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted">Angka di keterangan adalah hitungan otomatis dari presensi. Isi kotaknya hanya bila ingin menimpa angka itu di rapor; kosong = pakai hitungan presensi.</p>
          <div class="form-floating form-floating-outline mb-3">
            <input type="number" name="sakit" id="hadir-sakit" class="form-control" min="0" placeholder="Sakit">
            <label for="hadir-sakit">Sakit</label>
          </div>
          <div class="form-text mb-3">Presensi: <span class="f-hitung-sakit"></span> hari</div>
          <div class="form-floating form-floating-outline mb-3">
            <input type="number" name="izin" id="hadir-izin" class="form-control" min="0" placeholder="Izin">
            <label for="hadir-izin">Izin</label>
          </div>
          <div class="form-text mb-3">Presensi: <span class="f-hitung-izin"></span> hari</div>
          <div class="form-floating form-floating-outline mb-3">
            <input type="number" name="alpa" id="hadir-alpa" class="form-control" min="0" placeholder="Tanpa Keterangan">
            <label for="hadir-alpa">Tanpa Keterangan</label>
          </div>
          <div class="form-text">Presensi: <span class="f-hitung-alpa"></span> hari</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  {{-- ── Modal Catatan Wali Kelas ────────────────────────────────── --}}
  <div class="modal fade" id="modal-catatan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ route('rapor.kelas.pelengkap-satu', $rombel->id) }}">
        @csrf
        <input type="hidden" name="bagian" value="catatan">
        <input type="hidden" name="anggota_id" class="f-anggota">
        <div class="modal-header">
          <h5 class="modal-title">Catatan Wali Kelas — <span class="f-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline">
            <textarea name="catatan" id="catatan-wali" class="form-control" rows="4" placeholder="Catatan Wali Kelas" style="height:7rem"></textarea>
            <label for="catatan-wali">Catatan Wali Kelas</label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  {{-- ── Modal Kenaikan Kelas ────────────────────────────────────── --}}
  <div class="modal fade" id="modal-kenaikan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ route('rapor.kelas.pelengkap-satu', $rombel->id) }}">
        @csrf
        <input type="hidden" name="bagian" value="kenaikan">
        <input type="hidden" name="anggota_id" class="f-anggota">
        <div class="modal-header">
          <h5 class="modal-title">Kenaikan Kelas — <span class="f-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <select name="status" id="kenaikan-status" class="form-select">
              <option value="">— belum diputuskan —</option>
              <option value="naik">Naik</option>
              <option value="tidak_naik">Tidak Naik</option>
            </select>
            <label for="kenaikan-status">Keputusan</label>
          </div>
          <div class="form-floating form-floating-outline">
            <input type="text" name="teks" id="kenaikan-teks" class="form-control" maxlength="250" placeholder="Teks Keterangan (opsional)">
            <label for="kenaikan-teks">Teks Keterangan (opsional)</label>
          </div>
          <div class="form-text mt-2">Kosong = teks otomatis, mis. "Naik ke kelas {{ ['I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'][(int) $rombel->tingkat] ?? '' }}".</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  {{-- ── Modal Kelulusan ─────────────────────────────────────────── --}}
  <div class="modal fade" id="modal-kelulusan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" method="POST" action="{{ route('rapor.kelas.pelengkap-satu', $rombel->id) }}">
        @csrf
        <input type="hidden" name="bagian" value="kelulusan">
        <input type="hidden" name="anggota_id" class="f-anggota">
        <div class="modal-header">
          <h5 class="modal-title">Kelulusan — <span class="f-nama"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="form-floating form-floating-outline mb-3">
            <select name="status" id="kelulusan-status" class="form-select">
              <option value="">— belum diputuskan —</option>
              <option value="lulus">Lulus</option>
              <option value="tidak_lulus">Tidak Lulus</option>
            </select>
            <label for="kelulusan-status">Keputusan</label>
          </div>
          <div class="form-floating form-floating-outline">
            <input type="text" name="teks" id="kelulusan-teks" class="form-control" maxlength="250" placeholder="Teks Keterangan (opsional)">
            <label for="kelulusan-teks">Teks Keterangan (opsional)</label>
          </div>
          <div class="form-text mt-2">Kosong = teks otomatis "Lulus" / "Tidak Lulus".</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    (function () {
      function isiModal(btn, modalId, pengisi) {
        var modal = document.getElementById(modalId);
        if (!modal) return;
        modal.querySelector('.f-anggota').value = btn.dataset.anggota;
        modal.querySelector('.f-nama').textContent = btn.dataset.nama || '';
        pengisi(modal, btn.dataset);
      }
      document.querySelectorAll('.btn-aksi-hadir').forEach(function (btn) {
        btn.addEventListener('click', function () {
          isiModal(btn, 'modal-kehadiran', function (modal, d) {
            modal.querySelector('[name="sakit"]').value = d.sakit || '';
            modal.querySelector('[name="izin"]').value = d.izin || '';
            modal.querySelector('[name="alpa"]').value = d.alpa || '';
            modal.querySelector('.f-hitung-sakit').textContent = d.hitungSakit;
            modal.querySelector('.f-hitung-izin').textContent = d.hitungIzin;
            modal.querySelector('.f-hitung-alpa').textContent = d.hitungAlpa;
          });
        });
      });
      document.querySelectorAll('.btn-aksi-catatan').forEach(function (btn) {
        btn.addEventListener('click', function () {
          isiModal(btn, 'modal-catatan', function (modal, d) {
            modal.querySelector('[name="catatan"]').value = d.catatan || '';
          });
        });
      });
      document.querySelectorAll('.btn-aksi-keputusan').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var target = btn.dataset.bsTarget === '#modal-kenaikan' ? 'modal-kenaikan' : 'modal-kelulusan';
          isiModal(btn, target, function (modal, d) {
            modal.querySelector('[name="status"]').value = d.status || '';
            modal.querySelector('[name="teks"]').value = d.teks || '';
          });
        });
      });
    })();
  </script>

@endsection
