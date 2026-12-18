{{--
  Kompresi foto di browser SEBELUM terkirim (penghemat untuk shared
  hosting: CPU server tidak bekerja keras, ukuran upload jauh lebih
  kecil, dan berkas lolos batas upload php.ini yang lebih rendah).

  Cara pakai: beri class "kompres-foto" pada <input type="file"> dan
  atribut data-maks="1600" (sisi terpanjang hasil, piksel), lalu
  @include partial ini SEKALI di halaman itu.

  Cara kedua (unggah lewat fetch, mis. modal bukti BKU): panggil
  window.kompresFotoKeUkuran(berkas, maksUkuranBita) — foto
  dikecilkan bertingkat (1600/0,82, 1280/0,75, 1024/0,70) sampai
  hasilnya maks maksUkuranBita. Bila pengecilan gagal, berkas asli
  dikembalikan apa adanya agar server yang menangani.

  Ini lapisan pertama saja — server tetap memvalidasi & mengompresi
  ulang lewat App\Support\KompresGambar sebagai pengaman (browser lama,
  JS gagal, orientasi EXIF, berkas yang lolos dari jalur lain).
--}}
<script>
  (function() {
    if (window.__kompresFotoSiap) return;
    window.__kompresFotoSiap = true;

    function muatGambar(berkas) {
      if (window.createImageBitmap) {
        return createImageBitmap(berkas, { imageOrientation: 'from-image' })
          // Samakan bentuk hasil dengan muatLewatImg ({gambar, lebar,
          // tinggi}). Versi awal mengembalikan bitmap mentah sehingga
          // kompresSatu membaca hasil.gambar.width dari undefined —
          // pengecualiannya tertelan .catch dan berkas ASLI terkirim
          // tanpa kompresi (bug yang dilaporkan Mark 2026-11-23:
          // foto 4 MB tetap 4 MB di pratinjau & progres unggah).
          .then(function(bitmap) { return { gambar: bitmap, url: null, lebar: bitmap.width, tinggi: bitmap.height }; })
          .catch(function() { return muatLewatImg(berkas); });
      }
      return muatLewatImg(berkas);
    }

    function muatLewatImg(berkas) {
      return new Promise(function(resolve, reject) {
        const url = URL.createObjectURL(berkas);
        const img = new Image();
        img.onload = function() { resolve({ gambar: img, url: url, lebar: img.naturalWidth, tinggi: img.naturalHeight }); };
        img.onerror = function() { URL.revokeObjectURL(url); reject(new Error('gambar tidak terbaca')); };
        img.src = url;
      });
    }

    // Gambar hasil muatGambar ke kanvas bersisi terpanjang maks
    // lalu jadikan blob JPEG. Latar putih agar PNG transparan
    // tidak jadi hitam. Bitmap TIDAK ditutup di sini — pemanggil
    // boleh menggambar berkali-kali (tingkat berikutnya).
    function gambarKeBlob(hasil, maks, kualitas) {
      const lebar = hasil.lebar || hasil.gambar.width;
      const tinggi = hasil.tinggi || hasil.gambar.height;
      const skala = Math.min(1, maks / Math.max(lebar, tinggi));
      const kanvas = document.createElement('canvas');
      kanvas.width = Math.max(1, Math.round(lebar * skala));
      kanvas.height = Math.max(1, Math.round(tinggi * skala));
      const ctx = kanvas.getContext('2d');
      if (!ctx) return Promise.resolve(null);
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, kanvas.width, kanvas.height);
      ctx.drawImage(hasil.gambar, 0, 0, kanvas.width, kanvas.height);
      return new Promise(function(resolve) {
        kanvas.toBlob(function(blob) { resolve(blob || null); }, 'image/jpeg', kualitas);
      });
    }

    function berkasDariBlob(berkas, blob) {
      // Nama asal dipertahankan, ekstensinya jadi .jpg karena
      // hasil kompres selalu JPEG.
      const namaBaru = berkas.name.replace(/\.[^.]+$/, '') + '.jpg';
      return new File([blob], namaBaru, { type: 'image/jpeg', lastModified: berkas.lastModified });
    }

    function kompresSatu(berkas, maks) {
      return muatGambar(berkas).then(function(hasil) {
        const lebar = hasil.lebar || hasil.gambar.width;
        const tinggi = hasil.tinggi || hasil.gambar.height;
        const url = hasil.url || null;
        const selesai = function(hasilAkhir) {
          if (hasil.gambar.close) hasil.gambar.close();
          if (url) URL.revokeObjectURL(url);
          return hasilAkhir;
        };

        // Sudah cukup kecil & dimensinya pas: kirim apa adanya.
        if (Math.max(lebar, tinggi) <= maks && berkas.size <= 2500000 && berkas.type === 'image/jpeg') {
          return selesai(berkas);
        }
        return gambarKeBlob(hasil, maks, 0.82).then(function(blob) {
          if (!blob || blob.size >= berkas.size) return selesai(berkas);
          return selesai(berkasDariBlob(berkas, blob));
        });
      }).catch(function() { return berkas; });
    }

    // Kecilkan foto bertingkat sampai hasilnya maks maksUkuran
    // bita (tingkat yang sama dengan pengaman server). Sudah
    // kecil dan dimensinya pas: berkas asli apa adanya. Hasil
    // tingkat terakhir masih di atas maksUkuran: hasil terkecil
    // tetap dikirim bila lebih kecil dari aslinya, server yang
    // mengecilkan lagi. Gagal di langkah mana pun: berkas asli
    // dikembalikan, unggahan tidak hilang karena kompres gagal.
    window.kompresFotoKeUkuran = function(berkas, maksUkuran) {
      return muatGambar(berkas).then(async function(hasil) {
        const lebar = hasil.lebar || hasil.gambar.width;
        const tinggi = hasil.tinggi || hasil.gambar.height;
        const url = hasil.url || null;
        try {
          if (Math.max(lebar, tinggi) <= 1600 && berkas.size <= maksUkuran) {
            return berkas;
          }
          let terkecil = null;
          const tingkat = [[1600, 0.82], [1280, 0.75], [1024, 0.70]];
          for (const [maksSisi, kualitas] of tingkat) {
            const blob = await gambarKeBlob(hasil, maksSisi, kualitas);
            if (blob && (!terkecil || blob.size < terkecil.size)) terkecil = blob;
            if (terkecil && terkecil.size <= maksUkuran) break;
          }
          if (!terkecil || terkecil.size >= berkas.size) return berkas;
          return berkasDariBlob(berkas, terkecil);
        } finally {
          if (hasil.gambar.close) hasil.gambar.close();
          if (url) URL.revokeObjectURL(url);
        }
      }).catch(function() { return berkas; });
    };

    document.querySelectorAll('input.kompres-foto').forEach(function(input) {
      input.addEventListener('change', async function() {
        if (!input.files || input.files.length === 0) return;
        if (typeof DataTransfer === 'undefined') return;
        const maks = parseInt(input.getAttribute('data-maks') || '1600', 10);
        const berkasAwal = Array.from(input.files);
        if (!berkasAwal.some(function(f) { return f.type && f.type.indexOf('image/') === 0; })) return;

        const form = input.closest('form');
        const tombol = form ? form.querySelectorAll('button[type="submit"], input[type="submit"]') : [];
        let status = input.parentElement.querySelector('.status-kompres-js');
        if (!status) {
          status = document.createElement('small');
          status.className = 'text-muted d-block mt-1 status-kompres-js';
          input.insertAdjacentElement('afterend', status);
        }
        tombol.forEach(function(t) { t.disabled = true; });
        input.dataset.kompresBerjalan = '1';
        status.textContent = 'Mengompresi foto di browser…';

        let totalAwal = 0, totalBaru = 0;
        const hasil = [];
        let ke = 0;
        for (const berkas of berkasAwal) {
          ke++;
          status.textContent = 'Mengompresi foto ' + ke + ' dari ' + berkasAwal.length + ' di browser…';
          totalAwal += berkas.size;
          if (berkas.type && berkas.type.indexOf('image/') === 0) {
            const terkompres = await kompresSatu(berkas, maks);
            totalBaru += terkompres.size;
            hasil.push(terkompres);
          } else {
            totalBaru += berkas.size;
            hasil.push(berkas);
          }
        }

        const dt = new DataTransfer();
        hasil.forEach(function(f) { dt.items.add(f); });
        input.files = dt.files;
        // Beri tahu pendengar lain (pratinjau) bahwa isi input sudah
        // diganti berkas terkompresi — mengganti .files lewat program
        // TIDAK memicu event 'change', jadi tanpa ini pratinjau tetap
        // menampilkan ukuran berkas asli.
        input.dispatchEvent(new Event('kompres-selesai'));
        tombol.forEach(function(t) { t.disabled = false; });
        delete input.dataset.kompresBerjalan;
        status.textContent = totalBaru < totalAwal ?
          'Foto terkompresi: ' + (totalAwal / 1048576).toFixed(1) + ' MB → ' + (totalBaru / 1048576).toFixed(2) + ' MB. Klik tombol kirim untuk melanjutkan.' :
          berkasAwal.length + ' foto siap diunggah.';
      });
    });
  })();
</script>
