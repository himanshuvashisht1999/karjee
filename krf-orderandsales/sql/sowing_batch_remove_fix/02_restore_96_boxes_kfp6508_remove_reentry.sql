-- =====================================================================
-- 02  KFP6508: bring back the 96 germination boxes found in the polyhouse,
--     and remove the 09-Dec re-entry of the same trays
-- DB: karjeefarm
--
-- Why (11-Dec-2026):
--   07-Dec 09:39  sowing batch 100808 entered (2064 trays, lot 172Scion20261207);
--                 1160 of its trays packed in 166 boxes (box batch 379470 + 567386,
--                 label "KFP6508 WATERMELON SW2208 POD 07-12/10-12").
--   07-Dec 15:09  Chatur Singh (8923339447) removed the WHOLE batch 100808.
--   07-Dec / 09-Dec  the trays were entered again: 100809, 100824 (lot ...1207)
--                 and 100851 (100) + 100853 (574) = 674 trays (lot 172Scion20261209,
--                 never packed in a box).
--   10-Dec        file 01 marked the 96 boxes with no live tray as Removed.
--   11-Dec        the 96 boxes are physically in the polyhouse; scanning gives
--                 "Box status is Removed".
--   The 670 trays in those 96 boxes are the same trays that were entered again
--   as 100851/100853 (674 trays). Order quota = 2064 trays; live trays were 2064
--   only because of this re-entry.
--
-- Fix (only when all 3 counts match):
--   a) the 96 boxes          -> back to 'Allocated' (as before file 01)
--   b) their 670 trays (batch 100808, removed) -> back to 'Sowing' /
--      'GerminationInProcess', so the polyhouse can scan the boxes normally
--   c) the 674 unboxed re-entry trays (lot 172Scion20261209) -> removed, the same
--      way "Remove whole batch from Sowing" does it
--   Result: live trays = 2064 - 674 + 670 = 2060.
--   The sowing schedule row is not changed (it stays 'done').
--
-- Rows are picked by conditions only (no ids). Safe to run twice: the 2nd run
-- finds 0 rows and changes nothing.
--
-- HOW TO RUN (MySQL Workbench): no text selected, Ctrl+Shift+Enter.
-- The file ends with ROLLBACK. Check "Preview" (96 / 670 / 670 / 674, OK) and the
-- checks at the end, then change ROLLBACK to COMMIT and run again.
-- Undo: see the end of the file.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
SET @fx2_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Backup tables (created before the transaction: CREATE TABLE commits)
CREATE TABLE IF NOT EXISTS bak_fx2_kfp6508_boxes LIKE krf_polyhouse_germinated_boxes;
CREATE TABLE IF NOT EXISTS bak_fx2_kfp6508_trays LIKE krf_polyhouse_sowingplant_details;

-- ---------- 1. Find the rows ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fx2_boxes;
CREATE TEMPORARY TABLE tmp_fx2_boxes AS
SELECT b.boxid, b.qrcode, b.traycountinbox
FROM krf_polyhouse_germinated_boxes b
WHERE b.stockorderno = 'KFP6508'
  AND b.sowinglotno_internal = '172Scion20261207'
  AND b.status = 'Removed'
  AND b.tedit = 'delete'
  AND b.teditremark LIKE 'Removed by data fix 10-Dec-2026%'
  AND IFNULL(b.qrcode, '') <> '';

DROP TEMPORARY TABLE IF EXISTS tmp_fx2_old;
CREATE TEMPORARY TABLE tmp_fx2_old AS
SELECT s.sowingplantid
FROM krf_polyhouse_sowingplant_details s
JOIN tmp_fx2_boxes t ON t.qrcode = s.germination_qrcode
WHERE s.stockorder_no = 'KFP6508'
  AND s.sowingbatchno = '100808'
  AND s.status = 'Removed'
  AND NOT EXISTS (SELECT 1 FROM krf_polyhouse_plant_details p
                  WHERE p.sowingplantid = CAST(s.sowingplantid AS CHAR CHARACTER SET latin1));

DROP TEMPORARY TABLE IF EXISTS tmp_fx2_dup;
CREATE TEMPORARY TABLE tmp_fx2_dup AS
SELECT s.sowingplantid
FROM krf_polyhouse_sowingplant_details s
WHERE s.stockorder_no = 'KFP6508'
  AND s.sowinglotno_internal = '172Scion20261209'
  AND s.sowingbatchno IN ('100851', '100853')
  AND s.status = 'Sowing'
  AND IFNULL(s.germination_qrcode, '') = ''
  AND (s.germinationboxid IS NULL OR s.germinationboxid = 0)
  AND NOT EXISTS (SELECT 1 FROM krf_polyhouse_plant_details p
                  WHERE p.sowingplantid = CAST(s.sowingplantid AS CHAR CHARACTER SET latin1));

SELECT COUNT(*), IFNULL(SUM(traycountinbox), 0) INTO @fx2_boxes, @fx2_box_trays FROM tmp_fx2_boxes;
SELECT COUNT(*) INTO @fx2_old FROM tmp_fx2_old;
SELECT COUNT(*) INTO @fx2_dup FROM tmp_fx2_dup;
SET @fx2_ok := (@fx2_boxes = 96 AND @fx2_box_trays = 670 AND @fx2_old = 670 AND @fx2_dup = 674);

-- Preview (expected 96 / 670 / 670 / 674 and OK)
SELECT 'Preview' AS step, @fx2_boxes AS boxes, @fx2_box_trays AS trays_in_boxes,
       @fx2_old AS old_trays_to_restore, @fx2_dup AS reentry_trays_to_remove,
       IF(@fx2_ok, 'OK - will be fixed',
          IF(@fx2_boxes = 0 AND @fx2_old = 0, 'Nothing to do (already fixed)',
             'STOP - counts differ, nothing will change')) AS result;

START TRANSACTION;

-- ---------- 2. Backup ----------
INSERT IGNORE INTO bak_fx2_kfp6508_boxes
SELECT b.* FROM krf_polyhouse_germinated_boxes b JOIN tmp_fx2_boxes t ON t.boxid = b.boxid
WHERE @fx2_ok;

INSERT IGNORE INTO bak_fx2_kfp6508_trays
SELECT s.* FROM krf_polyhouse_sowingplant_details s
WHERE @fx2_ok
  AND (s.sowingplantid IN (SELECT sowingplantid FROM tmp_fx2_old)
    OR s.sowingplantid IN (SELECT sowingplantid FROM tmp_fx2_dup));

-- ---------- 3. Boxes back to Allocated ----------
UPDATE krf_polyhouse_germinated_boxes b
JOIN tmp_fx2_boxes t ON t.boxid = b.boxid
SET b.status = 'Allocated',
    b.tedit = NULL,
    b.teditremark = NULL,
    b.received_at = b.received_at   -- keep the old value (column auto-updates on change)
WHERE @fx2_ok;
SELECT ROW_COUNT() AS boxes_restored;

-- ---------- 4. The 670 trays inside the boxes back to Sowing ----------
UPDATE krf_polyhouse_sowingplant_details s
JOIN tmp_fx2_old t ON t.sowingplantid = s.sowingplantid
SET s.status = 'Sowing',
    s.workingstatus = 'GerminationInProcess',
    s.remarks = CONCAT(IFNULL(s.remarks, ''), ' [Restored by data fix 11-Dec-2026: box found in polyhouse]'),
    s.updated_at = NOW(),
    s.updated_by = 'Data fix SQL'
WHERE @fx2_ok;
SELECT ROW_COUNT() AS trays_restored;

-- ---------- 5. Remove the 674 re-entry trays (lot 172Scion20261209) ----------
UPDATE krf_polyhouse_sowingplant_details s
JOIN tmp_fx2_dup t ON t.sowingplantid = s.sowingplantid
SET s.status = 'removed',
    s.workingstatus = 'Removed',
    s.remarks = CONCAT(IFNULL(s.remarks, ''), ' [Removed by data fix 11-Dec-2026: re-entry of batch 100808, real trays are in the restored boxes]'),
    s.updated_at = NOW(),
    s.updated_by = 'Data fix SQL'
WHERE @fx2_ok;
SELECT ROW_COUNT() AS reentry_trays_removed;

-- ---------- 6. Checks ----------
-- a) every restored box has exactly its tray count ready to receive (expect 0 rows)
SELECT b.boxid, b.qrcode, b.traycountinbox, COUNT(s.sowingplantid) AS ready_trays
FROM krf_polyhouse_germinated_boxes b
JOIN tmp_fx2_boxes t ON t.boxid = b.boxid
LEFT JOIN krf_polyhouse_sowingplant_details s
  ON s.germination_qrcode = b.qrcode AND s.status NOT IN ('Removed', 'Readytosale', 'Dispatched')
WHERE b.status = 'Allocated'
GROUP BY b.boxid, b.qrcode, b.traycountinbox
HAVING ready_trays <> b.traycountinbox;

-- b) KFP6508 boxes by status (expect Allocated +96, Removed 0)
SELECT b.status, COUNT(*) AS boxes, SUM(b.traycountinbox) AS trays
FROM krf_polyhouse_germinated_boxes b
WHERE b.stockorderno = 'KFP6508'
GROUP BY b.status;

-- c) KFP6508 live trays (expect 2060)
SELECT COUNT(*) AS live_trays
FROM krf_polyhouse_sowingplant_details
WHERE stockorder_no = 'KFP6508' AND status <> 'Removed';

ROLLBACK;   -- change to COMMIT after checking Preview and the checks

DROP TEMPORARY TABLE IF EXISTS tmp_fx2_boxes;
DROP TEMPORARY TABLE IF EXISTS tmp_fx2_old;
DROP TEMPORARY TABLE IF EXISTS tmp_fx2_dup;
SET SQL_SAFE_UPDATES = @fx2_old_safe;

-- ---------- Undo (only if ever needed, after COMMIT; run by hand) ----------
-- UPDATE krf_polyhouse_germinated_boxes b JOIN bak_fx2_kfp6508_boxes k ON k.boxid = b.boxid
--    SET b.status = k.status, b.tedit = k.tedit, b.teditremark = k.teditremark, b.received_at = k.received_at;
-- UPDATE krf_polyhouse_sowingplant_details s JOIN bak_fx2_kfp6508_trays k ON k.sowingplantid = s.sowingplantid
--    SET s.status = k.status, s.workingstatus = k.workingstatus, s.remarks = k.remarks,
--        s.updated_at = k.updated_at, s.updated_by = k.updated_by;
