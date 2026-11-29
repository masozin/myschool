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
    Anda sedang mengelola <strong>Deskripsi Capaian</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
    Halaman ini hanya mengatur deskripsi — <strong>nilai akhir tidak diubah di sini</strong>.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Deskripsi Capaian</h5>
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

      <p class="text-muted">
        <strong>Tingkat capaian</strong> setiap siswa terpilih <strong>otomatis</strong> mengikuti ketercapaian
        nilai batas penilaiannya: semua mencapai batas → Baik (atau Sangat Baik bila nilai akhirnya mencapai
        ambang), separuh atau lebih mencapai → Cukup, selain itu Kurang. Kamu dapat memilih tingkat lain
        secara manual lewat radio — pilihan manual tidak ditimpa hitung ulang — atau mengembalikannya ke
        otomatis dengan tombol <strong>Reset</strong>. Mengubah pilihan tingkat akan menyusun ulang teks
        deskripsi saat disimpan; teks juga tetap dapat disunting langsung.
      </p>

      @if ($akhir === [])
        <p class="text-muted mb-0">Belum ada nilai akhir. Isi nilai sumatif dulu lewat halaman pratinjau, lalu tekan tombol hitung di atas.</p>
      @endif
      @if ($akhir !== [])
        <form method="POST" action="{{ route('rapor.nilai.akhir', $pengampu->id) }}">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
              <thead>
                <tr>
                  <th>Siswa</th>
                  <th style="width:6rem">Nilai Akhir</th>
                  <th style="width:15rem">Tingkat Capaian</th>
                  <th>Deskripsi Capaian (dapat disunting)</th>
                  <th style="width:7rem">Status</th>
                  <th style="width:5rem">Reset</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  @if (isset($akhir[$a->id]))
                    <tr>
                      <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                      <td><strong>{{ $akhir[$a->id]->nilai_akhir !== null ? rtrim(rtrim(number_format((float) $akhir[$a->id]->nilai_akhir, 2, '.', ''), '0'), '.') : '-' }}</strong></td>
                      <td>
                        @foreach (['sangat_baik' => 'Sangat Baik', 'baik' => 'Baik', 'cukup' => 'Cukup', 'kurang' => 'Kurang'] as $val => $label)
                          <label class="form-check form-check-inline me-2">
                            <input type="radio" class="form-check-input" name="tingkat[{{ $a->id }}]" value="{{ $val }}"
                              @if (($akhir[$a->id]->tingkat_deskripsi ?? $tingkatAuto[$a->id]) === $val) checked @endif
                              @if ($akhir[$a->id]->status === 'final') disabled @endif>
                            <span class="form-check-label">{{ $label }}</span>
                          </label>
                        @endforeach
                        <div class="text-muted" style="font-size:.75rem">
                          Otomatis: {{ ['sangat_baik' => 'Sangat Baik', 'baik' => 'Baik', 'cukup' => 'Cukup', 'kurang' => 'Kurang'][$tingkatAuto[$a->id]] ?? '-' }}
                          @if ($akhir[$a->id]->deskripsi_manual)
                            · <span class="badge bg-warning text-dark">Manual</span>
                          @endif
                        </div>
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
                      <td>
                        @if ($akhir[$a->id]->status !== 'final')
                          <button type="submit" class="btn btn-outline-secondary btn-sm" form="form-reset-{{ $a->id }}" title="Kembalikan tingkat & deskripsi ke otomatis">Reset</button>
                        @endif
                      </td>
                    </tr>
                  @endif
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Pengaturan Deskripsi</button>
        </form>

        @foreach ($anggota as $a)
          @if (isset($akhir[$a->id]) && $akhir[$a->id]->status !== 'final')
            <form method="POST" id="form-reset-{{ $a->id }}" action="{{ route('rapor.nilai.deskripsi.reset', $pengampu->id) }}"
              onsubmit="return confirm('Reset tingkat & deskripsi siswa ini ke otomatis?')">
              @csrf
              <input type="hidden" name="anggota_id" value="{{ $a->id }}">
            </form>
          @endif
        @endforeach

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
