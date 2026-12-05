-- =====================================================================================
-- 02_backfill_consumed_sono.sql                 DB: karjeefarm (live)
--
-- Fills the blank krf_productionorder_consumed.sono with the order's Sales Order number,
-- for every consumed row whose provisional order (psono) has a row in krf_sales_order.
-- On 04-Dec-2026 that is about 2,086 rows (dispatched, pending, cancelled, ...).
--
-- Why they are blank: the consumed row is created when the provisional order is saved,
-- before any Sales Order exists. Creating the Sales Order never wrote sono back, and most
-- allocation / dispatch steps do not write it either. Fixed in code on 04-Dec-2026
-- (createSalesOrderFromProvisional + edit order now write it).
--
-- Only rows with sono NULL or '' are changed; a sono that is already set is never touched.
-- Cancelled rows are filled too (the number only records which order the row belonged to;
-- screens already match these rows by psono, so nothing new starts counting them).
-- No fixed ids. Safe to run twice (2nd run changes 0 rows).
-- Undo: bk_consumed_sono_backfill keeps id + old value of every changed row:
--   UPDATE krf_productionorder_consumed c JOIN bk_consumed_sono_backfill b ON b.id = c.id
--   SET c.sono = b.old_sono WHERE c.sono = b.new_sono;
--
-- Run 01_create_missing_sales_orders.sql FIRST, so the 9 repaired orders are filled as well.
--
-- HOW TO RUN (MySQL Workbench): no text selected, Ctrl+Shift+Enter.
-- The file ends with ROLLBACK (preview only). Check the result tabs, then change the
-- ROLLBACK at the bottom to COMMIT and run again to save.
-- =====================================================================================

USE karjeefarm;
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Backup table (CREATE TABLE commits by itself, so it stays outside the transaction)
CREATE TABLE IF NOT EXISTS bk_consumed_sono_backfill (
    id         INT NOT NULL,
    psono      VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NULL,
    old_sono   VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NULL,
    new_sono   VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL,
    filled_at  DATETIME NOT NULL,
    PRIMARY KEY (id)
);

START TRANSACTION;

-- Preview: how many rows will be filled, by consumed status
SELECT 'PREVIEW by status' AS step, IFNULL(c.status, '(null)') AS consumed_status, COUNT(*) AS rows_to_fill
FROM krf_productionorder_consumed c
JOIN krf_sales_order so ON so.psono = c.psono
WHERE (c.sono IS NULL OR c.sono = '')
  AND IFNULL(c.psono, '') != ''
  AND IFNULL(so.sono, '') != ''
GROUP BY c.status
ORDER BY rows_to_fill DESC;

-- Backup old values
INSERT IGNORE INTO bk_consumed_sono_backfill (id, psono, old_sono, new_sono, filled_at)
SELECT c.id, c.psono, c.sono, so.sono, NOW()
FROM krf_productionorder_consumed c
JOIN krf_sales_order so ON so.psono = c.psono
WHERE (c.sono IS NULL OR c.sono = '')
  AND IFNULL(c.psono, '') != ''
  AND IFNULL(so.sono, '') != '';

-- Fill
UPDATE krf_productionorder_consumed c
JOIN krf_sales_order so ON so.psono = c.psono
SET c.sono = so.sono
WHERE (c.sono IS NULL OR c.sono = '')
  AND IFNULL(c.psono, '') != ''
  AND IFNULL(so.sono, '') != '';

SELECT 'FILLED rows' AS step, ROW_COUNT() AS rows_changed;

-- Must return 0: rows of an order that has a Sales Order but still a blank sono
SELECT 'STILL BLANK (must be 0)' AS step, COUNT(*) AS n
FROM krf_productionorder_consumed c
JOIN krf_sales_order so ON so.psono = c.psono
WHERE (c.sono IS NULL OR c.sono = '') AND IFNULL(c.psono, '') != '' AND IFNULL(so.sono, '') != '';

-- Info only: rows whose sono does not match their order's Sales Order (left as they are)
SELECT 'INFO: sono differs from order (not changed)' AS step, COUNT(*) AS n
FROM krf_productionorder_consumed c
JOIN krf_sales_order so ON so.psono = c.psono
WHERE IFNULL(c.sono, '') != '' AND c.sono != so.sono;

-- Sample of filled rows
SELECT 'SAMPLE' AS step, c.id, c.psono, c.sono, c.stockorderno, c.status, c.confirmstatus
FROM krf_productionorder_consumed c
JOIN bk_consumed_sono_backfill b ON b.id = c.id AND b.new_sono = c.sono
ORDER BY c.id DESC
LIMIT 20;

-- Preview only. Change to COMMIT; to save.
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe_updates;
