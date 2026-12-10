-- 01: indexes for "Germination Box Received by Polyhouse" (Confirm & Receive Boxes).
-- Without them every box ran full scans of krf_polyhouse_plant_details (240k+ rows) and
-- krf_polyhouse_sowingplant_details, so a 125-box receive took 15-20 min and the server
-- answered "504 Gateway Time-out" (screen showed "Unexpected non-whitespace character after JSON at position 4").
-- DB: karjeefarm. Only adds indexes (no data change). Safe to run twice (skips an index that exists).
-- Works on MySQL and MariaDB. Each ALTER takes a few seconds; the table stays usable.
-- MySQL Workbench: run with Ctrl+Shift+Enter, nothing selected.
USE karjeefarm;

-- 1) krf_polyhouse_plant_details.sowingplantid  ("is this tray already in the polyhouse?")
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND INDEX_NAME = 'idx_ppd_sowingplantid');
SET @sql := IF(@idx = 0,
    'ALTER TABLE krf_polyhouse_plant_details ADD INDEX idx_ppd_sowingplantid (sowingplantid)',
    'SELECT ''idx_ppd_sowingplantid already exists''');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) krf_polyhouse_sowingplant_details.germinationboxid  (trays of a germination box)
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_sowingplant_details' AND INDEX_NAME = 'idx_spd_germinationboxid');
SET @sql := IF(@idx = 0,
    'ALTER TABLE krf_polyhouse_sowingplant_details ADD INDEX idx_spd_germinationboxid (germinationboxid)',
    'SELECT ''idx_spd_germinationboxid already exists''');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 3) krf_polyhouse_sowingplant_details.germination_qrcode  (box QR code; text column, so first 20 characters)
SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_sowingplant_details' AND INDEX_NAME = 'idx_spd_germination_qrcode');
SET @sql := IF(@idx = 0,
    'ALTER TABLE krf_polyhouse_sowingplant_details ADD INDEX idx_spd_germination_qrcode (germination_qrcode(20))',
    'SELECT ''idx_spd_germination_qrcode already exists''');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Check: should list the 3 indexes
SELECT TABLE_NAME, INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_in_index
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('krf_polyhouse_plant_details', 'krf_polyhouse_sowingplant_details')
  AND INDEX_NAME IN ('idx_ppd_sowingplantid', 'idx_spd_germinationboxid', 'idx_spd_germination_qrcode')
GROUP BY TABLE_NAME, INDEX_NAME;
