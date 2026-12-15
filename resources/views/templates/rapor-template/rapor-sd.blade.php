{{-- Template Rapor SD Kurikulum Merdeka — meniru printout rapor
     SDN 01 Toto Rejo (contoh erapor.pdf): halaman 1 nilai akhir +
     capaian kompetensi, halaman 2 kokurikuler, ekstrakurikuler,
     ketidakhadiran, catatan wali, kenaikan, tanda tangan. --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Rapor</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.4cm 1.6cm 1.4cm 1.6cm; }
    body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 10pt; color: #000; line-height: 1.25; margin: 0; padding: 0; }
    .siswa { page-break-after: always; }
    .siswa-terakhir { page-break-after: auto; }
    .halaman2 { page-break-before: always; }
    /* Blok bawah (tanda tangan + kaki) menempel di dasar
       halaman (perintah pemilik 2026-12-12), bukan mengikuti
       akhir isi. Tinggi wadah = tinggi isi A4 sesudah margin
       atas-bawah 1,4cm (29,7 - 2,8 = 26,9cm), dikurangi
       sedikit agar tidak tumpah ke halaman kosong. */
    .halaman { position: relative; height: 26.6cm; }
    /* Kaki ±0,6cm dari dasar kertas: wadah berakhir 1,4cm
       dari dasar (margin), jadi kaki diturunkan 0,8cm
       melewati dasar wadah (perintah pemilik 2026-12-12). */
    .bawah { position: absolute; bottom: -0.8cm; left: 0; right: 0; }
    table { border-collapse: collapse; width: 100%; }
    .ident { border-bottom: 0.6pt solid #000; margin-bottom: 10px; }
    .ident td { padding: 1px 4px; vertical-align: top; }
    .ident .label { width: 15%; }
    .ident .isi { width: 50%; }
    .ident .label2 { width: 17%; white-space: nowrap; }
    .ident .isi2 { width: 18%; white-space: nowrap; }
    /* Nama dua baris: baris kedua lurus di bawah awal nama,
       bukan di bawah titik dua. */
    .ident .isi { padding-left: 14px; text-indent: -10px; }
    .judul { text-align: center; font-weight: bold; font-size: 12pt; margin: 14px 0 10px 0; letter-spacing: 0.4px; }
    .nilai th, .nilai td { border: 0.6pt solid #000; padding: 4px 6px; vertical-align: top; }
    .nilai th { text-align: center; font-weight: bold; }
    .nilai .angka { text-align: center; width: 10%; }
    .nilai .mapel { width: 23%; }
    .nilai .deskripsi { width: 62%; }
    .nilai td.deskripsi { font-size: 9.5pt; }
    .nilai .no { text-align: center; width: 5%; }
    .seksi { font-weight: bold; margin: 12px 0 6px 0; }
    .narasi { text-align: justify; margin: 0 0 6px 0; }
    .ekskul th, .ekskul td { border: 0.6pt solid #000; padding: 4px 6px; vertical-align: top; }
    .ekskul th { text-align: center; font-weight: bold; }
    .dua-kolom { width: 100%; }
    .dua-kolom > tbody > tr > td { vertical-align: top; padding: 0; }
    .kotak th, .kotak td { border: 0.6pt solid #000; padding: 4px 6px; vertical-align: top; }
    .kotak th { text-align: left; font-weight: bold; }
    .ttd td { vertical-align: top; padding: 2px 6px; }
    .tengah { text-align: center; }
    .garis-nama { margin-top: 52px; }
    .kaki { margin-top: 10px; font-size: 9pt; }
    .cap-draf { border: 2.5pt double #c00; color: #c00; text-align: center; font-weight: bold; font-size: 15pt; letter-spacing: 2px; padding: 5px 8px; margin-bottom: 10px; }
    .cap-draf-sub { font-size: 9pt; font-weight: normal; letter-spacing: 0.3px; margin-top: 2px; }
    @include('templates.rapor-template.partials.identitas-css')
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    <div class="{{ $loop->last ? 'siswa-terakhir' : 'siswa' }}">

      {{-- ══════ IDENTITAS PESERTA DIDIK (tanpa nomor) ══════
           Halaman pertama tiap siswa seperti lembar identitas
           rapor kertas (contoh foto pemilik 2026-12-15);
           nomor halaman rapor nilai mulai 1 sesudahnya. --}}
      @include('templates.rapor-template.partials.identitas-isi', ['d' => $d['identitas'], 'idnTerakhir' => false])

      {{-- ══════════ HALAMAN 1 ══════════ --}}
      <div class="halaman">
      @if ($d['draf'] ?? false)
        <div class="cap-draf">DRAF — BELUM FINAL<div class="cap-draf-sub">Dokumen ini dicetak sebelum finalisasi rapor dan bukan rapor resmi.</div></div>
      @endif
      <table class="ident">
        <tr>
          <td class="label">Nama</td><td class="isi">: {{ $d['nama'] }}</td>
          <td class="label2">Kelas</td><td class="isi2">: {{ $d['kelas'] }}</td>
        </tr>
        <tr>
          <td class="label">NIS/NISN</td><td class="isi">: {{ $d['nis'] }} / {{ $d['nisn'] }}</td>
          <td class="label2">Fase</td><td class="isi2">: {{ $d['fase'] }}</td>
        </tr>
        <tr>
          <td class="label">Nama Sekolah</td><td class="isi">: {{ $d['namaSekolah'] }}</td>
          <td class="label2">Semester</td><td class="isi2">: {{ $d['semesterKe'] }}</td>
        </tr>
        <tr>
          <td class="label" style="padding-bottom:7px">NPSN</td><td class="isi" style="padding-bottom:7px">: {{ $d['npsn'] }}</td>
          <td class="label2" style="padding-bottom:7px">Tahun Pelajaran</td><td class="isi2" style="padding-bottom:7px">: {{ $d['tahunPelajaran'] }}</td>
        </tr>
      </table>

      <div class="judul">LAPORAN HASIL BELAJAR (RAPOR)</div>

      <table class="nilai">
        <thead>
          <tr>
            <th class="no">No</th>
            <th class="mapel">Mata Pelajaran</th>
            <th class="angka">Nilai Akhir</th>
            <th class="deskripsi">Capaian Kompetensi</th>
          </tr>
        </thead>
        <tbody>
          @foreach ($d['nilai'] as $n)
            <tr>
              <td class="no">{{ $n['nomor'] }}</td>
              <td>{{ $n['nama'] }}</td>
              <td class="angka">{{ $n['nilai'] !== null ? (int) round($n['nilai']) : '' }}</td>
              <td class="deskripsi">{{ $n['deskripsi'] ?? '' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <div class="bawah"><div class="kaki">{{ $d['kelas'] }} | {{ $d['nama'] }} | {{ $d['nis'] }}</div></div>
      </div>

      {{-- ══════════ HALAMAN 2 ══════════ --}}
      <div class="halaman2 halaman">
      @if ($d['draf'] ?? false)
        <div class="cap-draf">DRAF — BELUM FINAL<div class="cap-draf-sub">Dokumen ini dicetak sebelum finalisasi rapor dan bukan rapor resmi.</div></div>
      @endif
        <table class="ident">
          <tr>
            <td class="label">Nama</td><td class="isi">: {{ $d['nama'] }}</td>
            <td class="label2">Kelas</td><td class="isi2">: {{ $d['kelas'] }}</td>
          </tr>
          <tr>
            <td class="label">NIS/NISN</td><td class="isi">: {{ $d['nis'] }} / {{ $d['nisn'] }}</td>
            <td class="label2">Fase</td><td class="isi2">: {{ $d['fase'] }}</td>
          </tr>
          <tr>
            <td class="label">Nama Sekolah</td><td class="isi">: {{ $d['namaSekolah'] }}</td>
            <td class="label2">Semester</td><td class="isi2">: {{ $d['semesterKe'] }}</td>
          </tr>
          <tr>
            <td class="label" style="padding-bottom:7px">NPSN</td><td class="isi" style="padding-bottom:7px">: {{ $d['npsn'] }}</td>
            <td class="label2" style="padding-bottom:7px">Tahun Pelajaran</td><td class="isi2" style="padding-bottom:7px">: {{ $d['tahunPelajaran'] }}</td>
          </tr>
        </table>

        <table class="kotak" style="margin-top:14px">
          <tr><th style="text-align:center">KOKURIKULER</th></tr>
          <tr><td><p class="narasi" style="margin:0">{{ $d['narasiKoku'] ?? '' }}</p></td></tr>
        </table>

        <table class="ekskul" style="margin-top:14px">
          <thead>
            <tr><th style="width:6%">No</th><th style="width:30%">Ekstrakurikuler</th><th>Keterangan</th></tr>
          </thead>
          <tbody>
            @foreach ($d['ekskul'] as $e)
              <tr>
                <td class="tengah">{{ $loop->iteration }}</td>
                <td>{{ $e['nama'] }}</td>
                <td>{{ $e['keterangan'] }}</td>
              </tr>
            @endforeach
            @if (empty($d['ekskul']))
              <tr><td class="tengah">1</td><td></td><td></td></tr>
            @endif
          </tbody>
        </table>

        <table class="dua-kolom" style="margin-top:14px">
          <tr>
            <td style="width:48%; padding-right:8px">
              <table class="kotak">
                <tr><th colspan="2">Ketidakhadiran</th></tr>
                <tr><td style="width:55%">Sakit</td><td>: {{ $d['hadir']['sakit'] > 0 ? $d['hadir']['sakit'] . ' hari' : '- hari' }}</td></tr>
                <tr><td>Izin</td><td>: {{ $d['hadir']['izin'] > 0 ? $d['hadir']['izin'] . ' hari' : '- hari' }}</td></tr>
                <tr><td>Tanpa Keterangan</td><td>: {{ $d['hadir']['alpa'] > 0 ? $d['hadir']['alpa'] . ' hari' : '- hari' }}</td></tr>
              </table>
            </td>
            <td style="width:52%; padding-left:8px">
              <table class="kotak">
                <tr><th>Catatan Wali Kelas</th></tr>
                <tr><td style="height:72px">{{ $d['catatanWali'] ?? '' }}</td></tr>
              </table>
            </td>
          </tr>
        </table>

        <div class="seksi" style="margin-top:14px">Tanggapan Orang Tua/Wali Murid</div>
        <div style="border:0.6pt solid #000; height:84px"></div>

        @if ($d['kenaikanTeks'])
          <p style="margin:12px 0 0 0"><strong>Keterangan Kenaikan Kelas : {{ $d['kenaikanTeks'] }}</strong></p>
        @endif

        <table class="ttd" style="margin-top:14px">
          <tr>
            <td style="width:34%"></td>
            <td style="width:32%"></td>
            <td style="width:34%">{{ $d['tempat'] }}@if ($d['tanggalTeks']), {{ $d['tanggalTeks'] }}@endif</td>
          </tr>
          <tr>
            <td>Orang Tua Murid</td>
            <td></td>
            <td>Wali Kelas</td>
          </tr>
          <tr><td colspan="3" style="height:64px"></td></tr>
          <tr>
            <td>......................................</td>
            <td></td>
            <td><strong>{{ $d['waliNama'] }}</strong><br>NIP. {{ $d['waliNip'] ?? '-' }}</td>
          </tr>
        </table>

        <table class="ttd" style="margin-top:6px">
          <tr><td class="tengah">Kepala Sekolah</td></tr>
          <tr><td style="height:64px"></td></tr>
          <tr><td class="tengah"><strong>{{ $d['kepsekNama'] }}</strong><br>NIP. {{ $d['kepsekNip'] ?? '-' }}</td></tr>
        </table>

        <div class="bawah"><div class="kaki">{{ $d['kelas'] }} | {{ $d['nama'] }} | {{ $d['nis'] }}</div></div>
      </div>

    </div>
  @endforeach
  {{-- Nomor halaman tiap lembar PDF, kanan bawah sejajar kaki.
       Nomornya per siswa: $halamanPerSiswa berisi jumlah
       halaman tiap siswa berurutan (dihitung controller,
       termasuk lembar identitasnya), nomor global dompdf
       diterjemahkan menjadi nomor lokal siswa pemilik lembar
       itu. Lembar pertama tiap siswa adalah Identitas
       Peserta Didik dan TIDAK bernomor; rapor nilai mulai
       Halaman 1 sesudahnya, totalnya tanpa lembar identitas.
       Kosong (cetak satu siswa) berarti seluruh dokumen
       milik satu siswa itu. --}}
  <script type="text/php">
    if (isset($pdf)) {
      // Rata kanan ke tepi margin kanan (1,6cm = 45pt dari
      // tepi kertas A4 595pt): lebar teks dihitung per lembar
      // karena jumlah halamannya berubah-ubah.
      $pdf->page_script('
        $batas = {!! json_encode(array_values($halamanPerSiswa ?? [])) !!};
        if (empty($batas)) {
          $batas = [$PAGE_COUNT];
        }
        $lokal = $PAGE_NUM;
        $total = $PAGE_COUNT;
        $awal = 1;
        foreach ($batas as $jml) {
          if ($PAGE_NUM >= $awal && $PAGE_NUM < $awal + $jml) {
            $lokal = $PAGE_NUM - $awal + 1;
            $total = $jml;
            break;
          }
          $awal += $jml;
        }
        if ($lokal > 1) {
          $nomor = $lokal - 1;
          $totalNilai = max(1, $total - 1);
          $teks = "Halaman $nomor dari $totalNilai";
          $font = $fontMetrics->getFont("helvetica");
          $lebar = $fontMetrics->getTextWidth($teks, $font, 9);
          $pdf->text(595 - 45 - $lebar, 802, $teks, $font, 9);
        }
      ');
    }
  </script>
</body>

</html>
