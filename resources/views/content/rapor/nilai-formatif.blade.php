@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Formatif')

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
        Input Nilai Formatif — {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
      </h5>
      <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Nilai formatif per Tujuan Pembelajaran, sebagai catatan pemantauan proses belajar.
        Sesuai aturan Kurikulum Merdeka, nilai ini <strong>tidak masuk nilai rapor</strong>.
        Arahkan kursor ke judul kolom untuk membaca ringkasan TP-nya. Kosongkan sel untuk menghapus nilainya.
      </p>
      @if ($tps->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada TP untuk mapel ini pada Kelas {{ $pengampu->rombel?->tingkat }} (Fase {{ $fase }}) semester ini.
          Tambahkan dulu di menu <strong>Tujuan Pembelajaran</strong>.
        </div>
      @endif
    </div>
  </div>

  @if ($tps->isNotEmpty())
    <form method="POST" action="{{ route('rapor.nilai.formatif.simpan', $pengampu->id) }}">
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
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Nilai Formatif</button>
        </div>
      </div>
    </form>
  @endif

@endsection
