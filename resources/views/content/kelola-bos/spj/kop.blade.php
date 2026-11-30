{{-- Kop surat dokumen SPJ: gambar kop landscape dari
     menu Logo bila ada, teks kop sebagai cadangan. --}}
<div class="kop">
  @if (!empty($d['kop']) && file_exists($d['kop']))
    <img src="{{ $d['kop'] }}" alt="Kop sekolah">
  @else
    <div class="pem">{{ $d['kop_pemerintah'] }}</div>
    <div class="dinas">DINAS PENDIDIKAN DAN KEBUDAYAAN</div>
    <div class="sekolah">{{ strtoupper($d['detail']->nama_sekolah ?? 'SEKOLAH') }}</div>
    <div class="kecil">NPSN: {{ $d['sekolah']->npsn ?? '-' }}
      @if (!empty($d['alamat_kop']))
        &middot; Alamat: {{ $d['alamat_kop'] }}
      @endif
      @if (!empty($d['detail']->email))
        &middot; Email: {{ $d['detail']->email }}
      @endif
    </div>
  @endif
</div>
<div class="garis-kop"></div>
