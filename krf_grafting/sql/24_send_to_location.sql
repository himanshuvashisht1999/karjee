-- =====================================================================
-- 24_send_to_location.sql
-- Send to Polyhouse now picks only the LOCATION; the polyhouse person receives the trays in any
-- polyhouse(s) of that location, bed by bed (one order can go to several polyhouses).
--
-- DATABASE: karjeefarm. Run AFTER 21 and BEFORE the new code. Safe to run more than once.
-- No fixed ids. No existing data is changed (old rows keep their polyhouse).
--
-- 1. krf_graft_poly_send.to_polyhouseid      may be empty (NULL): the location is the destination
-- 2. krf_graft_poly_receipt.polyhouseid      may be empty (receipt over several polyhouses);
--    polyhouse_name longer (names of all polyhouses of the receipt)
-- 3. krf_graft_poly_receipt_bed              + polyhouseid, polyhouse_name (bed of which polyhouse)
-- 4. krf_graft_poly_send_tray                + to_polyhouseid (polyhouse the tray was received in)
-- 5. index on sends by location + status (pending list per location)
-- =====================================================================

USE karjeefarm;

-- 1. send: polyhouse optional
SET @need := (SELECT IS_NULLABLE = 'NO' FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND COLUMN_NAME = 'to_polyhouseid');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_send MODIFY COLUMN to_polyhouseid INT NULL DEFAULT NULL',
                          'SELECT ''send.to_polyhouseid already optional'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2. receipt: polyhouse optional, longer name
SET @need := (SELECT IS_NULLABLE = 'NO' FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_receipt' AND COLUMN_NAME = 'polyhouseid');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_receipt MODIFY COLUMN polyhouseid INT NULL DEFAULT NULL',
                          'SELECT ''receipt.polyhouseid already optional'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @need := (SELECT CHARACTER_MAXIMUM_LENGTH < 500 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_receipt' AND COLUMN_NAME = 'polyhouse_name');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_receipt MODIFY COLUMN polyhouse_name VARCHAR(500) DEFAULT NULL',
                          'SELECT ''receipt.polyhouse_name already long'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3. receipt beds: which polyhouse
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_receipt_bed' AND COLUMN_NAME = 'polyhouseid');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_receipt_bed ADD COLUMN polyhouseid INT NULL DEFAULT NULL AFTER receipt_id, ADD COLUMN polyhouse_name VARCHAR(150) NULL DEFAULT NULL AFTER polyhouseid',
                          'SELECT ''receipt_bed.polyhouseid already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 4. trays: polyhouse received in
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send_tray' AND COLUMN_NAME = 'to_polyhouseid');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_send_tray ADD COLUMN to_polyhouseid INT NULL DEFAULT NULL AFTER receipt_id',
                          'SELECT ''send_tray.to_polyhouseid already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 5. index: pending per location
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND INDEX_NAME = 'idx_gps_loc');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_graft_poly_send ADD INDEX idx_gps_loc (projectid, to_locationid, status)',
                          'SELECT ''index idx_gps_loc already there'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check (all 1)
SELECT
  (SELECT IS_NULLABLE = 'YES' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send' AND COLUMN_NAME = 'to_polyhouseid') AS send_ph_optional,
  (SELECT IS_NULLABLE = 'YES' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_receipt' AND COLUMN_NAME = 'polyhouseid') AS receipt_ph_optional,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_receipt_bed' AND COLUMN_NAME IN ('polyhouseid', 'polyhouse_name')) = 2 AS bed_has_ph,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_graft_poly_send_tray' AND COLUMN_NAME = 'to_polyhouseid') = 1 AS tray_has_ph;
