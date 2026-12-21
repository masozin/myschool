{{-- Modal kritik/saran: muncul sesudah login selama pengguna
     belum pernah mengisi umpan balik, sekali per sesi login.
     Sesudah mengisi (baris umpan_balik ada) tidak pernah
     muncul lagi. Ditunda = muncul lagi pada login berikutnya.
     Selain bintang keseluruhan, pengguna menilai fitur yang
     aktif di sekolahnya (Admin: semua fitur) dan boleh
     menulis fitur yang diinginkan ada di aplikasi ini. --}}
@auth
  @php
    $tampilUmpanBalik = !auth()->user()->orangTuaMurni()
      && !session('umpan_balik_ditampilkan')
      && \Illuminate\Support\Facades\Schema::hasTable('umpan_balik')
      && !\App\Models\UmpanBalik::where('user_id', auth()->id())->exists();
    if ($tampilUmpanBalik) {
      session(['umpan_balik_ditampilkan' => true]);
    }
    $daftarFiturUmpanBalik = collect();
    if ($tampilUmpanBalik
      && \Illuminate\Support\Facades\Schema::hasTable('umpan_balik_fitur')
      && \Illuminate\Support\Facades\Schema::hasTable('tabel_fitur')) {
      $daftarFiturUmpanBalik = \App\Models\Fitur::whereIn('kode', \App\Helpers\FiturHelper::semua())
        ->orderBy('nama')
        ->get(['kode', 'nama']);
    }
  @endphp

  @if ($tampilUmpanBalik)
    @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
    @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])

    <div class="modal fade" id="modalUmpanBalik" tabindex="-1" aria-labelledby="modalUmpanBalikLabel"
      aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title d-flex align-items-center gap-2" id="modalUmpanBalikLabel">
              <i class="icon-base ri ri-chat-smile-2-line text-primary"></i>
              Bagaimana pengalaman Anda memakai aplikasi ini?
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <p class="text-body-secondary">
              Kritik dan saran Anda membantu kami memperbaiki aplikasi ini.
              Cukup diisi sekali, sesudah itu pertanyaan ini tidak muncul lagi.
            </p>

            <div class="mb-3">
              <label class="form-label d-block mb-1">Penilaian keseluruhan</label>
              <div id="umpanBalikBintang" class="d-flex gap-1" role="radiogroup"
                aria-label="Penilaian kepuasan 1 sampai 5 bintang">
                @for ($bintang = 1; $bintang <= 5; $bintang++)
                  <button type="button" class="btn btn-icon btn-text-secondary p-1 umpan-balik-bintang"
                    data-nilai="{{ $bintang }}" role="radio" aria-checked="false"
                    aria-label="{{ $bintang }} bintang" title="{{ $bintang }} bintang">
                    <i class="icon-base ri ri-star-line icon-28px"></i>
                  </button>
                @endfor
              </div>
              <div class="invalid-feedback d-block d-none" id="umpanBalikGalatBintang">
                Pilih penilaian bintang keseluruhan atau nilai minimal satu fitur di bawah.
              </div>
            </div>

            @if ($daftarFiturUmpanBalik->isNotEmpty())
              <div class="mb-3">
                <label class="form-label d-block mb-1">
                  Seberapa membantu fitur-fitur di sekolah Anda?
                </label>
                <small class="text-body-secondary d-block mb-2">
                  Ketuk bintang untuk fitur yang Anda kenal, lewati yang tidak
                  terpakai. Ketuk bintang yang sama lagi untuk membatalkan.
                </small>
                <div class="border rounded px-3">
                  @foreach ($daftarFiturUmpanBalik as $fiturUmpanBalik)
                    <div
                      class="d-flex flex-wrap align-items-center justify-content-between gap-1 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                      <span class="fw-medium">{{ $fiturUmpanBalik->nama }}</span>
                      <span class="d-flex gap-1" role="radiogroup"
                        aria-label="Penilaian fitur {{ $fiturUmpanBalik->nama }}">
                        @for ($bintang = 1; $bintang <= 5; $bintang++)
                          <button type="button"
                            class="btn btn-icon btn-text-secondary p-1 umpan-balik-fitur-bintang"
                            data-kode="{{ $fiturUmpanBalik->kode }}"
                            data-nilai="{{ $bintang }}" role="radio" aria-checked="false"
                            aria-label="{{ $fiturUmpanBalik->nama }}: {{ $bintang }} bintang"
                            title="{{ $bintang }} bintang">
                            <i class="icon-base ri ri-star-line icon-22px"></i>
                          </button>
                        @endfor
                      </span>
                    </div>
                  @endforeach
                </div>
              </div>
            @endif

            <div class="mb-3">
              <label class="form-label" for="umpanBalikTeks">Kritik / saran</label>
              <textarea class="form-control" id="umpanBalikTeks" rows="4" maxlength="2000"
                placeholder="Tulis kritik atau saran Anda di sini (boleh dikosongkan)"></textarea>
            </div>

            <div class="mb-1">
              <label class="form-label" for="umpanBalikFiturDiinginkan">
                Fitur apa yang ingin Bapak/Ibu ada di aplikasi ini?
              </label>
              <textarea class="form-control" id="umpanBalikFiturDiinginkan" rows="3" maxlength="2000"
                placeholder="Contoh: pengingat jadwal piket, cetak kartu siswa, laporan kehadiran orang tua (boleh dikosongkan)"></textarea>
            </div>
            <div class="alert alert-danger d-none mt-3 mb-0" id="umpanBalikGalat" role="alert"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
              Nanti saja
            </button>
            <button type="button" class="btn btn-primary" id="umpanBalikKirim">
              <i class="icon-base ri ri-send-plane-line me-1"></i>Kirim
            </button>
          </div>
        </div>
      </div>
    </div>

    <script>
      document.addEventListener('DOMContentLoaded', function() {
        var modalEl = document.getElementById('modalUmpanBalik');
        if (!modalEl) return;

        var penilaian = 0;
        var tombolBintang = modalEl.querySelectorAll('.umpan-balik-bintang');
        var galatBintang = document.getElementById('umpanBalikGalatBintang');
        var galat = document.getElementById('umpanBalikGalat');
        var tombolKirim = document.getElementById('umpanBalikKirim');

        function gambarBintang() {
          tombolBintang.forEach(function(tombol) {
            var nilai = parseInt(tombol.dataset.nilai, 10);
            var ikon = tombol.querySelector('i');
            var aktif = nilai <= penilaian;
            ikon.classList.toggle('ri-star-fill', aktif);
            ikon.classList.toggle('ri-star-line', !aktif);
            ikon.classList.toggle('text-warning', aktif);
            tombol.setAttribute('aria-checked', nilai === penilaian ? 'true' : 'false');
          });
        }

        tombolBintang.forEach(function(tombol) {
          tombol.addEventListener('click', function() {
            var nilai = parseInt(tombol.dataset.nilai, 10);
            // Ketuk bintang yang sama lagi untuk membatalkan.
            penilaian = penilaian === nilai ? 0 : nilai;
            galatBintang.classList.add('d-none');
            gambarBintang();
          });
        });

        var penilaianFitur = {};
        var tombolBintangFitur = modalEl.querySelectorAll('.umpan-balik-fitur-bintang');

        function gambarBintangFitur(kode) {
          var terpilih = penilaianFitur[kode] || 0;
          tombolBintangFitur.forEach(function(tombol) {
            if (tombol.dataset.kode !== kode) return;
            var nilai = parseInt(tombol.dataset.nilai, 10);
            var ikon = tombol.querySelector('i');
            var aktif = nilai <= terpilih;
            ikon.classList.toggle('ri-star-fill', aktif);
            ikon.classList.toggle('ri-star-line', !aktif);
            ikon.classList.toggle('text-warning', aktif);
            tombol.setAttribute('aria-checked', nilai === terpilih ? 'true' : 'false');
          });
        }

        tombolBintangFitur.forEach(function(tombol) {
          tombol.addEventListener('click', function() {
            var kode = tombol.dataset.kode;
            var nilai = parseInt(tombol.dataset.nilai, 10);
            // Ketuk bintang yang sama lagi = fitur dilewati.
            if (penilaianFitur[kode] === nilai) {
              delete penilaianFitur[kode];
            } else {
              penilaianFitur[kode] = nilai;
            }
            galatBintang.classList.add('d-none');
            gambarBintangFitur(kode);
          });
        });

        function tampilkanModal() {
          if (typeof bootstrap === 'undefined' || !bootstrap.Modal) return false;
          bootstrap.Modal.getOrCreateInstance(modalEl).show();
          return true;
        }
        if (!tampilkanModal()) {
          // Bundel Vite tertunda: coba lagi sesaat sesudahnya.
          setTimeout(tampilkanModal, 600);
        }

        tombolKirim.addEventListener('click', async function() {
          if (penilaian < 1 && Object.keys(penilaianFitur).length === 0) {
            galatBintang.classList.remove('d-none');
            galatBintang.scrollIntoView({
              behavior: 'smooth',
              block: 'center'
            });
            return;
          }
          galat.classList.add('d-none');
          tombolKirim.disabled = true;
          var teksAsli = tombolKirim.innerHTML;
          tombolKirim.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1"></span>Mengirim...';

          try {
            var response = await fetch(@json(route('umpan-balik.simpan')), {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
              },
              body: JSON.stringify({
                penilaian: penilaian > 0 ? penilaian : null,
                kritik_saran: document.getElementById('umpanBalikTeks').value,
                fitur_diinginkan: document.getElementById('umpanBalikFiturDiinginkan').value,
                fitur: penilaianFitur
              })
            });
            var hasil = await response.json().catch(function() {
              return {};
            });

            if (!response.ok) {
              var pesan = hasil.message ||
                'Umpan balik gagal dikirim (kode ' + response.status + '). Silakan coba lagi.';
              if (hasil.errors) {
                pesan = Object.values(hasil.errors).flat().join(' ');
              }
              throw new Error(pesan);
            }

            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
              bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
            if (typeof Swal !== 'undefined') {
              Swal.fire({
                icon: 'success',
                title: 'Terima kasih!',
                text: hasil.message || 'Umpan balik Anda sudah kami terima.',
                customClass: {
                  confirmButton: 'btn btn-primary'
                }
              });
            }
          } catch (error) {
            galat.textContent = error.message ||
              'Umpan balik gagal dikirim. Periksa koneksi lalu coba lagi.';
            galat.classList.remove('d-none');
          } finally {
            tombolKirim.disabled = false;
            tombolKirim.innerHTML = teksAsli;
          }
        });
      });
    </script>
  @endif
@endauth
