{{-- Lembar Penerimaan dan Pengembalian Rapor satu rombel
     (permintaan pemilik 2026-12-15): daftar siswa aktif,
     orang tua menandatangani saat menerima dan saat
     mengembalikan rapor. Kepala tabel berulang bila daftar
     meluber ke halaman berikutnya (thead dompdf). --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Penerimaan dan Pengembalian Rapor</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.4cm 1.6cm; }
    body {
      margin: 0; padding: 0;
      font-family: "Times New Roman", Times, serif;
      font-size: 11pt; color: #000;
    }
    .judul {
      text-align: center; font-weight: bold; font-size: 14pt;
      text-transform: uppercase; margin: 0 0 2pt 0;
    }
    .subjudul { text-align: center; font-size: 12pt; margin: 0 0 10pt 0; }
    table.kepala { border-collapse: collapse; margin-bottom: 10pt; }
    table.kepala td { padding: 1pt 4pt 1pt 0; vertical-align: top; }
    table.daftar { width: 100%; border-collapse: collapse; }
    table.daftar th, table.daftar td {
      border: 0.6pt solid #000; padding: 4pt 6pt; vertical-align: middle;
    }
    table.daftar thead { display: table-header-group; }
    table.daftar th { text-align: center; font-weight: bold; }
    table.daftar td.no { text-align: center; width: 8mm; }
    table.daftar td.nama { width: 52mm; }
    table.daftar td.tanggal { width: 26mm; }
    table.daftar tbody td { height: 11mm; }
    .tanda-tangan {
      margin-top: 18pt; margin-left: auto; width: 68mm;
      page-break-inside: avoid;
    }
    .tanda-tangan .ruang { height: 20mm; }
    .tanda-tangan .nama { font-weight: bold; text-decoration: underline; }
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    <p class="judul">Penerimaan dan Pengembalian Rapor</p>
    <p class="subjudul">{{ $d['namaSekolah'] }}</p>

    <table class="kepala">
      <tr>
        <td>Kelas</td>
        <td>:</td>
        <td>{{ $d['kelas'] }}</td>
      </tr>
      <tr>
        <td>Semester</td>
        <td>:</td>
        <td>{{ $d['semester'] }}</td>
      </tr>
      <tr>
        <td>Tahun Pelajaran</td>
        <td>:</td>
        <td>{{ $d['tahunPelajaran'] }}</td>
      </tr>
    </table>

    <table class="daftar">
      <thead>
        <tr>
          <th rowspan="2">No</th>
          <th rowspan="2">Nama</th>
          <th colspan="2">Penerimaan</th>
          <th colspan="2">Pengembalian</th>
        </tr>
        <tr>
          <th>Tanggal</th>
          <th>Tanda Tangan</th>
          <th>Tanggal</th>
          <th>Tanda Tangan</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($d['siswa'] as $nama)
          <tr>
            <td class="no">{{ $loop->iteration }}</td>
            <td class="nama">{{ $nama }}</td>
            <td class="tanggal"></td>
            <td></td>
            <td class="tanggal"></td>
            <td></td>
          </tr>
        @endforeach
        @if ($d['siswa'] === [])
          <tr>
            <td colspan="6" style="text-align: center">Belum ada siswa aktif di rombel ini.</td>
          </tr>
        @endif
      </tbody>
    </table>

    <div class="tanda-tangan">
      <div>{{ $d['titimangsa'] }}</div>
      <div>Wali Kelas,</div>
      <div class="ruang"></div>
      <div class="nama">{{ $d['waliNama'] }}</div>
      @if ($d['waliNip'] !== '')
        <div>NIP. {{ $d['waliNip'] }}</div>
      @endif
    </div>
  @endforeach
</body>

</html>
