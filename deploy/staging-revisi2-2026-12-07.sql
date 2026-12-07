-- ============================================================================
-- PLN Monitor ULPLTD Poka — REVISI 2: jenis gangguan & PS Total per tanggal
-- Dibuat 2026-12-07. Setara dengan migration:
--   2026_12_07_000001_simplify_disturbance_types
--   2026_12_07_000002_move_ps_total_to_kwh_ps_logs
--
-- 1. Jenis gangguan diringkas: Trip Feeder -> Trip Penyulang; jenis lama lainnya -> Lain-lain
--    (nama jenis asli disimpan di depan keterangan, mis. "Pohon Tumbang: Km 4").
-- 2. PS Total tidak lagi per penyulang: tabel baru `kwh_ps_logs` (satu baris per tanggal,
--    diisi manual). PS lama per penyulang DIJUMLAHKAN per tanggal, lalu kolom kwh_ps,
--    kwh_digital, ps_total DIHAPUS dari `kwh_feeder_logs`. Baris penyulang yang hanya
--    berisi PS (tanpa stand akhir) ikut dihapus.
--
-- CARA PAKAI (phpMyAdmin):
--   1. BACKUP dulu: pilih database -> tab Export -> Go.  (WAJIB: kolom PS lama dihapus.)
--   2. Klik database di panel kiri.
--   3. Tab Import -> pilih file ini -> Go.
--
-- SEKALI SAJA. Menjalankan ulang akan error karena kolom PS lama sudah tidak ada.
-- Hanya untuk database lama. Database baru cukup pakai fresh-install-2026-11-02.sql.
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- 1. Jenis gangguan
-- ---------------------------------------------------------------------------

UPDATE `operational_disturbances`
SET `disturbance_type` = 'Trip Penyulang'
WHERE `disturbance_type` = 'Trip Feeder';

UPDATE `operational_disturbances`
SET `description` = CASE
      WHEN `description` IS NULL OR TRIM(`description`) IN ('', '-') THEN `disturbance_type`
      ELSE CONCAT(`disturbance_type`, ': ', TRIM(`description`))
    END,
    `disturbance_type` = 'Lain-lain'
WHERE `disturbance_type` NOT IN ('Trip Penyulang', 'Trip Engine', 'Lain-lain');

-- ---------------------------------------------------------------------------
-- 2. PS Total per tanggal
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `kwh_ps_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `recorded_date` date NOT NULL,
  `kwh_ps` decimal(15,2) DEFAULT NULL,
  `kwh_digital` decimal(15,2) DEFAULT NULL,
  `ps_total` decimal(15,2) DEFAULT NULL,
  `operator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_modified_time` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_modified_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kwh_ps_logs_recorded_date_unique` (`recorded_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jumlah per tanggal; operator & jam ubah diambil dari baris PS yang terakhir diubah pada tanggal itu
INSERT IGNORE INTO `kwh_ps_logs`
  (`recorded_date`, `kwh_ps`, `kwh_digital`, `ps_total`, `operator_name`,
   `last_modified_time`, `last_modified_date`, `created_at`, `updated_at`)
SELECT
  g.`recorded_date`, g.`kwh_ps`, g.`kwh_digital`, g.`ps_total`,
  l.`operator_name`, l.`last_modified_time`, l.`last_modified_date`, l.`created_at`, l.`updated_at`
FROM (
  SELECT `recorded_date`,
         SUM(COALESCE(`kwh_ps`, 0)) AS `kwh_ps`,
         SUM(COALESCE(`kwh_digital`, 0)) AS `kwh_digital`,
         SUM(`ps_total`) AS `ps_total`
  FROM `kwh_feeder_logs`
  WHERE `ps_total` IS NOT NULL
  GROUP BY `recorded_date`
) g
JOIN `kwh_feeder_logs` l ON l.`id` = (
  SELECT f.`id` FROM `kwh_feeder_logs` f
  WHERE f.`recorded_date` = g.`recorded_date` AND f.`ps_total` IS NOT NULL
  ORDER BY f.`updated_at` DESC, f.`id` DESC
  LIMIT 1
);

DELETE FROM `kwh_feeder_logs`
WHERE `pm800_ex` IS NULL AND `pm800_im` IS NULL AND `edmi_mk10_ex` IS NULL AND `edmi_mk10_im` IS NULL;

ALTER TABLE `kwh_feeder_logs`
  DROP COLUMN `kwh_ps`,
  DROP COLUMN `kwh_digital`,
  DROP COLUMN `ps_total`;

-- ---------------------------------------------------------------------------
-- Catat migration supaya `php artisan migrate` tidak menjalankannya lagi
-- ---------------------------------------------------------------------------

SET @batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_07_000001_simplify_disturbance_types', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_07_000001_simplify_disturbance_types');

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_07_000002_move_ps_total_to_kwh_ps_logs', @batch FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_07_000002_move_ps_total_to_kwh_ps_logs');

-- Cek hasil: SELECT * FROM `kwh_ps_logs`;   SHOW COLUMNS FROM `kwh_feeder_logs`;  (tanpa kolom kwh_ps)
--            SELECT `disturbance_type`, COUNT(*) FROM `operational_disturbances` GROUP BY 1;
