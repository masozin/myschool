@extends('layouts/layoutMaster')

@section('title', 'Backup Data')

@section('content')

  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="alert alert-warning">
    <strong>Simpan hasil backup di tempat aman di luar server</strong> (komputer/flashdisk/cloud pribadi) —
    berkas backup memuat <strong>seluruh data sekolah</strong>. Berkas yang dibuat di halaman ini
    <strong>tidak disimpan di server</strong>: ia langsung diunduh ke perangkat Anda lalu dihapus dari server.
  </div>

  <div class="row g-4">
    <div class="col-md-6">
      <div class="card h-100">
        <div class="card-header">
          <h5 class="card-title mb-0"><i class="ri ri-database-2-line me-2"></i>Backup Database</h5>
        </div>
        <div class="card-body">
          <p class="text-muted">
            Seluruh isi database — siswa, PTK, nilai rapor, BOS/SPJ, dan semua pengaturan —
            ditulis menjadi satu berkas SQL lalu <strong>dikompres gzip</strong> supaya kecil.
          </p>
          <ul class="list-unstyled mb-4">
            <li>Database: <strong>{{ $infoDb['nama'] }}</strong></li>
            <li>Jumlah tabel: <strong>{{ $infoDb['jumlah_tabel'] }}</strong></li>
            <li>Perkiraan ukuran data: <strong>{{ $infoDb['ukuran_teks'] }}</strong> (sebelum dikompres)</li>
          </ul>
          <form method="POST" action="{{ route('backup-data.database') }}" class="form-backup">
            @csrf
            <button type="submit" class="btn btn-primary"><i class="ri ri-download-2-line me-1"></i>Unduh Backup Database (.sql.gz)</button>
          </form>
          <p class="text-muted mt-3 mb-0" style="font-size:.85rem">
            Cara memulihkan: impor berkas .sql.gz ini lewat phpMyAdmin/HeidiSQL ke database kosong,
            persis seperti file ekspor SQL biasa.
          </p>
        </div>
      </div>
    </div>

    <div class="col-md-6">
      <div class="card h-100">
        <div class="card-header">
          <h5 class="card-title mb-0"><i class="ri ri-folder-zip-line me-2"></i>Backup Lengkap</h5>
        </div>
        <div class="card-body">
          <p class="text-muted">
            Database (di dalam ZIP sebagai <strong>database.sql.gz</strong>) <strong>ditambah semua berkas
            unggahan</strong>: logo &amp; kop sekolah, foto siswa, dan berkas-berkas yang tersimpan di server —
            dikemas menjadi satu berkas ZIP.
          </p>
          <ul class="list-unstyled mb-4">
            <li>Jumlah berkas unggahan: <strong>{{ $infoBerkas['jumlah'] }}</strong></li>
            <li>Total ukuran berkas: <strong>{{ $infoBerkas['ukuran_teks'] }}</strong> (sebelum masuk ZIP)</li>
          </ul>
          <form method="POST" action="{{ route('backup-data.lengkap') }}" class="form-backup">
            @csrf
            <button type="submit" class="btn btn-primary"><i class="ri ri-download-2-line me-1"></i>Unduh Backup Lengkap (.zip)</button>
          </form>
          <p class="text-muted mt-3 mb-0" style="font-size:.85rem">
            Tidak ikut terbackup: folder backup milik menu Pembaruan Aplikasi dan berkas sementara —
            keduanya bukan data sekolah. Berkas .env juga tidak disertakan.
          </p>
        </div>
      </div>
    </div>
  </div>

  <div class="card mt-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Riwayat Backup</h5>
    </div>
    <div class="card-body">
      @if (empty($riwayat))
        <p class="text-muted mb-0">Belum pernah ada backup yang dibuat dari halaman ini.</p>
      @else
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr><th style="width:11rem">Waktu</th><th style="width:16rem">Jenis</th><th>Nama Berkas</th><th style="width:9rem">Ukuran</th></tr>
            </thead>
            <tbody>
              @foreach ($riwayat as $r)
                <tr>
                  <td>{{ $r['waktu'] }}</td>
                  <td>{{ $r['jenis'] }}</td>
                  <td>{{ $r['nama'] }}</td>
                  <td>{{ $r['ukuran'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <p class="text-muted mt-3 mb-0" style="font-size:.85rem">Riwayat ini hanya catatan kapan backup dibuat — berkasnya sendiri ada di perangkat tempat Admin mengunduhnya.</p>
      @endif
    </div>
  </div>

  <script>
    document.querySelectorAll('.form-backup').forEach(function (form) {
      form.addEventListener('submit', function () {
        var btn = form.querySelector('button[type="submit"]');
        if (btn) {
          var htmlAsli = btn.innerHTML;
          btn.disabled = true;
          btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sedang dibuat, tunggu sampai unduhan mulai…';
          // Unduhan dimulai lewat respons server; tombol dihidupkan
          // lagi sesudah jeda aman supaya bisa dipakai ulang.
          setTimeout(function () {
            btn.disabled = false;
            btn.innerHTML = htmlAsli;
          }, 8000);
        }
      });
    });
  </script>

@endsection
