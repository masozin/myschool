@extends('layouts/layoutMaster')

@section('title', 'Akun Orang Tua Poin Siswa')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-parent-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Akun Orang Tua</h4>
        <small class="text-body-secondary">
          {{ $sekolah?->detailTerbaru?->nama_sekolah ?? 'Sekolah konteks belum dipilih' }}
        </small>
        <div class="small text-body-secondary">
          Orang tua masuk dengan akun ini untuk memantau poin anaknya saja.
          Satu akun boleh memantau lebih dari satu anak, termasuk anak di
          sekolah lain. Catatan baru tampil ke orang tua sesudah 1 hari.
        </div>
      </div>
      <a class="btn btn-outline-secondary" href="{{ route('poin-siswa.index') }}">
        <i class="icon-base ri ri-arrow-left-line me-1"></i>Kembali ke Rekap
      </a>
    </div>
  </div>

  @if (!$sekolah)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks belum dipilih, sehingga akun orang tua belum dapat
      ditampilkan. Pilih sekolah terlebih dahulu lewat pemilih sekolah.
    </div>
  @endif

  @if ($sekolah)
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card">
          <div class="card-header">
            <h5 class="mb-0">Orang Tua yang Sudah Terhubung</h5>
          </div>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Orang Tua</th>
                  <th>Anak di Sekolah Ini</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($daftarAkun as $akun)
                  <tr>
                    <td>
                      <div class="fw-semibold">{{ $akun['nama'] }}</div>
                      <div class="small text-body-secondary">
                        Nama pengguna: {{ $akun['user_name'] }}
                        @if ($akun['no_hp'])
                          — {{ $akun['no_hp'] }}
                        @endif
                      </div>
                      @if ($akun['anak_sekolah_lain'] > 0)
                        <div class="small text-body-secondary">
                          Juga terhubung ke {{ $akun['anak_sekolah_lain'] }} anak di sekolah lain.
                        </div>
                      @endif
                      @if ($akun['juga_staf'])
                        <div class="small text-body-secondary">
                          Akun ini juga akun staf sekolah, jadi kata sandi dan
                          statusnya tidak diubah dari halaman ini.
                        </div>
                      @endif
                    </td>
                    <td>
                      @foreach ($akun['anak'] as $anak)
                        <div class="d-flex align-items-center gap-1 mb-1">
                          <span>
                            {{ $anak['nama'] }}
                            @if ($anak['hubungan'])
                              <span class="text-body-secondary">({{ $anak['hubungan'] }})</span>
                            @endif
                          </span>
                          <button type="button" class="btn btn-sm btn-icon btn-text-danger btn-lepas"
                            title="Lepas hubungan" data-id="{{ $anak['hubungan_id'] }}"
                            data-anak="{{ $anak['nama'] }}" data-orang-tua="{{ $akun['nama'] }}">
                            <i class="icon-base ri ri-close-line"></i>
                          </button>
                        </div>
                      @endforeach
                    </td>
                    <td>
                      @if ($akun['nonaktif'])
                        <span class="badge bg-label-secondary">Nonaktif</span>
                      @endif
                      @if (!$akun['nonaktif'])
                        <span class="badge bg-label-primary">Aktif</span>
                      @endif
                      @if ($akun['wajib_ganti'])
                        <div class="small text-body-secondary mt-1">
                          Belum ganti kata sandi awal
                        </div>
                      @endif
                    </td>
                    <td class="text-end text-nowrap">
                      @if (!$akun['juga_staf'])
                        <button type="button" class="btn btn-sm btn-outline-primary btn-reset"
                          data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}">
                          <i class="icon-base ri ri-key-line me-1"></i>Reset Kata Sandi
                        </button>
                        @if (!$akun['nonaktif'])
                          <button type="button" class="btn btn-sm btn-outline-danger btn-status"
                            data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}"
                            data-nonaktif="1">
                            Nonaktifkan
                          </button>
                        @endif
                        @if ($akun['nonaktif'])
                          <button type="button" class="btn btn-sm btn-outline-success btn-status"
                            data-id="{{ $akun['user_id'] }}" data-nama="{{ $akun['nama'] }}"
                            data-nonaktif="0">
                            Aktifkan Lagi
                          </button>
                        @endif
                      @endif
                    </td>
                  </tr>
                @endforeach
                @if (count($daftarAkun) === 0)
                  <tr>
                    <td colspan="4" class="text-center text-body-secondary py-4">
                      Belum ada akun orang tua yang terhubung ke anak sekolah ini.
                      Buat akun pertama lewat formulir di samping.
                    </td>
                  </tr>
                @endif
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="card mb-4">
          <div class="card-header">
            <h5 class="mb-0">Buat Akun Orang Tua Baru</h5>
          </div>
          <div class="card-body">
            <form id="form-buat">
              <div class="mb-3">
                <label class="form-label" for="buat-siswa">Anak</label>
                <select class="form-select pilih-siswa" id="buat-siswa" required>
                  <option value="">Pilih siswa...</option>
                  @foreach ($daftarSiswa as $s)
                    <option value="{{ $s['id'] }}" data-nama-wali="{{ $s['nama_wali'] }}"
                      data-hubungan-wali="{{ $s['hubungan_wali'] }}"
                      data-no-hp-wali="{{ $s['no_hp_wali'] }}">
                      {{ $s['nama'] }}
                      @if ($s['nama_rombel'])
                        — {{ $s['nama_rombel'] }}
                      @endif
                    </option>
                  @endforeach
                </select>
                <div class="form-text">
                  Nama dan nomor orang tua terisi dari data wali siswa;
                  periksa dan ubah bila perlu sebelum membuat akun.
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-nama">Nama Orang Tua / Wali</label>
                <input type="text" class="form-control" id="buat-nama" maxlength="255" required>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-hubungan">Hubungan dengan Anak</label>
                <select class="form-select" id="buat-hubungan" required>
                  <option value="Ayah">Ayah</option>
                  <option value="Ibu">Ibu</option>
                  <option value="Wali">Wali</option>
                  <option value="Lainnya">Lainnya</option>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="buat-no-hp">Nomor HP Orang Tua (opsional)</label>
                <input type="text" class="form-control" id="buat-no-hp" maxlength="30">
              </div>
              <button type="submit" class="btn btn-primary" id="buat-simpan">
                <i class="icon-base ri ri-user-add-line me-1"></i>Buat Akun &amp; Hubungkan Anak
              </button>
              <div class="form-text mt-2">
                Nama pengguna dibuat sistem dan kata sandi awal acak
                ditampilkan sekali untuk diteruskan ke orang tua. Orang tua
                wajib menggantinya saat masuk pertama kali.
              </div>
            </form>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h5 class="mb-0">Hubungkan Anak ke Akun yang Sudah Ada</h5>
          </div>
          <div class="card-body">
            <form id="form-hubungkan">
              <div class="mb-3">
                <label class="form-label" for="hubung-akun">Akun Orang Tua di Sekolah Ini</label>
                <select class="form-select" id="hubung-akun">
                  <option value="">Pilih akun, atau ketik nama pengguna di bawah...</option>
                  @foreach ($daftarAkun as $akun)
                    <option value="{{ $akun['user_id'] }}" data-username="{{ $akun['user_name'] }}">
                      {{ $akun['nama'] }} ({{ $akun['user_name'] }})
                    </option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-username">
                  Atau Nama Pengguna Akun dari Sekolah Lain
                </label>
                <div class="input-group">
                  <input type="text" class="form-control" id="hubung-username"
                    placeholder="Orang tua menyebutkan nama penggunanya">
                  <button type="button" class="btn btn-outline-primary" id="hubung-periksa">
                    Periksa
                  </button>
                </div>
                <div class="form-text" id="hubung-hasil-periksa">
                  Untuk kakak-adik di sekolah berbeda: periksa nama
                  penggunanya, cocokkan nama akun dengan data wali anak
                  ini, baru hubungkan.
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-siswa">Anak</label>
                <select class="form-select pilih-siswa" id="hubung-siswa" required>
                  <option value="">Pilih siswa...</option>
                  @foreach ($daftarSiswa as $s)
                    <option value="{{ $s['id'] }}">
                      {{ $s['nama'] }}
                      @if ($s['nama_rombel'])
                        — {{ $s['nama_rombel'] }}
                      @endif
                    </option>
                  @endforeach
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="hubung-hubungan">Hubungan dengan Anak</label>
                <select class="form-select" id="hubung-hubungan" required>
                  <option value="Ayah">Ayah</option>
                  <option value="Ibu">Ibu</option>
                  <option value="Wali">Wali</option>
                  <option value="Lainnya">Lainnya</option>
                </select>
              </div>
              <button type="submit" class="btn btn-primary" id="hubung-simpan">
                <i class="icon-base ri ri-link me-1"></i>Hubungkan Anak
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

      function tampilGalat(pesan) {
        if (window.Swal) {
          Swal.fire({ icon: 'error', title: 'Gagal', text: pesan, confirmButtonText: 'OK' });
        } else {
          alert(pesan);
        }
      }

      function tampilSukses(pesan) {
        if (window.Swal) {
          Swal.fire({ icon: 'success', title: 'Berhasil', text: pesan, confirmButtonText: 'OK' })
            .then(function() { window.location.reload(); });
        } else {
          alert(pesan);
          window.location.reload();
        }
      }

      async function bacaJson(res) {
        const data = await res.json().catch(function() { return null; });
        if (!res.ok) {
          let pesan = data?.message || ('Permintaan gagal (kode ' + res.status + ').');
          if (data?.errors) {
            const pertama = Object.values(data.errors)[0];
            if (pertama && pertama[0]) pesan = pertama[0];
          }
          throw new Error(pesan);
        }
        return data;
      }

      async function kirim(url, method, isi) {
        const res = await fetch(url, {
          method: method,
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token
          },
          body: isi ? JSON.stringify(isi) : undefined
        });
        return bacaJson(res);
      }

      async function konfirmasi(judul, teks, tombol) {
        if (window.Swal) {
          const hasil = await Swal.fire({
            icon: 'warning',
            title: judul,
            text: teks,
            showCancelButton: true,
            confirmButtonText: tombol,
            cancelButtonText: 'Batal'
          });
          return hasil.isConfirmed;
        }
        return confirm(judul + ' ' + teks);
      }

      // Nama pengguna dan kata sandi hanya ditampilkan
      // sekali ini; operator meneruskannya ke orang tua.
      function tampilKredensial(judul, data) {
        const teks = 'Nama pengguna: ' + data.username
          + '\nKata sandi awal: ' + data.password
          + '\n\nTeruskan ke ' + data.nama
          + '. Kata sandi ini hanya ditampilkan sekali dan wajib diganti '
          + 'saat masuk pertama kali.';
        if (window.Swal) {
          Swal.fire({
            icon: 'success',
            title: judul,
            text: teks,
            confirmButtonText: 'Sudah Dicatat'
          }).then(function() { window.location.reload(); });
        } else {
          alert(judul + '\n' + teks);
          window.location.reload();
        }
      }

      if (window.jQuery && jQuery.fn.select2) {
        jQuery('.pilih-siswa').select2({ width: '100%' });
      }

      // Isian orang tua mengikuti data wali siswa terpilih.
      const buatSiswa = document.getElementById('buat-siswa');
      if (buatSiswa) {
        buatSiswa.addEventListener('change', function() {
          const pilihan = buatSiswa.options[buatSiswa.selectedIndex];
          if (!pilihan || !pilihan.value) return;
          document.getElementById('buat-nama').value = pilihan.dataset.namaWali || '';
          document.getElementById('buat-hubungan').value = pilihan.dataset.hubunganWali || 'Wali';
          document.getElementById('buat-no-hp').value = pilihan.dataset.noHpWali || '';
        });
      }

      const formBuat = document.getElementById('form-buat');
      if (formBuat) {
        formBuat.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const tombol = document.getElementById('buat-simpan');
          tombol.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.simpan') }}', 'POST', {
              siswa_id: document.getElementById('buat-siswa').value,
              nama: document.getElementById('buat-nama').value,
              hubungan: document.getElementById('buat-hubungan').value,
              no_hp: document.getElementById('buat-no-hp').value
            });
            tampilKredensial(data.message, data.data);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
          }
        });
      }

      // Akun dari sekolah lain: periksa nama pengguna
      // dulu, nama akunnya dicocokkan operator dengan
      // data wali sebelum anak dihubungkan.
      let akunDiperiksa = null;
      const btnPeriksa = document.getElementById('hubung-periksa');
      if (btnPeriksa) {
        btnPeriksa.addEventListener('click', async function() {
          const username = document.getElementById('hubung-username').value.trim();
          const hasilEl = document.getElementById('hubung-hasil-periksa');
          if (!username) {
            tampilGalat('Ketik dulu nama pengguna akun orang tua itu.');
            return;
          }
          btnPeriksa.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.cari-akun') }}', 'POST', {
              username: username
            });
            akunDiperiksa = data.data;
            hasilEl.textContent = 'Akun ditemukan: ' + data.data.nama
              + ' (' + data.data.username + '), sudah terhubung ke '
              + data.data.jumlah_anak + ' anak'
              + (data.data.nonaktif ? ', akunnya sedang nonaktif' : '')
              + '. Cocokkan nama ini dengan data wali anak, lalu hubungkan.';
          } catch (e) {
            akunDiperiksa = null;
            tampilGalat(e.message);
          } finally {
            btnPeriksa.disabled = false;
          }
        });
      }

      const formHubungkan = document.getElementById('form-hubungkan');
      if (formHubungkan) {
        formHubungkan.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const akunEl = document.getElementById('hubung-akun');
          const siswaEl = document.getElementById('hubung-siswa');
          let userId = akunEl.value;
          let usernameDiperiksa = '';
          let namaAkun = '';
          if (userId) {
            namaAkun = akunEl.options[akunEl.selectedIndex].textContent.trim();
          } else if (akunDiperiksa) {
            userId = akunDiperiksa.user_id;
            usernameDiperiksa = akunDiperiksa.username;
            namaAkun = akunDiperiksa.nama + ' (' + akunDiperiksa.username + ')';
          }
          if (!userId) {
            tampilGalat('Pilih akun orang tua di sekolah ini, atau periksa '
              + 'nama pengguna akun dari sekolah lain lebih dulu.');
            return;
          }
          const namaAnak = siswaEl.options[siswaEl.selectedIndex]?.textContent.trim() || '';
          const lanjut = await konfirmasi(
            'Hubungkan anak ini?',
            namaAnak + ' akan terhubung ke akun ' + namaAkun
              + ' dan orang tua itu bisa memantau poinnya.',
            'Hubungkan'
          );
          if (!lanjut) return;

          const tombol = document.getElementById('hubung-simpan');
          tombol.disabled = true;
          try {
            const data = await kirim('{{ route('poin-siswa.orang-tua.hubungkan') }}', 'POST', {
              user_id: userId,
              siswa_id: siswaEl.value,
              hubungan: document.getElementById('hubung-hubungan').value,
              username_diperiksa: usernameDiperiksa
            });
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
          }
        });
      }

      document.querySelectorAll('.btn-lepas').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          const lanjut = await konfirmasi(
            'Lepas hubungan ini?',
            btn.dataset.orangTua + ' tidak lagi bisa memantau poin '
              + btn.dataset.anak + '. Akunnya tetap ada untuk anak lain.',
            'Lepas'
          );
          if (!lanjut) return;
          try {
            const data = await kirim(
              '{{ url('/poin-siswa/orang-tua/hubungan') }}/' + btn.dataset.id,
              'DELETE', null
            );
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      document.querySelectorAll('.btn-reset').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          const lanjut = await konfirmasi(
            'Reset kata sandi ' + btn.dataset.nama + '?',
            'Kata sandi lamanya berhenti berlaku dan kata sandi acak baru '
              + 'ditampilkan sekali untuk diteruskan ke orang tua itu.',
            'Reset'
          );
          if (!lanjut) return;
          try {
            const data = await kirim(
              '{{ url('/poin-siswa/orang-tua') }}/' + btn.dataset.id + '/reset-sandi',
              'POST', {}
            );
            tampilKredensial(data.message, data.data);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      document.querySelectorAll('.btn-status').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          const nonaktifkan = btn.dataset.nonaktif === '1';
          const lanjut = await konfirmasi(
            (nonaktifkan ? 'Nonaktifkan' : 'Aktifkan lagi') + ' akun ' + btn.dataset.nama + '?',
            nonaktifkan
              ? 'Orang tua itu langsung dikeluarkan dan tidak bisa masuk lagi, '
                + 'termasuk untuk anaknya di sekolah lain.'
              : 'Orang tua itu bisa masuk lagi dengan kata sandi terakhirnya.',
            nonaktifkan ? 'Nonaktifkan' : 'Aktifkan'
          );
          if (!lanjut) return;
          try {
            const data = await kirim(
              '{{ url('/poin-siswa/orang-tua') }}/' + btn.dataset.id + '/status',
              'POST', { nonaktif: nonaktifkan ? 1 : 0 }
            );
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });
    });
  </script>
@endsection
