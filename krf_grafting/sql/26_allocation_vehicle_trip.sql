-- =====================================================================
-- 26_allocation_vehicle_trip.sql
-- Grafting Demand Allocation: "Vehicle needed" -> pick a vehicle (krf_vehicle_master, plants capacity), freight from
-- krf_freight_master for the km between the beds' location and the grafting unit's location (same calculation as
-- Dispatch Management, getFreightSuggestion). On Save allocation ONE new row in krf_vehicletrip (status Planned);
-- first tray loaded -> Dispatched; all loaded trays received -> Delivered; allocation saved again -> old trip Cancelled.
--
-- DATABASE: karjeefarm. Run AFTER 25 and BEFORE the new code. Safe to run more than once.
-- No fixed ids. No existing data is changed. krf_vehicletrip itself is NOT changed.
--
-- krf_graft_demand + vehicle_trip_id (krf_vehicletrip.trip_id of the current allocation), trip_no, vehicle_id,
--                    vehicle_name, freight_km, freight_amount
-- =====================================================================

USE karjeefarm;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand' AND COLUMN_NAME = 'vehicle_trip_id');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_demand
        ADD COLUMN vehicle_trip_id BIGINT UNSIGNED NULL DEFAULT NULL,
        ADD COLUMN trip_no VARCHAR(50) NULL DEFAULT NULL AFTER vehicle_trip_id,
        ADD COLUMN vehicle_id INT NULL DEFAULT NULL AFTER trip_no,
        ADD COLUMN vehicle_name VARCHAR(255) NULL DEFAULT NULL AFTER vehicle_id,
        ADD COLUMN freight_km DECIMAL(10,2) NULL DEFAULT NULL AFTER vehicle_name,
        ADD COLUMN freight_amount DECIMAL(12,2) NULL DEFAULT NULL AFTER freight_km',
                          'SELECT ''demand.vehicle_trip_id already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand' AND INDEX_NAME = 'idx_gd_trip');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_demand ADD INDEX idx_gd_trip (vehicle_trip_id)',
                          'SELECT ''index idx_gd_trip already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check (all 1)
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand'
      AND COLUMN_NAME IN ('vehicle_trip_id', 'trip_no', 'vehicle_id', 'vehicle_name', 'freight_km', 'freight_amount')) = 6 AS demand_has_trip,
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand' AND INDEX_NAME = 'idx_gd_trip') > 0 AS trip_index;
