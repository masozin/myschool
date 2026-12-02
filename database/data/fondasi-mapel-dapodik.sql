-- ============================================================
--  Fondasi Mapel mengikuti alur Dapodik — SDN 01 Toto Rejo
--  Sekali jalan, AMAN diulang (idempoten): master dicari
--  berdasarkan kode_dapodik, yang sudah ada tidak diduplikat.
--
--  Isi:
--   1) Master PABP diberi sub-mapel "Islam".
--   2) Master baru Pendidikan Agama Kristen  (kd 100012050)
--   3) Master baru Pendidikan Agama Katholik (kd 100013010)
--   4) Master baru Seni Rupa                 (kd 700121000)
--  Masing-masing dengan baris jenjang SD kelas 1-6, meniru
--  persis yang dibuat formulir Mapel (master + jenjang).
--  Kelompok mengikuti master induknya (PABP / SENI).
--
--  Jalankan di phpMyAdmin pada database MySchool (lokal dulu,
--  hosting menyusul dengan berkas yang sama persis).
--  Sesudah ini jalankan:  php artisan mapel:pisah-gabungan
-- ============================================================

-- Kelompok induk ditampung dulu (menghindari subquery berulang).
SET @kel_agama := (SELECT mapel_kelompok_id FROM tabel_mapel_master WHERE kode = 'PABP' LIMIT 1);
SET @kel_seni  := (SELECT mapel_kelompok_id FROM tabel_mapel_master WHERE kode = 'SENI' LIMIT 1);

-- 1) PABP menjadi agama Islam secara eksplisit.
UPDATE tabel_mapel_master
SET nama_sub_mapel = 'Islam'
WHERE kode = 'PABP' AND (nama_sub_mapel IS NULL OR nama_sub_mapel = '');

-- 2) Pendidikan Agama Kristen
INSERT INTO tabel_mapel_master
  (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel, grup_induk, nama_singkat, is_aktif, sekolah_id, created_at, updated_at)
SELECT 'AGM-KRISTEN', 100012050, @kel_agama, 'Pendidikan Agama dan Budi Pekerti', 'Kristen', 'AGAMA', NULL, 1, NULL, NOW(), NOW()
FROM DUAL
WHERE @kel_agama IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master WHERE kode_dapodik = 100012050);

-- 3) Pendidikan Agama Katholik
INSERT INTO tabel_mapel_master
  (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel, grup_induk, nama_singkat, is_aktif, sekolah_id, created_at, updated_at)
SELECT 'AGM-KATHOLIK', 100013010, @kel_agama, 'Pendidikan Agama dan Budi Pekerti', 'Katholik', 'AGAMA', NULL, 1, NULL, NOW(), NOW()
FROM DUAL
WHERE @kel_agama IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master WHERE kode_dapodik = 100013010);

-- 4) Seni Rupa
INSERT INTO tabel_mapel_master
  (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel, grup_induk, nama_singkat, is_aktif, sekolah_id, created_at, updated_at)
SELECT 'SENI-RUPA', 700121000, @kel_seni, 'Seni Rupa', NULL, 'SENI', NULL, 1, NULL, NOW(), NOW()
FROM DUAL
WHERE @kel_seni IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master WHERE kode_dapodik = 700121000);

-- 5) Grup induk untuk master yang sudah ada (termasuk yang dibuat
--    oleh versi awal berkas ini): varian agama -> AGAMA, varian
--    seni (gabungan, Musik, Tari, Rupa, Teater) -> SENI.
--    Mensyaratkan kolom grup_induk sudah ada (migrasi
--    2026_12_01_000001) — jalankan `php artisan migrate` dulu
--    bila kolomnya belum ada.
UPDATE tabel_mapel_master SET grup_induk = 'AGAMA'
WHERE grup_induk IS NULL
  AND (kode_dapodik IN (100011070, 100012050, 100013010) OR kode = 'PABP');
UPDATE tabel_mapel_master SET grup_induk = 'SENI'
WHERE grup_induk IS NULL
  AND (kode_dapodik IN (600020000, 700109000, 700110000, 700121000, 700122000) OR kode = 'SENI');

-- Baris jenjang SD 1-6 untuk ketiga master baru (bila belum ada).
INSERT INTO tabel_mapel_jenjang (mapel_master_id, jenjang, kelas_mulai, kelas_selesai)
SELECT m.id, 'SD', 1, 6
FROM tabel_mapel_master m
WHERE m.kode_dapodik IN (100012050, 100013010, 700121000)
  AND NOT EXISTS (SELECT 1 FROM tabel_mapel_jenjang j
                  WHERE j.mapel_master_id = m.id AND j.jenjang = 'SD');

-- Pemeriksaan hasil: jalankan SELECT ini sesudahnya; harus tampil
-- empat baris agama/seni berkode_dapodik (PABP, Kristen, Katholik,
-- Seni Rupa) di samping PJOK dan master berkode lainnya.
SELECT id, kode, kode_dapodik, nama, nama_sub_mapel
FROM tabel_mapel_master
WHERE kode_dapodik IS NOT NULL
ORDER BY kode_dapodik;

-- ============================================================
--  OPSIONAL — Seni Tari (700110000) & Seni Teater (700122000):
--  hilangkan komentar blok di bawah ini HANYA bila kedua cabang
--  itu masih diajarkan di sekolah.
-- ============================================================
-- INSERT INTO tabel_mapel_master
--   (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel, grup_induk, nama_singkat, is_aktif, sekolah_id, created_at, updated_at)
-- SELECT 'SENI-TARI', 700110000, @kel_seni, 'Seni Tari', NULL, 'SENI', NULL, 1, NULL, NOW(), NOW()
-- FROM DUAL WHERE @kel_seni IS NOT NULL
--   AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master WHERE kode_dapodik = 700110000);
-- INSERT INTO tabel_mapel_master
--   (kode, kode_dapodik, mapel_kelompok_id, nama, nama_sub_mapel, grup_induk, nama_singkat, is_aktif, sekolah_id, created_at, updated_at)
-- SELECT 'SENI-TEATER', 700122000, @kel_seni, 'Seni Teater', NULL, 'SENI', NULL, 1, NULL, NOW(), NOW()
-- FROM DUAL WHERE @kel_seni IS NOT NULL
--   AND NOT EXISTS (SELECT 1 FROM tabel_mapel_master WHERE kode_dapodik = 700122000);
-- INSERT INTO tabel_mapel_jenjang (mapel_master_id, jenjang, kelas_mulai, kelas_selesai)
-- SELECT m.id, 'SD', 1, 6 FROM tabel_mapel_master m
-- WHERE m.kode_dapodik IN (700110000, 700122000)
--   AND NOT EXISTS (SELECT 1 FROM tabel_mapel_jenjang j
--                   WHERE j.mapel_master_id = m.id AND j.jenjang = 'SD');

-- ============================================================
--  CATATAN — duplikat generik "Muatan Lokal":
--  Ada dua master bernama persis "Muatan Lokal" (tanpa kode).
--  JANGAN dihapus dari SQL ini; periksa dulu pemakaiannya lewat
--  halaman Mapel, lalu nonaktifkan yang tidak dipakai dari UI.
--  Yang dipertahankan adalah mulok bernama nyata per sekolah
--  (mis. Budaya Komering, kode_dapodik 300311900).
-- ============================================================
