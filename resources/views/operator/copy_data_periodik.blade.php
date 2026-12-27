{{-- resources/views/operator/copy_data_periodik.blade.php --}}
@extends('layouts/contentNavbarLayout')

@section('title', 'Salin Data Periodik')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js'])
@endsection

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <h4 class="fw-bold mb-1">Salin Data Periodik</h4>

  @if ($errors->any())
  <div class="alert alert-danger">
    <ul class="mb-0">
      @foreach ($errors->all() as $error)
      <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
  @endif

  @if (session('warning'))
  <div class="alert alert-warning">{{ session('warning') }}</div>
  @endif
  @if (session('error'))
  <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  @if (empty($sumber))
  <div class="alert alert-info mt-3">
    Belum ada data semester sebelumnya yang bisa disalin.
    Silakan lengkapi data secara manual melalui menu Profil Sekolah dan Kelola Rombel.
  </div>
  <a href="{{ route('sekolah.index') }}" class="btn btn-outline-primary me-2">Profil Sekolah</a>
  <a href="{{ route('rombel.index') }}" class="btn btn-primary">Kelola Rombel</a>
  @else
  <p class="text-muted mb-4">
    Data periodik untuk semester aktif belum lengkap. Pilih semester sumber dan data
    yang ingin disalin, lalu klik <strong>Salin Data</strong>.
  </p>

  <form action="{{ route('periodic.copy') }}" method="POST" id="form-salin-periodik">
    @csrf

    {{-- Pilihan semester sumber --}}
    <div class="card mb-4">
      <div class="card-header">
        <h6 class="mb-0">Semester Sumber</h6>
      </div>
      <div class="card-body">
        <select name="semester_asal" id="semester_asal" class="form-select" style="max-width: 420px">
          @foreach ($sumber as $s)
          <option value="{{ $s['id'] }}" {{ $s['id'] === $defaultAsalId ? 'selected' : '' }}>
            {{ $s['label'] }}
          </option>
          @endforeach
        </select>
        <small class="text-muted">Hanya semester sebelum semester aktif yang bisa dipilih.
          Bawaan terpilih: semester sebelumnya.</small>
        <div class="alert alert-warning mt-3 mb-0 d-none" id="info-naik-kelas">
          <strong>Mode naik kelas aktif.</strong> Semester sumber berasal dari tahun pelajaran
          sebelumnya: tingkat tiap rombel naik satu, rombel tingkat akhir tidak disalin
          (siswanya diluluskan otomatis), dan nama rombel disesuaikan bila angka tingkatnya tertulis jelas.
        </div>
      </div>
    </div>

    {{-- Pratinjau detail sekolah dari semester sumber --}}
    <div class="card mb-4" id="card-detail">
      <div class="card-header">
        <h6 class="mb-0">Detail Sekolah di Semester Sumber</h6>
      </div>
      <div class="card-body">
        <div id="pv-detail-kosong" class="text-muted d-none">
          Semester sumber ini tidak memiliki detail sekolah.
        </div>
        <div class="row g-3" id="pv-detail-isi">
          <div class="col-md-6">
            <label class="form-label text-muted">Nama Sekolah</label>
            <input type="text" class="form-control" id="pv-nama" readonly>
          </div>
          <div class="col-md-6">
            <label class="form-label text-muted">Kepala Sekolah</label>
            <input type="text" name="kepala_sekolah" class="form-control" id="pv-kepala">
            <small class="text-muted d-block" id="note-kepala"></small>
          </div>
          <div class="col-md-6">
            <label class="form-label text-muted">NIP Kepala Sekolah</label>
            <input type="text" class="form-control" id="pv-nip" readonly>
          </div>
          <div class="col-md-6">
            <label class="form-label text-muted">No. Telp</label>
            <input type="text" class="form-control" id="pv-telp" readonly>
          </div>
          <div class="col-12">
            <label class="form-label text-muted">Alamat Sekolah</label>
            <textarea class="form-control" rows="2" id="pv-alamat" readonly></textarea>
          </div>
          <div class="col-12">
            <label class="form-label text-muted">Wilayah</label>
            <input type="text" class="form-control" id="pv-wilayah" readonly>
          </div>
        </div>
      </div>
    </div>

    {{-- Pratinjau rombel dari semester sumber --}}
    <div class="card mb-4">
      <div class="card-header">
        <h6 class="mb-0">Rombel di Semester Sumber (<span id="pv-rombel-jumlah">0</span>)</h6>
      </div>
      <div class="card-body">
        <div id="pv-rombel-kosong" class="text-muted d-none">
          Semester sumber ini tidak memiliki rombel.
        </div>
        <ul class="mb-0" id="pv-rombel"></ul>
      </div>
    </div>

    {{-- Pilihan data yang disalin --}}
    <div class="card mb-4">
      <div class="card-header">
        <h6 class="mb-0">Data yang Disalin</h6>
      </div>
      <div class="card-body">
        <p class="text-muted mb-3">
          Detail sekolah <strong>selalu disalin</strong> bila semester ini belum memilikinya —
          nama kepala sekolah wajib diisi pada pratinjau detail di atas.
        </p>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="rombel"
            id="salin-rombel" checked>
          <label class="form-check-label" for="salin-rombel">
            Rombel
            <small class="text-muted d-block" id="note-rombel"></small>
          </label>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="salin[]" value="anggota"
            id="salin-anggota" checked>
          <label class="form-check-label" for="salin-anggota">
            Anggota Rombel
            <small class="text-muted d-block" id="note-anggota"></small>
          </label>
        </div>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="mapel"
            id="salin-mapel" checked>
          <label class="form-check-label" for="salin-mapel">
            Mapping Mapel Tambahan
            <small class="text-muted d-block">Mapel lokal sekolah dari semester asal; yang sudah ada
              dilewati. Mapel pokok disalin oleh Admin.</small>
          </label>
        </div>

        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="pengampu"
            id="salin-pengampu" checked>
          <label class="form-check-label" for="salin-pengampu">
            Pengampu
            <small class="text-muted d-block">Guru pengampu tiap rombel disalin ke rombel padanannya.
              Hubungan pembelajaran Dapodik tidak ikut — dihubungkan lagi lewat sinkron.
              Mapping mapel semester ini harus sudah ada.</small>
          </label>
        </div>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="jadwal"
            id="salin-jadwal" checked>
          <label class="form-check-label" for="salin-jadwal">
            Jadwal Pelajaran
            <small class="text-muted d-block">Jadwal dan model jamnya disalin; kotak yang sudah terisi
              dilewati. Centang juga Pengampu agar jadwal punya pengampunya.</small>
          </label>
        </div>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="ekskul_koku"
            id="salin-ekskul-koku" checked>
          <label class="form-check-label" for="salin-ekskul-koku">
            Kelas Ekskul dan Kelompok Kokurikuler
            <small class="text-muted d-block">Pembina, koordinator, peserta, dan anggota disalin.
              Tema, kegiatan, nilai, dan deskripsi kokurikuler mulai baru.</small>
          </label>
        </div>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="salin[]" value="pengaturan_kaldik"
            id="salin-pengaturan-kaldik" checked>
          <label class="form-check-label" for="salin-pengaturan-kaldik">
            Pengaturan Rapor dan Kaldik
            <small class="text-muted d-block">Bobot dan tempat rapor disalin; tanggal rapornya sesuaikan
              dengan semester ini. Tanggal libur kaldik tidak disalin mentah — kaldik semester ini
              diperiksa dan dilaporkan.</small>
          </label>
        </div>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">
      <i class="ri ri-file-copy-line me-1"></i> Salin Data ke Semester Ini
    </button>
  </form>
  @endif
</div>
@endsection

@if (!empty($sumber))
@section('page-script')
<script>
  document.addEventListener('DOMContentLoaded', function() {
    const sumber = @json($sumber);
    const statusTarget = @json($statusTarget);
    const byId = id => document.getElementById(id);

    function aturCheckbox(cb, note, tersedia, sudahAda, teksTidakTersedia) {
      if (sudahAda) {
        cb.checked = false;
        cb.disabled = true;
        note.textContent = 'Sudah ada di semester ini — tidak akan disalin ulang.';
      } else if (!tersedia) {
        cb.checked = false;
        cb.disabled = true;
        note.textContent = teksTidakTersedia;
      } else {
        cb.disabled = false;
        cb.checked = true;
        note.textContent = 'Akan disalin dari semester sumber.';
      }
    }

    function renderSumber() {
      const id = parseInt(byId('semester_asal').value);
      const s = sumber.find(x => x.id === id);
      if (!s) return;

      // Pratinjau detail
      const adaDetail = !!s.detail;
      byId('pv-detail-kosong').classList.toggle('d-none', adaDetail);
      byId('pv-detail-isi').classList.toggle('d-none', !adaDetail);
      if (adaDetail) {
        byId('pv-nama').value = s.detail.nama_sekolah || '-';
        byId('pv-kepala').value = s.detail.kepala_sekolah || '';
        byId('pv-nip').value = s.detail.nip || '-';
        byId('pv-telp').value = s.detail.no_telp || '-';
        byId('pv-alamat').value = s.detail.alamat_sekolah || '-';
        byId('pv-wilayah').value = s.detail.wilayah || '-';
      }

      // Kepala sekolah: wajib diisi bila detail akan disalin
      const inputKepala = byId('pv-kepala');
      const noteKepala = byId('note-kepala');
      if (!adaDetail) {
        inputKepala.value = '';
        inputKepala.disabled = true;
        inputKepala.required = false;
        noteKepala.textContent = 'Tidak tersedia di semester sumber.';
      } else if (statusTarget.hasDetail) {
        inputKepala.disabled = true;
        inputKepala.required = false;
        noteKepala.textContent = 'Detail sekolah sudah ada di semester ini — tidak disalin ulang.';
      } else {
        inputKepala.disabled = false;
        inputKepala.required = true;
        noteKepala.textContent = 'Wajib diisi — nama kepala sekolah untuk semester ini (sesuaikan bila sudah berganti).';
      }

      // Pratinjau rombel
      const adaRombel = s.rombel.length > 0;
      byId('pv-rombel-jumlah').textContent = s.rombel.length;
      byId('pv-rombel-kosong').classList.toggle('d-none', adaRombel);
      byId('pv-rombel').innerHTML = s.rombel.map(r => {
        if (r.lulus) {
          return `<li>${escHtml(r.nama_rombel)} — Tingkat ${escHtml(r.tingkat)} — <em>tidak disalin (kelas akhir, siswa lulus)</em> (${escHtml(r.jumlah_anggota)} anggota aktif)</li>`;
        }
        if (s.naik_kelas) {
          return `<li>${escHtml(r.nama_baru)} — Tingkat ${escHtml(r.tingkat)} → ${escHtml(r.tingkat_baru)} (${escHtml(r.jumlah_anggota)} anggota aktif)</li>`;
        }
        return `<li>${escHtml(r.nama_rombel)} — Tingkat ${escHtml(r.tingkat)} (${escHtml(r.jumlah_anggota)} anggota aktif)</li>`;
      }).join('');
      byId('info-naik-kelas').classList.toggle('d-none', !s.naik_kelas);

      // Ketersediaan checkbox: rombel yang sudah ada di semester
      // ini dilewati satu per satu, yang belum ada tetap disalin,
      // jadi centangnya tetap hidup untuk susulan.
      const cbRombel = byId('salin-rombel');
      const noteRombel = byId('note-rombel');
      if (!adaRombel) {
        cbRombel.checked = false;
        cbRombel.disabled = true;
        noteRombel.textContent = 'Tidak tersedia di semester sumber ini.';
      } else {
        cbRombel.disabled = false;
        cbRombel.checked = true;
        noteRombel.textContent = statusTarget.hasRombel
          ? 'Sebagian rombel sudah ada di semester ini — yang sudah ada dilewati, yang belum ada tetap disalin.'
          : 'Akan disalin dari semester sumber.';
      }

      const cbAnggota = byId('salin-anggota');
      const noteAnggota = byId('note-anggota');
      if (!adaRombel) {
        cbAnggota.checked = false;
        cbAnggota.disabled = true;
        noteAnggota.textContent = 'Tidak tersedia di semester sumber ini.';
      } else {
        cbAnggota.disabled = false;
        cbAnggota.checked = true;
        const total = s.rombel.filter(r => !r.lulus).reduce((n, r) => n + r.jumlah_anggota, 0);
        noteAnggota.textContent =
          `${total} siswa aktif akan dimasukkan ke rombel padanannya. ` +
          'Yang sudah menjadi anggota dilewati, yang sudah di rombel lain tidak dipindahkan.';
      }
    }

    byId('semester_asal').addEventListener('change', renderSumber);
    renderSumber();

    const form = byId('form-salin-periodik');
    let terkonfirmasi = false;
    form.addEventListener('submit', function(e) {
      if (terkonfirmasi || typeof Swal === 'undefined') return;
      e.preventDefault();
      const dipilih = Array.from(form.querySelectorAll('input[name="salin[]"]:checked:not(:disabled)'))
        .map(cb => cb.closest('.form-check').querySelector('.form-check-label').childNodes[0].textContent.trim());
      Swal.fire({
        title: 'Salin data ke semester ini?',
        html: 'Yang disalin: detail sekolah' + (dipilih.length ? ', ' + dipilih.map(escHtml).join(', ') : '') +
          '.<br>Data yang sudah ada di semester ini tidak ditimpa.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Salin',
        cancelButtonText: 'Batal'
      }).then(function(hasil) {
        if (hasil.isConfirmed) {
          terkonfirmasi = true;
          form.requestSubmit();
        }
      });
    });
  });
</script>
@endsection
@endif
