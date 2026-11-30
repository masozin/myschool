{{-- Kop surat dokumen cetak Kelola BOS.
     Bila gambar kop ada: tampilkan gambarnya saja —
     garis pembatas dokumen disembunyikan karena
     gambar kop umumnya sudah punya garis sendiri.
     Tanpa gambar: kop teks rapat (PEMERINTAH 12pt,
     nama sekolah, NPSN & akreditasi 10pt, alamat 9pt)
     dengan logo kabupaten di sebelah kiri bila ada,
     dan garis pembatas di bawahnya. --}}
@if (!empty($d['kop']) && file_exists($d['kop']))
  <div class="kop"><img src="{{ $d['kop'] }}" alt="Kop sekolah"></div>
@else
  <div class="kop">
    <table class="kop-tabel">
      <tr>
        @if (!empty($d['logo_kabupaten']) && file_exists($d['logo_kabupaten']))
          <td class="kop-logo"><img src="{{ $d['logo_kabupaten'] }}" alt="Logo kabupaten"></td>
        @endif
        <td class="kop-tengah">
          <div class="pem">{{ $d['kop_pemerintah'] }}</div>
          <div class="dinas">DINAS PENDIDIKAN DAN KEBUDAYAAN</div>
          <div class="sekolah">{{ strtoupper($d['detail']->nama_sekolah ?? 'SEKOLAH') }}</div>
          <div class="npsn">NPSN: {{ $d['sekolah']->npsn ?? '-' }}
            @if (!empty($d['akreditasi']))
              &middot; TERAKREDITASI {{ strtoupper($d['akreditasi']) }}
            @endif
          </div>
          @if (!empty($d['alamat_kop']))
            <div class="alamat">Alamat: {{ $d['alamat_kop'] }}
              @if (!empty($d['detail']->email))
                &middot; Email: {{ $d['detail']->email }}
              @endif
            </div>
          @endif
        </td>
        @if (!empty($d['logo_kabupaten']) && file_exists($d['logo_kabupaten']))
          <td class="kop-logo"></td>
        @endif
      </tr>
    </table>
  </div>
  <div class="garis-kop"></div>
@endif
