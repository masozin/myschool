<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Rekap Poin Siswa {{ $namaRombel }}</title>
  <style>
    @page {
      margin: 12mm 14mm;
    }

    body {
      font-family: Helvetica, Arial, sans-serif;
      font-size: 10pt;
      color: #222;
      margin: 0;
    }

    .garis-kop {
      border-bottom: 2.5px solid #222;
      margin-bottom: 12px;
    }

    .judul {
      text-align: center;
      font-size: 13pt;
      font-weight: bold;
      text-transform: uppercase;
      margin-bottom: 2px;
    }

    .subjudul {
      text-align: center;
      margin-bottom: 12px;
    }

    table.data {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 10px;
    }

    table.data th,
    table.data td {
      border: 0.6px solid #555;
      padding: 4px 6px;
      vertical-align: top;
    }

    table.data th {
      background: #eee;
      text-align: center;
    }

    .tengah {
      text-align: center;
    }

    .tebal {
      font-weight: bold;
    }

    table.ttd {
      width: 100%;
      border-collapse: collapse;
      margin-top: 18px;
    }

    table.ttd td {
      vertical-align: top;
    }

    .nama-ttd {
      margin-top: 52px;
      font-weight: bold;
      text-decoration: underline;
    }
  </style>
</head>

<body>
  @include('content.kelola-bos.spj.kop', ['d' => $kop])

  <div class="judul">Rekap Poin Siswa</div>
  <div class="subjudul">{{ $namaRombel }} — {{ $labelSemester }}</div>

  <table class="data">
    <thead>
      <tr>
        <th style="width: 6%;">No</th>
        <th>Nama Siswa</th>
        <th style="width: 14%;">Rombel</th>
        <th style="width: 14%;">Poin Prestasi</th>
        <th style="width: 16%;">Poin Pelanggaran</th>
        <th style="width: 18%;">Tindak Lanjut</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($baris as $b)
        <tr>
          <td class="tengah">{{ $loop->iteration }}</td>
          <td>{{ $b['nama'] }}</td>
          <td class="tengah">{{ $b['nama_rombel'] }}</td>
          <td class="tengah">{{ $b['poin_prestasi'] }}</td>
          <td class="tengah">{{ $b['poin_pelanggaran'] }}</td>
          <td class="tengah">
            @if ($b['tindak_lanjut'])
              <span class="tebal">{{ $b['tindak_lanjut']['label'] }}</span>
            @endif
            @if (!$b['tindak_lanjut'])
              -
            @endif
          </td>
        </tr>
      @endforeach
      @if (empty($baris))
        <tr>
          <td colspan="6" class="tengah">Belum ada siswa anggota rombel pada semester ini.</td>
        </tr>
      @endif
    </tbody>
  </table>

  <div>
    Batas tindak lanjut pelanggaran: {{ $pengaturan->batas_wali_kelas }} poin wali kelas,
    {{ $pengaturan->batas_guru_bk }} poin guru BK,
    {{ $pengaturan->batas_orang_tua }} poin panggil orang tua.
  </div>

  <table class="ttd">
    <tr>
      <td style="width: 50%;"></td>
      <td class="tengah">{{ $tanggalCetak }}</td>
    </tr>
    <tr>
      <td class="tengah">
        Mengetahui,<br>
        Kepala Sekolah
        <div class="nama-ttd">{{ $kepalaSekolah ?: '..............................' }}</div>
        NIP. {{ $nipKepala ?: '-' }}
      </td>
      <td class="tengah">
        Wali Kelas
        <div class="nama-ttd">{{ $waliKelas ?: '..............................' }}</div>
      </td>
    </tr>
  </table>
</body>

</html>
