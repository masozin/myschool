@extends('layouts/layoutMaster')

@section('title', 'Pratinjau Nilai Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
  @include('content.rapor.partials.simpan-ajax')
  @include('content.rapor.partials.penanda-proses')

  <style>
    /* Kalimat perlu penguatan pada deskripsi pratinjau diberi
       warna pembeda agar mudah dipindai guru (keputusan
       pemilik 2026-12-10; hanya di layar — cetakan rapor
       tetap hitam). */
    .desk-perlu { color: var(--bs-danger); }
  </style>

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if ($pesanPayung ?? null)
    <div class="alert alert-warning">{{ ucfirst($pesanPayung) }}</div>
  @endif

  <div class="card mb-4">
    <div class="card-header">
      <h5 class="card-title mb-0">
        {{ $pengampu->namaMapelTampil() }} — {{ $pengampu->rombel?->nama_rombel }}
        (Fase {{ $fase }}, {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }})
      </h5>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Guru: {{ $pengampu->ptk?->nama_ptk ?? '-' }}. Halaman ini adalah <strong>pratinjau</strong> nilai.
        Pengisian dilakukan lewat tombol di bawah. Nilai rapor adalah gabungan tertimbang dari nilai
        sumatif dan nilai sumatif akhir dengan bobot
        <strong>{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }} : {{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}</strong>
        — ubah lewat tombol Atur Bobot.
      </p>
      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary rounded-pill">1</span>
              <strong>Nilai Sumatif</strong>
              @php($semuaTerkirimLangkah = ($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0))
              @if ($langkah['total'] > 0 && $langkah['sumatif'] >= $langkah['total'] && $langkah['penilaian_lengkap'])
                <span class="badge {{ $semuaTerkirimLangkah ? 'bg-secondary' : 'bg-success' }} ms-auto">{{ $semuaTerkirimLangkah ? 'Terkunci' : 'Selesai' }}</span>
              @endif
            </div>
            <p class="text-muted small mb-2">{{ $langkah['sumatif'] }} dari {{ $langkah['total'] }} siswa sudah punya nilai sumatif.</p>
            <div class="mb-2"><span class="badge bg-label-info">{{ $penilaians->count() }} Penilaian Sumatif</span></div>
            @if (($langkah['sel_kosong'] ?? 0) > 0)
              <p class="text-warning small mb-2">{{ $langkah['sel_kosong'] }} sel penilaian masih kosong.</p>
            @endif
            <a href="{{ route('rapor.nilai.sumatif', $pengampu->id) }}" class="btn btn-primary btn-sm"><i class="ri ri-edit-line me-1"></i>Isi Sumatif</a>
          </div>
        </div>
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="d-flex align-items-center gap-2 mb-1">
              <span class="badge bg-primary rounded-pill">2</span>
              <strong>Sumatif Akhir</strong>
              @if ($langkah['total'] > 0 && $langkah['sa'] >= $langkah['total'])
                <span class="badge {{ $semuaTerkirimLangkah ? 'bg-secondary' : 'bg-success' }} ms-auto">{{ $semuaTerkirimLangkah ? 'Terkunci' : 'Selesai' }}</span>
              @endif
            </div>
            <p class="text-muted small mb-2">{{ $langkah['sa'] }} dari {{ $langkah['total'] }} siswa sudah punya nilai sumatif akhir.</p>
            <a href="{{ route('rapor.nilai.sumatif_akhir', $pengampu->id) }}" class="btn btn-primary btn-sm"><i class="ri ri-edit-line me-1"></i>Isi Sumatif Akhir</a>
          </div>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-bobot" @if ((($langkah['final'] ?? 0) > 0) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-scales-line me-1"></i>Atur Bobot</button>
        <a href="{{ route('rapor.nilai.impor', $pengampu->id) }}" class="btn btn-outline-primary @if ((($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0)) || ($sudahFinalisasi ?? false)) disabled @endif" @if ((($langkah['total'] ?? 0) > 0 && ($langkah['final'] ?? 0) >= ($langkah['total'] ?? 0)) || ($sudahFinalisasi ?? false)) aria-disabled="true" tabindex="-1" @endif><i class="ri ri-upload-2-line me-1"></i>Impor Nilai</a>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-konversi" @if ((($langkah['final'] ?? 0) > 0) || ($sudahFinalisasi ?? false)) disabled @endif><i class="ri ri-exchange-line me-1"></i>Konversi Nilai</button>
      </div>
      @if (($langkah['final'] ?? 0) > 0)
        <div class="alert alert-info mt-3 mb-0 py-2">Bobot dan Konversi dikunci karena pengampu ini sudah dikirim. Batalkan kirim dulu di bagian Kirim Nilai Rapor di bawah bila perlu mengubahnya.</div>
      @endif
      @if ($sudahFinalisasi ?? false)
        <div class="alert alert-danger mt-3 mb-0 py-2">Rombel ini sudah <strong>difinalisasi</strong> wali kelas — seluruh isian pengampu ini terkunci. Minta wali kelas/Admin membuka kunci finalisasi di halaman Rapor Kelas bila memang perlu mengubah nilai.</div>
      @endif

      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">
          Belum ada penilaian sumatif untuk pengampu ini. Tekan <strong>Input Nilai Sumatif</strong> lalu
          <strong>Tambah Penilaian</strong> untuk membuat penilaian pertama (pilih target capaiannya di sana).
        </div>
      @endif
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <h5 class="card-title mb-0">Pratinjau Nilai</h5>
      @if ($aiAktif ?? false)
        <button type="button" class="btn btn-sm btn-outline-primary" id="btn-ai-semua">
          <i class="ri ri-sparkling-line me-1"></i>Rapikan Deskripsi dengan AI
        </button>
      @endif
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
          <thead>
            <tr>
              <th style="width:3rem">No</th>
              <th>Nama</th>
              <th class="text-end" style="width:7rem">Sumatif</th>
              <th class="text-end" style="width:7.5rem">Sumatif Akhir</th>
              <th class="text-end" style="width:8rem">Nilai Rapor</th>
              <th style="min-width:24rem">Deskripsi</th>
              <th style="width:6rem">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($anggota as $a)
              <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sumatif'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sumatif'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">{{ isset($ringkasan[$a->id]) && $ringkasan[$a->id]['sa'] !== null ? rtrim(rtrim(number_format($ringkasan[$a->id]['sa'], 2, '.', ''), '0'), '.') : '-' }}</td>
                <td class="text-end">
                  @if (isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null)
                    <strong>{{ rtrim(rtrim(number_format((float) $akhir[$a->id]->nilai_akhir, 2, '.', ''), '0'), '.') }}</strong>
                    @if ($akhir[$a->id]->status === 'final')
                      <span class="badge bg-success">{{ ($sudahFinalisasi ?? false) ? 'FINAL' : 'Dikirim' }}</span>
                    @endif
                  @endif
                  @if (!isset($akhir[$a->id]) || $akhir[$a->id]->nilai_akhir === null)
                    @if (isset($ringkasan[$a->id]) && $ringkasan[$a->id]['na'] !== null)
                      <span class="text-muted">{{ round($ringkasan[$a->id]['na']) }} (pratinjau)</span>
                    @endif
                    @if (!isset($ringkasan[$a->id]) || $ringkasan[$a->id]['na'] === null)
                      -
                    @endif
                  @endif
                </td>
                <td class="sel-deskripsi" data-anggota="{{ $a->id }}">
                  @if (isset($deskMap[$a->id]))
                    @if ($deskMap[$a->id]['tertinggi'])
                      <span class="desk-tinggi">{{ \Illuminate\Support\Str::limit($deskMap[$a->id]['tertinggi'], 200) }}</span>
                    @endif
                    @if ($deskMap[$a->id]['terendah'])
                      <span class="desk-perlu">{{ \Illuminate\Support\Str::limit($deskMap[$a->id]['terendah'], 200) }}</span>
                    @endif
                    @if (!$deskMap[$a->id]['tertinggi'] && !$deskMap[$a->id]['terendah'])
                      <span class="text-muted">-</span>
                    @endif
                    @if ($deskMap[$a->id]['manual'])
                      <span class="badge bg-info lencana-sunting">Disunting</span>
                    @endif
                  @else
                    <span class="text-muted">-</span>
                  @endif
                </td>
                <td>
                  @if (isset($deskMap[$a->id]))
                    <button type="button" class="btn btn-sm btn-outline-primary btn-edit-desk" data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '-' }}" title="Lihat / sunting deskripsi siswa ini"><i class="ri ri-edit-line"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-reset-desk" data-anggota="{{ $a->id }}" data-nama="{{ $a->siswa?->nama_siswa ?? '-' }}" title="Reset deskripsi ke susunan otomatis" @if ($deskMap[$a->id]['terkunci']) disabled @endif><i class="ri ri-refresh-line"></i></button>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <p class="text-muted mb-0 mt-3">
        Nilai Sumatif adalah rata-rata tertimbang bobot dari semua penilaian sumatif siswa.
        Nilai Rapor tersimpan dan dihitung ulang otomatis setiap kali nilai atau bobot disimpan —
        tanda "pratinjau" hanya muncul bila nilai rapor belum tersimpan. Deskripsi dapat disunting
        per siswa lewat tombol pensil di kolom Aksi; kalimat berwarna merah adalah capaian yang
        perlu penguatan. Kunci nilai dengan tombol Kirim pada bagian
        <strong>Kirim Nilai Rapor</strong> di bawah.
      </p>
    </div>
  </div>

  <div class="card mb-4" id="bagian-kirim">
    <div class="card-header"><h5 class="card-title mb-0">Kirim Nilai Rapor</h5></div>
    <div class="card-body">
      @php($adaFinalKirim = collect($akhir)->contains(fn ($x) => $x && $x->status === 'final'))
      @php($jmlTerkirimKirim = collect($akhir)->where('status', 'final')->count())
      @php($semuaTerkirimKirim = $anggota->isNotEmpty() && $jmlTerkirimKirim >= $anggota->count())
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <p class="text-muted mb-0" style="max-width:38rem">
          Tombol <strong>Kirim</strong> mengunci salinan nilai rapor pengampu ini: semua nilai berstatus
          Draf menjadi terkirim dan terkunci, tidak dapat diubah lagi. Kirim akan ditolak selama masih ada penilaian
          sumatif atau sumatif akhir yang kosong. Selama rombel belum difinalisasi wali kelas,
          kirim masih dapat dibatalkan dengan tombol <strong>Batalkan Kirim</strong>; sesudah finalisasi,
          pembukaan kunci hanya lewat admin/operator di halaman Rapor Kelas.
        </p>
        <div class="d-flex flex-wrap gap-2">
          @if ($adaFinalKirim && !$sudahFinalisasi)
            <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.nilai.batal_kirim', $pengampu->id) }}" data-judul="Batalkan Kirim" data-pesan="Batalkan kirim pengampu ini? Nilai yang sudah dikirim kembali menjadi Draf dan dapat diubah lagi." data-tombol="Ya, Batalkan" data-bahaya="1">
              @csrf
              <button type="submit" class="btn btn-outline-warning"><i class="ri ri-arrow-go-back-line me-1"></i>Batalkan Kirim</button>
            </form>
          @endif
          <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.nilai.kirim', $pengampu->id) }}" data-judul="Kirim Nilai Rapor" data-pesan="Kirim dan kunci nilai rapor pengampu ini? Nilai berstatus Draf akan menjadi terkirim dan terkunci, tidak dapat diubah lagi." data-tombol="Ya, Kirim & Kunci">
            @csrf
            <button type="submit" class="btn btn-warning" @if (($sudahFinalisasi ?? false) || $semuaTerkirimKirim || ($pesanPayung ?? null)) disabled @endif><i class="ri ri-send-plane-line me-1"></i>Kirim &amp; Kunci Nilai</button>
          </form>
        </div>
      </div>
      @if ($semuaTerkirimKirim && !$sudahFinalisasi)
        <p class="text-warning small mt-2 mb-0">Semua nilai rapor pengampu ini sudah dikirim — tombol Kirim nonaktif karena tidak ada nilai draf yang tersisa. Gunakan Batalkan Kirim bila perlu mengubah nilai.</p>
      @endif
      @if ($adaFinalKirim && $sudahFinalisasi)
        <p class="text-muted small mt-2 mb-0">Rombel ini sudah difinalisasi wali kelas — kirim tidak dapat dibatalkan lagi dari halaman ini.</p>
      @endif
    </div>
  </div>

  {{-- Modal sunting deskripsi per siswa --}}
  <div class="modal fade" id="modal-edit-deskripsi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Deskripsi — <span id="edit-desk-nama">Siswa</span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label" for="edit-desk-tertinggi">Deskripsi Capaian Tertinggi</label>
            <textarea class="form-control" id="edit-desk-tertinggi" rows="3" maxlength="500"></textarea>
          </div>
          <div class="mb-0">
            <label class="form-label text-danger" for="edit-desk-terendah">Deskripsi Capaian Terendah (Perlu Penguatan)</label>
            <textarea class="form-control" id="edit-desk-terendah" rows="3" maxlength="500"></textarea>
          </div>
          @if ($aiAktif ?? false)
            <button type="button" class="btn btn-sm btn-outline-primary mt-3" id="edit-desk-ai">
              <i class="ri ri-sparkling-line me-1"></i>Rapikan dengan AI
            </button>
          @endif
          <p class="text-muted small mt-3 mb-0" id="edit-desk-petunjuk">Deskripsi yang disunting tidak ditimpa hitung otomatis, sampai Anda me-reset-nya dengan tombol reset pada baris siswa.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="button" class="btn btn-primary" id="edit-desk-simpan">Simpan Deskripsi</button>
        </div>
      </div>
    </div>
  </div>

  {{-- Modal pilihan draf AI seluruh siswa --}}
  <div class="modal fade" id="modal-ai-semua" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Draf Deskripsi AI</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small" id="ai-semua-pesan"></p>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="ai-semua-pilih-semua" checked>
            <label class="form-check-label" for="ai-semua-pilih-semua"><strong>Pilih Semua</strong></label>
          </div>
          <div id="ai-semua-daftar"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="button" class="btn btn-primary" id="ai-semua-terapkan">Terapkan Terpilih</button>
        </div>
      </div>
    </div>
  </div>

  {{-- Modal atur bobot --}}
  <div class="modal fade" id="modal-bobot" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" action="{{ route('rapor.nilai.bobot', $pengampu->id) }}" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Atur Bobot Nilai</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted">
            Perbandingan antara nilai sumatif dan nilai sumatif akhir dalam membentuk nilai rapor
            untuk pengampu ini. Contoh: 60 dan 40 berarti nilai rapor = 60% nilai sumatif + 40% nilai sumatif akhir.
          </p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif</label>
              <input type="number" name="bobot_sumatif" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif'], 2, '.', ''), '0'), '.') }}" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bobot Nilai Sumatif Akhir</label>
              <input type="number" name="bobot_sumatif_akhir" class="form-control" min="0" max="100" step="0.01" value="{{ rtrim(rtrim(number_format($bobotSet['sumatif_akhir'], 2, '.', ''), '0'), '.') }}" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Bobot</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Modal konversi nilai (interpolasi linier) --}}
  <div class="modal fade" id="modal-konversi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Konversi Nilai — Interpolasi Linier</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small">
            Menyesuaikan sebaran nilai satu kolom secara adil: nilai terendah saat ini dipetakan ke batas
            bawah baru, nilai tertinggi ke batas atas baru, dan nilai di antaranya digeser sebanding.
            Urutan siswa tidak berubah. Siswa yang nilainya sudah dikirim atau beda agama tidak diubah.
          </p>
          <div class="mb-3">
            <label class="form-label" for="konv-target">Nilai yang dikonversi</label>
            <select id="konv-target" class="form-select">
              @foreach ($penilaians as $p)
                <option value="{{ $p->id }}">Penilaian {{ $loop->iteration }} @if ($p->target_teks) — {{ $p->target_teks }} @endif</option>
              @endforeach
              <option value="sa">Sumatif Akhir</option>
            </select>
            <div class="form-text" id="konv-info">Memuat data kolom…</div>
          </div>
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label" for="konv-bawah-lama">Nilai bawah saat ini</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-bawah-lama" readonly tabindex="-1">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-atas-lama">Nilai atas saat ini</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-atas-lama" readonly tabindex="-1">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-bawah-baru">Batas bawah baru</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-bawah-baru">
            </div>
            <div class="col-md-3">
              <label class="form-label" for="konv-atas-baru">Batas atas baru</label>
              <input type="number" step="0.01" min="0" max="100" class="form-control" id="konv-atas-baru">
            </div>
          </div>
          <p class="form-text mt-2 mb-0">Nilai bawah/atas saat ini terbaca otomatis dari nilai siswa dan tidak dapat diubah, agar konversi selalu berangkat dari data sebenarnya.</p>
          <div class="alert alert-danger py-2 mt-3" id="konv-galat" style="display:none"></div>
          <div id="konv-pratinjau" class="mt-3" style="display:none">
            <h6 class="mb-2">Pratinjau — belum tersimpan</h6>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead>
                  <tr>
                    <th>Nama</th>
                    <th class="text-end">Nilai Sekarang</th>
                    <th class="text-end">Nilai Baru</th>
                    <th class="text-end">Nilai Rapor Sekarang</th>
                    <th class="text-end">Nilai Rapor Baru</th>
                  </tr>
                </thead>
                <tbody id="konv-baris"></tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
          <button type="button" class="btn btn-outline-primary" id="konv-proses">Proses / Pratinjau</button>
          <form method="POST" action="{{ route('rapor.nilai.konversi.terapkan', $pengampu->id) }}" class="d-inline form-simpan-ajax" data-muat-ulang="1" id="form-konv-terapkan">
            @csrf
            <input type="hidden" name="target" id="konv-h-target">
            <input type="hidden" name="bawah_lama" id="konv-h-bawah-lama">
            <input type="hidden" name="atas_lama" id="konv-h-atas-lama">
            <input type="hidden" name="bawah_baru" id="konv-h-bawah-baru">
            <input type="hidden" name="atas_baru" id="konv-h-atas-baru">
            <button type="submit" class="btn btn-primary" id="konv-terapkan" disabled>Terapkan Konversi</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Konversi nilai (interpolasi linier): muat statistik kolom
    // (min/maks terisi otomatis dan hanya-baca), buat pratinjau,
    // lalu terapkan lewat formulir biasa — server menghitung
    // ulang dari parameter yang sama, bukan dari angka pratinjau.
    document.addEventListener('DOMContentLoaded', function () {
      var modal = document.getElementById('modal-konversi');
      if (!modal) return;
      var token = document.querySelector('#form-konv-terapkan input[name="_token"]').value;
      var urlData = @json(route('rapor.nilai.konversi.data', $pengampu->id));
      var urlPratinjau = @json(route('rapor.nilai.konversi.pratinjau', $pengampu->id));
      var target = document.getElementById('konv-target');
      var info = document.getElementById('konv-info');
      var galat = document.getElementById('konv-galat');
      var btnProses = document.getElementById('konv-proses');
      var btnTerapkan = document.getElementById('konv-terapkan');
      var kotakPratinjau = document.getElementById('konv-pratinjau');
      var tbody = document.getElementById('konv-baris');
      var kolomAda = false;

      function kirim(url, data) {
        var fd = new FormData();
        fd.append('_token', token);
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json().then(function (j) { return { okHttp: r.ok, j: j }; }); });
      }
      function fmt(v) {
        if (v === null || v === undefined) return '–';
        return (Math.round(parseFloat(v) * 100) / 100).toString();
      }
      function tampilGalat(t) {
        if (t) { galat.textContent = t; galat.style.display = ''; }
        else { galat.style.display = 'none'; }
      }
      function parameter() {
        return {
          target: target.value,
          bawah_lama: document.getElementById('konv-bawah-lama').value,
          atas_lama: document.getElementById('konv-atas-lama').value,
          bawah_baru: document.getElementById('konv-bawah-baru').value,
          atas_baru: document.getElementById('konv-atas-baru').value
        };
      }
      function muatData() {
        tampilGalat(null);
        btnTerapkan.disabled = true;
        kotakPratinjau.style.display = 'none';
        info.textContent = 'Memuat data kolom…';
        kirim(urlData, { target: target.value }).then(function (h) {
          if (!h.j.ok) { info.textContent = ''; tampilGalat(h.j.pesan || 'Gagal memuat data.'); kolomAda = false; return; }
          if (!h.j.jumlah) { info.textContent = 'Kolom ini belum memiliki nilai — tidak ada yang dapat dikonversi.'; kolomAda = false; return; }
          kolomAda = true;
          info.textContent = 'Terisi ' + h.j.jumlah + ' nilai — terendah ' + fmt(h.j.min) + ', tertinggi ' + fmt(h.j.max) + '.';
          document.getElementById('konv-bawah-lama').value = h.j.min;
          document.getElementById('konv-atas-lama').value = h.j.max;
          document.getElementById('konv-bawah-baru').value = h.j.min;
          document.getElementById('konv-atas-baru').value = h.j.max;
        }).catch(function () { tampilGalat('Gagal memuat data kolom.'); });
      }
      modal.addEventListener('shown.bs.modal', muatData);
      target.addEventListener('change', muatData);
      ['konv-bawah-baru', 'konv-atas-baru'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () { btnTerapkan.disabled = true; });
      });
      btnProses.addEventListener('click', function () {
        if (!kolomAda) { tampilGalat('Kolom ini belum memiliki nilai.'); return; }
        tampilGalat(null);
        btnProses.disabled = true;
        kirim(urlPratinjau, parameter()).then(function (h) {
          btnProses.disabled = false;
          if (!h.j.ok) { tampilGalat(h.j.pesan || 'Parameter tidak sah.'); return; }
          tbody.innerHTML = '';
          h.j.baris.forEach(function (b) {
            var tr = document.createElement('tr');
            if (b.dilewati) tr.className = 'table-secondary';
            tr.innerHTML = '<td></td><td class="text-end"></td><td class="text-end fw-semibold"></td><td class="text-end"></td><td class="text-end fw-semibold"></td>';
            tr.children[0].textContent = b.nama + (b.dilewati ? ' (' + b.dilewati + ' — tidak diubah)' : '');
            tr.children[1].textContent = fmt(b.lama);
            tr.children[2].textContent = fmt(b.baru);
            tr.children[3].textContent = fmt(b.na_lama);
            tr.children[4].textContent = fmt(b.na_baru);
            tbody.appendChild(tr);
          });
          kotakPratinjau.style.display = '';
          var par = parameter();
          document.getElementById('konv-h-target').value = par.target;
          document.getElementById('konv-h-bawah-lama').value = par.bawah_lama;
          document.getElementById('konv-h-atas-lama').value = par.atas_lama;
          document.getElementById('konv-h-bawah-baru').value = par.bawah_baru;
          document.getElementById('konv-h-atas-baru').value = par.atas_baru;
          btnTerapkan.disabled = false;
        }).catch(function () {
          btnProses.disabled = false;
          tampilGalat('Gagal membuat pratinjau.');
        });
      });
    });
  </script>

  <script>
    // Sunting & reset deskripsi per siswa dari Pratinjau
    // (penggabungan halaman Deskripsi ke Pratinjau, keputusan
    // pemilik 2026-12-10): semua lewat AJAX dan baris tabel
    // diperbarui di tempat, tanpa muat ulang halaman.
    document.addEventListener('DOMContentLoaded', function () {
      var DESK_SISWA = @json($deskMap);
      var urlSimpanSatu = @json(route('rapor.nilai.deskripsi.simpan_satu', $pengampu->id));
      var urlReset = @json(route('rapor.nilai.deskripsi.reset', $pengampu->id));
      var urlAiDesk = @json(route('rapor.nilai.deskripsi.ai', $pengampu->id));
      var urlAiSemua = @json(route('rapor.nilai.deskripsi.ai_semua', $pengampu->id));
      var urlAiSemuaSimpan = @json(route('rapor.nilai.deskripsi.ai_semua.simpan', $pengampu->id));
      var token = @json(csrf_token());
      var notyfDesk = null;
      if (typeof Notyf !== 'undefined') {
        notyfDesk = new Notyf({ duration: 3000, ripple: true, dismissible: true, position: { x: 'right', y: 'top' } });
      }
      var idAktif = null;

      function potong(teks) {
        if (!teks) return '';
        return teks.length > 200 ? teks.slice(0, 200).trimEnd() + '...' : teks;
      }
      function segarkanBaris(id, data) {
        var sel = document.querySelector('.sel-deskripsi[data-anggota="' + id + '"]');
        if (!sel) return;
        sel.textContent = '';
        var ada = false;
        if (data.tertinggi) {
          var s1 = document.createElement('span');
          s1.className = 'desk-tinggi';
          s1.textContent = potong(data.tertinggi);
          sel.appendChild(s1);
          ada = true;
        }
        if (data.terendah) {
          if (ada) sel.appendChild(document.createTextNode(' '));
          var s2 = document.createElement('span');
          s2.className = 'desk-perlu';
          s2.textContent = potong(data.terendah);
          sel.appendChild(s2);
          ada = true;
        }
        if (!ada) {
          var sm = document.createElement('span');
          sm.className = 'text-muted';
          sm.textContent = '-';
          sel.appendChild(sm);
        }
        if (data.manual) {
          sel.appendChild(document.createTextNode(' '));
          var bd = document.createElement('span');
          bd.className = 'badge bg-info lencana-sunting';
          bd.textContent = 'Disunting';
          sel.appendChild(bd);
        }
        if (DESK_SISWA[id]) {
          DESK_SISWA[id].tertinggi = data.tertinggi;
          DESK_SISWA[id].terendah = data.terendah;
          DESK_SISWA[id].manual = !!data.manual;
        }
      }
      function kirimForm(url, fields) {
        var fd = new FormData();
        fd.append('_token', token);
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        return fetch(url, {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          body: fd
        }).then(function (r) {
          return r.json().catch(function () { return { ok: false, pesan: 'Jawaban server tidak terbaca.' }; });
        });
      }
      function gagal(pesan) {
        if (typeof Swal !== 'undefined') {
          Swal.fire({ icon: 'error', title: 'Tidak Berhasil', text: pesan || 'Terjadi kesalahan.' });
        } else if (notyfDesk) {
          notyfDesk.error(pesan || 'Terjadi kesalahan.');
        }
      }

      // Buka modal sunting: isi dari peta deskripsi; baris
      // terkunci hanya dapat dibaca (prinsip kunci: tindakan
      // mengubah yang dikunci, bukan jalan melihatnya).
      document.querySelectorAll('.btn-edit-desk').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var id = btn.getAttribute('data-anggota');
          var data = DESK_SISWA[id];
          if (!data) return;
          idAktif = id;
          document.getElementById('edit-desk-nama').textContent = btn.getAttribute('data-nama') || 'Siswa';
          var ta1 = document.getElementById('edit-desk-tertinggi');
          var ta2 = document.getElementById('edit-desk-terendah');
          ta1.value = data.tertinggi || '';
          ta2.value = data.terendah || '';
          var kunci = !!data.terkunci;
          ta1.readOnly = kunci;
          ta2.readOnly = kunci;
          document.getElementById('edit-desk-simpan').classList.toggle('d-none', kunci);
          var btnAi = document.getElementById('edit-desk-ai');
          if (btnAi) btnAi.classList.toggle('d-none', kunci);
          document.getElementById('edit-desk-petunjuk').classList.toggle('d-none', kunci);
          if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-edit-deskripsi')).show();
          }
        });
      });

      var drafAiSemua = [];
      var pilihSemuaAi = document.getElementById('ai-semua-pilih-semua');
      if (pilihSemuaAi) {
        pilihSemuaAi.addEventListener('change', function () {
          document.querySelectorAll('.ai-semua-centang').forEach(function (c) {
            c.checked = pilihSemuaAi.checked;
          });
        });
      }
      var btnTerapkanAi = document.getElementById('ai-semua-terapkan');
      if (btnTerapkanAi) {
        btnTerapkanAi.addEventListener('click', function () {
          var terpilih = [];
          document.querySelectorAll('.ai-semua-centang:checked').forEach(function (c) {
            terpilih.push(drafAiSemua[Number(c.getAttribute('data-indeks'))]);
          });
          if (terpilih.length === 0) { gagal('Belum ada deskripsi yang dipilih.'); return; }
          btnTerapkanAi.disabled = true;
          kirimForm(urlAiSemuaSimpan, { items_json: JSON.stringify(terpilih) }).then(function (data) {
            btnTerapkanAi.disabled = false;
            if (!data.ok) { gagal(data.pesan); return; }
            if (typeof Swal !== 'undefined') {
              Swal.fire({ icon: 'success', title: 'Selesai', text: data.pesan })
                .then(function () { window.location.reload(); });
            } else {
              window.location.reload();
            }
          }).catch(function () {
            btnTerapkanAi.disabled = false;
            gagal('Koneksi gagal. Coba lagi.');
          });
        });
      }
      var btnAiSemua = document.getElementById('btn-ai-semua');
      if (btnAiSemua) {
        btnAiSemua.addEventListener('click', function () {
          function jalankan() {
            btnAiSemua.disabled = true;
            btnAiSemua.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>AI merapikan seluruh siswa…';
            kirimForm(urlAiSemua, {}).then(function (data) {
              btnAiSemua.disabled = false;
              btnAiSemua.innerHTML = '<i class="ri ri-sparkling-line me-1"></i>Rapikan Deskripsi dengan AI';
              if (!data.ok) { gagal(data.pesan); return; }
              drafAiSemua = data.items || [];
              document.getElementById('ai-semua-pesan').textContent = data.pesan || '';
              var daftar = document.getElementById('ai-semua-daftar');
              daftar.innerHTML = '';
              drafAiSemua.forEach(function (item, i) {
                var kotak = document.createElement('div');
                kotak.className = 'border rounded p-3 mb-2';
                var label = document.createElement('label');
                label.className = 'form-check d-flex gap-2 align-items-start';
                var centang = document.createElement('input');
                centang.type = 'checkbox';
                centang.className = 'form-check-input ai-semua-centang mt-1';
                centang.checked = true;
                centang.setAttribute('data-indeks', i);
                var isi = document.createElement('span');
                var nama = document.createElement('strong');
                nama.textContent = item.nama;
                isi.appendChild(nama);
                if (item.pernah_disunting) {
                  var lencana = document.createElement('span');
                  lencana.className = 'badge bg-info ms-2';
                  lencana.textContent = 'Pernah Disunting';
                  isi.appendChild(lencana);
                }
                [item.tertinggi, item.terendah].forEach(function (teks, j) {
                  if (!teks) return;
                  var p = document.createElement('span');
                  p.className = 'd-block small' + (j === 1 ? ' text-danger' : '');
                  p.textContent = teks;
                  isi.appendChild(p);
                });
                label.appendChild(centang);
                label.appendChild(isi);
                kotak.appendChild(label);
                daftar.appendChild(kotak);
              });
              document.getElementById('ai-semua-pilih-semua').checked = true;
              if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ai-semua')).show();
              }
            }).catch(function () {
              btnAiSemua.disabled = false;
              btnAiSemua.innerHTML = '<i class="ri ri-sparkling-line me-1"></i>Rapikan Deskripsi dengan AI';
              gagal('Koneksi gagal. Coba lagi.');
            });
          }
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'question',
              title: 'Rapikan Deskripsi dengan AI?',
              text: 'Deskripsi seluruh siswa yang masih draf, termasuk yang sudah disunting, akan dirapikan AI menjadi draf pilihan. Belum ada yang tersimpan sampai Anda memilih dan menerapkannya. Prosesnya bisa memakan waktu sampai semenit.',
              showCancelButton: true,
              confirmButtonText: 'Ya, Rapikan',
              cancelButtonText: 'Batal'
            }).then(function (hasil) { if (hasil.isConfirmed) jalankan(); });
          } else {
            jalankan();
          }
        });
      }

      var btnAiDesk = document.getElementById('edit-desk-ai');
      if (btnAiDesk) {
        btnAiDesk.addEventListener('click', function () {
          btnAiDesk.disabled = true;
          btnAiDesk.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>AI sedang menulis…';
          kirimForm(urlAiDesk, {
            tertinggi: document.getElementById('edit-desk-tertinggi').value,
            terendah: document.getElementById('edit-desk-terendah').value
          }).then(function (data) {
            btnAiDesk.disabled = false;
            btnAiDesk.innerHTML = '<i class="ri ri-sparkling-line me-1"></i>Rapikan dengan AI';
            if (!data.ok) { gagal(data.pesan); return; }
            document.getElementById('edit-desk-tertinggi').value = data.tertinggi || '';
            document.getElementById('edit-desk-terendah').value = data.terendah || '';
            if (notyfDesk) notyfDesk.success(data.pesan || 'Draf AI siap.');
          }).catch(function () {
            btnAiDesk.disabled = false;
            btnAiDesk.innerHTML = '<i class="ri ri-sparkling-line me-1"></i>Rapikan dengan AI';
            gagal('Koneksi gagal. Coba lagi.');
          });
        });
      }

      document.getElementById('edit-desk-simpan').addEventListener('click', function () {
        if (!idAktif) return;
        var btn = this;
        btn.disabled = true;
        kirimForm(urlSimpanSatu, {
          anggota_id: idAktif,
          tertinggi: document.getElementById('edit-desk-tertinggi').value,
          terendah: document.getElementById('edit-desk-terendah').value
        }).then(function (data) {
          btn.disabled = false;
          if (!data.ok) { gagal(data.pesan); return; }
          segarkanBaris(idAktif, data);
          if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            var inst = bootstrap.Modal.getInstance(document.getElementById('modal-edit-deskripsi'));
            if (inst) inst.hide();
          }
          if (notyfDesk) notyfDesk.success(data.pesan || 'Deskripsi tersimpan.');
        }).catch(function () {
          btn.disabled = false;
          gagal('Koneksi gagal. Coba lagi.');
        });
      });

      // Reset per baris: konfirmasi SweetAlert lalu AJAX.
      document.querySelectorAll('.btn-reset-desk').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var id = btn.getAttribute('data-anggota');
          var nama = btn.getAttribute('data-nama') || 'siswa ini';
          function jalankan() {
            kirimForm(urlReset, { anggota_id: id }).then(function (data) {
              if (!data.ok) { gagal(data.pesan); return; }
              segarkanBaris(id, data);
              if (notyfDesk) notyfDesk.success(data.pesan || 'Deskripsi direset ke susunan otomatis.');
            }).catch(function () { gagal('Koneksi gagal. Coba lagi.'); });
          }
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'warning',
              title: 'Reset Deskripsi',
              text: 'Reset deskripsi ' + nama + ' ke susunan otomatis?',
              showCancelButton: true,
              confirmButtonText: 'Ya, Reset',
              cancelButtonText: 'Batal',
              confirmButtonColor: '#ff3e1d'
            }).then(function (hasil) { if (hasil.isConfirmed) jalankan(); });
          } else {
            jalankan();
          }
        });
      });
    });
  </script>

@endsection
