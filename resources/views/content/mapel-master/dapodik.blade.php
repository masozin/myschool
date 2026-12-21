@extends('layouts/layoutMaster')

@section('title', 'Pemetaan Mapel Dapodik')

@section('content')

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h5 class="card-title mb-0">Pemetaan Mapel Dapodik</h5>
      <a href="{{ route('mapel.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="icon-base ri ri-arrow-left-line me-1"></i> Data Master Mapel
      </a>
    </div>
    <div class="card-body">
      <p class="text-muted">
        Pasangkan mata pelajaran dari Dapodik ke master mapel MySchool. Pasangan disimpan sebagai
        <strong>kode Dapodik</strong> di master — sesudah terpetakan, sinkron pembelajaran mencocokkan
        lewat kode, jadi nama mapel di MySchool bebas berbeda dari nama nasional Dapodik.
        Daftar di bawah datang dari agen sinkron; bila kosong, jalankan dulu
        <code>py sinkron_dapodik.py sinkron</code> di komputer Dapodik.
      </p>
      @if (!$isAdmin)
        <p class="text-muted">
          Mapel master bersama berlaku untuk semua sekolah, jadi pemetaannya hanya boleh
          diubah Admin. Anda hanya dapat memetakan mapel lokal sekolah Anda sendiri.
        </p>
      @endif

      @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
      @endif
      @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
      @endif

      <form method="GET" class="mb-3 d-flex gap-2 align-items-center flex-wrap">
        @if ($sekolahList->count() > 1)
          <label class="form-label mb-0">Sekolah:</label>
          <select name="sekolah_id" class="form-select w-auto" onchange="this.form.submit()">
            @foreach ($sekolahList as $s)
              <option value="{{ $s->id }}" @selected((int) $sekolahId === (int) $s->id)>{{ $s->nama }}</option>
            @endforeach
          </select>
        @endif
        <input type="text" name="cari" value="{{ $cari }}" class="form-control w-auto"
          placeholder="Cari nama mapel Dapodik...">
        <button class="btn btn-outline-primary btn-sm">Cari</button>
        @if ($tampilSemua)
          <a href="{{ route('mapel.dapodik', ['sekolah_id' => $sekolahId]) }}"
            class="btn btn-outline-secondary btn-sm">Hanya yang terpakai</a>
        @endif
        @if (!$tampilSemua)
          <a href="{{ route('mapel.dapodik', ['sekolah_id' => $sekolahId, 'semua' => 1]) }}"
            class="btn btn-outline-secondary btn-sm">Tampilkan seluruh katalog</a>
        @endif
      </form>
      <p class="text-muted">
        Menampilkan {{ $refs->firstItem() ?? 0 }}–{{ $refs->lastItem() ?? 0 }} dari {{ $refs->total() }} mapel
        {{ $tampilSemua ? '(seluruh katalog Dapodik, 50 per halaman)' : '(yang terpakai di pembelajaran semester berjalan)' }}.
        Pemetaan juga bisa dilakukan dari kolom Pemetaan Dapodik di Data Master Mapel.
      </p>

      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 align-middle">
          <thead>
            <tr>
              <th style="width: 3rem;">No</th>
              <th>Mapel Dapodik</th>
              <th style="width: 7rem;">Kode</th>
              <th style="width: 26%;">Master MySchool</th>
              <th style="width: 21rem;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($refs as $i => $ref)
              <tr>
                <td>{{ $refs->firstItem() + $i }}</td>
                <td>{{ $ref->nama }}</td>
                <td>{{ $ref->kode_dapodik }}</td>
                @if ($ref->master_terpetakan)
                  <td>
                    <span class="badge bg-label-success"
                      style="white-space: normal; text-align: left; line-height: 1.35;">
                      {{ $ref->master_terpetakan->nama }}
                    </span>
                  </td>
                  <td>
                    @if ($ref->boleh_lepas)
                      <form method="POST" action="{{ route('mapel.dapodik.lepas') }}"
                        onsubmit="return confirm('Lepas pemetaan ini?')">
                        @csrf
                        <input type="hidden" name="mapel_master_id" value="{{ $ref->master_terpetakan->id }}">
                        <button class="btn btn-outline-danger btn-sm">Lepas</button>
                      </form>
                    @else
                      <span class="small text-muted">Master bersama — hanya Admin</span>
                    @endif
                  </td>
                @endif
                @if (!$ref->master_terpetakan && $ref->tidak_perlu_petakan)
                  <td>
                    <span class="badge bg-label-info"
                      style="white-space: normal; text-align: left; line-height: 1.35;">
                      Tidak perlu dipetakan
                    </span>
                    <div class="small text-muted mt-1">
                      Ini wadah tugas wali kelas di Dapodik, bukan mata pelajaran.
                    </div>
                  </td>
                  <td><span class="text-muted">—</span></td>
                @endif
                @if (!$ref->master_terpetakan && !$ref->tidak_perlu_petakan)
                  <td><span class="badge bg-label-warning">Belum terpetakan</span></td>
                  <td>
                    @if ($mastersPetakan->isNotEmpty())
                      <form method="POST" action="{{ route('mapel.dapodik.petakan') }}"
                        class="d-flex gap-2 align-items-center">
                        @csrf
                        <input type="hidden" name="sekolah_id" value="{{ $sekolahId }}">
                        <input type="hidden" name="kode_dapodik" value="{{ $ref->kode_dapodik }}">
                        <select name="mapel_master_id" class="form-select form-select-sm" required
                          style="max-width: 15rem; min-width: 0;">
                          <option value="">— pilih master —</option>
                          @foreach ($mastersPetakan as $m)
                            <option value="{{ $m->id }}" @selected($ref->saran_master_id === $m->id)>
                              {{ $m->nama }}{{ $m->kode_dapodik ? ' (sudah berkode ' . $m->kode_dapodik . ')' : '' }}
                            </option>
                          @endforeach
                        </select>
                        <button class="btn btn-primary btn-sm flex-shrink-0">Petakan</button>
                      </form>
                    @else
                      <span class="small text-muted">
                        Belum ada mapel lokal sekolah Anda yang bisa dipetakan.
                        Master bersama hanya dapat dipetakan Admin.
                      </span>
                    @endif
                  </td>
                @endif
              </tr>
            @empty
              <tr>
                <td colspan="5" class="text-center py-4 text-muted">
                  Belum ada daftar mapel Dapodik untuk sekolah ini. Jalankan agen sinkron terlebih dulu.
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="d-flex justify-content-center mt-3">{{ $refs->links() }}</div>
    </div>
  </div>

@endsection
