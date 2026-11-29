@php
  $rp = fn($n) => number_format($n, 0, ',', '.');
  $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $bulanTahap = $d['tahap'] === 1 ? range(1, 6) : range(7, 12);
  $titik = fn($w) => '<span style="display: inline-block; width: ' . $w . 'px; border-bottom: 1px dotted #000;">&nbsp;</span>';
  $kertas = [100000, 50000, 20000, 10000, 5000, 2000, 1000];
  $logam = [1000, 500, 200, 100];
  $auto = $d['pecahan_otomatis'] ?? false;
@endphp

@foreach ($bulanTahap as $m)
  @php
    $kas = $d['kas'][$m];
    // Register penutupan kas adalah buku kas TUNAI:
    // D = saldo awal tunai + penerimaan tunai kumulatif
    // tahun berjalan, K = pengeluaran tunai kumulatif.
    $totalD = $d['saldo_awal']['tunai'] + $kas['kumulatif_masuk_tunai'];
    $totalK = $kas['kumulatif_keluar_tunai'];
    $saldoBuku = $totalD - $totalK;
    $tutupLalu = $kas['tanggal_tutup']->copy()->subMonth()->endOfMonth();
    // Mode otomatis: pecah saldo tunai ke pecahan uang
    // (serakah dari pecahan terbesar; sisa di bawah
    // pecahan terkecil tampil sebagai perbedaan).
    $pecah = [];
    $subA = 0;
    $subB = 0;
    $jumlah1 = 0;
    $jumlah12 = 0;
    $perbedaan = 0;
    if ($auto) {
      $sisa = (int) round($kas['saldo_tunai']);
      foreach ($kertas as $p) {
        $pecah[$p] = intdiv($sisa, $p);
        $sisa -= $pecah[$p] * $p;
        $subA += $pecah[$p] * $p;
      }
      foreach ($logam as $p) {
        $pecah['L' . $p] = intdiv($sisa, $p);
        $sisa -= $pecah['L' . $p] * $p;
        $subB += $pecah['L' . $p] * $p;
      }
      $jumlah1 = $subA + $subB;
      $jumlah12 = $jumlah1 + $kas['saldo_bank'];
      $perbedaan = $saldoBuku - $jumlah12;
    }
  @endphp
  <div class="halaman">
    <div class="kanan" style="font-size: 10.5pt;">Formulir BOS K7B</div>

    <div class="tengah tebal" style="font-size: 13pt; margin: 4px 0 10px;">REGISTER PENUTUPAN KAS</div>

    <table class="plain">
      <tr>
        <td style="width: 300px;">Tanggal Penutupan Kas</td>
        <td style="width: 12px;">:</td>
        <td>{{ $kas['tanggal_tutup']->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td>Nama Penutup Kas ( Pemegang Kas )</td>
        <td>:</td>
        <td>{{ $d['ttd']['bendahara']['nama'] ?? '' }}</td>
      </tr>
      <tr>
        <td>Tanggal Penutupan Kas Yang Lalu</td>
        <td>:</td>
        <td>{{ $tutupLalu->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td>Jumlah Total Penerimaan BKU (D)</td>
        <td>:</td>
        <td>{{ $rp($totalD) }}</td>
      </tr>
      <tr>
        <td>Jumlah Total Pengeluaran BKU (K)</td>
        <td>:</td>
        <td>{{ $rp($totalK) }}</td>
      </tr>
      <tr class="tebal">
        <td>Saldo Buku Kas Umum (A = D - K)</td>
        <td>:</td>
        <td>Rp {{ $rp($saldoBuku) }}</td>
      </tr>
    </table>

    <p style="text-align: left; margin-top: 8px;">Saldo Kas (B) terdiri dari :</p>

    <table class="plain">
      <tr>
        <td style="width: 24px;">1</td>
        <td colspan="8">Kas Tunai</td>
      </tr>
      @foreach ($kertas as $p)
        <tr>
          <td>{{ $loop->first ? 'a' : '' }}</td>
          <td style="width: 168px;">Lembaran uang kertas</td>
          <td style="width: 62px;" class="kanan">{{ $rp($p) }}</td>
          <td style="width: 14px;" class="tengah">x</td>
          <td style="width: 58px;">
            @if ($auto)
              {{ $pecah[$p] }}
            @else
              {!! $titik(52) !!}
            @endif
          </td>
          <td style="width: 52px;">Lembar</td>
          <td style="width: 10px;">:</td>
          <td style="width: 24px;">Rp</td>
          <td>
            @if ($auto)
              {{ $rp($pecah[$p] * $p) }}
            @else
              {!! $titik(96) !!}
            @endif
          </td>
        </tr>
      @endforeach
      <tr>
        <td></td>
        <td colspan="5" class="kanan">Sub Jumlah ( a )</td>
        <td>:</td>
        <td>Rp</td>
        <td>
          @if ($auto)
            {{ $rp($subA) }}
          @else
            {!! $titik(96) !!}
          @endif
        </td>
      </tr>
      @foreach ($logam as $p)
        <tr>
          <td>{{ $loop->first ? 'b' : '' }}</td>
          <td>Keping Uang logam</td>
          <td class="kanan">{{ $rp($p) }}</td>
          <td class="tengah">x</td>
          <td>
            @if ($auto)
              {{ $pecah['L' . $p] }}
            @else
              {!! $titik(52) !!}
            @endif
          </td>
          <td>Keping</td>
          <td>:</td>
          <td>Rp</td>
          <td>
            @if ($auto)
              {{ $rp($pecah['L' . $p] * $p) }}
            @else
              {!! $titik(96) !!}
            @endif
          </td>
        </tr>
      @endforeach
      <tr>
        <td></td>
        <td colspan="5" class="kanan">Sub Jumlah ( b )</td>
        <td>:</td>
        <td>Rp</td>
        <td>
          @if ($auto)
            {{ $rp($subB) }}
          @else
            {!! $titik(96) !!}
          @endif
        </td>
      </tr>
      <tr>
        <td></td>
        <td colspan="5" class="kanan">Jumlah 1 ( a+b )</td>
        <td>:</td>
        <td>Rp</td>
        <td>
          @if ($auto)
            {{ $rp($jumlah1) }}
          @else
            {!! $titik(96) !!}
          @endif
        </td>
      </tr>
      <tr>
        <td>2</td>
        <td colspan="5">Saldo Bank</td>
        <td>:</td>
        <td colspan="2">{{ $kas['saldo_bank'] == 0 ? '-' : 'Rp ' . $rp($kas['saldo_bank']) }}</td>
      </tr>
      <tr>
        <td colspan="6">Saldo Kas (B = 1+2) &nbsp;&nbsp; Jumlah (1+2)</td>
        <td>:</td>
        <td>Rp</td>
        <td>
          @if ($auto)
            {{ $rp($jumlah12) }}
          @else
            {!! $titik(96) !!}
          @endif
        </td>
      </tr>
      <tr>
        <td colspan="6">Perbedaan (A - B)</td>
        <td>:</td>
        <td>Rp</td>
        <td>
          @if ($auto)
            {{ $rp($perbedaan) }}
          @else
            {!! $titik(96) !!}
          @endif
        </td>
      </tr>
    </table>
    <p style="text-align: left;">Tidak ada perbedaan antara Saldo BKU dan saldo Kas</p>

    <table class="ttd" style="margin-top: 12px;">
      <tr>
        <td style="width: 50%;"></td>
        <td class="tengah">{{ $d['tempat'] }},
          {{ $kas['tanggal_tutup']->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td class="tengah">
          Yang diperiksa<br>
          Bendahara/Pemegang Kas
          <div class="nama-ttd" style="margin-top: 40px;">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
        </td>
        <td class="tengah">
          Yang Memeriksa<br>
          Kepala Sekolah
          <div class="nama-ttd" style="margin-top: 40px;">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
        </td>
      </tr>
    </table>
  </div>
@endforeach
