@php
  $rp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
  $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $bulanTahap = $d['tahap'] === 1 ? range(1, 6) : range(7, 12);
  $saldoAwalTotal = $d['saldo_awal']['tunai'] + $d['saldo_awal']['bank'];
  $kertas = [100000, 50000, 20000, 10000, 5000, 2000, 1000];
  $logam = [1000, 500, 200, 100];
@endphp

@foreach ($bulanTahap as $m)
  @php
    $kas = $d['kas'][$m];
    $totalD = $saldoAwalTotal + $kas['kumulatif_masuk'];
    $totalK = $kas['kumulatif_keluar'];
    $tutupLalu = $kas['tanggal_tutup']->copy()->subMonth()->endOfMonth();
  @endphp
  <div class="halaman">
    <div class="kanan" style="font-size: 10pt;">Formulir BOS K7b<br>Bulan: {{ $namaBulan[$m] }} {{ $d['tahun'] }}
    </div>

    <div class="judul" style="text-decoration: none; font-size: 13pt;">REGISTER PENUTUPAN KAS</div>
    <div class="tengah" style="margin-bottom: 12px;">{{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>

    <table class="plain">
      <tr>
        <td style="width: 320px;">Tanggal Penutupan Kas*</td>
        <td style="width: 12px;">:</td>
        <td>{{ $kas['tanggal_tutup']->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td>Nama Penutup Kas (Pemegang Kas)*</td>
        <td>:</td>
        <td>{{ $d['ttd']['bendahara']['nama'] ?? '' }}</td>
      </tr>
      <tr>
        <td>Tanggal Penutupan Kas Yang Lalu*</td>
        <td>:</td>
        <td>{{ $tutupLalu->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td>Jumlah Total Penerimaan BKU (D)*</td>
        <td>:</td>
        <td>{{ $rp($totalD) }}</td>
      </tr>
      <tr>
        <td>Jumlah Total Pengeluaran BKU (K)*</td>
        <td>:</td>
        <td>{{ $rp($totalK) }}</td>
      </tr>
      <tr>
        <td class="tebal">Saldo Buku Kas Umum (A = D − K)*</td>
        <td>:</td>
        <td class="tebal">{{ $rp($totalD - $totalK) }}</td>
      </tr>
    </table>

    <p style="text-align: left;">Saldo Kas (B) terdiri dari :</p>
    <p style="text-align: left; margin-left: 18px;">1. Kas Tunai</p>
    <table class="plain" style="margin-left: 36px; width: 90%;">
      <tr>
        <td style="width: 26px;">a.</td>
        <td colspan="4">Lembaran uang kertas</td>
      </tr>
      @foreach ($kertas as $p)
        <tr>
          <td></td>
          <td style="width: 90px;">{{ number_format($p, 0, ',', '.') }}</td>
          <td style="width: 16px;">x</td>
          <td style="width: 110px;">………… Lembar *</td>
          <td>: Rp ……………………</td>
        </tr>
      @endforeach
      <tr>
        <td></td>
        <td colspan="3">Sub Jumlah (a)</td>
        <td>: Rp ……………………</td>
      </tr>
      <tr>
        <td>b.</td>
        <td colspan="4">Keping uang logam</td>
      </tr>
      @foreach ($logam as $p)
        <tr>
          <td></td>
          <td>{{ number_format($p, 0, ',', '.') }}</td>
          <td>x</td>
          <td>………… Keping *</td>
          <td>: Rp ……………………</td>
        </tr>
      @endforeach
      <tr>
        <td></td>
        <td colspan="3">Sub Jumlah (b)</td>
        <td>: Rp ……………………</td>
      </tr>
      <tr class="tebal">
        <td></td>
        <td colspan="3">Jumlah 1 (a + b)</td>
        <td>: Rp ……………………</td>
      </tr>
      <tr>
        <td>2.</td>
        <td colspan="3">Saldo Bank</td>
        <td>: {{ $rp($kas['saldo_bank']) }}</td>
      </tr>
      <tr class="tebal">
        <td></td>
        <td colspan="3">Jumlah (B)</td>
        <td>: Rp ……………………</td>
      </tr>
      <tr class="tebal">
        <td></td>
        <td colspan="3">Selisih (A − B)</td>
        <td>: Rp ……………………</td>
      </tr>
    </table>
    <p style="font-size: 9.5pt;">* Rincian pecahan uang diisi manual sesuai hasil penghitungan kas saat
      penutupan.</p>

    <table class="ttd">
      <tr>
        <td style="width: 50%;">
          Mengetahui,<br>
          Kepala Sekolah
          <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
        </td>
        <td>
          {{ $d['tempat'] }}, {{ $kas['tanggal_tutup']->locale('id')->translatedFormat('j F Y') }}<br>
          Pemegang Kas / Bendahara
          <div class="nama-ttd">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
        </td>
      </tr>
    </table>
  </div>
@endforeach
