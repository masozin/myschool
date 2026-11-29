@include('content.kelola-bos.spj.kop')

<div style="margin-top: 90px; text-align: center;">
  <div style="font-size: 14pt; font-weight: bold;">ARSIP DOKUMEN</div>
  <div style="font-size: 13pt; font-weight: bold;">DINAS PENDIDIKAN DAN KEBUDAYAAN</div>
  <div style="font-size: 13pt; font-weight: bold;">{{ strtoupper($d['nama_kabupaten'] ?? '') }}</div>
</div>

<div style="margin-top: 110px; text-align: center;">
  <div style="font-size: 16pt; font-weight: bold;">LAPORAN SINGKAT</div>
  <div style="font-size: 14pt; font-weight: bold;">PENGGUNAAN DANA {{ strtoupper($d['nama_sumber']) }}</div>
  <div style="font-size: 14pt; font-weight: bold;">TAHAP {{ $d['tahap_romawi'] }}</div>
  <div style="font-size: 14pt; font-weight: bold;">TAHUN ANGGARAN {{ $d['tahun'] }}</div>
  <div style="font-size: 14pt; font-weight: bold; margin-top: 26px;">
    {{ strtoupper($d['detail']->nama_sekolah ?? '') }}</div>
</div>
