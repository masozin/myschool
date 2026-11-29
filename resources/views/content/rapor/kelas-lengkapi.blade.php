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
          <label class="form-label">Nama Kegiatan</label>
          <input type="text" name="nama_kegiatan" class="form-control" maxlength="250" required
            value="{{ $kegiatan?->nama_kegiatan }}" placeholder="mis. Belajar tatacara Shalat yang benar">
        </div>
        <div class="col-md-7">
          <label class="form-label">Deskripsi Kegiatan (catatan internal)</label>
          <input type="text" name="deskripsi" class="form-control" value="{{ $kegiatan?->deskripsi }}">
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-primary" @if (!$bolehUbah) disabled @endif>Simpan Kegiatan</button>
        </div>
      </form>
    </div>
  </div>

  <form method="POST" action="{{ route('rapor.kelas.kokurikuler', $rombel->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">2. Penilaian Kokurikuler per Subdimensi</h5></div>
      <div class="card-body">
        <p class="text-muted">Isi predikat per subdimensi untuk dimensi yang dinilai semester ini; kosongkan yang tidak dinilai. Narasi dapat disusun otomatis dari predikat (centang di bawah) lalu disunting per siswa.</p>
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle">
            <thead>
              <tr>
                <th style="min-width:12rem">Siswa</th>
                @foreach ($dimensi as $d)
                  @foreach ($d->subdimensi as $sub)
                    <th style="min-width:9rem" title="{{ $d->nama }}">{{ $sub->nama }}</th>
                  @endforeach
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  @foreach ($dimensi as $d)
                    @foreach ($d->subdimensi as $sub)
                      <td>
                        <select class="form-select form-select-sm" name="koku[{{ $a->id }}][{{ $sub->id }}]" @if (!$bolehUbah) disabled @endif>
                          <option value="">—</option>
                          @foreach ($predikatKoku as $p)
                            <option value="{{ $p }}" @if (($nilaiKoku[$a->id][$sub->id] ?? '') === $p) selected @endif>{{ $p }}</option>
                          @endforeach
                        </select>
                      </td>
                    @endforeach
                  @endforeach
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <h6 class="mt-4">Narasi Kokurikuler per Siswa</h6>
        @foreach ($anggota as $a)
          <div class="mb-3">
            <label class="form-label">{{ $a->siswa?->nama_siswa ?? '-' }}</label>
            <textarea class="form-control" rows="3" name="narasi[{{ $a->id }}]" @if (!$bolehUbah) disabled @endif>{{ $narasi[$a->id] ?? '' }}</textarea>
          </div>
        @endforeach

        <label class="form-check mb-3">
          <input type="checkbox" name="susun_narasi" value="1" class="form-check-input">
          <span class="form-check-label">Susun ulang semua narasi dari predikat saat menyimpan (menimpa isi kotak narasi)</span>
        </label>
        <br>
        <button type="submit" class="btn btn-primary" @if (!$bolehUbah) disabled @endif>Simpan Penilaian Kokurikuler</button>
      </div>
    </div>
  </form>

  <form method="POST" action="{{ route('rapor.kelas.ekskul', $rombel->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">3. Ekstrakurikuler</h5></div>
      <div class="card-body">
        @if ($ekskulList->isEmpty())
          <p class="text-muted mb-0">Belum ada master ekstrakurikuler aktif untuk sekolah ini — tambahkan di Pengaturan Rapor.</p>
        @endif
        @if ($ekskulList->isNotEmpty())
          <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th style="min-width:12rem">Siswa</th>
                  @foreach ($ekskulList as $e)
                    <th style="min-width:15rem">{{ $e->nama }} — Predikat &amp; Keterangan</th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  <tr>
                    <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                    @foreach ($ekskulList as $e)
                      <td>
                        <select class="form-select form-select-sm mb-1" name="ekskul[{{ $a->id }}][{{ $e->id }}][predikat]" @if (!$bolehUbah) disabled @endif>
                          <option value="">—</option>
                          @foreach (['SB', 'B', 'C', 'K'] as $p)
                            <option value="{{ $p }}" @if (($nilaiEkskul[$a->id][$e->id]->predikat ?? '') === $p) selected @endif>{{ $p }}</option>
                          @endforeach
                        </select>
                        <input type="text" class="form-control form-control-sm" name="ekskul[{{ $a->id }}][{{ $e->id }}][keterangan]"
                          value="{{ $nilaiEkskul[$a->id][$e->id]->keterangan ?? '' }}" placeholder="Keterangan naratif" @if (!$bolehUbah) disabled @endif>
                      </td>
                    @endforeach
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary" @if (!$bolehUbah) disabled @endif>Simpan Ekstrakurikuler</button>
        @endif
      </div>
    </div>
  </form>

  <form method="POST" action="{{ route('rapor.kelas.pelengkap', $rombel->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">4. Catatan Wali Kelas, Kenaikan &amp; Ketidakhadiran</h5></div>
      <div class="card-body">
        <p class="text-muted">Angka ketidakhadiran di dalam kurung adalah hitungan otomatis dari presensi. Isi kotaknya hanya bila ingin menimpa angka itu di rapor; kosong = pakai hitungan presensi.</p>
        @foreach ($anggota as $a)
          <div class="border rounded p-3 mb-3">
            <strong>{{ $a->siswa?->nama_siswa ?? '-' }}</strong>
            <a href="{{ route('rapor.cetak.siswa', $a->id) }}" target="_blank" class="btn btn-outline-secondary btn-sm float-end">Cetak Rapor</a>
            <div class="row g-3 mt-1">
              <div class="col-md-6">
                <label class="form-label">Catatan Wali Kelas</label>
                <textarea class="form-control" rows="2" name="lengkap[{{ $a->id }}][catatan]" @if (!$bolehUbah) disabled @endif>{{ $pelengkap[$a->id]->catatan_wali ?? '' }}</textarea>
              </div>
              <div class="col-md-3">
                <label class="form-label">Kenaikan (semester genap)</label>
                <select class="form-select" name="lengkap[{{ $a->id }}][kenaikan_status]" @if (!$bolehUbah) disabled @endif>
                  <option value="">—</option>
                  <option value="naik" @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'naik') selected @endif>Naik</option>
                  <option value="tidak_naik" @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'tidak_naik') selected @endif>Tidak Naik</option>
                  <option value="lulus" @if (($pelengkap[$a->id]->kenaikan_status ?? '') === 'lulus') selected @endif>Lulus</option>
                </select>
                <input type="text" class="form-control mt-2" name="lengkap[{{ $a->id }}][kenaikan_teks]"
                  value="{{ $pelengkap[$a->id]->kenaikan_teks ?? '' }}" placeholder="mis. Naik ke kelas VI" @if (!$bolehUbah) disabled @endif>
              </div>
              <div class="col-md-3">
                <label class="form-label">Sakit (presensi: {{ $hadirHitung[$a->id]['sakit'] }})</label>
                <input type="number" min="0" class="form-control" name="lengkap[{{ $a->id }}][sakit]" value="{{ $pelengkap[$a->id]->hadir_sakit ?? '' }}" @if (!$bolehUbah) disabled @endif>
                <label class="form-label mt-2">Izin (presensi: {{ $hadirHitung[$a->id]['izin'] }})</label>
                <input type="number" min="0" class="form-control" name="lengkap[{{ $a->id }}][izin]" value="{{ $pelengkap[$a->id]->hadir_izin ?? '' }}" @if (!$bolehUbah) disabled @endif>
                <label class="form-label mt-2">Tanpa Keterangan (presensi: {{ $hadirHitung[$a->id]['alpa'] }})</label>
                <input type="number" min="0" class="form-control" name="lengkap[{{ $a->id }}][alpa]" value="{{ $pelengkap[$a->id]->hadir_alpa ?? '' }}" @if (!$bolehUbah) disabled @endif>
              </div>
            </div>
          </div>
        @endforeach
        <button type="submit" class="btn btn-primary" @if (!$bolehUbah) disabled @endif>Simpan Catatan &amp; Pelengkap</button>
      </div>
    </div>
  </form>

@endsection
