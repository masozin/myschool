@extends('layouts/layoutMaster')

@section('title', 'Umpan Balik Pengguna')

@section('content')
  <div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3 py-3">
      <span class="bg-label-primary rounded p-2 d-inline-flex">
        <i class="icon-base ri ri-chat-smile-2-line icon-28px"></i>
      </span>
      <div class="flex-grow-1">
        <h4 class="mb-0">Umpan Balik Pengguna</h4>
        <small class="text-body-secondary">
          Kritik dan saran yang diisi pengguna sesudah login, satu kali per pengguna.
        </small>
      </div>
      <div class="text-end">
        <div class="fw-bold">{{ number_format($total, 0, ',', '.') }} umpan balik</div>
        <small class="text-body-secondary">
          Rata-rata penilaian
          {{ $rataRata !== null ? number_format($rataRata, 2, ',', '.') . ' dari 5' : '-' }}
        </small>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header pb-0">
      <h5 class="card-title mb-1">Penilaian per Fitur</h5>
      <small class="text-body-secondary">
        Seberapa membantu tiap fitur menurut pengguna yang menilainya,
        urut dari yang paling membantu.
      </small>
    </div>
    <div class="table-responsive text-nowrap">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th>Fitur</th>
            <th>Jumlah Penilai</th>
            <th>Rata-rata Penilaian</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($ringkasanFitur as $ringkasan)
            <tr>
              <td class="fw-medium">{{ $ringkasan->nama }}</td>
              <td>{{ number_format($ringkasan->jumlah_penilai, 0, ',', '.') }} pengguna</td>
              <td>
                <span class="text-warning"
                  title="{{ number_format($ringkasan->rata_rata, 2, ',', '.') }} dari 5">
                  @for ($bintang = 1; $bintang <= 5; $bintang++)
                    <i
                      class="icon-base ri {{ $bintang <= round($ringkasan->rata_rata) ? 'ri-star-fill' : 'ri-star-line' }}"></i>
                  @endfor
                </span>
                <span class="ms-1">{{ number_format($ringkasan->rata_rata, 2, ',', '.') }}/5</span>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="3" class="text-center text-body-secondary py-4">
                Belum ada penilaian per fitur yang masuk.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="table-responsive text-nowrap">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th>Pengguna</th>
            <th>Sekolah</th>
            <th>Penilaian</th>
            <th style="min-width: 280px;">Kritik / Saran</th>
            <th style="min-width: 280px;">Fitur yang Diinginkan</th>
            <th>Tanggal</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($daftar as $umpanBalik)
            <tr>
              <td>
                <div class="fw-medium">{{ $umpanBalik->user->name ?? '-' }}</div>
                <small class="text-body-secondary">{{ $umpanBalik->user->email ?? '' }}</small>
              </td>
              <td>{{ $umpanBalik->sekolah->detailTerbaru->nama_sekolah ?? '-' }}</td>
              <td>
                @if ($umpanBalik->penilaian)
                  <span class="text-warning" title="{{ $umpanBalik->penilaian }} dari 5">
                    @for ($bintang = 1; $bintang <= 5; $bintang++)
                      <i
                        class="icon-base ri {{ $bintang <= $umpanBalik->penilaian ? 'ri-star-fill' : 'ri-star-line' }}"></i>
                    @endfor
                  </span>
                  <span class="ms-1">{{ $umpanBalik->penilaian }}/5</span>
                @endif
                @if (!$umpanBalik->penilaian)
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
              <td class="text-wrap">{{ $umpanBalik->kritik_saran ?: '-' }}</td>
              <td class="text-wrap">{{ $umpanBalik->fitur_diinginkan ?: '-' }}</td>
              <td>{{ $umpanBalik->created_at->format('d/m/Y H:i') }}</td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="text-center text-body-secondary py-4">
                Belum ada umpan balik yang masuk.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if ($daftar->hasPages())
      <div class="card-body d-flex justify-content-end pb-0">
        {{ $daftar->links() }}
      </div>
    @endif
  </div>
@endsection
