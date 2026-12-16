<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Piagam Penghargaan</title>
  <style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "Times New Roman", Times, serif; color: #1d1d1d; }
    .piagam {
      position: relative;
      width: 297mm;
      height: 209mm;
      overflow: hidden;
      background: #ffffff;
      page-break-after: always;
    }
    .piagam.terakhir { page-break-after: auto; }
    .latar {
      position: absolute;
      left: 0;
      top: 0;
      width: 297mm;
      height: 210mm;
    }
    /* Isi diturunkan dari bingkai latar atas:
       padding atas 19,5 -> 21,5 mm lalu 22,5 mm
       (permintaan pemilik 2026-12-17, turun 2 mm
       kemudian 1 mm lagi); padding bawah dikurangi
       sebanding supaya total tetap 1 halaman. Gambar
       bingkai latar tidak bergerak. */
    /* Padding kiri/kanan WAJIB sama (28 mm): padding
       lama 30/26 mm membuat tengah isi di 150,5 mm,
       bergeser 2 mm ke kanan dari tengah halaman
       148,5 mm, sehingga judul, pembatas, nama, dan
       kalimat terasa kurang rata tengah (laporan
       pemilik 2026-12-17). Lebar isi tetap 241 mm. */
    .isi {
      position: relative;
      padding: 22.5mm 28mm 7mm 28mm;
      text-align: center;
    }
    /* Kepala piagam tidak ikut bergeser: lebar dan
       geseran ini mengembalikan posisinya persis
       seperti sebelum padding diluruskan
       (x 30-271 mm). */
    table.kepala { width: 241mm; margin-left: 2mm; border-collapse: collapse; }
    table.kepala td { vertical-align: middle; }
    .logo-kiri { width: 14mm; height: 14mm; }
    .logo-kanan { width: 13mm; height: 13mm; }
    .nama-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 14pt;
      font-weight: bold;
      letter-spacing: 0.3pt;
      color: #444444;
      padding-left: 3.5mm;
    }
    .sub-sekolah {
      text-align: left;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 10pt;
      color: #666666;
      padding-left: 3.5mm;
      padding-top: 1mm;
    }
    /* padding-left sebesar letter-spacing: ruang
       ekstra sesudah huruf terakhir membuat teks
       rata tengah bergeser ke kiri setengah
       letter-spacing; padding ini meniadakannya. */
    .judul {
      margin-top: 0.5mm;
      padding-left: 6pt;
      font-size: 40pt;
      letter-spacing: 6pt;
      line-height: 1.05;
      color: #111111;
    }
    .judul-2 {
      margin-top: 1mm;
      padding-left: 9pt;
      font-size: 18pt;
      letter-spacing: 9pt;
      line-height: 1.2;
      color: #c8102e;
    }
    .pembatas { margin-top: 2.5mm; }
    .diberikan {
      margin-top: 3.5mm;
      padding-left: 3pt;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 12.5pt;
      letter-spacing: 3pt;
      color: #333333;
    }
    .nama-siswa {
      margin-top: 4.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 30pt;
      font-weight: bold;
      letter-spacing: 0.4pt;
      line-height: 1.15;
      color: #b5121b;
    }
    .nama-siswa.nama-sedang { font-size: 25pt; }
    .nama-siswa.nama-kecil { font-size: 20pt; }
    .nis {
      margin-top: 3.5mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 12pt;
      color: #333333;
    }
    /* Wadah kalimat 210 mm rata tengah halaman
       (x 43,5-253,5 mm), pemutusan baris sesudah nama
       kelas (permintaan pemilik 2026-12-17): baris
       pertama berakhir pada frasa kelas (188,5 mm pada
       14,5 pt untuk Kelas 6 Ganjil), baris berikutnya
       "di <sekolah> Tahun Pelajaran ..., meraih
       Peringkat ke-... dengan" (189,0 mm) lalu "Jumlah
       Nilai ..." — tetap 3 baris seperti sebelumnya.
       Teks terpanjang baris kedua berakhir di
       x 243 mm, jauh dari QR; QR digeser sedikit ke
       kanan (right 16 -> 14,5 mm, mulai x 255,5 mm)
       supaya tepi wadah tidak mepet kotak QR. */
    .kalimat {
      margin: 4mm auto 0 auto;
      width: 210mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 14.5pt;
      line-height: 1.45;
      color: #222222;
    }
    .titimangsa {
      margin-top: 4mm;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 13pt;
    }
    table.tanda-tangan {
      width: 100%;
      margin-top: 3mm;
      border-collapse: collapse;
      font-family: Helvetica, Arial, sans-serif;
    }
    table.tanda-tangan td { width: 44%; vertical-align: top; text-align: center; }
    table.tanda-tangan td.tengah { width: 12%; }
    .jabatan { position: relative; z-index: 2; font-size: 12.5pt; color: #333333; }
    /* Ruang ttd 20 mm: ttd setinggi 30 mm menumpuk
       10 mm ke nama, jadi puncaknya tepat di bawah
       label jabatan tanpa celah kosong (ruang 30 mm
       terasa terlalu tinggi, laporan pemilik
       2026-12-17). */
    .ruang-ttd { position: relative; height: 20mm; }
    /* Pola kartu pelajar diskalakan ke piagam: ttd
       setinggi 30 mm di tengah menumpuk sepertiga
       tingginya ke nama dan miring -3 derajat, cap
       41 mm di kiri menimpa ttd dari belakang, agak
       transparan, agak naik (dasar 8 mm di bawah
       dasar ruang ttd). Cap sengaja TIDAK dimiringkan:
       gambar 41 mm miring -8 derajat kotak
       pembatasnya 41 x (cos 8 + sin 8) = 46,3 mm
       sehingga terbaca 46,3 mm di PDF editor walau
       lingkaran capnya 41 mm (laporan pemilik
       2026-12-17); tegak membuat ukuran terukur sama
       dengan ukuran terlihat 4,1 cm. Ukuran eksplisit
       dari pengendali (rasio asli); max-* pengaman. */
    .ttd-ks {
      position: absolute;
      left: 50%;
      bottom: -10mm;
      max-width: 70mm;
      max-height: 30mm;
      z-index: 3;
      transform: rotate(-3deg);
    }
    .cap-sekolah {
      position: absolute;
      left: 50%;
      bottom: -8mm;
      max-width: 41mm;
      max-height: 41mm;
      opacity: 0.85;
      z-index: 1;
    }
    .nama-ttd {
      display: inline-block;
      position: relative;
      z-index: 2;
      min-width: 66mm;
      padding-bottom: 1mm;
      border-bottom: 0.4mm solid #c8102e;
      font-size: 13pt;
      font-weight: bold;
    }
    .nip { position: relative; z-index: 2; margin-top: 1.2mm; font-size: 10.5pt; color: #333333; }
    .qr-wrap {
      position: absolute;
      right: 14.5mm;
      top: 67mm;
      width: 27mm;
      text-align: center;
      font-family: Helvetica, Arial, sans-serif;
      font-size: 7pt;
      color: #555555;
    }
    .qr-wrap img { width: 25mm; height: 25mm; }
  </style>
</head>
<body>
  @foreach ($daftar as $d)
    <div class="piagam{{ $loop->last ? ' terakhir' : '' }}">
      {{-- Bingkai pita merah gambar PNG aset public:
           SVG inline tidak dirender dompdf di mesin
           pemilik sehingga hasil cetak polos. --}}
      @if ($d['bingkai'])
        <img class="latar" src="{{ $d['bingkai'] }}">
      @endif

      <div class="isi">
        <table class="kepala">
          <tr>
            <td style="width:16mm">
              @if ($d['logoKiri'])
                <img class="logo-kiri" src="{{ $d['logoKiri'] }}">
              @endif
            </td>
            <td>
              <div class="nama-sekolah">{{ $d['namaSekolah'] }}</div>
              @if ($d['subSekolah'])
                <div class="sub-sekolah">{{ $d['subSekolah'] }}</div>
              @endif
            </td>
            <td style="width:32mm; text-align:right">
              @if ($d['logoSekolah'])
                <img class="logo-kanan" src="{{ $d['logoSekolah'] }}">
              @endif
              @if ($d['logoTwh'])
                <img class="logo-kanan" src="{{ $d['logoTwh'] }}">
              @endif
            </td>
          </tr>
        </table>

        <div class="judul">PIAGAM</div>
        <div class="judul-2">PENGHARGAAN</div>
        <div class="pembatas">
          @if ($d['pembatas'])
            <img src="{{ $d['pembatas'] }}" style="width:110mm; height:6mm">
          @endif
        </div>
        <div class="diberikan">DIBERIKAN KEPADA</div>
        <div class="nama-siswa {{ $d['kelasNama'] }}">{{ $d['nama'] }}</div>
        <div class="nis">NIS: {{ $d['nis'] }} &nbsp;&nbsp; NISN: {{ $d['nisn'] }}</div>
        <div class="kalimat">Sebagai apresiasi atas capaian belajar pada Sumatif Akhir Semester {{ $d['semesterLabel'] }} {{ $d['kelasLabel'] }}<br>di {{ $d['namaSekolah'] }} Tahun Pelajaran {{ $d['tahunPelajaran'] }}, meraih Peringkat ke-{{ $d['peringkat'] }} dengan Jumlah Nilai {{ $d['jumlahTeks'] }}.</div>
        <div class="titimangsa">{{ $d['titimangsa'] }}</div>

        <table class="tanda-tangan">
          <tr>
            <td>
              <div class="jabatan">Kepala Sekolah,</div>
              <div class="ruang-ttd">
                @if ($d['capSekolah'])
                  <img class="cap-sekolah" src="{{ $d['capSekolah'] }}" style="width:{{ $d['capLebar'] }}mm; height:{{ $d['capTinggi'] }}mm; margin-left:{{ $d['capGeser'] }}mm">
                @endif
                @if ($d['ttdKs'])
                  <img class="ttd-ks" src="{{ $d['ttdKs'] }}" style="width:{{ $d['ttdKsLebar'] }}mm; height:{{ $d['ttdKsTinggi'] }}mm; margin-left:{{ $d['ttdKsGeser'] }}mm; bottom:{{ $d['ttdKsBawah'] }}mm">
                @endif
              </div>
              <span class="nama-ttd">{{ $d['kepsekNama'] }}</span>
              <div class="nip">NIP. {{ $d['kepsekNip'] }}</div>
            </td>
            <td class="tengah"></td>
            <td>
              <div class="jabatan">Guru Kelas,</div>
              <div class="ruang-ttd"></div>
              <span class="nama-ttd">{{ $d['waliNama'] }}</span>
              <div class="nip">NIP. {{ $d['waliNip'] }}</div>
            </td>
          </tr>
        </table>
      </div>

      @if ($d['qr'])
        <div class="qr-wrap">
          <img src="{{ $d['qr'] }}">
          <div>Daftar Siswa Berprestasi</div>
        </div>
      @endif
    </div>
  @endforeach
</body>
</html>
