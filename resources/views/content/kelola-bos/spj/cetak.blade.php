<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>SPJ BOS</title>
  <style>
    body {
      font-family: 'DejaVu Sans', sans-serif;
      font-size: 11pt;
      color: #000;
      margin: 10mm 12mm;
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

    p {
      margin: 6px 0;
      text-align: justify;
      line-height: 1.45;
    }

    table.data {
      width: 100%;
      border-collapse: collapse;
      margin: 10px 0;
    }

    table.data th,
    table.data td {
      border: 1px solid #000;
      padding: 4px 6px;
      vertical-align: top;
    }

    table.data th {
      text-align: center;
    }

    table.rapat {
      font-size: 8.5pt;
    }

    table.rapat th,
    table.rapat td {
      padding: 2px 3px;
    }

    table.plain {
      width: 100%;
      border-collapse: collapse;
    }

    table.plain td {
      padding: 2px 4px;
      vertical-align: top;
    }

    .kanan {
      text-align: right;
    }

    .tengah {
      text-align: center;
    }

    .tebal {
      font-weight: bold;
    }

    .ttd {
      width: 100%;
      margin-top: 26px;
    }

    .ttd td {
      vertical-align: top;
    }

    .nama-ttd {
      margin-top: 58px;
      font-weight: bold;
      text-decoration: underline;
    }

    .halaman-baru {
      page-break-before: always;
    }

    .halaman {
      page-break-after: always;
    }

    .halaman:last-child {
      page-break-after: auto;
    }
  </style>
  @if (!array_intersect($dokumen, ['kib-b', 'kib-e', 'bpk-2022', 'bpk-2024', 'data-kas']))
    {{-- Margin dokumen potret (disamakan dengan K7B):
         atas & bawah 15mm, kiri 23mm, kanan 15mm.
         Dokumen mendatar memakai margin bawaan. --}}
    <style>
      @page {
        margin: 15mm 0;
      }

      body {
        margin: 0 15mm 0 23mm;
      }
    </style>
  @endif
</head>

<body>
  @foreach ($dokumen as $j)
    <div @if (!$loop->first) class="halaman-baru" @endif>
      @include('content.kelola-bos.spj.isi-' . $j)
    </div>
  @endforeach
</body>

</html>
