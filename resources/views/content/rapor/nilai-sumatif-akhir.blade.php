@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Sumatif Akhir')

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


  <style>
    /* Kisi melekat (Gelombang tampilan 1): kepala tabel serta
       kolom No & Nama tetap terlihat saat kisi digulir. */
    .kisi-scroll { overflow-x: auto; }
    .kisi-scroll thead th { position: sticky; top: 0; z-index: 3; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-no { position: sticky; left: 0; z-index: 2; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-nama { position: sticky; left: 3rem; z-index: 2; background-color: var(--bs-body-bg); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .kisi-scroll thead .kolom-no, .kisi-scroll thead .kolom-nama { z-index: 4; }
  </style>

  {{-- Tombol kembali di atas, sebelah kiri keterangan halaman
       (perintah pemilik 2026-12-09); keterangan dipersingkat. --}}
  <div class="d-flex align-items-center gap-3 mb-4">
    <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="ri ri-arrow-left-line me-1"></i>Kembali</a>
    <div class="alert alert-info mb-0 flex-grow-1">
      <strong>Nilai Sumatif Akhir</strong> {{ $pengampu->namaMapelTampil() }} kelas {{ $pengampu->rombel?->nama_rombel }}
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        Input Nilai Sumatif Akhir — {{ $pengampu->namaMapelTampil() }} — {{ $pengampu->rombel?->nama_rombel }}
      </h5>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Satu nilai Sumatif Akhir Semester (SAS) per siswa. Nilai ini digabung rata dengan rata-rata
        sumatif menjadi nilai rapor. Kosongkan sel untuk menghapus nilainya.
      </p>
    </div>
  </div>

  <form method="POST" id="form-kisi-ajax" action="{{ route('rapor.nilai.sumatif_akhir.simpan', $pengampu->id) }}">
    @csrf
    <div class="card mb-4">
      <div class="card-body">
        @if ($sudahFinalisasi ?? false)
            <div class="alert alert-danger">Rombel ini sudah <strong>difinalisasi</strong> wali kelas — kisi ini terkunci dan tidak dapat diubah. Minta wali kelas/Admin membuka kunci finalisasi di halaman Rapor Kelas bila memang perlu mengubah nilai.</div>
          @endif
          @php($jmlFinal = collect($akhir)->where('status', 'final')->count())
        @if ($jmlFinal > 0)
          <div class="alert alert-warning py-2">
            @if ($jmlFinal >= $anggota->count())
              Seluruh nilai rapor pengampu ini sudah <strong>dikirim</strong> dan terkunci — tidak ada sel yang bisa diubah. Untuk mengubahnya, batalkan kirim di halaman Pratinjau (bagian Kirim Nilai Rapor) (selama rombel belum difinalisasi wali kelas).
            @else
              {{ $jmlFinal }} siswa nilai rapornya sudah <strong>dikirim</strong> — selnya terkunci dan tidak bisa diubah. Untuk mengubahnya, batalkan kirim di halaman Pratinjau (bagian Kirim Nilai Rapor) (selama rombel belum difinalisasi wali kelas).
            @endif
          </div>
        @endif
        <div class="d-flex align-items-center mb-3">
          <button type="submit" class="btn btn-primary btn-simpan-kisi @if ($jmlFinal >= $anggota->count() || ($sudahFinalisasi ?? false)) d-none @endif">Simpan Nilai Sumatif Akhir</button>
          <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
        </div>
        <div class="table-responsive kisi-scroll">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th class="kolom-no" style="width:3rem">No</th>
                <th class="kolom-nama">Nama</th>
                <th style="width:12rem">Nilai Sumatif Akhir</th>
                <th class="text-end" style="width:7rem">Nilai Rapor</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($anggota as $a)
                @php($bedaAgama = isset($blokirAgama[$a->id]))
                @php($sudahFinal = ($akhir[$a->id]->status ?? null) === 'final')
                <tr @if ($bedaAgama) class="table-secondary" @endif>
                  <td class="kolom-no">{{ $loop->iteration }}</td>
                  <td class="kolom-nama">
                    {{ $a->siswa?->nama_siswa ?? '-' }}
                    @if ($bedaAgama)
                      <span class="badge bg-secondary d-block mt-1" style="white-space:normal">Agama: {{ $blokirAgama[$a->id] }} — tidak diisi di mapel ini</span>
                    @endif
                    @if ($sudahFinal)
                      <span class="badge bg-label-success d-block mt-1" style="white-space:normal">Nilai Rapor Dikirim — terkunci</span>
                    @endif
                  </td>
                  <td>
                    <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                      name="sumatif_akhir[{{ $a->id }}]" value="{{ $nilai[$a->id]['SA'] ?? '' }}" @if ($bedaAgama) disabled @endif @if ($sudahFinal) readonly @endif @if (($sudahFinalisasi ?? false)) disabled @endif>
                  </td>
                  <td class="text-end fw-semibold" data-na-untuk="{{ $a->id }}">{{ isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null ? (int) round((float) $akhir[$a->id]->nilai_akhir) : '–' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        @if (!empty($blokirAgama))
          <div class="alert alert-info py-2 mt-3">Baris kelabu adalah siswa yang agamanya berbeda dengan mapel ini — selnya dikunci supaya tidak salah isi. Bila agama siswa itu yang keliru, perbaiki dulu data agamanya di menu Siswa.</div>
        @endif
        <button type="submit" class="btn btn-primary btn-simpan-kisi mt-3 @if ($jmlFinal >= $anggota->count() || ($sudahFinalisasi ?? false)) d-none @endif">Simpan Nilai Sumatif Akhir</button>
        <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
      </div>
    </div>
  </form>

  <script>
    // Simpan kisi TANPA muat ulang halaman (Optimalisasi A):
    // posisi dan fokus guru tidak hilang setiap kali menyimpan.
    // Bila jalur cepat ini gagal, formulir dikirim cara biasa.
    document.addEventListener('DOMContentLoaded', function () {
      var form = document.getElementById('form-kisi-ajax');
      if (!form) return;
      var btns = form.querySelectorAll('.btn-simpan-kisi');
      var statusEls = form.querySelectorAll('.status-simpan-kisi');
      function setStatus(t) { statusEls.forEach(function (s) { s.textContent = t; }); }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        btns.forEach(function (b) { b.disabled = true; });
        statusEls.forEach(function (s) { s.classList.remove('text-warning', 'fw-semibold'); });
        setStatus('Menyimpan…');
        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
          if (!r.ok) throw new Error('gagal');
          return r.json();
        }).then(function (j) {
          statusEls.forEach(function (s) { s.classList.toggle('text-warning', !!j.peringatan); s.classList.toggle('fw-semibold', !!j.peringatan); });
          setStatus((j.peringatan ? '⚠ ' : '✓ ') + (j.pesan || 'Tersimpan.'));
          if (j.na) {
            Object.keys(j.na).forEach(function (id) {
              var sel = form.querySelector('[data-na-untuk="' + id + '"]');
              if (sel) sel.textContent = (j.na[id] === null || j.na[id] === undefined) ? '–' : Math.round(parseFloat(j.na[id]));
            });
          }
          btns.forEach(function (b) { b.disabled = false; });
        }).catch(function () {
          form.submit();
        });
      });

      // Tombol panah = pindah kotak isian, BUKAN menaikkan /
      // menurunkan angka: atas/bawah pindah baris pada kolom
      // yang sama, kiri/kanan pindah kolom pada baris yang
      // sama; kotak yang nonaktif (FINAL / beda agama) dilewati.
      form.addEventListener('keydown', function (e) {
        if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].indexOf(e.key) === -1) return;
        var inp = e.target;
        if (!inp || inp.tagName !== 'INPUT') return;
        e.preventDefault();
        var td = inp.closest('td');
        var tr = inp.closest('tr');
        var tbody = tr ? tr.closest('tbody') : null;
        if (!td || !tr || !tbody) return;
        var dr = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
        var dc = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        var r = Array.prototype.indexOf.call(tbody.rows, tr) + dr;
        var c = Array.prototype.indexOf.call(tr.cells, td) + dc;
        while (tbody.rows[r] && tbody.rows[r].cells[c]) {
          var tujuan = tbody.rows[r].cells[c].querySelector('input');
          if (tujuan && !tujuan.disabled && !tujuan.readOnly) { tujuan.focus(); tujuan.select(); return; }
          r += dr;
          c += dc;
        }
      });
    });
  </script>

@endsection
