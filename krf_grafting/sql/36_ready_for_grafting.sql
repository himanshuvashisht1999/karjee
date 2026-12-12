-- =====================================================================
-- 36_ready_for_grafting.sql
-- New tray status "Ready for Grafting" (user, 2026-12-12).
--   * The polyhouse marks a bed's trays Ready for Grafting (Polyhouse > Mark Ready for Grafting: scan one tray,
--     every Polyhouse tray of that order + root/scion + bed + plants per tray changes). Undo sends them back to Polyhouse.
--   * Grafting Plan / Grafting Demand count trays in Polyhouse AND Ready for Grafting (and show how many are ready).
--   * Grafting Demand Allocation can allocate ONLY Ready for Grafting plants; a bed with trays not marked says so.
--   * Grafting Demand Loading moves Ready for Grafting trays to Move for Grafting. Allocations saved before this change
--     (ready_only = 0) can still load Polyhouse trays, so work in progress is not blocked.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (MySQL and MariaDB). No fixed ids.
-- No existing data is changed.
--
-- 1. krf_polyhouse_plant_details.status gets ONE new value at the END of its list: 'Ready for Grafting'.
--    All other values stay the same and in the same order (only added when it is not there yet).
--    Appending at the end of an ENUM is instant on MariaDB 10.3+ / MySQL 8; older servers rebuild the table: run at a quiet time.
-- 2. krf_graft_demand_allocation.ready_only: 1 = saved after this change (loads only Ready for Grafting trays).
-- 3. krf_graft_ready_mark       one row per bed marked (or undone)
-- 4. krf_graft_ready_mark_tray  the trays of each mark (Undo puts exactly these back to Polyhouse)
-- =====================================================================

USE karjeefarm;

-- 1. new status value (keeps the column's own character set / collation, NOT NULL and default 'Polyhouse')
SET @col := NULL, @cs := NULL, @co := NULL;
SELECT COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME INTO @col, @cs, @co
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = 'status';
SET @sql := IF(@col IS NULL OR @col LIKE '%''Ready for Grafting''%',
    'SELECT ''status already has Ready for Grafting (or table missing): nothing to do'' AS info',
    CONCAT('ALTER TABLE krf_polyhouse_plant_details MODIFY COLUMN `status` ',
           LEFT(@col, CHAR_LENGTH(@col) - 1), ',''Ready for Grafting'') CHARACTER SET ', @cs, ' COLLATE ', @co,
           ' NOT NULL DEFAULT ''Polyhouse'''));
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. allocation rows saved after this change load only Ready for Grafting trays
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand_allocation' AND COLUMN_NAME = 'ready_only');
SET @sql := IF(@need = 1,
    'ALTER TABLE krf_graft_demand_allocation ADD COLUMN ready_only TINYINT(1) NOT NULL DEFAULT 0',
    'SELECT ''krf_graft_demand_allocation.ready_only already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. beds marked Ready for Grafting
CREATE TABLE IF NOT EXISTS krf_graft_ready_mark (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    projectid        INT          NOT NULL,
    stockorder_no    VARCHAR(100) NOT NULL,
    product_name     VARCHAR(255) NULL DEFAULT NULL,
    roottype         VARCHAR(10)  NOT NULL,
    polyhouseid      VARCHAR(45)  NOT NULL,
    polyhouse_name   VARCHAR(150) NULL DEFAULT NULL,
    locationid       VARCHAR(64)  NULL DEFAULT NULL,
    bed_no           VARCHAR(250) NOT NULL DEFAULT '',
    tray_size        INT          NOT NULL DEFAULT 0,
    trays            INT          NOT NULL DEFAULT 0,
    plants           INT          NOT NULL DEFAULT 0,
    scanned_barcode  VARCHAR(50)  NULL DEFAULT NULL,
    remark           VARCHAR(500) NULL DEFAULT NULL,
    status           VARCHAR(20)  NOT NULL DEFAULT 'Active' COMMENT 'Active / Undone',
    marked_by        VARCHAR(150) NULL DEFAULT NULL,
    marked_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    undone_trays     INT          NOT NULL DEFAULT 0,
    undone_by        VARCHAR(150) NULL DEFAULT NULL,
    undone_at        DATETIME     NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_grm_date (projectid, marked_at),
    KEY idx_grm_order (projectid, stockorder_no),
    KEY idx_grm_bed (stockorder_no, roottype, polyhouseid, bed_no, tray_size, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. trays of each mark
CREATE TABLE IF NOT EXISTS krf_graft_ready_mark_tray (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mark_id           INT UNSIGNED NOT NULL,
    polyhouseplantid  INT          NOT NULL,
    barcode           VARCHAR(50)  NULL DEFAULT NULL,
    plants            INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_grmt_mark (mark_id),
    KEY idx_grmt_tray (polyhouseplantid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check (all 1)
SELECT
  (SELECT COLUMN_TYPE LIKE '%''Ready for Grafting''%' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = 'status') AS status_has_ready,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'krf_graft_demand_allocation' AND COLUMN_NAME = 'ready_only') = 1 AS alloc_ready_only,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_ready_mark') = 1 AS mark_table,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_ready_mark_tray') = 1 AS mark_tray_table;
