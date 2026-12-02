-- =====================================================================
-- 04  Fix KF-PS-01581 (VIMALKAR, Inv KF/26-27/845, 30-Nov-2026)
-- DB: karjeefarm
--
-- Problem: allocation was Bed-20 (RSO-20121-002) 9 trays + Bed-18
-- (RSO-20261122-002) 23 trays, but invoice auto-load took all 32 trays
-- from Bed-20. They were then dispatched.
--
-- Fix:
--   1. Bed-20 / RSO-20121-002: keep the 9 lowest tray ids dispatched,
--      put the rest back to Readytosale (plant details + readytosale stocks).
--   2. Bed-18 / RSO-20261122-002: mark 23 trays as dispatched for
--      KF-PS-01581, same date / user / client as the original dispatch.
--   3. One tray movement history row per changed tray.
--
-- No ids hard-coded. Safe to run again: the second run changes 0 rows.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

SET NAMES utf8mb4;
-- Workbench "safe update mode" blocks UPDATE ... JOIN; turn it off for this script only
SET @fx4_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @pso      := 'KF-PS-01581';
SET @b20      := 'RSO-20121-002';     SET @bed20 := 'Bed-20'; SET @keep20 := 9;
SET @b18      := 'RSO-20261122-002';  SET @bed18 := 'Bed-18'; SET @want18 := 23;
SET @ph       := 3;
SET @fixby    := 'DataFix-04';

-- Original dispatch details, copied from a tray that stays dispatched
SELECT dispatchby, dispatchat, dispd_agst_clientid, move_at, dispatchdate_internal, movementremark
  INTO @d_by, @d_at, @d_client, @d_move, @d_date, @d_remark
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono = @pso AND stockorder_no = @b20 AND polyhouseid = @ph AND TRIM(bed_no) = @bed20
  AND status = 'Final Dispatch' AND (tedit IS NULL OR tedit = '')
ORDER BY polyhouseplantid ASC
LIMIT 1;

-- RTS details (loaded_at / loaded_by) from the same kind of tray
SELECT r.loaded_at, r.loaded_by, r.dispatchat INTO @r_loaded_at, @r_loaded_by, @r_disp_at
FROM krf_readytosale_stocks r
WHERE r.dispd_agst_psono = @pso AND r.stockorder_no = @b20 AND r.status = 'Dispatched'
ORDER BY r.id ASC
LIMIT 1;

START TRANSACTION;

-- ---------- 1. Bed-20: trays to put back (beyond the 9 allocated) ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fix04_back;
CREATE TEMPORARY TABLE tmp_fix04_back AS
SELECT x.polyhouseplantid, x.barcode, x.qtypertray, x.productname
FROM (
    SELECT p.polyhouseplantid, p.barcode, p.qtypertray, p.productname,
           ROW_NUMBER() OVER (ORDER BY p.polyhouseplantid ASC) AS rn
    FROM krf_polyhouse_plant_details p
    WHERE p.dispd_agst_psono = @pso AND p.stockorder_no = @b20
      AND p.polyhouseid = @ph AND TRIM(p.bed_no) = @bed20
      AND p.status IN ('Final Dispatch', 'Dispatched', 'Loaded', 'ReadyToDispatch')
      AND (p.tedit IS NULL OR p.tedit = '')
) x
WHERE x.rn > @keep20;

-- ---------- 2. Bed-18: trays still missing from the dispatch ----------
SELECT COUNT(*) INTO @done18
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono = @pso AND stockorder_no = @b18 AND polyhouseid = @ph AND TRIM(bed_no) = @bed18
  AND status IN ('Final Dispatch', 'Dispatched', 'Loaded', 'ReadyToDispatch')
  AND (tedit IS NULL OR tedit = '');

DROP TEMPORARY TABLE IF EXISTS tmp_fix04_send;
CREATE TEMPORARY TABLE tmp_fix04_send AS
SELECT x.polyhouseplantid, x.barcode, x.qtypertray, x.productname, x.prev_status
FROM (
    SELECT p.polyhouseplantid, p.barcode, p.qtypertray, p.productname, p.status AS prev_status,
           ROW_NUMBER() OVER (ORDER BY p.polyhouseplantid ASC) AS rn
    FROM krf_polyhouse_plant_details p
    WHERE p.stockorder_no = @b18 AND p.polyhouseid = @ph AND TRIM(p.bed_no) = @bed18
      AND LOWER(TRIM(p.status)) IN ('readytosale', 'polyhouse')
      AND (p.dispd_agst_psono IS NULL OR p.dispd_agst_psono = '')
      AND (p.tedit IS NULL OR p.tedit = '')
) x
WHERE x.rn <= (@want18 - @done18);

-- Preview (shown in the result tabs)
SELECT 'Bed-20 trays put back' AS step, COUNT(*) AS trays FROM tmp_fix04_back
UNION ALL
SELECT 'Bed-18 trays dispatched', COUNT(*) FROM tmp_fix04_send;

-- 1a. Plant details back to Readytosale
UPDATE krf_polyhouse_plant_details p
JOIN tmp_fix04_back t ON t.polyhouseplantid = p.polyhouseplantid
SET p.status = 'Readytosale',
    p.workingstatus = 'Polyhouse',
    p.movementremark = NULL,
    p.dispatchqty = NULL,
    p.dispatchby = NULL,
    p.dispatchat = NULL,
    p.dispd_agst_clientid = NULL,
    p.dispd_agst_stockorderno = NULL,
    p.dispd_agst_psono = NULL,
    p.move_at = NULL,
    p.updated_at = NOW(),
    p.updated_by = @fixby;

-- 1b. Readytosale stocks back to Readytosale
UPDATE krf_readytosale_stocks r
JOIN tmp_fix04_back t ON t.barcode = r.barcode AND r.dispd_agst_psono = @pso
SET r.status = 'Readytosale',
    r.dispatchqty = NULL,
    r.dispatchby = NULL,
    r.dispatchat = NULL,
    r.dispd_agst_clientid = NULL,
    r.dispd_agst_stockorderno = NULL,
    r.dispd_agst_psono = NULL,
    r.loaded_qty = NULL,
    r.loaded_at = NULL,
    r.loaded_by = NULL,
    r.updated_at = NOW();

-- 2a. Bed-18 plant details dispatched for KF-PS-01581
UPDATE krf_polyhouse_plant_details p
JOIN tmp_fix04_send t ON t.polyhouseplantid = p.polyhouseplantid
SET p.status = 'Final Dispatch',
    p.workingstatus = 'Final Dispatch',
    p.movementremark = CONCAT(IFNULL(@d_remark, CONCAT('Dispatched for ', @pso)), ' | Bed-18 fix 04'),
    p.dispatchqty = p.qtypertray,
    p.dispatchby = @d_by,
    p.dispatchat = @d_at,
    p.dispd_agst_clientid = @d_client,
    p.dispd_agst_stockorderno = @b18,
    p.dispd_agst_psono = @pso,
    p.move_at = @d_move,
    p.dispatchdate_internal = @d_date,
    p.updated_at = NOW(),
    p.updated_by = @fixby;

-- 2b. Bed-18 readytosale stocks dispatched
UPDATE krf_readytosale_stocks r
JOIN tmp_fix04_send t ON t.barcode = r.barcode
SET r.status = 'Dispatched',
    r.dispatchqty = t.qtypertray,
    r.dispatchby = @d_by,
    r.dispatchat = IFNULL(@r_disp_at, @d_at),
    r.dispd_agst_clientid = @d_client,
    r.dispd_agst_stockorderno = @b18,
    r.dispd_agst_psono = @pso,
    r.loaded_qty = t.qtypertray,
    r.loaded_at = IFNULL(@r_loaded_at, @d_at),
    r.loaded_by = IFNULL(@r_loaded_by, @d_by),
    r.updated_at = NOW()
WHERE r.stockorder_no = @b18
  AND (r.dispd_agst_psono IS NULL OR r.dispd_agst_psono = '');

-- 3. Tray movement history
SET @tx := CONCAT('FIX04-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'));

INSERT INTO krf_traymovement_history (
    transaction_no, projectid, psono, stockorder_no, productname, activity_type, barcode,
    from_polyhouse_id, from_bed_no, previous_status, current_status, live_plant_count,
    reason_for_movement, movement_date, movement_time, created_by, created_at)
SELECT @tx, 17, @pso, @b20, t.productname, 'PHYSICAL_VERIFICATION', t.barcode,
       @ph, @bed20, 'Final Dispatch', 'Readytosale', t.qtypertray,
       'Data fix 04: tray was auto-loaded by mistake for KF-PS-01581 (allocation was 9 trays from Bed-20); put back to Readytosale',
       CURDATE(), CURTIME(), @fixby, NOW()
FROM tmp_fix04_back t;

INSERT INTO krf_traymovement_history (
    transaction_no, projectid, psono, stockorder_no, productname, activity_type, barcode,
    from_polyhouse_id, from_bed_no, previous_status, current_status, live_plant_count,
    reason_for_movement, movement_date, movement_time, created_by, created_at)
SELECT @tx, 17, @pso, @b18, t.productname, 'INTERNAL_DISPATCH', t.barcode,
       @ph, @bed18, t.prev_status, 'Final Dispatch', t.qtypertray,
       'Data fix 04: dispatched for KF-PS-01581 from allocated Bed-18 (was wrongly taken from Bed-20)',
       CURDATE(), CURTIME(), @fixby, NOW()
FROM tmp_fix04_send t;

COMMIT;

-- Check: should show Bed-20 = 9 trays and Bed-18 = 23 trays dispatched
SELECT bed_no, stockorder_no, status, COUNT(*) AS trays, SUM(qtypertray) AS plants
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono = @pso AND (tedit IS NULL OR tedit = '')
GROUP BY bed_no, stockorder_no, status;

DROP TEMPORARY TABLE IF EXISTS tmp_fix04_back;
DROP TEMPORARY TABLE IF EXISTS tmp_fix04_send;
SET SQL_SAFE_UPDATES = @fx4_old_safe;
