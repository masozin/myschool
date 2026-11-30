@extends('layouts/layoutMaster')

@section('title', 'Pratinjau Nilai Rapor')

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
    <div class="card-header">
      <h5 class="card-title mb-0">
        {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
        (Fase {{ $fase }}, {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})
      </h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Guru: {{ $pengampu->ptk?->nama_ptk ?? '-' }}. Halaman ini adalah <strong>pratinjau</strong> nilai.
        Pengisian dilakukan lewat tombol di bawah. Nilai rapor adalah gabungan tertimbang dari nilai
        sumatif dan nilai sumatif akhir dengan bobot
        <strong>{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }} : {{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}</strong>
        — ubah lewat tombol Atur Bobot.
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('rapor.nilai.sumatif', $pengampu->id) }}" class="btn btn-primary"><i class="ri ri-edit-line me-1"></i>Input Nilai Sumatif</a>
        <a href="{{ route('rapor.nilai.sumatif_akhir', $pengampu->id) }}" class="btn btn-primary"><i class="ri ri-edit-line me-1"></i>Input Nilai Sumatif Akhir</a>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-bobot"><i class="ri ri-scales-line me-1"></i>Atur Bobot</button>
        <a href="{{ route('rapor.nilai.deskripsi', $pengampu->id) }}" class="btn btn-outline-primary"><i class="ri ri-file-text-line me-1"></i>Deskripsi &amp; Nilai Akhir</a>
        <a href="{{ route('rapor.nilai.impor', $pengampu->id) }}" class="btn btn-outline-primary"><i class="ri ri-upload-2-line me-1"></i>Impor Nilai</a>
      </div>
      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada penilaian sumatif untuk pengampu ini. Tekan <strong>Input Nilai Sumatif</strong> lalu
          <strong>Tambah Penilaian</strong> untuk membuat penilaian pertama (pilih target capaiannya di sana).
        </div>
      @endif
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Pratinjau Nilai</h5></div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Nama</th>
              <th class="text-end" style="width:7rem">Sumatif</th>
              <th class="text-end" style="width:7.5rem">Sumatif Akhir</th>
              <th class="text-end" style="width:8rem">Nilai Rapor</th>
              <th style="min-width:24rem">Deskripsi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sumatif'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sumatif'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sa'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sa'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">
                  @if (isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null)
                    <strong>{{ rtrim(rtrim(number_format((float) $akhir[$a->id]->nilai_akhir, 2, '.', ''), '0'), '.') }}</strong>
                    @if ($akhir[$a->id]->status === 'final')
                      <span class="badge bg-success">FINAL</span>
                    @endif
                  @endif
                  @if (!isset($akhir[$a->id]) || $akhir[$a->id]->nilai_akhir === null)
                    @if (isset($ringkasan[$a->id]) && $ringkasan[$a->id]['na'] !== null)
                      <span class="text-muted">{{ round($ringkasan[$a->id]['na']) }} (pratinjau)</span>
                    @endif
                    @if (!isset($ringkasan[$a->id]) || $ringkasan[$a->id]['na'] === null)
                      -
                    @endif
                  @endif
                </td>
                <td>
                  @if (isset($akhir[$a->id]) && $akhir[$a->id]->deskripsi)
                    <span class="text-muted" title="{{ $akhir[$a->id]->deskripsi }}">{{ \Illuminate\Support\Str::limit($akhir[$a->id]->deskripsi, 260) }}</span>
                  @endif
                  @if (!isset($akhir[$a->id]) || !$akhir[$a->id]->deskripsi)
                    <span class="text-muted">-</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="text-muted mb-0">
        Nilai Sumatif adalah rata-rata tertimbang bobot dari semua penilaian sumatif siswa.
        Nilai Rapor tersimpan dan dihitung ulang otomatis setiap kali nilai atau bobot disimpan —
        tanda "pratinjau" hanya muncul bila nilai akhir belum tersimpan. Kunci nilai dengan
        tombol Kirim di halaman <strong>Deskripsi &amp; Nilai Akhir</strong>.
      </p>
    </div>
  </div>

  {{-- Modal atur bobot --}}
  <div class="modal fade" id="modal-bobot" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.nilai.bobot', $pengampu->id) }}" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Atur Bobot Nilai</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted">
            Perbandingan antara nilai sumatif dan nilai sumatif akhir dalam membentuk nilai rapor
            untuk pengampu ini. Contoh: 60 dan 40 berarti nilai rapor = 60% nilai sumatif + 40% nilai sumatif akhir.
          </p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif</label>
              <input type="number" name="bobot_sumatif" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif Akhir</label>
              <input type="number" name="bobot_sumatif_akhir" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Bobot</button>
        </div>
      </form>
    </div>
  </div>

@endsection
