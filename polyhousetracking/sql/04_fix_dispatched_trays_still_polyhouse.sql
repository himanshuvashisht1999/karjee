-- =====================================================================
-- 04  Fix 20 Bed-4 trays of RSO-8452104403154-P3-Bed-4 that were
--     dispatched but still show status "Polyhouse"
-- DB: karjeefarm
--
-- Problem: on 28-30 Oct 2026 these trays were moved to Final Dispatch
-- (growth_stage = 'Final Dispatch'), but status / workingstatus stayed
-- 'Polyhouse'. Polyhouse Tracking counts them as Occupied (Bed-4 shows
-- Occupied: 20). The real trays of this order are the 8 in Bed-21.
--
-- Fix: status + workingstatus -> 'Final Dispatch' (same as growth_stage),
-- one tray movement history row per tray, a note in movementremark.
--
-- Rows are picked by conditions only (no ids). Safe to run twice: once
-- fixed, the trays are no longer 'Polyhouse', so nothing matches.
--
-- HOW TO RUN (MySQL Workbench): no text selected, Ctrl+Shift+Enter.
-- The file ends with ROLLBACK. Check STEP 1 (20 rows) and STEP 5
-- (0 left), then change ROLLBACK to COMMIT at the end and run again.
-- Undo: see the end of the file (backup table).
-- =====================================================================

USE karjeefarm;
SET @old_safe = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Backup table (created before the transaction: CREATE TABLE commits)
CREATE TABLE IF NOT EXISTS krf_polyhouse_plant_details_bak_04_dispfix
  AS SELECT * FROM krf_polyhouse_plant_details WHERE 1 = 0;

START TRANSACTION;

-- STEP 1: Preview (expect 20 trays: 5 + 8 + 4 + 3)
SELECT p.barcode, p.polyhouseid, p.bed_no, p.status, p.workingstatus,
       p.growth_stage, p.move_at, LEFT(IFNULL(p.movementremark,''), 100) AS remark
FROM krf_polyhouse_plant_details p
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND p.polyhouseid = 3
  AND p.bed_no = 'Bed-4'
  AND p.status = 'Polyhouse'
  AND p.workingstatus = 'Polyhouse'
  AND p.growth_stage = 'Final Dispatch'
  AND (p.tedit IS NULL OR p.tedit = '')
ORDER BY p.move_at, p.barcode;

-- STEP 2: Backup the rows (skips trays already in the backup)
INSERT INTO krf_polyhouse_plant_details_bak_04_dispfix
SELECT p.*
FROM krf_polyhouse_plant_details p
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND p.polyhouseid = 3
  AND p.bed_no = 'Bed-4'
  AND p.status = 'Polyhouse'
  AND p.workingstatus = 'Polyhouse'
  AND p.growth_stage = 'Final Dispatch'
  AND (p.tedit IS NULL OR p.tedit = '')
  AND NOT EXISTS (SELECT 1 FROM krf_polyhouse_plant_details_bak_04_dispfix b
                  WHERE b.polyhouseplantid = p.polyhouseplantid);

-- STEP 3: Tray movement history, one row per tray
INSERT INTO krf_traymovement_history
  (transaction_no, companyid, subcompanyid, projectid, psono, stockorder_no,
   productid, productname, activity_type, barcode, sowingbatchno, sowinglotno_internal,
   trayid, tray_cavity, roottype,
   from_polyhouse_id, from_bed_no, to_polyhouse_id, to_bed_no,
   previous_status, current_status, growth_stage, health_status, live_plant_count,
   reason_for_movement, movement_date, movement_time, device_source,
   created_by, created_at, updated_by, updated_at)
SELECT CONCAT('FIX-DISP-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s')), 1, 1, p.projectid, p.psono, p.stockorder_no,
       p.productid, p.productname, 'INTERNAL_DISPATCH', p.barcode, p.sowingbatchno, p.sowinglotno_internal,
       p.tray_id, IFNULL(p.qtypertray, 0), IF(p.roottype IN ('Root','Scion','Single'), p.roottype, 'Root'),
       p.polyhouseid, p.bed_no, p.polyhouseid, p.bed_no,
       'Polyhouse', 'Final Dispatch', p.growth_stage, 'Healthy', p.qtypertray,
       'Data fix: tray was moved to Final Dispatch (growth stage) but status stayed Polyhouse',
       CURDATE(), CURTIME(), 'SQL_Fix',
       'Data fix SQL', NOW(), 'Data fix SQL', NOW()
FROM krf_polyhouse_plant_details p
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND p.polyhouseid = 3
  AND p.bed_no = 'Bed-4'
  AND p.status = 'Polyhouse'
  AND p.workingstatus = 'Polyhouse'
  AND p.growth_stage = 'Final Dispatch'
  AND (p.tedit IS NULL OR p.tedit = '');

-- STEP 4: Update the trays
UPDATE krf_polyhouse_plant_details p
SET p.status         = 'Final Dispatch',
    p.workingstatus  = 'Final Dispatch',
    p.movementremark = CONCAT(IFNULL(p.movementremark, ''),
                              IF(IFNULL(p.movementremark, '') = '', '', '\n'),
                              '[Data fix ', DATE_FORMAT(NOW(), '%d-%b-%Y %H:%i'),
                              ': status Polyhouse -> Final Dispatch (growth stage was already Final Dispatch)]'),
    p.updated_at     = NOW(),
    p.updated_by     = 'Data fix SQL'
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND p.polyhouseid = 3
  AND p.bed_no = 'Bed-4'
  AND p.status = 'Polyhouse'
  AND p.workingstatus = 'Polyhouse'
  AND p.growth_stage = 'Final Dispatch'
  AND (p.tedit IS NULL OR p.tedit = '');

-- STEP 5: Check
-- a) trays of this order still counted in polyhouse, by bed
--    (expect only Bed-21 = 8)
SELECT p.bed_no, COUNT(*) AS occupied_trays
FROM krf_polyhouse_plant_details p
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND (p.tedit IS NULL OR p.tedit = '')
  AND p.status IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock')
GROUP BY p.bed_no;
-- b) wrong trays left (expect 0)
SELECT COUNT(*) AS still_wrong
FROM krf_polyhouse_plant_details p
WHERE p.stockorder_no = 'RSO-8452104403154-P3-Bed-4'
  AND p.bed_no = 'Bed-4'
  AND p.status = 'Polyhouse'
  AND p.growth_stage = 'Final Dispatch'
  AND (p.tedit IS NULL OR p.tedit = '');

ROLLBACK;   -- change to COMMIT after checking STEP 1 and STEP 5

SET SQL_SAFE_UPDATES = @old_safe;

-- ---------------------------------------------------------------------
-- UNDO (only if needed, after COMMIT):
-- UPDATE krf_polyhouse_plant_details p
-- JOIN krf_polyhouse_plant_details_bak_04_dispfix b ON b.polyhouseplantid = p.polyhouseplantid
-- SET p.status = b.status, p.workingstatus = b.workingstatus,
--     p.movementremark = b.movementremark, p.updated_at = b.updated_at, p.updated_by = b.updated_by;
-- DELETE FROM krf_traymovement_history
-- WHERE transaction_no LIKE 'FIX-DISP-%' AND stockorder_no = 'RSO-8452104403154-P3-Bed-4';
-- ---------------------------------------------------------------------
