-- =====================================================================
-- 35_demand_trip_root_scion.sql
-- Grafting Demand Allocation "Vehicle needed": root and scion of the SAME location can go in SEPARATE vehicles (2026-12-12).
-- A location with both root and scion beds picked shows "Separate vehicles for root and scion": ticked -> two trips from
-- that location (one for its root, one for its scion), each with its own vehicle, freight and krf_vehicletrip row (Planned).
-- Loading a root tray -> only the root trip of that location is Dispatched (scion the same).
--
-- krf_graft_demand_trip.roottype: NULL = root + scion together (as before), 'Root' / 'Scion' = the separate trip for that side.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (works on MySQL and MariaDB). No fixed ids.
-- No existing data is changed (old trips keep roottype NULL = both sides).
-- =====================================================================

USE karjeefarm;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand_trip' AND COLUMN_NAME = 'roottype');
SET @sql := IF(@need = 1,
    'ALTER TABLE krf_graft_demand_trip ADD COLUMN roottype VARCHAR(10) NULL DEFAULT NULL AFTER from_location_name',
    'SELECT ''krf_graft_demand_trip.roottype already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check (1)
SELECT (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'krf_graft_demand_trip' AND COLUMN_NAME = 'roottype') = 1 AS roottype_column;
