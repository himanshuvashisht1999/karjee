-- =====================================================================
-- 01  Remove the ₹16,000 "Special Discount" entered by mistake on KF-PS-01090
-- DB: karjeefarm
--
-- Problem: provisional order KF-PS-01090 (MILAN KUJUR, 10,000 NonGrafted-CHILLI SIAM HOT
-- @ 1.80 = 18,000). On 18-Oct-2026 Bharti Pradhan (login bharti) entered the ₹2,000 UPI
-- advance (UTR 407892391981) with otherdiscount = 16,000 by mistake. Verified by SANJANA DEWANGAN.
-- The dispatch invoice screen therefore shows "Total Received 18,000" and Balance 0.
--
-- Fix: set otherdiscount = 0 on that one payment row and note it in remarks.
-- The ₹2,000 payment, UTR, receipt and verification are not changed.
-- No invoice exists yet for this order, so nothing else holds the discount
-- (order and order lines have discount 0).
--
-- The row is picked by: invoice KF-PS-01090 + UTR 407892391981 + amount 2000 + discount 16000.
-- Safety:
--   * Result tab "Preview" shows the row first (expected: 1 row).
--   * Guard: the UPDATE runs only if exactly 1 row is found; otherwise it changes 0 rows.
--   * Backup in table bak_advpay_kfps01090_disc (for undo, see the end).
--   * Safe to run again: the second run finds 0 rows and changes nothing.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
SET @fx1_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- 1. Find the row ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fx1_pay;
CREATE TEMPORARY TABLE tmp_fx1_pay AS
SELECT sno
FROM advance_payment_transactions
WHERE invoiceno = 'KF-PS-01090'
  AND utrnumber = '407892391981'
  AND advanceamount = 2000.00
  AND otherdiscount = 16000.00
  AND (tedit IS NULL OR tedit = '');

SELECT COUNT(*) INTO @found_rows FROM tmp_fx1_pay;

-- Preview (expected: 1 row). If rows_found is 0, the fix was already applied.
SELECT 'Preview' AS step, @found_rows AS rows_found,
       IF(@found_rows = 1, 'OK - discount will be set to 0',
          IF(@found_rows = 0, 'Nothing to do (already fixed)', 'STOP - more than 1 row, nothing will change')) AS result;
SELECT a.sno, a.invoiceno, a.clientname, a.paymentdate, a.advanceamount, a.otherdiscount,
       a.utrnumber, a.verification, a.allocatedby, a.remarks
FROM advance_payment_transactions a JOIN tmp_fx1_pay t ON t.sno = a.sno;

-- ---------- 2. Backup (kept for undo) ----------
CREATE TABLE IF NOT EXISTS bak_advpay_kfps01090_disc LIKE advance_payment_transactions;
INSERT IGNORE INTO bak_advpay_kfps01090_disc
SELECT a.* FROM advance_payment_transactions a
JOIN tmp_fx1_pay t ON t.sno = a.sno
WHERE @found_rows = 1;

-- ---------- 3. Remove the discount (only when exactly 1 row) ----------
START TRANSACTION;

UPDATE advance_payment_transactions a
JOIN tmp_fx1_pay t ON t.sno = a.sno
SET a.otherdiscount = 0.00,
    a.remarks = CONCAT('Payment against Provisional Order #KF-PS-01090',
                       ' [Special Discount 16,000 entered by mistake - removed by data fix ',
                       DATE_FORMAT(NOW(), '%d-%b-%Y'), ']')
WHERE @found_rows = 1;

SELECT ROW_COUNT() AS rows_changed_now;

COMMIT;

-- ---------- 4. Check: should show advance 2000, discount 0 ----------
SELECT sno, invoiceno, advanceamount, otherdiscount, verification, remarks
FROM advance_payment_transactions
WHERE invoiceno = 'KF-PS-01090' AND (tedit IS NULL OR tedit = '');

DROP TEMPORARY TABLE IF EXISTS tmp_fx1_pay;
SET SQL_SAFE_UPDATES = @fx1_old_safe;

-- ---------- Undo (only if ever needed; run by hand) ----------
-- UPDATE advance_payment_transactions a JOIN bak_advpay_kfps01090_disc k ON k.sno = a.sno
--    SET a.otherdiscount = k.otherdiscount, a.remarks = k.remarks;
