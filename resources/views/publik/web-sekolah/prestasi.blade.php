@extends('publik.web-sekolah.layout')

@section('title', 'Siswa Berprestasi — ' . $namaSekolah)
@section('meta_description', 'Apresiasi capaian belajar siswa berprestasi ' . $namaSekolah . ' per semester.')

@section('page-style')
  <style>
    .ws-prestasi-semester{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:34px}
    .ws-prestasi-semester a{padding:9px 18px;border-radius:999px;border:1px solid var(--line);background:var(--card);color:var(--text);font-weight:700;font-size:.9rem}
    .ws-prestasi-semester a.aktif{background:var(--primary);border-color:var(--primary);color:#fff}
    .ws-prestasi-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:22px}
    @media(max-width:1000px){.ws-prestasi-grid{grid-template-columns:repeat(2,1fr)}}
    @media(max-width:640px){.ws-prestasi-grid{grid-template-columns:1fr}}
    .ws-prestasi-kartu{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:24px;box-shadow:var(--shadow-sm)}
    .ws-prestasi-kartu h3{color:var(--ink);font-size:1.08rem;margin-bottom:16px}
    .ws-prestasi-baris{display:flex;align-items:center;gap:14px;padding:12px 0;border-top:1px solid var(--line)}
    .ws-prestasi-baris:first-of-type{border-top:0;padding-top:0}
    .ws-prestasi-nomor{flex:none;width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;color:#231a02;background:linear-gradient(135deg,#f6c453,var(--accent))}
    .ws-prestasi-nama{font-weight:800;color:var(--ink);line-height:1.35}
    .ws-prestasi-rinci{color:var(--muted);font-size:.88rem}
    .ws-prestasi-jumlah{margin-left:auto;text-align:right;flex:none}
    .ws-prestasi-jumlah strong{display:block;color:var(--ink);font-size:1.05rem;line-height:1.2}
    .ws-prestasi-jumlah span{color:var(--muted);font-size:.78rem;font-weight:600}
  </style>
@endsection

@section('content')
  <header class="ws-pagehead">
    <div class="ws-hero-glow"></div>
    <div class="ws-container">
      <div class="ws-pagehead-in">
        @isset($web)
          <nav class="ws-crumb">
            <a href="{{ route('web-sekolah.tampil', $web->slug) }}">Beranda</a>
            <span aria-hidden="true">/</span>
            <span>Siswa Berprestasi</span>
          </nav>
        @endisset
        <h1>Daftar Siswa Berprestasi</h1>
        <p>Apresiasi capaian belajar tiga siswa teratas tiap kelas di {{ $namaSekolah }}@if ($semesterPrestasi) pada Semester {{ $semesterPrestasi->semester }} Tahun Pelajaran {{ $semesterPrestasi->tahun_pelajaran }}@endif.</p>
      </div>
    </div>
  </header>

  <section class="ws-section" style="padding-top:64px">
    <div class="ws-container">
      @if ($daftarSemester->count() > 1)
        <nav class="ws-prestasi-semester" aria-label="Pilih semester">
          @foreach ($daftarSemester as $s)
            <a href="?semester_id={{ $s->id }}" class="{{ $semesterPrestasi && $s->id === $semesterPrestasi->id ? 'aktif' : '' }}">Semester {{ $s->semester }} {{ $s->tahun_pelajaran }}</a>
          @endforeach
        </nav>
      @endif

      @if ($prestasiRombel->isEmpty())
        <div class="ws-empty">Daftar siswa berprestasi semester ini belum diterbitkan.</div>
      @else
        <div class="ws-prestasi-grid">
          @foreach ($prestasiRombel as $kelompok)
            <article class="ws-prestasi-kartu" data-reveal>
              <h3>{{ $kelompok['rombel']->nama_rombel }}</h3>
              @foreach ($kelompok['teratas'] as $r)
                <div class="ws-prestasi-baris">
                  <span class="ws-prestasi-nomor">{{ $loop->iteration }}</span>
                  <span>
                    <span class="ws-prestasi-nama">{{ $r['anggota']->siswa?->nama_siswa ?? '-' }}</span>
                    <span class="ws-prestasi-rinci" style="display:block">Peringkat ke-{{ $loop->iteration }} &middot; {{ $kelompok['rombel']->nama_rombel }}</span>
                  </span>
                  <span class="ws-prestasi-jumlah">
                    <strong>{{ $formatJumlah($r['jumlah']) }}</strong>
                    <span>Jumlah Nilai</span>
                  </span>
                </div>
              @endforeach
            </article>
          @endforeach
        </div>
      @endif
    </div>
  </section>
@endsection
