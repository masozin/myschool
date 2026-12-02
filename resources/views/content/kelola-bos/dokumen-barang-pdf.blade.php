<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Dokumen Pembelian Barang</title>
  <style>
    @page {
      margin: 15mm 0;
    }

    body {
      font-family: 'DejaVu Sans', sans-serif;
      font-size: 11pt;
      color: #000;
      margin: 0 15mm 0 23mm;
    }

    .dokumen+.dokumen {
      page-break-before: always;
    }

    .kop {
      text-align: center;
      line-height: 1;
    }

    .kop .kop-tengah {
      text-align: center;
    }

    .kop .pem {
      font-size: 12pt;
      font-weight: bold;
    }

    .kop .dinas {
      font-size: 12pt;
      font-weight: bold;
    }

    .kop .sekolah {
      font-size: 14pt;
      font-weight: bold;
    }

    .kop .npsn {
      font-size: 10pt;
    }

    .kop .alamat {
      font-size: 8pt;
    }

    .kop img {
      width: 100%;
    }

    .kop .kop-tabel {
      width: 100%;
      border-collapse: collapse;
    }

    .kop .kop-tabel td {
      vertical-align: middle;
      padding: 0;
    }

    .kop .kop-logo {
      width: 78px;
    }

    .kop .kop-logo img {
      width: 72px;
    }

    .garis-kop {
      border-bottom: 4px double #000;
      margin: 6px 0 14px;
    }

    .judul {
      text-align: center;
      font-weight: bold;
      font-size: 12.5pt;
      text-decoration: underline;
      margin: 12px 0 2px;
    }

    .nomor {
      text-align: center;
      margin-bottom: 16px;
    }

    .kanan {
      text-align: right;
    }

    p {
      margin: 6px 0;
      text-align: justify;
    }

    table.plain {
      border-collapse: collapse;
      margin: 4px 0 4px 24px;
    }

    table.plain td {
      padding: 1px 4px;
      vertical-align: top;
    }

    table.meta {
      border-collapse: collapse;
      margin: 4px 0;
    }

    table.meta td {
      padding: 1px 4px;
      vertical-align: top;
    }

    table.daftar {
      width: 100%;
      border-collapse: collapse;
      margin: 10px 0;
      font-size: 10.5pt;
    }

    table.daftar th,
    table.daftar td {
      border: 1px solid #000;
      padding: 4px 6px;
      text-align: left;
      vertical-align: top;
    }

    table.daftar th {
      text-align: center;
    }

    table.daftar td.angka,
    table.daftar th.angka {
      text-align: right;
    }

    table.daftar td.tengah,
    table.daftar th.tengah {
      text-align: center;
    }

    table.daftar tr.jumlah td {
      font-weight: bold;
    }

    table.ttd {
      width: 100%;
      border-collapse: collapse;
      margin-top: 26px;
      font-size: 10.5pt;
    }

    table.ttd td {
      width: 50%;
      text-align: center;
      vertical-align: top;
      padding: 2px 6px;
    }

    .ruang-ttd td {
      height: 64px;
    }

    .nama-ttd {
      text-decoration: underline;
      font-weight: bold;
    }
  </style>
</head>

<body>
  @php
    $rp = fn($v) => number_format((float) $v, 0, ',', '.');
    $tgl = fn($t) => $t ? \Carbon\Carbon::parse($t)->locale('id')->translatedFormat('d F Y') : '-';
    $titik = '..............................';
    $namaKs = $d['ttd']['kepala']['nama'] ?? null;
    $nipKs = $d['ttd']['kepala']['nip'] ?? null;
  @endphp

  @if (in_array($jenis, ['pesanan', 'paket'], true))
    <div class="dokumen">
      @include('content.kelola-bos.spj.kop')

      <div class="kanan">{{ $d['tempat'] ? $d['tempat'] . ', ' : '' }}{{ $tgl($d['tanggal_pesanan']) }}</div>

      <table class="meta">
        <tr>
          <td style="width: 80px;">Nomor</td>
          <td>: {{ $d['nomor_pesanan'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>Lampiran</td>
          <td>: -</td>
        </tr>
        <tr>
          <td>Hal</td>
          <td>: Pemesanan Barang</td>
        </tr>
      </table>

      <p>Kepada<br>
        Yth, Pimpinan {{ $d['toko']['nama'] ?? 'Toko' }}<br>
        Di<br>
        Tempat</p>

      <p>Dengan Hormat.</p>

      <p>Sehubungan dengan adanya rencana pengadaan barang di {{ $d['nama_sekolah'] }} yang pendanaannya
        dari Dana {{ $d['nama_sumber'] ?? 'BOS' }} tahun {{ $d['tahun'] }} maka kami mengajukan pemesanan
        barang kepada saudara, di antaranya adalah sebagai berikut:</p>

      <table class="daftar">
        <thead>
          <tr>
            <th class="tengah" style="width: 36px;">No</th>
            <th>Nama</th>
            <th class="tengah" style="width: 130px;">Banyaknya</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['barang'] as $b)
            <tr>
              <td class="tengah">{{ $loop->iteration }}</td>
              <td>{{ $b['nama'] }}</td>
              <td class="tengah">{{ $b['volume_fmt'] }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <p>Dalam pelaksanaan pengadaan pesanan ini kami mohon saudara berpedoman pada standar/spesifikasi
        teknis belanja barang di sekolah {{ $d['nama_sekolah'] }}</p>

      <p>Demikian surat pesanan ini, atas perhatian dan kerjasamanya yang baik kami ucapkan terimakasih.</p>

      <table class="ttd">
        <tr>
          <td></td>
          <td>Hormat Kami,<br>Kepala Sekolah</td>
        </tr>
        <tr class="ruang-ttd">
          <td></td>
          <td></td>
        </tr>
        <tr>
          <td></td>
          <td>
            @if ($namaKs)
              <span class="nama-ttd">{{ $namaKs }}</span>
              @if ($nipKs)
                <br>NIP. {{ $nipKs }}
              @endif
            @endif
            @if (!$namaKs)
              {{ $titik }}
            @endif
          </td>
        </tr>
      </table>
    </div>
  @endif

  @if (in_array($jenis, ['negosiasi', 'paket'], true))
    <div class="dokumen">
      @include('content.kelola-bos.spj.kop')

      <div class="judul">BERITA ACARA NEGOSIASI</div>

      <p>Pada {{ $d['kalimat_tanggal_ba'] }} berlangsung negosiasi antara:</p>

      <table class="plain">
        <tr>
          <td style="width: 150px;">Nama</td>
          <td>: {{ $namaKs ?? $titik }}</td>
        </tr>
        <tr>
          <td>NIP</td>
          <td>: {{ $nipKs ?? '-' }}</td>
        </tr>
        <tr>
          <td>Jabatan</td>
          <td>: Kepala Sekolah</td>
        </tr>
        <tr>
          <td>Satuan Pendidikan</td>
          <td>: {{ $d['nama_sekolah'] }}</td>
        </tr>
      </table>

      <p>dengan</p>

      <table class="plain">
        <tr>
          <td style="width: 150px;">Nama Calon Penyedia</td>
          <td>: {{ $d['toko']['nama'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>Alamat Calon Penyedia</td>
          <td>: {{ $d['toko']['alamat'] ?? $titik }}</td>
        </tr>
      </table>

      <p>Atas pembelian unit barang, dan disepakati:</p>

      <table class="daftar">
        <thead>
          <tr>
            <th class="tengah" style="width: 36px;">No</th>
            <th>Barang</th>
            <th class="tengah" style="width: 70px;">Jumlah</th>
            <th class="angka" style="width: 110px;">Harga Penawaran</th>
            <th class="angka" style="width: 110px;">Harga Negosiasi</th>
            <th style="width: 60px;">Ket</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['barang'] as $b)
            <tr>
              <td class="tengah">{{ $loop->iteration }}</td>
              <td>{{ $b['nama'] }}</td>
              <td class="tengah">{{ $b['volume_fmt'] }}</td>
              <td class="angka">{{ $rp($b['jumlah']) }}</td>
              <td class="angka">{{ $rp($b['jumlah']) }}</td>
              <td></td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <p>Demikian berita acara negosiasi ini dibuat agar digunakan sebagaimana mestinya.</p>

      <table class="ttd">
        <tr>
          <td>PIHAK KEDUA</td>
          <td>PIHAK PERTAMA</td>
        </tr>
        <tr class="ruang-ttd">
          <td></td>
          <td></td>
        </tr>
        <tr>
          <td>
            @if ($d['toko']['pemilik'])
              <span class="nama-ttd">{{ $d['toko']['pemilik'] }}</span>
            @endif
            @if (!$d['toko']['pemilik'])
              {{ $titik }}
            @endif
          </td>
          <td>
            @if ($namaKs)
              <span class="nama-ttd">{{ $namaKs }}</span>
              @if ($nipKs)
                <br>NIP. {{ $nipKs }}
              @endif
            @endif
            @if (!$namaKs)
              {{ $titik }}
            @endif
          </td>
        </tr>
      </table>
    </div>
  @endif

  @if (in_array($jenis, ['bast', 'paket'], true))
    <div class="dokumen">
      @include('content.kelola-bos.spj.kop')

      <div class="judul">BERITA ACARA SERAH TERIMA</div>
      <div class="nomor">Nomor: {{ $d['nomor_bast'] ?? $titik }}</div>

      <p>Pada {{ $d['kalimat_tanggal_ba'] }} sesuai dengan:</p>

      <table class="plain">
        <tr>
          <td style="width: 130px;">Nomor Pesanan</td>
          <td>: {{ $d['nomor_pesanan'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>Nama Pekerjaan</td>
          <td>: Pemesanan Barang</td>
        </tr>
        <tr>
          <td>Tanggal</td>
          <td>: {{ $tgl($d['tanggal_pesanan']) }}</td>
        </tr>
      </table>

      <p>Yang bertanda tangan di bawah ini:</p>

      <table class="plain">
        <tr>
          <td style="width: 150px;">Nama</td>
          <td>: {{ $d['toko']['pemilik'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>Jabatan</td>
          <td>: Pemilik Toko</td>
        </tr>
        <tr>
          <td>Nama Perusahaan</td>
          <td>: {{ $d['toko']['nama'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>Alamat Perusahaan</td>
          <td>: {{ $d['toko']['alamat'] ?? $titik }}</td>
        </tr>
        <tr>
          <td>No. Telp</td>
          <td>: {{ $d['toko']['no_hp'] ?? '-' }}</td>
        </tr>
      </table>

      <p>Sebagai pihak yang menyerahkan, selanjutnya disebut PIHAK PERTAMA</p>

      <table class="plain">
        <tr>
          <td style="width: 150px;">Nama</td>
          <td>: {{ $namaKs ?? $titik }}</td>
        </tr>
        <tr>
          <td>NIP</td>
          <td>: {{ $nipKs ?? '-' }}</td>
        </tr>
        <tr>
          <td>Jabatan</td>
          <td>: Kepala Sekolah</td>
        </tr>
        <tr>
          <td>Nama Sekolah</td>
          <td>: {{ $d['nama_sekolah'] }}</td>
        </tr>
        <tr>
          <td>Alamat Sekolah</td>
          <td>: {{ $d['alamat_sekolah'] }}</td>
        </tr>
      </table>

      <p>Sebagai pihak yang menerima, selanjutnya disebut PIHAK KE DUA</p>

      <p>PIHAK PERTAMA menyerahkan hasil pekerjaan pengiriman barang atas kegiatan jual-beli secara
        langsung kepada PIHAK KEDUA, dan PIHAK KEDUA telah menerima hasil pekerjaan tersebut dalam jumlah
        yang lengkap dan kondisi yang baik sesuai rincian berikut:</p>

      <table class="daftar">
        <thead>
          <tr>
            <th class="tengah" style="width: 32px;">No</th>
            <th>Nama barang</th>
            <th class="tengah" style="width: 70px;">Jumlah Dipesan</th>
            <th class="angka" style="width: 90px;">Harga Satuan</th>
            <th class="tengah" style="width: 70px;">Jumlah Diterima</th>
            <th class="tengah" style="width: 60px;">Jumlah Rusak</th>
            <th class="angka" style="width: 100px;">Jumlah</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['barang'] as $b)
            <tr>
              <td class="tengah">{{ $loop->iteration }}</td>
              <td>{{ $b['nama'] }}</td>
              <td class="tengah">{{ $b['volume_fmt'] }}</td>
              <td class="angka">{{ $rp($b['harga_satuan']) }}</td>
              <td class="tengah">{{ $b['volume_fmt'] }}</td>
              <td class="tengah">-</td>
              <td class="angka">{{ $rp($b['jumlah']) }}</td>
            </tr>
          @endforeach
          <tr class="jumlah">
            <td colspan="6" style="text-align: right;">Jumlah</td>
            <td class="angka">{{ $rp($d['total']) }}</td>
          </tr>
          <tr>
            <td colspan="6" style="text-align: right;">Biaya kirim</td>
            <td class="angka">-</td>
          </tr>
          <tr>
            <td colspan="6" style="text-align: right;">PPn (Rp)</td>
            <td class="angka">{{ $d['ppn'] > 0 ? $rp($d['ppn']) : '-' }}</td>
          </tr>
          <tr class="jumlah">
            <td colspan="6" style="text-align: right;">TOTAL</td>
            <td class="angka">{{ $rp($d['total'] + $d['ppn']) }}</td>
          </tr>
        </tbody>
      </table>

      <p>Berita Acara Serah Terima ini berfungsi sebagai bukti serah terima hasil pekerjaan kepada
        PIHAK KEDUA, untuk selanjutnya dicatat pada buku penerimaan barang satuan pendidikan.</p>

      <p>Demikian berita acara serah terima ini dibuat dengan sebenarnya untuk dipergunakan dengan
        seharusnya.</p>

      <table class="ttd">
        <tr>
          <td>PIHAK PERTAMA</td>
          <td>PIHAK KEDUA</td>
        </tr>
        <tr class="ruang-ttd">
          <td></td>
          <td></td>
        </tr>
        <tr>
          <td>
            @if ($d['toko']['pemilik'])
              <span class="nama-ttd">{{ $d['toko']['pemilik'] }}</span>
            @endif
            @if (!$d['toko']['pemilik'])
              {{ $titik }}
            @endif
          </td>
          <td>
            @if ($namaKs)
              <span class="nama-ttd">{{ $namaKs }}</span>
              @if ($nipKs)
                <br>NIP. {{ $nipKs }}
              @endif
            @endif
            @if (!$namaKs)
              {{ $titik }}
            @endif
          </td>
        </tr>
      </table>
    </div>
  @endif

  @if (in_array($jenis, ['nota', 'paket'], true))
    <div class="dokumen">
      {{-- Nota kontan mengikuti bentuk buku nota (contoh
           pemilik 2026-12-02): nama toko di kiri, tanggal +
           Yth. sekolah pembeli di kanan, No. Nota di bawah
           nama toko — DIKOSONGKAN (titik-titik) untuk diisi
           tangan sesuai nomor buku nota toko; alamat sekolah
           cukup nama desa + kecamatan (alamat_nota). Tabel
           No | Banyak | Nama Barang | Harga | Jumlah dengan
           kolom Nama Barang paling lebar; Total Rp; Tanda
           Terima (kiri) dan Hormat Kami (kanan). Isi barang:
           Banyak = volume + satuan dari kertas kerja, nama =
           rantai nama BKU, Harga = harga satuan dari nominal
           / volume. Rincian ini sejak 2026-12-02 tidak lagi
           dicetak di badan kwitansi. Ukuran huruf diperkecil
           agar pas di A5 portrait. --}}
      @php
        $tglNotaPanjang = '-';
        if (!empty($d['tanggal_nota'])) {
          try {
            $tglNotaPanjang = \Carbon\Carbon::createFromFormat('d-m-Y', $d['tanggal_nota'])
              ->locale('id')->translatedFormat('l, d F Y');
          } catch (\Throwable $e) {
            $tglNotaPanjang = $d['tanggal_nota'];
          }
        }
      @endphp
      <table class="plain" style="width: 100%; margin-left: 0; font-size: 9.5pt;">
        <tr>
          <td style="width: 55%; vertical-align: top;">
            <div style="font-size: 13pt; font-weight: bold;">{{ $d['toko']['nama'] ?? 'Nama Toko' }}</div>
            @if ($d['toko']['alamat'])
              <div style="font-size: 8.5pt;">{{ $d['toko']['alamat'] }}</div>
            @endif
            @if ($d['toko']['no_hp'])
              <div>Telp. {{ $d['toko']['no_hp'] }}</div>
            @endif
            <div style="margin-top: 6px;">No. Nota : ............................</div>
          </td>
          <td style="vertical-align: top;">
            <div style="font-size: 8.5pt;">{{ $tglNotaPanjang }}</div>
            <div>Yth.</div>
            <div style="font-weight: bold;">{{ $d['nama_sekolah'] }}</div>
            <div>Alamat</div>
            <div style="font-size: 8.5pt;">{{ $d['alamat_nota'] ?? $d['alamat_sekolah'] }}</div>
          </td>
        </tr>
      </table>

      <table class="daftar" style="margin-top: 2px; width: 100%; font-size: 9pt;">
        <thead>
          <tr>
            <th class="tengah" style="width: 7%;">No</th>
            <th class="tengah" style="width: 15%;">Banyak</th>
            <th style="width: 44%;">Nama Barang</th>
            <th class="angka" style="width: 15%;">Harga</th>
            <th class="angka" style="width: 19%;">Jumlah</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['barang'] as $b)
            <tr>
              <td class="tengah">{{ $loop->iteration }}</td>
              <td class="tengah">{{ $b['banyaknya'] ?: '-' }}</td>
              <td>{{ $b['nama'] }}</td>
              <td class="angka">{{ $rp($b['harga_satuan']) }}</td>
              <td class="angka">{{ $rp($b['jumlah']) }}</td>
            </tr>
          @endforeach
          @if (($d['ppn'] ?? 0) > 0)
            <tr>
              <td colspan="4" style="text-align: right;">Subtotal Rp</td>
              <td class="angka">{{ $rp($d['total']) }}</td>
            </tr>
            <tr>
              <td colspan="4" style="text-align: right;">PPN Rp</td>
              <td class="angka">{{ $rp($d['ppn']) }}</td>
            </tr>
          @endif
          <tr class="jumlah">
            <td colspan="4" style="text-align: right;"><strong>Total Rp</strong></td>
            <td class="angka"><strong>{{ $rp($d['total'] + ($d['ppn'] ?? 0)) }}</strong></td>
          </tr>
        </tbody>
      </table>

      <table class="ttd" style="font-size: 9.5pt;">
        <tr>
          <td>Tanda Terima</td>
          <td></td>
          <td>Hormat Kami</td>
        </tr>
        <tr class="ruang-ttd">
          <td></td>
          <td></td>
          <td></td>
        </tr>
        <tr>
          <td>{{ $titik }}</td>
          <td></td>
          <td>
            @if ($d['toko']['pemilik'])
              <span class="nama-ttd">{{ $d['toko']['pemilik'] }}</span>
            @else
              {{ $titik }}
            @endif
          </td>
        </tr>
      </table>
    </div>
  @endif
</body>

</html>
