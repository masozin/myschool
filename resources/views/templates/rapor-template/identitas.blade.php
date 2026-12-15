{{-- Identitas peserta didik mandiri — lembar biodata per siswa
     seperti contoh foto pemilik 2026-12-15, untuk dicetak
     sendiri (tombol Identitas di halaman cetak rapor) tanpa
     ikut rapor nilai. Isi dan gayanya sama persis dengan
     halaman pertama cetak rapor. --}}
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
  <title>Identitas Peserta Didik</title>
  <style>
    * { box-sizing: border-box; }
    @page { size: A4 portrait; margin: 1.4cm 1.6cm; }
    body { margin: 0; padding: 0; }
    @include('templates.rapor-template.partials.identitas-css')
  </style>
</head>

<body>
  @foreach ($daftar as $d)
    @include('templates.rapor-template.partials.identitas-isi', ['d' => $d, 'idnTerakhir' => $loop->last])
  @endforeach
</body>

</html>
