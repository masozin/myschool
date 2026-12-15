{{-- Isi halaman Identitas Peserta Didik, urutan dan tata letak
     persis contoh foto pemilik 2026-12-15. Dipakai templat
     rapor (halaman pertama tiap siswa) dan templat identitas
     mandiri. $d = data identitas, $idnTerakhir = halaman
     terakhir dokumen (tanpa page-break sesudahnya). --}}
<div class="idn-halaman {{ ($idnTerakhir ?? false) ? 'idn-akhir' : '' }}">
  <p class="idn-judul">IDENTITAS PESERTA DIDIK</p>

  <table class="idn-tabel">
    <tr><td class="idn-label">Nama Peserta Didik</td><td class="idn-titik">:</td><td>{{ $d['nama'] }}</td></tr>
    <tr><td class="idn-label">NIS/NISN</td><td class="idn-titik">:</td><td>{{ $d['nis'] }} / {{ $d['nisn'] }}</td></tr>
    <tr><td class="idn-label">Tempat, tanggal Lahir</td><td class="idn-titik">:</td><td>{{ $d['tempatTanggalLahir'] }}</td></tr>
    <tr><td class="idn-label">Jenis Kelamin</td><td class="idn-titik">:</td><td>{{ $d['jenisKelamin'] }}</td></tr>
    <tr><td class="idn-label">Agama</td><td class="idn-titik">:</td><td>{{ $d['agama'] }}</td></tr>
    <tr><td class="idn-label">Pendidikan Sebelumnya</td><td class="idn-titik">:</td><td>{{ $d['pendidikanSebelumnya'] }}</td></tr>
    <tr><td class="idn-label">Alamat Peserta Didik</td><td class="idn-titik">:</td><td>{{ $d['alamat'] }}</td></tr>
    <tr><td class="idn-label">Nama Orang Tua</td><td class="idn-titik"></td><td></td></tr>
    <tr><td class="idn-label idn-sub">Ayah</td><td class="idn-titik">:</td><td>{{ $d['namaAyah'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Ibu</td><td class="idn-titik">:</td><td>{{ $d['namaIbu'] }}</td></tr>
    <tr><td class="idn-label">Pekerjaan Orang Tua</td><td class="idn-titik"></td><td></td></tr>
    <tr><td class="idn-label idn-sub">Ayah</td><td class="idn-titik">:</td><td>{{ $d['pekerjaanAyah'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Ibu</td><td class="idn-titik">:</td><td>{{ $d['pekerjaanIbu'] }}</td></tr>
    <tr><td class="idn-label">Alamat Orang Tua</td><td class="idn-titik"></td><td></td></tr>
    <tr><td class="idn-label idn-sub">Jalan</td><td class="idn-titik">:</td><td>{{ $d['alamatJalan'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Kelurahan/Desa</td><td class="idn-titik">:</td><td>{{ $d['alamatDesa'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Kecamatan</td><td class="idn-titik">:</td><td>{{ $d['alamatKecamatan'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Kabupaten / Kota</td><td class="idn-titik">:</td><td>{{ $d['alamatKabupaten'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Propinsi</td><td class="idn-titik">:</td><td>{{ $d['alamatProvinsi'] }}</td></tr>
    <tr><td class="idn-label">Wali Peserta Didik</td><td class="idn-titik"></td><td></td></tr>
    <tr><td class="idn-label idn-sub">Nama</td><td class="idn-titik">:</td><td>{{ $d['namaWali'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Pekerjaan</td><td class="idn-titik">:</td><td>{{ $d['pekerjaanWali'] }}</td></tr>
    <tr><td class="idn-label idn-sub">Alamat</td><td class="idn-titik">:</td><td>{{ $d['alamatWali'] }}</td></tr>
  </table>

  <div class="idn-bawah">
    <table>
      <tr>
        <td class="idn-foto-sel">
          @if (!empty($d['foto']))
            <img class="idn-foto" src="{{ $d['foto'] }}">
          @endif
          @if (empty($d['foto']))
            <div class="idn-foto-kosong"><br><br>Foto<br>3 x 4</div>
          @endif
        </td>
        <td class="idn-ttd">
          <div>{{ $d['tempatTanggalTandaTangan'] }}</div>
          <div>{{ $d['kepalaSekolahLabel'] }}</div>
          <div class="idn-nama-kepsek">{{ $d['kepsekNama'] }}</div>
          <div>{{ $d['kepsekNip'] }}</div>
        </td>
      </tr>
    </table>
  </div>
</div>
