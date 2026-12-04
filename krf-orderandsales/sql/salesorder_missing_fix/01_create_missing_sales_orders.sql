-- =====================================================================================
-- 01_create_missing_sales_orders.sql            DB: karjeefarm (live)
--
-- Creates the missing Sales Order for every provisional order that:
--   * is status 'Confirmed', and
--   * has a VERIFIED advance payment, and
--   * has NO row in krf_sales_order.
-- On 04-Dec-2026 that is 7 orders: KF-PS-02219, 02227, 02228, 02234, 02253, 02255, 02273.
--
-- Cause (fixed in code 04-Dec-2026): the Sales Order number was 'KF-CS-' + rand(0,9999). When it
-- picked a number already used, the INSERT failed on the UNIQUE key and the error was ignored.
--
-- Does the same as createSalesOrderFromProvisional():
--   krf_sales_order (header) + krf_sales_order_items (copy of provisional items) + totals,
--   provisional order/items -> Confirmed, freight + consumed rows linked to the new sono,
--   production stock orders -> Confirmed, consumed (not cancelled) -> confirmstatus Confirmed.
-- New numbers use the new format: KF-CS-10001, KF-CS-10002, ...
--
-- No fixed ids. Safe to run twice (2nd run finds 0 orders).
-- Undo info: bk_somissing_targets (psono -> sono made), bk_somissing_freight, bk_somissing_consumed.
--
-- HOW TO RUN (MySQL Workbench): no text selected, Ctrl+Shift+Enter.
-- The file ends with ROLLBACK (preview only). Check the result tabs, then change the
-- ROLLBACK at the bottom to COMMIT and run again to save.
-- =====================================================================================

USE karjeefarm;
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
-- Same SQL mode as the application (connection.php). krf_sales_order.status has no 'Confirmed'
-- value, so the app's INSERT stores '' (normal for new sales orders on live). In Workbench's
-- default strict mode the same INSERT would fail, so use the app's mode for this script.
SET @old_sql_mode := @@SESSION.sql_mode;
SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION';

-- Log / backup tables (CREATE TABLE commits by itself, so it stays outside the transaction)
CREATE TABLE IF NOT EXISTS bk_somissing_targets (
    psono       VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL,
    sono        VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL,
    verifiedby  VARCHAR(205) CHARACTER SET latin1 COLLATE latin1_swedish_ci NULL,
    verifiedat  DATETIME NULL,
    fixed_at    DATETIME NOT NULL,
    PRIMARY KEY (psono)
);
CREATE TABLE IF NOT EXISTS bk_somissing_freight  LIKE krf_freightcharges;
CREATE TABLE IF NOT EXISTS bk_somissing_consumed LIKE krf_productionorder_consumed;

START TRANSACTION;

-- 1. Orders to fix
DROP TEMPORARY TABLE IF EXISTS tmp_somissing;
CREATE TEMPORARY TABLE tmp_somissing (
    psono       VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL PRIMARY KEY,
    sono        VARCHAR(100) CHARACTER SET latin1 COLLATE latin1_swedish_ci NOT NULL DEFAULT '',
    verifiedby  VARCHAR(205) CHARACTER SET latin1 COLLATE latin1_swedish_ci NULL,
    verifiedat  DATETIME NULL
);

INSERT INTO tmp_somissing (psono, verifiedby, verifiedat)
SELECT p.psono,
       SUBSTRING_INDEX(GROUP_CONCAT(a.verificationby ORDER BY a.verificationat SEPARATOR '||'), '||', 1),
       MIN(a.verificationat)
FROM krf_provisional_sales_order p
JOIN advance_payment_transactions a
      ON a.invoiceno = p.psono
     AND a.verification = 'verified'
     AND (a.tedit IS NULL OR a.tedit = '')
LEFT JOIN krf_sales_order so ON so.psono = p.psono
WHERE so.id IS NULL
  AND p.status = 'Confirmed'
  AND p.psono LIKE 'KF-PS-%'
  AND EXISTS (SELECT 1 FROM krf_provisional_sales_order_items i WHERE i.psono = p.psono)
GROUP BY p.psono;

-- 2. New sequential Sales Order numbers (5+ digits, never clash with old 4-digit ones)
SET @so_base := CAST((SELECT GREATEST(10000, IFNULL(MAX(CAST(SUBSTRING(sono, 7) AS UNSIGNED)), 0))
                      FROM krf_sales_order WHERE sono REGEXP '^KF-CS-[0-9]{5,}$') AS UNSIGNED);
SET @so_n := 0;
UPDATE tmp_somissing SET sono = CONCAT('KF-CS-', CAST(@so_base + (@so_n := @so_n + 1) AS UNSIGNED)) ORDER BY verifiedat, psono;

-- Preview: orders that will get a Sales Order
SELECT 'PREVIEW' AS step, t.psono, t.sono AS new_sono, p.clientname,
       DATE_FORMAT(p.created_at, '%d-%m-%Y %H:%i') AS provisional_date,
       DATE_FORMAT(t.verifiedat, '%d-%m-%Y %H:%i') AS payment_verified,
       t.verifiedby,
       (SELECT COUNT(*) FROM krf_provisional_sales_order_items i WHERE i.psono = t.psono) AS items
FROM tmp_somissing t
JOIN krf_provisional_sales_order p ON p.psono = t.psono
ORDER BY t.sono;

-- 3. Backups
INSERT IGNORE INTO bk_somissing_targets (psono, sono, verifiedby, verifiedat, fixed_at)
SELECT psono, sono, verifiedby, verifiedat, NOW() FROM tmp_somissing;

INSERT IGNORE INTO bk_somissing_freight
SELECT f.* FROM krf_freightcharges f JOIN tmp_somissing t ON t.psono = f.psono;

INSERT IGNORE INTO bk_somissing_consumed
SELECT c.* FROM krf_productionorder_consumed c JOIN tmp_somissing t ON t.psono = c.psono;

-- 4. Sales Order header (same columns as createSalesOrderFromProvisional)
INSERT INTO krf_sales_order
    (sono, psono, companyid, subcompanyid, projectid, clientid, clientname, emailid, address, delivery_address,
     districtname, statename, mobileno, payment_terms, remarks, status, created_by, created_at)
SELECT t.sono, p.psono, p.companyid, p.subcompanyid, p.projectid, p.clientid, p.clientname, p.emailid, p.address, p.delivery_address,
       p.districtname, p.statename, p.mobileno, p.payment_terms, p.remarks, 'Confirmed', IFNULL(t.verifiedby, 'Admin Audit'), NOW()
FROM tmp_somissing t
JOIN krf_provisional_sales_order p ON p.psono = t.psono;

-- 5. Sales Order items (copy of provisional items)
INSERT INTO krf_sales_order_items
    (sono, psono, projectid, clientid, product_sku, product_id, product_name, quantity, rate, taxableamount,
     cgst_percent, cgst_amount, sgst_percent, sgst_amount, igst_percent, igst_amount, discount_percent, discount_amount,
     amount, roundoffamount, deliverydate, created_by, status, stockorder_no, isshifted, shiftingqty, tax_amount)
SELECT t.sono, i.psono, i.projectid, i.clientid, i.product_sku, i.product_id, i.product_name, i.quantity, i.rate, i.taxableamount,
       i.cgst_percent, i.cgst_amount, i.sgst_percent, i.sgst_amount, i.igst_percent, i.igst_amount, i.discount_percent, i.discount_amount,
       i.amount, i.roundoffamount, i.expecteddeliverydate, IFNULL(t.verifiedby, 'Admin Audit'), i.status, i.stockorder_no, 'yes', CEIL(i.quantity / 125), 0
FROM tmp_somissing t
JOIN krf_provisional_sales_order_items i ON i.psono = t.psono;

-- 6. Totals (tax rate 0, same as the code)
UPDATE krf_sales_order so
JOIN tmp_somissing t ON t.sono = so.sono
JOIN (SELECT soi.sono, IFNULL(SUM(soi.amount), 0) AS tot
      FROM krf_sales_order_items soi
      WHERE soi.sono IN (SELECT sono FROM bk_somissing_targets)
      GROUP BY soi.sono) x ON x.sono = so.sono
SET so.total_amount = ROUND(x.tot, 2), so.tax_amount = 0, so.grand_total = ROUND(x.tot, 2);

-- 7. Status + links
UPDATE krf_provisional_sales_order p JOIN tmp_somissing t ON t.psono = p.psono
SET p.status = 'Confirmed';

UPDATE krf_provisional_sales_order_items i JOIN tmp_somissing t ON t.psono = i.psono
SET i.status = 'Confirmed';

UPDATE krf_freightcharges f JOIN tmp_somissing t ON t.psono = f.psono
SET f.sono = t.sono;

UPDATE krf_production_stockorder s JOIN tmp_somissing t ON t.psono = s.psono
SET s.status = 'Confirmed';

UPDATE krf_productionorder_consumed c JOIN tmp_somissing t ON t.psono = c.psono
SET c.confirmstatus = 'Confirmed'
WHERE LOWER(IFNULL(c.confirmstatus, '')) != 'cancelled';

UPDATE krf_productionorder_consumed c JOIN tmp_somissing t ON t.psono = c.psono
SET c.sono = t.sono
WHERE c.sono IS NULL OR c.sono = '';

-- 8. Checks
SELECT 'AFTER: sales order' AS step, so.psono, so.sono, so.status, so.total_amount, so.grand_total, so.created_by, so.created_at,
       (SELECT COUNT(*) FROM krf_sales_order_items soi WHERE soi.sono = so.sono) AS items
FROM krf_sales_order so JOIN tmp_somissing t ON t.sono = so.sono
ORDER BY so.sono;

SELECT 'AFTER: consumed' AS step, c.psono, c.sono, c.stockorderno, c.consumed_qty, c.confirmstatus, c.status
FROM krf_productionorder_consumed c JOIN tmp_somissing t ON t.psono = c.psono
ORDER BY c.psono, c.id;

-- Must return 0 rows: a verified, confirmed order still without a Sales Order
SELECT 'STILL MISSING (must be empty)' AS step, p.psono
FROM krf_provisional_sales_order p
JOIN advance_payment_transactions a ON a.invoiceno = p.psono AND a.verification = 'verified' AND (a.tedit IS NULL OR a.tedit = '')
LEFT JOIN krf_sales_order so ON so.psono = p.psono
WHERE so.id IS NULL AND p.status = 'Confirmed' AND p.psono LIKE 'KF-PS-%'
GROUP BY p.psono;

-- Preview only. Change to COMMIT; to save.
ROLLBACK;

DROP TEMPORARY TABLE IF EXISTS tmp_somissing;
SET SQL_SAFE_UPDATES = @old_safe_updates;
SET SESSION sql_mode = @old_sql_mode;
