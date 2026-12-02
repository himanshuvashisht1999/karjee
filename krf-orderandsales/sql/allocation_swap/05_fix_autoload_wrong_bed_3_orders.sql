-- =====================================================================
-- 05  Fix trays wrongly auto-loaded at billing (wrong batch / bed)
-- DB: karjeefarm
--
--   KF-PS-01566  Inv KF/26-27/659  allocated RSO-090800   PH3 Bed-28 12 trays
--                                  got       RSO-34618    PH2 Bed-28 12 trays
--   KF-PS-01655  Inv KF/26-27/674  allocated RSO-PH3GRFB1 PH3 Bed-1   5 trays
--                                  got       RSO-5216545  PH2 Bed-16  5 trays
--   KF-PS-01199  Inv KF/26-27/9    allocated RSO-46616    PH14 Bed-9  2 trays
--                                  got       RSO-46616    PH14 Bed-9  4 trays
--                                          + RSO-KFP2535  PH14 Bed-18 2 trays
--
-- What it does:
--   A. Wrong trays: keep only the allocated count, rest back to Readytosale.
--   B. Allocated bed: dispatch the missing trays for the order
--      (Readytosale first, then Clip Stick Removal), same date / user /
--      client as the original dispatch.
--   C. One tray movement history row per changed tray.
--
-- No ids hard-coded. Safe to run again (2nd run changes 0 rows).
-- No window functions: works on MySQL 5.7 / 8 and MariaDB.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

SET NAMES utf8mb4;
-- Workbench "safe update mode" blocks UPDATE ... JOIN; turn it off for this script only
SET @fx5_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
SET @fixby := 'DataFix-05';

-- ---------- Plan ----------
DROP TEMPORARY TABLE IF EXISTS fx5_back;
CREATE TEMPORARY TABLE fx5_back (
    psono VARCHAR(50), batch VARCHAR(100), ph INT, bed VARCHAR(50), keep_trays INT
);
INSERT INTO fx5_back VALUES
 ('KF-PS-01566', 'RSO-34618',   2,  'Bed-28', 0),
 ('KF-PS-01655', 'RSO-5216545', 2,  'Bed-16', 0),
 ('KF-PS-01199', 'RSO-46616',   14, 'Bed-9',  2),
 ('KF-PS-01199', 'RSO-KFP2535', 14, 'Bed-18', 0);

DROP TEMPORARY TABLE IF EXISTS fx5_send;
CREATE TEMPORARY TABLE fx5_send (
    psono VARCHAR(50), batch VARCHAR(100), ph INT, bed VARCHAR(50), want_trays INT, done_trays INT DEFAULT 0
);
INSERT INTO fx5_send (psono, batch, ph, bed, want_trays) VALUES
 ('KF-PS-01566', 'RSO-090800',   3, 'Bed-28', 12),
 ('KF-PS-01655', 'RSO-PH3GRFB1', 3, 'Bed-1',  5);

-- ---------- Original dispatch details per order (taken BEFORE any change) ----------
DROP TEMPORARY TABLE IF EXISTS fx5_info;
CREATE TEMPORARY TABLE fx5_info AS
SELECT p.dispd_agst_psono AS psono,
       MIN(p.dispatchby) AS d_by, MIN(p.dispatchat) AS d_at, MIN(p.dispd_agst_clientid) AS d_client,
       MIN(p.move_at) AS d_move, MIN(p.dispatchdate_internal) AS d_date, MIN(p.movementremark) AS d_remark
FROM krf_polyhouse_plant_details p
WHERE p.dispd_agst_psono IN ('KF-PS-01566', 'KF-PS-01655', 'KF-PS-01199')
  AND p.status = 'Final Dispatch' AND (p.tedit IS NULL OR p.tedit = '')
GROUP BY p.dispd_agst_psono;

-- (lists are built first, outside the transaction, so no rows stay locked while users work)

-- ---------- A. Trays to put back (beyond keep_trays, highest tray ids go back) ----------
-- all dispatched trays of the order on these batch / beds (small list)
DROP TEMPORARY TABLE IF EXISTS fx5_disp;
CREATE TEMPORARY TABLE fx5_disp AS
SELECT p.polyhouseplantid, p.barcode, p.qtypertray, p.productname, p.status AS prev_status,
       b.psono, b.batch, b.ph, b.bed, b.keep_trays
FROM krf_polyhouse_plant_details p
JOIN fx5_back b
  ON p.dispd_agst_psono = b.psono AND p.stockorder_no = b.batch
 AND p.polyhouseid = b.ph AND TRIM(p.bed_no) = b.bed
WHERE p.dispd_agst_psono IN ('KF-PS-01566', 'KF-PS-01655', 'KF-PS-01199')
  AND p.status IN ('Final Dispatch', 'Dispatched', 'Loaded', 'ReadyToDispatch')
  AND (p.tedit IS NULL OR p.tedit = '');

DROP TEMPORARY TABLE IF EXISTS fx5_disp2;
CREATE TEMPORARY TABLE fx5_disp2 AS SELECT * FROM fx5_disp;

-- keep the lowest keep_trays tray ids, the rest go back
DROP TEMPORARY TABLE IF EXISTS fx5_back_trays;
CREATE TEMPORARY TABLE fx5_back_trays AS
SELECT d.*
FROM fx5_disp d
WHERE (SELECT COUNT(*) FROM fx5_disp2 e
        WHERE e.psono = d.psono AND e.batch = d.batch AND e.ph = d.ph AND e.bed = d.bed
          AND e.polyhouseplantid < d.polyhouseplantid) >= d.keep_trays;

-- ---------- B. Trays to dispatch from the allocated bed ----------
DROP TEMPORARY TABLE IF EXISTS fx5_done;
CREATE TEMPORARY TABLE fx5_done AS
SELECT p.dispd_agst_psono AS psono, p.stockorder_no AS batch, p.polyhouseid AS ph, TRIM(p.bed_no) AS bed, COUNT(*) AS n
FROM krf_polyhouse_plant_details p
WHERE p.dispd_agst_psono IN ('KF-PS-01566', 'KF-PS-01655', 'KF-PS-01199')
  AND p.status IN ('Final Dispatch', 'Dispatched', 'Loaded', 'ReadyToDispatch')
  AND (p.tedit IS NULL OR p.tedit = '')
GROUP BY p.dispd_agst_psono, p.stockorder_no, p.polyhouseid, TRIM(p.bed_no);

UPDATE fx5_send s
JOIN fx5_done d ON d.psono = s.psono AND d.batch = s.batch AND d.ph = s.ph AND d.bed = s.bed
SET s.done_trays = d.n;

-- free trays on the bed, ranked: Readytosale first, then by tray id
DROP TEMPORARY TABLE IF EXISTS fx5_free;
CREATE TEMPORARY TABLE fx5_free AS
SELECT p.polyhouseplantid, p.barcode, p.qtypertray, p.productname, p.status AS prev_status,
       s.psono, s.batch, s.ph, s.bed, (s.want_trays - s.done_trays) AS need,
       CASE WHEN LOWER(TRIM(p.status)) IN ('readytosale', 'polyhouse') THEN 1 ELSE 2 END AS pri
FROM krf_polyhouse_plant_details p
JOIN fx5_send s
  ON p.stockorder_no = s.batch AND p.polyhouseid = s.ph AND TRIM(p.bed_no) = s.bed
WHERE LOWER(TRIM(p.status)) IN ('readytosale', 'polyhouse', 'clip stick removal')
  AND (p.dispd_agst_psono IS NULL OR p.dispd_agst_psono = '')
  AND (p.tedit IS NULL OR p.tedit = '')
  AND s.want_trays > s.done_trays;

DROP TEMPORARY TABLE IF EXISTS fx5_free2;
CREATE TEMPORARY TABLE fx5_free2 AS SELECT * FROM fx5_free;

DROP TEMPORARY TABLE IF EXISTS fx5_send_trays;
CREATE TEMPORARY TABLE fx5_send_trays AS
SELECT f.*
FROM fx5_free f
WHERE (SELECT COUNT(*) FROM fx5_free2 g
        WHERE g.psono = f.psono AND g.batch = f.batch AND g.ph = f.ph AND g.bed = f.bed
          AND (g.pri < f.pri OR (g.pri = f.pri AND g.polyhouseplantid < f.polyhouseplantid))) < f.need;

-- Preview (shown in a result tab)
SELECT 'A put back' AS step, psono, batch, bed, COUNT(*) AS trays FROM fx5_back_trays GROUP BY psono, batch, bed
UNION ALL
SELECT 'B dispatch', psono, batch, bed, COUNT(*) FROM fx5_send_trays GROUP BY psono, batch, bed;

START TRANSACTION;

-- A1. plant details back to Readytosale
UPDATE krf_polyhouse_plant_details p
JOIN fx5_back_trays t ON t.polyhouseplantid = p.polyhouseplantid
SET p.status = 'Readytosale', p.workingstatus = 'Polyhouse', p.movementremark = NULL,
    p.dispatchqty = NULL, p.dispatchby = NULL, p.dispatchat = NULL,
    p.dispd_agst_clientid = NULL, p.dispd_agst_stockorderno = NULL, p.dispd_agst_psono = NULL,
    p.move_at = NULL, p.updated_at = NOW(), p.updated_by = @fixby;

-- A2. readytosale stocks back to Readytosale
UPDATE krf_readytosale_stocks r
JOIN fx5_back_trays t ON t.barcode = r.barcode AND r.dispd_agst_psono = t.psono
SET r.status = 'Readytosale', r.dispatchqty = NULL, r.dispatchby = NULL, r.dispatchat = NULL,
    r.dispd_agst_clientid = NULL, r.dispd_agst_stockorderno = NULL, r.dispd_agst_psono = NULL,
    r.loaded_qty = NULL, r.loaded_at = NULL, r.loaded_by = NULL, r.updated_at = NOW();

-- B1. plant details dispatched for the order
UPDATE krf_polyhouse_plant_details p
JOIN fx5_send_trays t ON t.polyhouseplantid = p.polyhouseplantid
JOIN fx5_info i ON i.psono = t.psono
SET p.status = 'Final Dispatch', p.workingstatus = 'Final Dispatch',
    p.movementremark = CONCAT(IFNULL(i.d_remark, CONCAT('Dispatched for ', t.psono)), ' | bed fix 05'),
    p.dispatchqty = p.qtypertray, p.dispatchby = i.d_by, p.dispatchat = i.d_at,
    p.dispd_agst_clientid = i.d_client, p.dispd_agst_stockorderno = t.batch, p.dispd_agst_psono = t.psono,
    p.move_at = i.d_move, p.dispatchdate_internal = i.d_date,
    p.updated_at = NOW(), p.updated_by = @fixby;

-- B2. readytosale stocks dispatched
UPDATE krf_readytosale_stocks r
JOIN fx5_send_trays t ON t.barcode = r.barcode
JOIN fx5_info i ON i.psono = t.psono
SET r.status = 'Dispatched', r.dispatchqty = t.qtypertray, r.dispatchby = i.d_by, r.dispatchat = i.d_at,
    r.dispd_agst_clientid = i.d_client, r.dispd_agst_stockorderno = t.batch, r.dispd_agst_psono = t.psono,
    r.loaded_qty = t.qtypertray, r.loaded_at = i.d_at, r.loaded_by = i.d_by, r.updated_at = NOW()
WHERE r.stockorder_no = t.batch
  AND (r.dispd_agst_psono IS NULL OR r.dispd_agst_psono = '');

-- C. tray movement history
SET @tx := CONCAT('FIX05-', DATE_FORMAT(NOW(), '%Y%m%d%H%i%s'));

INSERT INTO krf_traymovement_history (
    transaction_no, projectid, psono, stockorder_no, productname, activity_type, barcode,
    from_polyhouse_id, from_bed_no, previous_status, current_status, live_plant_count,
    reason_for_movement, movement_date, movement_time, created_by, created_at)
SELECT @tx, 17, t.psono, t.batch, t.productname, 'PHYSICAL_VERIFICATION', t.barcode,
       t.ph, t.bed, t.prev_status, 'Readytosale', t.qtypertray,
       CONCAT('Data fix 05: tray was auto-loaded by mistake for ', t.psono, ' (not in its allocation); put back to Readytosale'),
       CURDATE(), CURTIME(), @fixby, NOW()
FROM fx5_back_trays t;

INSERT INTO krf_traymovement_history (
    transaction_no, projectid, psono, stockorder_no, productname, activity_type, barcode,
    from_polyhouse_id, from_bed_no, previous_status, current_status, live_plant_count,
    reason_for_movement, movement_date, movement_time, created_by, created_at)
SELECT @tx, 17, t.psono, t.batch, t.productname, 'INTERNAL_DISPATCH', t.barcode,
       t.ph, t.bed, t.prev_status, 'Final Dispatch', t.qtypertray,
       CONCAT('Data fix 05: dispatched for ', t.psono, ' from its allocated bed (was wrongly taken from another bed)'),
       CURDATE(), CURTIME(), @fixby, NOW()
FROM fx5_send_trays t;

COMMIT;

-- Check: dispatched trays per order / batch / bed after the fix
-- Expected: 01566 RSO-090800 Bed-28 = 12 | 01655 RSO-PH3GRFB1 Bed-1 = 5
--           01199 RSO-46616 Bed-9 = 2, RSO-KFP6318 Bed-6 = 1
SELECT dispd_agst_psono AS psono, stockorder_no, polyhouseid, bed_no, status, COUNT(*) AS trays
FROM krf_polyhouse_plant_details
WHERE dispd_agst_psono IN ('KF-PS-01566', 'KF-PS-01655', 'KF-PS-01199') AND (tedit IS NULL OR tedit = '')
GROUP BY dispd_agst_psono, stockorder_no, polyhouseid, bed_no, status
ORDER BY dispd_agst_psono, stockorder_no;

DROP TEMPORARY TABLE IF EXISTS fx5_back, fx5_send, fx5_info, fx5_disp, fx5_disp2, fx5_back_trays, fx5_done, fx5_free, fx5_free2, fx5_send_trays;
SET SQL_SAFE_UPDATES = @fx5_old_safe;
