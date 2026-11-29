@extends('layouts/layoutMaster')

@section('title', 'Kisi Nilai Rapor')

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
      <p class="text-muted mb-0">
        Guru: {{ $pengampu->ptk?->nama_ptk ?? '-' }}. Kolom TP adalah nilai <strong>formatif</strong> per
        Tujuan Pembelajaran (arahkan kursor ke judul kolom untuk membaca ringkasannya). Kolom
        <strong>Sumatif</strong> diisi per <strong>Target Capaian</strong> (arahkan kursor ke judul kolom
        untuk membaca teks targetnya), ditambah satu <strong>Sumatif Akhir</strong> (SAS).
        Nilai akhir rapor dihitung <strong>murni dari nilai sumatif</strong> — nilai formatif hanya
        catatan pemantauan dan tidak masuk nilai rapor. Kosongkan sel untuk menghapus nilainya.
      </p>
      @if ($tps->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada TP untuk mapel ini pada Kelas {{ $pengampu->rombel?->tingkat }} (Fase {{ $fase }}) semester ini — nilai formatif belum bisa diisi.
          Tambahkan dulu di menu <strong>Tujuan Pembelajaran</strong>. Nilai sumatif tetap dapat diisi.
        </div>
      @endif
      @if ($targets->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada Target Capaian untuk mapel ini pada Kelas {{ $pengampu->rombel?->tingkat }} semester ini — nilai sumatif per target belum bisa diisi.
          Susun dulu di menu <strong>Target Capaian</strong>. Nilai Sumatif Akhir tetap dapat diisi.
        </div>
      @endif
    </div>
  </div>

  <form method="POST" action="{{ route('rapor.nilai.simpan', $pengampu->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle">
            <thead>
              <tr>
                <th style="min-width:13rem">Siswa</th>
                @foreach ($tps as $tp)
                  <th style="min-width:6.5rem" title="{{ $tp->ringkasan }}">TP {{ $tp->urutan + 1 }}</th>
                @endforeach
                @foreach ($targets as $t)
                  <th style="min-width:6.5rem" title="{{ $t->teks }}{{ $t->batas !== null ? ' (batas ketercapaian: ' . rtrim(rtrim(number_format((float) $t->batas, 2, '.', ''), '0'), '.') . ')' : '' }}">Sumatif {{ $t->kode ?: $loop->iteration }}</th>
                @endforeach
                @if ($adaSumatifUmum)
                  <th style="min-width:6.5rem" title="Nilai sumatif lama sebelum model target capaian">Sumatif (lama)</th>
                @endif
                <th style="min-width:6.5rem">Sumatif Akhir</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                <tr>
                  <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                  @foreach ($tps as $tp)
                    <td>
                      <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                        name="formatif[{{ $a->id }}][{{ $tp->id }}]"
                        value="{{ $nilai[$a->id]['F'][$tp->id] ?? '' }}">
                    </td>
                  @endforeach
                  @foreach ($targets as $t)
                    <td>
                      <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                        name="sumatif_target[{{ $a->id }}][{{ $t->id }}]"
                        value="{{ $nilai[$a->id]['S'][$t->id] ?? '' }}">
                    </td>
                  @endforeach
                  @if ($adaSumatifUmum)
                    <td>
                      <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                        name="sumatif[{{ $a->id }}]" value="{{ $nilai[$a->id]['S0'] ?? '' }}">
                    </td>
                  @endif
                  <td>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                      name="sumatif_akhir[{{ $a->id }}]" value="{{ $nilai[$a->id]['SA'] ?? '' }}">
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Nilai</button>
      </div>
    </div>
  </form>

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
        <p class="text-muted mb-0">Belum ada nilai akhir. Isi nilai di kisi, simpan, lalu tekan tombol hitung di atas.</p>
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
                          <span class="badge bg-label-warning">Draf</span>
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
