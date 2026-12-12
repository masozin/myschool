{{-- Template Lembar P5 — meniru printout "Rapor Projek Penguatan
     Profil Pelajar Pancasila" eRapor lama: satu lembar per projek,
     kisi capaian per dimensi dengan tanda √ pada tingkatnya,
     Catatan Proses, dan tanda tangan. Data berasal dari migrasi
     eRapor (Fase 1F). --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Rapor P5</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.4cm 1.6cm 1.4cm 1.6cm; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; color: #000; line-height: 1.25; margin: 0; padding: 0; }
    .lembar { page-break-after: always; }
    /* Sama seperti rapor-sd (perintah pemilik 2026-12-12):
       tanda tangan menempel di dasar halaman. */
    .halaman { position: relative; height: 25.9cm; }
    .bawah { position: absolute; bottom: 0; left: 0; right: 0; }
    .lembar-terakhir { page-break-after: auto; }
    table { border-collapse: collapse; width: 100%; }
    .judul { text-align: center; font-weight: bold; font-size: 12.5pt; margin: 4px 0 12px 0; letter-spacing: 0.4px; }
    .cap-draf { border: 2.5pt double #c00; color: #c00; text-align: center; font-weight: bold; font-size: 15pt; letter-spacing: 2px; padding: 5px 8px; margin-bottom: 10px; }
    .cap-draf-sub { font-size: 9pt; font-weight: normal; letter-spacing: 0.3px; margin-top: 2px; }
    .ident td { padding: 1px 4px; vertical-align: top; }
    .ident .label { width: 21%; }
    .ident .isi { width: 29%; }
    .projek { font-weight: bold; margin: 14px 0 2px 0; }
    .projek-desk { text-align: justify; margin: 0 0 8px 0; }
    .kisi th, .kisi td { border: 0.6pt solid #000; padding: 4px 6px; vertical-align: top; }
    .kisi th { text-align: center; font-weight: bold; font-size: 10pt; }
    .kisi .no { text-align: center; width: 5%; }
    .kisi .tingkat { text-align: center; width: 11%; }
    .kisi .centang { font-family: 'DejaVu Sans', sans-serif; }
    .kisi .dimensi td { font-weight: bold; }
    .kisi .sub { font-weight: bold; }
    .seksi { font-weight: bold; margin: 12px 0 6px 0; }
    .narasi { text-align: justify; margin: 0 0 6px 0; }
    .ttd td { vertical-align: top; padding: 2px 6px; }
    .tengah { text-align: center; }
    .garis-nama { margin-top: 52px; }
    .nama-ttd { font-weight: bold; text-decoration: underline; }
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    <div class="{{ $loop->last ? 'lembar-terakhir' : 'lembar' }} halaman">
      <div class="judul">RAPOR PROJEK PENGUATAN PROFIL PELAJAR PANCASILA</div>
      @if ($d['draf'] ?? false)
        <div class="cap-draf">DRAF — BELUM FINAL<div class="cap-draf-sub">Dokumen ini dicetak sebelum finalisasi rapor dan bukan rapor resmi.</div></div>
      @endif

      <table class="ident">
        <tr>
          <td class="label">Nama</td><td class="isi">: {{ $d['nama'] }}</td>
          <td class="label">Kelas</td><td class="isi">: {{ $d['kelas'] }}</td>
        </tr>
        <tr>
          <td class="label">NIS/NISN</td><td class="isi">: {{ $d['nis'] }} / {{ $d['nisn'] }}</td>
          <td class="label">Fase</td><td class="isi">: {{ $d['fase'] }}</td>
        </tr>
        <tr>
          <td class="label">Nama Sekolah</td><td class="isi">: {{ $d['namaSekolah'] }}</td>
          <td class="label">Tahun Pelajaran</td><td class="isi">: {{ $d['tahunPelajaran'] }}</td>
        </tr>
        <tr>
          <td class="label">NPSN</td><td class="isi">: {{ $d['npsn'] }}</td>
          <td class="label"></td><td class="isi"></td>
        </tr>
      </table>

      <p class="projek">Projek {{ $d['projekNomor'] }} | {{ $d['projekNama'] }}</p>
      @if ($d['projekDeskripsi'])
        <p class="projek-desk">{{ $d['projekDeskripsi'] }}</p>
      @endif

      <table class="kisi">
        <thead>
          <tr>
            <th class="no">No</th>
            <th>{{ $d['projekNama'] }}</th>
            <th class="tingkat">Mulai Berkembang</th>
            <th class="tingkat">Sedang Berkembang</th>
            <th class="tingkat">Berkembang Sesuai Harapan</th>
            <th class="tingkat">Sangat Berkembang</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['baris'] as $b)
            @if ($b['tipe'] === 'dimensi')
              <tr class="dimensi">
                <td></td>
                <td colspan="5">{{ $b['teks'] }}</td>
              </tr>
            @endif
            @if ($b['tipe'] === 'capaian')
              <tr>
                <td class="no">{{ $b['nomor'] }}</td>
                <td><span class="sub">* {{ $b['subelemen'] }}.</span><br>{{ $b['capaian'] }}</td>
                <td class="tingkat centang">@if ($b['tingkat'] === 1)&#8730;@endif</td>
                <td class="tingkat centang">@if ($b['tingkat'] === 2)&#8730;@endif</td>
                <td class="tingkat centang">@if ($b['tingkat'] === 3)&#8730;@endif</td>
                <td class="tingkat centang">@if ($b['tingkat'] === 4)&#8730;@endif</td>
              </tr>
            @endif
          @endforeach
        </tbody>
      </table>

      @if ($d['catatan'])
        <p class="seksi">Catatan Proses</p>
        <p class="narasi">{{ $d['catatan'] }}</p>
      @endif

      <div class="bawah">
      <table class="ttd">
        <tr>
          <td style="width: 50%;">Mengetahui<br>Orang Tua/Wali,</td>
          <td style="width: 50%;">{{ $d['tempat'] }}@if ($d['tempat'] && $d['tanggalTeks']), @endif{{ $d['tanggalTeks'] }}<br>Wali Kelas,</td>
        </tr>
        <tr>
          <td><div class="garis-nama">..........................</div></td>
          <td>
            <div class="garis-nama"><span class="nama-ttd">{{ $d['waliNama'] }}</span></div>
            @if ($d['waliNip'])
              <div>NIP. {{ $d['waliNip'] }}</div>
            @endif
          </td>
        </tr>
      </table>
      <table class="ttd" style="margin-top: 6px;">
        <tr>
          <td class="tengah">Mengetahui<br>Kepala Sekolah</td>
        </tr>
        <tr>
          <td class="tengah">
            <div class="garis-nama"><span class="nama-ttd">{{ $d['kepsekNama'] }}</span></div>
            @if ($d['kepsekNip'])
              <div>NIP. {{ $d['kepsekNip'] }}</div>
            @endif
          </td>
        </tr>
      </table>
      </div>
    </div>
  @endforeach
</body>

</html>
