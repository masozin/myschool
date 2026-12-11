@php
  $rp = fn($n) => number_format($n, 0, ',', '.');
  $awalTotal = $d['saldo_awal']['tunai'] + $d['saldo_awal']['bank'];
  $bunga = $d['agregat']['bunga_bank'];
  $pajakBunga = $d['agregat']['pajak_bunga'];
  $jumlahPenerimaan = $awalTotal + $d['agregat']['pendapatan_bos'] + $bunga;
  $totalPengeluaran = $d['agregat']['belanja_total'] + $pajakBunga;
  $saldoTahap = $jumlahPenerimaan - $totalPengeluaran;
  $ketSaldo = $d['saldo_akhir']['tunai'] > 0 && $d['saldo_akhir']['bank'] > 0
      ? 'Saldo Tunai dan Bank'
      : ($d['saldo_akhir']['bank'] > 0 ? 'Saldo Bank' : ($d['saldo_akhir']['tunai'] > 0 ? 'Saldo Tunai' : '-'));
@endphp

<div class="tengah tebal" style="font-size: 12pt;">FORMAT BPK V.2022</div>
<div class="tengah tebal">DANA BANTUAN OPERASIONAL SEKOLAH (BOS)</div>
<div class="tengah tebal" style="margin-bottom: 10px;">Tahap {{ $d['tahap_romawi'] }} TAHUN ANGGARAN
  {{ $d['tahun'] }}</div>

{{-- Tabel dipecah dua tumpuk (penerimaan di atas,
     pengeluaran & saldo di bawah) agar semua kolom
     terlihat dalam satu halaman mendatar. --}}
<div class="tebal" style="font-size: 9pt;">A. Penerimaan</div>
<table class="data rapat" style="font-size: 7.5pt; margin-top: 2px;">
  <thead>
    <tr>
      <th>No</th>
      <th>Sekolah</th>
      <th>NPSN</th>
      <th>Status</th>
      <th>Kecamatan</th>
      <th>Nomor Rekening</th>
      <th>Nama Bank</th>
      <th>Saldo Tahap Sebelumnya — Murni Dana BOS</th>
      <th>Saldo Tahap Sebelumnya — Jasa Giro (setelah pajak)</th>
      <th>Jumlah Saldo Sebelumnya</th>
      <th>Jasa Giro Tahap Ini</th>
      <th>Pajak Jasa Giro</th>
      <th>Jasa Giro Bersih</th>
      <th>Penerimaan Murni Dana BOS</th>
      <th>Jumlah Penerimaan Dana</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
      <td>{{ $d['sekolah']->npsn ?? '' }}</td>
      <td class="tengah">-</td>
      <td>{{ $d['detail']?->district?->name }}</td>
      <td class="tengah">-</td>
      <td class="tengah">-</td>
      <td class="kanan">{{ $rp($awalTotal) }}</td>
      <td class="kanan">{{ $rp(0) }}</td>
      <td class="kanan">{{ $rp($awalTotal) }}</td>
      <td class="kanan">{{ $rp($bunga) }}</td>
      <td class="kanan">{{ $rp($pajakBunga) }}</td>
      <td class="kanan">{{ $rp($bunga - $pajakBunga) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['pendapatan_bos']) }}</td>
      <td class="kanan">{{ $rp($jumlahPenerimaan) }}</td>
    </tr>
  </tbody>
</table>

<div class="tebal" style="font-size: 9pt; margin-top: 10px;">B. Pengeluaran dan Saldo</div>
<table class="data rapat" style="font-size: 7.5pt; margin-top: 2px;">
  <thead>
    <tr>
      <th>No</th>
      <th>Sekolah</th>
      <th>Belanja Pegawai</th>
      <th>Belanja Barang (Bukan Modal) dan Jasa</th>
      <th>Belanja Modal</th>
      <th>Jumlah Pengeluaran Murni Dana BOS</th>
      <th>Setor Jasa Giro</th>
      <th>Total Pengeluaran</th>
      <th>Saldo Tahap {{ $d['tahap_romawi'] }}</th>
      <th>Keterangan Saldo</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['pegawai']) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['barang_jasa']) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['modal']) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja_total']) }}</td>
      <td class="kanan">{{ $rp($pajakBunga) }}</td>
      <td class="kanan">{{ $rp($totalPengeluaran) }}</td>
      <td class="kanan">{{ $rp($saldoTahap) }}</td>
      <td>{{ $ketSaldo }}</td>
    </tr>
  </tbody>
</table>

<p style="font-size: 8.5pt;">Catatan: kolom Status, Nomor Rekening, dan Nama Bank belum tersedia di data aplikasi
  sehingga dikosongkan. Saldo tahap sebelumnya seluruhnya ditampilkan sebagai saldo murni dana BOS.</p>

<table class="ttd">
  <tr>
    <td style="width: 50%;">
      Kepala Sekolah
      <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
    </td>
    <td>
      {{ $d['tempat'] }}, {{ $d['tanggal_laporan'] }}<br>
      Bendahara
      <div class="nama-ttd">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
