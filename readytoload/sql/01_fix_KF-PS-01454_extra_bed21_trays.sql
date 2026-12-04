-- =====================================================================
-- 01_fix_KF-PS-01454_extra_bed21_trays.sql
-- Database : karjeefarm   (live and local)
-- Order    : KF-PS-01454  (Grafted-Brinjal, VNR 212 (SOLATO), 3,000 plants, shifted)
--
-- PROBLEM (checked on live 04-Dec-2026)
--   On 21-Nov-2026 the order was swapped fully (3,000 plants) from batch
--   RSO-0848080480 (PH NO 03 / Bed-21) to RSO-ph03-bed27 (PH NO 03 / Bed-27)
--   in krf_productionorder_consumed. But in krf_readystock_allocation the old
--   Bed-21 row (1,764 plants, 35 trays) stayed active, and the Bed-27 row was
--   saved with only 1,236 plants (but 24 trays).
--   On 04-Dec, 24 trays from Bed-27 (= 3,000 plants, the full order) AND
--   5 trays from Bed-21 were loaded -> 29 loaded vs 24 needed ->
--   "Tray Allocation Mismatch" popup blocks Dispatched.
--
-- THIS SCRIPT
--   1. Undoes the load of the 5 Bed-21 trays (same as the per-tray
--      "Undo Loaded Trays" in Ready to Load), back to Readytosale.
--   2. Closes the stale Bed-21 allocation row (status cancel, tedit 1).
--   3. Corrects the Bed-27 allocation row to 3,000 plants / 24 trays.
--   4. Sets shifting trays = 24 on the order item and the consumed row
--      (what the app sets after an undo: 1 free plant per loaded tray).
--
--   Safe to run twice: every step checks the current state first.
--   Backup tables: zbk_kfps01454_* (drop them after a few days).
--
-- HOW TO RUN (MySQL Workbench)
--   Run the whole file with Ctrl+Shift+Enter, no text selected.
--   It ends with ROLLBACK: look at the CHECK results first. If they are
--   right, change ROLLBACK at the bottom to COMMIT and run again.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
-- Order / batch numbers are written as plain text in each query (not @variables):
-- the tables mix latin1, utf8mb4_unicode_ci and utf8mb4_general_ci columns.
--   order KF-PS-01454 | stale batch RSO-0848080480 (Bed-21) | correct batch RSO-ph03-bed27 (Bed-27)
SET @OLD_SAFE = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @qty      = 3000;
SET @trays    = 24;
SET @fixBy    = 'SQL fix 01 KF-PS-01454';
SET @remark   = 'Load undone for Order KF-PS-01454 by SQL fix (extra Bed-21 trays, order fully on Bed-27)';

-- ---------- PREVIEW (before) ----------
SELECT 'BEFORE allocation' AS info, id, stockorder_no, status, tedit, healthyplant, allocate_ordqty, allocatedbed
FROM krf_readystock_allocation WHERE psono = 'KF-PS-01454' ORDER BY id;

SELECT 'BEFORE loaded trays' AS info, stockorder_no, COUNT(*) AS trays
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono = 'KF-PS-01454' AND LOWER(TRIM(status)) IN ('loaded','readytodispatch','ready to dispatch')
GROUP BY stockorder_no;

-- ---------- BACKUPS (only rows this script can touch) ----------
CREATE TABLE IF NOT EXISTS zbk_kfps01454_alloc AS
  SELECT * FROM krf_readystock_allocation WHERE psono = 'KF-PS-01454';
CREATE TABLE IF NOT EXISTS zbk_kfps01454_ppd AS
  SELECT * FROM krf_polyhouse_plant_details WHERE dispd_agst_psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480';
CREATE TABLE IF NOT EXISTS zbk_kfps01454_rts AS
  SELECT * FROM krf_readytosale_stocks WHERE dispd_agst_psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480';
CREATE TABLE IF NOT EXISTS zbk_kfps01454_soi AS
  SELECT * FROM krf_sales_order_items WHERE psono = 'KF-PS-01454';
CREATE TABLE IF NOT EXISTS zbk_kfps01454_poc AS
  SELECT * FROM krf_productionorder_consumed WHERE psono = 'KF-PS-01454';

START TRANSACTION;

-- Guard: only go ahead if the Bed-27 allocation row is active and
-- the consumed row says the full order is on Bed-27.
SET @ok = (
  (SELECT COUNT(*) FROM krf_readystock_allocation
    WHERE psono = 'KF-PS-01454' AND stockorder_no = 'RSO-ph03-bed27'
      AND (tedit IS NULL OR tedit = '') AND status IN ('allocated','readytoload')) = 1
  AND
  (SELECT COUNT(*) FROM krf_productionorder_consumed
    WHERE psono = 'KF-PS-01454' AND stockorderno = 'RSO-ph03-bed27' AND IFNULL(tedit,'') = ''
      AND consumed_qty = @qty) = 1
);
SELECT IF(@ok, 'OK - going ahead', 'STOP - data is not as expected, nothing will change') AS guard;

-- ---------- 1. Undo load of the Bed-21 trays ----------
-- History first (only trays still Loaded on this order)
INSERT INTO krf_traymovement_history
  (transaction_no, projectid, psono, stockorder_no, productname, activity_type, barcode,
   from_polyhouse_id, from_bed_no, previous_status, current_status, live_plant_count,
   reason_for_movement, movement_date, movement_time, created_by, created_at)
SELECT CONCAT('UNDO-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'), '-SQL01'), projectid, psono, stockorder_no, productname,
       'INTERNAL_DISPATCH', barcode, polyhouseid, bed_no, 'Loaded', 'Readytosale',
       COALESCE(NULLIF(qtypertray, ''), 126), @remark, CURDATE(), CURTIME(), @fixBy, NOW()
FROM krf_polyhouse_plant_details
WHERE @ok AND dispd_agst_psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480'
  AND LOWER(TRIM(status)) IN ('loaded','readytodispatch','ready to dispatch');

UPDATE krf_polyhouse_plant_details
SET status = 'Readytosale', workingstatus = 'Readytosale', movementremark = @remark,
    dispatchqty = NULL, dispatchat = NULL, dispatchby = NULL,
    dispd_agst_clientid = NULL, dispd_agst_stockorderno = NULL, dispd_agst_psono = NULL,
    updated_at = NOW(), updated_by = @fixBy
WHERE @ok AND dispd_agst_psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480'
  AND LOWER(TRIM(status)) IN ('loaded','readytodispatch','ready to dispatch');

UPDATE krf_readytosale_stocks
SET status = 'Readytosale', dispatchqty = '0', dispatchat = NULL, dispatchby = NULL,
    dispd_agst_clientid = NULL, dispd_agst_stockorderno = NULL, dispd_agst_psono = NULL,
    loaded_qty = 0, loaded_at = NULL, loaded_by = NULL, available_qty = qtypertray,
    updated_at = NOW()
WHERE @ok AND dispd_agst_psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480'
  AND LOWER(TRIM(status)) IN ('loaded','readytodispatch','ready to dispatch');

-- ---------- 2. Close the stale Bed-21 allocation row ----------
UPDATE krf_readystock_allocation
SET status = 'cancel', tedit = '1',
    teditremark = CONCAT('Closed by SQL fix 04-Dec-2026: order swapped fully to ', 'RSO-ph03-bed27', ' on 21-Nov-2026 but this row stayed active'),
    updated_at = NOW(), updated_by = @fixBy
WHERE @ok AND psono = 'KF-PS-01454' AND stockorder_no = 'RSO-0848080480'
  AND (tedit IS NULL OR tedit = '') AND status IN ('allocated','readytoload');

-- ---------- 3. Bed-27 allocation row = full order ----------
UPDATE krf_readystock_allocation
SET healthyplant = @qty, allocate_ordqty = @qty,
    allocatedbed = JSON_SET(allocatedbed, '$[0].tray_count', @trays, '$[0].plants', @qty, '$[0].total_plants', @qty),
    updated_at = NOW(), updated_by = @fixBy
WHERE @ok AND psono = 'KF-PS-01454' AND stockorder_no = 'RSO-ph03-bed27'
  AND (tedit IS NULL OR tedit = '') AND status IN ('allocated','readytoload')
  AND JSON_LENGTH(allocatedbed) = 1
  AND JSON_UNQUOTE(JSON_EXTRACT(allocatedbed, '$[0].bed_name')) = 'Bed-27'
  AND (allocate_ordqty <> @qty OR healthyplant <> @qty);

-- ---------- 4. Shifting trays = loaded trays (24) ----------
UPDATE krf_sales_order_items
SET shiftingqty = @trays, updateamended = NOW(), ammendedby = @fixBy
WHERE @ok AND psono = 'KF-PS-01454' AND product_id = '187' AND (tedit IS NULL OR tedit = '')
  AND (isshifted = 'yes' OR isshifted = '1') AND IFNULL(shiftingqty, 0) <> @trays;

UPDATE krf_productionorder_consumed
SET extraqtyforshifting = @trays, updated_at = NOW()
WHERE @ok AND psono = 'KF-PS-01454' AND stockorderno = 'RSO-ph03-bed27' AND IFNULL(tedit,'') = ''
  AND isshifted = 1 AND IFNULL(extraqtyforshifting, 0) <> @trays;

-- ---------- CHECKS (after) ----------
SELECT 'AFTER allocation' AS info, id, stockorder_no, status, tedit, healthyplant, allocate_ordqty, allocatedbed
FROM krf_readystock_allocation WHERE psono = 'KF-PS-01454' ORDER BY id;

-- Expect: one row, RSO-ph03-bed27, 24 trays
SELECT 'AFTER loaded trays' AS info, stockorder_no, COUNT(*) AS trays
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono = 'KF-PS-01454' AND LOWER(TRIM(status)) IN ('loaded','readytodispatch','ready to dispatch')
GROUP BY stockorder_no;

-- Expect: 5 rows, Readytosale
SELECT 'AFTER Bed-21 trays' AS info, p.barcode, p.status, r.status AS rts_status, r.available_qty
FROM krf_polyhouse_plant_details p
LEFT JOIN krf_readytosale_stocks r ON r.barcode = p.barcode
WHERE p.barcode IN (SELECT barcode FROM zbk_kfps01454_ppd);

SELECT 'AFTER item / consumed' AS info,
  (SELECT shiftingqty FROM krf_sales_order_items WHERE psono = 'KF-PS-01454' AND product_id = '187' AND (tedit IS NULL OR tedit = '') LIMIT 1) AS item_shiftingqty,
  (SELECT extraqtyforshifting FROM krf_productionorder_consumed WHERE psono = 'KF-PS-01454' AND stockorderno = 'RSO-ph03-bed27' AND IFNULL(tedit,'') = '' LIMIT 1) AS consumed_extra;

-- Change to COMMIT after checking the results above
ROLLBACK;

SET SQL_SAFE_UPDATES = @OLD_SAFE;

-- ---------- UNDO (only if needed, after COMMIT) ----------
-- Restore from the zbk_kfps01454_* tables by id/barcode, e.g.:
-- UPDATE krf_readystock_allocation a JOIN zbk_kfps01454_alloc b ON b.id = a.id
--   SET a.status=b.status, a.tedit=b.tedit, a.teditremark=b.teditremark, a.healthyplant=b.healthyplant,
--       a.allocate_ordqty=b.allocate_ordqty, a.allocatedbed=b.allocatedbed;
