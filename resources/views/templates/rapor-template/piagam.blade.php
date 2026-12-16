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
      background: #ffffff;
      page-break-after: always;
    }
    .piagam.terakhir { page-break-after: auto; }
    .latar {
      position: absolute;
      left: 0;
      top: 0;
      width: 297mm;
      height: 210mm;
    }
    .isi {
      position: relative;
      padding: 15mm 26mm 12mm 30mm;
      text-align: center;
    }
    table.kepala { width: 100%; border-collapse: collapse; }
    table.kepala td { vertical-align: middle; }
    .logo-kiri { width: 14mm; height: 14mm; }
    .logo-kanan { width: 13mm; height: 13mm; }
    .nama-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 14pt;
      font-weight: bold;
      letter-spacing: 0.3pt;
      color: #444444;
      padding-left: 3.5mm;
    }
    .sub-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 10pt;
      color: #666666;
      padding-left: 3.5mm;
      padding-top: 1mm;
    }
    .judul {
      margin-top: 2mm;
      font-size: 40pt;
      letter-spacing: 6pt;
      line-height: 1.05;
      color: #111111;
    }
    .judul-2 {
      margin-top: 1mm;
      font-size: 18pt;
      letter-spacing: 9pt;
      line-height: 1.2;
      color: #c8102e;
    }
    .pembatas { margin-top: 2.5mm; }
    .diberikan {
      margin-top: 3.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 12.5pt;
      letter-spacing: 3pt;
      color: #333333;
    }
    .nama-siswa {
      margin-top: 4.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 30pt;
      font-weight: bold;
      letter-spacing: 0.4pt;
      line-height: 1.15;
      color: #b5121b;
    }
    .nama-siswa.nama-sedang { font-size: 25pt; }
    .nama-siswa.nama-kecil { font-size: 20pt; }
    .nis {
      margin-top: 3.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 12pt;
      color: #333333;
    }
    .kalimat {
      margin: 5mm auto 0 auto;
      width: 185mm;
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
      margin-top: 4mm;
      border-collapse: collapse;
      font-family: Helvetica, Arial, sans-serif;
    }
    table.tanda-tangan td { width: 44%; vertical-align: top; text-align: center; }
    table.tanda-tangan td.tengah { width: 12%; }
    .jabatan { font-size: 12.5pt; color: #333333; }
    .ruang-ttd { height: 17mm; }
    .nama-ttd {
      display: inline-block;
      min-width: 66mm;
      padding-bottom: 1mm;
      border-bottom: 0.4mm solid #c8102e;
      font-size: 13pt;
      font-weight: bold;
    }
    .nip { margin-top: 1.2mm; font-size: 10.5pt; color: #333333; }
    .qr-wrap {
      position: absolute;
      right: 16mm;
      top: 64mm;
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
      {{-- Bingkai pita merah mengikuti contoh piagam manual pemilik:
           pita besar sudut kiri-atas dan kanan-bawah berlipatan,
           garis bingkai tipis ganda, kotak hias tumpang tindih. --}}
      <svg class="latar" viewBox="0 0 2970 2100" xmlns="http://www.w3.org/2000/svg">
        <rect x="0" y="0" width="2970" height="2100" fill="#ffffff"/>
        <polygon points="1485,240 2460,1050 1485,1860 510,1050" fill="none" stroke="#f6f1f1" stroke-width="22"/>
        <polygon points="1485,470 2180,1050 1485,1630 790,1050" fill="none" stroke="#faf6f6" stroke-width="18"/>
        <rect x="55" y="55" width="2860" height="1990" fill="none" stroke="#c8102e" stroke-width="5"/>
        <rect x="135" y="135" width="2700" height="1830" fill="none" stroke="#c8102e" stroke-width="9"/>
        <polygon points="55,55 225,55 225,820 55,660" fill="#c8102e"/>
        <polygon points="55,55 1050,55 880,205 55,205" fill="#d9232e"/>
        <polygon points="55,55 225,205 55,205" fill="#8f0a16" fill-opacity="0.45"/>
        <polygon points="2915,2045 2745,2045 2745,1280 2915,1440" fill="#c8102e"/>
        <polygon points="2915,2045 1920,2045 2090,1895 2915,1895" fill="#d9232e"/>
        <polygon points="2915,2045 2745,1895 2915,1895" fill="#8f0a16" fill-opacity="0.45"/>
        <rect x="150" y="230" width="130" height="130" fill="none" stroke="#c8102e" stroke-width="9"/>
        <rect x="220" y="300" width="130" height="130" fill="none" stroke="#c8102e" stroke-width="9"/>
        <rect x="2690" y="1740" width="130" height="130" fill="none" stroke="#c8102e" stroke-width="9"/>
        <rect x="2620" y="1670" width="130" height="130" fill="none" stroke="#c8102e" stroke-width="9"/>
      </svg>

      <div class="isi">
        <table class="kepala">
          <tr>
            <td style="width:16mm">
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
            <td style="width:16mm; text-align:right">
              @if ($d['logoKanan'])
                <img class="logo-kanan" src="{{ $d['logoKanan'] }}">
              @endif
            </td>
          </tr>
        </table>

        <div class="judul">PIAGAM</div>
        <div class="judul-2">PENGHARGAAN</div>
        <div class="pembatas">
          <svg width="110mm" height="6mm" viewBox="0 0 1100 60" xmlns="http://www.w3.org/2000/svg">
            <line x1="60" y1="30" x2="470" y2="30" stroke="#c8102e" stroke-width="4"/>
            <line x1="630" y1="30" x2="1040" y2="30" stroke="#c8102e" stroke-width="4"/>
            <polygon points="550,8 578,30 550,52 522,30" fill="none" stroke="#c8102e" stroke-width="4"/>
            <polygon points="500,18 518,30 500,42 482,30" fill="#c8102e"/>
            <polygon points="600,18 618,30 600,42 582,30" fill="#c8102e"/>
            <circle cx="40" cy="30" r="7" fill="#c8102e"/>
            <circle cx="1060" cy="30" r="7" fill="#c8102e"/>
          </svg>
        </div>
        <div class="diberikan">DIBERIKAN KEPADA</div>
        <div class="nama-siswa {{ $d['kelasNama'] }}">{{ $d['nama'] }}</div>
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
            <td class="tengah"></td>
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
