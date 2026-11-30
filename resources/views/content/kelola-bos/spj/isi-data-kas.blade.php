@php
  $rp = fn($n) => $n == 0 ? '-' : number_format($n, 0, ',', '.');
  $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $bulanTahap = $d['tahap'] === 1 ? range(1, 6) : range(7, 12);
  $penerimaanTahap = 0.0;
  foreach ($bulanTahap as $m) {
    $penerimaanTahap += $d['kas'][$m]['masuk_bku'];
  }
  $bulanAkhir = $bulanTahap[count($bulanTahap) - 1];
  $pecahan = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];
@endphp

<div class="tengah tebal" style="font-size: 12.5pt; margin-bottom: 10px;">Data Berita Acara Penutupan BKU</div>

<table class="plain" style="margin-bottom: 10px;">
  <tr>
    <td style="width: 90px;">Tahap</td>
    <td style="width: 12px;">:</td>
    <td style="width: 260px;">{{ $d['tahap_romawi'] }}</td>
    <td style="width: 110px;">Penerimaan</td>
    <td style="width: 12px;">:</td>
    <td style="width: 160px;">{{ number_format($penerimaanTahap, 0, ',', '.') }}</td>
    <td style="width: 100px;">Saldo Tunai</td>
    <td style="width: 12px;">:</td>
    <td>{{ $rp($d['kas'][$bulanAkhir]['saldo_tunai']) }}</td>
  </tr>
  <tr>
    <td>Tahun</td>
    <td>:</td>
    <td>{{ $d['tahun'] }}</td>
    <td>Tanggal</td>
    <td>:</td>
    <td>{{ $d['tanggal_penerimaan'] ? \Carbon\Carbon::parse($d['tanggal_penerimaan'])->locale('id')->translatedFormat('j F Y') : '-' }}</td>
    <td>Saldo Bank</td>
    <td>:</td>
    <td>{{ $rp($d['kas'][$bulanAkhir]['saldo_bank']) }}</td>
  </tr>
</table>

<table class="data rapat">
  <thead>
    <tr>
      <th rowspan="2">Bulan</th>
      <th rowspan="2">Penerimaan BKU</th>
      <th rowspan="2">Pengeluaran BKU</th>
      <th rowspan="2">Saldo BKU</th>
      <th rowspan="2">Penerimaan Tunai</th>
      <th rowspan="2">Pengeluaran Tunai</th>
      <th rowspan="2">Saldo Tunai</th>
      <th rowspan="2">Saldo Bank</th>
      <th rowspan="2">Tgl Penutupan Kas</th>
      <th colspan="10">Rincian Pecahan Uang (diisi manual)</th>
    </tr>
    <tr>
      @foreach ($pecahan as $p)
        <th>{{ number_format($p, 0, ',', '.') }}</th>
      @endforeach
    </tr>
  </thead>
  <tbody>
    @foreach ($bulanTahap as $m)
      @php $kas = $d['kas'][$m]; @endphp
      <tr>
        <td>{{ $namaBulan[$m] }}</td>
        <td class="kanan">{{ $rp($kas['masuk_bku']) }}</td>
        <td class="kanan">{{ $rp($kas['keluar_bku']) }}</td>
        <td class="kanan">{{ $rp($kas['saldo_total']) }}</td>
        <td class="kanan">{{ $rp($kas['masuk_tunai']) }}</td>
        <td class="kanan">{{ $rp($kas['keluar_tunai']) }}</td>
        <td class="kanan">{{ $rp($kas['saldo_tunai']) }}</td>
        <td class="kanan">{{ $rp($kas['saldo_bank']) }}</td>
        <td class="tengah">{{ $kas['tanggal_tutup']->format('d/m/Y') }}</td>
        @foreach ($pecahan as $p)
          <td></td>
        @endforeach
      </tr>
    @endforeach
  </tbody>
</table>
