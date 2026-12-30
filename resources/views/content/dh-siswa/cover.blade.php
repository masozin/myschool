<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Cover Daftar Hadir {{ $namaRombel }}</title>
  <style>
    @page {
      /* Margin kiri lebih lebar untuk jilid: seluruh isi
         dan bingkai bergeser ke kanan, ruang kosong
         28mm di kiri cukup untuk dijilid tanpa memakan
         tulisan. Sisi lain tetap 9mm. */
      margin: 9mm 9mm 9mm 28mm;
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
      /* Margin atas dan bawah sama: tinggi bingkai
         190,6mm, ruang isi halaman 198mm, sisa 7,4mm
         dibagi dua di atas dan di bawah bingkai. */
      margin-top: 3.7mm;
      border: 3px solid #696cff;
      padding: 2.5mm;
      height: 184mm;
    }

    .bingkai-dalam {
      border: 1px solid #c9a227;
      background-color: #fafaff;
      height: 178mm;
      padding: 3mm 8mm 0;
      position: relative;
    }

    /* Sudut bingkai berhias: siku keemasan di empat
       sudut garis dalam. */
    .sudut {
      position: absolute;
      width: 11mm;
      height: 11mm;
    }

    .sudut-kiri-atas {
      top: 2.2mm;
      left: 2.2mm;
      border-top: 2px solid #c9a227;
      border-left: 2px solid #c9a227;
    }

    .sudut-kanan-atas {
      top: 2.2mm;
      right: 2.2mm;
      border-top: 2px solid #c9a227;
      border-right: 2px solid #c9a227;
    }

    .sudut-kiri-bawah {
      bottom: 2.2mm;
      left: 2.2mm;
      border-bottom: 2px solid #c9a227;
      border-left: 2px solid #c9a227;
    }

    .sudut-kanan-bawah {
      bottom: 2.2mm;
      right: 2.2mm;
      border-bottom: 2px solid #c9a227;
      border-right: 2px solid #c9a227;
    }

    /* Pita warna bertahap: sel-sel tabel berwarna ungu
       muda ke ungu tua dengan keemasan di tengah,
       pengganti gradasi yang aman di dompdf. */
    table.pita {
      width: 130mm;
      margin: 2mm auto 0;
      border-collapse: collapse;
    }

    table.pita td {
      height: 1.6mm;
      padding: 0;
      font-size: 1pt;
      line-height: 1.6mm;
    }

    .pita-bawah {
      position: absolute;
      left: 0;
      right: 0;
      bottom: 3.5mm;
    }

    .pita-bawah table.pita {
      margin: 0 auto;
    }

    .judul {
      font-size: 24pt;
      font-weight: bold;
      letter-spacing: 1px;
      line-height: 1.15;
      color: #3d3fa8;
      margin: 3.5mm 0 1.5mm;
      text-transform: uppercase;
    }

    .subjudul {
      font-size: 14pt;
      font-weight: bold;
      line-height: 1.2;
      color: #55506e;
      margin: 0;
      text-transform: uppercase;
    }

    /* Garis pemisah: garis keemasan, tiga belah
       ketupat di tengah, garis keemasan lagi. */
    table.pemisah {
      width: 95mm;
      margin: 2.5mm auto 0;
      border-collapse: collapse;
    }

    table.pemisah td.garis {
      border-top: 1px solid #c9a227;
      font-size: 1pt;
      line-height: 1pt;
    }

    table.pemisah td.tengah {
      width: 24mm;
      color: #c9a227;
      font-size: 12pt;
      letter-spacing: 5px;
      text-align: center;
      vertical-align: middle;
      padding: 0;
    }

    /* Jarak di atas dan di bawah logo cukup lega
       supaya isi tersebar merata ke bawah. Logo
       maksimal 40mm; jaraknya dikurangi sepadan
       dengan tambahan tinggi logo supaya tetap satu
       halaman dan ruang kosong bawah tidak lebar. */
    .logo {
      margin: 6mm 0 0;
    }

    /* Panel info kelas: latar ungu sangat muda, garis
       tepi tipis, aksen keemasan di sisi kiri. */
    table.info {
      margin: 6.5mm auto 0;
      border-collapse: collapse;
      background-color: #f2f2ff;
      border: 1px solid #c5c6ff;
      border-left: 3px solid #c9a227;
      text-align: left;
      font-size: 13pt;
    }

    table.info td {
      padding: 0.9mm 3.5mm;
      line-height: 1.2;
      vertical-align: top;
    }

    table.info td.label {
      font-weight: bold;
      color: #4b4dc9;
      letter-spacing: 1px;
    }

    .hiasan-kecil {
      color: #c9a227;
      font-size: 10pt;
      letter-spacing: 6px;
      margin: 3mm 0 0;
    }

    .sekolah {
      margin-top: 2mm;
      text-transform: uppercase;
    }

    .nama-sekolah {
      font-size: 20pt;
      font-weight: bold;
      line-height: 1.15;
      color: #3d3fa8;
      margin: 0 0 0.8mm;
    }

    .wilayah {
      font-size: 13pt;
      font-weight: bold;
      margin: 0;
      line-height: 1.25;
    }
  </style>
</head>

<body>
  <div class="bingkai-luar">
    <div class="bingkai-dalam">
      <div class="sudut sudut-kiri-atas"></div>
      <div class="sudut sudut-kanan-atas"></div>
      <div class="sudut sudut-kiri-bawah"></div>
      <div class="sudut sudut-kanan-bawah"></div>

      <table class="pita">
        <tr>
          <td style="width: 14%; background-color: #c9caff;">&nbsp;</td>
          <td style="width: 16%; background-color: #a3a5ff;">&nbsp;</td>
          <td style="width: 16%; background-color: #696cff;">&nbsp;</td>
          <td style="width: 8%; background-color: #c9a227;">&nbsp;</td>
          <td style="width: 16%; background-color: #696cff;">&nbsp;</td>
          <td style="width: 16%; background-color: #a3a5ff;">&nbsp;</td>
          <td style="width: 14%; background-color: #c9caff;">&nbsp;</td>
        </tr>
      </table>

      <p class="judul">Daftar Hadir Murid</p>
      <p class="subjudul">Semester {{ $semester }} Tahun Pelajaran {{ $tahunPelajaran }}</p>

      <table class="pemisah">
        <tr>
          <td class="garis">&nbsp;</td>
          <td class="tengah">&#9670; &#9670; &#9670;</td>
          <td class="garis">&nbsp;</td>
        </tr>
      </table>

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

      <p class="hiasan-kecil">&#8226; &#9670; &#8226;</p>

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

      <div class="pita-bawah">
        <table class="pita">
          <tr>
            <td style="width: 14%; background-color: #c9caff;">&nbsp;</td>
            <td style="width: 16%; background-color: #a3a5ff;">&nbsp;</td>
            <td style="width: 16%; background-color: #696cff;">&nbsp;</td>
            <td style="width: 8%; background-color: #c9a227;">&nbsp;</td>
            <td style="width: 16%; background-color: #696cff;">&nbsp;</td>
            <td style="width: 16%; background-color: #a3a5ff;">&nbsp;</td>
            <td style="width: 14%; background-color: #c9caff;">&nbsp;</td>
          </tr>
        </table>
      </div>
    </div>
  </div>
</body>

</html>
