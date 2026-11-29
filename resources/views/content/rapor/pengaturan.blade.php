@extends('layouts/layoutMaster')

@section('title', 'Pengaturan Rapor')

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
      <h5 class="card-title mb-0">Pengaturan Rapor</h5>
      <form method="GET" action="{{ route('rapor.pengaturan') }}" class="d-flex gap-2">
        <select name="sekolah" class="form-select form-select-sm">
          @foreach ($sekolahList as $s)
            <option value="{{ $s['id'] }}" @if ($sekolah && $s['id'] === $sekolah->id) selected @endif>{{ $s['nama'] }}</option>
          @endforeach
        </select>
        <button type="submit" class="btn btn-outline-primary btn-sm">Lihat</button>
      </form>
    </div>
    <div class="card-body">
      @if ($semester)
        <p class="text-muted mb-0">
          Semester aktif: <strong>{{ $semester->semester }} {{ $semester->tahun_pelajaran }}</strong>.
          Pengaturan nilai di bawah berlaku untuk semester ini; KKTP mengikuti semester ke-{{ $semesterKe }}
          ({{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}).
        </p>
      @endif
      @if (!$semester)
        <p class="text-danger mb-0">Belum ada data semester di MySchool.</p>
      @endif
    </div>
  </div>

  @if ($semester)
    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">Nilai Akhir, Tanggal &amp; Tanda Tangan</h5></div>
      <div class="card-body">
        <form method="POST" action="{{ route('rapor.pengaturan.simpan') }}" class="row g-3">
          @csrf
          <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
          <input type="hidden" name="semester_id" value="{{ $semester->id }}">
          <div class="col-md-2">
            <label class="form-label">Bobot Formatif (%)</label>
            <input type="number" name="bobot_formatif" class="form-control" min="0" max="100" value="{{ $pengaturan?->bobot_formatif ?? 50 }}" required>
          </div>
          <div class="col-md-2">
            <label class="form-label">Bobot Sumatif (%)</label>
            <input type="number" name="bobot_sumatif" class="form-control" min="0" max="100" value="{{ $pengaturan?->bobot_sumatif ?? 50 }}" required>
          </div>
          <div class="col-md-2">
            <label class="form-label">Ambang "Sangat Baik"</label>
            <input type="number" name="ambang_sangat_baik" class="form-control" min="0" max="100" step="0.01" value="{{ $pengaturan?->ambang_sangat_baik ?? 90 }}" required>
            <div class="form-text">Nilai TP ≥ ambang → "penguasaan yang sangat baik".</div>
          </div>
          <div class="col-md-3">
            <label class="form-label">Tanggal Rapor</label>
            <input type="date" name="tanggal_rapor" class="form-control" value="{{ $pengaturan?->tanggal_rapor?->format('Y-m-d') }}">
          </div>
          <div class="col-md-3">
            <label class="form-label">Tempat Tanda Tangan</label>
            <input type="text" name="tempat" class="form-control" maxlength="100" value="{{ $pengaturan?->tempat }}" placeholder="mis. Toto Rejo">
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
          </div>
        </form>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-header"><h5 class="card-title mb-0">KKTP per Mapel per Fase — Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5></div>
      <div class="card-body">
        <p class="text-muted">KKTP adalah ambang ketercapaian TP: nilai TP di bawah KKTP-nya menjadi bahan kalimat "Perlu penguatan". Kosongkan untuk menghapus.</p>
        <form method="POST" action="{{ route('rapor.pengaturan.kktp') }}">
          @csrf
          <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
          <input type="hidden" name="semester_ke" value="{{ $semesterKe }}">
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead>
                <tr><th>Mata Pelajaran</th><th style="width:10rem">Fase A</th><th style="width:10rem">Fase B</th><th style="width:10rem">Fase C</th></tr>
              </thead>
              <tbody>
                @foreach ($masters as $m)
                  <tr>
                    <td>{{ $m->nama }}</td>
                    <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="kktp[{{ $m->id }}][A]" value="{{ $kktpMap[$m->id]['A'] ?? '' }}"></td>
                    <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="kktp[{{ $m->id }}][B]" value="{{ $kktpMap[$m->id]['B'] ?? '' }}"></td>
                    <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" name="kktp[{{ $m->id }}][C]" value="{{ $kktpMap[$m->id]['C'] ?? '' }}"></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary">Simpan KKTP</button>
        </form>
      </div>
    </div>
  @endif

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Dimensi Profil Lulusan (Kokurikuler)</h5></div>
    <div class="card-body">
      <p class="text-muted">Daftar referensi nasional — berlaku untuk semua sekolah. Tambah/kurangi subdimensi mengikuti panduan yang dipakai sekolahmu.</p>
      @foreach ($dimensi as $d)
        <div class="border rounded p-3 mb-3">
          <div class="d-flex justify-content-between align-items-center">
            <strong>{{ $d->urutan }}. {{ $d->nama }}</strong>
            <form method="POST" action="{{ route('rapor.pengaturan.dimensi.destroy', $d->id) }}" onsubmit="return confirm('Hapus dimensi ini beserta subdimensinya?')">
              @csrf
              @method('DELETE')
              <button type="submit" class="btn btn-outline-danger btn-sm">Hapus Dimensi</button>
            </form>
          </div>
          <ul class="mb-2 mt-2">
            @foreach ($d->subdimensi as $sub)
              <li>
                {{ $sub->nama }}
                <form method="POST" action="{{ route('rapor.pengaturan.subdimensi.destroy', $sub->id) }}" class="d-inline" onsubmit="return confirm('Hapus subdimensi ini?')">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-1">hapus</button>
                </form>
              </li>
            @endforeach
            @if ($d->subdimensi->isEmpty())
              <li class="text-muted">Belum ada subdimensi — tambahkan lewat formulir di bawah ini.</li>
            @endif
          </ul>
          <form method="POST" action="{{ route('rapor.pengaturan.subdimensi.store') }}" class="d-flex gap-2">
            @csrf
            <input type="hidden" name="dimensi_id" value="{{ $d->id }}">
            <input type="text" name="nama" class="form-control form-control-sm" maxlength="255" placeholder="Nama subdimensi baru" required>
            <button type="submit" class="btn btn-outline-primary btn-sm">Tambah</button>
          </form>
        </div>
      @endforeach
      <form method="POST" action="{{ route('rapor.pengaturan.dimensi.store') }}" class="d-flex gap-2">
        @csrf
        <input type="text" name="nama" class="form-control" maxlength="150" placeholder="Nama dimensi baru" required>
        <button type="submit" class="btn btn-primary">Tambah Dimensi</button>
      </form>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Master Ekstrakurikuler</h5></div>
    <div class="card-body">
      @if ($ekskul->isEmpty())
        <p class="text-muted">Belum ada ekstrakurikuler untuk sekolah terpilih.</p>
      @endif
      @if ($ekskul->isNotEmpty())
        <ul class="mb-3">
          @foreach ($ekskul as $e)
            <li>
              {{ $e->nama }}
              <form method="POST" action="{{ route('rapor.pengaturan.ekskul.destroy', $e->id) }}" class="d-inline" onsubmit="return confirm('Hapus ekstrakurikuler ini?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link btn-sm text-danger p-0 ms-1">hapus</button>
              </form>
            </li>
          @endforeach
        </ul>
      @endif
      <form method="POST" action="{{ route('rapor.pengaturan.ekskul.store') }}" class="d-flex gap-2">
        @csrf
        <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
        <input type="text" name="nama" class="form-control" maxlength="150" placeholder="mis. Pramuka" required>
        <button type="submit" class="btn btn-primary">Tambah</button>
      </form>
    </div>
  </div>

@endsection
