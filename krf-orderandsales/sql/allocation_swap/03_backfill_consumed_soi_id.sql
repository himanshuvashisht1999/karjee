-- 03: fill krf_productionorder_consumed.soi_id for existing OPEN rows (tedit empty) where the order line is certain.
-- Run AFTER 02. Safe to run again (only touches rows where soi_id is still NULL). Rows that are not certain stay NULL
-- (see the list query at the bottom) — the program treats them as "not linked" and never mixes two lines.
USE karjeefarm;

-- MySQL Workbench "Safe Updates" blocks these joined UPDATEs (error 1175). Off for this script only, back on at the end.
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Rule 1: the order has only ONE line (krf_sales_order_items, tedit empty) of this product -> that line.
UPDATE krf_productionorder_consumed poc
JOIN (
    SELECT psono, product_id, MIN(id) AS soi_id
    FROM krf_sales_order_items
    WHERE IFNULL(tedit, '') = '' AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
    GROUP BY psono, product_id
    HAVING COUNT(*) = 1
) one ON one.psono = poc.psono AND one.product_id = poc.product_id
SET poc.soi_id = one.soi_id
WHERE poc.soi_id IS NULL AND IFNULL(poc.tedit, '') = '';

-- Rule 2: several lines of this product -> the ONE line whose batch (stockorder_no) is the row's batch.
UPDATE krf_productionorder_consumed poc
JOIN (
    SELECT psono, product_id, stockorder_no, MIN(id) AS soi_id
    FROM krf_sales_order_items
    WHERE IFNULL(tedit, '') = '' AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL AND NULLIF(TRIM(IFNULL(stockorder_no, '')), '') IS NOT NULL
    GROUP BY psono, product_id, stockorder_no
    HAVING COUNT(*) = 1
) bl ON bl.psono = poc.psono AND bl.product_id = poc.product_id
    AND bl.stockorder_no = poc.stockorderno
SET poc.soi_id = bl.soi_id
WHERE poc.soi_id IS NULL AND IFNULL(poc.tedit, '') = '';

SET SQL_SAFE_UPDATES = @old_safe_updates;

-- Open rows still not linked (same product on 2+ lines and the batch does not decide it):
SELECT poc.id, poc.psono, poc.product_id, poc.stockorderno, poc.allocated_stockorderno, poc.consumed_qty, poc.status
FROM krf_productionorder_consumed poc
WHERE poc.soi_id IS NULL AND IFNULL(poc.tedit, '') = '' AND NULLIF(TRIM(IFNULL(poc.psono, '')), '') IS NOT NULL
ORDER BY poc.psono, poc.product_id, poc.id;
