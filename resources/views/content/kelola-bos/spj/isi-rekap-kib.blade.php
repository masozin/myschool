@include('content.kelola-bos.spj.kop')

@php
  $rp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
  $jumlah = $d['kib']['total_b'] + $d['kib']['total_e'];
@endphp

<div class="tengah tebal" style="font-size: 12.5pt;">REKAP KIB B DAN KIB E</div>
<div class="tengah tebal">TAHAP {{ $d['tahap_romawi'] }}</div>
<div class="tengah tebal" style="margin-bottom: 12px;">TAHUN ANGGARAN {{ $d['tahun'] }}</div>

<table class="data">
  <thead>
    <tr>
      <th style="width: 6%;">NO</th>
      <th>KECAMATAN</th>
      <th>NAMA SEKOLAH</th>
      <th style="width: 18%;">KIB B</th>
      <th style="width: 18%;">KIB E</th>
      <th style="width: 18%;">JUMLAH</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>{{ $d['detail']?->district?->name }}</td>
      <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
      <td class="kanan">{{ $rp($d['kib']['total_b']) }}</td>
      <td class="kanan">{{ $rp($d['kib']['total_e']) }}</td>
      <td class="kanan">{{ $rp($jumlah) }}</td>
    </tr>
    <tr class="tebal">
      <td colspan="3">JUMLAH</td>
      <td class="kanan">{{ $rp($d['kib']['total_b']) }}</td>
      <td class="kanan">{{ $rp($d['kib']['total_e']) }}</td>
      <td class="kanan">{{ $rp($jumlah) }}</td>
    </tr>
  </tbody>
</table>

@if ($d['kib']['total_lain'] > 0)
  <p>Catatan: terdapat belanja modal lain di luar KIB B dan KIB E (mis. gedung, jalan, atau tanah) sebesar
    {{ $rp($d['kib']['total_lain']) }} yang tidak termasuk rekap ini.</p>
@endif

<table class="ttd">
  <tr>
    <td style="width: 50%;"></td>
    <td class="tengah">{{ $d['tempat'] }}, {{ $d['tanggal_laporan'] }}</td>
  </tr>
  <tr>
    <td class="tengah">
      Mengetahui,<br>
      Kepala Sekolah
      <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
    </td>
    <td class="tengah">
      Pengurus Barang
      <div class="nama-ttd">{{ $d['pengurus_barang']['nama'] ?? '' }}</div>
      NIP. {{ $d['pengurus_barang']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
