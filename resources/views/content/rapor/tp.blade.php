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
      <h5 class="card-title mb-0">Saringan</h5>
    </div>
    <div class="card-body">
      <form method="GET" action="{{ route('rapor.tp') }}" class="row g-3">
        <div class="col-md-5">
          <label class="form-label">Mapel</label>
          <select name="mapel" class="form-select" onchange="this.form.submit()">
            @foreach ($masters as $m)
              <option value="{{ $m->id }}" @if ($m->id === $mapelId) selected @endif>{{ $m->nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Tingkat</label>
          <select name="tingkat" class="form-select" onchange="this.form.submit()">
            @foreach ([1 => 'A', 2 => 'A', 3 => 'B', 4 => 'B', 5 => 'C', 6 => 'C'] as $t => $f)
              <option value="{{ $t }}" @if ($t === $tingkat) selected @endif>Kelas {{ $t }} (Fase {{ $f }})</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Semester</label>
          <select name="semester_ke" class="form-select" onchange="this.form.submit()">
            <option value="1" @if ($semesterKe === 1) selected @endif>Ganjil</option>
            <option value="2" @if ($semesterKe === 2) selected @endif>Genap</option>
          </select>
        </div>
      </form>
      @if (!$bisaKelola)
        <p class="text-muted mt-3 mb-0">Anda membuka halaman ini sebagai pemantau: TP hanya dapat ditambah dan diubah oleh guru pengampu mapel ini.</p>
      @endif
    </div>
  </div>

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Daftar TP — {{ $masters->firstWhere('id', $mapelId)?->nama ?? '-' }}, Kelas {{ $tingkat }} (Fase {{ $fase }}), Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5>
      @if ($bisaKelola)
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-salin-tp">Salin TP</button>
          <button type="button" class="btn btn-primary btn-sm" id="btn-tambah-tp">Tambah TP</button>
        </div>
      @endif
    </div>
    <div class="card-body">
      @if ($tps->isEmpty())
        <p class="text-muted mb-0">Belum ada TP untuk kombinasi ini.</p>
      @endif
      @if ($tps->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr><th style="width:3rem">No</th><th>Tujuan Pembelajaran</th><th style="width:35%">Ringkasan (bahan deskripsi rapor)</th><th style="width:7rem">Untuk</th>@if ($bisaKelola)<th style="width:10rem">Aksi</th>@endif</tr>
            </thead>
            <tbody>
              @foreach ($tps as $tp)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>{{ $tp->teks }}</td>
                  <td>{{ $tp->ringkasan }}</td>
                  <td>
                    @if ($tp->tingkat)
                      Kelas {{ $tp->tingkat }}
                    @endif
                    @if (!$tp->tingkat)
                      <span class="badge bg-label-secondary">Semua tingkat fase ini</span>
                    @endif
                  </td>
                  @if ($bisaKelola)
                    <td>
                      <button type="button" class="btn btn-outline-primary btn-sm btn-ubah-tp"
                        data-id="{{ $tp->id }}" data-urutan="{{ $tp->urutan }}"
                        data-teks="{{ $tp->teks }}" data-ringkasan="{{ $tp->ringkasan }}">Ubah</button>
                      <form method="POST" action="{{ route('rapor.tp.destroy', $tp->id) }}" class="d-inline" onsubmit="return confirm('Hapus TP ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                      </form>
                    </td>
                  @endif
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
      <p class="text-muted mb-0 mt-2">Ringkasan adalah potongan kalimat yang disusun menjadi deskripsi capaian pada rapor, misalnya "menemukan informasi dari teks sederhana".</p>
    </div>
  </div>

  @if ($bisaKelola)
    {{-- Modal tambah / ubah TP --}}
    <div class="modal fade" id="modal-tp" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog">
        <form method="POST" id="form-tp" action="{{ route('rapor.tp.store') }}" class="modal-content">
          @csrf
          <input type="hidden" name="_method" id="tp-method" value="POST">
          <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
          <input type="hidden" name="mapel_master_id" value="{{ $mapelId }}">
          <input type="hidden" name="tingkat" value="{{ $tingkat }}">
          <input type="hidden" name="semester_ke" value="{{ $semesterKe }}">
          <div class="modal-header">
            <h5 class="modal-title" id="modal-tp-judul">Tambah Tujuan Pembelajaran</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label">Teks TP</label>
              <textarea name="teks" id="tp-teks" class="form-control" rows="3" required placeholder="Peserta didik mampu ..."></textarea>
            </div>
            <div class="mb-3">
              <label class="form-label">Ringkasan (bahan deskripsi rapor)</label>
              <input type="text" name="ringkasan" id="tp-ringkasan" class="form-control" required maxlength="500" placeholder="menemukan informasi dari teks sederhana">
            </div>
            <div class="mb-0" id="tp-urutan-wrap" style="display:none">
              <label class="form-label">Urutan</label>
              <input type="number" name="urutan" id="tp-urutan" class="form-control" min="0" value="0">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Simpan TP</button>
          </div>
        </form>
      </div>
    </div>

    {{-- Modal salin TP --}}
    <div class="modal fade" id="modal-salin-tp" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog">
        <form method="POST" action="{{ route('rapor.tp.salin') }}" class="modal-content">
          @csrf
          <input type="hidden" name="sekolah_id" value="{{ $sekolah?->id }}">
          <input type="hidden" name="mapel_master_id" value="{{ $mapelId }}">
          <input type="hidden" name="tingkat_tujuan" value="{{ $tingkat }}">
          <input type="hidden" name="semester_tujuan" value="{{ $semesterKe }}">
          <div class="modal-header">
            <h5 class="modal-title">Salin TP ke Kelas {{ $tingkat }}, Semester {{ $semesterKe === 1 ? 'Ganjil' : 'Genap' }}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Dari Kelas</label>
                <select name="tingkat_sumber" class="form-select">
                  @foreach ([1, 2, 3, 4, 5, 6] as $t)
                    <option value="{{ $t }}" @if ($t === $tingkat) selected @endif>Kelas {{ $t }}</option>
                  @endforeach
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
            <p class="text-muted mt-3 mb-0">TP yang teksnya sudah ada di tujuan dilewati, jadi penyalinan aman diulang.</p>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-primary">Salin</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      document.addEventListener('DOMContentLoaded', function () {
        var modalEl = document.getElementById('modal-tp');
        var form = document.getElementById('form-tp');
        var methodEl = document.getElementById('tp-method');
        var judul = document.getElementById('modal-tp-judul');
        var teks = document.getElementById('tp-teks');
        var ringkasan = document.getElementById('tp-ringkasan');
        var urutanWrap = document.getElementById('tp-urutan-wrap');
        var urutan = document.getElementById('tp-urutan');
        var storeUrl = @json(route('rapor.tp.store'));
        var updateTpl = @json(route('rapor.tp.update', ['id' => '__ID__']));

        document.getElementById('btn-tambah-tp').addEventListener('click', function () {
          form.action = storeUrl;
          methodEl.value = 'POST';
          judul.textContent = 'Tambah Tujuan Pembelajaran';
          teks.value = '';
          ringkasan.value = '';
          urutanWrap.style.display = 'none';
          bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });

        document.querySelectorAll('.btn-ubah-tp').forEach(function (btn) {
          btn.addEventListener('click', function () {
            form.action = updateTpl.replace('__ID__', btn.dataset.id);
            methodEl.value = 'PUT';
            judul.textContent = 'Ubah Tujuan Pembelajaran';
            teks.value = btn.dataset.teks;
            ringkasan.value = btn.dataset.ringkasan;
            urutan.value = btn.dataset.urutan;
            urutanWrap.style.display = '';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
          });
        });
      });
    </script>
  @endif

@endsection
