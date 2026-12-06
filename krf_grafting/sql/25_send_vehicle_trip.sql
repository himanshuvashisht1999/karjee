-- =====================================================================
-- 25_send_vehicle_trip.sql
-- Send to Polyhouse: "Vehicle needed" -> pick a vehicle (krf_vehicle_master, plants capacity), freight from
-- krf_freight_master for the km between the grafting unit's location and the destination location (same
-- calculation as Dispatch Management, getFreightSuggestion). On save ONE new row in krf_vehicletrip for the batch;
-- each send of that batch keeps the trip here.
--
-- DATABASE: karjeefarm. Run AFTER 24 and BEFORE the new code. Safe to run more than once.
-- No fixed ids. No existing data is changed. krf_vehicletrip itself is NOT changed.
--
-- krf_graft_poly_send + vehicle_trip_id (krf_vehicletrip.trip_id), trip_no, vehicle_id, vehicle_name,
--                       freight_amount (freight of the whole trip, same on each send of the batch)
-- =====================================================================

USE karjeefarm;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND COLUMN_NAME = 'vehicle_trip_id');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_send
        ADD COLUMN vehicle_trip_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER to_polyhouse_name,
        ADD COLUMN trip_no VARCHAR(50) NULL DEFAULT NULL AFTER vehicle_trip_id,
        ADD COLUMN vehicle_id INT NULL DEFAULT NULL AFTER trip_no,
        ADD COLUMN vehicle_name VARCHAR(255) NULL DEFAULT NULL AFTER vehicle_id,
        ADD COLUMN freight_amount DECIMAL(12,2) NULL DEFAULT NULL AFTER vehicle_name',
                          'SELECT ''send.vehicle_trip_id already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND INDEX_NAME = 'idx_gps_trip');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_send ADD INDEX idx_gps_trip (vehicle_trip_id)',
                          'SELECT ''index idx_gps_trip already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check (all 1)
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send'
      AND COLUMN_NAME IN ('vehicle_trip_id', 'trip_no', 'vehicle_id', 'vehicle_name', 'freight_amount')) = 5 AS send_has_trip,
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND INDEX_NAME = 'idx_gps_trip') > 0 AS trip_index;
