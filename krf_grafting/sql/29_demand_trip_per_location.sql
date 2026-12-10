-- =====================================================================
-- 29_demand_trip_per_location.sql
-- Grafting Demand Allocation: ONE vehicle trip PER LOCATION of the beds picked (2026-12-10).
-- Root and scion of a demand can be in different locations (e.g. root at Karjee, scion at SARGWAN): each location
-- gets its own vehicle, freight (km from that location to the grafting unit) and krf_vehicletrip row (Planned).
-- Loading trays of a location -> that location's trip Dispatched; all received -> every trip Delivered;
-- allocation saved again -> all old trips Cancelled.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once. No fixed ids.
-- No existing data is changed (old single trips on krf_graft_demand keep working).
--
-- New table krf_graft_demand_trip: one row per demand + location + trip.
-- krf_graft_demand.trip_no widened to VARCHAR(255) (all trip numbers of the demand, comma separated);
-- krf_graft_demand.vehicle_name / freight_amount now hold all trips together (names joined, freight added).
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_graft_demand_trip (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_id INT UNSIGNED NOT NULL,
    demand_no VARCHAR(30) NOT NULL,
    projectid INT NOT NULL,
    from_locationid VARCHAR(64) NOT NULL,
    from_location_name VARCHAR(255) NULL DEFAULT NULL,
    vehicle_trip_id BIGINT UNSIGNED NULL DEFAULT NULL,
    trip_no VARCHAR(50) NULL DEFAULT NULL,
    vehicle_id INT NULL DEFAULT NULL,
    vehicle_name VARCHAR(255) NULL DEFAULT NULL,
    root_plants INT NOT NULL DEFAULT 0,
    scion_plants INT NOT NULL DEFAULT 0,
    trips INT NOT NULL DEFAULT 1,
    one_trip TINYINT(1) NOT NULL DEFAULT 0,
    freight_km DECIMAL(10,2) NULL DEFAULT NULL,
    freight_amount DECIMAL(12,2) NULL DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active',
    created_by VARCHAR(100) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by VARCHAR(100) NULL DEFAULT NULL,
    cancelled_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_gdt_demand (demand_id, status),
    KEY idx_gdt_trip (vehicle_trip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @need := (SELECT COUNT(*) > 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand' AND COLUMN_NAME = 'trip_no' AND CHARACTER_MAXIMUM_LENGTH < 255);
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_demand MODIFY trip_no VARCHAR(255) NULL DEFAULT NULL',
                          'SELECT ''demand.trip_no already 255'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check (all 1)
SELECT
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand_trip') = 1 AS trip_table,
  (SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_demand'
      AND COLUMN_NAME = 'trip_no') >= 255 AS trip_no_255;
