@extends('layouts/layoutMaster')

@section('title', 'Kelola Penyimpanan')

@section('content')
  {{-- ── Kepala halaman ─────────────────────────────────────────── --}}
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-hard-drive-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Kelola Penyimpanan</h4>
        <small class="text-body-secondary">Pemakaian ruang berkas unggahan di server — khusus Admin.</small>
      </div>
      <div class="text-md-end">
        <div class="text-body-secondary small">Total berkas</div>
        <span class="badge bg-primary">{{ number_format($totalBerkas, 0, ',', '.') }} berkas · {{ $totalUkuranTeks }}</span>
      </div>
    </div>
  </div>

  @if (session('success'))
    <div class="alert alert-success" role="alert">
      <i class="icon-base ri ri-checkbox-circle-line me-1"></i>{{ session('success') }}
    </div>
  @endif

  <div class="row">
    {{-- ── Ringkasan per kategori ─────────────────────────────── --}}
    <div class="col-lg-5">
      <div class="card mb-4">
        <h5 class="card-header">Pemakaian per Kategori</h5>
        <div class="card-body">
          @if (empty($perKategori))
            <p class="text-body-secondary small mb-0">Belum ada berkas unggahan.</p>
          @else
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr><th>Kategori</th><th class="text-end">Berkas</th><th class="text-end">Ukuran</th></tr>
                </thead>
                <tbody>
                  @foreach ($perKategori as $k)
                    <tr>
                      <td>{{ $k['label'] }}</td>
                      <td class="text-end">{{ number_format($k['jumlah'], 0, ',', '.') }}</td>
                      <td class="text-end">{{ $k['ukuran_teks'] }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
          <form method="POST" action="{{ route('penyimpanan.bersihkan-sementara') }}" class="mt-3"
                onsubmit="return confirm('Bersihkan berkas sementara lama (staging pembaruan, unduhan sementara, sisa .tmp lebih dari 1 jam, dan sisa migrasi eRapor lebih dari sehari)?')">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-secondary">
              <i class="icon-base ri ri-brush-line me-1"></i>Bersihkan Berkas Sementara
            </button>
          </form>
        </div>
      </div>
    </div>

    {{-- ── Kompres ulang foto lama ────────────────────────────── --}}
    <div class="col-lg-7">
      <div class="card mb-4">
        <h5 class="card-header">Kompres Ulang Foto Lama</h5>
        <div class="card-body">
          @if ($jumlahKandidat === 0)
            <p class="text-body-secondary small mb-0">
              Tidak ada foto di atas {{ $ambangTeks }} pada kategori foto siswa, PTK, web sekolah, dan banner formulir.
              Foto baru sudah dikompres otomatis saat diunggah.
            </p>
          @else
            <p class="small">
              Ada <strong>{{ number_format($jumlahKandidat, 0, ',', '.') }} foto</strong> di atas {{ $ambangTeks }}
              (total {{ $totalKandidatTeks }}) yang kemungkinan masih ukuran asli.
              Kompres ulang mengecilkan sisi terpanjangnya (siswa/PTK 1.200 piksel, web/banner 1.600 piksel, hero 1.920 piksel),
              mengubah foto web/banner menjadi WebP yang lebih ringan dan foto siswa/PTK menjadi JPG (aman untuk cetak PDF),
              dan hanya menulis hasil bila benar-benar lebih kecil. Logo/kop tidak disentuh.
              Sekali jalan memproses maksimal {{ $maksPerJalan }} foto terbesar — klik lagi bila masih ada sisa.
            </p>
            <div class="table-responsive">
              <table class="table table-sm align-middle">
                <thead>
                  <tr><th>Berkas</th><th>Kategori</th><th>Dimensi</th><th class="text-end">Ukuran</th></tr>
                </thead>
                <tbody>
                  @foreach ($kandidat as $b)
                    <tr>
                      <td><code class="small">{{ $b['rel'] }}</code></td>
                      <td>{{ $b['kategori'] }}</td>
                      <td>{{ $b['dimensi'] }}</td>
                      <td class="text-end">{{ $b['ukuran_teks'] }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
            @if ($jumlahKandidat > count($kandidat))
              <p class="small text-body-secondary">…dan {{ number_format($jumlahKandidat - count($kandidat), 0, ',', '.') }} foto lainnya.</p>
            @endif
            <form method="POST" action="{{ route('penyimpanan.kompres-ulang') }}"
                  onsubmit="return confirm('Kompres ulang foto-foto ini di server? Berkas aslinya diganti hasil kompres (nama berkas tetap sama).')">
              @csrf
              <button type="submit" class="btn btn-primary">
                <i class="icon-base ri ri-image-line me-1"></i>Kompres Ulang Sekarang
              </button>
            </form>
          @endif
        </div>
      </div>
    </div>
  </div>

  {{-- ── Berkas terbesar ──────────────────────────────────────── --}}
  <div class="card mb-4">
    <h5 class="card-header">20 Berkas Terbesar</h5>
    <div class="card-body">
      @if (empty($terbesar))
        <p class="text-body-secondary small mb-0">Belum ada berkas.</p>
      @else
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr><th>Berkas</th><th>Kategori</th><th class="text-end">Ukuran</th></tr>
            </thead>
            <tbody>
              @foreach ($terbesar as $b)
                <tr>
                  <td><code class="small">{{ $b['rel'] }}</code></td>
                  <td>{{ $b['kategori'] }}</td>
                  <td class="text-end">{{ $b['ukuran_teks'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </div>
  </div>
@endsection
