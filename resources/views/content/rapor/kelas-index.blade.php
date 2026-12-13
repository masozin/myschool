@extends('layouts/layoutMaster')

@section('title', 'Rapor Kelas')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')

  @if (session('pesan_dialog'))
    <div class="d-none" id="pesan-dialog" data-ikon="{{ session('pesan_dialog.ikon') }}" data-judul="{{ session('pesan_dialog.judul') }}">{!! session('pesan_dialog.html') !!}</div>
  @endif
  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  {{-- Pemilih konteks sekolah untuk Admin --}}
  @hasanyrole('Admin')
    <div class="card mb-4">
      <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
        <span class="text-muted"><i class="icon-base ri ri-school-line me-1"></i>Anda masuk sebagai Admin — konteks
          sekolah:</span>
        <form method="GET" action="{{ url('/rapor/kelas') }}">
          <select name="sekolah_id" class="form-select form-select-sm select2" onchange="this.form.submit()">
            @foreach ($daftarSekolah as $ds)
              <option value="{{ $ds->id }}" {{ $ds->id === $sekolahId ? 'selected' : '' }}>
                {{ $ds->detailTerbaru->nama_sekolah ?? 'Sekolah #' . $ds->id }}</option>
            @endforeach
          </select>
        </form>
      </div>
    </div>
    @if (!$sekolahId)
      <div class="alert alert-warning">Pilih sekolah dulu lewat pemilih di atas — daftar rombel mengikuti sekolah yang
        dipilih.</div>
    @endif
  @endhasanyrole

  <div class="d-flex justify-content-between align-items-center mb-2">
    <h4 class="mb-0">Rapor Kelas — {{ $semester ? $semester->semester . ' ' . $semester->tahun_pelajaran : 'Tidak ada semester' }}</h4>
  </div>
  <p class="text-muted">Ruang kerja wali kelas: pantau status nilai, isi kehadiran, catatan, dan keputusan per rombel, lalu finalisasi. Guru hanya melihat rombel bimbingannya. Operator Sekolah hanya memantau rombel mana yang sudah final.</p>

  @if ($rombels->isEmpty())
    <div class="alert alert-info">Tidak ada rombel untuk tampilan ini pada semester aktif.</div>
  @endif

  <div class="row">
    @foreach ($rombels as $r)
      <div class="col-md-6 mb-4">
        <div class="card h-100 shadow-sm">
          <div class="card-body pb-2">
            <div class="d-flex align-items-center gap-3 mb-3">
              <span class="flex-shrink-0" style="width:46px;height:46px;border-radius:50%;background:#00cfe8;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:1.05rem">{{ $r->tingkat }}</span>
              <div class="flex-grow-1">
                <div class="fw-semibold" style="font-size:1.05rem">{{ $r->nama_rombel }}</div>
                <small class="text-muted">Wali: {{ $r->ptk?->nama_ptk ?? '-' }}</small>
              </div>
              @if ($ringkasan[$r->id]['kelas_akhir'] ?? false)
                <span class="badge bg-label-warning">Kelas Akhir</span>
              @endif
              @if ($ringkasan[$r->id]['sudah_finalisasi'] ?? false)
                <span class="badge bg-success"><i class="ri ri-lock-line me-1"></i>Sudah Final</span>
              @endif
              @if (!($ringkasan[$r->id]['sudah_finalisasi'] ?? false))
                <span class="badge bg-label-secondary">Belum Final</span>
              @endif
            </div>
            <div class="row g-2 text-center">
              <div class="col-4">
                <div class="rounded py-2 bg-label-primary">
                  <div class="fw-bold" style="font-size:1.1rem;line-height:1.2">{{ $ringkasan[$r->id]['siswa'] ?? 0 }}</div>
                  <small>Siswa Aktif</small>
                </div>
              </div>
              <div class="col-4">
                <div class="rounded py-2 bg-label-info">
                  <div class="fw-bold" style="font-size:1.1rem;line-height:1.2">{{ $ringkasan[$r->id]['draf'] ?? 0 }}</div>
                  <small>Nilai Draf</small>
                </div>
              </div>
              <div class="col-4">
                <div class="rounded py-2 bg-label-success">
                  <div class="fw-bold" style="font-size:1.1rem;line-height:1.2">{{ $ringkasan[$r->id]['final'] ?? 0 }}</div>
                  <small>{{ ($ringkasan[$r->id]['sudah_finalisasi'] ?? false) ? 'Nilai Final' : 'Nilai Dikirim' }}</small>
                </div>
              </div>
            </div>
            <small class="text-muted d-block mt-2">Jumlah nilai dihitung per mata pelajaran, jadi bisa lebih besar dari jumlah siswa.</small>
          </div>
          <div class="card-footer">
            <div class="row g-1">
              <div class="col-6"><a href="{{ route('rapor.kelas.status', $r->id) }}" class="btn btn-outline-info btn-sm w-100"><i class="ri ri-pulse-line me-1"></i>Status</a></div>
              <div class="col-6"><a href="{{ route('rapor.kelas.kehadiran', $r->id) }}" class="btn btn-outline-primary btn-sm w-100"><i class="ri ri-calendar-check-line me-1"></i>Kehadiran</a></div>
              <div class="col-6"><a href="{{ route('rapor.kelas.catatan', $r->id) }}" class="btn btn-outline-primary btn-sm w-100"><i class="ri ri-sticky-note-line me-1"></i>Catatan Wali</a></div>
              <div class="col-6"><a href="{{ route('rapor.kelas.cek', $r->id) }}" class="btn btn-outline-dark btn-sm w-100"><i class="ri ri-list-check me-1"></i>Cek Kelengkapan</a></div>
              @if ($semesterGenap && !($ringkasan[$r->id]['kelas_akhir'] ?? false))
                <div class="col-6"><a href="{{ route('rapor.kelas.kenaikan', $r->id) }}" class="btn btn-outline-success btn-sm w-100"><i class="ri ri-arrow-up-circle-line me-1"></i>Kenaikan Kelas</a></div>
              @endif
              @if ($semesterGenap && ($ringkasan[$r->id]['kelas_akhir'] ?? false))
                <div class="col-6"><a href="{{ route('rapor.kelas.kelulusan', $r->id) }}" class="btn btn-outline-success btn-sm w-100"><i class="ri ri-graduation-cap-line me-1"></i>Kelulusan</a></div>
              @endif
              <div class="col-6"><a href="{{ route('rapor.kelas.cetak.halaman', $r->id) }}" class="btn btn-outline-secondary btn-sm w-100"><i class="ri ri-printer-line me-1"></i>Cetak</a></div>
              <div class="col-6"><a href="{{ route('rapor.leger.show', $r->id) }}" class="btn btn-outline-secondary btn-sm w-100"><i class="ri ri-table-line me-1"></i>Leger</a></div>
              {{-- Satu tombol berganti tulisan: belum final = Finalisasi, sudah final = Buka.
                   Hanya wali kelas rombel ini atau Admin; Operator hanya melihat lencana status di atas. --}}
              @if (($ringkasan[$r->id]['bisa_finalisasi'] ?? false) && !($ringkasan[$r->id]['sudah_finalisasi'] ?? false))
                <form method="POST" action="{{ route('rapor.kelas.finalisasi', $r->id) }}" class="form-konfirmasi-ajax col-12" data-judul="{{ ($ringkasan[$r->id]['finalisasi_terhalang'] ?? false) ? 'Finalisasi Belum Bisa' : 'Finalisasi Rombel' }}" data-pesan-html="{{ $ringkasan[$r->id]['pesan_finalisasi'] ?? '' }}" data-tombol="Ya, Finalisasi" data-bahaya="1" @if ($ringkasan[$r->id]['finalisasi_terhalang'] ?? false) data-tanpa-lanjut="1" @endif>
                  @csrf
                  <button type="submit" class="btn btn-success btn-sm w-100"><i class="ri ri-lock-line me-1"></i>Finalisasi</button>
                </form>
              @endif
              @if (($ringkasan[$r->id]['bisa_finalisasi'] ?? false) && ($ringkasan[$r->id]['sudah_finalisasi'] ?? false))
                <form method="POST" action="{{ route('rapor.kelas.buka-kunci', $r->id) }}" class="form-konfirmasi-ajax col-12" data-judul="Buka Kunci Finalisasi" data-pesan-html="{{ $ringkasan[$r->id]['pesan_buka'] ?? '' }}" data-tombol="Ya, Buka" data-bahaya="1">
                  @csrf
                  <button type="submit" class="btn btn-outline-warning btn-sm w-100" title="Buka Kunci Finalisasi"><i class="ri ri-lock-unlock-line me-1"></i>Buka</button>
                </form>
              @endif
            </div>
          </div>
        </div>
      </div>
    @endforeach
  </div>

@endsection

@section('page-script')
  <script>
    // Select2 untuk pemilih panjang — standar UI Fase 1 (myschool-standar-ui.md §5.3)
    document.addEventListener('DOMContentLoaded', function () {
      if (window.jQuery && $('.select2').length) {
        $('.select2').each(function () {
          $(this).select2({
            placeholder: '-- pilih --',
            dropdownParent: $(this).parent()
          });
        });
      }
    });
  </script>
@endsection
