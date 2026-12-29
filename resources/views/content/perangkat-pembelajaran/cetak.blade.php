<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <title>{{ $judul }} {{ $master->nama }}</title>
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

    .halaman-baru {
      page-break-before: always;
    }

    .bagian {
      font-size: 12pt;
      font-weight: bold;
      text-transform: uppercase;
      margin: 0 0 8px;
    }

    .rencana {
      margin-bottom: 16px;
    }

    .rencana h3 {
      font-size: 10.5pt;
      margin: 0 0 4px;
    }

    .rencana p {
      margin: 0 0 6px;
      white-space: pre-line;
    }

    .label {
      font-weight: bold;
    }
  </style>
</head>

<body>
  @include('content.kelola-bos.spj.kop', ['d' => $kop])

  <div class="judul">{{ $judul }}</div>
  <div class="subjudul">
    Tahun Pelajaran {{ $semester->tahun_pelajaran }}
    @if ($jenis === 'prosem' || $jenis === 'minggu')
      — Semester {{ $semesterKeCetak === 1 ? 'Ganjil' : 'Genap' }}
    @endif
    @if ($jenis === 'paket')
      — Program Tahunan, Program Semester, Minggu Efektif,
      Rencana Pembelajaran dan Asesmen Semester {{ $semesterKeCetak === 1 ? 'Ganjil' : 'Genap' }}
    @endif
  </div>

  <table class="identitas">
    <tr>
      <td>Mata Pelajaran</td>
      <td>: {{ $master->nama }}</td>
    </tr>
    <tr>
      <td>Kelas</td>
      <td>: {{ $pengampu->rombel?->nama_rombel ?? '-' }} (Fase {{ $fase }})</td>
    </tr>
    <tr>
      <td>Guru</td>
      <td>: {{ $pengampu->ptk?->nama_ptk ?? '-' }}</td>
    </tr>
  </table>

  @if ($jenis === 'prota' || $jenis === 'paket')
    @if ($jenis === 'paket')
      <div class="bagian">Program Tahunan</div>
    @endif
    @foreach ([1, 2] as $ke)
      <p class="tebal">
        Semester {{ $ke === 1 ? 'Ganjil' : 'Genap' }} —
        alokasi {{ $tp[$ke]->sum('alokasi_jam') }} jam dari jam tersedia
        {{ $mingguEfektif[$ke]['total_jam_tersedia'] }} jam
        ({{ $mingguEfektif[$ke]['total_minggu_efektif'] }} minggu efektif)
      </p>
      <table class="data">
        <thead>
          <tr>
            <th style="width:5%">No</th>
            <th style="width:20%">Elemen</th>
            <th>Tujuan Pembelajaran</th>
            <th style="width:12%">Alokasi Jam</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($tp[$ke] as $t)
            <tr>
              <td class="tengah">{{ $loop->iteration }}</td>
              <td>{{ $t->elemen ?: '-' }}</td>
              <td>{{ $t->teks }}</td>
              <td class="tengah">{{ $t->alokasi_jam }}</td>
            </tr>
          @endforeach
          @if ($tp[$ke]->isEmpty())
            <tr>
              <td colspan="4" class="tengah">Belum ada TP semester ini.</td>
            </tr>
          @endif
          <tr>
            <td colspan="3" class="tebal">Jumlah alokasi jam</td>
            <td class="tengah tebal">{{ $tp[$ke]->sum('alokasi_jam') }}</td>
          </tr>
        </tbody>
      </table>
    @endforeach
  @endif

  @if ($jenis === 'prosem' || $jenis === 'paket')
    @if ($jenis === 'paket')
      <div class="bagian halaman-baru">
        Program Semester {{ $semesterKeCetak === 1 ? 'Ganjil' : 'Genap' }}
      </div>
    @endif
    <table class="data">
      <thead>
        <tr>
          <th style="width:5%">No</th>
          <th style="width:18%">Elemen</th>
          <th>Tujuan Pembelajaran</th>
          <th style="width:10%">Alokasi Jam</th>
          <th style="width:22%">Minggu</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($tp[$semesterKeCetak] as $t)
          <tr>
            <td class="tengah">{{ $loop->iteration }}</td>
            <td>{{ $t->elemen ?: '-' }}</td>
            <td>{{ $t->teks }}</td>
            <td class="tengah">{{ $t->alokasi_jam }}</td>
            <td>
              @if ($t->prosem_minggu)
                {{ $t->prosem_minggu->format('d/m/Y') }}
              @endif
              @if (!$t->prosem_minggu)
                Belum terjadwal
              @endif
            </td>
          </tr>
        @endforeach
        @if ($tp[$semesterKeCetak]->isEmpty())
          <tr>
            <td colspan="5" class="tengah">Belum ada TP semester ini.</td>
          </tr>
        @endif
        <tr>
          <td colspan="3" class="tebal">Jumlah alokasi jam</td>
          <td class="tengah tebal">{{ $tp[$semesterKeCetak]->sum('alokasi_jam') }}</td>
          <td></td>
        </tr>
      </tbody>
    </table>
    <p>
      Jam tersedia semester ini {{ $mingguEfektif[$semesterKeCetak]['total_jam_tersedia'] }} jam
      dari {{ $mingguEfektif[$semesterKeCetak]['total_minggu_efektif'] }} minggu efektif.
    </p>
  @endif

  @if ($jenis === 'minggu' || $jenis === 'paket')
    @if ($jenis === 'paket')
      <div class="bagian halaman-baru">
        Rincian Minggu Efektif Semester {{ $semesterKeCetak === 1 ? 'Ganjil' : 'Genap' }}
      </div>
    @endif
    <table class="data">
      <thead>
        <tr>
          <th>Bulan</th>
          <th style="width:16%">Minggu</th>
          <th style="width:20%">Minggu Efektif</th>
          <th style="width:18%">Hari Efektif</th>
          <th style="width:18%">Jam Tersedia</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($mingguEfektif[$semesterKeCetak]['per_bulan'] as $bulan)
          <tr>
            <td>{{ $bulan['label'] }}</td>
            <td class="tengah">{{ $bulan['minggu'] }}</td>
            <td class="tengah">{{ $bulan['minggu_efektif'] }}</td>
            <td class="tengah">{{ $bulan['hari_efektif'] }}</td>
            <td class="tengah">{{ $bulan['jam_tersedia'] }}</td>
          </tr>
        @endforeach
        <tr>
          <td class="tebal">Jumlah</td>
          <td class="tengah tebal">{{ $mingguEfektif[$semesterKeCetak]['total_minggu'] }}</td>
          <td class="tengah tebal">{{ $mingguEfektif[$semesterKeCetak]['total_minggu_efektif'] }}</td>
          <td class="tengah tebal">{{ $mingguEfektif[$semesterKeCetak]['total_hari_efektif'] }}</td>
          <td class="tengah tebal">{{ $mingguEfektif[$semesterKeCetak]['total_jam_tersedia'] }}</td>
        </tr>
      </tbody>
    </table>

    <table class="data">
      <thead>
        <tr>
          <th style="width:10%">Minggu</th>
          <th style="width:26%">Tanggal</th>
          <th style="width:16%">Hari Efektif</th>
          <th>Keterangan</th>
          <th style="width:18%">Keadaan</th>
        </tr>
      </thead>
      <tbody>
        @foreach ($mingguEfektif[$semesterKeCetak]['minggu'] as $m)
          <tr>
            <td class="tengah">{{ $m['nomor'] }}</td>
            <td>{{ $m['mulai']->format('d/m/Y') }} – {{ $m['selesai']->format('d/m/Y') }}</td>
            <td class="tengah">{{ $m['hari_efektif'] }} dari {{ $m['hari_sekolah'] }}</td>
            <td>
              @foreach ($m['pengurang'] as $nama)
                <div>{{ $nama }}</div>
              @endforeach
              @foreach ($m['kegiatan'] as $nama)
                <div>{{ $nama }}</div>
              @endforeach
              @if ($m['manual'])
                <div>Ditandai manual: {{ $m['alasan_manual'] }}</div>
              @endif
            </td>
            <td class="tengah">{{ $m['efektif'] ? 'Efektif' : 'Tidak efektif' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  @if ($jenis === 'paket')
    <div class="bagian halaman-baru">
      Rencana Pembelajaran dan Asesmen Semester {{ $semesterKeCetak === 1 ? 'Ganjil' : 'Genap' }}
    </div>
    @if ($tp[$semesterKeCetak]->isEmpty())
      <p>Belum ada TP semester ini.</p>
    @endif
    @foreach ($tp[$semesterKeCetak] as $t)
      <div class="rencana">
        <h3>
          {{ $loop->iteration }}. {{ $t->teks }}
          ({{ $t->elemen ?: 'Tanpa elemen' }}, alokasi {{ $t->alokasi_jam }} jam)
        </h3>
        @if (!($t->relationLoaded('rencana') && $t->rencana))
          <p>Rencana pembelajaran TP ini belum disusun.</p>
        @endif
        @if ($t->relationLoaded('rencana') && $t->rencana)
          @if ($t->rencana->tujuan)
            <p><span class="label">Tujuan:</span> {{ $t->rencana->tujuan }}</p>
          @endif
          @if ($t->rencana->profil_lulusan)
            <p><span class="label">Profil lulusan:</span> {{ $t->rencana->profil_lulusan }}</p>
          @endif
          @if ($t->rencana->kegiatan_awal)
            <p><span class="label">Kegiatan awal:</span>
{{ $t->rencana->kegiatan_awal }}</p>
          @endif
          @if ($t->rencana->kegiatan_inti)
            <p><span class="label">Kegiatan inti:</span>
{{ $t->rencana->kegiatan_inti }}</p>
          @endif
          @if ($t->rencana->kegiatan_penutup)
            <p><span class="label">Kegiatan penutup:</span>
{{ $t->rencana->kegiatan_penutup }}</p>
          @endif
          @if ($t->rencana->asesmen_bentuk || $t->rencana->asesmen_teks)
            <p>
              <span class="label">Asesmen{{ $t->rencana->asesmen_bentuk ? ' (' . $t->rencana->asesmen_bentuk . ')' : '' }}:</span>
{{ $t->rencana->asesmen_teks }}
            </p>
          @endif
          @if ($t->rencana->rubrik)
            <p><span class="label">Rubrik:</span>
{{ $t->rencana->rubrik }}</p>
          @endif
        @endif
      </div>
    @endforeach
  @endif

  <table class="ttd">
    <tr>
      <td style="width:50%">
        Mengetahui,<br>
        Kepala Sekolah
        <div class="nama-ttd">{{ $kepalaSekolah ?: '..............................' }}</div>
        @if ($nipKepala)
          <div>NIP. {{ $nipKepala }}</div>
        @endif
      </td>
      <td style="width:50%">
        @if ($tempatCetak)
          {{ $tempatCetak }}, {{ $tanggalCetak }}<br>
        @endif
        @if (!$tempatCetak)
          {{ $tanggalCetak }}<br>
        @endif
        Guru Mata Pelajaran
        <div class="nama-ttd">{{ $pengampu->ptk?->nama_ptk ?: '..............................' }}</div>
        @if ($pengampu->ptk?->nip)
          <div>NIP. {{ $pengampu->ptk->nip }}</div>
        @endif
      </td>
    </tr>
  </table>
</body>

</html>
