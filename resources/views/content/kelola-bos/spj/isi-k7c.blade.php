@php
  $rp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.');
  $namaBulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  $namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  $bulanTahap = $d['tahap'] === 1 ? range(1, 6) : range(7, 12);
  $eja = fn($n) => str_replace(' Rupiah', '', \App\Support\Terbilang::rupiah($n));
@endphp

@foreach ($bulanTahap as $m)
  @php
    $kas = $d['kas'][$m];
    $tutup = $kas['tanggal_tutup'];
    $jumlahHitung = $kas['saldo_tunai'] + $kas['saldo_bank'];
  @endphp
  <div class="halaman">
    <div class="kanan" style="font-size: 10pt;">Formulir BOS K7c<br>Bulan: {{ $namaBulan[$m] }} {{ $d['tahun'] }}
    </div>

    <div class="judul" style="text-decoration: none; font-size: 13pt;">BERITA ACARA PEMERIKSAAN KAS</div>

    <p>Pada hari {{ $namaHari[$tutup->dayOfWeek] }} Tanggal {{ $eja((int) $tutup->format('j')) }} Bulan
      {{ $namaBulan[$m] }} Tahun {{ $eja($d['tahun']) }}, yang bertanda tangan di bawah ini, Kepala Sekolah
      {{ $d['detail']->nama_sekolah ?? '' }} yang ditunjuk berdasarkan Surat Keputusan Nomor ………………………
      tanggal ……………………</p>

    <table class="plain" style="margin-left: 24px;">
      <tr>
        <td style="width: 90px;">Nama</td>
        <td>: {{ $d['ttd']['kepala']['nama'] ?? '' }}</td>
      </tr>
      <tr>
        <td>Jabatan</td>
        <td>: Kepala Sekolah</td>
      </tr>
    </table>

    <p>Melakukan Pemeriksaan Kas Kepada :</p>
    <table class="plain" style="margin-left: 24px;">
      <tr>
        <td style="width: 90px;">Nama</td>
        <td>: {{ $d['ttd']['bendahara']['nama'] ?? '' }}</td>
      </tr>
      <tr>
        <td>Jabatan</td>
        <td>: Bendahara Sekolah</td>
      </tr>
    </table>

    <p>Yang berdasarkan Surat Keputusan Nomor …………………… tanggal …………………… ditugaskan dengan pengurusan uang
      Bantuan Operasional Sekolah (BOS).</p>

    <p>Berdasarkan pemeriksaan kas serta bukti-bukti dalam pengurusan itu, kami menemui kenyataan sebagai
      berikut :</p>

    <p>Jumlah uang yang dihitung di hadapan Bendahara / Pemegang Kas adalah :</p>
    <table class="plain" style="margin-left: 24px;">
      <tr>
        <td style="width: 340px;">a. Kas Tunai (Uang kertas bank, uang logam)</td>
        <td style="width: 12px;">:</td>
        <td>{{ $rp($kas['saldo_tunai']) }}</td>
      </tr>
      <tr>
        <td>b. Saldo Bank</td>
        <td>:</td>
        <td>{{ $rp($kas['saldo_bank']) }}</td>
      </tr>
      <tr>
        <td>c. Surat berharga dll</td>
        <td>:</td>
        <td>{{ $rp(0) }}</td>
      </tr>
      <tr class="tebal">
        <td>Jumlah</td>
        <td>:</td>
        <td>{{ $rp($jumlahHitung) }}</td>
      </tr>
      <tr>
        <td>Saldo uang menurut Buku Kas Umum (BKU)</td>
        <td>:</td>
        <td>{{ $rp($kas['saldo_total']) }}</td>
      </tr>
      <tr class="tebal">
        <td>Selisih</td>
        <td>:</td>
        <td>{{ $rp($jumlahHitung - $kas['saldo_total']) }}</td>
      </tr>
    </table>

    <table class="ttd">
      <tr>
        <td style="width: 50%;"></td>
        <td class="tengah">{{ $d['tempat'] }}, {{ $tutup->locale('id')->translatedFormat('j F Y') }}</td>
      </tr>
      <tr>
        <td class="tengah">
          Yang Diperiksa,<br>
          Bendahara / Pemegang Kas
          <div class="nama-ttd">{{ $d['ttd']['bendahara']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['bendahara']['nip'] ?? '-' }}
        </td>
        <td class="tengah">
          Yang Memeriksa,<br>
          Kepala Sekolah
          <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
          NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
        </td>
      </tr>
    </table>
  </div>
@endforeach
