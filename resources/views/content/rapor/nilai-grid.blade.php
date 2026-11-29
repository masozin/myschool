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
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
        (Fase {{ $fase }}, {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})
      </h5>
      <a href="{{ route('rapor.nilai') }}" class="btn btn-outline-secondary btn-sm">Daftar Pengampu</a>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Guru: {{ $pengampu->ptk?->nama_ptk ?? '-' }}. Halaman ini adalah <strong>pratinjau</strong> nilai.
        Pengisian dilakukan lewat tombol di bawah: nilai sumatif diisi per penilaian (target capaian,
        batas, dan bobot diatur di sana), formatif hanya catatan pemantauan dan tidak masuk nilai rapor.
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('rapor.nilai.sumatif', $pengampu->id) }}" class="btn btn-primary">Input Nilai Sumatif</a>
        <a href="{{ route('rapor.nilai.sumatif_akhir', $pengampu->id) }}" class="btn btn-primary">Input Nilai Sumatif Akhir</a>
        <a href="{{ route('rapor.nilai.formatif', $pengampu->id) }}" class="btn btn-outline-primary">Input Nilai Formatif</a>
      </div>
      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada penilaian sumatif untuk pengampu ini. Tekan <strong>Input Nilai Sumatif</strong> lalu
          <strong>Tambah Penilaian</strong> untuk membuat penilaian pertama (pilih target capaiannya di sana).
        </div>
      @endif
      @if ($tps->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada TP untuk mapel ini pada Kelas {{ $pengampu->rombel?->tingkat }} (Fase {{ $fase }}) semester ini —
          nilai formatif belum bisa diisi. Tambahkan dulu di menu <strong>Tujuan Pembelajaran</strong>.
        </div>
      @endif
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Pratinjau Nilai</h5></div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Nama</th>
              <th style="width:10rem">Nilai Sumatif</th>
              <th style="width:11rem">Nilai Sumatif Akhir</th>
              <th style="width:10rem">Nilai Rapor</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                <td>{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sumatif'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sumatif'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td>{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sa'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sa'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td>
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
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="text-muted mb-0">
        Nilai Sumatif adalah rata-rata tertimbang bobot dari semua penilaian sumatif siswa.
        Nilai Rapor pratinjau adalah gabungan rata Nilai Sumatif dan Nilai Sumatif Akhir —
        tekan tombol Hitung di bawah untuk menyimpannya sebagai nilai akhir beserta deskripsinya.
      </p>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Nilai Akhir &amp; Deskripsi Capaian</h5></div>
    <div class="card-body">
      <form method="POST" action="{{ route('rapor.nilai.hitung', $pengampu->id) }}" class="d-flex flex-wrap gap-3 align-items-center mb-4">
        @csrf
        <button type="submit" class="btn btn-success">Hitung Nilai Akhir &amp; Susun Deskripsi</button>
        <label class="form-check mb-0">
          <input type="checkbox" name="susun_ulang" value="1" class="form-check-input">
          <span class="form-check-label">Susun ulang deskripsi yang sudah ada (menimpa suntingan guru)</span>
        </label>
      </form>

      @if ($akhir === [])
        <p class="text-muted mb-0">Belum ada nilai akhir. Isi nilai sumatif lewat tombol di atas, lalu tekan tombol hitung.</p>
      @endif
      @if ($akhir !== [])
        <form method="POST" action="{{ route('rapor.nilai.akhir', $pengampu->id) }}">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead>
                <tr><th>Siswa</th><th style="width:8rem">Nilai Akhir</th><th>Deskripsi Capaian (dapat disunting)</th><th style="width:7rem">Status</th></tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  @if (isset($akhir[$a->id]))
                    <tr>
                      <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                      <td>
                        <input type="number" step="1" min="0" max="100" class="form-control form-control-sm"
                          name="akhir[{{ $a->id }}][nilai]" value="{{ $akhir[$a->id]->nilai_akhir }}"
                          @if ($akhir[$a->id]->status === 'final') disabled @endif>
                      </td>
                      <td>
                        <textarea class="form-control form-control-sm" rows="3"
                          name="akhir[{{ $a->id }}][deskripsi]"
                          @if ($akhir[$a->id]->status === 'final') disabled @endif>{{ $akhir[$a->id]->deskripsi }}</textarea>
                      </td>
                      <td>
                        @if ($akhir[$a->id]->status === 'final')
                          <span class="badge bg-success">FINAL</span>
                        @endif
                        @if ($akhir[$a->id]->status !== 'final')
                          <span class="badge bg-secondary">Draf</span>
                        @endif
                      </td>
                    </tr>
                  @endif
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Nilai Akhir &amp; Deskripsi</button>
        </form>
      @endif
    </div>
  </div>

@endsection
