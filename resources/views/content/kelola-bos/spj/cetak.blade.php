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
    }

    .kop .pem {
      font-size: 13pt;
      font-weight: bold;
    }

    .kop .dinas {
      font-size: 13pt;
      font-weight: bold;
    }

    .kop .sekolah {
      font-size: 15pt;
      font-weight: bold;
    }

    .kop .kecil {
      font-size: 9.5pt;
    }

    .kop img {
      width: 100%;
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
  @if (array_intersect($dokumen, ['kib-b', 'kib-e', 'bpk-2022', 'bpk-2024']))
    {{-- Margin sisi sempit untuk dokumen bertabel
         sangat lebar (KIB & BPK) agar tabelnya
         mendapat ruang selebar mungkin. --}}
    <style>
      @page {
        margin: 10mm 0;
      }

      body {
        margin: 0 6mm;
      }
    </style>
  @endif
  @if (array_intersect($dokumen, ['pengantar', 'pernyataan', 'sp3b']))
    {{-- Surat-surat SPJ (pengantar, pernyataan, SP3B)
         dirancang pas satu halaman: margin atas-bawah
         lebih ramping, antarbaris & jarak antarunsur
         dirapatkan, ruang tanda tangan dipadatkan,
         dan blok tanda tangan tidak boleh terbelah
         halaman. --}}
    <style>
      @page {
        margin: 10mm 0 10mm;
      }

      body {
        margin: 0 15mm 0 23mm;
        font-family: 'Times New Roman', 'DejaVu Serif', serif;
      }

      p {
        line-height: 1.3;
        margin: 4px 0;
      }

      .judul {
        margin: 8px 0 2px;
      }

      .nomor {
        margin-bottom: 10px;
      }

      .garis-kop {
        margin: 4px 0 10px;
      }

      table.data {
        margin: 6px 0;
      }

      .ttd {
        margin-top: 14px;
        page-break-inside: avoid;
      }

      .nama-ttd {
        margin-top: 40px;
      }
    </style>
  @endif
  @if (empty($landscape) && !array_intersect($dokumen, ['kib-b', 'kib-e', 'bpk-2022', 'bpk-2024', 'data-kas']))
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
