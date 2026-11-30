@include('content.kelola-bos.spj.kop')

@php
  $rp = fn($n) => number_format($n, 0, ',', '.');
  $fmtVol = fn($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
  $asal = str_contains(strtolower($d['nama_sumber']), 'reguler') ? 'BOSP' : strtoupper($d['nama_sumber']);
@endphp

<table class="plain">
  <tr>
    <td style="width: 110px;">Sumber Dana</td>
    <td style="width: 12px;">:</td>
    <td>{{ $d['nama_sumber'] }}</td>
  </tr>
</table>

<div class="tengah tebal" style="font-size: 12pt; margin: 8px 0 10px;">KIB B (Peralatan dan Mesin) Tahap
  {{ $d['tahap_romawi'] }} TAHUN ANGGARAN {{ $d['tahun'] }}</div>

<table class="data rapat">
  <thead>
    <tr>
      <th>No</th>
      <th>Kecamatan</th>
      <th>Nama Sekolah</th>
      <th>Kode Barang</th>
      <th>Jenis Barang / Nama Barang</th>
      <th>Nomor Register</th>
      <th>Merk/ Type</th>
      <th>Ukuran/ CC</th>
      <th>Bahan</th>
      <th>Tahun Pem- belian</th>
      <th>Asal usul</th>
      <th>Volume/ Jumlah</th>
      <th>Harga Satuan</th>
      <th>Total Harga</th>
      <th>Keterangan</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($d['kib']['b'] as $item)
      <tr>
        <td class="tengah">{{ $loop->iteration }}</td>
        <td>{{ $d['detail']?->district?->name }}</td>
        <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
        <td>{{ $item['kode_barang'] }}</td>
        <td>{{ $item['nama'] }}</td>
        <td></td>
        <td></td>
        <td></td>
        <td></td>
        <td class="tengah">{{ $item['tahun'] }}</td>
        <td>{{ $asal }}</td>
        <td class="tengah">{{ $fmtVol($item['volume']) }}</td>
        <td class="kanan">{{ $rp($item['harga_satuan']) }}</td>
        <td class="kanan">{{ $rp($item['total']) }}</td>
        <td></td>
      </tr>
    @empty
      <tr>
        <td colspan="15" class="tengah">Tidak ada belanja peralatan dan mesin pada tahap ini.</td>
      </tr>
    @endforelse
    <tr class="tebal">
      <td colspan="13">JUMLAH</td>
      <td class="kanan">{{ $rp($d['kib']['total_b']) }}</td>
      <td></td>
    </tr>
    <tr class="tebal">
      <td colspan="13">JUMLAH SELURUHNYA</td>
      <td class="kanan">{{ $rp($d['kib']['total_b']) }}</td>
      <td></td>
    </tr>
  </tbody>
</table>

<table class="ttd">
  <tr>
    <td style="width: 50%;">
      Mengetahui,<br>
      Kepala Sekolah
      <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
    </td>
    <td>
      {{ $d['tempat'] }}, {{ $d['tanggal_laporan'] }}<br>
      Pengurus Barang
      <div class="nama-ttd">{{ $d['pengurus_barang']['nama'] ?? '' }}</div>
      NIP. {{ $d['pengurus_barang']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
