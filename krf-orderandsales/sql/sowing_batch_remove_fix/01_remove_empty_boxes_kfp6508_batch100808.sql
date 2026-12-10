-- =====================================================================
-- 01  Close the 96 empty germination boxes of KFP6508 (sowing batch 100808)
-- DB: karjeefarm
--
-- Problem: on 07-Dec-2026 sowing batch 100808 (order KFP6508, lot 172Scion20261207,
-- NonGrafted-WATERMELON SW2208) was removed with "Remove whole batch from Sowing"
-- by Chatur Singh (login 8923339447). The team confirmed this batch should be deleted.
-- 670 of its trays were already packed in 96 germination boxes. The trays were removed,
-- but the boxes stayed "Allocated", so Box Receive shows
-- "Box ... claimed 7 trays, but no matching available trays were found".
--
-- Fix: mark ONLY those boxes as Removed, the same way the software removes a box
-- (status = 'Removed', tedit = 'delete', teditremark = note).
-- A box is picked only when ALL of these are true:
--   * order KFP6508, lot 172Scion20261207, status 'Allocated', not already deleted
--   * it has trays of sowing batch 100808 (removed)
--   * it has NO live tray left (every tray with its QR code is Removed)
-- Boxes that hold real trays (e.g. the 70 received boxes with batch 100809 trays) are NOT touched.
-- The removed trays are not changed.
--
-- Safety:
--   * Result tab "Preview" shows the boxes before any change (expected: 96 boxes, 670 trays).
--   * Guard: the UPDATE runs only if exactly 96 boxes are found; otherwise it changes 0 rows.
--   * Backup of the boxes in table bak_germbox_kfp6508_b100808 (for undo, see the end).
--   * Safe to run again: the second run finds 0 boxes and changes nothing.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
-- Workbench "safe update mode" blocks UPDATE ... JOIN; turn it off for this script only
SET @fx1_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @expected_boxes := 96;

-- ---------- 1. Find the boxes ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fx1_boxes;
CREATE TEMPORARY TABLE tmp_fx1_boxes AS
SELECT b.boxid, b.qrcode, b.traycountinbox, b.status, b.polyhouseid
FROM krf_polyhouse_germinated_boxes b
WHERE b.stockorderno = 'KFP6508'
  AND b.sowinglotno_internal = '172Scion20261207'
  AND b.status = 'Allocated'
  AND (b.tedit IS NULL OR b.tedit = '')
  AND IFNULL(b.qrcode, '') <> ''
  AND EXISTS (SELECT 1 FROM krf_polyhouse_sowingplant_details s
              WHERE s.germination_qrcode = b.qrcode
                AND s.stockorder_no = 'KFP6508'
                AND s.sowingbatchno = '100808'
                AND s.status = 'Removed')
  AND NOT EXISTS (SELECT 1 FROM krf_polyhouse_sowingplant_details s
                  WHERE s.germination_qrcode = b.qrcode
                    AND s.status <> 'Removed');

SELECT COUNT(*) INTO @found_boxes FROM tmp_fx1_boxes;

-- Preview (expected: 96 boxes, 670 trays). If boxes_found is 0, the fix was already applied.
SELECT 'Preview' AS step, @found_boxes AS boxes_found, @expected_boxes AS boxes_expected,
       IFNULL(SUM(traycountinbox), 0) AS trays_in_these_boxes,
       IF(@found_boxes = @expected_boxes, 'OK - will be removed',
          IF(@found_boxes = 0, 'Nothing to do (already fixed)', 'STOP - count differs, nothing will change')) AS result
FROM tmp_fx1_boxes;

-- ---------- 2. Backup (kept for undo) ----------
CREATE TABLE IF NOT EXISTS bak_germbox_kfp6508_b100808 LIKE krf_polyhouse_germinated_boxes;
INSERT IGNORE INTO bak_germbox_kfp6508_b100808
SELECT b.* FROM krf_polyhouse_germinated_boxes b
JOIN tmp_fx1_boxes t ON t.boxid = b.boxid
WHERE @found_boxes = @expected_boxes;

-- ---------- 3. Mark the boxes Removed (only when the count matches) ----------
START TRANSACTION;

UPDATE krf_polyhouse_germinated_boxes b
JOIN tmp_fx1_boxes t ON t.boxid = b.boxid
SET b.status = 'Removed',
    b.tedit = 'delete',
    b.teditremark = CONCAT('Removed by data fix 10-Dec-2026: trays of sowing batch 100808 were deleted by Chatur Singh (8923339447) on 07-Dec-2026 | ', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')),
    b.received_at = b.received_at   -- keep the old value (column auto-updates on change)
WHERE @found_boxes = @expected_boxes;

SELECT ROW_COUNT() AS boxes_removed_now;

COMMIT;

-- ---------- 4. Check ----------
-- Should show Removed = 96 (plus any removed earlier) and no Allocated box without live trays
SELECT b.status, COUNT(*) AS boxes, SUM(b.traycountinbox) AS trays
FROM krf_polyhouse_germinated_boxes b
WHERE b.stockorderno = 'KFP6508' AND b.sowinglotno_internal = '172Scion20261207'
GROUP BY b.status;

SELECT COUNT(*) AS allocated_boxes_still_without_trays
FROM krf_polyhouse_germinated_boxes b
WHERE b.stockorderno = 'KFP6508' AND b.sowinglotno_internal = '172Scion20261207'
  AND b.status = 'Allocated' AND (b.tedit IS NULL OR b.tedit = '')
  AND NOT EXISTS (SELECT 1 FROM krf_polyhouse_sowingplant_details s
                  WHERE s.germination_qrcode = b.qrcode AND s.status <> 'Removed');

DROP TEMPORARY TABLE IF EXISTS tmp_fx1_boxes;
SET SQL_SAFE_UPDATES = @fx1_old_safe;

-- ---------- Undo (only if ever needed; run these 2 lines by hand) ----------
-- UPDATE krf_polyhouse_germinated_boxes b JOIN bak_germbox_kfp6508_b100808 k ON k.boxid = b.boxid
--    SET b.status = k.status, b.tedit = k.tedit, b.teditremark = k.teditremark, b.received_at = k.received_at;
