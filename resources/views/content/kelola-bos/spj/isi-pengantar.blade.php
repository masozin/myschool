@include('content.kelola-bos.spj.kop')

@php
  $kabJudul = \App\Support\KopSekolah::judulNamaPublik($d['nama_kabupaten'] ?? '');
  $kabInti = \App\Support\KopSekolah::judulNamaPublik(preg_replace('/^(KABUPATEN|KOTA)\s+/i', '', (string) ($d['nama_kabupaten'] ?? '')));
  $kecJudul = \App\Support\KopSekolah::judulNamaPublik($d['detail']?->district?->name);
@endphp

<div class="judul">SURAT PENGANTAR</div>
<div class="nomor">Nomor :
  {{ !empty($d['nomor_surat']['pengantar']) ? $d['nomor_surat']['pengantar'] : '900/........../' . $d['tahun'] }}</div>

{{-- Blok Kepada di sisi kanan, meniru format
     surat pengantar contoh resmi. --}}
<table class="plain" style="width: 45%; margin-left: 55%;">
  <tr>
    <td>Kepada Yth :</td>
  </tr>
  <tr>
    <td>Kepala Dinas Pendidikan Dan Kebudayaan</td>
  </tr>
  <tr>
    <td>{{ $kabJudul }}</td>
  </tr>
  <tr>
    <td>c.q Ketua Tim BOS {{ $kabJudul }}</td>
  </tr>
  <tr>
    <td>Di –</td>
  </tr>
  <tr>
    <td style="padding-left: 18px;">Tempat</td>
  </tr>
</table>

<table class="data">
  <thead>
    <tr>
      <th style="width: 5%;">No</th>
      <th>Isi Surat</th>
      <th style="width: 16%;">Banyaknya</th>
      <th style="width: 26%;">Keterangan</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td class="tengah">1</td>
      <td>
        Laporan Singkat Pertanggungjawaban Dana Bantuan Operasional Sekolah (BOS)
        {{ $d['nama_sumber'] }} Tahap {{ $d['tahap_romawi'] }} Tahun {{ $d['tahun'] }}
        {{ $d['detail']->nama_sekolah ?? '' }}
        @if ($d['detail']?->district)
          Kec. {{ $kecJudul }}
        @endif
        Kab. {{ $kabInti }}
        <div style="margin-top: 6px;">
          a. Fotokopi Laporan BOS on-line;<br>
          b. Fotocopy rekening koran Bulan {{ $d['label_periode'] }} {{ $d['tahun'] }};<br>
          c. Fotocopy BKU {{ $d['label_periode'] }} {{ $d['tahun'] }};<br>
          d. SP3BS Tahap {{ $d['tahap_romawi'] }} Tahun Anggaran {{ $d['tahun'] }};<br>
          e. Format KIB B (peralatan dan mesin) dan KIB E (buku) dalam bentuk hardcopy dan
          softcopy (excel);<br>
          f. Format BPK versi 2022;
        </div>
      </td>
      <td class="tengah">1 (satu) Berkas</td>
      <td>Disampaikan dengan hormat, atas perhatian dan kerjasama yang baik kami ucapkan terima kasih.</td>
    </tr>
  </tbody>
</table>

<table class="ttd">
  <tr>
    <td style="width: 50%;"></td>
    <td class="tengah">{{ $d['tempat'] }}, {{ $d['tanggal_laporan'] }}</td>
  </tr>
  <tr>
    <td></td>
    <td class="tengah">
      Kepala Sekolah
      <div class="nama-ttd">{{ $d['ttd']['kepala']['nama'] ?? '' }}</div>
      NIP. {{ $d['ttd']['kepala']['nip'] ?? '-' }}
    </td>
  </tr>
</table>
