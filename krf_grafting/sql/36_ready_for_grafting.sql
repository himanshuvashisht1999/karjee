-- =====================================================================
-- 36_ready_for_grafting.sql
-- New tray status "Ready for Grafting" (user, 2026-12-12).
--   * The polyhouse marks trays Ready for Grafting on Verified Tray Movement (scan a tray, button "Ready for Grafting"
--     beside "Mark as Ready to Sell", or movement reason Ready for Grafting). No separate page (user, 2026-12-12).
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

-- Check (all 1)
SELECT
  (SELECT COLUMN_TYPE LIKE '%''Ready for Grafting''%' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = 'status') AS status_has_ready,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'krf_graft_demand_allocation' AND COLUMN_NAME = 'ready_only') = 1 AS alloc_ready_only;
