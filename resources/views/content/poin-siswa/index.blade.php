@extends('layouts/layoutMaster')

@section('title', 'Poin Siswa')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/flatpickr/flatpickr.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/flatpickr/flatpickr.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-medal-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Poin Siswa</h4>
        <small class="text-body-secondary">
          {{ $sekolah?->detailTerbaru?->nama_sekolah ?? 'Sekolah konteks belum dipilih' }}
          — {{ $labelSemester }}
        </small>
        <div class="small text-body-secondary">
          Poin prestasi dan poin pelanggaran dihitung terpisah, tidak dicampur.
        </div>
      </div>
      @if ($sekolah && $semester)
        @if ($bisaCatat && !$terkunci)
          <button type="button" class="btn btn-primary" id="btn-catat-baru">
            <i class="icon-base ri ri-add-line me-1"></i>Catat Kejadian
          </button>
        @endif
        <a class="btn btn-outline-primary" target="_blank" rel="noopener"
          href="{{ route('poin-siswa.cetak-rombel', ['semester_id' => $semester->id, 'rombel_id' => $rombelId]) }}">
          <i class="icon-base ri ri-printer-line me-1"></i>Cetak Rekap
        </a>
        @if ($bisaAtur)
          <a class="btn btn-outline-secondary" href="{{ route('poin-siswa.orang-tua.index') }}">
            <i class="icon-base ri ri-parent-line me-1"></i>Akun Orang Tua
          </a>
          <a class="btn btn-outline-secondary" href="{{ route('poin-siswa.pengaturan') }}">
            <i class="icon-base ri ri-settings-3-line me-1"></i>Pengaturan
          </a>
        @endif
      @endif
    </div>
  </div>

  @if (!$sekolah || !$semester)
    <div class="alert alert-warning" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>
      Sekolah konteks atau semester belum dipilih, sehingga poin siswa belum dapat ditampilkan.
      Pilih sekolah terlebih dahulu lewat pemilih sekolah.
    </div>
  @else
    <div class="card mb-4">
      <div class="card-body">
        <form method="GET" action="{{ route('poin-siswa.index') }}" class="row g-3 align-items-end">
          <div class="col-md-4">
            <label class="form-label" for="saring-semester">Semester</label>
            <select class="form-select" name="semester_id" id="saring-semester">
              @foreach ($daftarSemester as $s)
                <option value="{{ $s->id }}" @selected($s->id === $semester->id)>
                  Semester {{ $s->semester }} {{ $s->tahun_pelajaran }}
                  @if ($s->is_active)
                    (aktif)
                  @endif
                </option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="saring-rombel">Rombel</label>
            <select class="form-select" name="rombel_id" id="saring-rombel">
              <option value="">Semua Rombel</option>
              @foreach ($daftarRombel as $r)
                <option value="{{ $r->id }}" @selected($r->id === $rombelId)>{{ $r->nama_rombel }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="cari-siswa">Cari Nama Siswa</label>
            <input type="text" class="form-control" id="cari-siswa" placeholder="Ketik nama siswa...">
          </div>
        </form>
        <div class="small text-body-secondary mt-3">
          Batas tindak lanjut pelanggaran:
          {{ $pengaturan->batas_wali_kelas }} poin wali kelas,
          {{ $pengaturan->batas_guru_bk }} poin guru BK,
          {{ $pengaturan->batas_orang_tua }} poin panggil orang tua.
        </div>
      </div>
    </div>

    @if ($terkunci)
      <div class="alert alert-info" role="alert">
        <i class="icon-base ri ri-lock-line me-1"></i>
        {{ $labelSemester }} bukan semester aktif, jadi catatannya hanya dapat dilihat dan dicetak.
      </div>
    @endif

    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0" id="tabel-poin">
          <thead>
            <tr>
              <th style="width: 48px;">No</th>
              <th>Nama Siswa</th>
              <th>Rombel</th>
              <th class="text-center">Poin Prestasi</th>
              <th class="text-center">Poin Pelanggaran</th>
              <th>Tindak Lanjut</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($baris as $b)
              <tr data-nama="{{ strtolower($b['nama']) }}">
                <td>{{ $loop->iteration }}</td>
                <td>
                  <div class="fw-semibold">{{ $b['nama'] }}</div>
                  @if ($b['nisn'])
                    <small class="text-body-secondary">NISN {{ $b['nisn'] }}</small>
                  @endif
                  @if (!$b['anggota_aktif'])
                    <div><span class="badge bg-label-secondary">Sudah bukan anggota rombel</span></div>
                  @endif
                </td>
                <td>{{ $b['nama_rombel'] }}</td>
                <td class="text-center">
                  @if ($b['poin_prestasi'] > 0)
                    <span class="badge bg-label-success">{{ $b['poin_prestasi'] }}</span>
                  @endif
                  @if ($b['poin_prestasi'] === 0)
                    <span class="text-body-secondary">0</span>
                  @endif
                </td>
                <td class="text-center">
                  @if ($b['poin_pelanggaran'] > 0)
                    <span class="badge bg-label-danger">{{ $b['poin_pelanggaran'] }}</span>
                  @endif
                  @if ($b['poin_pelanggaran'] === 0)
                    <span class="text-body-secondary">0</span>
                  @endif
                </td>
                <td>
                  @if ($b['tindak_lanjut'])
                    <span class="badge {{ $b['tindak_lanjut']['kelas'] }}">{{ $b['tindak_lanjut']['label'] }}</span>
                  @endif
                  @if (!$b['tindak_lanjut'])
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="text-end text-nowrap">
                  <button type="button" class="btn btn-sm btn-icon btn-text-primary btn-riwayat"
                    title="Lihat riwayat" data-siswa-id="{{ $b['siswa_id'] }}">
                    <i class="icon-base ri ri-history-line"></i>
                  </button>
                  @if ($bisaCatat && !$terkunci && $b['anggota_aktif'])
                    <button type="button" class="btn btn-sm btn-icon btn-text-success btn-catat-siswa"
                      title="Catat kejadian untuk siswa ini" data-siswa-id="{{ $b['siswa_id'] }}">
                      <i class="icon-base ri ri-add-line"></i>
                    </button>
                  @endif
                  <a class="btn btn-sm btn-icon btn-text-secondary" title="Cetak riwayat siswa ini"
                    target="_blank" rel="noopener"
                    href="{{ route('poin-siswa.cetak-siswa', ['siswaId' => $b['siswa_id'], 'semester_id' => $semester->id]) }}">
                    <i class="icon-base ri ri-printer-line"></i>
                  </a>
                </td>
              </tr>
            @endforeach
            @if (empty($baris))
              <tr>
                <td colspan="7" class="text-center text-body-secondary py-4">
                  Belum ada siswa anggota rombel pada semester ini.
                </td>
              </tr>
            @endif
          </tbody>
        </table>
      </div>
    </div>
  @endif

  @if ($sekolah && $semester)
    {{-- Modal riwayat satu siswa --}}
    <div class="modal fade" id="modal-riwayat" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <h5 class="modal-title mb-0" id="riwayat-nama">Riwayat Poin</h5>
              <small class="text-body-secondary" id="riwayat-ringkas"></small>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
          </div>
          <div class="modal-body">
            <div id="riwayat-isi" class="text-body-secondary">Memuat riwayat...</div>
          </div>
          <div class="modal-footer">
            <a class="btn btn-outline-primary" id="riwayat-cetak" href="#" target="_blank" rel="noopener">
              <i class="icon-base ri ri-printer-line me-1"></i>Cetak Riwayat
            </a>
            @if ($bisaCatat && !$terkunci)
              <button type="button" class="btn btn-primary" id="riwayat-catat">
                <i class="icon-base ri ri-add-line me-1"></i>Catat Kejadian
              </button>
            @endif
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          </div>
        </div>
      </div>
    </div>

    {{-- Modal catat / ubah kejadian --}}
    <div class="modal fade" id="modal-catatan" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <form id="form-catatan" enctype="multipart/form-data">
            <div class="modal-header">
              <h5 class="modal-title mb-0" id="catatan-judul">Catat Kejadian</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
              <input type="hidden" id="catatan-id" value="">
              <div class="mb-3">
                <label class="form-label" for="catatan-siswa">Siswa</label>
                <select class="form-select" id="catatan-siswa">
                  <option value="">Pilih siswa...</option>
                  @foreach ($daftarSiswaCatat as $b)
                    @if ($b['anggota_aktif'])
                      <option value="{{ $b['siswa_id'] }}">{{ $b['nama'] }} — {{ $b['nama_rombel'] }}</option>
                    @endif
                  @endforeach
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label" for="catatan-jenis">Jenis Prestasi / Pelanggaran</label>
                <select class="form-select" id="catatan-jenis" required>
                  <option value="">Pilih jenis...</option>
                  <optgroup label="Prestasi">
                    @foreach ($jenisAktif->where('kategori', 'prestasi') as $j)
                      <option value="{{ $j->id }}">{{ $j->nama }} ({{ $j->poin }} poin)</option>
                    @endforeach
                  </optgroup>
                  <optgroup label="Pelanggaran">
                    @foreach ($jenisAktif->where('kategori', 'pelanggaran') as $j)
                      <option value="{{ $j->id }}">{{ $j->nama }} ({{ $j->poin }} poin)</option>
                    @endforeach
                  </optgroup>
                </select>
                @if ($jenisAktif->isEmpty())
                  <div class="form-text text-danger">
                    Belum ada jenis poin yang aktif. Admin atau Operator mengaturnya di halaman Pengaturan.
                  </div>
                @endif
              </div>
              <div class="mb-3">
                <label class="form-label" for="catatan-tanggal">Tanggal Kejadian</label>
                <input type="text" class="form-control" id="catatan-tanggal" placeholder="dd/mm/yyyy">
              </div>
              <div class="mb-3">
                <label class="form-label" for="catatan-keterangan">Keterangan</label>
                <textarea class="form-control" id="catatan-keterangan" rows="3" maxlength="1000"
                  placeholder="Keterangan singkat kejadian (boleh kosong)"></textarea>
              </div>
              <div class="mb-3">
                <label class="form-label" for="catatan-bukti">Foto Bukti (boleh kosong)</label>
                <input type="file" class="form-control" id="catatan-bukti" accept="image/jpeg,image/png">
                <div class="form-text">Foto dikecilkan dulu sebelum dikirim, yang tersimpan paling besar 1 MB.</div>
                <div class="small mt-2 d-none" id="catatan-bukti-lama">
                  Bukti sekarang: <a href="#" target="_blank" rel="noopener" id="catatan-bukti-tautan"></a>
                  <div class="form-check mt-1">
                    <input class="form-check-input" type="checkbox" id="catatan-hapus-bukti">
                    <label class="form-check-label" for="catatan-hapus-bukti">Hapus foto bukti ini</label>
                  </div>
                </div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
              <button type="submit" class="btn btn-primary" id="catatan-simpan">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    @include('_partials.kompres-foto-js')
  @endif
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const semesterId = {{ $semester?->id ?? 'null' }};
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

      // Saringan semester/rombel langsung menampilkan.
      ['saring-semester', 'saring-rombel'].forEach(function(id) {
        const el = document.getElementById(id);
        if (el) {
          el.addEventListener('change', function() {
            el.form.submit();
          });
        }
      });

      // Cari nama menyaring baris tabel di tempat.
      const cari = document.getElementById('cari-siswa');
      if (cari) {
        cari.addEventListener('input', function() {
          const kata = cari.value.trim().toLowerCase();
          document.querySelectorAll('#tabel-poin tbody tr[data-nama]').forEach(function(tr) {
            tr.style.display = tr.dataset.nama.includes(kata) ? '' : 'none';
          });
        });
      }

      if (!semesterId) return;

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

      function modalDari(id) {
        const el = document.getElementById(id);
        if (!el || typeof bootstrap === 'undefined' || !bootstrap.Modal) return null;
        return bootstrap.Modal.getOrCreateInstance(el);
      }

      // Escape penuh termasuk kutip — helper global.
      function lepasTeks(teks) {
        return window.escHtml(teks);
      }

      // Satu sisi isi jejak sebagai teks ringkas.
      function ringkasIsiJejak(isi) {
        if (!isi) return '-';
        return isi.kategori_label + ' ' + isi.poin + ' poin — ' + isi.nama_kejadian
          + ', kejadian ' + isi.tanggal_label
          + (isi.keterangan ? ', keterangan: ' + isi.keterangan : '')
          + ', foto bukti ' + (isi.ada_bukti ? 'ada' : 'tidak ada');
      }

      function barisBedaJejak(label, sebelum, sesudah) {
        if (String(sebelum ?? '') === String(sesudah ?? '')) return '';
        return '<div class="small">' + label + ': '
          + lepasTeks(String(sebelum || '-')) + ' → '
          + lepasTeks(String(sesudah || '-')) + '</div>';
      }

      // Bagian jejak perubahan di bawah daftar catatan:
      // siapa mengubah/menghapus, kapan, sebelum-sesudah.
      function bagianJejak(jejak) {
        if (!jejak.length) return '';
        const isi = jejak.map(function(j) {
          const lencana = j.aksi === 'hapus'
            ? '<span class="badge bg-label-danger">Dihapus</span>'
            : '<span class="badge bg-label-warning">Diubah</span>';
          let rincian = '';
          if (j.aksi === 'hapus') {
            rincian = '<div class="small">Isi catatan yang dihapus: '
              + lepasTeks(ringkasIsiJejak(j.sebelum)) + '</div>';
          } else {
            rincian = barisBedaJejak('Siswa', j.sebelum_nama_siswa, j.sesudah_nama_siswa)
              + barisBedaJejak('Nama kejadian', j.sebelum?.nama_kejadian, j.sesudah?.nama_kejadian)
              + barisBedaJejak('Kategori', j.sebelum?.kategori_label, j.sesudah?.kategori_label)
              + barisBedaJejak('Poin', j.sebelum?.poin, j.sesudah?.poin)
              + barisBedaJejak('Tanggal kejadian', j.sebelum?.tanggal_label, j.sesudah?.tanggal_label)
              + barisBedaJejak('Keterangan', j.sebelum?.keterangan, j.sesudah?.keterangan)
              + barisBedaJejak('Foto bukti',
                j.sebelum?.ada_bukti ? 'ada' : 'tidak ada',
                j.sesudah?.ada_bukti ? 'ada' : 'tidak ada');
            if (!rincian) {
              rincian = '<div class="small">Isi sesudah diubah: '
                + lepasTeks(ringkasIsiJejak(j.sesudah)) + '</div>';
            }
          }
          return '<div class="border-bottom py-2">' + lencana
            + ' <span class="small text-body-secondary">oleh ' + lepasTeks(j.pelaku)
            + ' pada ' + lepasTeks(j.waktu_label)
            + ' · dicatat pertama oleh ' + lepasTeks(j.pencatat) + '</span>'
            + rincian + '</div>';
        }).join('');
        return '<h6 class="mt-4 mb-1">Jejak Perubahan</h6>'
          + '<div class="small text-body-secondary mb-1">Catatan yang diubah atau '
          + 'dihapus tetap meninggalkan jejak di sini.</div>' + isi;
      }

      // Select2 untuk pilihan siswa yang panjang.
      const pilihSiswa = document.getElementById('catatan-siswa');
      if (pilihSiswa && window.jQuery && jQuery.fn.select2) {
        jQuery(pilihSiswa).select2({
          dropdownParent: jQuery('#modal-catatan'),
          placeholder: 'Pilih siswa...',
          width: '100%'
        });
      }

      function aturPilihSiswa(nilai) {
        if (!pilihSiswa) return;
        pilihSiswa.value = nilai ? String(nilai) : '';
        if (window.jQuery && jQuery.fn.select2) {
          jQuery(pilihSiswa).trigger('change');
        }
      }

      // Tanggal dd/mm/yyyy, terkirim Y-m-d.
      const inputTanggal = document.getElementById('catatan-tanggal');
      const tanggalMulaiSemester = @json($tanggalMulaiSemester ?? null);
      const tanggalSelesaiSemester = @json($tanggalSelesaiSemester ?? null);
      if (inputTanggal && window.flatpickr) {
        const hariIni = new Date().toISOString().slice(0, 10);
        flatpickr(inputTanggal, {
          dateFormat: 'Y-m-d',
          altInput: true,
          altFormat: 'd/m/Y',
          allowInput: true,
          minDate: tanggalMulaiSemester || undefined,
          maxDate: tanggalSelesaiSemester && tanggalSelesaiSemester < hariIni
            ? tanggalSelesaiSemester
            : 'today',
          defaultDate: 'today'
        });
      }

      function aturTanggal(nilai) {
        if (!inputTanggal) return;
        if (inputTanggal._flatpickr) {
          if (nilai) {
            inputTanggal._flatpickr.setDate(nilai, false);
          } else {
            inputTanggal._flatpickr.setDate('today', false);
          }
        } else {
          inputTanggal.value = nilai || new Date().toISOString().slice(0, 10);
        }
      }

      let siswaRiwayatId = null;

      function bukaCatatan(catatan, siswaId) {
        document.getElementById('catatan-judul').textContent =
          catatan ? 'Ubah Catatan Kejadian' : 'Catat Kejadian';
        document.getElementById('catatan-id').value = catatan ? catatan.id : '';

        // Siswa catatan lama mungkin sudah bukan anggota:
        // tambahkan pilihannya supaya tetap terbaca.
        if (catatan && pilihSiswa
          && !pilihSiswa.querySelector('option[value="' + catatan.siswa_id + '"]')) {
          const opsi = document.createElement('option');
          opsi.value = catatan.siswa_id;
          opsi.textContent = 'Siswa catatan ini'
            + (catatan.nama_rombel ? ' — ' + catatan.nama_rombel : '');
          pilihSiswa.appendChild(opsi);
        }
        aturPilihSiswa(catatan ? catatan.siswa_id : siswaId);

        const pilihJenis = document.getElementById('catatan-jenis');
        if (catatan && catatan.jenis_id
          && !pilihJenis.querySelector('option[value="' + catatan.jenis_id + '"]')) {
          const opsi = document.createElement('option');
          opsi.value = catatan.jenis_id;
          opsi.textContent = catatan.nama_kejadian + ' (' + catatan.poin + ' poin)';
          pilihJenis.appendChild(opsi);
        }
        // Jenis catatan lama sudah dihapus dari Pengaturan:
        // pilihan 'tetap' menjaga nama dan poin bekunya.
        if (catatan && !catatan.jenis_id
          && !pilihJenis.querySelector('option[value="tetap"]')) {
          const opsiTetap = document.createElement('option');
          opsiTetap.value = 'tetap';
          opsiTetap.textContent = catatan.nama_kejadian + ' (' + catatan.poin + ' poin)';
          pilihJenis.appendChild(opsiTetap);
        }
        pilihJenis.value = catatan
          ? (catatan.jenis_id ? String(catatan.jenis_id) : 'tetap')
          : '';

        aturTanggal(catatan ? catatan.tanggal : null);
        document.getElementById('catatan-keterangan').value = catatan?.keterangan || '';
        document.getElementById('catatan-bukti').value = '';
        document.getElementById('catatan-hapus-bukti').checked = false;

        const buktiLama = document.getElementById('catatan-bukti-lama');
        if (catatan && catatan.ada_bukti) {
          buktiLama.classList.remove('d-none');
          const tautan = document.getElementById('catatan-bukti-tautan');
          tautan.href = catatan.bukti_url;
          tautan.textContent = catatan.bukti_nama || 'foto bukti';
        } else {
          buktiLama.classList.add('d-none');
        }

        modalDari('modal-riwayat')?.hide();
        modalDari('modal-catatan')?.show();
      }

      const btnBaru = document.getElementById('btn-catat-baru');
      if (btnBaru) {
        btnBaru.addEventListener('click', function() { bukaCatatan(null, null); });
      }
      document.querySelectorAll('.btn-catat-siswa').forEach(function(btn) {
        btn.addEventListener('click', function() {
          bukaCatatan(null, btn.dataset.siswaId);
        });
      });
      const btnRiwayatCatat = document.getElementById('riwayat-catat');
      if (btnRiwayatCatat) {
        btnRiwayatCatat.addEventListener('click', function() {
          bukaCatatan(null, siswaRiwayatId);
        });
      }

      // Riwayat satu siswa.
      document.querySelectorAll('.btn-riwayat').forEach(function(btn) {
        btn.addEventListener('click', async function() {
          siswaRiwayatId = btn.dataset.siswaId;
          const isi = document.getElementById('riwayat-isi');
          document.getElementById('riwayat-nama').textContent = 'Riwayat Poin';
          document.getElementById('riwayat-ringkas').textContent = '';
          isi.textContent = 'Memuat riwayat...';
          document.getElementById('riwayat-cetak').href =
            '{{ url('/poin-siswa/cetak-siswa') }}/' + siswaRiwayatId
            + '?semester_id=' + semesterId;
          modalDari('modal-riwayat')?.show();

          try {
            const res = await fetch(
              '{{ url('/poin-siswa/riwayat') }}/' + siswaRiwayatId
              + '?semester_id=' + semesterId,
              { headers: { 'Accept': 'application/json' } }
            );
            const data = await bacaJson(res);
            document.getElementById('riwayat-nama').textContent =
              'Riwayat Poin — ' + data.siswa.nama;
            document.getElementById('riwayat-ringkas').textContent =
              data.label_semester
              + ' · Prestasi ' + data.poin_prestasi + ' poin'
              + ' · Pelanggaran ' + data.poin_pelanggaran + ' poin';

            const btnCatat = document.getElementById('riwayat-catat');
            if (btnCatat) {
              btnCatat.style.display = data.anggota_aktif && !data.terkunci ? '' : 'none';
            }

            const daftarCatatan = !data.catatan.length
              ? '<div class="text-center py-3">Belum ada catatan poin semester ini.</div>'
              : data.catatan.map(function(c) {
              const lencana = c.kategori === 'prestasi'
                ? '<span class="badge bg-label-success">Prestasi ' + c.poin + '</span>'
                : '<span class="badge bg-label-danger">Pelanggaran ' + c.poin + '</span>';
              const bukti = c.ada_bukti
                ? ' · <a href="' + lepasTeks(c.bukti_url) + '" target="_blank" rel="noopener">foto bukti</a>'
                : '';
              const catatanLama = (c.lebih_7_hari && !c.boleh_ubah && !data.terkunci)
                ? '<div class="small text-body-secondary">Sudah lebih dari 7 hari: '
                  + 'hanya Admin/Operator yang dapat mengubah atau menghapusnya.</div>'
                : '';
              const aksi = (c.boleh_ubah && !data.terkunci)
                ? '<div class="text-nowrap">'
                  + '<button type="button" class="btn btn-sm btn-icon btn-text-primary btn-ubah-catatan" title="Ubah" data-id="' + c.id + '"><i class="icon-base ri ri-edit-line"></i></button>'
                  + '<button type="button" class="btn btn-sm btn-icon btn-text-danger btn-hapus-catatan" title="Hapus" data-id="' + c.id + '"><i class="icon-base ri ri-delete-bin-line"></i></button>'
                  + '</div>'
                : '';
              return '<div class="d-flex justify-content-between gap-3 border-bottom py-2">'
                + '<div>' + lencana
                + ' <span class="fw-semibold">' + lepasTeks(c.nama_kejadian) + '</span>'
                + '<div class="small text-body-secondary">Kejadian '
                + lepasTeks(c.tanggal_label)
                + (c.nama_rombel ? ' · ' + lepasTeks(c.nama_rombel) : '')
                + bukti + '</div>'
                + '<div class="small text-body-secondary">Dicatat oleh '
                + lepasTeks(c.pencatat) + ' pada '
                + lepasTeks(c.dicatat_pada_label) + '</div>'
                + (c.keterangan
                  ? '<div class="small">' + lepasTeks(c.keterangan) + '</div>'
                  : '')
                + catatanLama
                + '</div>' + aksi + '</div>';
            }).join('');

            isi.innerHTML = daftarCatatan + bagianJejak(data.jejak || []);

            isi.querySelectorAll('.btn-ubah-catatan').forEach(function(tombol) {
              tombol.addEventListener('click', function() {
                const catatan = data.catatan.find(function(c) {
                  return String(c.id) === tombol.dataset.id;
                });
                if (catatan) bukaCatatan(catatan, null);
              });
            });
            isi.querySelectorAll('.btn-hapus-catatan').forEach(function(tombol) {
              tombol.addEventListener('click', function() {
                hapusCatatan(tombol.dataset.id);
              });
            });
          } catch (e) {
            isi.innerHTML = '<div class="alert alert-danger mb-0">'
              + lepasTeks(e.message) + '</div>';
          }
        });
      });

      async function hapusCatatan(id) {
        let lanjut = true;
        if (window.Swal) {
          const hasil = await Swal.fire({
            icon: 'warning',
            title: 'Hapus catatan ini?',
            text: 'Catatan dan foto buktinya dihapus. Jejak penghapusannya '
              + 'tetap tersimpan dan tampil di riwayat siswa.',
            showCancelButton: true,
            confirmButtonText: 'Hapus',
            cancelButtonText: 'Batal'
          });
          lanjut = hasil.isConfirmed;
        } else {
          lanjut = confirm('Hapus catatan ini?');
        }
        if (!lanjut) return;

        try {
          const res = await fetch('{{ url('/poin-siswa/catatan') }}/' + id, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token }
          });
          const data = await bacaJson(res);
          tampilSukses(data.message);
        } catch (e) {
          tampilGalat(e.message);
        }
      }

      // Simpan catatan baru / ubahan.
      const form = document.getElementById('form-catatan');
      if (form) {
        form.addEventListener('submit', async function(ev) {
          ev.preventDefault();
          if (!pilihSiswa.value) { tampilGalat('Pilih dulu siswanya.'); return; }
          if (!document.getElementById('catatan-jenis').value) {
            tampilGalat('Pilih dulu jenis prestasi atau pelanggarannya.');
            return;
          }
          if (!inputTanggal.value) { tampilGalat('Tanggal kejadian wajib diisi.'); return; }

          const tombol = document.getElementById('catatan-simpan');
          const id = document.getElementById('catatan-id').value;
          tombol.disabled = true;
          tombol.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';

          async function kirimCatatan(tetapSimpan) {
            const kirim = new FormData();
            kirim.append('siswa_id', pilihSiswa.value);
            kirim.append('semester_id', semesterId);
            kirim.append('jenis_id', document.getElementById('catatan-jenis').value);
            kirim.append('tanggal', inputTanggal.value);
            kirim.append('keterangan', document.getElementById('catatan-keterangan').value);
            kirim.append('hapus_bukti',
              document.getElementById('catatan-hapus-bukti').checked ? '1' : '0');
            kirim.append('konfirmasi_duplikat', tetapSimpan ? '1' : '0');

            const berkas = document.getElementById('catatan-bukti').files[0];
            if (berkas) {
              let foto = berkas;
              if (window.kompresFotoKeUkuran) {
                foto = await window.kompresFotoKeUkuran(berkas, 1024 * 1024);
              }
              kirim.append('bukti', foto);
            }

            return fetch(
              id ? '{{ url('/poin-siswa/catatan') }}/' + id : '{{ route('poin-siswa.catatan.simpan') }}',
              {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: kirim
              }
            );
          }

          try {
            let res = await kirimCatatan(false);
            if (res.status === 409) {
              // Peringatan dobel: pengguna boleh tetap
              // menyimpan bila memang kejadian terpisah.
              const peringatan = await res.json().catch(function() { return null; });
              let tetap = false;
              if (window.Swal) {
                const hasil = await Swal.fire({
                  icon: 'warning',
                  title: 'Catatan yang sama sudah ada',
                  text: peringatan?.message || 'Sudah ada catatan yang sama.',
                  showCancelButton: true,
                  confirmButtonText: 'Tetap Simpan',
                  cancelButtonText: 'Batal'
                });
                tetap = hasil.isConfirmed;
              } else {
                tetap = confirm((peringatan?.message || 'Sudah ada catatan yang sama.')
                  + '\n\nTetap simpan?');
              }
              if (!tetap) {
                tombol.disabled = false;
                tombol.innerHTML = '<i class="icon-base ri ri-save-line me-1"></i>Simpan';
                return;
              }
              res = await kirimCatatan(true);
            }
            const data = await bacaJson(res);
            tampilSukses(data.message);
          } catch (e) {
            tampilGalat(e.message);
            tombol.disabled = false;
            tombol.innerHTML = '<i class="icon-base ri ri-save-line me-1"></i>Simpan';
          }
        });
      }
    });
  </script>
@endsection
