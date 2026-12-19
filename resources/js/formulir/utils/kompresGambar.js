// Kecilkan gambar di browser sebelum dikirim (pola yang sama
// dengan foto bukti BKU): bertingkat sampai hasilnya maks
// maksUkuran bita. Bila pengecilan gagal, berkas asli
// dikembalikan apa adanya agar server yang menangani sebagai
// pengaman — unggahan tidak hilang karena kompres gagal.
export async function kompresGambarKeUkuran(berkas, maksUkuran = 2 * 1024 * 1024) {
    if (!berkas || !berkas.type || berkas.type.indexOf("image/") !== 0) {
        return berkas;
    }
    try {
        const hasil = await muatGambar(berkas);
        try {
            const lebar = hasil.lebar;
            const tinggi = hasil.tinggi;
            if (Math.max(lebar, tinggi) <= 1600 && berkas.size <= maksUkuran) {
                return berkas;
            }
            let terkecil = null;
            const tingkat = [
                [1600, 0.82],
                [1280, 0.75],
                [1024, 0.7],
            ];
            for (const [maksSisi, kualitas] of tingkat) {
                const blob = await gambarKeBlob(hasil, maksSisi, kualitas);
                if (blob && (!terkecil || blob.size < terkecil.size)) {
                    terkecil = blob;
                }
                if (terkecil && terkecil.size <= maksUkuran) break;
            }
            if (!terkecil || terkecil.size >= berkas.size) return berkas;
            const namaBaru = berkas.name.replace(/\.[^.]+$/, "") + ".jpg";
            return new File([terkecil], namaBaru, {
                type: "image/jpeg",
                lastModified: berkas.lastModified,
            });
        } finally {
            if (hasil.gambar.close) hasil.gambar.close();
            if (hasil.url) URL.revokeObjectURL(hasil.url);
        }
    } catch (e) {
        return berkas;
    }
}

function muatGambar(berkas) {
    if (window.createImageBitmap) {
        return createImageBitmap(berkas, { imageOrientation: "from-image" })
            .then((bitmap) => ({
                gambar: bitmap,
                url: null,
                lebar: bitmap.width,
                tinggi: bitmap.height,
            }))
            .catch(() => muatLewatImg(berkas));
    }
    return muatLewatImg(berkas);
}

function muatLewatImg(berkas) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(berkas);
        const img = new Image();
        img.onload = () =>
            resolve({
                gambar: img,
                url,
                lebar: img.naturalWidth,
                tinggi: img.naturalHeight,
            });
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error("gambar tidak terbaca"));
        };
        img.src = url;
    });
}

function gambarKeBlob(hasil, maks, kualitas) {
    const skala = Math.min(1, maks / Math.max(hasil.lebar, hasil.tinggi));
    const kanvas = document.createElement("canvas");
    kanvas.width = Math.max(1, Math.round(hasil.lebar * skala));
    kanvas.height = Math.max(1, Math.round(hasil.tinggi * skala));
    const ctx = kanvas.getContext("2d");
    if (!ctx) return Promise.resolve(null);
    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, kanvas.width, kanvas.height);
    ctx.drawImage(hasil.gambar, 0, 0, kanvas.width, kanvas.height);
    return new Promise((resolve) => {
        kanvas.toBlob((blob) => resolve(blob || null), "image/jpeg", kualitas);
    });
}
