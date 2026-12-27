@extends('layouts/layoutMaster')

@section('title', 'Capaian Pembelajaran')

@section('content')
  <div class="card mb-4">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-start gap-3">
        <span class="bg-label-primary rounded p-2 d-inline-flex">
          <i class="icon-base ri ri-book-open-line icon-28px"></i>
        </span>
        <div class="flex-grow-1">
          <h4 class="mb-1">Capaian Pembelajaran (CP) SD</h4>
          <div class="small text-body-secondary">
            CP resmi dari pusat untuk Fase A, B, dan C. Pilih mata pelajaran dan fase,
            lalu baca elemen beserta teksnya. Teks ini menjadi dasar guru menyusun
            Tujuan Pembelajaran.
          </div>
          <div class="small text-body-secondary mt-1">
            Sumber: {{ $sumber }}.
          </div>
        </div>
      </div>

      <form method="GET" action="{{ route('capaian-pembelajaran.index') }}" class="row g-3 align-items-end mt-2">
        <div class="col-md-7">
          <label class="form-label" for="cp-mapel">Mata Pelajaran</label>
          <select class="form-select" name="mapel" id="cp-mapel">
            @foreach ($daftarMapel as $kode => $nama)
              <option value="{{ $kode }}" @selected($kode === $kodeMapel)>{{ $nama }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label" for="cp-fase">Fase</label>
          <select class="form-select" name="fase" id="cp-fase">
            @foreach (['A', 'B', 'C'] as $f)
              <option value="{{ $f }}" @selected($f === $fase)>Fase {{ $f }} ({{ $kelasFase[$f] }})</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary w-100">
            <i class="ri ri-eye-line me-1"></i>Tampilkan
          </button>
        </div>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h5 class="card-title mb-1">{{ $namaMapel }} — Fase {{ $fase }}</h5>
      <div class="small text-body-secondary">
        Umumnya untuk {{ $kelasFase[$fase] }} SD/MI.
        @if ($masterNama)
          Terhubung ke master mapel MySchool: {{ $masterNama }}.
        @endif
      </div>
    </div>
    <div class="card-body">
      @if (!in_array($fase, $faseTersedia, true))
        <div class="alert alert-info mb-0">
          Mata pelajaran ini tidak mempunyai CP Fase {{ $fase }} di SD.
          Fase yang tersedia:
          @foreach ($faseTersedia as $f)
            <a href="{{ route('capaian-pembelajaran.index', ['mapel' => $kodeMapel, 'fase' => $f]) }}">Fase {{ $f }}</a>@if (!$loop->last), @endif
          @endforeach
          .
        </div>
      @endif

      @if (in_array($fase, $faseTersedia, true) && $baris->isEmpty())
        <div class="alert alert-warning mb-0">
          Data CP belum masuk ke database. Jalankan migrasi aplikasi, lalu buka halaman ini lagi.
        </div>
      @endif

      @if ($baris->isNotEmpty())
        <div class="table-responsive">
          <table class="table table-sm align-top mb-0">
            <thead>
              <tr>
                <th style="width:3rem">No</th>
                <th style="width:24%">Elemen</th>
                <th>Capaian Pembelajaran</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($baris as $row)
                <tr>
                  <td>{{ $loop->iteration }}</td>
                  <td>
                    <div class="fw-semibold">{{ $row->elemen }}</div>
                    @if ($row->subelemen)
                      <div class="small text-body-secondary">{{ $row->subelemen }}</div>
                    @endif
                  </td>
                  <td>
                    @if ($row->teks === '-')
                      <span class="text-body-secondary">Tidak ada capaian pada fase ini.</span>
                    @endif
                    @if ($row->teks !== '-')
                      {!! nl2br(e($row->teks)) !!}
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <p class="small text-body-secondary mb-0 mt-3">
          Pada akhir Fase {{ $fase }}, murid memiliki kemampuan seperti tertulis pada tiap elemen di atas.
          Muatan lokal tidak mempunyai CP dari pusat, jadi tidak tampil di halaman ini.
        </p>
      @endif
    </div>
  </div>
@endsection
