<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Piagam Penghargaan</title>
  <style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Times New Roman", Times, serif; color: #1d1d1d; }
    .piagam {
      position: relative;
      width: 297mm;
      height: 209mm;
      overflow: hidden;
      background: #fffdf8;
      page-break-after: always;
    }
    .piagam.terakhir { page-break-after: auto; }
    .bingkai-luar {
      position: absolute; left: 9mm; top: 9mm; right: 9mm; bottom: 9mm;
      border: 1.6mm solid #b5121b;
    }
    .bingkai-dalam {
      position: absolute; left: 12.5mm; top: 12.5mm; right: 12.5mm; bottom: 12.5mm;
      border: 0.35mm solid #d9a441;
    }
    .sudut { position: absolute; width: 34mm; height: 34mm; background: #b5121b; }
    .sudut-kiri-atas { left: 0; top: 0; }
    .sudut-kanan-bawah { right: 0; bottom: 0; }
    .sudut-putih { position: absolute; width: 25mm; height: 25mm; background: #fffdf8; }
    .sudut-putih-kiri-atas { left: 9mm; top: 9mm; }
    .sudut-putih-kanan-bawah { right: 9mm; bottom: 9mm; }
    .kotak-hias { position: absolute; width: 13mm; height: 13mm; border: 0.7mm solid #b5121b; }
    .kotak-hias-1 { left: 15mm; top: 15mm; }
    .kotak-hias-2 { left: 21mm; top: 21mm; }
    .kotak-hias-3 { right: 15mm; bottom: 15mm; }
    .kotak-hias-4 { right: 21mm; bottom: 21mm; }
    .isi {
      position: relative;
      padding: 17mm 24mm 14mm 24mm;
      text-align: center;
    }
    table.kepala { width: 100%; border-collapse: collapse; }
    table.kepala td { vertical-align: middle; }
    .logo-kiri { width: 15mm; height: 15mm; }
    .logo-kanan { width: 14mm; height: 14mm; }
    .nama-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 15pt;
      font-weight: bold;
      letter-spacing: 0.4pt;
      color: #333333;
      padding-left: 4mm;
    }
    .sub-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 10pt;
      color: #555555;
      padding-left: 4mm;
      padding-top: 1mm;
    }
    .judul {
      margin-top: 3mm;
      font-size: 39pt;
      letter-spacing: 7pt;
      line-height: 1.05;
      color: #111111;
    }
    .judul-2 {
      font-size: 19pt;
      letter-spacing: 8pt;
      line-height: 1.2;
      color: #b5121b;
    }
    .garis-hias { margin: 3mm auto 2mm auto; width: 92mm; border-top: 0.35mm solid #b5121b; }
    .titik-hias {
      width: 3mm; height: 3mm; margin: -1.7mm auto 0 auto;
      background: #b5121b; border-radius: 50%;
    }
    .diberikan {
      margin-top: 4mm;
      font-size: 13pt;
      letter-spacing: 3.5pt;
    }
    .nama-siswa {
      margin-top: 5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 31pt;
      font-weight: bold;
      letter-spacing: 0.5pt;
      line-height: 1.15;
      color: #7d0d14;
    }
    .nama-siswa.nama-sedang { font-size: 26pt; }
    .nama-siswa.nama-kecil { font-size: 21pt; }
    .garis-nama { margin: 3mm auto 0 auto; width: 205mm; border-top: 0.35mm solid #b5121b; }
    .nis {
      margin-top: 3.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 12pt;
      color: #333333;
    }
    .kalimat {
      margin: 5mm auto 0 auto;
      width: 202mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 14.5pt;
      line-height: 1.45;
      color: #222222;
    }
    .titimangsa {
      margin-top: 5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 13pt;
    }
    table.tanda-tangan {
      width: 100%;
      margin-top: 5mm;
      border-collapse: collapse;
      font-family: Helvetica, Arial, sans-serif;
    }
    table.tanda-tangan td { width: 42%; vertical-align: top; text-align: center; }
    table.tanda-tangan td.tengah { width: 16%; }
    .jabatan { font-size: 12.5pt; }
    .ruang-ttd { height: 19mm; }
    .nama-ttd {
      display: inline-block;
      min-width: 62mm;
      padding-bottom: 1mm;
      border-bottom: 0.35mm solid #b5121b;
      font-size: 13pt;
      font-weight: bold;
    }
    .nip { margin-top: 1.2mm; font-size: 10.5pt; color: #333333; }
    .medali {
      width: 19mm; height: 19mm; margin: 0 auto;
      background: #d9232e; border: 1.4mm solid #f2b8bc; border-radius: 50%;
      color: #ffffff; font-size: 17pt; line-height: 16mm; text-align: center;
    }
    .pita {
      width: 7mm; height: 13mm; margin: -2mm auto 0 auto;
      background: #17647a;
    }
    .qr-wrap {
      position: absolute;
      right: 19mm;
      top: 43mm;
      width: 27mm;
      text-align: center;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 7pt;
      color: #555555;
    }
    .qr-wrap img { width: 25mm; height: 25mm; }
  </style>
</head>
<body>
  @foreach ($daftar as $d)
    <div class="piagam{{ $loop->last ? ' terakhir' : '' }}">
      <div class="sudut sudut-kiri-atas"></div>
      <div class="sudut sudut-kanan-bawah"></div>
      <div class="bingkai-luar"></div>
      <div class="bingkai-dalam"></div>
      <div class="sudut-putih sudut-putih-kiri-atas"></div>
      <div class="sudut-putih sudut-putih-kanan-bawah"></div>
      <div class="kotak-hias kotak-hias-1"></div>
      <div class="kotak-hias kotak-hias-2"></div>
      <div class="kotak-hias kotak-hias-3"></div>
      <div class="kotak-hias kotak-hias-4"></div>

      <div class="isi">
        <table class="kepala">
          <tr>
            <td style="width:17mm">
              @if ($d['logoKiri'])
                <img class="logo-kiri" src="{{ $d['logoKiri'] }}">
              @endif
            </td>
            <td>
              <div class="nama-sekolah">{{ $d['namaSekolah'] }}</div>
              @if ($d['subSekolah'])
                <div class="sub-sekolah">{{ $d['subSekolah'] }}</div>
              @endif
            </td>
            <td style="width:17mm; text-align:right">
              @if ($d['logoKanan'])
                <img class="logo-kanan" src="{{ $d['logoKanan'] }}">
              @endif
            </td>
          </tr>
        </table>

        <div class="judul">PIAGAM</div>
        <div class="judul-2">PENGHARGAAN</div>
        <div class="garis-hias"></div>
        <div class="titik-hias"></div>
        <div class="diberikan">DIBERIKAN KEPADA</div>
        <div class="nama-siswa {{ $d['kelasNama'] }}">{{ $d['nama'] }}</div>
        <div class="garis-nama"></div>
        <div class="nis">NIS: {{ $d['nis'] }} &nbsp;&nbsp; NISN: {{ $d['nisn'] }}</div>
        <div class="kalimat">{{ $d['kalimat'] }}</div>
        <div class="titimangsa">{{ $d['titimangsa'] }}</div>

        <table class="tanda-tangan">
          <tr>
            <td>
              <div class="jabatan">Kepala Sekolah,</div>
              <div class="ruang-ttd"></div>
              <span class="nama-ttd">{{ $d['kepsekNama'] }}</span>
              <div class="nip">NIP. {{ $d['kepsekNip'] }}</div>
            </td>
            <td class="tengah">
              <div class="medali"></div>
              <div class="pita"></div>
            </td>
            <td>
              <div class="jabatan">Guru Kelas,</div>
              <div class="ruang-ttd"></div>
              <span class="nama-ttd">{{ $d['waliNama'] }}</span>
              <div class="nip">NIP. {{ $d['waliNip'] }}</div>
            </td>
          </tr>
        </table>
      </div>

      @if ($d['qr'])
        <div class="qr-wrap">
          <img src="{{ $d['qr'] }}">
          <div>Daftar Siswa Berprestasi</div>
        </div>
      @endif
    </div>
  @endforeach
</body>
</html>
