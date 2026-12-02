-- =====================================================================
-- 01_restore_auto_cancelled_order.sql            DB: karjeefarm
--
-- Restores ONE provisional order that the 48-hour "Draft" auto-cancel
-- (System Auto Cancel) cancelled by mistake, although it was confirmed
-- (it had a sales order or an advance payment).
--
-- HOW TO RUN (MySQL Workbench):
--   1. Run once as it is. Look at the result tabs:
--        "Candidates" = all orders wrongly auto-cancelled (pick yours)
--   2. Put your order no in @psono below.
--   3. Run again (Ctrl+Shift+Enter, no text selected). Check the
--      "Guard" tab says OK and check the "After" tabs.
--      The file ends with ROLLBACK, so nothing is saved yet.
--   4. When the "After" tabs look right, change ROLLBACK at the end to
--      COMMIT and run once more.
--   Safe to run twice: the 2nd run finds no cancelled rows and changes 0.
--
-- WHAT IT CHANGES (only rows the auto-cancel touched for @psono):
--   krf_provisional_sales_order        Cancelled -> Confirmed
--   krf_provisional_sales_order_items  Cancelled -> Confirmed (tedit cleared)
--                                      items removed earlier by Edit stay removed
--   krf_sales_order                    Cancelled -> FullDispatch / PartialDispatch /
--                                      allocated / Pending (from dispatch data)
--   krf_sales_order_items              Cancelled -> Dispatched / Allocated / Confirmed
--   krf_productionorder_consumed       cancelled -> Confirmed, status from
--                                      dispatchedqty / allocatedat
--   krf_production_stockorder          Cancelled -> Confirmed, workingstatus =
--                                      'Final Dispatch' if dispatched, else NULL
--   krf_polyhouse_sowingschedule       removed -> done / inprogress / pending
--                                      (from the stock order's sowingstatus)
--
-- The old values of some columns were overwritten by the auto-cancel and
-- are not stored anywhere. They are rebuilt from the order's own data (rules
-- above). If you have a live backup from before the cancel, those values are
-- more exact; compare the "After" tabs with it.
--
-- Every changed row is copied first to a bk_autocancel_* table (undo at end).
-- =====================================================================

USE karjeefarm;
SET @old_safe_updates = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- >>>>>>>>>>>>>>>>>>>>>>>  PUT YOUR ORDER NO HERE  <<<<<<<<<<<<<<<<<<<<<<<
SET @psono = (SELECT psono FROM krf_provisional_sales_order WHERE psono = 'KF-PS-XXXXX' LIMIT 1);
-- >>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>><<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<
-- (@psono is read from the table so it has the column's collation; the
--  tables mix latin1 and utf8mb4 and a plain text variable can fail with
--  "Illegal mix of collations".)

-- utf8mb4 so the text can be joined with both latin1 and utf8mb4 columns
SET @by   = CONVERT('Auto-cancel restore' USING utf8mb4);
SET @note = CONVERT(CONCAT('restored after wrong auto cancel on ', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')) USING utf8mb4);

-- ---------------------------------------------------------------------
-- Candidates (last 7 days): orders cancelled by System Auto Cancel that
-- have a sales order or an advance payment. Paid orders first.
-- (Older orders whose sales order was bulk-created later are left out.)
-- ---------------------------------------------------------------------
SELECT p.psono, p.clientname, p.created_at, p.updated_at AS auto_cancelled_at,
       p.emergencysowingapprovalat,
       (SELECT GROUP_CONCAT(DISTINCT s.sono) FROM krf_sales_order s WHERE s.psono = p.psono) AS sono,
       (SELECT IFNULL(SUM(a.advanceamount), 0) FROM advance_payment_transactions a
         WHERE a.invoiceno = p.psono AND (a.tedit IS NULL OR a.tedit = '') AND a.advanceamount > 0) AS advance_paid
FROM krf_provisional_sales_order p
WHERE p.status = 'Cancelled'
  AND p.updated_by = 'System Auto Cancel'
  AND (EXISTS (SELECT 1 FROM krf_sales_order s WHERE s.psono = p.psono)
       OR EXISTS (SELECT 1 FROM advance_payment_transactions a
                  WHERE a.invoiceno = p.psono AND (a.tedit IS NULL OR a.tedit = '') AND a.advanceamount > 0))
  AND p.updated_at >= NOW() - INTERVAL 7 DAY
ORDER BY advance_paid > 0 DESC, p.updated_at DESC;

-- ---------------------------------------------------------------------
-- Guard: only continue for an auto-cancelled order with a sales order
-- or advance payment. Every UPDATE below has "AND @ok = 1".
-- ---------------------------------------------------------------------
SET @ok = (
    SELECT COUNT(*) FROM krf_provisional_sales_order p
    WHERE p.psono = @psono
      AND p.status = 'Cancelled'
      AND p.updated_by = 'System Auto Cancel'
      AND (EXISTS (SELECT 1 FROM krf_sales_order s WHERE s.psono = p.psono)
           OR EXISTS (SELECT 1 FROM advance_payment_transactions a
                      WHERE a.invoiceno = p.psono AND (a.tedit IS NULL OR a.tedit = '') AND a.advanceamount > 0))
);
SELECT @psono AS psono,
       IF(@ok = 1, 'OK - this order will be restored',
          'STOP - order not found, not cancelled by System Auto Cancel, or has no sales order / payment. Nothing will change.') AS Guard;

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
-- 1. Back up exactly the rows the auto-cancel changed for this order.
--    (These backup rows are also the list of rows restored below.)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO bk_autocancel_pso
SELECT * FROM krf_provisional_sales_order
WHERE @ok = 1 AND psono = @psono AND status = 'Cancelled' AND updated_by = 'System Auto Cancel';

-- Items cancelled by the auto-cancel (not the ones removed earlier by Edit)
INSERT IGNORE INTO bk_autocancel_pso_items
SELECT * FROM krf_provisional_sales_order_items
WHERE @ok = 1 AND psono = @psono AND tedit LIKE 'Auto Cancelled on % - 48h draft expired';

INSERT IGNORE INTO bk_autocancel_so
SELECT * FROM krf_sales_order
WHERE @ok = 1 AND psono = @psono AND status = 'Cancelled' AND updated_by = 'System Auto Cancel';

-- quantity > 0: lines removed earlier by Edit have quantity 0
INSERT IGNORE INTO bk_autocancel_so_items
SELECT * FROM krf_sales_order_items
WHERE @ok = 1 AND psono = @psono AND status = 'Cancelled' AND ammendedby = 'System Auto Cancel' AND quantity > 0;

-- consumed_qty > 0: rows cancelled earlier by Edit have consumed_qty 0
INSERT IGNORE INTO bk_autocancel_consumed
SELECT * FROM krf_productionorder_consumed
WHERE @ok = 1 AND psono = @psono AND confirmstatus = 'cancelled' AND status = 'Cancelled'
  AND remark LIKE '%auto canceled' AND consumed_qty > 0;

-- Stock orders of the restored items, plus stock orders kept active after an
-- Edit removal because trays were already sown
INSERT IGNORE INTO bk_autocancel_stockorder
SELECT * FROM krf_production_stockorder
WHERE @ok = 1 AND psono = @psono AND status = 'Cancelled' AND editedby = 'System Auto Cancel'
  AND (stockorder_no IN (SELECT stockorder_no FROM bk_autocancel_pso_items WHERE psono = @psono AND stockorder_no <> '')
       OR editedremark LIKE '%kept active for open stock%');

INSERT IGNORE INTO bk_autocancel_sowsched
SELECT * FROM krf_polyhouse_sowingschedule
WHERE @ok = 1 AND psono = @psono AND status = 'removed' AND updated_by = 'System Auto Cancel'
  AND stockorder_no IN (SELECT stockorder_no FROM bk_autocancel_stockorder WHERE psono = @psono);

-- Preview of what will be restored
SELECT 'pso header' AS tbl, COUNT(*) AS rows_to_restore FROM bk_autocancel_pso       WHERE psono = @psono AND status = 'Cancelled'
UNION ALL SELECT 'pso items',   COUNT(*) FROM bk_autocancel_pso_items  WHERE psono = @psono AND tedit LIKE 'Auto Cancelled on %'
UNION ALL SELECT 'sales order', COUNT(*) FROM bk_autocancel_so         WHERE psono = @psono AND status = 'Cancelled'
UNION ALL SELECT 'so items',    COUNT(*) FROM bk_autocancel_so_items   WHERE psono = @psono AND status = 'Cancelled'
UNION ALL SELECT 'consumed',    COUNT(*) FROM bk_autocancel_consumed   WHERE psono = @psono AND status = 'Cancelled'
UNION ALL SELECT 'stock order', COUNT(*) FROM bk_autocancel_stockorder WHERE psono = @psono AND status = 'Cancelled'
UNION ALL SELECT 'sowing sched',COUNT(*) FROM bk_autocancel_sowsched   WHERE psono = @psono AND status = 'removed';

-- ---------------------------------------------------------------------
-- 2. Restore. Each UPDATE only touches backed-up rows that are still
--    cancelled, so a second run changes nothing.
-- ---------------------------------------------------------------------

-- 2a. Stock taken (consumed): status from dispatch / allocation data
UPDATE krf_productionorder_consumed
SET confirmstatus = 'Confirmed',
    status = CASE WHEN IFNULL(dispatchedqty, 0) > 0 THEN 'dispatched'
                  WHEN allocatedat IS NOT NULL      THEN 'allocated'
                  ELSE 'pending' END,
    remark = CONCAT(IFNULL(remark, ''), ' | ', @note),
    updated_at = NOW()
WHERE @ok = 1 AND status = 'Cancelled'
  AND id IN (SELECT id FROM bk_autocancel_consumed WHERE psono = @psono);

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
WHERE @ok = 1 AND so.status = 'Cancelled'
  AND so.id IN (SELECT id FROM bk_autocancel_stockorder WHERE psono = @psono);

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
WHERE @ok = 1 AND w.status = 'removed'
  AND w.sowingschedulid IN (SELECT sowingschedulid FROM bk_autocancel_sowsched WHERE psono = @psono);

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
WHERE @ok = 1 AND si.status = 'Cancelled'
  AND si.id IN (SELECT id FROM bk_autocancel_so_items WHERE psono = @psono);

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
WHERE @ok = 1 AND s.status = 'Cancelled'
  AND s.id IN (SELECT id FROM bk_autocancel_so WHERE psono = @psono);

-- 2f. Provisional order items (clear tedit so they show again)
UPDATE krf_provisional_sales_order_items
SET status = 'Confirmed',
    tedit = NULL,
    remark = CONCAT(IFNULL(remark, ''), ' | ', @note),
    updatedat = CURDATE(),
    updatedby = @by
WHERE @ok = 1 AND tedit LIKE 'Auto Cancelled on % - 48h draft expired'
  AND id IN (SELECT id FROM bk_autocancel_pso_items WHERE psono = @psono);

-- 2g. Provisional order header
UPDATE krf_provisional_sales_order
SET status = 'Confirmed',
    remarks = CONCAT(IFNULL(remarks, ''), '\n', @note),
    updated_by = @by,
    updated_at = NOW()
WHERE @ok = 1 AND status = 'Cancelled' AND updated_by = 'System Auto Cancel'
  AND id IN (SELECT id FROM bk_autocancel_pso WHERE psono = @psono);

-- ---------------------------------------------------------------------
-- 3. After: check these tabs before changing ROLLBACK to COMMIT
-- ---------------------------------------------------------------------
SELECT 'After: order' AS chk, psono, status, updated_by, updated_at FROM krf_provisional_sales_order WHERE psono = @psono;
SELECT 'After: order items' AS chk, id, product_name, quantity, status, tedit, stockorder_no FROM krf_provisional_sales_order_items WHERE psono = @psono ORDER BY id;
SELECT 'After: sales order' AS chk, sono, status, grand_total FROM krf_sales_order WHERE psono = @psono;
SELECT 'After: SO items' AS chk, id, product_name, quantity, dispatchedqty, status, stockorder_no FROM krf_sales_order_items WHERE psono = @psono ORDER BY id;
SELECT 'After: consumed' AS chk, id, stockorderno, product_name, consumed_qty, dispatchedqty, confirmstatus, status FROM krf_productionorder_consumed WHERE psono = @psono ORDER BY id;
SELECT 'After: stock orders' AS chk, stockorder_no, product_Name, quantity, status, workingstatus, sowingstatus FROM krf_production_stockorder WHERE psono = @psono;
SELECT 'After: sowing schedule' AS chk, sowingschedulid, stockorder_no, roottype, sowing_date, sowingqty, status FROM krf_polyhouse_sowingschedule WHERE psono = @psono ORDER BY sowingschedulid;

-- Warning: order is Confirmed again but its sales order is still Cancelled
-- (it was cancelled by something else, not the auto-cancel). Fix that by hand.
SELECT 'WARNING: sales order still Cancelled - it was not cancelled by System Auto Cancel' AS Warning, s.sono, s.updated_by
FROM krf_sales_order s
JOIN krf_provisional_sales_order p ON p.psono = s.psono
WHERE s.psono = @psono AND p.status = 'Confirmed' AND s.status = 'Cancelled';

-- Change to COMMIT when the "After" tabs look right
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe_updates;

-- =====================================================================
-- UNDO (only if needed after COMMIT): put the backed-up values back.
-- Set @psono first, then run these lines.
-- ---------------------------------------------------------------------
-- UPDATE krf_provisional_sales_order t JOIN bk_autocancel_pso b ON b.id = t.id
--    SET t.status = b.status, t.remarks = b.remarks, t.updated_by = b.updated_by, t.updated_at = b.updated_at WHERE b.psono = @psono;
-- UPDATE krf_provisional_sales_order_items t JOIN bk_autocancel_pso_items b ON b.id = t.id
--    SET t.status = b.status, t.tedit = b.tedit, t.remark = b.remark, t.updatedat = b.updatedat, t.updatedby = b.updatedby WHERE b.psono = @psono;
-- UPDATE krf_sales_order t JOIN bk_autocancel_so b ON b.id = t.id
--    SET t.status = b.status, t.remarks = b.remarks, t.updated_by = b.updated_by, t.updated_at = b.updated_at WHERE b.psono = @psono;
-- UPDATE krf_sales_order_items t JOIN bk_autocancel_so_items b ON b.id = t.id
--    SET t.status = b.status, t.remark = b.remark, t.ammendedby = b.ammendedby, t.updateamended = b.updateamended WHERE b.psono = @psono;
-- UPDATE krf_productionorder_consumed t JOIN bk_autocancel_consumed b ON b.id = t.id
--    SET t.status = b.status, t.confirmstatus = b.confirmstatus, t.remark = b.remark WHERE b.psono = @psono;
-- UPDATE krf_production_stockorder t JOIN bk_autocancel_stockorder b ON b.id = t.id
--    SET t.status = b.status, t.workingstatus = b.workingstatus, t.editedremark = b.editedremark, t.editedby = b.editedby, t.editedon = b.editedon WHERE b.psono = @psono;
-- UPDATE krf_polyhouse_sowingschedule t JOIN bk_autocancel_sowsched b ON b.sowingschedulid = t.sowingschedulid
--    SET t.status = b.status, t.remarks = b.remarks, t.updated_by = b.updated_by WHERE b.psono = @psono;
-- =====================================================================
