@extends('layouts/layoutMaster')

@section('title', 'Deskripsi & Nilai Akhir')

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

  <div class="alert alert-info">
    Anda sedang mengelola <strong>Deskripsi &amp; Nilai Akhir</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Nilai Akhir &amp; Deskripsi Capaian</h5>
      <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
    </div>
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
        <p class="text-muted mb-0">Belum ada nilai akhir. Isi nilai sumatif dulu lewat halaman pratinjau, lalu tekan tombol hitung di atas.</p>
      @endif
      @if ($akhir !== [])
        <form method="POST" action="{{ route('rapor.nilai.akhir', $pengampu->id) }}">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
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

        <hr>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
          <p class="text-muted mb-0" style="max-width:38rem">
            Tombol <strong>Kirim</strong> mengunci salinan nilai akhir pengampu ini: semua nilai berstatus
            Draf menjadi FINAL dan tidak dapat diubah lagi. Pembukaan kunci dilakukan admin/operator
            lewat halaman Rapor Kelas.
          </p>
          <form method="POST" action="{{ route('rapor.nilai.kirim', $pengampu->id) }}"
            onsubmit="return confirm('Kirim dan kunci nilai akhir pengampu ini? Nilai berstatus Draf akan menjadi FINAL dan tidak dapat diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-warning"><i class="ri ri-send-plane-line me-1"></i>Kirim &amp; Kunci Nilai</button>
          </form>
        </div>
      @endif
    </div>
  </div>

@endsection
