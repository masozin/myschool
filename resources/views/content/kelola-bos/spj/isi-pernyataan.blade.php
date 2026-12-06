@include('content.kelola-bos.spj.kop')

@php
  $saldoAwalTotal = $d['saldo_awal']['tunai'] + $d['saldo_awal']['bank'];
  $jmlPendapatan = $saldoAwalTotal + $d['agregat']['pendapatan_bos'];
  $rp = fn($n) => number_format($n, 0, ',', '.');
@endphp

<div class="judul">SURAT PERNYATAAN TANGGUNG JAWAB</div>
<div class="nomor">Nomor :
  {{ !empty($d['nomor_surat']['pernyataan']) ? $d['nomor_surat']['pernyataan'] : '900/........../' . $d['tahun'] }}</div>

<table class="plain">
  <tr>
    <td style="width: 5%;">1.</td>
    <td style="width: 38%;">Nama Satuan Pendidikan</td>
    <td style="width: 3%;">:</td>
    <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
  </tr>
  <tr>
    <td>2.</td>
    <td>Kode Organisasi</td>
    <td>:</td>
    <td>{{ $d['sekolah']->npsn ?? '' }}</td>
  </tr>
  <tr>
    <td>3.</td>
    <td>Nomor / Tanggal DPA SKPD</td>
    <td>:</td>
    <td>1.01.01.01.00.00.5.1 / 17 Oktober 2017</td>
  </tr>
  <tr>
    <td>4.</td>
    <td>Kegiatan</td>
    <td>:</td>
    <td>Manajemen Pelayanan Pendidikan Penyelenggaraan Bantuan Operasional Sekolah</td>
  </tr>
</table>

<p>Yang Bertanda tangan di bawah ini : Kepala {{ $d['detail']->nama_sekolah ?? '' }}</p>

<p>Menyatakan bahwa saya bertanggung jawab atas semua realisasi pendapatan yang telah diterima dan belanja yang
  telah dibayar kepada yang berhak menerima, yang dananya bersumber dari dana BOS dan digunakan langsung oleh
  Satuan Pendidikan pada bulan {{ $d['label_periode'] }} Tahun Anggaran {{ $d['tahun'] }} dengan rincian sebagai
  berikut.</p>

<div class="kanan tebal" style="margin-bottom: 2px;">Tahap {{ $d['tahap_romawi'] }}</div>

<table class="data" style="margin-top: 0;">
  <thead>
    <tr>
      <th colspan="2">PENDAPATAN</th>
      <th colspan="2">BELANJA</th>
    </tr>
    <tr>
      <th>KODE REKENING</th>
      <th style="width: 20%;">JUMLAH</th>
      <th>KODE REKENING</th>
      <th style="width: 20%;">JUMLAH</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Saldo Awal</td>
      <td class="kanan">{{ $rp($saldoAwalTotal) }}</td>
      <td>5.2.1 Belanja Pegawai</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['pegawai']) }}</td>
    </tr>
    <tr>
      <td>Pendapatan {{ $d['nama_sumber'] }}</td>
      <td class="kanan">{{ $rp($d['agregat']['pendapatan_bos']) }}</td>
      <td>5.2.2 Belanja Barang Dan Jasa</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['barang_jasa']) }}</td>
    </tr>
    <tr>
      <td></td>
      <td></td>
      <td>5.2.3 Belanja Modal</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['modal']) }}</td>
    </tr>
    <tr class="tebal">
      <td>Jumlah Pendapatan</td>
      <td class="kanan">{{ $rp($jmlPendapatan) }}</td>
      <td>Jumlah Belanja</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja_total']) }}</td>
    </tr>
  </tbody>
</table>

<p>Bukti - bukti pendapatan dan/atau belanja di atas disimpan sesuai ketentuan yang berlaku untuk kelengkapan
  administrasi dan keperluan pemeriksaan aparat pengawas. Pernyataan ini saya buat dengan sebenar-benarnya,
  apabila di kemudian hari dinyatakan tidak benar dan menimbulkan kerugian daerah, saya bersedia bertanggung
  jawab sepenuhnya atas kerugian daerah dimaksud dan bersedia dituntut penggantian sesuai dengan ketentuan
  peraturan perundang-undangan.</p>

<p>Demikian surat pernyataan ini dibuat dengan sebenarnya.</p>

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
