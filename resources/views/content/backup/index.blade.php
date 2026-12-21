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

  <div class="card mt-4">
    <div class="card-header">
      <h5 class="card-title mb-0"><i class="ri ri-cloud-line me-2"></i>Backup Otomatis ke Google Drive</h5>
    </div>
    <div class="card-body">
      @if ($otomatis->terhubungDrive())
        <div class="alert alert-success">
          Google Drive terhubung{{ $otomatis->google_email ? ' sebagai ' . $otomatis->google_email : '' }}.
          Backup diunggah ke folder <strong>MySchool Backup</strong>; aplikasi hanya bisa mengakses berkas
          yang dibuatnya sendiri, bukan seluruh Drive Anda.
        </div>
      @else
        <div class="alert alert-secondary">
          Google Drive belum terhubung. Isi Client ID &amp; Client Secret di bawah, simpan, lalu tekan
          <strong>Hubungkan Google Drive</strong>.
        </div>
      @endif

      @if ($otomatis->terakhir_status === 'gagal')
        <div class="alert alert-danger">
          <strong>Backup otomatis terakhir gagal</strong>
          ({{ $otomatis->terakhir_jalan_at?->format('d M Y H:i') }}): {{ $otomatis->terakhir_pesan }}
        </div>
      @elseif ($otomatis->terakhir_sukses_at)
        <p class="text-muted">
          Backup otomatis terakhir berhasil {{ $otomatis->terakhir_sukses_at->format('d M Y H:i') }} —
          {{ $otomatis->terakhir_pesan }}
        </p>
      @endif

      <form method="POST" action="{{ route('backup-data.otomatis.pengaturan') }}">
        @csrf
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label d-block">Jadwal</label>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="otomatis-aktif" name="aktif" value="1"
                @checked(old('aktif', $otomatis->aktif)) />
              <label class="form-check-label" for="otomatis-aktif">Aktifkan backup otomatis</label>
            </div>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="otomatis-frekuensi">Frekuensi</label>
            <select class="form-select" id="otomatis-frekuensi" name="frekuensi">
              <option value="harian" @selected(old('frekuensi', $otomatis->frekuensi) === 'harian')>Setiap hari</option>
              <option value="mingguan" @selected(old('frekuensi', $otomatis->frekuensi) === 'mingguan')>Seminggu sekali</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="otomatis-hari">Hari (untuk mingguan)</label>
            <select class="form-select" id="otomatis-hari" name="hari">
              @foreach (['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $i => $namaHari)
                <option value="{{ $i }}" @selected((int) old('hari', $otomatis->hari ?? 1) === $i)>{{ $namaHari }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="otomatis-jam">Jam</label>
            <input type="time" class="form-control" id="otomatis-jam" name="jam"
              value="{{ old('jam', $otomatis->jam) }}" required />
          </div>
          <div class="col-md-3">
            <label class="form-label" for="otomatis-jenis">Jenis backup</label>
            <select class="form-select" id="otomatis-jenis" name="jenis">
              <option value="database" @selected(old('jenis', $otomatis->jenis) === 'database')>Database saja</option>
              <option value="lengkap" @selected(old('jenis', $otomatis->jenis) === 'lengkap')>Lengkap (+ berkas unggahan)</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label" for="otomatis-retensi">Simpan di Drive</label>
            <div class="input-group">
              <input type="number" class="form-control" id="otomatis-retensi" name="retensi" min="1" max="100"
                value="{{ old('retensi', $otomatis->retensi) }}" required />
              <span class="input-group-text">terbaru</span>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="otomatis-kata-sandi">Kata sandi enkripsi (opsional)</label>
            <input type="password" class="form-control" id="otomatis-kata-sandi" name="kata_sandi"
              autocomplete="new-password"
              placeholder="{{ $otomatis->kata_sandi ? 'Sudah terpasang — kosongkan untuk mempertahankan' : 'Kosong = tanpa enkripsi' }}" />
            @if ($otomatis->kata_sandi)
              <div class="form-check mt-1">
                <input class="form-check-input" type="checkbox" id="hapus-kata-sandi" name="hapus_kata_sandi" value="1" />
                <label class="form-check-label" for="hapus-kata-sandi">Hapus kata sandi (backup berikutnya tanpa enkripsi)</label>
              </div>
            @endif
            <small class="text-muted">Bila terpasang, backup dibungkus ZIP terenkripsi AES-256. Kata sandi
              yang hilang berarti backup tidak bisa dibuka — catat di tempat aman.</small>
          </div>
          <div class="col-md-6">
            <label class="form-label" for="google-client-id">Google Client ID</label>
            <input type="text" class="form-control" id="google-client-id" name="google_client_id"
              value="{{ old('google_client_id', $otomatis->google_client_id) }}" autocomplete="off" />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="google-client-secret">Google Client Secret</label>
            <input type="password" class="form-control" id="google-client-secret" name="google_client_secret"
              autocomplete="new-password"
              placeholder="{{ $otomatis->google_client_secret ? 'Sudah tersimpan — kosongkan untuk mempertahankan' : '' }}" />
          </div>
        </div>
        <button type="submit" class="btn btn-primary mt-3">Simpan Pengaturan</button>
      </form>

      <div class="d-flex flex-wrap gap-2 mt-3">
        @if ($otomatis->terhubungDrive())
          <form method="POST" action="{{ route('backup-data.otomatis.jalankan') }}" class="form-backup">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
              <i class="ri ri-play-line me-1"></i>Jalankan Backup Sekarang
            </button>
          </form>
          <form method="POST" action="{{ route('backup-data.otomatis.drive.putuskan') }}" id="form-putuskan-drive">
            @csrf
            <button type="submit" class="btn btn-outline-danger">Putuskan Google Drive</button>
          </form>
        @else
          <a href="{{ route('backup-data.otomatis.drive.hubungkan') }}" class="btn btn-outline-primary">
            <i class="ri ri-google-line me-1"></i>Hubungkan Google Drive
          </a>
        @endif
      </div>

      <hr>
      <p class="text-muted mb-1" style="font-size:.85rem"><strong>Sekali pasang di awal:</strong></p>
      <ol class="text-muted" style="font-size:.85rem">
        <li>Di <strong>Google Cloud Console</strong>: buat project, aktifkan <strong>Google Drive API</strong>,
          buat kredensial <strong>OAuth client ID</strong> jenis <strong>Web application</strong>, dan isi
          <em>Authorized redirect URI</em> persis: <code>{{ route('backup-data.otomatis.drive.callback') }}</code>.
          Tempel Client ID &amp; Secret-nya di atas lalu simpan dan hubungkan.</li>
        <li>Di <strong>cPanel → Cron Jobs</strong>: tambah cron tiap menit dengan perintah
          <code>/usr/local/bin/ea-php82 {{ base_path('artisan') }} schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>.
          Jangan memakai kata <code>php</code> saja: di banyak hosting itu PHP versi web (CGI) yang tidak
          meneruskan perintah ke Artisan, sehingga jadwal gagal diam-diam. Sesuaikan angka versi pada
          <code>ea-php82</code> dengan versi PHP situs ini. Tanpa cron ini jadwal tidak akan jalan sendiri
          (tombol Jalankan Backup Sekarang tetap bisa).</li>
      </ol>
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
              <tr><th style="width:11rem">Waktu</th><th style="width:16rem">Jenis</th><th>Nama Berkas</th><th style="width:9rem">Ukuran</th><th class="text-end" style="width:12rem">Aksi</th></tr>
            </thead>
            <tbody>
              @foreach ($riwayat as $r)
                @php($keDrive = str_starts_with($r['jenis'], 'Otomatis ke Drive') && ($r['nama'] ?? '-') !== '-')
                @php($masihAda = !$keDrive || $driveBerkas === null || isset($driveBerkas[$r['nama']]))
                <tr>
                  <td>{{ $r['waktu'] }}</td>
                  <td>{{ $r['jenis'] }}</td>
                  <td>{{ $r['nama'] }}</td>
                  <td>{{ $r['ukuran'] }}</td>
                  <td class="text-end">
                    @if ($keDrive && $masihAda)
                      <a href="{{ route('backup-data.otomatis.drive.unduh', $r['nama']) }}" class="btn btn-sm btn-outline-primary">
                        <i class="icon-base ri ri-download-line me-1"></i>Unduh
                      </a>
                      <form method="POST" action="{{ route('backup-data.otomatis.drive.hapus', $r['nama']) }}" class="d-inline"
                            onsubmit="return confirm('Hapus berkas backup ini dari Google Drive? Tindakan ini tidak bisa dibatalkan.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                          <i class="icon-base ri ri-delete-bin-line me-1"></i>Hapus
                        </button>
                      </form>
                    @elseif ($keDrive)
                      <span class="badge bg-label-secondary">Sudah tidak ada di Drive</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <p class="text-muted mt-3 mb-0" style="font-size:.85rem">Riwayat ini catatan kapan backup dibuat. Berkas backup manual ada di perangkat tempat Admin mengunduhnya; berkas backup otomatis ada di Google Drive dan bisa diunduh/dihapus dari sini. Baris yang berkasnya sudah dihapus manual di Drive (atau oleh retensi) ditandai “Sudah tidak ada di Drive”.</p>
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
            html: 'Seluruh isi database akan <strong>diganti</strong> dengan isi berkas <strong>' + escHtml(nama) + '</strong>.<br>' +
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

    (function () {
      var frekuensi = document.getElementById('otomatis-frekuensi');
      var hari = document.getElementById('otomatis-hari');
      if (frekuensi && hari) {
        var segarkanHari = function () { hari.disabled = frekuensi.value !== 'mingguan'; };
        frekuensi.addEventListener('change', segarkanHari);
        segarkanHari();
      }
      var formPutuskan = document.getElementById('form-putuskan-drive');
      if (formPutuskan) {
        formPutuskan.addEventListener('submit', function (e) {
          e.preventDefault();
          Swal.fire({
            title: 'Putuskan Google Drive?',
            text: 'Backup otomatis dimatikan. Berkas yang sudah ada di Drive tidak dihapus.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, putuskan',
            cancelButtonText: 'Batal'
          }).then(function (hasil) {
            if (hasil.isConfirmed) formPutuskan.submit();
          });
        });
      }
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
