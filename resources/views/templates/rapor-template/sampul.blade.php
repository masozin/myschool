{{-- Sampul rapor — halaman sampul per siswa: judul rapor, nama
     sekolah, nama + NISN peserta didik, alamat & tahun pelajaran. --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Sampul Rapor</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.6cm; }
    body { font-family: 'Times New Roman', Times, serif; color: #000; margin: 0; padding: 0; }
    .siswa { page-break-after: always; text-align: center; }
    .siswa-terakhir { page-break-after: auto; }
    .batas { border: 2.2pt solid #000; padding: 46px 30px 40px 30px; min-height: 880px; }
    .judul-kecil { font-size: 13pt; letter-spacing: 2px; margin: 0; }
    .judul-besar { font-size: 30pt; font-weight: bold; letter-spacing: 6px; margin: 10px 0 0 0; }
    .judul-sub { font-size: 15pt; font-weight: bold; letter-spacing: 1px; margin: 6px 0 0 0; }
    .kurikulum { font-size: 12.5pt; margin-top: 8px; letter-spacing: 1px; }
    .sekolah { font-size: 17pt; font-weight: bold; margin-top: 74px; text-transform: uppercase; }
    .npsn { font-size: 11.5pt; margin-top: 4px; }
    .kotak-nama { border: 1pt solid #000; margin: 92px 42px 0 42px; padding: 20px 16px; }
    .kotak-nama .label { font-size: 11pt; letter-spacing: 1px; margin: 0; }
    .kotak-nama .nama { font-size: 16pt; font-weight: bold; margin: 8px 0 4px 0; text-transform: uppercase; }
    .kotak-nama .nisn { font-size: 12pt; margin: 0; }
    .bawah { margin-top: 96px; font-size: 12pt; line-height: 1.5; }
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    <div class="siswa {{ $loop->last ? 'siswa-terakhir' : '' }}">
      <div class="batas">
        <p class="judul-kecil">LAPORAN HASIL BELAJAR</p>
        <p class="judul-besar">RAPOR</p>
        <p class="judul-sub">PESERTA DIDIK</p>
        <p class="kurikulum">KURIKULUM MERDEKA</p>

        <p class="sekolah">{{ $d['namaSekolah'] }}</p>
        <p class="npsn">NPSN {{ $d['npsn'] }}</p>

        <div class="kotak-nama">
          <p class="label">NAMA PESERTA DIDIK</p>
          <p class="nama">{{ $d['nama'] }}</p>
          <p class="nisn">NIS / NISN : {{ $d['nis'] }} / {{ $d['nisn'] }}</p>
        </div>

        <div class="bawah">
          <div>{{ $d['alamatSekolah'] }}</div>
          <div>Tahun Pelajaran {{ $d['tahunPelajaran'] }}</div>
        </div>
      </div>
    </div>
  @endforeach
</body>

</html>
