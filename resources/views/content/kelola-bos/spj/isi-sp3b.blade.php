@php
  $saldoAwalTotal = $d['saldo_awal']['tunai'] + $d['saldo_awal']['bank'];
  $saldoAkhirTotal = $d['saldo_akhir']['tunai'] + $d['saldo_akhir']['bank'];
  $rp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
@endphp

<div class="tengah tebal" style="font-size: 12pt;">DINAS PENDIDIKAN KABUPATEN
  {{ strtoupper($d['nama_kabupaten'] ?? '') }}</div>
<div class="judul">SURAT PERMOHONAN PENGESAHAN PENDAPATAN DAN BELANJA SEKOLAH (SP3BS)</div>
<div class="tengah tebal" style="margin-bottom: 14px;">SATUAN PENDIDIKAN
  {{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>

<table class="plain" style="width: 55%;">
  <tr>
    <td style="width: 90px;">Tanggal</td>
    <td style="width: 12px;">:</td>
    <td>{{ $d['tanggal_laporan'] }}</td>
  </tr>
  <tr>
    <td>Nomor</td>
    <td>:</td>
    <td>{{ !empty($d['nomor_surat']['sp3b']) ? $d['nomor_surat']['sp3b'] : '800/........../' . $d['tahun'] }}</td>
  </tr>
</table>

<p>Kepala {{ $d['detail']->nama_sekolah ?? '' }} memohon kepada kepala Dinas Pendidikan Kab.
  {{ $d['nama_kabupaten'] }} dan Bendahara Umum Daerah selaku PPKD agar mengesahkan dan membukukan pendapatan
  dan belanja sejumlah ;</p>

<table class="plain" style="width: 60%;">
  <tr>
    <td style="width: 45%;">Saldo Awal</td>
    <td style="width: 12px;">:</td>
    <td>{{ $rp($saldoAwalTotal) }}</td>
  </tr>
  <tr>
    <td>Pendapatan BOS</td>
    <td>:</td>
    <td>{{ $rp($d['agregat']['pendapatan_bos']) }}</td>
  </tr>
  <tr>
    <td>Belanja</td>
    <td>:</td>
    <td>{{ $rp($d['agregat']['belanja_total']) }}</td>
  </tr>
  <tr>
    <td>Saldo Akhir</td>
    <td>:</td>
    <td>{{ $rp($saldoAkhirTotal) }}</td>
  </tr>
</table>

<p>Untuk Bulan {{ $d['label_periode'] }} Tahap {{ $d['tahap_romawi'] }} Tahun Anggaran {{ $d['tahun'] }}</p>

<table class="plain">
  <tr>
    <td style="width: 30%;">Dasar Pengesahan</td>
    <td style="width: 12px;">:</td>
    <td>Peraturan Daerah Nomor 4 Tahun 2017 tentang EBT Perubahan Anggaran, tanggal 13 Oktober 2017</td>
  </tr>
  <tr>
    <td>Urusan</td>
    <td>:</td>
    <td>Urusan Wajib Pelayanan Dasar Pendidikan</td>
  </tr>
  <tr>
    <td>Organisasi</td>
    <td>:</td>
    <td>Dinas Pendidikan</td>
  </tr>
  <tr>
    <td>Nama Satuan Pendidikan</td>
    <td>:</td>
    <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
  </tr>
  <tr>
    <td>Program Kegiatan</td>
    <td>:</td>
    <td>Manajemen Pelayanan Pendidikan Penyelenggaraan Bantuan Operasional Sekolah</td>
  </tr>
</table>

<table class="data">
  <thead>
    <tr>
      <th colspan="2">PENDAPATAN</th>
      <th colspan="2">BELANJA</th>
    </tr>
    <tr>
      <th>Kode Rekening</th>
      <th style="width: 22%;">Jumlah</th>
      <th>Kode Rekening</th>
      <th style="width: 22%;">Jumlah</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>1. {{ $d['nama_sumber'] }}</td>
      <td class="kanan">{{ number_format($d['agregat']['pendapatan_bos'], 0, ',', '.') }}</td>
      <td>5.2.1 Belanja Pegawai</td>
      <td class="kanan">{{ number_format($d['agregat']['belanja']['pegawai'], 0, ',', '.') }}</td>
    </tr>
    <tr>
      <td></td>
      <td></td>
      <td>5.2.2 Belanja Barang Dan Jasa</td>
      <td class="kanan">{{ number_format($d['agregat']['belanja']['barang_jasa'], 0, ',', '.') }}</td>
    </tr>
    <tr>
      <td></td>
      <td></td>
      <td>5.2.3 Belanja Modal</td>
      <td class="kanan">{{ number_format($d['agregat']['belanja']['modal'], 0, ',', '.') }}</td>
    </tr>
    <tr class="tebal">
      <td>Jumlah</td>
      <td class="kanan">{{ number_format($d['agregat']['pendapatan_bos'], 0, ',', '.') }}</td>
      <td>Jumlah</td>
      <td class="kanan">{{ number_format($d['agregat']['belanja_total'], 0, ',', '.') }}</td>
    </tr>
  </tbody>
</table>

<table class="ttd">
  <tr>
    <td style="width: 50%;"></td>
    <td class="tengah">{{ $d['tempat'] }}, {{ $d['tanggal_laporan'] }}</td>
  </tr>
  <tr>
    <td></td>
    <td class="tengah">
      Kepala Sekolah,
      <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
