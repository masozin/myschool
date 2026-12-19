<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>Riwayat Poin {{ $siswa->nama_siswa }}</title>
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

    table.identitas {
      border-collapse: collapse;
      margin-bottom: 10px;
    }

    table.identitas td {
      padding: 1px 6px 1px 0;
      vertical-align: top;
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

    .kanan {
      text-align: right;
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

  <div class="judul">Riwayat Poin Siswa</div>
  <div class="subjudul">{{ $labelSemester }}</div>

  <table class="identitas">
    <tr>
      <td>Nama Siswa</td>
      <td>:</td>
      <td class="tebal">{{ $siswa->nama_siswa }}</td>
    </tr>
    <tr>
      <td>NISN</td>
      <td>:</td>
      <td>{{ $siswa->nisn ?: '-' }}</td>
    </tr>
    <tr>
      <td>Rombel</td>
      <td>:</td>
      <td>{{ $namaRombel }}</td>
    </tr>
    <tr>
      <td>Poin Prestasi</td>
      <td>:</td>
      <td class="tebal">{{ $poinPrestasi }}</td>
    </tr>
    <tr>
      <td>Poin Pelanggaran</td>
      <td>:</td>
      <td class="tebal">{{ $poinPelanggaran }}</td>
    </tr>
    @if ($tindakLanjut)
      <tr>
        <td>Tindak Lanjut</td>
        <td>:</td>
        <td class="tebal">{{ $tindakLanjut['label'] }}</td>
      </tr>
    @endif
  </table>

  <table class="data">
    <thead>
      <tr>
        <th style="width: 6%;">No</th>
        <th style="width: 15%;">Tanggal</th>
        <th style="width: 16%;">Kategori</th>
        <th>Kejadian</th>
        <th style="width: 10%;">Poin</th>
        <th style="width: 20%;">Dicatat Oleh</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($catatan as $c)
        <tr>
          <td class="tengah">{{ $loop->iteration }}</td>
          <td class="tengah">{{ $c->tanggal ? $c->tanggal->format('d/m/Y') : '-' }}</td>
          <td class="tengah">{{ $c->kategori === 'prestasi' ? 'Prestasi' : 'Pelanggaran' }}</td>
          <td>
            {{ $c->nama_kejadian }}
            @if ($c->keterangan)
              <div>{{ $c->keterangan }}</div>
            @endif
          </td>
          <td class="tengah">{{ $c->poin }}</td>
          <td>{{ $c->pencatat?->name ?? '-' }}</td>
        </tr>
      @endforeach
      @if ($catatan->isEmpty())
        <tr>
          <td colspan="6" class="tengah">Belum ada catatan poin pada semester ini.</td>
        </tr>
      @endif
      <tr class="tebal">
        <td colspan="4" class="kanan">Jumlah Poin Prestasi</td>
        <td class="tengah">{{ $poinPrestasi }}</td>
        <td></td>
      </tr>
      <tr class="tebal">
        <td colspan="4" class="kanan">Jumlah Poin Pelanggaran</td>
        <td class="tengah">{{ $poinPelanggaran }}</td>
        <td></td>
      </tr>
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
