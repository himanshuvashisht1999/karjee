-- =====================================================================
-- 02_restore_all_wrongly_auto_cancelled.sql       DB: karjeefarm
--
-- Restores ALL orders that "System Auto Cancel" cancelled by mistake:
--   cancelled by System Auto Cancel AND
--   (advance paid  OR  sales order made before the cancel + Emergency Sowing approved)
-- Same list as the check query. Same restore rules as 01 (see README_LIVE.md).
--
-- Upload the 3 fixed code files BEFORE running this.
-- Run in MySQL Workbench: Ctrl+Shift+Enter, no text selected.
-- This file ends with ROLLBACK (preview). Check the result tabs, then
-- change ROLLBACK to COMMIT and run again.
-- Safe to run twice: the 2nd run finds no orders and changes 0 rows.
-- Every changed row is copied first to the bk_autocancel_* tables.
-- =====================================================================

USE karjeefarm;
SET @old_safe_updates = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- utf8mb4 so the text can be joined with both latin1 and utf8mb4 columns
SET @by   = CONVERT('Auto-cancel restore' USING utf8mb4);
SET @note = CONVERT(CONCAT('restored after wrong auto cancel on ', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')) USING utf8mb4);

-- ---------------------------------------------------------------------
-- Orders to restore (fresh list every run)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS bk_autocancel_targets;
CREATE TABLE bk_autocancel_targets AS
SELECT p.psono, p.clientname, p.updated_at AS auto_cancelled_at,
       so.sono, IFNULL(pay.advance_paid, 0) AS advance_paid, p.emergencysowingapprovalat
FROM krf_provisional_sales_order p
LEFT JOIN (
    SELECT psono, MIN(sono) AS sono, MIN(created_at) AS created_at
    FROM krf_sales_order GROUP BY psono
) so ON so.psono = p.psono
LEFT JOIN (
    SELECT invoiceno, SUM(advanceamount) AS advance_paid
    FROM advance_payment_transactions
    WHERE (tedit IS NULL OR tedit = '') AND advanceamount > 0
    GROUP BY invoiceno
) pay ON pay.invoiceno = p.psono
WHERE p.status = 'Cancelled'
  AND p.updated_by = 'System Auto Cancel'
  AND (
        IFNULL(pay.advance_paid, 0) > 0
     OR (so.created_at < p.updated_at AND p.emergencysowingapprovalat IS NOT NULL)
  );

SELECT 'Orders to restore' AS chk, t.* FROM bk_autocancel_targets t ORDER BY t.auto_cancelled_at DESC;

-- ---------------------------------------------------------------------
-- Backup tables (created once, kept for undo)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bk_autocancel_pso        LIKE krf_provisional_sales_order;
CREATE TABLE IF NOT EXISTS bk_autocancel_pso_items  LIKE krf_provisional_sales_order_items;
CREATE TABLE IF NOT EXISTS bk_autocancel_so         LIKE krf_sales_order;
CREATE TABLE IF NOT EXISTS bk_autocancel_so_items   LIKE krf_sales_order_items;
CREATE TABLE IF NOT EXISTS bk_autocancel_consumed   LIKE krf_productionorder_consumed;
CREATE TABLE IF NOT EXISTS bk_autocancel_stockorder LIKE krf_production_stockorder;
CREATE TABLE IF NOT EXISTS bk_autocancel_sowsched   LIKE krf_polyhouse_sowingschedule;

START TRANSACTION;

-- ---------------------------------------------------------------------
-- 1. Back up exactly the rows the auto-cancel changed for these orders.
--    (These backup rows are also the list of rows restored below.)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO bk_autocancel_pso
SELECT * FROM krf_provisional_sales_order
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND status = 'Cancelled' AND updated_by = 'System Auto Cancel';

-- Items cancelled by the auto-cancel (not the ones removed earlier by Edit)
INSERT IGNORE INTO bk_autocancel_pso_items
SELECT * FROM krf_provisional_sales_order_items
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND tedit LIKE 'Auto Cancelled on % - 48h draft expired';

INSERT IGNORE INTO bk_autocancel_so
SELECT * FROM krf_sales_order
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND status = 'Cancelled' AND updated_by = 'System Auto Cancel';

-- quantity > 0: lines removed earlier by Edit have quantity 0
INSERT IGNORE INTO bk_autocancel_so_items
SELECT * FROM krf_sales_order_items
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND status = 'Cancelled' AND ammendedby = 'System Auto Cancel' AND quantity > 0;

-- consumed_qty > 0: rows cancelled earlier by Edit have consumed_qty 0
INSERT IGNORE INTO bk_autocancel_consumed
SELECT * FROM krf_productionorder_consumed
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND confirmstatus = 'cancelled' AND status = 'Cancelled'
  AND remark LIKE '%auto canceled' AND consumed_qty > 0;

-- Stock orders of the restored items, plus stock orders kept active after an
-- Edit removal because trays were already sown
INSERT IGNORE INTO bk_autocancel_stockorder
SELECT * FROM krf_production_stockorder
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND status = 'Cancelled' AND editedby = 'System Auto Cancel'
  AND (stockorder_no IN (SELECT i.stockorder_no FROM bk_autocancel_pso_items i
                         JOIN bk_autocancel_targets t ON t.psono = i.psono
                         WHERE i.stockorder_no <> '')
       OR editedremark LIKE '%kept active for open stock%');

INSERT IGNORE INTO bk_autocancel_sowsched
SELECT * FROM krf_polyhouse_sowingschedule
WHERE psono IN (SELECT psono FROM bk_autocancel_targets)
  AND status = 'removed' AND updated_by = 'System Auto Cancel'
  AND stockorder_no IN (SELECT s.stockorder_no FROM bk_autocancel_stockorder s
                        JOIN bk_autocancel_targets t ON t.psono = s.psono);

-- ---------------------------------------------------------------------
-- 2. Restore. Each UPDATE only touches backed-up rows of these orders that
--    are still cancelled, so a second run changes nothing.
-- ---------------------------------------------------------------------

-- 2a. Stock taken (consumed): status from dispatch / allocation data
UPDATE krf_productionorder_consumed
SET confirmstatus = 'Confirmed',
    status = CASE WHEN IFNULL(dispatchedqty, 0) > 0 THEN 'dispatched'
                  WHEN allocatedat IS NOT NULL      THEN 'allocated'
                  ELSE 'pending' END,
    remark = CONCAT(IFNULL(remark, ''), ' | ', @note),
    updated_at = NOW()
WHERE status = 'Cancelled'
  AND id IN (SELECT b.id FROM bk_autocancel_consumed b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2b. Production stock orders: 'Final Dispatch' only if plants were dispatched
UPDATE krf_production_stockorder so
SET so.status = 'Confirmed',
    so.workingstatus = IF(EXISTS (SELECT 1 FROM krf_productionorder_consumed c
                                  WHERE c.stockorderno = so.stockorder_no AND IFNULL(c.dispatchedqty, 0) > 0),
                          'Final Dispatch', NULL),
    so.editedremark = CONCAT(IFNULL(so.editedremark, ''), ' | ', @note),
    so.editedby = @by,
    so.editedon = CURDATE(),
    so.updated_at = NOW()
WHERE so.status = 'Cancelled'
  AND so.id IN (SELECT b.id FROM bk_autocancel_stockorder b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2c. Sowing schedule: from the stock order's sowingstatus (not changed by the auto-cancel)
UPDATE krf_polyhouse_sowingschedule w
SET w.status = CASE (SELECT s.sowingstatus FROM krf_production_stockorder s
                     WHERE s.stockorder_no = w.stockorder_no LIMIT 1)
                 WHEN 'done'  THEN 'done'
                 WHEN 'start' THEN 'inprogress'
                 ELSE 'pending' END,
    w.remarks = CONCAT(IFNULL(w.remarks, ''), ' | ', @note),
    w.updated_by = @by,
    w.updated_at = NOW()
WHERE w.status = 'removed'
  AND w.sowingschedulid IN (SELECT b.sowingschedulid FROM bk_autocancel_sowsched b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2d. Sales order items
UPDATE krf_sales_order_items si
SET si.status = CASE WHEN IFNULL(si.dispatchedqty, 0) > 0 THEN 'Dispatched'
                     WHEN EXISTS (SELECT 1 FROM krf_productionorder_consumed c
                                  WHERE c.psono = si.psono AND c.stockorderno = si.stockorder_no
                                    AND c.allocatedat IS NOT NULL AND c.confirmstatus = 'Confirmed') THEN 'Allocated'
                     ELSE 'Confirmed' END,
    si.remark = CONCAT(IFNULL(si.remark, ''), ' | ', @note),
    si.ammendedby = @by,
    si.updateamended = NOW()
WHERE si.status = 'Cancelled'
  AND si.id IN (SELECT b.id FROM bk_autocancel_so_items b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2e. Sales order header
UPDATE krf_sales_order s
SET s.status = CASE
        WHEN NOT EXISTS (SELECT 1 FROM krf_sales_order_items i
                         WHERE i.sono = s.sono AND LOWER(TRIM(COALESCE(i.status, ''))) NOT IN ('cancel', 'cancelled')
                           AND IFNULL(i.dispatchedqty, 0) < i.quantity)
             AND EXISTS (SELECT 1 FROM krf_sales_order_items i
                         WHERE i.sono = s.sono AND LOWER(TRIM(COALESCE(i.status, ''))) NOT IN ('cancel', 'cancelled'))
             THEN 'FullDispatch'
        WHEN EXISTS (SELECT 1 FROM krf_sales_order_items i
                     WHERE i.sono = s.sono AND LOWER(TRIM(COALESCE(i.status, ''))) NOT IN ('cancel', 'cancelled')
                       AND IFNULL(i.dispatchedqty, 0) > 0)
             THEN 'PartialDispatch'
        WHEN EXISTS (SELECT 1 FROM krf_productionorder_consumed c
                     WHERE c.psono = s.psono AND c.confirmstatus = 'Confirmed' AND c.allocatedat IS NOT NULL)
             THEN 'allocated'
        ELSE 'Pending' END,
    s.remarks = CONCAT(IFNULL(s.remarks, ''), '\n', @note),
    s.updated_by = @by,
    s.updated_at = NOW()
WHERE s.status = 'Cancelled'
  AND s.id IN (SELECT b.id FROM bk_autocancel_so b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2f. Provisional order items (clear tedit so they show again)
UPDATE krf_provisional_sales_order_items
SET status = 'Confirmed',
    tedit = NULL,
    remark = CONCAT(IFNULL(remark, ''), ' | ', @note),
    updatedat = CURDATE(),
    updatedby = @by
WHERE tedit LIKE 'Auto Cancelled on % - 48h draft expired'
  AND id IN (SELECT b.id FROM bk_autocancel_pso_items b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- 2g. Provisional order header
UPDATE krf_provisional_sales_order
SET status = 'Confirmed',
    remarks = CONCAT(IFNULL(remarks, ''), '\n', @note),
    updated_by = @by,
    updated_at = NOW()
WHERE status = 'Cancelled' AND updated_by = 'System Auto Cancel'
  AND id IN (SELECT b.id FROM bk_autocancel_pso b JOIN bk_autocancel_targets t ON t.psono = b.psono);

-- ---------------------------------------------------------------------
-- 3. Check before COMMIT
-- ---------------------------------------------------------------------
-- One row per order: new status and how many rows of each kind are active again
SELECT 'After' AS chk, t.psono, t.clientname,
       p.status AS order_status,
       (SELECT GROUP_CONCAT(DISTINCT s.status) FROM krf_sales_order s WHERE s.psono = t.psono) AS sales_order_status,
       (SELECT COUNT(*) FROM krf_provisional_sales_order_items i WHERE i.psono = t.psono AND (i.tedit IS NULL OR i.tedit = '')) AS active_items,
       (SELECT COUNT(*) FROM krf_productionorder_consumed c WHERE c.psono = t.psono AND c.confirmstatus = 'Confirmed') AS active_consumed,
       (SELECT COUNT(*) FROM krf_production_stockorder so WHERE so.psono = t.psono AND so.status = 'Confirmed') AS active_stock_orders,
       (SELECT COUNT(*) FROM krf_polyhouse_sowingschedule w WHERE w.psono = t.psono AND w.status IN ('pending', 'inprogress', 'done')) AS active_sowing_rows
FROM bk_autocancel_targets t
JOIN krf_provisional_sales_order p ON p.psono = t.psono
ORDER BY t.auto_cancelled_at DESC;

-- Orders restored but whose sales order is still Cancelled (it was cancelled by
-- something else, not the auto-cancel). Check these by hand.
SELECT 'WARNING: sales order still Cancelled' AS Warning, s.psono, s.sono, s.updated_by
FROM krf_sales_order s
JOIN bk_autocancel_targets t ON t.psono = s.psono
JOIN krf_provisional_sales_order p ON p.psono = s.psono
WHERE p.status = 'Confirmed' AND s.status = 'Cancelled';

-- Change to COMMIT when the result tabs look right
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe_updates;

-- UNDO after COMMIT: see the UNDO section of 01_restore_auto_cancelled_order.sql
-- (use "WHERE b.psono IN (SELECT psono FROM bk_autocancel_targets)" instead of
--  "WHERE b.psono = @psono", before running this file again).
