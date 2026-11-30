@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Ekskul')

@section('content')

  @if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif

  <div class="mb-3">
    <a href="{{ route('rapor.ekskul.nilai') }}" class="btn btn-outline-secondary btn-sm"><i class="ri ri-arrow-left-line me-1"></i>Kembali ke Daftar Kelas Binaan</a>
  </div>

  <div class="alert alert-info">
    Anda sedang menginput <strong>Nilai Ekskul</strong> untuk kelas
    <strong>{{ $kelas->nama }}</strong>.
    Pilih predikat dan tulis keterangan tiap peserta; keterangan inilah yang tercetak di rapor.
    Kosongkan keduanya untuk menghapus nilai siswa. Dropdown <strong>Terapkan</strong> di kepala
    kolom Predikat mengisi predikat semua baris sekaligus.
  </div>

  <div class="card">
    <div class="card-header"><h5 class="card-title mb-0">Input Nilai Ekskul</h5></div>
    <div class="card-body">
      @if ($peserta->isEmpty())
        <p class="text-muted mb-0">Kelas ini belum punya peserta. Peserta diatur operator lewat menu Kelas Ekskul.</p>
      @endif
      @if ($peserta->isNotEmpty())
        <form method="POST" action="{{ route('rapor.ekskul.nilai.simpan', $kelas->id) }}">
          @csrf
          <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th style="width:3rem">No</th>
                  <th style="min-width:12rem">Siswa</th>
                  <th style="min-width:11rem">
                    <div>Predikat</div>
                    <select class="form-select form-select-sm mt-1" id="terapkan-predikat" title="Terapkan predikat ke semua baris">
                      <option value="">Terapkan ▾</option>
                      @foreach ($predikatList as $kode => $label)
                        <option value="{{ $kode }}">{{ $label }} semua</option>
                      @endforeach
                      <option value="__kosong">Kosongkan semua</option>
                    </select>
                  </th>
                  <th style="min-width:22rem">
                    <div>Keterangan (tampil di rapor)</div>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-1" id="generate-semua-keterangan"
                      title="Isi otomatis keterangan yang masih kosong untuk baris yang predikatnya sudah dipilih">Generate Semua</button>
                  </th>
                </tr>
              </thead>
              <tbody>
                @foreach ($peserta as $a)
                  <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $a->siswa?->nama_siswa ?? '-' }}</td>
                    <td>
                      <select class="form-select form-select-sm predikat-baris" name="predikat[{{ $a->id }}]">
                        <option value="">—</option>
                        @foreach ($predikatList as $kode => $label)
                          <option value="{{ $kode }}" @if (($nilai[$a->id]->predikat ?? '') === $kode) selected @endif>{{ $label }}</option>
                        @endforeach
                      </select>
                    </td>
                    <td>
                      <textarea class="form-control form-control-sm" rows="2" name="keterangan[{{ $a->id }}]" placeholder="mis. Aktif mengikuti kegiatan Pramuka dengan keterampilan yang baik dalam PBB, semaphore, dan hasta karya pada semester ini.">{{ $nilai[$a->id]->keterangan ?? '' }}</textarea>
                      <button type="button" class="btn btn-sm btn-outline-secondary mt-1 generate-keterangan" data-anggota="{{ $a->id }}"
                        title="Susun keterangan otomatis dari predikat baris ini">Generate</button>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <button type="submit" class="btn btn-primary">Simpan Nilai</button>
        </form>
      @endif
    </div>
  </div>

  <script>
    (function () {
      var pemilih = document.getElementById('terapkan-predikat');
      if (!pemilih) return;
      pemilih.addEventListener('change', function () {
        if (pemilih.value === '') return;
        var isi = pemilih.value === '__kosong' ? '' : pemilih.value;
        document.querySelectorAll('.predikat-baris').forEach(function (sel) { sel.value = isi; });
        pemilih.value = '';
      });
    })();
  </script>

  <script>
    (function () {
      // Generate keterangan ekskul otomatis dari predikat baris.
      var namaEkskul = @json($kelas->nama);
      var templateKeterangan = {
        'SB': 'Sangat aktif mengikuti kegiatan ' + namaEkskul + ' dan menunjukkan keterampilan yang sangat baik pada semester ini.',
        'B': 'Aktif mengikuti kegiatan ' + namaEkskul + ' dengan keterampilan yang baik pada semester ini.',
        'C': 'Cukup aktif mengikuti kegiatan ' + namaEkskul + ' pada semester ini dan keterampilannya masih perlu ditingkatkan.',
        'K': 'Kurang aktif mengikuti kegiatan ' + namaEkskul + ' pada semester ini dan perlu bimbingan lebih lanjut agar keterampilannya meningkat.'
      };

      function susunKeterangan(anggotaId) {
        var sel = document.querySelector('select[name="predikat[' + anggotaId + ']"]');
        var teks = document.querySelector('textarea[name="keterangan[' + anggotaId + ']"]');
        if (!sel || !teks) return 'lewat';
        var tpl = templateKeterangan[sel.value];
        if (!tpl) return 'tanpa-predikat';
        if (teks.value.trim() !== '' && teks.value.trim() !== tpl) return 'sudah-terisi';
        teks.value = tpl;
        return 'terisi';
      }

      document.querySelectorAll('.generate-keterangan').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var id = btn.dataset.anggota;
          var teks = document.querySelector('textarea[name="keterangan[' + id + ']"]');
          var sel = document.querySelector('select[name="predikat[' + id + ']"]');
          if (!templateKeterangan[sel.value]) {
            alert('Pilih predikat baris ini dulu, lalu klik Generate.');
            return;
          }
          if (teks.value.trim() !== '' && !confirm('Keterangan baris ini sudah terisi. Timpa dengan hasil generate?')) return;
          teks.value = templateKeterangan[sel.value];
        });
      });

      var btnSemua = document.getElementById('generate-semua-keterangan');
      if (btnSemua) {
        btnSemua.addEventListener('click', function () {
          var terisi = 0;
          document.querySelectorAll('.generate-keterangan').forEach(function (btn) {
            if (susunKeterangan(btn.dataset.anggota) === 'terisi') terisi++;
          });
          alert(terisi > 0
            ? terisi + ' keterangan berhasil di-generate. Periksa dan sesuaikan bila perlu, lalu klik Simpan Nilai.'
            : 'Tidak ada yang di-generate: keterangan hanya dibuat untuk baris yang predikatnya sudah dipilih dan keterangannya masih kosong.');
        });
      }
    })();
  </script>

@endsection
