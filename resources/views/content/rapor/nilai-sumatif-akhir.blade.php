@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Sumatif Akhir')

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


  <style>
    /* Kisi melekat (Gelombang tampilan 1): kepala tabel serta
       kolom No & Nama tetap terlihat saat kisi digulir. */
    .kisi-scroll { max-height: 68vh; overflow: auto; }
    .kisi-scroll thead th { position: sticky; top: 0; z-index: 3; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-no { position: sticky; left: 0; z-index: 2; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-nama { position: sticky; left: 3rem; z-index: 2; background-color: var(--bs-body-bg); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .kisi-scroll thead .kolom-no, .kisi-scroll thead .kolom-nama { z-index: 4; }
  </style>

  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Sumatif Akhir</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        Input Nilai Sumatif Akhir — {{ $pengampu->mapping?->masterMapel?->nama }} — {{ $pengampu->rombel?->nama_rombel }}
      </h5>
      <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Satu nilai Sumatif Akhir Semester (SAS) per siswa. Nilai ini digabung rata dengan rata-rata
        sumatif menjadi nilai rapor. Kosongkan sel untuk menghapus nilainya.
      </p>
    </div>
  </div>

  <form method="POST" id="form-kisi-ajax" action="{{ route('rapor.nilai.sumatif_akhir.simpan', $pengampu->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-body">
        <div class="d-flex align-items-center mb-3">
          <button type="submit" class="btn btn-primary btn-simpan-kisi">Simpan Nilai Sumatif Akhir</button>
          <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
        </div>
        <div class="table-responsive kisi-scroll">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th class="kolom-no" style="width:3rem">No</th>
                <th class="kolom-nama">Nama</th>
                <th style="width:12rem">Nilai Sumatif Akhir</th>
                <th class="text-end" style="width:7rem">Nilai Akhir</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                @php($bedaAgama = isset($blokirAgama[$a->id]))
                <tr @if ($bedaAgama) class="table-secondary" @endif>
                  <td class="kolom-no">{{ $loop->iteration }}</td>
                  <td class="kolom-nama">
                    {{ $a->siswa?->nama_siswa ?? '-' }}
                    @if ($bedaAgama)
                      <span class="badge bg-secondary d-block mt-1" style="white-space:normal">Agama: {{ $blokirAgama[$a->id] }} — tidak diisi di mapel ini</span>
                    @endif
                  </td>
                  <td>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                      name="sumatif_akhir[{{ $a->id }}]" value="{{ $nilai[$a->id]['SA'] ?? '' }}" @if ($bedaAgama) disabled @endif>
                  </td>
                  <td class="text-end fw-semibold" data-na-untuk="{{ $a->id }}">{{ isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null ? (int) round((float) $akhir[$a->id]->nilai_akhir) : '–' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @if (!empty($blokirAgama))
          <div class="alert alert-info py-2">Baris kelabu adalah siswa yang agamanya berbeda dengan mapel ini — selnya dikunci supaya tidak salah isi. Bila agama siswa itu yang keliru, perbaiki dulu data agamanya di menu Siswa.</div>
        @endif
        <button type="submit" class="btn btn-primary btn-simpan-kisi">Simpan Nilai Sumatif Akhir</button>
        <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
      </div>
    </div>
  </form>

  <script>
    // Simpan kisi TANPA muat ulang halaman (Optimalisasi A):
    // posisi dan fokus guru tidak hilang setiap kali menyimpan.
    // Bila jalur cepat ini gagal, formulir dikirim cara biasa.
    document.addEventListener('DOMContentLoaded', function () {
      var form = document.getElementById('form-kisi-ajax');
      if (!form) return;
      var btns = form.querySelectorAll('.btn-simpan-kisi');
      var statusEls = form.querySelectorAll('.status-simpan-kisi');
      function setStatus(t) { statusEls.forEach(function (s) { s.textContent = t; }); }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        btns.forEach(function (b) { b.disabled = true; });
        setStatus('Menyimpan…');
        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
          if (!r.ok) throw new Error('gagal');
          return r.json();
        }).then(function (j) {
          setStatus('✓ ' + (j.pesan || 'Tersimpan.'));
          if (j.na) {
            Object.keys(j.na).forEach(function (id) {
              var sel = form.querySelector('[data-na-untuk="' + id + '"]');
              if (sel) sel.textContent = (j.na[id] === null || j.na[id] === undefined) ? '–' : Math.round(parseFloat(j.na[id]));
            });
          }
          btns.forEach(function (b) { b.disabled = false; });
        }).catch(function () {
          form.submit();
        });
      });
    });
  </script>

@endsection
