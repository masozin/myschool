@extends('layouts/layoutMaster')

@section('title', 'Pengaturan AI')

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-sparkling-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Pengaturan AI</h4>
        <small class="text-body-secondary">
          @if ($modeAdmin)
            Kunci API Gemini Admin untuk kepentingan Admin sendiri. Sekolah membuat kunci
            API-nya masing-masing lewat Operator Sekolah.
          @else
            AI merapikan deskripsi capaian rapor dengan kunci API Gemini milik sekolah ini sendiri
            (NPSN {{ $sekolah?->npsn ?? '-' }}). Sekolah lain memakai kuncinya masing-masing.
          @endif
        </small>
      </div>
      @if ($pengaturan->siap())
        <span class="badge bg-success">AI Aktif</span>
      @else
        <span class="badge bg-secondary">AI Nonaktif</span>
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

  <div class="row">
    <div class="col-lg-7">
      <div class="card mb-4">
        <h5 class="card-header">Kunci API Gemini {{ $modeAdmin ? 'Admin' : 'Sekolah Ini' }}</h5>
        <div class="card-body">
          <form method="POST" action="{{ route('ai-pengaturan.simpan') }}">
            @csrf
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" name="aktif" value="1" id="ai-aktif"
                     @checked($pengaturan->aktif)>
              <label class="form-check-label" for="ai-aktif">
                Aktifkan tombol "Rapikan dengan AI" untuk guru
              </label>
            </div>
            <div class="mb-3">
              <label class="form-label" for="ai-kunci">Kunci API</label>
              <input type="password" class="form-control" name="kunci_api" id="ai-kunci" autocomplete="off"
                     placeholder="{{ $pengaturan->kunci_api ? 'Sudah tersimpan — kosongkan bila tidak diganti' : 'Tempel kunci API dari Google AI Studio' }}">
              <div class="form-text">
                Tersimpan terenkripsi dan tidak pernah ditampilkan lagi.
                Guru tidak dapat melihat kunci ini.
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="ai-model">Model</label>
              <input type="text" class="form-control" name="model" id="ai-model"
                     value="{{ $pengaturan->model }}" required>
              <div class="form-text">
                Biarkan apa adanya. Ubah hanya bila Google mengganti nama model gratisnya
                dan uji koneksi mulai gagal.
              </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <button type="submit" class="btn btn-primary">
                <i class="icon-base ri ri-save-line me-1"></i>Simpan
              </button>
              <button type="submit" class="btn btn-outline-primary"
                      formaction="{{ route('ai-pengaturan.uji') }}">
                <i class="icon-base ri ri-plug-line me-1"></i>Uji Koneksi
              </button>
            </div>
          </form>
          @if ($pengaturan->kunci_api)
            <form method="POST" action="{{ route('ai-pengaturan.hapus-kunci') }}" class="mt-3"
                  onsubmit="return confirm('Hapus kunci API dan nonaktifkan AI untuk sekolah ini?')">
              @csrf
              <button type="submit" class="btn btn-sm btn-outline-danger">
                <i class="icon-base ri ri-delete-bin-line me-1"></i>Hapus Kunci API
              </button>
            </form>
          @endif
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card mb-4">
        <h5 class="card-header">Cara Membuat Kunci API Gratis</h5>
        <div class="card-body">
          <ol class="mb-3 ps-3">
            <li>Buka <a href="https://aistudio.google.com" target="_blank" rel="noopener">aistudio.google.com</a>
              dan masuk dengan akun Google sekolah.</li>
            <li>Klik <strong>Get API key</strong>, lalu <strong>Create API key</strong>.</li>
            <li>Salin kuncinya dan tempel pada kolom Kunci API di samping.</li>
            <li>Centang <strong>Aktifkan</strong>, lalu klik <strong>Uji Koneksi</strong> — kunci, model, dan
              saklarnya sekalian tersimpan.</li>
          </ol>
          <p class="small text-body-secondary mb-2">
            Tingkat gratis Gemini tidak memerlukan kartu kredit dan kuotanya jauh lebih dari cukup
            untuk deskripsi rapor satu sekolah.
          </p>
          <p class="small text-body-secondary mb-0">
            Yang dikirim ke AI hanya teks deskripsi capaian — nama siswa tidak ikut terkirim.
            Hasil AI masuk sebagai draf di modal deskripsi; guru tetap membaca dan menyimpannya sendiri.
            Bila AI gagal atau kuota habis, deskripsi otomatis tetap tersedia seperti biasa.
          </p>
        </div>
      </div>
    </div>
  </div>
@endsection
