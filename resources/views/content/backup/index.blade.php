@extends('layouts/layoutMaster')

@section('title', 'Backup Data')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])
@endsection

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">
      <ul class="mb-0">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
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
            Cara memulihkan: lewat kartu <strong>Restore Database</strong> di bawah, atau impor berkas
            .sql.gz ini lewat phpMyAdmin/HeidiSQL seperti file ekspor SQL biasa.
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

  <div class="card mt-4 border-danger">
    <div class="card-header">
      <h5 class="card-title mb-0 text-danger"><i class="ri ri-history-line me-2"></i>Restore Database</h5>
    </div>
    <div class="card-body">
      <div class="alert alert-danger">
        <strong>Restore MENGGANTI SELURUH isi database</strong> dengan isi berkas backup: semua tabel
        dibuat ulang persis seperti saat backup dibuat, dan <strong>data yang masuk sesudah backup itu
        akan hilang</strong>. Sebelum menimpa, aplikasi otomatis membuat <strong>snapshot keadaan
        database saat ini</strong> di server (tersimpan di daftar snapshot di bawah, bisa diunduh untuk
        membatalkan restore). Berkas diperiksa dulu sebelum database disentuh. Sesudah restore Anda
        akan terkeluar (logout) karena sesi login ikut terganti — masuk kembali seperti biasa.
      </div>

      @if (!empty($laporanRestore))
        <div class="alert {{ ($laporanRestore['gagal'] ?? 0) > 0 ? 'alert-warning' : 'alert-success' }}">
          <strong>Restore terakhir</strong> ({{ $laporanRestore['waktu'] ?? '-' }}): berkas
          <strong>{{ $laporanRestore['berkas'] ?? '-' }}</strong> ({{ $laporanRestore['sumber'] ?? 'dump SQL' }}),
          {{ $laporanRestore['tabel'] ?? 0 }} tabel, {{ $laporanRestore['berhasil'] ?? 0 }} dari
          {{ $laporanRestore['pernyataan'] ?? 0 }} pernyataan berhasil
          @if (($laporanRestore['gagal'] ?? 0) > 0)
            , <strong>{{ $laporanRestore['gagal'] }} gagal</strong>
          @endif
          dalam {{ $laporanRestore['durasi_detik'] ?? 0 }} detik. Snapshot sebelum restore:
          <strong>{{ $laporanRestore['snapshot'] ?? '-' }}</strong>.
          @if (!empty($laporanRestore['rincian_gagal']))
            <ul class="mb-0 mt-2" style="font-size:.85rem">
              @foreach ($laporanRestore['rincian_gagal'] as $g)
                <li><code>{{ $g['pernyataan'] }}</code><br><span class="text-muted">{{ $g['pesan'] }}</span></li>
              @endforeach
            </ul>
          @endif
        </div>
      @endif

      <form method="POST" action="{{ route('backup-data.restore') }}" enctype="multipart/form-data" id="form-restore">
        @csrf
        <div class="row g-3 align-items-end">
          <div class="col-md-6">
            <label class="form-label" for="berkas-restore">Berkas backup (.sql / .sql.gz)</label>
            <input type="file" class="form-control" id="berkas-restore" name="berkas" accept=".sql,.gz" required />
          </div>
          <div class="col-md-3">
            <label class="form-label" for="konfirmasi-restore">Ketik <strong>PULIHKAN</strong> untuk konfirmasi</label>
            <input type="text" class="form-control" id="konfirmasi-restore" name="konfirmasi"
              autocomplete="off" placeholder="PULIHKAN" required />
          </div>
          <div class="col-md-3">
            <button type="submit" class="btn btn-danger w-100" id="btn-restore" disabled>
              <i class="ri ri-upload-2-line me-1"></i>Restore Sekarang
            </button>
          </div>
        </div>
      </form>

      @if (!empty($snapshot))
        <h6 class="fw-medium mt-4">Snapshot Pra-Restore di Server</h6>
        <p class="text-muted" style="font-size:.85rem">
          Salinan keadaan database tepat sebelum restore dijalankan (paling banyak 5 terbaru disimpan).
          Unduh bila ingin membatalkan restore: unggah kembali berkas snapshot ini sebagai berkas restore.
        </p>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr><th style="width:11rem">Waktu</th><th>Nama Berkas</th><th style="width:9rem">Ukuran</th><th style="width:10rem" class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($snapshot as $snap)
                <tr>
                  <td>{{ $snap['waktu'] }}</td>
                  <td>{{ $snap['nama'] }}</td>
                  <td>{{ $snap['ukuran'] }}</td>
                  <td class="text-end">
                    <a href="{{ route('backup-data.snapshot.unduh', $snap['nama']) }}" class="btn btn-sm btn-outline-primary">Unduh</a>
                    <form method="POST" action="{{ route('backup-data.snapshot.hapus', $snap['nama']) }}"
                      class="d-inline form-hapus-snapshot">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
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

  <div class="card mt-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Riwayat Backup &amp; Restore</h5>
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
    (function () {
      var berkas = document.getElementById('berkas-restore');
      var konfirmasi = document.getElementById('konfirmasi-restore');
      var tombol = document.getElementById('btn-restore');
      var form = document.getElementById('form-restore');
      if (berkas && konfirmasi && tombol && form) {
        var segarkan = function () {
          tombol.disabled = !(berkas.files.length > 0 && konfirmasi.value === 'PULIHKAN');
        };
        berkas.addEventListener('change', segarkan);
        konfirmasi.addEventListener('input', segarkan);
        segarkan();

        var sudahDikonfirmasi = false;
        form.addEventListener('submit', function (e) {
          if (sudahDikonfirmasi) {
            tombol.disabled = true;
            tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Sedang memulihkan, jangan tutup halaman ini…';
            return;
          }
          e.preventDefault();
          var nama = berkas.files.length ? berkas.files[0].name : '';
          Swal.fire({
            title: 'Restore database sekarang?',
            html: 'Seluruh isi database akan <strong>diganti</strong> dengan isi berkas <strong>' + nama + '</strong>.<br>' +
              'Snapshot keadaan saat ini dibuat otomatis sebelum menimpa.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, restore',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d33'
          }).then(function (hasil) {
            if (hasil.isConfirmed) {
              sudahDikonfirmasi = true;
              form.requestSubmit();
            }
          });
        });
      }

      document.querySelectorAll('.form-hapus-snapshot').forEach(function (formHapus) {
        formHapus.addEventListener('submit', function (e) {
          e.preventDefault();
          Swal.fire({
            title: 'Hapus snapshot ini dari server?',
            text: 'Snapshot yang dihapus tidak bisa dikembalikan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus',
            cancelButtonText: 'Batal'
          }).then(function (hasil) {
            if (hasil.isConfirmed) formHapus.submit();
          });
        });
      });
    })();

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
