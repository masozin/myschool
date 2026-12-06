@php
  $rp = fn($n) => number_format($n, 0, ',', '.');
  $awal = $d['saldo_awal'];
  $akhir = $d['saldo_akhir'];
  $awalTotal = $awal['tunai'] + $awal['bank'];
  $akhirTotal = $akhir['tunai'] + $akhir['bank'];
  $bunga = $d['agregat']['bunga_bank'];
  $pajakBunga = $d['agregat']['pajak_bunga'];
  $pajak = $d['pajak_total'];
  $totalPenerimaan = $d['agregat']['pendapatan_bos'] + ($bunga - $pajakBunga) + $pajak['semua'];
  $totalPengeluaran = $d['agregat']['belanja_total'] + $pajak['semua'];
  $saldoHitung = $awalTotal + $totalPenerimaan - $totalPengeluaran;
  $cek = abs($saldoHitung - $akhirTotal) < 0.01 ? 'TRUE' : 'FALSE';
@endphp

<div class="tengah tebal" style="font-size: 12pt;">FORMAT BPK V.2024</div>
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
      <th>NPSN</th>
      <th>Nama Sekolah</th>
      <th>Saldo Awal Tunai</th>
      <th>Saldo Awal Bank</th>
      <th>Total Saldo Awal BKU</th>
      <th>Jumlah Siswa</th>
      <th>Dana {{ $d['nama_sumber'] }} Tahap {{ $d['tahap_romawi'] }}</th>
      <th>Pendapatan Jasa Giro</th>
      <th>Pajak Atas Jasa Giro</th>
      <th>Jasa Giro Bersih</th>
      <th>PPH</th>
      <th>PPN</th>
      <th>Pajak Daerah</th>
      <th>Total Penerimaan</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>{{ $d['sekolah']->npsn ?? '' }}</td>
      <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
      <td class="kanan">{{ $rp($awal['tunai']) }}</td>
      <td class="kanan">{{ $rp($awal['bank']) }}</td>
      <td class="kanan">{{ $rp($awalTotal) }}</td>
      <td class="tengah">{{ $d['jumlah_siswa'] }}</td>
      <td class="kanan">{{ $rp($d['agregat']['pendapatan_bos']) }}</td>
      <td class="kanan">{{ $rp($bunga) }}</td>
      <td class="kanan">{{ $rp($pajakBunga) }}</td>
      <td class="kanan">{{ $rp($bunga - $pajakBunga) }}</td>
      <td class="kanan">{{ $rp($pajak['pph']) }}</td>
      <td class="kanan">{{ $rp($pajak['ppn']) }}</td>
      <td class="kanan">{{ $rp($pajak['sspd']) }}</td>
      <td class="kanan">{{ $rp($totalPenerimaan) }}</td>
    </tr>
  </tbody>
</table>

<div class="tebal" style="font-size: 9pt; margin-top: 10px;">B. Pengeluaran dan Saldo Akhir</div>
<table class="data rapat" style="font-size: 7.5pt; margin-top: 2px;">
  <thead>
    <tr>
      <th>No</th>
      <th>Nama Sekolah</th>
      <th>Belanja Pegawai</th>
      <th>Belanja Barang dan Jasa</th>
      <th>Belanja Modal</th>
      <th>PPH Disetor</th>
      <th>PPN Disetor</th>
      <th>Pajak Daerah Disetor</th>
      <th>Total Pengeluaran</th>
      <th>Saldo Akhir Tahap {{ $d['tahap_romawi'] }} BKU Sekolah</th>
      <th>CEK</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>{{ $d['detail']->nama_sekolah ?? '' }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['pegawai']) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['barang_jasa']) }}</td>
      <td class="kanan">{{ $rp($d['agregat']['belanja']['modal']) }}</td>
      <td class="kanan">{{ $rp($pajak['pph']) }}</td>
      <td class="kanan">{{ $rp($pajak['ppn']) }}</td>
      <td class="kanan">{{ $rp($pajak['sspd']) }}</td>
      <td class="kanan">{{ $rp($totalPengeluaran) }}</td>
      <td class="kanan">{{ $rp($akhirTotal) }}</td>
      <td class="tengah">{{ $cek }}</td>
    </tr>
  </tbody>
</table>

<p style="font-size: 8.5pt;">Catatan: pajak yang disetor ditampilkan sebesar pajak yang diterima pada tahap
  yang sama. Jumlah siswa dihitung dari anggota rombel aktif pada tahun pelajaran yang beririsan dengan tahun
  anggaran ini.</p>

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
