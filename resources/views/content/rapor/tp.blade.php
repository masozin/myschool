@extends('layouts/layoutMaster')

@section('title', 'Tujuan Pembelajaran')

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
      <h5 class="card-title mb-0">Tujuan Pembelajaran (TP)</h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Bank TP dipakai bersama oleh semua rombel dalam satu fase. Setiap TP punya
        <strong>teks lengkap</strong> dan <strong>ringkasan</strong> — ringkasan inilah yang
        menjadi bahan kalimat Capaian Kompetensi di rapor ("Menunjukkan penguasaan …
        dalam &lt;ringkasan&gt;" / "Perlu penguatan dalam &lt;ringkasan&gt;"), jadi tulislah
        ringkasan sebagai potongan kalimat, mis. <em>"membaca dan menjelaskan pesan-pesan
        pokok Al-Qur'an Surah Ali 'Imran/3: 64"</em>.
      </p>

      <form method="GET" action="{{ route('rapor.tp') }}" class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="form-label">Sekolah</label>
          <select name="sekolah" class="form-select">
            @foreach ($sekolahList as $s)
              <option value="{{ $s['id'] }}" @if ($sekolah && $s['id'] === $sekolah->id) selected @endif>{{ $s['nama'] }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Mata Pelajaran</label>
          <select name="mapel" class="form-select">
            @foreach ($masters as $m)
              <option value="{{ $m->id }}" @if ($m->id === $mapelId) selected @endif>{{ $m->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Fase</label>
          <select name="fase" class="form-select">
            <option value="A" @if ($fase === 'A') selected @endif>A (Kelas 1–2)</option>
            <option value="B" @if ($fase === 'B') selected @endif>B (Kelas 3–4)</option>
            <option value="C" @if ($fase === 'C') selected @endif>C (Kelas 5–6)</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Semester</label>
          <select name="semester_ke" class="form-select">
            <option value="1" @if ($semesterKe === 1) selected @endif>Ganjil</option>
            <option value="2" @if ($semesterKe === 2) selected @endif>Genap</option>
          </select>
        </div>
        <div class="col-md-1">
          <button type="submit" class="btn btn-primary w-100">Lihat</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Daftar TP — Fase {{ $fase }}, Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5>
      <span class="badge bg-label-primary">{{ $tps->count() }} TP</span>
    </div>
    <div class="card-body">
      @if ($tps->isEmpty())
        <p class="text-muted mb-0">Belum ada TP untuk pilihan ini. Tambahkan lewat formulir di bawah, atau salin dari fase/semester lain.</p>
      @endif
      @if ($tps->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:4rem">Urutan</th>
                <th>Teks TP</th>
                <th>Ringkasan (bahan deskripsi)</th>
                <th style="width:11rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($tps as $tp)
                <tr>
                  <td>{{ $tp->urutan }}</td>
                  <td>{{ $tp->teks }}</td>
                  <td>{{ $tp->ringkasan }}</td>
                  <td>
                    <details>
                      <summary class="btn btn-outline-primary btn-sm">Ubah</summary>
                      <form method="POST" action="{{ route('rapor.tp.update', $tp->id) }}" class="mt-2">
                        @csrf
                        @method('PUT')
                        <div class="mb-2">
                          <label class="form-label">Urutan</label>
                          <input type="number" name="urutan" class="form-control form-control-sm" value="{{ $tp->urutan }}" min="0">
                        </div>
                        <div class="mb-2">
                          <label class="form-label">Teks TP</label>
                          <textarea name="teks" class="form-control form-control-sm" rows="3" required>{{ $tp->teks }}</textarea>
                        </div>
                        <div class="mb-2">
                          <label class="form-label">Ringkasan</label>
                          <textarea name="ringkasan" class="form-control form-control-sm" rows="2" maxlength="500" required>{{ $tp->ringkasan }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Simpan</button>
                      </form>
                    </details>
                    <form method="POST" action="{{ route('rapor.tp.destroy', $tp->id) }}" class="d-inline" onsubmit="return confirm('Hapus TP ini?')">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                    </form>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

  <div class="row">
    <div class="col-md-6">
      <div class="card mb-4">
        <div class="card-header"><h5 class="card-title mb-0">Tambah TP</h5></div>
        <div class="card-body">
          <form method="POST" action="{{ route('rapor.tp.store') }}">
            @csrf
            <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
            <input type="hidden" name="mapel_master_id" value="{{ $mapelId }}">
            <input type="hidden" name="fase" value="{{ $fase }}">
            <input type="hidden" name="semester_ke" value="{{ $semesterKe }}">
            <div class="mb-3">
              <label class="form-label">Teks TP lengkap</label>
              <textarea name="teks" class="form-control" rows="3" required></textarea>
            </div>
            <div class="mb-3">
              <label class="form-label">Ringkasan (potongan kalimat untuk deskripsi rapor)</label>
              <textarea name="ringkasan" class="form-control" rows="2" maxlength="500" required></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Tambah</button>
          </form>
        </div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="card mb-4">
        <div class="card-header"><h5 class="card-title mb-0">Salin TP dari Fase/Semester Lain</h5></div>
        <div class="card-body">
          <p class="text-muted">Menyalin ke pilihan yang sedang dibuka (Fase {{ $fase }}, Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}). TP dengan teks yang sama dilewati.</p>
          <form method="POST" action="{{ route('rapor.tp.salin') }}">
            @csrf
            <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
            <input type="hidden" name="mapel_master_id" value="{{ $mapelId }}">
            <input type="hidden" name="fase_tujuan" value="{{ $fase }}">
            <input type="hidden" name="semester_tujuan" value="{{ $semesterKe }}">
            <div class="row g-2">
              <div class="col-md-6">
                <label class="form-label">Dari Fase</label>
                <select name="fase_sumber" class="form-select">
                  <option value="A">A</option>
                  <option value="B">B</option>
                  <option value="C">C</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Dari Semester</label>
                <select name="semester_sumber" class="form-select">
                  <option value="1">Ganjil</option>
                  <option value="2">Genap</option>
                </select>
              </div>
            </div>
            <button type="submit" class="btn btn-outline-primary mt-3">Salin ke Sini</button>
          </form>
        </div>
      </div>
    </div>
  </div>

@endsection
