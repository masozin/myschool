@php
  $rp = fn($n) => $n == 0 ? '-' : number_format($n, 0, ',', '.');
  $t = $d['pajak_rekap']['total'];
  $jumlahPajak = $t['sspd'] + $t['pph'] + $t['ppn'];
@endphp

<div class="tengah tebal" style="font-size: 12.5pt;">REKAP PAJAK</div>
<div class="tengah tebal">{{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>
<div class="tengah" style="margin-bottom: 12px;">Tahap {{ $d['tahap_romawi'] }} ({{ $d['label_periode'] }})
  Tahun Anggaran {{ $d['tahun'] }}</div>

<p>Jumlah Pajak : <span class="tebal">Rp {{ number_format($jumlahPajak, 0, ',', '.') }}</span></p>

<table class="data">
  <thead>
    <tr>
      <th style="width: 6%;">No</th>
      <th>Uraian</th>
      <th style="width: 17%;">Pengeluaran</th>
      <th style="width: 14%;">SSPD</th>
      <th style="width: 14%;">PPh</th>
      <th style="width: 14%;">PPN</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($d['pajak_rekap']['baris'] as $g)
      <tr>
        <td class="tengah">{{ $loop->iteration }}</td>
        <td>{{ $g['uraian'] }}</td>
        <td class="kanan">{{ $rp($g['pengeluaran']) }}</td>
        <td class="kanan">{{ $rp($g['sspd']) }}</td>
        <td class="kanan">{{ $rp($g['pph']) }}</td>
        <td class="kanan">{{ $rp($g['ppn']) }}</td>
      </tr>
    @empty
      <tr>
        <td colspan="6" class="tengah">Tidak ada belanja kena pajak pada tahap ini.</td>
      </tr>
    @endforelse
    <tr class="tebal">
      <td colspan="2">JUMLAH</td>
      <td class="kanan">{{ $rp($t['pengeluaran']) }}</td>
      <td class="kanan">{{ $rp($t['sspd']) }}</td>
      <td class="kanan">{{ $rp($t['pph']) }}</td>
      <td class="kanan">{{ $rp($t['ppn']) }}</td>
    </tr>
  </tbody>
</table>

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
      Bendahara
      <div class="nama-ttd">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
