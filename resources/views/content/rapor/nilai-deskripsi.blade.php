@extends('layouts/layoutMaster')

@section('title', 'Deskripsi & Nilai Rapor')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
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

  <div class="alert alert-info">
    Anda sedang mengelola <strong>Deskripsi Capaian</strong> untuk pelajaran
    <strong>{{ $pengampu->mapping?->masterMapel?->nama }}</strong>, kelas
    <strong>{{ $pengampu->rombel?->nama_rombel }}</strong>,
    {{ $semester?->semester }} {{ $semester?->tahun_pelajaran }}.
    Halaman ini hanya mengatur deskripsi — <strong>nilai rapor tidak diubah di sini</strong>.
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Deskripsi Capaian</h5>
      <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm">Kembali ke Pratinjau</a>
    </div>
    <div class="card-body">
      @php($jmlTerkirimHitung = collect($akhir)->where('status', 'final')->count())
      @php($semuaTerkirimHitung = $anggota->isNotEmpty() && $jmlTerkirimHitung >= $anggota->count())
      <form method="POST" action="{{ route('rapor.nilai.hitung', $pengampu->id) }}" class="d-flex flex-wrap gap-3 align-items-center mb-4 form-proses">
        @csrf
        <button type="submit" class="btn btn-success" @if (($sudahFinalisasi ?? false) || ($semuaTerkirimHitung ?? false)) disabled @endif>Hitung Nilai Rapor &amp; Susun Deskripsi</button>
        <span class="text-muted">Nilai rapor &amp; deskripsi sebenarnya terhitung otomatis setiap kali nilai disimpan — tombol ini hanya untuk menghitung ulang secara manual. Deskripsi bertanda <span class="badge bg-info">Disunting</span> tidak ditimpa hitung otomatis; kembalikan ke susunan otomatis dengan tombol Reset per siswa.</span>
      </form>
      @if ($semuaTerkirimHitung ?? false)
        <p class="text-warning small">Semua nilai rapor pengampu ini sudah dikirim — hitung ulang tidak mengubah apa pun, jadi tombolnya dinonaktifkan. Batalkan kirim dulu bila perlu menghitung ulang.</p>
      @endif

      <p class="text-muted">
        Seperti di eRapor, deskripsi setiap siswa terdiri dari dua bagian:
        <strong>Deskripsi Capaian Tertinggi</strong> dan <strong>Deskripsi Capaian Terendah</strong>.
        Keduanya disusun otomatis dengan menilai setiap capaian terhadap
        <strong>batas ketercapaian penilaiannya sendiri</strong>: nilai 60 pada penilaian berbatas 55
        adalah capaian yang berhasil, sedangkan nilai 85 pada penilaian berbatas 90 justru perlu
        penguatan. Capaian dengan selisih terhadap batasnya paling besar menjadi tertinggi; capaian
        yang berada di bawah batasnya menjadi terendah — dan bila semua capaian mencapai batas,
        deskripsi terendah kosong. Kedua teks dapat disunting langsung, dan tombol ikon
        <strong>Reset</strong> mengembalikannya ke susunan otomatis. Di rapor cetak, kedua bagian
        digabung menjadi satu paragraf.
      </p>

      @if ($akhir === [])
        <p class="text-muted mb-0">Belum ada nilai rapor. Isi nilai sumatif dulu lewat halaman pratinjau — nilai rapor &amp; deskripsi tersusun otomatis saat nilai disimpan.</p>
      @endif
      @if ($akhir !== [])
        <form method="POST" action="{{ route('rapor.nilai.akhir', $pengampu->id) }}" class="form-proses">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
              <thead>
                <tr>
                  <th>Siswa</th>
                  <th style="width:5.5rem">Nilai Rapor</th>
                  <th style="min-width:19rem">Deskripsi Capaian Tertinggi</th>
                  <th style="min-width:19rem">Deskripsi Capaian Terendah</th>
                  <th style="width:3.5rem">Reset</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($anggota as $a)
                  @if (isset($akhir[$a->id]))
                    <tr>
                      <td>
                        {{ $a->siswa?->nama_siswa ?? '-' }}
                        <div class="mt-1">
                          @if ($akhir[$a->id]->status === 'final')
                            <span class="badge bg-success">{{ $sudahFinalisasi ? 'FINAL' : 'Dikirim' }}</span>
                          @endif
                          @if ($akhir[$a->id]->status !== 'final')
                            <span class="badge bg-secondary">Draf</span>
                          @endif
                          @if ($akhir[$a->id]->deskripsi_manual)
                            <span class="badge bg-info">Disunting</span>
                          @endif
                        </div>
                      </td>
                      <td><strong>{{ $akhir[$a->id]->nilai_akhir !== null ? rtrim(rtrim(number_format((float) $akhir[$a->id]->nilai_akhir, 2, '.', ''), '0'), '.') : '-' }}</strong></td>
                      <td>
                        @if ($akhir[$a->id]->status !== 'final')
                          <textarea class="form-control form-control-sm" rows="3" maxlength="500" name="akhir[{{ $a->id }}][tertinggi]">{{ $deskripsiTampil[$a->id]['tertinggi'] }}</textarea>
                        @endif
                        @if ($akhir[$a->id]->status === 'final')
                          <div style="font-size:.85rem">{{ $deskripsiTampil[$a->id]['tertinggi'] ?? '-' }}</div>
                        @endif
                      </td>
                      <td>
                        @if ($akhir[$a->id]->status !== 'final')
                          <textarea class="form-control form-control-sm" rows="4" maxlength="500" name="akhir[{{ $a->id }}][terendah]">{{ $deskripsiTampil[$a->id]['terendah'] }}</textarea>
                        @endif
                        @if ($akhir[$a->id]->status === 'final')
                          <div style="font-size:.85rem">{{ $deskripsiTampil[$a->id]['terendah'] ?? '-' }}</div>
                        @endif
                      </td>
                      <td>
                        @if ($akhir[$a->id]->status !== 'final')
                          <button type="submit" class="btn btn-outline-secondary btn-sm" form="form-reset-{{ $a->id }}" title="Kembalikan deskripsi ke susunan otomatis"><i class="ri ri-refresh-line"></i></button>
                        @endif
                      </td>
                    </tr>
                  @endif
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary mt-3" @if (($sudahFinalisasi ?? false) || ($semuaTerkirimHitung ?? false)) disabled @endif>Simpan Pengaturan Deskripsi</button>
        </form>

        @foreach ($anggota as $a)
          @if (isset($akhir[$a->id]) && $akhir[$a->id]->status !== 'final')
            <form class="form-konfirmasi-ajax" method="POST" id="form-reset-{{ $a->id }}" action="{{ route('rapor.nilai.deskripsi.reset', $pengampu->id) }}" data-judul="Reset Deskripsi" data-pesan="Reset deskripsi siswa ini ke susunan otomatis?" data-tombol="Ya, Reset" data-bahaya="1">
              @csrf
              <input type="hidden" name="anggota_id" value="{{ $a->id }}">
            </form>
          @endif
        @endforeach

        <hr>
        @php($adaFinal = collect($akhir)->contains(fn ($x) => $x && $x->status === 'final'))
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
          <p class="text-muted mb-0" style="max-width:38rem">
            Tombol <strong>Kirim</strong> mengunci salinan nilai rapor pengampu ini: semua nilai berstatus
            Draf menjadi terkirim dan terkunci, tidak dapat diubah lagi. Kirim akan ditolak selama masih ada penilaian
            sumatif atau sumatif akhir yang kosong. Selama rombel belum difinalisasi wali kelas,
            kirim masih dapat dibatalkan dengan tombol <strong>Batalkan Kirim</strong>; sesudah finalisasi,
            pembukaan kunci hanya lewat admin/operator di halaman Rapor Kelas.
          </p>
          <div class="d-flex flex-wrap gap-2">
            @if ($adaFinal && !$sudahFinalisasi)
              <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.nilai.batal_kirim', $pengampu->id) }}" data-judul="Batalkan Kirim" data-pesan="Batalkan kirim pengampu ini? Nilai yang sudah dikirim kembali menjadi Draf dan dapat diubah lagi." data-tombol="Ya, Batalkan" data-bahaya="1">
                @csrf
                <button type="submit" class="btn btn-outline-warning"><i class="ri ri-arrow-go-back-line me-1"></i>Batalkan Kirim</button>
              </form>
            @endif
            <form class="form-konfirmasi-ajax" method="POST" action="{{ route('rapor.nilai.kirim', $pengampu->id) }}" data-judul="Kirim Nilai Rapor" data-pesan="Kirim dan kunci nilai rapor pengampu ini? Nilai berstatus Draf akan menjadi terkirim dan terkunci, tidak dapat diubah lagi." data-tombol="Ya, Kirim & Kunci">
              @csrf
              <button type="submit" class="btn btn-warning" @if (($sudahFinalisasi ?? false) || ($semuaTerkirimHitung ?? false)) disabled @endif><i class="ri ri-send-plane-line me-1"></i>Kirim &amp; Kunci Nilai</button>
            </form>
          </div>
        </div>
        @if (($semuaTerkirimHitung ?? false) && !$sudahFinalisasi)
          <p class="text-warning small mt-2 mb-0">Semua nilai rapor pengampu ini sudah dikirim — tombol Kirim nonaktif karena tidak ada nilai draf yang tersisa. Gunakan Batalkan Kirim bila perlu mengubah nilai.</p>
        @endif
        @if ($adaFinal && $sudahFinalisasi)
          <p class="text-muted small mt-2 mb-0">Rombel ini sudah difinalisasi wali kelas — kirim tidak dapat dibatalkan lagi dari halaman ini.</p>
        @endif
      @endif
    </div>
  </div>

@endsection
