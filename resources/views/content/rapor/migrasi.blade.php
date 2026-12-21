@extends('layouts/layoutMaster')

@section('title', 'Migrasi eRapor')

@section('content')
  @include('content.rapor.partials.penanda-proses')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if (session('hasil_migrasi'))
    <div class="alert alert-success">
      <h6 class="alert-heading mb-2">Migrasi selesai</h6>
      <ul class="mb-2">
        @if ((session('hasil_migrasi')['dilewati_finalisasi'] ?? 0) > 0)
          <li class="text-danger"><strong>{{ number_format(session('hasil_migrasi')['dilewati_finalisasi']) }}</strong> isian dilewati karena rombelnya sudah difinalisasi (tidak disentuh).</li>
        @endif
        <li>Nilai akhir: <strong>{{ number_format(session('hasil_migrasi')['nilai_dibuat']) }}</strong> dibuat,
          <strong>{{ number_format(session('hasil_migrasi')['nilai_diperbarui']) }}</strong> draf kosong terisi,
          <strong>{{ number_format(session('hasil_migrasi')['nilai_sudah_ada']) }}</strong> sudah ada (tidak ditimpa).</li>
        <li>Kehadiran terisi: <strong>{{ number_format(session('hasil_migrasi')['hadir']) }}</strong> siswa;
          catatan wali: <strong>{{ number_format(session('hasil_migrasi')['catatan']) }}</strong>;
          kenaikan: <strong>{{ number_format(session('hasil_migrasi')['kenaikan']) }}</strong>;
          narasi kokurikuler: <strong>{{ number_format(session('hasil_migrasi')['koku']) }}</strong>;
          ekskul: <strong>{{ number_format(session('hasil_migrasi')['ekskul']) }}</strong>.</li>
        @if (!empty(session('hasil_migrasi')['fondasi']))
          <li>Fondasi dari backup: <strong>{{ number_format(session('hasil_migrasi')['fondasi']['semester_dibuat']) }}</strong> semester dibuat,
            <strong>{{ number_format(session('hasil_migrasi')['fondasi']['rombel_dibuat']) }}</strong> rombel dibuat,
            <strong>{{ number_format(session('hasil_migrasi')['fondasi']['anggota_dibuat']) }}</strong> anggota dibuat
            ({{ number_format(session('hasil_migrasi')['fondasi']['anggota_diadopsi']) }} anggota lama dilengkapi GUID-nya).</li>
        @endif
        @if ((session('hasil_migrasi')['p5_peserta'] ?? 0) > 0)
          <li>P5: <strong>{{ number_format(session('hasil_migrasi')['p5_peserta']) }}</strong> peserta projek,
            <strong>{{ number_format(session('hasil_migrasi')['p5_nilai']) }}</strong> baris nilai capaian
            (ditempel ke semester Genap tahun ajarannya).</li>
        @endif
        @if (session('hasil_migrasi')['kode_terisi'] !== [])
          <li>Kode Dapodik mapel yang kini tersimpan: {{ implode('; ', session('hasil_migrasi')['kode_terisi']) }}.</li>
        @endif
        @if (session('hasil_migrasi')['jangkar'])
          <li>{{ session('hasil_migrasi')['jangkar'] }}</li>
        @endif
      </ul>
      <div class="mb-0">Berkas dump sudah dihapus dari server. Hasilnya dapat diperiksa lewat menu Rapor Kelas / Leger pada semester yang bersangkutan.</div>
    </div>
  @endif

  @if ($adaSesi)
    <div class="card mb-4 border-warning">
      <div class="card-body d-flex flex-wrap align-items-center gap-2">
        <div class="me-auto">
          <h5 class="card-title mb-1">Ada dump yang sudah diunggah</h5>
          <p class="text-muted mb-0">Pratinjaunya belum diterapkan. Lanjutkan untuk memeriksa hasil pencocokan, atau batalkan untuk menghapus berkasnya.</p>
        </div>
        <a href="{{ route('rapor.migrasi.pratinjau') }}" class="btn btn-primary">Lanjutkan Pratinjau</a>
        <form method="POST" action="{{ route('rapor.migrasi.batal') }}">
          @csrf
          <button type="submit" class="btn btn-outline-danger">Batalkan &amp; Hapus</button>
        </form>
      </div>
    </div>
  @endif

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Migrasi Data eRapor Lama</h5>
    </div>
    <div class="card-body">
      <p>Alat satu kali untuk memindahkan hasil rapor dari aplikasi eRapor lama ke MySchool, supaya rapor semester-semester lalu dapat dicetak dan diperiksa dari satu sistem.</p>
      <div class="row">
        <div class="col-md-6">
          <h6>Yang dipindahkan</h6>
          <ul>
            <li>Nilai akhir + deskripsi capaian per mapel (masuk sebagai nilai terkunci)</li>
            <li>Ketidakhadiran (sakit / izin / tanpa keterangan)</li>
            <li>Catatan wali kelas</li>
            <li>Keputusan kenaikan / kelulusan (semester genap)</li>
            <li>Narasi kokurikuler per siswa</li>
            <li>Nilai ekstrakurikuler (predikat + keterangan)</li>
            <li>Nilai &amp; catatan P5 (lembar projek, ditempel ke semester Genap)</li>
          </ul>
        </div>
        <div class="col-md-6">
          <h6>Yang tidak dipindahkan</h6>
          <ul>
            <li>Nilai sumatif harian &amp; target capaian lama (nilai akhir resminya sudah terwakili)</li>
            <li>Nilai tengah semester (PTS)</li>
            <li>Data master siswa / guru / rombel (sudah lewat Sinkron Dapodik)</li>
          </ul>
        </div>
      </div>
      <div class="alert alert-warning mb-0">
        <strong>Aturan aman:</strong> nilai akhir yang sudah ada di MySchool <strong>tidak pernah ditimpa</strong> — hanya draf yang masih kosong yang diisi.
        Isian pelengkap (kehadiran, catatan, kenaikan) juga hanya mengisi kolom yang masih kosong.
        Berkas dump berisi data pribadi siswa; berkasnya dihapus dari server begitu migrasi selesai atau dibatalkan.
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">Sekolah Tujuan Migrasi</h5>
    </div>
    <div class="card-body">
      @if (count($daftarSekolah) > 1)
        <form method="GET" action="{{ route('rapor.migrasi') }}" class="d-flex gap-2">
          <select name="sekolah_id" class="form-select">
            <option value="">— Pilih sekolah tujuan —</option>
            @foreach ($daftarSekolah as $sk)
              <option value="{{ $sk['id'] }}" @if ($sekolahTujuan && $sk['id'] === $sekolahTujuan->id) selected @endif>{{ $sk['nama'] }}</option>
            @endforeach
          </select>
          <button type="submit" class="btn btn-outline-primary">Pilih</button>
        </form>
        <p class="text-muted mt-2 mb-0">Hasil migrasi hanya masuk ke sekolah tujuan ini. Siswa berkas sumber yang tidak pernah terdaftar di sekolah tujuan dilewati dan dilaporkan di pratinjau.</p>
      @endif
      @if (count($daftarSekolah) <= 1)
        <p class="mb-0">Hasil migrasi masuk ke <strong>{{ $sekolahTujuan?->detailTerbaru?->nama_sekolah ?? 'sekolah Anda' }}</strong>. Siswa berkas sumber yang tidak pernah terdaftar di sekolah ini dilewati dan dilaporkan di pratinjau.</p>
      @endif
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-0">Unggah Berkas eRapor</h5>
    </div>
    <div class="card-body">
      <ol class="mb-3">
        <li>Siapkan salah satu berkas sumber: ekspor database eRapor (AIO) sebagai <strong>.sql</strong> dari phpMyAdmin, atau berkas backup <strong>.rsp</strong> dari menu backup aplikasi <strong>eRapor SP</strong>.</li>
        <li>Unggah berkasnya di sini (maksimal 30 MB), lalu periksa <strong>pratinjau</strong>: berapa baris yang terhubung, berapa yang dilewati, dan pemetaan mata pelajarannya.</li>
        <li>Khusus berkas .rsp dari tahun lama: semester, rombel, dan anggota rombel yang belum ada di MySchool akan <strong>dibuat dari data backup itu sendiri</strong> saat Terapkan (di pratinjau ditampilkan sebagai angka rencana, belum disimpan).</li>
        <li>Tekan <strong>Terapkan Migrasi</strong> di halaman pratinjau. Untuk berkas .sql ada cek otomatis sesudahnya: nilai Pendidikan Agama Aisyah Noor Al Khummayro semester 2025/2026 Genap harus terbaca 85.</li>
      </ol>
      <form method="POST" action="{{ route('rapor.migrasi.unggah') }}" enctype="multipart/form-data" class="form-proses">
        @csrf
        <div class="mb-3">
          <label class="form-label" for="berkas">Berkas sumber (.sql atau .rsp)</label>
          <input type="file" class="form-control" id="berkas" name="berkas" accept=".sql,.rsp" required>
          <div class="form-text">Format berkas: .sql (eRapor AIO) atau .rsp (eRapor SP) — maksimal 30 MB.</div>
        </div>
        <button type="submit" class="btn btn-primary">Unggah &amp; Baca Berkas</button>
      </form>
    </div>
  </div>

@endsection
