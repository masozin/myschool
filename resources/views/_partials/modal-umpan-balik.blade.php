{{-- Modal kritik/saran: muncul sesudah login selama pengguna
     belum pernah mengisi umpan balik, sekali per sesi login.
     Sesudah mengisi (baris umpan_balik ada) tidak pernah
     muncul lagi. Ditunda = muncul lagi pada login berikutnya. --}}
@auth
  @php
    $tampilUmpanBalik = !session('umpan_balik_ditampilkan')
      && \Illuminate\Support\Facades\Schema::hasTable('umpan_balik')
      && !\App\Models\UmpanBalik::where('user_id', auth()->id())->exists();
    if ($tampilUmpanBalik) {
      session(['umpan_balik_ditampilkan' => true]);
    }
  @endphp

  @if ($tampilUmpanBalik)
    @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
    @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])

    <div class="modal fade" id="modalUmpanBalik" tabindex="-1" aria-labelledby="modalUmpanBalikLabel"
      aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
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
              <label class="form-label d-block">Penilaian kepuasan</label>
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
                Pilih dulu penilaian bintangnya.
              </div>
            </div>

            <div class="mb-1">
              <label class="form-label" for="umpanBalikTeks">Kritik / saran</label>
              <textarea class="form-control" id="umpanBalikTeks" rows="4" maxlength="2000"
                placeholder="Tulis kritik atau saran Anda di sini (boleh dikosongkan)"></textarea>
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
            penilaian = parseInt(tombol.dataset.nilai, 10);
            galatBintang.classList.add('d-none');
            gambarBintang();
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
          if (penilaian < 1) {
            galatBintang.classList.remove('d-none');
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
                penilaian: penilaian,
                kritik_saran: document.getElementById('umpanBalikTeks').value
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
