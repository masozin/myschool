{{-- Identitas peserta didik — halaman biodata per siswa untuk
     diselipkan di rapor (sesudah sampul). --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Identitas Peserta Didik</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.4cm 1.6cm; }
    body { font-family: 'Times New Roman', Times, serif; font-size: 11.5pt; color: #000; line-height: 1.35; margin: 0; padding: 0; }
    .siswa { page-break-after: always; }
    .siswa-terakhir { page-break-after: auto; }
    .judul { text-align: center; font-weight: bold; font-size: 13.5pt; letter-spacing: 0.5px; margin: 6px 0 4px 0; }
    .subjudul { text-align: center; font-size: 11.5pt; margin: 0 0 18px 0; }
    table { border-collapse: collapse; width: 100%; }
    .ident td { padding: 3.5px 4px; vertical-align: top; }
    .ident .no { width: 5%; }
    .ident .label { width: 34%; }
    .ident .titik { width: 3%; }
    .foto { border: 0.8pt solid #000; width: 3cm; height: 4cm; text-align: center; color: #666; font-size: 9.5pt; }
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    <div class="siswa {{ $loop->last ? 'siswa-terakhir' : '' }}">
      <p class="judul">IDENTITAS PESERTA DIDIK</p>
      <p class="subjudul">{{ $d['namaSekolah'] }} — Tahun Pelajaran {{ $d['tahunPelajaran'] }}</p>

      <table>
        <tr>
          <td>
            <table class="ident">
              <tr><td class="no">1.</td><td class="label">Nama Peserta Didik</td><td class="titik">:</td><td>{{ $d['nama'] }}</td></tr>
              <tr><td class="no">2.</td><td class="label">NIS / NISN</td><td class="titik">:</td><td>{{ $d['nis'] }} / {{ $d['nisn'] }}</td></tr>
              <tr><td class="no">3.</td><td class="label">Tempat, Tanggal Lahir</td><td class="titik">:</td><td>{{ $d['tempatLahir'] }}, {{ $d['tanggalLahir'] }}</td></tr>
              <tr><td class="no">4.</td><td class="label">Jenis Kelamin</td><td class="titik">:</td><td>{{ $d['jenisKelamin'] }}</td></tr>
              <tr><td class="no">5.</td><td class="label">Agama</td><td class="titik">:</td><td>{{ $d['agama'] }}</td></tr>
              <tr><td class="no">6.</td><td class="label">Alamat Peserta Didik</td><td class="titik">:</td><td>{{ $d['alamat'] }}</td></tr>
              <tr><td class="no">7.</td><td class="label">Nama Ayah</td><td class="titik">:</td><td>{{ $d['namaAyah'] }}</td></tr>
              <tr><td class="no">8.</td><td class="label">Pekerjaan Ayah</td><td class="titik">:</td><td>{{ $d['pekerjaanAyah'] }}</td></tr>
              <tr><td class="no">9.</td><td class="label">Nama Ibu</td><td class="titik">:</td><td>{{ $d['namaIbu'] }}</td></tr>
              <tr><td class="no">10.</td><td class="label">Pekerjaan Ibu</td><td class="titik">:</td><td>{{ $d['pekerjaanIbu'] }}</td></tr>
              <tr><td class="no">11.</td><td class="label">Nama Wali</td><td class="titik">:</td><td>{{ $d['namaWali'] }}</td></tr>
              <tr><td class="no">12.</td><td class="label">Pekerjaan Wali</td><td class="titik">:</td><td>{{ $d['pekerjaanWali'] }}</td></tr>
              <tr><td class="no">13.</td><td class="label">Nomor Telepon / HP</td><td class="titik">:</td><td>{{ $d['noHp'] }}</td></tr>
              <tr><td class="no">14.</td><td class="label">Kelas</td><td class="titik">:</td><td>{{ $d['kelas'] }}</td></tr>
              <tr><td class="no">15.</td><td class="label">Nama Sekolah</td><td class="titik">:</td><td>{{ $d['namaSekolah'] }}</td></tr>
              <tr><td class="no">16.</td><td class="label">Alamat Sekolah</td><td class="titik">:</td><td>{{ $d['alamatSekolah'] }}</td></tr>
            </table>
          </td>
          <td style="width:3.2cm; vertical-align:top; padding-left:10px">
            <div class="foto"><br><br>Foto<br>3 × 4</div>
          </td>
        </tr>
      </table>
    </div>
  @endforeach
</body>

</html>
