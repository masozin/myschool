@php
  $rp = fn($n) => $n == 0 ? '-' : number_format($n, 0, ',', '.');
  $r1 = $d['realisasi'][1];
  $r2 = $d['realisasi'][2];
  // Kolom JUMLAH: arus (pendapatan/penggunaan) dijumlah
  // dua tahap; saldo adalah posisi — jumlahnya posisi
  // awal tahun (untuk A) atau akhir tahun (untuk D).
  $barisUtama = function ($label, $ambil, $mode = 'alir') use ($r1, $r2) {
      $v1 = $ambil($r1);
      $v2 = $ambil($r2);
      $jumlah = $mode === 'awal' ? $v1 : ($mode === 'akhir' ? $v2 : $v1 + $v2);
      return [$label, $v1, $v2, $jumlah];
  };
  $saldoAwal = fn($r) => $r['saldo_awal']['tunai'] + $r['saldo_awal']['bank'];
  $pendapatan = fn($r) => $r['agregat']['pendapatan_bos'] + $r['agregat']['bunga_bank'];
  $penggunaan = fn($r) => $r['agregat']['belanja_total'] + $r['agregat']['pajak_bunga'] + $r['agregat']['pemindahbukuan'];
  $saldoAkhir = fn($r) => $r['saldo_akhir']['tunai'] + $r['saldo_akhir']['bank'];
  $labelKelompok = ['pegawai' => 'BELANJA PEGAWAI', 'barang_jasa' => 'BELANJA BARANG DAN JASA', 'modal' => 'BELANJA MODAL'];
@endphp

<div class="tengah tebal" style="font-size: 12.5pt;">RINCIAN PENDAPATAN DAN BELANJA DANA BOS</div>
<div class="tengah tebal">TAHUN {{ $d['tahun'] }}</div>
<div class="tengah tebal" style="margin-bottom: 12px;">PADA {{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>

<table class="data">
  <thead>
    <tr>
      <th style="width: 6%;">NO</th>
      <th>URAIAN</th>
      <th style="width: 17%;">TAHAP I</th>
      <th style="width: 17%;">TAHAP II</th>
      <th style="width: 17%;">JUMLAH</th>
    </tr>
  </thead>
  <tbody>
    @foreach ([
        $barisUtama('A. SALDO AWAL', $saldoAwal, 'awal'),
        $barisUtama('1. KAS TUNAI', fn($r) => $r['saldo_awal']['tunai'], 'awal'),
        $barisUtama('2. KAS DI BANK', fn($r) => $r['saldo_awal']['bank'], 'awal'),
        $barisUtama('B. PENDAPATAN', $pendapatan),
        $barisUtama('1. PENDAPATAN ' . strtoupper($d['nama_sumber']), fn($r) => $r['agregat']['pendapatan_bos']),
        $barisUtama('2. PENDAPATAN BUNGA BANK - REKENING BOS', fn($r) => $r['agregat']['bunga_bank']),
        $barisUtama('C. PENGGUNAAN', $penggunaan),
        $barisUtama('1. BELANJA PEGAWAI', fn($r) => $r['agregat']['belanja']['pegawai']),
        $barisUtama('2. BELANJA BARANG DAN JASA', fn($r) => $r['agregat']['belanja']['barang_jasa']),
        $barisUtama('3. BELANJA MODAL', fn($r) => $r['agregat']['belanja']['modal']),
        $barisUtama('4. BUNGA', fn($r) => 0.0),
        $barisUtama('5. PAJAK BANK', fn($r) => $r['agregat']['pajak_bunga']),
        $barisUtama('6. PEMINDAH BUKUAN/TRANSFER KE KAS DAERAH', fn($r) => $r['agregat']['pemindahbukuan']),
        $barisUtama('D. SISA DANA (A + B - C)', $saldoAkhir, 'akhir'),
        $barisUtama('1. KAS TUNAI', fn($r) => $r['saldo_akhir']['tunai'], 'akhir'),
        $barisUtama('2. KAS DI BANK', fn($r) => $r['saldo_akhir']['bank'], 'akhir'),
    ] as $b)
      @php $utama = in_array($b[0][0], ['A', 'B', 'C', 'D'], true); @endphp
      <tr @if ($utama) class="tebal" @endif>
        <td class="tengah">{{ explode('.', $b[0])[0] }}</td>
        <td>{{ $b[0] }}</td>
        <td class="kanan">{{ $rp($b[1]) }}</td>
        <td class="kanan">{{ $rp($b[2]) }}</td>
        <td class="kanan">{{ $rp($b[3]) }}</td>
      </tr>
    @endforeach
  </tbody>
</table>

<p class="tebal" style="margin-top: 16px;">Rincian Belanja Dana BOS sebagai berikut :</p>

<table class="data">
  <thead>
    <tr>
      <th style="width: 6%;">NO</th>
      <th>URAIAN</th>
      <th style="width: 17%;">TAHAP I</th>
      <th style="width: 17%;">TAHAP II</th>
      <th style="width: 17%;">JUMLAH</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($labelKelompok as $kel => $label)
      <tr class="tebal">
        <td class="tengah">{{ $loop->iteration }}</td>
        <td>{{ $label }}</td>
        <td class="kanan">{{ $rp($r1['agregat']['belanja'][$kel]) }}</td>
        <td class="kanan">{{ $rp($r2['agregat']['belanja'][$kel]) }}</td>
        <td class="kanan">{{ $rp($r1['agregat']['belanja'][$kel] + $r2['agregat']['belanja'][$kel]) }}</td>
      </tr>
      @foreach ($d['rincian_gabungan'][$kel] as $r)
        <tr>
          <td class="tengah">{{ $loop->iteration }}</td>
          <td>{{ $r['nama'] }}</td>
          <td class="kanan">{{ $rp($r[1]) }}</td>
          <td class="kanan">{{ $rp($r[2]) }}</td>
          <td class="kanan">{{ $rp($r[1] + $r[2]) }}</td>
        </tr>
      @endforeach
    @endforeach
    <tr class="tebal">
      <td colspan="2">JUMLAH PENGGUNAAN DANA :</td>
      <td class="kanan">{{ $rp($penggunaan($r1)) }}</td>
      <td class="kanan">{{ $rp($penggunaan($r2)) }}</td>
      <td class="kanan">{{ $rp($penggunaan($r1) + $penggunaan($r2)) }}</td>
    </tr>
  </tbody>
</table>

<p style="margin-top: 14px;">Keterangan<br>
  1. Penggunaan Belanja dari dana BOS disesuaikan dengan peraturan yang berlaku.<br>
  2. Agar dapat dikonsolidasikan dalam Laporan Keuangan Pemerintah Kabupaten {{ $d['nama_kabupaten'] }},
  susunan Rekening Belanja sesuai dengan Bagan Akun Standar (BAS) pada Peraturan Menteri Dalam Negeri Nomor 64
  Tahun 2013 Tentang Penerapan Standar Akuntansi Pemerintahan Berbasis Akrual pada Pemerintah Daerah.</p>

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
      Penanggung Jawab Kegiatan/Bendahara
      <div class="nama-ttd">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
