@extends('layouts/layoutMaster')

@section('title', 'Kelas Ekskul')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h5 class="card-title mb-0">Kelas Ekskul — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h5>
      <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-kelas"><i class="ri ri-add-line me-1"></i>Tambah Kelas Ekskul</button>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Di halaman ini operator mengatur <strong>kelas ekskul per rombel, pesertanya, dan pembinanya</strong>
        (mengikuti cara eRapor: satu kelas ekskul terikat satu rombel, lengkap dengan nomor SK dan jam per minggu).
        Nilai diisi oleh pembina masing-masing lewat menu <strong>Nilai Ekskul</strong>.
        Master nama ekskul diatur di Pengaturan Rapor.
      </p>

      @if (count($sekolahList) > 1)
        <form method="GET" class="mb-3" style="max-width:24rem">
          <label class="form-label">Sekolah</label>
          <select name="sekolah" class="form-select" onchange="this.form.submit()">
            @foreach ($sekolahList as $s)
              <option value="{{ $s['id'] }}" @if (($sekolah?->id ?? 0) === $s['id']) selected @endif>{{ $s['nama'] }}</option>
            @endforeach
          </select>
        </form>
      @endif

      @if ($kelasList->isEmpty())
        <p class="text-muted mb-0">Belum ada kelas ekskul pada semester aktif. Tekan Tambah Kelas Ekskul untuk membuat yang pertama.</p>
      @endif
      @if ($kelasList->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th style="width:3.5rem">No</th>
                <th>Kelas Ekskul</th>
                <th>Rombel</th>
                <th>Pembina</th>
                <th style="width:8rem">Peserta</th>
                <th style="width:15rem">Aksi</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($kelasList as $k)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>
                    <span class="fw-semibold">{{ $k->nama }}</span>
                    <div class="text-muted" style="font-size:.8rem">
                      {{ $k->ekskul?->nama ?? '' }}
                      @if ($k->sk) · SK {{ $k->sk }} @endif
                      @if ($k->jam_per_minggu) · {{ $k->jam_per_minggu }} jam/minggu @endif
                    </div>
                  </td>
                  <td>{{ $k->rombel?->nama_rombel ?? '-' }}</td>
                  <td>{{ $k->pembina?->nama_ptk ?? '— belum ditunjuk —' }}</td>
                  <td>{{ $k->peserta_count }} siswa</td>
                  <td>
                    <div class="d-flex flex-wrap gap-1">
                      <a href="{{ route('rapor.ekskul.kelas.peserta', $k->id) }}" class="btn btn-outline-primary btn-sm text-nowrap"><i class="ri ri-group-line me-1"></i>Peserta</a>
                      <button type="button" class="btn btn-outline-secondary btn-sm btn-ubah-kelas" title="Ubah kelas ekskul"
                        data-id="{{ $k->id }}" data-nama="{{ $k->nama }}" data-pembina="{{ $k->pembina_ptk_id ?? '' }}" data-sk="{{ $k->sk ?? '' }}" data-jam="{{ $k->jam_per_minggu ?? '' }}"><i class="ri ri-pencil-line"></i></button>
                      <form method="POST" action="{{ route('rapor.ekskul.kelas.destroy', $k->id) }}" onsubmit="return confirm('Hapus kelas ekskul ini beserta pesertanya?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus kelas ekskul"><i class="ri ri-delete-bin-line"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

  <div class="modal fade" id="modal-tambah-kelas" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.ekskul.kelas.store') }}" class="modal-content">
        @csrf
        <input type="hidden" name="sekolah" value="{{ $sekolah?->id }}">
        <div class="modal-header">
          <h5 class="modal-title">Tambah Kelas Ekskul</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Ekstrakurikuler</label>
            <select name="ekskul_id" class="form-select">
              <option value="">— pilih ekskul —</option>
              @foreach ($ekskulList as $e)
                <option value="{{ $e->id }}">{{ $e->nama }}</option>
              @endforeach
            </select>
            @if ($ekskulList->isEmpty())
              <div class="form-text text-warning">Belum ada master ekskul untuk sekolah ini — isi kolom di bawah untuk membuatnya sekalian, atau tambahkan lewat Pengaturan Rapor.</div>
            @endif
            <input type="text" name="ekskul_baru" class="form-control mt-2" maxlength="150" placeholder="Atau buat ekskul baru, mis. Pramuka">
            <div class="form-text">Isi salah satu: pilih dari daftar ATAU tulis ekskul baru (otomatis jadi master).</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Rombel</label>
            <select name="rombel_id" class="form-select" required>
              <option value="">— pilih rombel —</option>
              @foreach ($rombelList as $r)
                <option value="{{ $r->id }}">{{ $r->nama_rombel }}</option>
              @endforeach
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Nama Tampil (opsional)</label>
            <input type="text" name="nama" class="form-control" maxlength="150" placeholder="Kosongkan = nama ekskul; mis. Pramuka Siaga Bantu">
          </div>
          <div class="mb-3">
            <label class="form-label">Pembina</label>
            <select name="pembina_ptk_id" class="form-select">
              <option value="">— belum ditunjuk —</option>
              @foreach ($ptkList as $p)
                <option value="{{ $p->id }}">{{ $p->nama_ptk }}</option>
              @endforeach
            </select>
            <div class="form-text">Pembina inilah yang mengisi nilai kelas ekskul ini.</div>
          </div>
          <div class="row">
            <div class="col-md-7 mb-3">
              <label class="form-label">Nomor SK (opsional)</label>
              <input type="text" name="sk" class="form-control" maxlength="100" placeholder="mis. 420/03/SDN01TTR/2026">
            </div>
            <div class="col-md-5 mb-3">
              <label class="form-label">Jam per Minggu</label>
              <input type="number" name="jam_per_minggu" class="form-control" min="0" max="40" placeholder="2">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Kelas Ekskul</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="modal-ubah-kelas" tabindex="-1">
    <div class="modal-dialog">
      <form method="POST" id="form-ubah-kelas" class="modal-content">
        @csrf
        @method('PUT')
        <div class="modal-header">
          <h5 class="modal-title">Ubah Kelas Ekskul</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Nama Tampil</label>
            <input type="text" name="nama" id="ubah-nama" class="form-control" required maxlength="150">
          </div>
          <div class="mb-3">
            <label class="form-label">Pembina</label>
            <select name="pembina_ptk_id" id="ubah-pembina" class="form-select">
              <option value="">— belum ditunjuk —</option>
              @foreach ($ptkList as $p)
                <option value="{{ $p->id }}">{{ $p->nama_ptk }}</option>
              @endforeach
            </select>
          </div>
          <div class="row">
            <div class="col-md-7 mb-3">
              <label class="form-label">Nomor SK (opsional)</label>
              <input type="text" name="sk" id="ubah-sk" class="form-control" maxlength="100">
            </div>
            <div class="col-md-5 mb-3">
              <label class="form-label">Jam per Minggu</label>
              <input type="number" name="jam_per_minggu" id="ubah-jam" class="form-control" min="0" max="40">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    document.querySelectorAll('.btn-ubah-kelas').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var form = document.getElementById('form-ubah-kelas');
        form.action = '{{ url('rapor/ekskul/kelas') }}/' + btn.dataset.id;
        document.getElementById('ubah-nama').value = btn.dataset.nama;
        document.getElementById('ubah-pembina').value = btn.dataset.pembina;
        document.getElementById('ubah-sk').value = btn.dataset.sk;
        document.getElementById('ubah-jam').value = btn.dataset.jam;
        new bootstrap.Modal(document.getElementById('modal-ubah-kelas')).show();
      });
    });
  </script>

@endsection
