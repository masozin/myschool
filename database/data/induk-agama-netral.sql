-- ============================================================
-- Patch data: INDUK AGAMA NETRAL (perintah pemilik 2026-12-09)
-- ============================================================
-- Latar: pada data yang ada, master berkode PABP sekaligus
-- berperan sebagai mapel Islam (sub 'Islam', kode Dapodik
-- Islam) DAN tertanda gabungan, sehingga tidak ada induk
-- agama yang netral dan modal pilihan agama di pintu masuk
-- rapor tidak pernah hidup untuk keluarga agama.
--
-- Patch ini:
--   1) Master Islam menjadi cabang biasa: kodenya diseragamkan
--      menjadi AGM-ISLAM (seperti AGM-KRISTEN / AGM-KATHOLIK)
--      dan tanda gabungannya dicabut. Kode bersifat unik, jadi
--      penggantian nama ini harus mendahului langkah 2.
--   2) Master induk netral baru mengambil kode PABP:
--      'Pendidikan Agama dan Budi Pekerti' tanpa sub agama,
--      tanpa kode Dapodik, tertanda gabungan.
--   3) Semua cabang agama (Islam, Kristen, Katholik, dan
--      cabang lain yang ada) menunjuk induk baru itu.
--   4) Baris jenjang induk baru meniru master Islam.
--
-- Prasyarat: migrasi 2026_12_09_000001 (kolom is_gabungan &
-- induk_id) sudah jalan, dan master Islam masih berkode PABP
-- dengan sub agama terisi. Jalankan SEKALI per database
-- (lokal dan/atau hosting) lewat HeidiSQL/phpMyAdmin.
-- Aman diulang: langkah yang sudah terpasang dilewati.
-- Pengampu, mapping, dan nilai yang sudah ada TIDAK disentuh.
-- ============================================================

-- Master Islam saat ini (berkode PABP, sub agamanya terisi):
SET @islam := (SELECT id FROM tabel_mapel_master
  WHERE grup_induk = 'AGAMA' AND kode = 'PABP'
    AND nama_sub_mapel IS NOT NULL
  LIMIT 1);

-- 1) Islam menjadi cabang biasa.
UPDATE tabel_mapel_master
SET kode = 'AGM-ISLAM', is_gabungan = 0
WHERE id = @islam;

-- 2) Induk netral baru berkode PABP.
INSERT INTO tabel_mapel_master
  (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel,
   grup_induk, is_gabungan, induk_id, nama_singkat, is_aktif,
   sekolah_id, created_at, updated_at)
SELECT 'PABP', NULL, mapel_kelompok_id,
       'Pendidikan Agama dan Budi Pekerti', NULL,
       'AGAMA', 1, NULL, nama_singkat, 1,
       NULL, NOW(), NOW()
FROM tabel_mapel_master
WHERE id = @islam
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master
                  WHERE kode = 'PABP' AND nama_sub_mapel IS NULL);

SET @induk := (SELECT id FROM tabel_mapel_master
  WHERE grup_induk = 'AGAMA' AND kode = 'PABP'
    AND nama_sub_mapel IS NULL
  LIMIT 1);

-- 3) Semua cabang agama menunjuk induk baru.
UPDATE tabel_mapel_master
SET induk_id = @induk
WHERE grup_induk = 'AGAMA' AND is_gabungan = 0 AND id <> @induk;

-- 4) Jenjang induk baru meniru jenjang master Islam.
INSERT INTO tabel_mapel_jenjang
  (mapel_master_id, jenjang, kelas_mulai, kelas_selesai)
SELECT @induk, j.jenjang, j.kelas_mulai, j.kelas_selesai
FROM tabel_mapel_jenjang j
WHERE j.mapel_master_id = @islam
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_jenjang x
                  WHERE x.mapel_master_id = @induk
                    AND x.jenjang = j.jenjang);

-- Pemeriksaan hasil (keluarga agama saja):
SELECT id, kode, kode_dapodik, nama, nama_sub_mapel,
       is_gabungan, induk_id
FROM tabel_mapel_master
WHERE grup_induk = 'AGAMA'
ORDER BY is_gabungan DESC, id;
