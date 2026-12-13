@extends('layouts/layoutMaster')

@section('title', 'Input Nilai Sumatif')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/notyf/notyf.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/notyf/notyf.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  @include('content.rapor.partials.konfirmasi-ajax')
  @include('content.rapor.partials.simpan-ajax')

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


  <style>
    /* Kisi melekat (Gelombang tampilan 1): kepala tabel serta
       kolom No & Nama tetap terlihat saat kisi digulir. */
    .kisi-scroll { overflow-x: auto; }
    .kisi-scroll thead th { position: sticky; top: 0; z-index: 3; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-no { position: sticky; left: 0; z-index: 2; background-color: var(--bs-body-bg); }
    .kisi-scroll .kolom-nama { position: sticky; left: 3rem; z-index: 2; background-color: var(--bs-body-bg); box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .25); }
    .kisi-scroll thead .kolom-no, .kisi-scroll thead .kolom-nama { z-index: 4; }
    /* Dropdown tingkat capaian di bawah isian nilai: redup
       saat mengikuti hitungan otomatis; berwarna tebal sesuai
       tingkatnya saat guru menandai manual. Ikon reset hanya
       tampil pada sel manual. */
    .select-tanda { color: var(--bs-secondary-color); }
    .select-tanda.tanda-manual-peningkatan { color: var(--bs-danger); border-color: var(--bs-danger); font-weight: 600; }
    .select-tanda.tanda-manual-cukup { color: #997404; border-color: var(--bs-warning); font-weight: 600; }
    .select-tanda.tanda-manual-baik { color: var(--bs-primary); border-color: var(--bs-primary); font-weight: 600; }
    .select-tanda.tanda-manual-sangat_baik { color: var(--bs-success); border-color: var(--bs-success); font-weight: 600; }
    .select-tanda.tanda-manual-istimewa { color: #6f42c1; border-color: #6f42c1; font-weight: 600; }
    .btn-reset-tanda { line-height: 1; padding: .25rem .35rem; }
    /* Pemilih Target Capaian di modal penilaian: teks target
       panjang membungkus beberapa baris, tidak terpotong
       satu baris (tangkapan layar pemilik 2026-12-13). */
    .select-target-capaian + .select2-container { width: 100% !important; }
    .select-target-capaian + .select2-container .select2-selection--single {
      height: auto; min-height: calc(1.5em + .75rem + 2px);
      display: flex; align-items: center; padding-top: .375rem; padding-bottom: .375rem;
    }
    .select-target-capaian + .select2-container .select2-selection__rendered {
      white-space: normal; overflow-wrap: anywhere; line-height: 1.4;
      padding-left: .75rem; padding-right: 2rem;
    }
    .select-target-capaian + .select2-container .select2-selection__arrow { top: 50%; transform: translateY(-50%); }
    .select-target-capaian + .select2-container .select2-results__option {
      white-space: normal; overflow-wrap: anywhere; line-height: 1.4;
    }
  </style>

  {{-- Tombol kembali di atas, sebelah kiri keterangan halaman
       (perintah pemilik 2026-12-09); keterangan dipersingkat. --}}
  <div class="d-flex align-items-center gap-3 mb-4">
    <a href="{{ route('rapor.nilai.grid', $pengampu->id) }}" class="btn btn-outline-secondary btn-sm text-nowrap"><i class="ri ri-arrow-left-line me-1"></i>Kembali</a>
    <div class="alert alert-info mb-0 flex-grow-1">
      <strong>Nilai Sumatif</strong> {{ $pengampu->namaMapelTampil() }} kelas {{ $pengampu->rombel?->nama_rombel }}
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">
        Input Nilai Sumatif — {{ $pengampu->namaMapelTampil() }} — {{ $pengampu->rombel?->nama_rombel }}
      </h5>
      <div class="d-flex gap-2">
        @php($semuaFinal = $anggota->isNotEmpty() && collect($akhir)->where('status', 'final')->count() >= $anggota->count())
        <button type="button" class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#modal-kelola-target"><i class="ri ri-focus-2-line me-1"></i>Target Capaian</button>
        <a href="{{ route('rapor.nilai.impor', $pengampu->id) }}" class="btn btn-outline-primary btn-sm @if ($semuaFinal || ($sudahFinalisasi ?? false)) disabled @endif" @if ($semuaFinal || ($sudahFinalisasi ?? false)) aria-disabled="true" tabindex="-1" @endif>Impor Nilai</a>
        @php($adaFinal = collect($akhir)->where('status', 'final')->isNotEmpty())
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-penilaian" @if ($adaFinal || ($sudahFinalisasi ?? false)) disabled @endif>Tambah Penilaian</button>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted mb-0">
        Setiap kolom adalah satu <strong>penilaian</strong> (satu target capaian, dengan batas dan bobotnya sendiri).
        Tekan <strong>Tambah Penilaian</strong> untuk menambah kolom. Nilai akhir di kolom paling kanan
        ter-update otomatis setiap kali Anda menyimpan.
        Di bawah tiap isian nilai ada pilihan <strong>tingkat capaian</strong> (Perlu Peningkatan / Cukup / Baik /
        Sangat Baik / Istimewa) sebagai bahan deskripsi rapor: isinya dihitung otomatis dari posisi nilai
        terhadap batas penilaian itu, tetapi dapat Anda ubah manual — tanda manual Anda yang dipakai
        menyusun deskripsi dan tampil berwarna.
        Ikon <i class="ri ri-restart-line"></i> di sampingnya mengembalikan sel itu ke otomatis.
      </p>
      @if ($penilaians->isEmpty())
        <div class="alert alert-warning mt-3 mb-0">Belum ada penilaian. Tekan Tambah Penilaian untuk membuat yang pertama.</div>
      @endif
      @if ($adaFinal)
        <div class="alert alert-info mt-3 mb-0 py-2">Struktur penilaian dikunci karena pengampu ini sudah dikirim (nilai rapornya sudah dikirim): tambah, ubah, dan hapus penilaian tidak bisa dilakukan. Batalkan kirim dulu di halaman Pratinjau (bagian Kirim Nilai Rapor) bila perlu mengubahnya.</div>
      @endif
    </div>
  </div>

  @if ($penilaians->isNotEmpty())
    <form method="POST" id="form-kisi-ajax" action="{{ route('rapor.nilai.sumatif.simpan', $pengampu->id) }}">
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
            <button type="submit" class="btn btn-primary btn-simpan-kisi @if ($jmlFinal >= $anggota->count() || ($sudahFinalisasi ?? false)) d-none @endif">Simpan Nilai Sumatif</button>
            <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
            <button type="button" id="btn-reset-semua-tanda" class="btn btn-outline-secondary btn-sm ms-auto @if (empty($tandaMap) || $jmlFinal >= $anggota->count() || ($sudahFinalisasi ?? false)) d-none @endif">
              <i class="ri ri-restart-line me-1"></i>Reset Semua Tanda Manual
            </button>
          </div>
          <div class="table-responsive kisi-scroll">
            <table class="table table-sm table-bordered align-middle">
              <thead>
                <tr>
                  <th class="kolom-no" style="width:3rem">No</th>
                  <th class="kolom-nama" style="min-width:13rem">Nama</th>
                  @foreach ($penilaians as $p)
                    <th style="min-width:11rem" title="{{ $p->target_teks }}">
                      <div>{{ $p->target?->kode ?: 'Penilaian ' . $loop->iteration }}</div>
                      <div class="fw-normal text-muted" style="font-size:.75rem">
                        Batas: {{ $p->batas !== null ? rtrim(rtrim(number_format((float) $p->batas, 2, '.', ''), '0'), '.') : '-' }}
                        · Bobot: {{ rtrim(rtrim(number_format((float) $p->bobot, 2, '.', ''), '0'), '.') }}
                      </div>
                      <div class="mt-1 d-flex gap-1">
                        <button type="button" class="btn btn-icon btn-outline-primary btn-sm btn-ubah-penilaian" title="Ubah penilaian" @if ($adaFinal || ($sudahFinalisasi ?? false)) disabled @endif
                          data-id="{{ $p->id }}" data-target="{{ $p->target_id ?? '' }}"
                          data-batas="{{ $p->batas ?? '' }}" data-bobot="{{ $p->bobot }}"><i class="ri ri-pencil-line"></i></button>
                        <button type="submit" class="btn btn-icon btn-outline-danger btn-sm" title="Hapus penilaian" @if ($adaFinal || ($sudahFinalisasi ?? false)) disabled @endif
                          form="form-hapus-penilaian-{{ $p->id }}"><i class="ri ri-delete-bin-line"></i></button>
                      </div>
                    </th>
                  @endforeach
                  <th class="text-end" style="min-width:6.5rem">Nilai Rapor</th>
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
                    @foreach ($penilaians as $p)
                      @php($nilaiSel = $nilai[$a->id]['P'][$p->id] ?? null)
                      @php($tandaSel = $tandaMap[$a->id][$p->id] ?? null)
                      @php($autoSel = $otomatisMap[$a->id][$p->id] ?? '')
                      @php($tampilSel = $tandaSel ?? $autoSel)
                      @php($selTerkunci = $bedaAgama || $sudahFinal || ($sudahFinalisasi ?? false))
                      <td>
                        <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm"
                          name="nilai[{{ $a->id }}][{{ $p->id }}]"
                          value="{{ $nilaiSel ?? '' }}" @if ($bedaAgama) disabled @endif @if ($sudahFinal) readonly @endif @if (($sudahFinalisasi ?? false)) disabled @endif>
                        <div class="d-flex align-items-center gap-1 mt-1">
                          <select class="form-select form-select-sm select-tanda @if ($tandaSel) tanda-manual-{{ $tandaSel }} @endif"
                            data-anggota="{{ $a->id }}" data-penilaian="{{ $p->id }}" data-batas="{{ $p->batas ?? '' }}"
                            data-tanda="{{ $tandaSel ?? '' }}" data-otomatis="{{ $autoSel }}"
                            title="Tingkat capaian untuk deskripsi: dihitung dari nilai terhadap batas, dapat diubah manual"
                            @if ($selTerkunci) disabled @endif>
                            <option value="" @selected($tampilSel === '')>—</option>
                            <option value="peningkatan" @selected($tampilSel === 'peningkatan')>Perlu Peningkatan</option>
                            <option value="cukup" @selected($tampilSel === 'cukup')>Cukup</option>
                            <option value="baik" @selected($tampilSel === 'baik')>Baik</option>
                            <option value="sangat_baik" @selected($tampilSel === 'sangat_baik')>Sangat Baik</option>
                            <option value="istimewa" @selected($tampilSel === 'istimewa')>Istimewa</option>
                          </select>
                          <button type="button" class="btn btn-outline-secondary btn-reset-tanda @if (!$tandaSel) d-none @endif"
                            title="Hapus tanda manual sel ini (kembali ke otomatis)" @if ($selTerkunci) disabled @endif>
                            <i class="ri ri-restart-line"></i>
                          </button>
                        </div>
                      </td>
                    @endforeach
                    <td class="text-end fw-semibold" data-na-untuk="{{ $a->id }}">{{ isset($akhir[$a->id]) && $akhir[$a->id]->nilai_akhir !== null ? (int) round((float) $akhir[$a->id]->nilai_akhir) : '–' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          @if (!empty($blokirAgama))
            <div class="alert alert-info py-2 mt-3">Baris kelabu adalah siswa yang agamanya berbeda dengan mapel ini — selnya dikunci supaya tidak salah isi. Bila agama siswa itu yang keliru, perbaiki dulu data agamanya di menu Siswa.</div>
          @endif
          <button type="submit" class="btn btn-primary btn-simpan-kisi mt-3 @if ($jmlFinal >= $anggota->count() || ($sudahFinalisasi ?? false)) d-none @endif">Simpan Nilai Sumatif</button>
          <span class="status-simpan-kisi ms-2 small text-muted" role="status"></span>
        </div>
      </div>
    </form>

    @foreach ($penilaians as $p)
      <form class="form-konfirmasi-ajax" method="POST" id="form-hapus-penilaian-{{ $p->id }}" action="{{ route('rapor.nilai.penilaian.destroy', [$pengampu->id, $p->id]) }}" data-judul="Hapus Penilaian" data-pesan="Hapus penilaian ini beserta semua nilainya?" data-tombol="Ya, Hapus" data-bahaya="1">
        @csrf
        @method('DELETE')
      </form>
    @endforeach
  @endif

  @php($targetTerpakai = $penilaians->pluck('target_id')->filter()->map(fn ($v) => (int) $v)->values()->all())

  {{-- Modal tambah penilaian --}}
  <div class="modal fade" id="modal-tambah-penilaian" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <form method="POST" action="{{ route('rapor.nilai.penilaian.store', $pengampu->id) }}" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Tambah Penilaian Sumatif</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Target Capaian</label>
            <div class="d-flex flex-wrap gap-2 align-items-start">
              <div class="flex-grow-1" style="min-width:min(260px,100%)">
                <select name="target_id" id="penilaian-target" class="form-select select2 select-target-capaian" required>
                  <option value="">— pilih —</option>
                  @foreach ($targets as $t)
                    <option value="{{ $t->id }}" @disabled(in_array($t->id, $targetTerpakai))>{{ $t->kode ? $t->kode . ' — ' : '' }}{{ $t->teks }} @if (in_array($t->id, $targetTerpakai)) (sudah dipakai) @endif</option>
                  @endforeach
                </select>
              </div>
              <button type="button" class="btn btn-outline-primary text-nowrap" id="btn-tambah-target" title="Tambah target capaian baru ke bank Target Capaian mapel ini">
                <i class="icon-base ri ri-add-line me-1"></i>Target Baru
              </button>
            </div>
            <div class="form-text">Target belum ada di daftar? Tekan tombol Target Baru untuk menambahkannya ke bank Target Capaian mapel ini.</div>
          </div>
          <div class="row g-3">
            <div class="col-sm-6 d-flex flex-column">
              <label class="form-label">Batas Ketercapaian (wajib diisi)</label>
              <input type="number" name="batas" class="form-control" min="0" max="100" step="0.01" placeholder="mis. 70" required>
              <div class="form-text">Nilai di bawah batas ini ditulis "perlu penguatan" di deskripsi; nilai jauh di atas batas menjadi capaian terkuat.</div>
            </div>
            <div class="col-sm-6 d-flex flex-column">
              <label class="form-label">Bobot <i class="ri ri-information-line text-primary" role="button" tabindex="0" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" title="Apa itu Bobot?" data-bs-content="Bobot menentukan seberapa besar pengaruh penilaian ini terhadap rata-rata nilai sumatif siswa. Makin besar bobotnya, makin menentukan: penilaian berbobot 2 berpengaruh dua kali lipat dibanding bobot 1. Bila semua penilaian berbobot sama (1), rata-rata sumatif adalah rata-rata biasa. Isian ini wajib diisi; nilai bawaannya 1. Klik ikon ini sekali lagi atau klik di tempat lain untuk menutup penjelasan."></i></label>
              <input type="number" name="bobot" class="form-control" min="0.01" max="100" step="0.01" value="1" required>
              <div class="form-text">Penilaian berbobot lebih besar lebih menentukan rata-rata sumatif.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Penilaian</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Modal tambah target capaian cepat --}}
  <div class="modal fade" id="modal-tambah-target" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form id="form-tambah-target" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title">Tambah Target Capaian</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-danger py-2 d-none" id="target-cepat-galat"></div>
          <div class="mb-3">
            <label class="form-label">Kode Target (boleh kosong)</label>
            <input type="text" name="kode" id="target-cepat-kode" class="form-control" maxlength="20" placeholder="mis. KD.1">
          </div>
          <div class="mb-3">
            <label class="form-label">Teks Target</label>
            <textarea name="teks" id="target-cepat-teks" class="form-control" rows="2" maxlength="160" placeholder="memahami pesan dalam teks narasi" required></textarea>
            <div class="form-text text-end"><span id="target-cepat-hitung">0</span>/160 karakter</div>
            <div class="form-text">Target tersimpan ke bank Target Capaian mapel ini dan langsung terpilih untuk penilaian yang sedang ditambah. Tulis sebagai frasa: mulai huruf kecil, langsung kata kerja + isi, tanpa awalan "Peserta didik …" / "Siswa mampu …" dan tanpa titik di akhir — teks ini menjadi bahan kalimat deskripsi rapor.<br><strong>Satu target = satu TP, satu kalimat.</strong> Contoh benar: <em>mengonstruksi dan mengurai bangun ruang (kubus, balok, dan gabungannya)</em> — di rapor menjadi "Menunjukkan penguasaan yang baik dalam mengonstruksi dan mengurai bangun ruang (kubus, balok, dan gabungannya)." Jangan menempel gabungan banyak TP sekaligus (mis. seluruh TP satu semester); buat target terpisah untuk tiap TP. Bila terlanjur banyak kalimat, yang masuk deskripsi rapor hanya kalimat pertamanya.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="btn-simpan-target">Simpan Target</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Modal ubah penilaian --}}
  <div class="modal fade" id="modal-ubah-penilaian" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <form method="POST" id="form-ubah-penilaian" action="" class="modal-content form-simpan-ajax" data-muat-ulang="1">
        @csrf
        @method('PUT')
        <div class="modal-header">
          <h5 class="modal-title">Ubah Penilaian Sumatif</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Target Capaian</label>
            <select name="target_id" id="ubah-target" class="form-select select2 select-target-capaian" required>
              @foreach ($targets as $t)
                <option value="{{ $t->id }}">{{ $t->kode ? $t->kode . ' — ' : '' }}{{ $t->teks }} @if (in_array($t->id, $targetTerpakai)) (sudah dipakai) @endif</option>
              @endforeach
            </select>
          </div>
          <div class="row g-3">
            <div class="col-sm-6 d-flex flex-column">
              <label class="form-label">Batas Ketercapaian (wajib diisi)</label>
              <input type="number" name="batas" id="ubah-batas" class="form-control" min="0" max="100" step="0.01" required>
            </div>
            <div class="col-sm-6 d-flex flex-column">
              <label class="form-label">Bobot <i class="ri ri-information-line text-primary" role="button" tabindex="0" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" title="Apa itu Bobot?" data-bs-content="Bobot menentukan seberapa besar pengaruh penilaian ini terhadap rata-rata nilai sumatif siswa. Makin besar bobotnya, makin menentukan: penilaian berbobot 2 berpengaruh dua kali lipat dibanding bobot 1. Bila semua penilaian berbobot sama (1), rata-rata sumatif adalah rata-rata biasa. Isian ini wajib diisi; nilai bawaannya 1. Klik ikon ini sekali lagi atau klik di tempat lain untuk menutup penjelasan."></i></label>
              <input type="number" name="bobot" id="ubah-bobot" class="form-control" min="0.01" max="100" step="0.01" required>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>

  @php($targetTerkunci = ($sudahFinalisasi ?? false) || collect($akhir)->where('status', 'final')->isNotEmpty())
  @php($targetJsonAwal = $targets->map(fn ($t) => ['id' => (int) $t->id, 'kode' => $t->kode, 'teks' => $t->teks, 'terpakai' => in_array((int) $t->id, $targetTerpakai, true)])->values()->all())
  <div class="modal fade" id="modal-kelola-target" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Kelola Target Capaian — {{ $pengampu->namaMapelTampil() }}</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          @if ($targetTerkunci)
            <div class="alert alert-warning py-2">Daftar ini hanya untuk dilihat: nilai mapel ini sudah dikirim atau rombel sudah difinalisasi, sehingga target tidak bisa ditambah, diubah, atau dihapus.</div>
          @endif
          {{-- Isian tambah/ubah target kini di modal formulir
               tersendiri di atas modal daftar ini (perintah
               pemilik 2026-12-09) agar teks target leluasa. --}}
          @if (!$targetTerkunci)
            <div class="d-flex justify-content-end gap-2 mb-3">
              <button type="button" class="btn btn-outline-secondary" id="btn-buka-salin-target"><i class="ri ri-file-copy-line me-1"></i>Salin dari Semester Lain</button>
              <button type="button" class="btn btn-primary" id="btn-buka-tambah-target"><i class="ri ri-add-line me-1"></i>Tambah Target</button>
            </div>
          @endif
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th style="width:110px">Kode</th>
                  <th>Teks Target</th>
                  <th style="width:160px" class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody id="daftar-kelola-target"></tbody>
            </table>
          </div>
          <p class="text-muted small mt-2 mb-0">Target yang sedang dipakai penilaian tidak bisa dihapus. Perubahan di sini langsung memperbarui pilihan target pada Tambah &amp; Ubah Penilaian.</p>
        </div>
      </div>
    </div>
  </div>

  {{-- Modal formulir target capaian (tambah & ubah), bertumpuk
       di atas modal Kelola Target Capaian --}}
  <div class="modal fade" id="modal-form-target" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form id="form-kelola-target" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="judul-form-target">Tambah Target Capaian</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-danger py-2 d-none" id="kelola-target-galat"></div>
          <div class="mb-3">
            <label class="form-label" for="kelola-kode">Kode (boleh kosong)</label>
            <input type="text" id="kelola-kode" class="form-control" maxlength="20" placeholder="mis. KD.1">
          </div>
          <div class="mb-0">
            <label class="form-label" for="kelola-teks">Teks Target Capaian</label>
            <textarea id="kelola-teks" class="form-control" rows="3" maxlength="160" placeholder="memahami informasi dan pesan dari teks lisan dan tulisan" required></textarea>
            <div class="form-text text-end"><span id="kelola-hitung">0</span>/160 karakter</div>
            <div class="form-text">
              Tulis sebagai <strong>frasa kelanjutan kalimat</strong>: mulai huruf kecil, langsung kata kerja + isi,
              <strong>tanpa</strong> awalan "Peserta didik …" / "Siswa mampu …" dan tanpa titik di akhir —
              teks ini disisipkan ke kalimat deskripsi "Menunjukkan penguasaan yang baik dalam …".
              Awalan yang terlanjur tertulis akan dibersihkan otomatis saat deskripsi disusun.<br><strong>Satu target = satu TP, satu kalimat.</strong> Contoh benar: <em>mengonstruksi dan mengurai bangun ruang (kubus, balok, dan gabungannya)</em> — di rapor menjadi "Menunjukkan penguasaan yang baik dalam mengonstruksi dan mengurai bangun ruang (kubus, balok, dan gabungannya)." Jangan menempel gabungan banyak TP sekaligus (mis. seluruh TP satu semester); buat target terpisah untuk tiap TP. Bila terlanjur banyak kalimat, yang masuk deskripsi rapor hanya kalimat pertamanya.
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="btn-kelola-simpan">Tambah Target</button>
        </div>
      </form>
    </div>
  </div>

  {{-- Modal salin target capaian dari semester lain, bertumpuk
       di atas modal Kelola Target Capaian --}}
  <div class="modal fade" id="modal-salin-target" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form id="form-salin-target" class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Salin Target dari Semester Lain</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-danger py-2 d-none" id="salin-target-galat"></div>
          <div class="mb-0">
            <label class="form-label" for="salin-semester">Semester sumber</label>
            <select id="salin-semester" class="form-select"></select>
            <div class="form-text">Target disalin untuk mapel dan tingkat kelas ini, masuk ke bank semester yang sedang dibuka. Target yang teksnya sudah ada di bank ini dilewati.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary" id="btn-salin-simpan"><i class="ri ri-file-copy-line me-1"></i>Salin Target</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (el) {
        new bootstrap.Popover(el);
      });

      var pilih = document.getElementById('penilaian-target');
      var modalTarget = document.getElementById('modal-tambah-target');
      document.getElementById('btn-tambah-target').addEventListener('click', function () {
        bootstrap.Modal.getOrCreateInstance(modalTarget).show();
      });
      document.getElementById('form-tambah-target').addEventListener('submit', function (e) {
        e.preventDefault();
        var galat = document.getElementById('target-cepat-galat');
        var tombol = document.getElementById('btn-simpan-target');
        galat.classList.add('d-none');
        tombol.disabled = true;
        fetch(@json(route('rapor.nilai.target_cepat', $pengampu->id)), {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
          body: new FormData(e.target)
        }).then(function (r) {
          return r.json().then(function (j) { return { ok: r.ok, data: j }; });
        }).then(function (hasil) {
          tombol.disabled = false;
          if (!hasil.ok) {
            galat.textContent = hasil.data.message || 'Target belum bisa disimpan.';
            galat.classList.remove('d-none');
            return;
          }
          var teks = hasil.data.teks || '';
          var label = (hasil.data.kode ? hasil.data.kode + ' — ' : '') + teks;
          ['penilaian-target', 'ubah-target'].forEach(function (idSel) {
            var sel = document.getElementById(idSel);
            if (!sel) return;
            var opt = document.createElement('option');
            opt.value = hasil.data.id;
            opt.textContent = label;
            sel.appendChild(opt);
          });
          pilih.value = String(hasil.data.id);
          if (window.jQuery) {
            $('#penilaian-target').trigger('change');
          }
          e.target.reset();
          bootstrap.Modal.getOrCreateInstance(modalTarget).hide();
        }).catch(function () {
          tombol.disabled = false;
          galat.textContent = 'Terjadi gangguan saat menyimpan target. Coba lagi.';
          galat.classList.remove('d-none');
        });
      });

      var updateTpl = @json(route('rapor.nilai.penilaian.update', [$pengampu->id, '__ID__']));
      var targetTerpakai = @json($targetTerpakai);
      var formUbah = document.getElementById('form-ubah-penilaian');
      document.querySelectorAll('.btn-ubah-penilaian').forEach(function (btn) {
        btn.addEventListener('click', function () {
          formUbah.action = updateTpl.replace('__ID__', btn.dataset.id);
          // Target yang dipakai penilaian LAIN dinonaktifkan;
          // target milik penilaian ini sendiri tetap bisa dipilih.
          var targetIni = parseInt(btn.dataset.target, 10);
          document.querySelectorAll('#ubah-target option').forEach(function (opt) {
            var v = parseInt(opt.value, 10);
            opt.disabled = targetTerpakai.indexOf(v) !== -1 && v !== targetIni;
          });
          document.getElementById('ubah-target').value = btn.dataset.target;
          if (window.jQuery) {
            $('#ubah-target').trigger('change');
          }
          document.getElementById('ubah-batas').value = btn.dataset.batas;
          document.getElementById('ubah-bobot').value = btn.dataset.bobot;
          bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-ubah-penilaian')).show();
        });
      });
    });
  </script>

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
        var fd = new FormData(form);
        // Sertakan perubahan tanda capaian manual: hanya sel
        // yang keadaan manualnya berubah dari simpanan yang
        // dikirim (nilai kosong = hapus tanda, kembali
        // otomatis). Keadaan barunya ditandai agar disahkan ke
        // dataset sesudah simpan berhasil.
        form.querySelectorAll('.select-tanda').forEach(function (sel) {
          if (sel.disabled) return;
          var diinginkan = sel.value !== sel.dataset.otomatis ? sel.value : '';
          if (diinginkan !== (sel.dataset.tanda || '')) {
            fd.append('tanda[' + sel.dataset.anggota + '][' + sel.dataset.penilaian + ']', diinginkan);
            sel.dataset.perluSinkron = diinginkan;
          }
        });
        fetch(form.action, {
          method: 'POST',
          body: fd,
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
          form.querySelectorAll('.select-tanda[data-perlu-sinkron]').forEach(function (sel) {
            sel.dataset.tanda = sel.dataset.perluSinkron;
            delete sel.dataset.perluSinkron;
          });
          segarkanTombolResetSemua();
          btns.forEach(function (b) { b.disabled = false; });
        }).catch(function () {
          form.submit();
        });
      });

      // ── Tanda capaian manual (dropdown di bawah isian nilai) ──
      // Bawaan dropdown dihitung dari nilai terhadap batas
      // penilaian; yang disimpan server HANYA pilihan guru yang
      // menyimpang dari bawaan itu (tanda manual). Sel manual
      // tampil berwarna dan memunculkan ikon reset.
      var urlResetTanda = @json(route('rapor.nilai.tanda.reset', $pengampu->id));
      var urlResetSemuaTanda = @json(route('rapor.nilai.tanda.reset_semua', $pengampu->id));
      var csrfTanda = '{{ csrf_token() }}';
      var notyfTanda = null;
      function notifTanda(sukses, pesan) {
        if (typeof Notyf !== 'undefined') {
          if (!notyfTanda) notyfTanda = new Notyf({ duration: 3000, ripple: true, dismissible: true, position: { x: 'right', y: 'top' } });
          if (sukses) notyfTanda.success(pesan); else notyfTanda.error(pesan);
          return;
        }
        if (typeof Swal !== 'undefined') {
          if (sukses) Swal.fire({ icon: 'success', title: 'Berhasil', text: pesan, timer: 2000, showConfirmButton: false });
          else Swal.fire({ icon: 'error', title: 'Gagal', text: pesan });
        }
      }
      function autoDariNilai(v, batas) {
        // Cerminan tingkatDariNilai di server: tanpa nilai ->
        // kosong ('', dropdown menampilkan tanda pisah); tanpa
        // batas -> tingkat tengah 'baik'; di bawah batas ->
        // 'peningkatan'; di atasnya ruang (100 - batas) dibagi
        // 4 pita: cukup, baik, sangat_baik, istimewa.
        if (v === '' || v === null || v === undefined) return '';
        var n = parseFloat(v);
        if (isNaN(n)) return '';
        if (batas === '' || batas === null || batas === undefined) return 'baik';
        var b = parseFloat(batas);
        if (n < b) return 'peningkatan';
        var interval = (100 - b) / 4;
        if (interval <= 0) return 'istimewa';
        var pita = Math.floor((n - b) / interval + 0.000000001);
        pita = Math.max(0, Math.min(3, pita));
        return ['cukup', 'baik', 'sangat_baik', 'istimewa'][pita];
      }
      var DAFTAR_TINGKAT = ['peningkatan', 'cukup', 'baik', 'sangat_baik', 'istimewa'];
      function lukisSelTanda(sel) {
        var manual = sel.value !== sel.dataset.otomatis;
        DAFTAR_TINGKAT.forEach(function (t) {
          sel.classList.toggle('tanda-manual-' + t, manual && sel.value === t);
        });
        var td = sel.closest('td');
        var btn = td ? td.querySelector('.btn-reset-tanda') : null;
        if (btn) btn.classList.toggle('d-none', !manual);
      }
      function segarkanTombolResetSemua() {
        var btn = document.getElementById('btn-reset-semua-tanda');
        if (!btn) return;
        var ada = false;
        form.querySelectorAll('.select-tanda').forEach(function (s) { if (s.dataset.tanda) ada = true; });
        btn.classList.toggle('d-none', !ada);
      }
      // Pilihan guru berubah → warnai / munculkan ikon reset.
      form.addEventListener('change', function (e) {
        if (e.target.classList && e.target.classList.contains('select-tanda')) lukisSelTanda(e.target);
      });
      // Nilai berubah → bawaan dropdown sel yang belum manual
      // ikut nilai terbaru; pilihan manual tidak diganggu.
      form.addEventListener('input', function (e) {
        var inp = e.target;
        if (!inp || inp.tagName !== 'INPUT' || !inp.name || inp.name.indexOf('nilai[') !== 0) return;
        var td = inp.closest('td');
        var sel = td ? td.querySelector('.select-tanda') : null;
        if (!sel || sel.disabled) return;
        var sedangOtomatis = sel.value === sel.dataset.otomatis;
        sel.dataset.otomatis = autoDariNilai(inp.value, sel.dataset.batas);
        if (sedangOtomatis) sel.value = sel.dataset.otomatis;
        lukisSelTanda(sel);
      });
      // Ikon reset per sel: sel yang sudah tersimpan manual
      // direset lewat server (deskripsi langsung dihitung
      // ulang); perubahan yang belum disimpan cukup dibatalkan
      // di tempat.
      form.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.btn-reset-tanda') : null;
        if (!btn || btn.disabled) return;
        var td = btn.closest('td');
        var sel = td ? td.querySelector('.select-tanda') : null;
        if (!sel) return;
        var kembalikan = function () {
          sel.value = sel.dataset.otomatis;
          sel.dataset.tanda = '';
          lukisSelTanda(sel);
          segarkanTombolResetSemua();
        };
        if (!sel.dataset.tanda) { kembalikan(); return; }
        btn.disabled = true;
        fetch(urlResetTanda, {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': csrfTanda, 'Accept': 'application/json', 'Content-Type': 'application/json' },
          body: JSON.stringify({ anggota_id: parseInt(sel.dataset.anggota, 10), penilaian_id: parseInt(sel.dataset.penilaian, 10) })
        }).then(function (r) {
          return r.json().then(function (j) { return { ok: r.ok && !!j.ok, pesan: j.pesan }; });
        }).then(function (h) {
          btn.disabled = false;
          if (h.ok) { kembalikan(); notifTanda(true, h.pesan || 'Tanda manual dihapus.'); }
          else notifTanda(false, h.pesan || 'Tanda tidak dapat diatur ulang.');
        }).catch(function () {
          btn.disabled = false;
          notifTanda(false, 'Terjadi gangguan saat mengatur ulang tanda.');
        });
      });
      // Tombol Reset Semua Tanda Manual di toolbar.
      var btnResetSemua = document.getElementById('btn-reset-semua-tanda');
      if (btnResetSemua) {
        btnResetSemua.addEventListener('click', function () {
          var jalankan = function () {
            btnResetSemua.disabled = true;
            fetch(urlResetSemuaTanda, {
              method: 'POST',
              headers: { 'X-CSRF-TOKEN': csrfTanda, 'Accept': 'application/json' }
            }).then(function (r) {
              return r.json().then(function (j) { return { ok: r.ok && !!j.ok, pesan: j.pesan }; });
            }).then(function (h) {
              btnResetSemua.disabled = false;
              if (!h.ok) { notifTanda(false, h.pesan || 'Tanda tidak dapat diatur ulang.'); return; }
              // Sel terkunci (sudah dikirim) tandanya
              // dipertahankan server — tampilannya dibiarkan.
              form.querySelectorAll('.select-tanda').forEach(function (sel) {
                if (sel.disabled) return;
                sel.dataset.tanda = '';
                sel.value = sel.dataset.otomatis;
                lukisSelTanda(sel);
              });
              segarkanTombolResetSemua();
              notifTanda(true, h.pesan || 'Semua tanda manual dihapus.');
            }).catch(function () {
              btnResetSemua.disabled = false;
              notifTanda(false, 'Terjadi gangguan saat mengatur ulang tanda.');
            });
          };
          if (typeof Swal !== 'undefined') {
            Swal.fire({
              icon: 'warning', title: 'Reset Semua Tanda Manual?',
              html: 'Seluruh tanda capaian manual pada pengampu ini dihapus dan deskripsi kembali disusun dari hitungan otomatis. Tanda milik siswa yang sudah dikirim tidak ikut terhapus.',
              showCancelButton: true, confirmButtonText: 'Ya, Reset Semua', cancelButtonText: 'Batal'
            }).then(function (hasil) { if (hasil.isConfirmed) jalankan(); });
          } else {
            jalankan();
          }
        });
      }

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

  <script>
    // Kelola Target Capaian dari halaman Input Nilai Sumatif
    // (perintah pemilik 2026-12-09): tambah/ubah/hapus bank
    // target pengampu ini tanpa meninggalkan halaman; daftar
    // pilihan pada modal Tambah & Ubah Penilaian ikut segar.
    document.addEventListener('DOMContentLoaded', function () {
      var daftarEl = document.getElementById('daftar-kelola-target');
      if (!daftarEl) return;
      var terkunci = @json($targetTerkunci);
      var stateTarget = @json($targetJsonAwal);
      var galat = document.getElementById('kelola-target-galat');
      var form = document.getElementById('form-kelola-target');
      var inKode = document.getElementById('kelola-kode');
      var inTeks = document.getElementById('kelola-teks');
      var btnSimpan = document.getElementById('btn-kelola-simpan');
      var modalFormEl = document.getElementById('modal-form-target');
      var judulForm = document.getElementById('judul-form-target');
      // Penghitung karakter teks target (maks 160).
      [['kelola-teks', 'kelola-hitung'], ['target-cepat-teks', 'target-cepat-hitung']]
        .forEach(function (pasangan) {
          var ta = document.getElementById(pasangan[0]);
          var hitung = document.getElementById(pasangan[1]);
          if (!ta || !hitung) return;
          var segarkan = function () { hitung.textContent = ta.value.length; };
          ta.addEventListener('input', segarkan);
          segarkan();
        });
      var btnTambahBaru = document.getElementById('btn-buka-tambah-target');
      var editId = null;
      var csrf = '{{ csrf_token() }}';
      var urlTambah = @json(route('rapor.nilai.target_cepat', $pengampu->id));
      var urlUbahTpl = @json(route('rapor.nilai.target.update', [$pengampu->id, '__ID__']));
      var urlHapusTpl = @json(route('rapor.nilai.target.destroy', [$pengampu->id, '__ID__']));
      var notyfKelola = null;
      function toastOk(msg) {
        if (typeof Notyf !== 'undefined') {
          if (!notyfKelola) {
            notyfKelola = new Notyf({ duration: 3000, ripple: true, dismissible: true, position: { x: 'right', y: 'top' } });
          }
          notyfKelola.success(msg);
          return;
        }
        if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: 'Berhasil', text: msg, timer: 2000, showConfirmButton: false });
      }
      function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      }
      function tampilGalat(msg) {
        galat.textContent = msg;
        galat.classList.remove('d-none');
      }
      function labelTarget(t) {
        var teks = t.teks || '';
        return (t.kode ? t.kode + ' — ' : '') + teks + (t.terpakai ? ' (sudah dipakai)' : '');
      }
      function gambarDaftar() {
        if (!stateTarget.length) {
          daftarEl.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-3">Belum ada target capaian untuk mapel ini.</td></tr>';
          return;
        }
        daftarEl.innerHTML = stateTarget.map(function (t) {
          var aksi = '';
          if (!terkunci) {
            aksi = '<button type="button" class="btn btn-sm btn-outline-primary btn-kelola-ubah" data-id="' + t.id + '">Ubah</button> ' +
              '<button type="button" class="btn btn-sm btn-outline-danger btn-kelola-hapus" data-id="' + t.id + '"' + (t.terpakai ? ' disabled title="Sedang dipakai penilaian"' : '') + '>Hapus</button>';
          }
          return '<tr><td>' + (t.kode ? '<span class="badge bg-label-secondary">' + esc(t.kode) + '</span>' : '<span class="text-muted">—</span>') + '</td><td>' + esc(t.teks) + (t.terpakai ? ' <span class="badge bg-label-info">dipakai</span>' : '') + '</td><td class="text-end">' + aksi + '</td></tr>';
        }).join('');
        daftarEl.querySelectorAll('.btn-kelola-ubah').forEach(function (b) {
          b.addEventListener('click', function () { mulaiUbah(parseInt(b.dataset.id, 10)); });
        });
        daftarEl.querySelectorAll('.btn-kelola-hapus').forEach(function (b) {
          b.addEventListener('click', function () { hapusTarget(parseInt(b.dataset.id, 10)); });
        });
      }
      function segarkanDropdown() {
        [['penilaian-target', true], ['ubah-target', false]].forEach(function (cfg) {
          var sel = document.getElementById(cfg[0]);
          if (!sel) return;
          var nilaiLama = sel.value;
          sel.innerHTML = '';
          if (cfg[1]) {
            var ph = document.createElement('option');
            ph.value = '';
            ph.textContent = '— pilih —';
            sel.appendChild(ph);
          }
          stateTarget.forEach(function (t) {
            var opt = document.createElement('option');
            opt.value = t.id;
            opt.textContent = labelTarget(t);
            if (cfg[1] && t.terpakai) opt.disabled = true;
            sel.appendChild(opt);
          });
          if (nilaiLama && stateTarget.some(function (t) { return String(t.id) === String(nilaiLama); })) {
            sel.value = nilaiLama;
          }
          if (window.jQuery) {
            $('#' + cfg[0]).trigger('change');
          }
        });
      }
      function terapkanTargets(targets) {
        stateTarget = targets;
        gambarDaftar();
        segarkanDropdown();
      }
      function modeTambah() {
        editId = null;
        form.reset();
        btnSimpan.textContent = 'Tambah Target';
        if (judulForm) judulForm.textContent = 'Tambah Target Capaian';
      }
      function bukaFormTarget() {
        galat.classList.add('d-none');
        bootstrap.Modal.getOrCreateInstance(modalFormEl).show();
      }
      function tutupFormTarget() {
        var m = bootstrap.Modal.getInstance(modalFormEl);
        if (m) m.hide();
      }
      function mulaiUbah(id) {
        var t = stateTarget.find(function (x) { return x.id === id; });
        if (!t) return;
        editId = id;
        inKode.value = t.kode || '';
        inTeks.value = t.teks || '';
        btnSimpan.textContent = 'Simpan Perubahan';
        if (judulForm) judulForm.textContent = 'Ubah Target Capaian';
        bukaFormTarget();
      }
      if (btnTambahBaru) {
        btnTambahBaru.addEventListener('click', function () {
          modeTambah();
          bukaFormTarget();
        });
      }
      if (modalFormEl) {
        modalFormEl.addEventListener('shown.bs.modal', function () { inTeks.focus(); });
      }
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        galat.classList.add('d-none');
        var teks = inTeks.value.trim();
        if (!teks) {
          tampilGalat('Teks target capaian wajib diisi.');
          return;
        }
        btnSimpan.disabled = true;
        var sedangUbah = editId !== null;
        var janji = sedangUbah
          ? fetch(urlUbahTpl.replace('__ID__', editId), { method: 'PUT', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ kode: inKode.value.trim() || null, teks: teks }) })
          : fetch(urlTambah, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ kode: inKode.value.trim() || null, teks: teks }) });
        janji.then(function (r) {
          return r.json().then(function (j) { return { ok: r.ok, data: j }; });
        }).then(function (hasil) {
          btnSimpan.disabled = false;
          if (!hasil.ok) {
            tampilGalat(hasil.data.message || 'Target belum bisa disimpan.');
            return;
          }
          if (hasil.data.targets) terapkanTargets(hasil.data.targets);
          toastOk(sedangUbah ? (hasil.data.message || 'Target capaian diperbarui.') : 'Target capaian ditambahkan.');
          tutupFormTarget();
          modeTambah();
        }).catch(function () {
          btnSimpan.disabled = false;
          tampilGalat('Terjadi gangguan saat menyimpan target. Coba lagi.');
        });
      });
      function hapusTarget(id) {
        var t = stateTarget.find(function (x) { return x.id === id; });
        var nama = t ? (t.kode ? t.kode + ' — ' : '') + t.teks : 'target ini';
        function kirimHapus() {
          fetch(urlHapusTpl.replace('__ID__', id), { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } })
            .then(function (r) {
              return r.json().then(function (j) { return { ok: r.ok, data: j }; });
            }).then(function (hasil) {
              if (!hasil.ok) {
                if (typeof Swal !== 'undefined') Swal.fire({ icon: 'error', title: 'Gagal', text: hasil.data.message || 'Target tidak bisa dihapus.' });
                return;
              }
              if (hasil.data.targets) terapkanTargets(hasil.data.targets);
              if (editId === id) modeTambah();
              toastOk(hasil.data.message || 'Target capaian dihapus.');
            }).catch(function () {
              if (typeof Swal !== 'undefined') Swal.fire({ icon: 'error', title: 'Gagal', text: 'Terjadi gangguan saat menghapus target.' });
            });
        }
        if (typeof Swal !== 'undefined') {
          Swal.fire({ icon: 'warning', title: 'Hapus Target Capaian?', html: 'Target <strong>' + esc(nama) + '</strong> akan dihapus dari bank mapel ini.', showCancelButton: true, confirmButtonText: 'Ya, Hapus', cancelButtonText: 'Batal' })
            .then(function (r) { if (r.isConfirmed) kirimHapus(); });
        } else if (window.confirm('Hapus target ini?')) {
          kirimHapus();
        }
      }
      var btnSalin = document.getElementById('btn-buka-salin-target');
      var modalSalinEl = document.getElementById('modal-salin-target');
      var formSalin = document.getElementById('form-salin-target');
      var selSalin = document.getElementById('salin-semester');
      var galatSalin = document.getElementById('salin-target-galat');
      var btnSalinSimpan = document.getElementById('btn-salin-simpan');
      var urlSalinInfo = @json(route('rapor.nilai.target.salin_info', $pengampu->id));
      var urlSalin = @json(route('rapor.nilai.target.salin', $pengampu->id));
      function namaSemesterKe(ke) { return ke === 2 ? 'Semester Genap' : 'Semester Ganjil'; }
      if (btnSalin && modalSalinEl && formSalin) {
        btnSalin.addEventListener('click', function () {
          galatSalin.classList.add('d-none');
          selSalin.innerHTML = '<option value="">Memuat jumlah target…</option>';
          btnSalinSimpan.disabled = true;
          bootstrap.Modal.getOrCreateInstance(modalSalinEl).show();
          fetch(urlSalinInfo, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
              selSalin.innerHTML = '';
              [1, 2].forEach(function (ke) {
                var jml = (j.jumlah && j.jumlah[ke]) || 0;
                var opt = document.createElement('option');
                opt.value = ke;
                opt.textContent = namaSemesterKe(ke) + ' — ' + jml + ' target capaian';
                if (ke === j.semester_ini) {
                  opt.textContent += ' (semester ini)';
                  opt.disabled = true;
                } else if (jml === 0) {
                  opt.disabled = true;
                } else {
                  opt.selected = true;
                }
                selSalin.appendChild(opt);
              });
              btnSalinSimpan.disabled = !selSalin.value;
            })
            .catch(function () {
              selSalin.innerHTML = '<option value="">Gagal memuat — tutup lalu coba lagi</option>';
            });
        });
        formSalin.addEventListener('submit', function (e) {
          e.preventDefault();
          galatSalin.classList.add('d-none');
          if (!selSalin.value) return;
          btnSalinSimpan.disabled = true;
          fetch(urlSalin, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ semester_sumber: parseInt(selSalin.value, 10) }) })
            .then(function (r) {
              return r.json().then(function (j) { return { ok: r.ok, data: j }; });
            }).then(function (hasil) {
              btnSalinSimpan.disabled = false;
              if (!hasil.ok) {
                galatSalin.textContent = hasil.data.message || 'Target belum bisa disalin.';
                galatSalin.classList.remove('d-none');
                return;
              }
              if (hasil.data.targets) terapkanTargets(hasil.data.targets);
              var m = bootstrap.Modal.getInstance(modalSalinEl);
              if (m) m.hide();
              toastOk(hasil.data.message || 'Target capaian disalin.');
            }).catch(function () {
              btnSalinSimpan.disabled = false;
              galatSalin.textContent = 'Terjadi gangguan saat menyalin target. Coba lagi.';
              galatSalin.classList.remove('d-none');
            });
        });
      }
      gambarDaftar();
    });
  </script>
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
