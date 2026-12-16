{{-- Gaya halaman Identitas Peserta Didik (contoh foto pemilik
     2026-12-15): serif resmi seperti lembar identitas rapor
     kertas, daftar label : nilai rata kiri, sub-baris menjorok,
     pas foto kiri bawah, tanda tangan kepala sekolah kanan.
     Disertakan di dalam <style> templat rapor dan templat
     identitas mandiri agar tampilannya sama persis.
     Satu halaman penuh (perintah pemilik 2026-12-16): tinggi
     wadah 26,3cm, di bawah tinggi isi A4 sesudah margin
     atas-bawah 1,4cm (26,9cm) dengan sisa aman untuk margin
     judul, agar tidak tumpah jadi halaman kosong kedua;
     ruang tanda tangan dipertinggi. --}}
.idn-halaman { position: relative; height: 26.3cm; page-break-after: always; font-family: 'Times New Roman', Times, serif; font-size: 11pt; line-height: 1.25; color: #000; }
.idn-akhir { page-break-after: auto; }
.idn-judul { text-align: center; font-weight: bold; font-size: 13pt; letter-spacing: 0.4px; margin: 8px 0 28px 0; }
.idn-tabel { border-collapse: collapse; width: 100%; }
.idn-tabel td { padding: 2.2px 4px; vertical-align: top; }
.idn-label { width: 36%; padding-left: 34px !important; }
.idn-sub { padding-left: 62px !important; }
.idn-titik { width: 3%; }
.idn-bawah { position: absolute; bottom: 0.6cm; left: 0; right: 0; page-break-inside: avoid; }
.idn-bawah table { border-collapse: collapse; width: 100%; }
.idn-bawah td { vertical-align: top; padding: 0; }
.idn-foto-sel { width: 46%; text-align: center; }
.idn-foto { width: 3cm; height: 4cm; }
.idn-foto-kosong { border: 0.8pt solid #000; width: 3cm; height: 4cm; margin: 0 auto; color: #666; font-size: 9.5pt; text-align: center; }
.idn-ttd { width: 54%; padding-left: 0.6cm !important; }
.idn-nama-kepsek { margin-top: 88px; font-weight: bold; text-decoration: underline; }
