@extends('layouts/layoutMaster')

@section('title', 'Pengaturan Absensi')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])
@endsection

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-map-pin-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Pengaturan Absensi</h4>
        <small class="text-body-secondary">
          Absen masuk/pulang guru dari aplikasi mobile hanya diterima bila posisi GPS
          berada dalam radius titik sekolah ini.
        </small>
      </div>
      @if ($pengaturan && $pengaturan->siap())
        <span class="badge bg-success">Absensi Aktif</span>
      @else
        <span class="badge bg-secondary">Absensi Nonaktif</span>
      @endif
    </div>
  </div>

  @if (!$sekolah)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks belum dipilih, sehingga pengaturan absensi belum dapat dibuka.
      Pilih sekolah terlebih dahulu lewat pemilih sekolah, atau masuk sebagai
      Operator Sekolah sekolah tersebut.
    </div>
  @else
    <div class="row">
      <div class="col-lg-7">
        <div class="card mb-4">
          <h5 class="card-header">
            Titik Lokasi {{ $sekolah->detailTerbaru?->nama_sekolah ?? 'Sekolah Ini' }}
          </h5>
          <div class="card-body">
            <form id="form-absen-pengaturan">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" name="aktif" value="1" id="absen-aktif"
                       @checked($pengaturan->aktif)>
                <label class="form-check-label" for="absen-aktif">
                  Aktifkan absen guru dari aplikasi mobile
                </label>
              </div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label" for="absen-lintang">Lintang (latitude)</label>
                  <input type="number" step="any" class="form-control" name="lintang" id="absen-lintang"
                         value="{{ $pengaturan->lintang }}" placeholder="Contoh: -6.2000000">
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label" for="absen-bujur">Bujur (longitude)</label>
                  <input type="number" step="any" class="form-control" name="bujur" id="absen-bujur"
                         value="{{ $pengaturan->bujur }}" placeholder="Contoh: 106.8166667">
                </div>
              </div>

              <div class="mb-3">
                <button type="button" class="btn btn-outline-primary" id="btn-lokasi-saya">
                  <i class="icon-base ri ri-crosshair-2-line me-1"></i>Ambil dari lokasi saya
                </button>
                <div class="form-text" id="teks-akurasi">
                  Tekan tombol ini saat Anda berada di sekolah (mis. di halaman atau ruang guru),
                  lalu izinkan browser membaca lokasi. Koordinat terisi otomatis.
                </div>
              </div>

              <div class="row">
                <div class="col-md-4 mb-3">
                  <label class="form-label" for="absen-radius">Radius (meter)</label>
                  <input type="number" class="form-control" name="radius_meter" id="absen-radius"
                         value="{{ $pengaturan->radius_meter }}" min="10" max="5000" required>
                  <div class="form-text">Jarak terjauh dari titik sekolah yang masih diterima.</div>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label" for="absen-jam-masuk">Jam masuk acuan</label>
                  <input type="time" class="form-control" name="jam_masuk" id="absen-jam-masuk"
                         value="{{ $pengaturan->jam_masuk ? substr($pengaturan->jam_masuk, 0, 5) : '' }}">
                  <div class="form-text">Absen sesudah jam ini berstatus Terlambat.</div>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label" for="absen-jam-pulang">Jam pulang acuan</label>
                  <input type="time" class="form-control" name="jam_pulang" id="absen-jam-pulang"
                         value="{{ $pengaturan->jam_pulang ? substr($pengaturan->jam_pulang, 0, 5) : '' }}">
                  <div class="form-text">Ditampilkan di aplikasi guru.</div>
                </div>
              </div>

              <button type="submit" class="btn btn-primary" id="btn-simpan-absen">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan
              </button>
            </form>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card mb-4">
          <h5 class="card-header">Cara Mengatur</h5>
          <div class="card-body">
            <ol class="mb-3 ps-3">
              <li>Berada di area sekolah, lalu klik <strong>Ambil dari lokasi saya</strong> dan izinkan
                browser membaca lokasi.</li>
              <li>Periksa koordinat yang terisi. Bila akurasi GPS buruk (di atas 50 meter),
                pindah ke tempat terbuka lalu ambil ulang.</li>
              <li>Atur <strong>radius</strong> secukupnya — 100 meter biasanya cukup untuk satu
                lingkungan sekolah. Radius terlalu besar membuat absen dari luar sekolah lolos.</li>
              <li>Isi jam masuk/pulang acuan, centang <strong>Aktifkan</strong>, lalu Simpan.</li>
            </ol>
            <p class="small text-body-secondary mb-2">
              Jam dan jarak absen selalu ditentukan server dari posisi yang dikirim aplikasi,
              bukan dari jam di ponsel guru. Percobaan memakai lokasi palsu (fake GPS) ditolak
              dan tandanya terlihat di Rekap Absensi Guru.
            </p>
            <p class="small text-body-secondary mb-0">
              Menonaktifkan saklar tidak menghapus data absensi yang sudah tercatat;
              guru hanya tidak dapat absen baru selama nonaktif.
            </p>
          </div>
        </div>
      </div>
    </div>
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const btnLokasi = document.getElementById('btn-lokasi-saya');
      const form = document.getElementById('form-absen-pengaturan');
      if (!btnLokasi || !form) return;

      btnLokasi.addEventListener('click', function () {
        if (!navigator.geolocation) {
          Swal.fire('Tidak Didukung', 'Browser ini tidak dapat membaca lokasi. Isi lintang dan bujur secara manual.', 'error');
          return;
        }

        btnLokasi.disabled = true;
        btnLokasi.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Membaca lokasi...';

        navigator.geolocation.getCurrentPosition(
          function (posisi) {
            document.getElementById('absen-lintang').value = posisi.coords.latitude.toFixed(7);
            document.getElementById('absen-bujur').value = posisi.coords.longitude.toFixed(7);
            document.getElementById('teks-akurasi').textContent =
              'Koordinat terisi dari lokasi Anda saat ini (akurasi GPS ±' +
              Math.round(posisi.coords.accuracy) + ' meter). Periksa lalu tekan Simpan.';
            btnLokasi.disabled = false;
            btnLokasi.innerHTML = '<i class="icon-base ri ri-crosshair-2-line me-1"></i>Ambil dari lokasi saya';
          },
          function (galat) {
            Swal.fire('Lokasi Gagal Dibaca',
              'Browser tidak dapat membaca lokasi (' + galat.message + '). Izinkan akses lokasi untuk situs ini, atau isi lintang dan bujur secara manual.',
              'error');
            btnLokasi.disabled = false;
            btnLokasi.innerHTML = '<i class="icon-base ri ri-crosshair-2-line me-1"></i>Ambil dari lokasi saya';
          },
          { enableHighAccuracy: true, timeout: 15000 }
        );
      });

      form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btn-simpan-absen');
        btn.disabled = true;

        const nilai = function (id) {
          const v = document.getElementById(id).value.trim();
          return v === '' ? null : v;
        };

        try {
          const res = await fetch('{{ route('absen-pengaturan.simpan') }}', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Accept': 'application/json',
              'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
              aktif: document.getElementById('absen-aktif').checked ? 1 : 0,
              lintang: nilai('absen-lintang'),
              bujur: nilai('absen-bujur'),
              radius_meter: nilai('absen-radius'),
              jam_masuk: nilai('absen-jam-masuk'),
              jam_pulang: nilai('absen-jam-pulang'),
            }),
          });
          const teks = await res.text();
          let data = null;
          try { data = JSON.parse(teks); } catch (e) { /* jawaban bukan JSON */ }

          if (!res.ok || !data || !data.success) {
            const pesan = res.status === 419
              ? 'Sesi halaman sudah kedaluwarsa. Muat ulang halaman lalu simpan lagi.'
              : (data && data.message ? data.message
                : 'Server menjawab ' + res.status + ' tanpa keterangan. Coba muat ulang halaman; bila tetap gagal, catat jam kejadian ini.');
            Swal.fire('Gagal', pesan, 'error');
            return;
          }

          Swal.fire({
            icon: 'success',
            title: 'Tersimpan',
            text: data.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(function () { window.location.reload(); });
        } catch (err) {
          console.error(err);
          Swal.fire('Gagal', 'Terjadi kesalahan jaringan.', 'error');
        } finally {
          btn.disabled = false;
        }
      });
    });
  </script>
@endsection
