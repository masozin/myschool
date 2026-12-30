@php
  $rp = fn($n) => $n == 0 ? '-' : number_format($n, 0, ',', '.');
  $t = $d['pajak_rekap']['total'];
  $jumlahPajak = $t['sspd'] + $t['pph'] + $t['ppn'];
  $kolomPajak = $d['pajak_rekap']['kolom'] ?? [];
  $lebarPajak = $d['pajak_rekap']['lebar_kolom_pajak'] ?? 12;
@endphp

<div class="tengah tebal" style="font-size: 12.5pt;">REKAP PAJAK</div>
<div class="tengah tebal">{{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>
<div class="tengah" style="margin-bottom: 12px;">Tahap {{ $d['tahap_romawi'] }} ({{ $d['label_periode'] }})
  Tahun Anggaran {{ $d['tahun'] }}</div>

<p>Jumlah Pajak : <span class="tebal">Rp {{ number_format($jumlahPajak, 0, ',', '.') }}</span></p>

<table class="data {{ count($kolomPajak) > 3 ? 'rapat' : '' }}">
  <thead>
    <tr>
      <th style="width: 4%;">No</th>
      <th style="width: 12%;">Tanggal Transaksi</th>
      <th style="width: 11%;">No. Kode Bukti</th>
      <th>Uraian</th>
      <th style="width: 12%;">Pengeluaran</th>
      @foreach ($kolomPajak as $kolom)
        <th style="width: {{ $lebarPajak }}%;">{{ $kolom['label'] }}</th>
      @endforeach
      <th style="width: 11%;">Keterangan</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($d['pajak_rekap']['baris'] as $g)
      <tr>
        <td class="tengah">{{ $loop->iteration }}</td>
        <td class="tengah">{{ $g['tanggal'] ?? '-' }}</td>
        <td class="tengah">{{ $g['no_bukti'] ?? '-' }}</td>
        <td>{{ $g['uraian'] }}</td>
        <td class="kanan">{{ $rp($g['pengeluaran']) }}</td>
        @foreach ($kolomPajak as $kolom)
          <td class="kanan">{{ $rp($g['pajak'][$kolom['kunci']] ?? 0) }}</td>
        @endforeach
        <td class="tengah">{{ $g['keterangan_siplah'] ?? '' }}</td>
      </tr>
    @empty
      <tr>
        <td colspan="{{ 6 + count($kolomPajak) }}" class="tengah">Tidak ada belanja kena pajak pada tahap ini.</td>
      </tr>
    @endforelse
    <tr class="tebal">
      <td colspan="4">JUMLAH</td>
      <td class="kanan">{{ $rp($t['pengeluaran']) }}</td>
      @foreach ($kolomPajak as $kolom)
        <td class="kanan">{{ $rp($t['pajak'][$kolom['kunci']] ?? 0) }}</td>
      @endforeach
      <td></td>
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
