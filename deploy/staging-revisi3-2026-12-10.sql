-- ============================================================================
-- PLN Monitor ULPLTD Poka — REVISI 3: Engine Area CAT & ABC #6
-- Dibuat 2026-12-10. Setara dengan migration:
--   2026_12_10_000001_add_cyl_head_13_16_to_engine_area_logs
--   2026_12_10_000002_revise_abc_cd_bearing_and_oil_cooler
--
-- 1. Engine Area CAT: Cylinder Head Temp. No 13 - 16 (kolom baru).
--    Pilihan Pressure "Air Inlet Restriction" dihapus dari form saja; kolomnya tetap ada.
-- 2. Control Panel ABC #6: CD Bearing jadi 1 dan 2. Kolom cd_bearing diganti nama
--    jadi cd_bearing_1 (data lama ikut), lalu tambah cd_bearing_2.
-- 3. Engine Area ABC #6: Oil Cooler Oil & Water ditambah Temp OUT dan Tekanan IN.
--
-- CARA PAKAI (phpMyAdmin):
--   1. BACKUP dulu: pilih database -> tab Export -> Go.
--   2. Klik database di panel kiri.
--   3. Tab Import -> pilih file ini -> Go.
--
-- SEKALI SAJA. Menjalankan ulang akan error karena kolomnya sudah ada.
-- Hanya untuk database lama. Database baru cukup pakai fresh-install-2026-11-02.sql.
-- ============================================================================

SET NAMES utf8mb4;

ALTER TABLE `engine_area_logs`
  ADD COLUMN `cyl_head_no13` decimal(8,2) DEFAULT NULL AFTER `cyl_head_no12`,
  ADD COLUMN `cyl_head_no14` decimal(8,2) DEFAULT NULL AFTER `cyl_head_no13`,
  ADD COLUMN `cyl_head_no15` decimal(8,2) DEFAULT NULL AFTER `cyl_head_no14`,
  ADD COLUMN `cyl_head_no16` decimal(8,2) DEFAULT NULL AFTER `cyl_head_no15`;

ALTER TABLE `abc_control_panel_logs`
  CHANGE COLUMN `cd_bearing` `cd_bearing_1` decimal(12,2) DEFAULT NULL,
  ADD COLUMN `cd_bearing_2` decimal(12,2) DEFAULT NULL AFTER `cd_bearing_1`;

ALTER TABLE `abc_engine_area_logs`
  ADD COLUMN `oil_cooler_oil_temp_out` decimal(12,2) DEFAULT NULL AFTER `oil_cooler_oil_temp_in`,
  ADD COLUMN `oil_cooler_oil_tekanan_in` decimal(12,2) DEFAULT NULL AFTER `oil_cooler_oil_temp_out`,
  ADD COLUMN `oil_cooler_water_temp_out` decimal(12,2) DEFAULT NULL AFTER `oil_cooler_water_temp_in`,
  ADD COLUMN `oil_cooler_water_tekanan_in` decimal(12,2) DEFAULT NULL AFTER `oil_cooler_water_temp_out`;

-- ---------------------------------------------------------------------------
-- Catat migration supaya `php artisan migrate` tidak menjalankannya lagi
-- ---------------------------------------------------------------------------

SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_10_000001_add_cyl_head_13_16_to_engine_area_logs', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_10_000001_add_cyl_head_13_16_to_engine_area_logs');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_10_000002_revise_abc_cd_bearing_and_oil_cooler', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_10_000002_revise_abc_cd_bearing_and_oil_cooler');
