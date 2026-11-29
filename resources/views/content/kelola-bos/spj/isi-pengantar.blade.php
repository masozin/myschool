@include('content.kelola-bos.spj.kop')

<div class="judul">SURAT PENGANTAR</div>
<div class="nomor">Nomor :
  {{ !empty($d['nomor_surat']['pengantar']) ? $d['nomor_surat']['pengantar'] : '800/........../' . $d['tahun'] }}</div>

<table class="plain" style="width: 60%;">
  <tr>
    <td style="width: 110px;">Kepada Yth :</td>
    <td></td>
  </tr>
  <tr>
    <td></td>
    <td>Kepala Dinas Pendidikan Dan Kebudayaan</td>
  </tr>
  <tr>
    <td></td>
    <td>Kabupaten {{ $d['nama_kabupaten'] }}</td>
  </tr>
  <tr>
    <td></td>
    <td>c.q Ketua Tim BOS Kabupaten {{ $d['nama_kabupaten'] }}</td>
  </tr>
  <tr>
    <td></td>
    <td>Di –</td>
  </tr>
  <tr>
    <td></td>
    <td>Tempat</td>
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
          Kec. {{ $d['detail']->district->name }}
        @endif
        Kab. {{ $d['nama_kabupaten'] }}, dengan lampiran:
        <div style="margin-top: 6px;">
          a. Fotokopi Laporan BOS on-line;<br>
          b. Fotocopy rekening koran Bulan {{ $d['label_periode'] }};<br>
          c. Fotocopy BKU {{ $d['label_periode'] }};<br>
          d. SP3BS Tahap {{ $d['tahap_romawi'] }} Tahun Anggaran {{ $d['tahun'] }};<br>
          e. Format KIB B (peralatan dan mesin) dan KIB E (buku);<br>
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
