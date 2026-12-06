-- =====================================================================
-- 10_demand_date.sql
-- New Grafting module (krf_grafting/): two dates on a grafting demand.
--   * demand_date  (NEW) : the day the grafting team made the demand (set by the server, cannot be typed)
--   * grafting_date      : the EXPECTED grafting date, taken from the Grafting Plan
--                          (earliest internal dispatch date of the order's trays the demand is made from)
-- Old rows: demand_date = the day they were created.
-- Run AFTER 01 and BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_demand
    ADD COLUMN IF NOT EXISTS demand_date DATE NULL AFTER grafting_unit_name,
    ADD INDEX IF NOT EXISTS idx_gd_demand_date (demand_date);

-- MySQL Workbench "safe update mode" blocks an UPDATE without a key in WHERE (Error 1175): switched off here, back on below
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
UPDATE krf_graft_demand SET demand_date = DATE(created_at) WHERE demand_date IS NULL;
SET SQL_SAFE_UPDATES = @old_safe_updates;

-- Check: must be 0
SELECT COUNT(*) AS rows_without_demand_date FROM krf_graft_demand WHERE demand_date IS NULL;
