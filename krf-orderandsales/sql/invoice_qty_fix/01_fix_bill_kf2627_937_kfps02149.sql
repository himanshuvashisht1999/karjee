-- =====================================================================
-- 01  Correct bill KF/26-27/937 (KF-PS-02149, OM RAJWADE) from 20,375 to 13,000 plants
-- DB: karjeefarm
--
-- Problem: on 12-Dec-2026 the bill was made at 13:38 for 3 batches
-- (KFP2855 6,500 + KFP3011 6,500 + KFP9715 7,375 = 20,375 plants, Rs 1.45 = Rs 29,543.75).
-- At 13:41 the order was re-allocated to KFP2855 6,500 + KFP3011 6,500 only (KFP9715 removed).
-- The re-allocation changed the batch names on the bill line but not the quantity.
-- At 13:46 only 104 trays (52 + 52 = 13,000 plants) were scanned and Final Dispatch went out
-- with the bill still at 20,375. The client was billed for 7,375 plants he never got.
--
-- Fix: bill line -> 13,000 plants (quantity, healthyqty, total_dispatch_plants), Rs 18,850.00;
-- bill header taxable / invoice / payable amounts reduced by the same difference (Rs 10,693.75);
-- balance = payable - paid (not below 0). Payments are NOT touched.
--
-- Rows are picked by: invoice KF/26-27/937 + order KF-PS-02149 + product 321 + quantity 20375, not cancelled.
-- Safety:
--   * Result tab "Preview" shows the line and the bill first (expected: 1 line, 1 bill).
--   * Guard: the UPDATEs run only if exactly 1 line and 1 bill are found; otherwise they change 0 rows.
--   * Backups in tables bak_sii_937_kfps02149 and bak_si_937_kfps02149 (for undo, see the end).
--   * Safe to run again: the second run finds 0 lines (quantity is no longer 20375) and changes nothing.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
SET @fx1_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @new_qty := 13000;

-- ---------- 1. Find the bill line and the bill ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fx1_line;
CREATE TEMPORARY TABLE tmp_fx1_line AS
SELECT id, invoice_id, quantity, rate, discount_amount, taxableamount, tax_amount, amount
FROM sales_invoice_items
WHERE invoiceno = 'KF/26-27/937'
  AND psono = 'KF-PS-02149'
  AND productid = '321'
  AND quantity = 20375
  AND IFNULL(discount_amount, 0) = 0 AND IFNULL(tax_amount, 0) = 0   -- this line has no discount / GST (amount = qty x rate)
  AND (tedit IS NULL OR tedit = '');

SELECT COUNT(*) INTO @found_lines FROM tmp_fx1_line;
SELECT COUNT(*) INTO @found_bills
FROM sales_invoice si JOIN tmp_fx1_line t ON t.invoice_id = si.id
WHERE si.invoiceno = 'KF/26-27/937' AND (si.tedit IS NULL OR si.tedit = '');

SET @ok := (@found_lines = 1 AND @found_bills = 1);

-- old and new line amounts (no GST, no discount on this line)
SELECT taxableamount, amount, rate INTO @old_tx, @old_amt, @rate FROM tmp_fx1_line LIMIT 1;
SET @new_tx  := ROUND(@rate * @new_qty, 2);
SET @new_amt := @new_tx;
SET @d_tx    := ROUND(@new_tx - @old_tx, 2);
SET @d_amt   := ROUND(@new_amt - @old_amt, 2);

SELECT 'Preview' AS step, @found_lines AS lines_found, @found_bills AS bills_found,
       @old_tx AS old_line_amount, @new_tx AS new_line_amount, @d_amt AS change_in_bill,
       IF(@ok, 'OK - bill will be corrected to 13,000 plants',
          IF(@found_lines = 0, 'Nothing to do (already fixed)', 'STOP - unexpected rows, nothing will change')) AS result;
SELECT sii.id, sii.invoiceno, sii.psono, sii.stockorder_no, sii.productname, sii.quantity, sii.rate,
       sii.discount_amount, sii.taxableamount, sii.tax_amount, sii.amount, sii.status
FROM sales_invoice_items sii JOIN tmp_fx1_line t ON t.id = sii.id;
SELECT si.id, si.invoiceno, si.clientname, si.taxableamount, si.tax_amount, si.invoiceamount, si.payableamount,
       si.paidamount, si.balanceamount, si.status
FROM sales_invoice si JOIN tmp_fx1_line t ON t.invoice_id = si.id;

-- ---------- 2. Backup (kept for undo) ----------
CREATE TABLE IF NOT EXISTS bak_sii_937_kfps02149 LIKE sales_invoice_items;
INSERT IGNORE INTO bak_sii_937_kfps02149
SELECT sii.* FROM sales_invoice_items sii JOIN tmp_fx1_line t ON t.id = sii.id WHERE @ok;

CREATE TABLE IF NOT EXISTS bak_si_937_kfps02149 LIKE sales_invoice;
INSERT IGNORE INTO bak_si_937_kfps02149
SELECT si.* FROM sales_invoice si JOIN tmp_fx1_line t ON t.invoice_id = si.id WHERE @ok;

-- ---------- 3. Correct the line and the bill (only when exactly 1 line + 1 bill) ----------
START TRANSACTION;

UPDATE sales_invoice_items sii
JOIN tmp_fx1_line t ON t.id = sii.id
SET sii.quantity = @new_qty,
    sii.healthyqty = @new_qty,
    sii.total_dispatch_plants = @new_qty,
    sii.taxableamount = @new_tx,
    sii.amount = @new_amt,
    sii.updated_at = NOW()
WHERE @ok;
SELECT ROW_COUNT() AS lines_changed_now;

UPDATE sales_invoice si
JOIN tmp_fx1_line t ON t.invoice_id = si.id
SET si.taxableamount = GREATEST(0, IFNULL(si.taxableamount, 0) + @d_tx),
    si.invoiceamount = GREATEST(0, IFNULL(si.invoiceamount, 0) + @d_amt),
    si.payableamount = GREATEST(0, IFNULL(si.payableamount, 0) + @d_amt),
    si.balanceamount = GREATEST(0, IFNULL(si.payableamount, 0) - IFNULL(si.paidamount, 0)),   -- payableamount is already the new value here
    si.remarks = CONCAT_WS(' | ', NULLIF(TRIM(si.remarks), ''),
                 CONCAT('Qty corrected 20,375 -> 13,000 (only 104 trays loaded; KFP9715 7,375 was re-allocated before loading) by data fix on ',
                        DATE_FORMAT(NOW(), '%d-%b-%Y %H:%i:%s'))),
    si.updated_at = NOW()
WHERE @ok AND si.invoiceno = 'KF/26-27/937';
SELECT ROW_COUNT() AS bills_changed_now;

COMMIT;

-- ---------- 4. Check: line 13,000 / Rs 18,850.00; bill invoice + payable Rs 18,850.00 ----------
SELECT sii.id, sii.quantity, sii.healthyqty, sii.total_dispatch_plants, sii.taxableamount, sii.amount, sii.status
FROM sales_invoice_items sii
WHERE sii.invoiceno = 'KF/26-27/937' AND (sii.tedit IS NULL OR sii.tedit = '');
SELECT si.invoiceno, si.taxableamount, si.invoiceamount, si.payableamount, si.paidamount, si.balanceamount, si.remarks
FROM sales_invoice si WHERE si.invoiceno = 'KF/26-27/937';

DROP TEMPORARY TABLE IF EXISTS tmp_fx1_line;
SET SQL_SAFE_UPDATES = @fx1_old_safe;

-- ---------- Undo (only if needed) ----------
-- UPDATE sales_invoice_items sii JOIN bak_sii_937_kfps02149 b ON b.id = sii.id
--   SET sii.quantity = b.quantity, sii.healthyqty = b.healthyqty, sii.total_dispatch_plants = b.total_dispatch_plants,
--       sii.taxableamount = b.taxableamount, sii.amount = b.amount;
-- UPDATE sales_invoice si JOIN bak_si_937_kfps02149 b ON b.id = si.id
--   SET si.taxableamount = b.taxableamount, si.invoiceamount = b.invoiceamount, si.payableamount = b.payableamount,
--       si.balanceamount = b.balanceamount, si.remarks = b.remarks;
