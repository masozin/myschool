<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Cover Daftar Hadir {{ $namaRombel }}</title>
  <style>
    @page {
      margin: 9mm;
    }

    body {
      font-family: "DejaVu Sans", sans-serif;
      color: #2f2b3d;
      margin: 0;
      text-align: center;
    }

    /* Bingkai ganda: garis luar ungu tebal, garis dalam
       tipis keemasan. Bentuk sederhana yang pasti
       dirender dompdf. */
    .bingkai-luar {
      border: 3px solid #696cff;
      padding: 2.5mm;
      height: 186mm;
    }

    .bingkai-dalam {
      border: 1px solid #c9a227;
      height: 180mm;
      padding: 3mm 8mm 0;
    }

    .pita {
      background-color: #696cff;
      height: 2.2mm;
      margin: 0 -8mm;
    }

    .judul {
      font-size: 27pt;
      font-weight: bold;
      letter-spacing: 1px;
      margin: 9mm 0 2mm;
      text-transform: uppercase;
    }

    .subjudul {
      font-size: 16pt;
      font-weight: bold;
      margin: 0;
      text-transform: uppercase;
    }

    .hiasan {
      color: #c9a227;
      font-size: 13pt;
      letter-spacing: 6px;
      margin: 4mm 0 0;
    }

    .logo {
      margin: 5mm 0 0;
    }

    table.info {
      margin: 7mm auto 0;
      border-collapse: collapse;
      text-align: left;
      font-size: 14pt;
    }

    table.info td {
      padding: 1.2mm 2mm;
      vertical-align: top;
    }

    table.info td.label {
      letter-spacing: 1px;
    }

    .sekolah {
      margin-top: 8mm;
      text-transform: uppercase;
    }

    .nama-sekolah {
      font-size: 20pt;
      font-weight: bold;
      margin: 0 0 1.5mm;
    }

    .wilayah {
      font-size: 14pt;
      font-weight: bold;
      margin: 0;
      line-height: 1.45;
    }
  </style>
</head>

<body>
  <div class="bingkai-luar">
    <div class="bingkai-dalam">
      <div class="pita"></div>

      <p class="judul">Daftar Hadir Murid</p>
      <p class="subjudul">Semester {{ $semester }} Tahun Pelajaran {{ $tahunPelajaran }}</p>
      <p class="hiasan">&#9670; &#9670; &#9670;</p>

      @if ($logoPath)
        <div class="logo">
          <img src="{{ $logoPath }}" style="width: {{ $logoLebar }}mm; height: {{ $logoTinggi }}mm;">
        </div>
      @endif

      <table class="info">
        <tr>
          <td class="label">KELAS</td>
          <td>:</td>
          <td>{{ $namaRombel }}</td>
        </tr>
        <tr>
          <td class="label">WALI KELAS</td>
          <td>:</td>
          <td>{{ $waliKelas }}</td>
        </tr>
        <tr>
          <td class="label">NIP</td>
          <td>:</td>
          <td>{{ $nipWaliKelas }}</td>
        </tr>
      </table>

      <div class="sekolah">
        <p class="nama-sekolah">{{ $namaSekolah }}</p>
        @if ($kecamatan)
          <p class="wilayah">Kecamatan {{ $kecamatan }}</p>
        @endif
        @if ($kabupaten)
          <p class="wilayah">{{ $kabupaten }}</p>
        @endif
        @if ($provinsi)
          <p class="wilayah">{{ $provinsi }}</p>
        @endif
      </div>
    </div>
  </div>
</body>

</html>
