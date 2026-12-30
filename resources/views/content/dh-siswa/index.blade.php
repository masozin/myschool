@extends('layouts/layoutMaster')

@section('title', 'Daftar Hadir Siswa')

@section('content')

  <div class="card">
    <div class="card-body">
      <h4 class="mb-1">Cetak Daftar Hadir Siswa</h4>
      <p class="text-muted mb-4">Pilih kelas dan bulan, lalu unduh lembar daftar hadir dalam format PDF (form kosong untuk
        diisi manual oleh guru). Hari libur mingguan mengikuti Profil Sekolah. Pilihan Semua Bulan mengunduh lembar
        semua bulan semester ini dalam satu PDF.</p>

      @if ($pesanKosong)
        <div class="alert alert-warning mb-4" role="alert">{{ $pesanKosong }}</div>
      @endif

      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label for="pilih-rombel" class="form-label">Kelas</label>
          <select id="pilih-rombel" class="form-select">
            <option value="">-- Pilih Kelas --</option>
            @foreach ($rombelList as $rombel)
              <option value="{{ $rombel->id }}" data-tahun-pelajaran="{{ $rombel->semester->tahun_pelajaran ?? '' }}"
                data-semester="{{ $rombel->semester->semester ?? '' }}"
                @selected($rombel->id === $rombelTerpilihId)>
                {{ $rombel->nama_rombel }}
                @if ($rombel->semester)
                  ({{ $rombel->semester->tahun_pelajaran }} - {{ $rombel->semester->semester }})
                @endif
              </option>
            @endforeach
          </select>
        </div>

        <div class="col-12 col-md-6">
          <label for="pilih-bulan" class="form-label">Bulan</label>
          <select id="pilih-bulan" class="form-select" disabled>
            <option value="">-- Pilih Kelas dulu --</option>
          </select>
        </div>
      </div>

      <button id="btn-download-daftar-hadir" type="button" class="btn btn-primary mt-4" disabled>
        <i class="ri ri-file-pdf-2-line me-1"></i> Download PDF
      </button>
      <button id="btn-download-cover" type="button" class="btn btn-outline-primary mt-4 ms-2" disabled>
        <i class="ri ri-book-open-line me-1"></i> Download Cover
      </button>
    </div>
  </div>

@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September',
        'Oktober', 'November', 'Desember'
      ];

      const pilihRombel = document.getElementById('pilih-rombel');
      const pilihBulan = document.getElementById('pilih-bulan');
      const btnDownload = document.getElementById('btn-download-daftar-hadir');
      const btnCover = document.getElementById('btn-download-cover');

      pilihRombel.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        const tahunPelajaran = opt.dataset.tahunPelajaran;
        const semester = opt.dataset.semester;

        pilihBulan.innerHTML = '<option value="">-- Pilih Bulan --</option>';
        pilihBulan.disabled = true;
        btnDownload.disabled = true;
        btnCover.disabled = !this.value;

        if (!tahunPelajaran || !semester) return;

        const [tahunAwal, tahunAkhir] = tahunPelajaran.split('/').map(Number);
        const daftarBulan = semester.toLowerCase() === 'ganjil' ? [7, 8, 9, 10, 11, 12].map(b => ({
          bulan: b,
          tahun: tahunAwal
        })) : [1, 2, 3, 4, 5, 6].map(b => ({
          bulan: b,
          tahun: tahunAkhir
        }));

        const semua = document.createElement('option');
        semua.value = 'semua';
        semua.textContent = 'Semua Bulan';
        pilihBulan.appendChild(semua);

        daftarBulan.forEach(b => {
          const o = document.createElement('option');
          o.value = `${b.bulan}-${b.tahun}`;
          o.textContent = `${NAMA_BULAN[b.bulan - 1]} ${b.tahun}`;
          pilihBulan.appendChild(o);
        });

        pilihBulan.disabled = false;

        // Bulan berjalan langsung terpilih bila termasuk
        // bulan semester kelas ini.
        const sekarang = new Date();
        const nilaiBulanIni = `${sekarang.getMonth() + 1}-${sekarang.getFullYear()}`;
        if (Array.from(pilihBulan.options).some(o => o.value === nilaiBulanIni)) {
          pilihBulan.value = nilaiBulanIni;
          btnDownload.disabled = false;
        }
      });

      // Kelas pertama sudah terpilih dari server: jalankan
      // pengisian bulan sekali saat halaman dibuka.
      if (pilihRombel.value) {
        pilihRombel.dispatchEvent(new Event('change'));
      }

      pilihBulan.addEventListener('change', function() {
        btnDownload.disabled = !this.value;
      });

      btnDownload.addEventListener('click', function() {
        const params = new URLSearchParams({
          rombel_id: pilihRombel.value,
        });

        if (pilihBulan.value === 'semua') {
          params.set('bulan', 'semua');
        } else {
          const [bulan, tahun] = pilihBulan.value.split('-');
          params.set('bulan', bulan);
          params.set('tahun', tahun);
        }

        window.location.href = `/dh-siswa/cetak?${params.toString()}`;
      });

      btnCover.addEventListener('click', function() {
        window.location.href = `/dh-siswa/cover?rombel_id=${pilihRombel.value}`;
      });
    });
  </script>
@endsection
