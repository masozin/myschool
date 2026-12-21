@extends('layouts/layoutMaster')

@section('title', 'Pengaturan Poin Siswa')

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
        <i class="icon-base ri ri-settings-3-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Pengaturan Poin Siswa</h4>
        <small class="text-body-secondary">
          {{ $sekolah?->detailTerbaru?->nama_sekolah ?? 'Sekolah konteks belum dipilih' }}
        </small>
        <div class="small text-body-secondary">
          Jenis prestasi, jenis pelanggaran, dan batas tindak lanjut diatur di sini.
          Mengubah nilai poin tidak mengubah catatan lama.
        </div>
      </div>
      <a class="btn btn-outline-secondary" href="{{ route('poin-siswa.index') }}">
        <i class="icon-base ri ri-arrow-left-line me-1"></i>Kembali ke Rekap
      </a>
    </div>
  </div>

  @if (!$sekolah || !$pengaturan)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks belum dipilih, sehingga pengaturan poin siswa belum dapat ditampilkan.
      Pilih sekolah terlebih dahulu lewat pemilih sekolah.
    </div>
  @else
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h5 class="mb-0 flex-grow-1">Jenis Prestasi dan Pelanggaran</h5>
            <button type="button" class="btn btn-primary btn-sm" id="btn-jenis-baru">
              <i class="icon-base ri ri-add-line me-1"></i>Tambah Jenis
            </button>
          </div>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th>Kategori</th>
                  <th>Nama</th>
                  <th class="text-center">Poin</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($daftarJenis as $j)
                  <tr>
                    <td>
                      @if ($j->kategori === 'prestasi')
                        <span class="badge bg-label-success">Prestasi</span>
                      @endif
                      @if ($j->kategori === 'pelanggaran')
                        <span class="badge bg-label-danger">Pelanggaran</span>
                      @endif
                    </td>
                    <td class="fw-semibold">{{ $j->nama }}</td>
                    <td class="text-center">{{ $j->poin }}</td>
                    <td>
                      @if ($j->aktif)
                        <span class="badge bg-label-primary">Aktif</span>
                      @endif
                      @if (!$j->aktif)
                        <span class="badge bg-label-secondary">Nonaktif</span>
                      @endif
                    </td>
                    <td class="text-end text-nowrap">
                      <button type="button" class="btn btn-sm btn-icon btn-text-primary btn-jenis-ubah"
                        title="Ubah" data-id="{{ $j->id }}" data-kategori="{{ $j->kategori }}"
                        data-nama="{{ $j->nama }}" data-poin="{{ $j->poin }}"
                        data-aktif="{{ $j->aktif ? '1' : '0' }}">
                        <i class="icon-base ri ri-edit-line"></i>
                      </button>
                      <button type="button" class="btn btn-sm btn-icon btn-text-danger btn-jenis-hapus"
                        title="Hapus" data-id="{{ $j->id }}" data-nama="{{ $j->nama }}">
                        <i class="icon-base ri ri-delete-bin-line"></i>
                      </button>
                    </td>
                  </tr>
                @endforeach
                @if ($daftarJenis->isEmpty())
                  <tr>
                    <td colspan="5" class="text-center text-body-secondary py-4">
                      Belum ada jenis poin. Tambahkan jenis prestasi atau pelanggaran pertama.
                    </td>
                  </tr>
                @endif
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card">
          <div class="card-header">
            <h5 class="mb-0">Batas Tindak Lanjut Pelanggaran</h5>
          </div>
          <div class="card-body">
            <form id="form-batas">
              <div class="mb-3">
                <label class="form-label" for="batas-wali">Poin mencapai, ditangani wali kelas</label>
                <input type="number" class="form-control" id="batas-wali" min="1" required
                  value="{{ $pengaturan->batas_wali_kelas }}">
              </div>
              <div class="mb-3">
                <label class="form-label" for="batas-bk">Poin mencapai, ditangani guru BK</label>
                <input type="number" class="form-control" id="batas-bk" min="1" required
                  value="{{ $pengaturan->batas_guru_bk }}">
              </div>
              <div class="mb-3">
                <label class="form-label" for="batas-orang-tua">Poin mencapai, panggil orang tua</label>
                <input type="number" class="form-control" id="batas-orang-tua" min="1" required
                  value="{{ $pengaturan->batas_orang_tua }}">
              </div>
              <div class="form-text mb-3">
                Siswa yang poin pelanggarannya mencapai batas ditandai di rekap.
              </div>
              <button type="submit" class="btn btn-primary w-100" id="batas-simpan">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan Batas
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <div class="modal fade" id="modal-jenis" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <form id="form-jenis">
            <div class="modal-header">
              <h5 class="modal-title mb-0" id="jenis-judul">Tambah Jenis Poin</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
              <input type="hidden" id="jenis-id" value="">
              <div class="mb-3">
                <label class="form-label" for="jenis-kategori">Kategori</label>
                <select class="form-select" id="jenis-kategori" required>
                  <option value="prestasi">Prestasi</option>
                  <option value="pelanggaran">Pelanggaran</option>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="jenis-nama">Nama</label>
                <input type="text" class="form-control" id="jenis-nama" maxlength="150" required
                  placeholder="Mis. Juara lomba tingkat kecamatan">
                <div class="form-text">
                  Nama jenis tidak boleh kembar dengan jenis lain di sekolah ini.
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label" for="jenis-poin">Nilai Poin</label>
                <input type="number" class="form-control" id="jenis-poin" min="1" max="10000" required>
              </div>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="jenis-aktif" checked>
                <label class="form-check-label" for="jenis-aktif">Aktif, bisa dipilih guru saat mencatat</label>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary" id="jenis-simpan">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
      const daftarJenis = @json($daftarJenis->map(fn ($j) => ['id' => $j->id, 'nama' => $j->nama])->values());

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

      function modalJenis() {
        const el = document.getElementById('modal-jenis');
        if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) return null;
        return bootstrap.Modal.getOrCreateInstance(el);
      }

      function bukaJenis(jenis) {
        document.getElementById('jenis-judul').textContent =
          jenis ? 'Ubah Jenis Poin' : 'Tambah Jenis Poin';
        document.getElementById('jenis-id').value = jenis ? jenis.id : '';
        document.getElementById('jenis-kategori').value = jenis ? jenis.kategori : 'prestasi';
        document.getElementById('jenis-nama').value = jenis ? jenis.nama : '';
        document.getElementById('jenis-poin').value = jenis ? jenis.poin : '';
        document.getElementById('jenis-aktif').checked = jenis ? jenis.aktif : true;
        modalJenis()?.show();
      }

      const btnBaru = document.getElementById('btn-jenis-baru');
      if (btnBaru) {
        btnBaru.addEventListener('click', function() { bukaJenis(null); });
      }

      document.querySelectorAll('.btn-jenis-ubah').forEach(function(btn) {
        btn.addEventListener('click', function() {
          bukaJenis({
            id: btn.dataset.id,
            kategori: btn.dataset.kategori,
            nama: btn.dataset.nama,
            poin: btn.dataset.poin,
            aktif: btn.dataset.aktif === '1'
          });
        });
      });

      document.querySelectorAll('.btn-jenis-hapus').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          let lanjut = true;
          if (window.Swal) {
            const hasil = await Swal.fire({
              icon: 'warning',
              title: 'Hapus jenis "' + btn.dataset.nama + '"?',
              text: 'Catatan lama yang memakai jenis ini tetap tampil apa adanya.',
              showCancelButton: true,
              confirmButtonText: 'Hapus',
              cancelButtonText: 'Batal'
            });
            lanjut = hasil.isConfirmed;
          } else {
            lanjut = confirm('Hapus jenis "' + btn.dataset.nama + '"?');
          }
          if (!lanjut) return;

          try {
            const res = await fetch('{{ url('/poin-siswa/jenis') }}/' + btn.dataset.id, {
              method: 'DELETE',
              headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token }
            });
            const data = await bacaJson(res);
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
          }
        });
      });

      const formJenis = document.getElementById('form-jenis');
      if (formJenis) {
        formJenis.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const tombol = document.getElementById('jenis-simpan');
          const id = document.getElementById('jenis-id').value;

          // Nama jenis tidak boleh kembar (server juga
          // menolak). Mengubah jenis lama tanpa mengganti
          // namanya tetap boleh walaupun namanya kembar.
          const namaJenis = document.getElementById('jenis-nama').value.trim();
          const normalNama = function(teks) {
            return teks.trim().replace(/\s+/g, ' ').toLowerCase();
          };
          const jenisSendiri = daftarJenis.find(function(j) {
            return String(j.id) === String(id);
          });
          const namaTidakBerubah = jenisSendiri
            && normalNama(namaJenis) === normalNama(jenisSendiri.nama);
          const kembar = !namaTidakBerubah && daftarJenis.some(function(j) {
            return String(j.id) !== String(id)
              && normalNama(j.nama) === normalNama(namaJenis);
          });
          if (kembar) {
            tampilGalat('Nama jenis "' + namaJenis + '" sudah dipakai jenis lain '
              + 'di sekolah ini. Nama jenis tidak boleh kembar supaya guru '
              + 'tidak salah pilih. Pakai nama lain.');
            return;
          }

          tombol.disabled = true;
          tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';

          try {
            const res = await fetch(
              id ? '{{ url('/poin-siswa/jenis') }}/' + id : '{{ route('poin-siswa.jenis.simpan') }}',
              {
                method: id ? 'PUT' : 'POST',
                headers: {
                  'Accept': 'application/json',
                  'Content-Type': 'application/json',
                  'X-CSRF-TOKEN': token
                },
                body: JSON.stringify({
                  kategori: document.getElementById('jenis-kategori').value,
                  nama: document.getElementById('jenis-nama').value,
                  poin: document.getElementById('jenis-poin').value,
                  aktif: document.getElementById('jenis-aktif').checked ? 1 : 0
                })
              }
            );
            const data = await bacaJson(res);
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
            tombol.innerHTML = '<i class="icon-base ri ri-save-line me-1"></i>Simpan';
          }
        });
      }

      const formBatas = document.getElementById('form-batas');
      if (formBatas) {
        formBatas.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          const tombol = document.getElementById('batas-simpan');
          tombol.disabled = true;
          tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';

          try {
            const res = await fetch('{{ route('poin-siswa.batas.simpan') }}', {
              method: 'POST',
              headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token
              },
              body: JSON.stringify({
                batas_wali_kelas: document.getElementById('batas-wali').value,
                batas_guru_bk: document.getElementById('batas-bk').value,
                batas_orang_tua: document.getElementById('batas-orang-tua').value
              })
            });
            const data = await bacaJson(res);
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
            tombol.innerHTML = '<i class="icon-base ri ri-save-line me-1"></i>Simpan Batas';
          }
        });
      }
    });
  </script>
@endsection
