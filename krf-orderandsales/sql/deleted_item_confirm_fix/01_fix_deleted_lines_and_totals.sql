-- =====================================================================================
-- 01_fix_deleted_lines_and_totals.sql            DB: karjeefarm (live)
--
-- Repairs orders hit by the "deleted product comes back" bug (fixed in code 12-Dec-2026):
-- a line deleted from a provisional order stays in krf_provisional_sales_order_items with
-- tedit filled and status 'cancelled' (amount kept, so Order Undo can bring it back). When the
-- order was confirmed, createSalesOrderFromProvisional():
--   * copied that line into krf_sales_order_items too,
--   * added its amount to krf_sales_order.total_amount / grand_total (Subtotal on the Sales Order PDF),
--   * set the deleted provisional line back to 'Confirmed',
--   * set its production stock order back to 'Confirmed'.
--
-- This script:
--   1. Deleted provisional lines (tedit filled) shown 'Confirmed'  -> 'cancelled' again.
--   2. Sales order header totals that include cancelled lines      -> sum of the live lines only.
--      Only orders: not dispatch-invoiced (dinvoiceno empty), not Cancelled, with a cancelled line that
--      has an amount, and whose total is exactly the sum of ALL lines (the bug's own signature).
--      Line amounts are NOT changed.
--   3. Production stock orders used only by deleted lines but 'Confirmed' -> LISTED ONLY (not changed):
--      check them (sowing may have started) and set them back on the screens if they are not needed.
--
-- On the local copy of 07-Dec-2026: 1 = 21 lines (16 orders), 2 = 683 orders (Rs 2,01,90,272.70 too much),
-- 3 = 121 production orders to check.
--
-- No fixed ids. Safe to run twice (2nd run changes 0 rows).
-- Undo info: bk_dlfix_prov_items (id, old status), bk_dlfix_so_totals (sono, old totals).
--
-- HOW TO RUN (MySQL Workbench): no text selected, Ctrl+Shift+Enter.
-- The file ends with ROLLBACK (preview only). Check the result tabs, then change the
-- ROLLBACK at the bottom to COMMIT and run again to save.
-- =====================================================================================

USE karjeefarm;
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Backup tables (CREATE TABLE commits by itself, so it stays outside the transaction)
CREATE TABLE IF NOT EXISTS bk_dlfix_prov_items (
    id          INT          NOT NULL,
    psono       VARCHAR(100) NULL,
    old_status  VARCHAR(45)  NULL,
    fixed_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bk_dlfix_so_totals (
    sono             VARCHAR(100)  NOT NULL,
    psono            VARCHAR(100)  NULL,
    old_total_amount DECIMAL(12,2) NULL,
    old_tax_amount   DECIMAL(12,2) NULL,
    old_grand_total  DECIMAL(12,2) NULL,
    new_total        DECIMAL(12,2) NULL,
    fixed_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (sono)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

-- ---------- 1. deleted provisional lines back to cancelled ----------
INSERT IGNORE INTO bk_dlfix_prov_items (id, psono, old_status)
SELECT i.id, i.psono, i.status
FROM krf_provisional_sales_order_items i
WHERE i.tedit IS NOT NULL AND i.tedit <> '' AND i.status = 'Confirmed';

SELECT '1. PREVIEW deleted lines shown Confirmed' AS step, i.id, i.psono, i.product_name, i.quantity, i.amount, i.status, i.tedit
FROM krf_provisional_sales_order_items i
WHERE i.tedit IS NOT NULL AND i.tedit <> '' AND i.status = 'Confirmed'
ORDER BY i.psono, i.id;

UPDATE krf_provisional_sales_order_items
SET status = 'cancelled',
    remark = CONCAT(IFNULL(remark, ''), ' | Status set back to cancelled (deleted line, confirm bug fix 12-Dec-2026)')
WHERE tedit IS NOT NULL AND tedit <> '' AND status = 'Confirmed';

-- ---------- 2. sales order totals without cancelled lines ----------
DROP TEMPORARY TABLE IF EXISTS tmp_dlfix_so;
CREATE TEMPORARY TABLE tmp_dlfix_so AS
SELECT so.sono, so.psono, so.total_amount, so.tax_amount, so.grand_total, ROUND(x.live, 2) AS new_total
FROM krf_sales_order so
JOIN (SELECT sono,
             SUM(IFNULL(amount, 0)) AS alls,
             SUM(IF(LOWER(TRIM(IFNULL(status, ''))) IN ('cancel', 'cancelled'), 0, IFNULL(amount, 0))) AS live,
             SUM(LOWER(TRIM(IFNULL(status, ''))) IN ('cancel', 'cancelled') AND IFNULL(amount, 0) > 0) AS cx
      FROM krf_sales_order_items GROUP BY sono) x ON x.sono = so.sono
WHERE (so.dinvoiceno IS NULL OR so.dinvoiceno = '')
  AND IFNULL(so.status, '') <> 'Cancelled'
  AND x.cx > 0
  AND ABS(IFNULL(so.grand_total, 0) - x.alls) < 0.5
  AND ABS(IFNULL(so.total_amount, 0) - x.alls) < 0.5
  AND ABS(x.alls - x.live) >= 0.5;

SELECT '2. PREVIEW sales order totals' AS step, COUNT(*) AS orders, SUM(grand_total - new_total) AS total_too_much FROM tmp_dlfix_so;
SELECT '2. PREVIEW per order' AS step, t.sono, t.psono, t.grand_total AS old_grand_total, t.new_total FROM tmp_dlfix_so t ORDER BY t.sono;

INSERT IGNORE INTO bk_dlfix_so_totals (sono, psono, old_total_amount, old_tax_amount, old_grand_total, new_total)
SELECT sono, psono, total_amount, tax_amount, grand_total, new_total FROM tmp_dlfix_so;

UPDATE krf_sales_order so
JOIN tmp_dlfix_so t ON t.sono = so.sono
SET so.total_amount = t.new_total, so.tax_amount = 0, so.grand_total = t.new_total;

-- ---------- 3. production orders to check (not changed) ----------
SELECT '3. CHECK production orders of deleted lines now Confirmed' AS step,
       s.stockorder_no, s.psono, s.product_name, s.quantity, s.status, s.workingstatus, s.sowingstatus
FROM krf_production_stockorder s
WHERE s.status = 'Confirmed'
  AND EXISTS (SELECT 1 FROM krf_provisional_sales_order_items c
              WHERE c.psono = s.psono AND c.stockorder_no = s.stockorder_no AND c.tedit IS NOT NULL AND c.tedit <> '')
  AND NOT EXISTS (SELECT 1 FROM krf_provisional_sales_order_items l
                  WHERE l.psono = s.psono AND l.stockorder_no = s.stockorder_no AND (l.tedit IS NULL OR l.tedit = '')
                    AND LOWER(TRIM(IFNULL(l.status, ''))) NOT IN ('cancel', 'cancelled'))
ORDER BY s.psono, s.stockorder_no;

-- ---------- checks (must be 0 after this script) ----------
SELECT 'AFTER: deleted lines still Confirmed (must be 0)' AS step, COUNT(*) AS n
FROM krf_provisional_sales_order_items WHERE tedit IS NOT NULL AND tedit <> '' AND status = 'Confirmed';
SELECT 'AFTER: orders fixed (must be 0 left)' AS step, COUNT(*) AS n
FROM krf_sales_order so JOIN tmp_dlfix_so t ON t.sono = so.sono WHERE ABS(so.grand_total - t.new_total) >= 0.01;

-- Preview only. Change to COMMIT; to save.
ROLLBACK;

DROP TEMPORARY TABLE IF EXISTS tmp_dlfix_so;
SET SQL_SAFE_UPDATES = @old_safe_updates;

-- UNDO (after COMMIT), if ever needed:
--   UPDATE krf_provisional_sales_order_items i JOIN bk_dlfix_prov_items b ON b.id = i.id SET i.status = b.old_status;
--   UPDATE krf_sales_order so JOIN bk_dlfix_so_totals b ON b.sono = so.sono
--     SET so.total_amount = b.old_total_amount, so.tax_amount = b.old_tax_amount, so.grand_total = b.old_grand_total;
