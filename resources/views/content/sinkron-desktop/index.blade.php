@extends('layouts/layoutMaster')

@section('title', 'Sinkron Desktop')

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-refresh-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Sinkron Desktop</h4>
        <small class="text-body-secondary">
          Aplikasi Sinkron MySchool di PC operator. Operator masuk memakai akun
          MySchool-nya sendiri, jadi token tidak dimasukkan manual lagi dan sandi
          database ARKAS diambil aplikasi dari server ini.
        </small>
      </div>
      @if ($sandiTerisi)
        <span class="badge bg-success">Sandi ARKAS Tersimpan</span>
      @else
        <span class="badge bg-warning text-dark">Sandi ARKAS Belum Diisi</span>
      @endif
    </div>
  </div>

  @if (session('success'))
    <div class="alert alert-success" role="alert">
      <i class="icon-base ri ri-checkbox-circle-line me-1"></i>{{ session('success') }}
    </div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>{{ session('error') }}
    </div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert">
      <i class="icon-base ri ri-error-warning-line me-1"></i>{{ $errors->first() }}
    </div>
  @endif

  <div class="card mb-4">
    <h5 class="card-header">Sandi Database ARKAS</h5>
    <div class="card-body">
      @if ($sandiTerisi)
        <p class="mb-3">
          <span class="badge bg-label-success">Sudah tersimpan terenkripsi</span>
          @if ($sandiDiubahPada)
            <span class="text-body-secondary">
              Terakhir diganti {{ $sandiDiubahPada->format('d/m/Y H:i') }}
              @if ($sandiDiubahOleh)
                oleh {{ $sandiDiubahOleh }}
              @endif
            </span>
          @endif
        </p>
      @else
        <p class="mb-3 text-body-secondary">
          Belum diisi. Sinkron ARKAS dari aplikasi desktop belum bisa membuka
          database ARKAS sampai sandi ini diisi.
        </p>
      @endif
      <p class="text-body-secondary">
        Sandi ini sama untuk semua instalasi ARKAS dan tidak ditanam di aplikasi.
        Sesudah disimpan, sandi <strong>tidak ditampilkan lagi di halaman mana pun,
        termasuk ke Admin</strong>. Isi formulir ini hanya untuk mengisi pertama kali
        atau menggantinya. Aplikasi mengambil sandi lewat HTTPS sesudah operator
        sekolah login, memakainya di memori saja, dan setiap pengambilan tercatat
        di bawah.
      </p>
      <form method="POST" action="{{ route('sinkron-desktop.sandi') }}">
        @csrf
        <div class="row">
          <div class="col-md-5 mb-3">
            <label class="form-label" for="sandi-arkas">
              {{ $sandiTerisi ? 'Sandi baru' : 'Sandi database ARKAS' }}
            </label>
            <input type="password" class="form-control" name="sandi" id="sandi-arkas"
              autocomplete="new-password" required>
          </div>
          <div class="col-md-5 mb-3">
            <label class="form-label" for="sandi-arkas-ulang">Ulangi sandi</label>
            <input type="password" class="form-control" name="sandi_confirmation"
              id="sandi-arkas-ulang" autocomplete="new-password" required>
          </div>
          <div class="col-md-2 mb-3 d-flex align-items-end">
            <button type="submit" class="btn btn-primary">
              <i class="icon-base ri ri-save-line me-1"></i>Simpan
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="card mb-4">
    <h5 class="card-header">Lokasi Database ARKAS</h5>
    <div class="card-body">
      @if ($lokasiJumlah > 0)
        <p class="mb-3">
          <span class="badge bg-label-success">{{ $lokasiJumlah }} calon lokasi tersimpan</span>
          @if ($lokasiDiubahPada)
            <span class="text-body-secondary">
              Terakhir diubah {{ $lokasiDiubahPada->format('d/m/Y H:i') }}
              @if ($lokasiDiubahOleh)
                oleh {{ $lokasiDiubahOleh }}
              @endif
            </span>
          @endif
        </p>
      @else
        <p class="mb-3 text-body-secondary">
          Belum diisi. Operator masih harus memilih berkas database ARKAS
          sendiri di aplikasi.
        </p>
      @endif
      <p class="text-body-secondary">
        Operator umumnya tidak tahu berkas database ARKAS ada di mana.
        Tulis calon lokasinya di sini, <strong>satu lokasi per baris</strong>,
        dari yang paling mungkin. Sesudah operator login, aplikasi mencari
        berkasnya sendiri di PC operator dan memakai calon pertama yang
        ditemukan. Penanda seperti <code>%APPDATA%</code>,
        <code>%LOCALAPPDATA%</code>, dan <code>%USERPROFILE%</code> diganti
        aplikasi mengikuti PC operator. Lokasi bukan rahasia, jadi daftar
        ini tampil lagi di halaman ini. Pilihan berkas manual di aplikasi
        tetap ada sebagai cadangan bila tidak ada calon yang ditemukan.
      </p>
      <form method="POST" action="{{ route('sinkron-desktop.lokasi') }}">
        @csrf
        <div class="mb-3">
          <label class="form-label" for="lokasi-arkas">Calon lokasi berkas database ARKAS</label>
          <textarea class="form-control" name="lokasi" id="lokasi-arkas" rows="5"
            placeholder="%APPDATA%\Arkas\arkas.db">{{ old('lokasi', $lokasiTeks) }}</textarea>
          <div class="form-text">
            Contoh: <code>%APPDATA%\Arkas\arkas.db</code>. Boleh menulis
            foldernya saja, aplikasi mencari <code>arkas.db</code> di dalamnya.
            Kosongkan lalu simpan untuk menghapus semua calon.
          </div>
        </div>
        <button type="submit" class="btn btn-primary">
          <i class="icon-base ri ri-save-line me-1"></i>Simpan Lokasi
        </button>
      </form>
    </div>
  </div>

  <div class="card mb-4">
    <h5 class="card-header">Akses Sinkron per Sekolah</h5>
    <div class="card-body">
      <p class="text-body-secondary">
        Mencabut akses menghentikan login operator, pengambilan sandi, sesi yang
        sedang berjalan, dan token manual lama sekolah itu.
      </p>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Sekolah</th>
              <th>NPSN</th>
              <th>Status</th>
              <th class="text-end">Tindakan</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($sekolah as $s)
              @php($boleh = !isset($akses[$s->id]) || $akses[$s->id]->aktif)
              <tr>
                <td>{{ $s->detailTerbaru?->nama_sekolah ?? 'Sekolah #' . $s->id }}</td>
                <td>{{ $s->npsn ?? '-' }}</td>
                <td>
                  @if ($boleh)
                    <span class="badge bg-label-success">Boleh sinkron</span>
                  @else
                    <span class="badge bg-label-danger">Dicabut</span>
                  @endif
                </td>
                <td class="text-end">
                  <form method="POST"
                    action="{{ route('sinkron-desktop.akses', $s->id) }}"
                    class="d-inline">
                    @csrf
                    <input type="hidden" name="aktif" value="{{ $boleh ? 0 : 1 }}">
                    @if ($boleh)
                      <button type="submit" class="btn btn-sm btn-outline-danger">Cabut Akses</button>
                    @else
                      <button type="submit" class="btn btn-sm btn-outline-success">Aktifkan Lagi</button>
                    @endif
                  </form>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <h5 class="card-header">Sesi Perangkat Operator</h5>
    <div class="card-body">
      @if ($sesi->isEmpty())
        <p class="mb-0 text-body-secondary">Belum ada operator yang login dari aplikasi desktop.</p>
      @else
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Operator</th>
                <th>Sekolah</th>
                <th>Perangkat</th>
                <th>Terakhir Dipakai</th>
                <th>Status</th>
                <th class="text-end">Tindakan</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($sesi as $item)
                <tr>
                  <td>{{ $item->pengguna?->name ?? '-' }}</td>
                  <td>{{ $item->sekolah?->detailTerbaru?->nama_sekolah ?? '-' }}</td>
                  <td>{{ $item->nama_perangkat ?: '-' }}</td>
                  <td>{{ $item->terakhir_dipakai?->format('d/m/Y H:i') ?? '-' }}</td>
                  <td>
                    @if ($item->dicabut_pada)
                      <span class="badge bg-label-secondary">Dicabut</span>
                    @elseif ($item->kedaluwarsa_pada && $item->kedaluwarsa_pada->isPast())
                      <span class="badge bg-label-warning">Kedaluwarsa</span>
                    @else
                      <span class="badge bg-label-success">Aktif</span>
                    @endif
                  </td>
                  <td class="text-end">
                    @if (!$item->dicabut_pada)
                      <form method="POST"
                        action="{{ route('sinkron-desktop.cabut-sesi', $item->id) }}"
                        class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-danger">Cabut Sesi</button>
                      </form>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>

  <div class="card mb-4">
    <h5 class="card-header">Catatan Pengambilan Sandi ARKAS</h5>
    <div class="card-body">
      @if ($catatan->isEmpty())
        <p class="mb-0 text-body-secondary">Belum ada pengambilan sandi tercatat.</p>
      @else
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Waktu</th>
                <th>Sekolah</th>
                <th>Akun Operator</th>
                <th>Alamat IP</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($catatan as $item)
                <tr>
                  <td>{{ $item->created_at?->format('d/m/Y H:i:s') ?? '-' }}</td>
                  <td>{{ $item->sekolah?->detailTerbaru?->nama_sekolah ?? '-' }}</td>
                  <td>{{ $item->pengguna?->name ?? '-' }}</td>
                  <td>{{ $item->ip ?? '-' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>
@endsection
