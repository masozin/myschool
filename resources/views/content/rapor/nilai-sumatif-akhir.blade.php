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
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th>Nama</th>
                <th style="width:12rem">Nilai Sumatif Akhir</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                @php($bedaAgama = isset($blokirAgama[$a->id]))
                <tr @if ($bedaAgama) class="table-secondary" @endif>
                  <td>{{ $loop->iteration }}</td>
                  <td>
                    {{ $a->siswa?->nama_siswa ?? '-' }}
                    @if ($bedaAgama)
                      <span class="badge bg-secondary d-block mt-1" style="white-space:normal">Agama: {{ $blokirAgama[$a->id] }} — tidak diisi di mapel ini</span>
                    @endif
                  </td>
                  <td>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                      name="sumatif_akhir[{{ $a->id }}]" value="{{ $nilai[$a->id]['SA'] ?? '' }}" @if ($bedaAgama) disabled @endif>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @if (!empty($blokirAgama))
          <div class="alert alert-info py-2">Baris kelabu adalah siswa yang agamanya berbeda dengan mapel ini — selnya dikunci supaya tidak salah isi. Bila agama siswa itu yang keliru, perbaiki dulu data agamanya di menu Siswa.</div>
        @endif
        <button type="submit" class="btn btn-primary" id="btn-simpan-kisi">Simpan Nilai Sumatif Akhir</button>
        <span id="status-simpan-kisi" class="ms-2 small text-muted" role="status"></span>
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
      var btn = document.getElementById('btn-simpan-kisi');
      var status = document.getElementById('status-simpan-kisi');
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (btn) btn.disabled = true;
        if (status) status.textContent = 'Menyimpan…';
        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
          if (!r.ok) throw new Error('gagal');
          return r.json();
        }).then(function (j) {
          if (status) status.textContent = '✓ ' + (j.pesan || 'Tersimpan.');
          if (btn) btn.disabled = false;
        }).catch(function () {
          form.submit();
        });
      });
    });
  </script>

@endsection
