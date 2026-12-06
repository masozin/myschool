{{--
  Kop surat dokumen SPJ — memakai susunan dari
  App\Support\KopSekolah (kunci kop, logo_pemda,
  kop_pemerintah, nama_sekolah, npsn, akreditasi,
  alamat_kop, email pada $d): gambar kop dari menu
  Logo bila ada; selain itu kop teks pemerintah
  dengan logo Pemda di kiri dan semua baris rata
  tengah (PEMERINTAH 11pt & DINAS 12pt tebal, nama
  sekolah 14pt tebal, NPSN & akreditasi 10pt tebal,
  alamat 9pt). Gaya ditulis inline agar formatnya
  sama di semua dokumen yang memakai partial ini.
--}}
@php
  $namaKop = $d['nama_sekolah'] ?? ($d['detail']->nama_sekolah ?? 'SEKOLAH');
  $npsnKop = $d['npsn'] ?? ($d['sekolah']->npsn ?? '-');
  $emailKop = $d['email'] ?? ($d['detail']->email ?? null);
  $kopGambar = !empty($d['kop']) && file_exists($d['kop']);
@endphp
<div class="kop">
  @if ($kopGambar)
    {{-- Lebar penuh selebar isi halaman (di antara
         margin) ditulis inline agar tidak bergantung
         pada CSS dokumen pemakai partial. --}}
    <img src="{{ $d['kop'] }}" alt="Kop sekolah" style="width: 100%; display: block;">
  @else
    <table style="width: 100%; border-collapse: collapse;">
      <tr>
        <td style="width: 78px; vertical-align: middle;">
          @if (!empty($d['logo_pemda']) && file_exists($d['logo_pemda']))
            <img src="{{ $d['logo_pemda'] }}" style="width: 64px;" alt="Logo Pemda">
          @endif
        </td>
        <td style="text-align: center; vertical-align: middle; line-height: 1.15; font-family: 'Times New Roman', 'DejaVu Serif', serif;">
          <div style="font-size: 11pt; font-weight: bold;">{{ $d['kop_pemerintah'] ?? 'PEMERINTAH' }}</div>
          <div style="font-size: 12pt; font-weight: bold;">DINAS PENDIDIKAN DAN KEBUDAYAAN</div>
          <div style="font-size: 14pt; font-weight: bold;">{{ strtoupper($namaKop) }}</div>
          <div style="font-size: 10pt; font-weight: bold;">NPSN: {{ $npsnKop }}@if (!empty($d['akreditasi']))
              &nbsp;&nbsp;&nbsp;&nbsp;TERAKREDITASI {{ $d['akreditasi'] }}
            @endif
          </div>
          <div style="font-size: 9pt;">@if (!empty($d['alamat_kop']))
              Alamat: {{ $d['alamat_kop'] }}@if ($emailKop)
                &middot; Email: {{ $emailKop }}
              @endif
            @endif
          </div>
        </td>
        <td style="width: 78px;"></td>
      </tr>
    </table>
  @endif
</div>
{{-- Garis kop hanya untuk kop teks: gambar kop
     biasanya sudah membawa garis bawahnya sendiri. --}}
@if (!$kopGambar)
  <div class="garis-kop" style="margin-top: 2px;"></div>
@endif
