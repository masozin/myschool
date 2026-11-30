{{-- resources/views/content/siswa/impor-dapodik.blade.php --}}
@extends('layouts/contentNavbarLayout')

@section('title', 'Impor Siswa dari Dapodik')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <h4 class="fw-bold mb-1">Impor Siswa dari Dapodik</h4>
  <p class="text-muted mb-4">
    Sinkronkan data siswa dari file unduhan <strong>Daftar Peserta Didik</strong> di Dapodik
    (menu Peserta Didik &rarr; Unduh). Alurnya aman: file diunggah, kamu melihat
    <strong>pratinjau perubahan</strong> dulu, baru diterapkan — tidak ada yang langsung tertulis.
  </p>

  @if (session('success'))
  <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
  <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  @if ($hasil)
  <div class="card mb-4 border-success">
    <div class="card-body">
      <h5 class="mb-3">Hasil penerapan terakhir</h5>
      <div class="d-flex gap-2 flex-wrap mb-2">
        <span class="badge bg-label-success">Baru: {{ $hasil['baru'] }}</span>
        <span class="badge bg-label-warning">Berubah: {{ $hasil['berubah'] }}</span>
        <span class="badge bg-label-secondary">Sama: {{ $hasil['sama'] }}</span>
        <span class="badge bg-label-danger">Dilewati (konflik): {{ $hasil['dilewati'] }}</span>
      </div>
      @foreach ($hasil['catatan'] as $catatan)
      <div class="text-muted small">{{ $catatan }}</div>
      @endforeach
    </div>
  </div>
  @endif

  <div class="row">
    <div class="col-lg-7">
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">Unggah file Dapodik</h5>
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route('siswa.impor-dapodik.pratinjau') }}" enctype="multipart/form-data">
            @csrf
            @if (!empty($daftarSekolah))
            <div class="mb-3">
              <label class="form-label" for="sekolah_id">Sekolah tujuan</label>
              <select class="form-select" id="sekolah_id" name="sekolah_id" required>
                <option value="">-- Pilih sekolah --</option>
                @foreach ($daftarSekolah as $sekolah)
                <option value="{{ $sekolah['id'] }}">{{ $sekolah['label'] }}</option>
                @endforeach
              </select>
            </div>
            @endif
            <div class="mb-3">
              <label class="form-label" for="file_excel">File Daftar Peserta Didik (.xlsx)</label>
              <input class="form-control" type="file" id="file_excel" name="file_excel" accept=".xlsx,.xls" required>
              <div class="form-text">Maksimal 5 MB. File dibaca untuk pratinjau, belum mengubah data apa pun.</div>
            </div>
            <button type="submit" class="btn btn-primary">
              <i class="ri ri-search-line me-1"></i> Lihat Pratinjau
            </button>
          </form>
        </div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">Aturan sinkronisasi</h5>
        </div>
        <div class="card-body">
          <ul class="mb-0 ps-3">
            <li class="mb-2">Siswa dicocokkan lewat <strong>NISN</strong>, cadangan lewat <strong>NIK</strong>. Yang tidak ketemu dianggap siswa baru.</li>
            <li class="mb-2">Data siswa lama <strong>diperbarui di tempat</strong> — riwayat rombel, presensi, dan nilai tidak hilang.</li>
            <li class="mb-2">Kolom yang <strong>kosong di file tidak menimpa</strong> kolom yang sudah terisi.</li>
            <li class="mb-2">Foto, akun login, status siswa, dan <strong>NIS tersimpan tidak diubah</strong> oleh sinkronisasi.</li>
            <li class="mb-2">Siswa yang tidak ada di file hanya <strong>dilaporkan</strong>, tidak pernah dihapus otomatis.</li>
            <li>Baris yang identitasnya meragukan (konflik) <strong>dilewati</strong> dan ditampilkan alasannya di pratinjau.</li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
