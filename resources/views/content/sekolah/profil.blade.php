{{-- resources/views/operator/profil-sekolah/edit.blade.php --}}
@extends('layouts/layoutMaster')
@section('title', 'Profil Sekolah')

@section('vendor-style')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.scss', 'resources/assets/vendor/libs/@form-validation/form-validation.scss', 'resources/assets/vendor/libs/select2/select2.scss'])
@endsection

@section('vendor-script')
  @vite(['resources/assets/vendor/libs/sweetalert2/sweetalert2.js', 'resources/assets/vendor/libs/@form-validation/popular.js', 'resources/assets/vendor/libs/@form-validation/bootstrap5.js', 'resources/assets/vendor/libs/@form-validation/auto-focus.js', 'resources/assets/vendor/libs/select2/select2.js'])
@endsection

@section('content')
  <div class="card">
    <div class="card-header border-bottom">
      <h5 class="card-title mb-0">Profil Sekolah</h5>
      <small class="text-muted">NPSN: {{ $sekolah->npsn }} — Jenjang: {{ $sekolah->jenjang }}</small>
    </div>
    <div class="card-body">
      <form id="form-profil-sekolah" class="row g-5">
        @csrf
        <div class="col-12 form-control-validation">
          <div class="form-floating form-floating-outline">
            <input type="text" id="nama_sekolah" name="nama_sekolah" class="form-control"
              value="{{ old('nama_sekolah', $detail->nama_sekolah ?? '') }}" placeholder="SDN 01 Totorejo" />
            <label for="nama_sekolah">Nama Sekolah</label>
          </div>
        </div>

        <div class="fi-hr"></div>

        @php
          $rantaiAlamat = collect([
            $detail?->village?->name,
            $detail?->district ? 'Kec. ' . $detail->district->name : null,
            $detail?->regency?->name,
            $detail?->province?->name,
          ])->filter()->implode(', ');
        @endphp
        <div class="col-12">
          <div class="form-floating form-floating-outline">
            <select id="cari-alamat" class="form-select">
              <option value="">Ketik nama desa/kelurahan…</option>
            </select>
            <label for="cari-alamat">Cari Alamat</label>
          </div>
          <small class="text-muted">Ketik minimal 3 huruf nama desa, lalu pilih dari hasil —
            provinsi sampai desa langsung terisi.</small>
          <div class="small mt-2">Alamat saat ini:
            <span id="alamat-terpilih" class="fw-semibold">{{ $rantaiAlamat !== '' ? $rantaiAlamat : 'Belum dipilih' }}</span>
          </div>
        </div>

        {{-- Kode wilayah tersimpan lewat pencarian alamat di atas. --}}
        <input type="hidden" id="province" name="province" value="{{ $detail->province_id ?? '' }}">
        <input type="hidden" id="regency" name="regency" value="{{ $detail->regency_id ?? '' }}">
        <input type="hidden" id="district" name="district" value="{{ $detail->district_id ?? '' }}">
        <input type="hidden" id="village" name="village" value="{{ $detail->village_id ?? '' }}">

        <div class="col-12 form-control-validation">
          <div class="form-floating form-floating-outline">
            <input type="text" id="alamat_sekolah" name="alamat_sekolah" class="form-control"
              value="{{ old('alamat_sekolah', $detail->alamat_sekolah ?? '') }}" placeholder="Jl. Raya No. 123, RT 001/RW 002" />
            <label for="alamat_sekolah">Detail Alamat (boleh kosong — wilayahnya dari Cari Alamat)</label>
          </div>
        </div>

        <div class="fi-hr"></div>

        <div class="col-12 col-md-6 form-control-validation">
          <div class="form-floating form-floating-outline">
            <input type="text" id="kepala_sekolah" name="kepala_sekolah" class="form-control"
              value="{{ old('kepala_sekolah', $detail->kepala_sekolah ?? '') }}" placeholder="Nama Kepala Sekolah" />
            <label for="kepala_sekolah">Kepala Sekolah</label>
          </div>
        </div>
        <div class="col-12 col-md-6 form-control-validation">
          <div class="form-floating form-floating-outline">
            <input type="text" id="nip" name="nip" class="form-control"
              value="{{ old('nip', $detail->nip ?? '') }}" placeholder="NIP" />
            <label for="nip">NIP</label>
          </div>
        </div>

        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="text" id="no_telp" name="no_telp" class="form-control"
              value="{{ old('no_telp', $detail->no_telp ?? '') }}" placeholder="08xxxxxxxxxx" />
            <label for="no_telp">No. Telp</label>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="email" id="email" name="email" class="form-control"
              value="{{ old('email', $detail->email ?? '') }}" placeholder="sekolah@email.com" />
            <label for="email">Email</label>
          </div>
        </div>

        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <select id="akreditasi" name="akreditasi" class="form-select">
              <option value="">— Belum diisi —</option>
              @foreach (['A', 'B', 'C', 'Belum Terakreditasi'] as $pilihanAkreditasi)
                <option value="{{ $pilihanAkreditasi }}"
                  {{ old('akreditasi', $detail->akreditasi ?? '') === $pilihanAkreditasi ? 'selected' : '' }}>
                  {{ $pilihanAkreditasi }}</option>
              @endforeach
            </select>
            <label for="akreditasi">Akreditasi</label>
          </div>
        </div>

        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="text" id="kode_pos" name="kode_pos" class="form-control"
              value="{{ old('kode_pos', $detail->kode_pos ?? '') }}" placeholder="32xxx" maxlength="10" />
            <label for="kode_pos">Kode Pos</label>
          </div>
        </div>

        <div class="fi-hr"></div>

        {{-- Rekening BOS: dipakai biaya admin otomatis
             penerima SPJ. Bila bank penerima berbeda
             dari bank ini, biaya admin terisi tarif
             BI-FAST sendiri; bank sama atau tunai nol.
             Kosongkan nama bank bila belum mau memakai
             otomatisasi itu. --}}
        <div class="col-12">
          <label class="form-label fw-medium">Rekening BOS</label>
          <div class="small text-muted">Dipakai untuk biaya admin otomatis pada penerima SPJ:
            penerima yang banknya berbeda dari bank BOS dikenai tarif BI-FAST,
            yang banknya sama atau dibayar tunai tidak dikenai.</div>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="text" id="bos_nama_bank" name="bos_nama_bank" class="form-control"
              list="daftar-nama-bank" maxlength="100"
              value="{{ old('bos_nama_bank', $sekolah->bos_nama_bank ?? '') }}" placeholder="Bank Sumsel Babel" />
            <label for="bos_nama_bank">Nama Bank BOS</label>
          </div>
          <datalist id="daftar-nama-bank">
            <option value="Bank Sumsel Babel"></option>
            <option value="BRI"></option>
            <option value="BNI"></option>
            <option value="Bank Mandiri"></option>
            <option value="BCA"></option>
            <option value="BTN"></option>
            <option value="BSI"></option>
            <option value="Bank Muamalat"></option>
            <option value="CIMB Niaga"></option>
            <option value="Danamon"></option>
            <option value="Permata"></option>
            <option value="OCBC"></option>
          </datalist>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="text" id="bos_no_rekening" name="bos_no_rekening" class="form-control"
              maxlength="30"
              value="{{ old('bos_no_rekening', $sekolah->bos_no_rekening ?? '') }}" placeholder="Nomor rekening BOS" />
            <label for="bos_no_rekening">Nomor Rekening BOS</label>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="text" id="bos_nama_pemilik" name="bos_nama_pemilik" class="form-control"
              maxlength="255"
              value="{{ old('bos_nama_pemilik', $sekolah->bos_nama_pemilik ?? '') }}" placeholder="Nama pemilik rekening" />
            <label for="bos_nama_pemilik">Nama Pemilik Rekening</label>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-floating form-floating-outline">
            <input type="number" id="bos_tarif_bifast" name="bos_tarif_bifast" class="form-control text-end"
              min="0" step="1"
              value="{{ old('bos_tarif_bifast', $sekolah->bos_tarif_bifast ?? 2500) }}" placeholder="2500" />
            <label for="bos_tarif_bifast">Tarif BI-FAST (Rp)</label>
          </div>
        </div>

        <div class="fi-hr"></div>

        {{-- Libur Mingguan --}}
        <div class="col-12">
          <label class="form-label fw-medium">Hari Libur Mingguan</label>
          <div class="d-flex flex-wrap gap-4">
            @php $liburTerpilih = old('libur_mingguan', !empty($detail->libur_mingguan) ? $detail->libur_mingguan : ['Minggu']); @endphp
            @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $hari)
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="libur_mingguan[]" value="{{ $hari }}"
                  id="libur-{{ $hari }}" {{ in_array($hari, $liburTerpilih) ? 'checked' : '' }}>
                <label class="form-check-label" for="libur-{{ $hari }}">{{ $hari }}</label>
              </div>
            @endforeach
          </div>
          <small class="text-muted">Dipakai otomatis saat generate kalender pendidikan, presensi, dan leger.</small>
        </div>

        <div class="col-12">
          <button type="submit" id="submit" class="btn btn-primary">Simpan Perubahan</button>
        </div>
      </form>
    </div>
  </div>
@endsection

@section('page-script')
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

      $('.select2').select2({
        placeholder: '-- pilih --'
      });

      // Pencarian alamat satu kotak (Select2 AJAX):
      // memilih satu hasil mengisi kode keempat tingkat
      // wilayah (input tersembunyi) sekaligus.
      function pasangWilayah(d) {
        if (!d || !d.village) return;
        document.getElementById('province').value = d.province || '';
        document.getElementById('regency').value = d.regency || '';
        document.getElementById('district').value = d.district || '';
        document.getElementById('village').value = d.village || '';
        document.getElementById('alamat-terpilih').textContent = d.text;
      }

      $('#cari-alamat').select2({
        placeholder: 'Ketik nama desa/kelurahan…',
        minimumInputLength: 3,
        ajax: {
          url: '/cari-desa',
          dataType: 'json',
          delay: 300,
          data: function(params) {
            return {
              q: params.term
            };
          },
          processResults: function(data) {
            return {
              results: data
            };
          },
          cache: true
        }
      });

      $('#cari-alamat').on('select2:select', function(e) {
        pasangWilayah(e.params.data);
      });

      const formEl = document.getElementById('form-profil-sekolah');
      const submitBtn = document.getElementById('submit');

      formEl.addEventListener('submit', async function(e) {
        e.preventDefault();
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';

        const formData = new FormData(formEl);
        formData.append('_method', 'PUT');

        try {
          const res = await fetch("{{ route('profil-sekolah.update') }}", {
            method: 'POST',
            body: formData,
            headers: {
              'X-CSRF-TOKEN': csrf(),
              'X-Requested-With': 'XMLHttpRequest'
            }
          });
          const data = await res.json();

          if (res.ok) {
            Swal.fire({
              icon: 'success',
              title: 'Berhasil!',
              text: data.message,
              customClass: {
                confirmButton: 'btn btn-success'
              }
            });
          } else if (res.status === 422) {
            const list = Object.values(data.errors).map(e => `<li>${escHtml(e[0])}</li>`).join('');
            Swal.fire({
              icon: 'error',
              title: 'Gagal Validasi',
              html: `<ul style="text-align:left">${list}</ul>`,
              customClass: {
                confirmButton: 'btn btn-primary'
              }
            });
          } else {
            throw new Error(data.message || 'Terjadi kesalahan sistem');
          }
        } catch (err) {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: err.message,
            customClass: {
              confirmButton: 'btn btn-primary'
            }
          });
        } finally {
          submitBtn.disabled = false;
          submitBtn.innerHTML = 'Simpan Perubahan';
        }
      });
    });
  </script>
@endsection
