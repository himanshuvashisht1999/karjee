-- =====================================================================
-- 02  Cancel the ₹80 payment entered by mistake on KF-PS-02487
-- DB: karjeefarm
--
-- Problem: order KF-PS-02487 (MANGAL KRISHIKENDR SILPHILI, WATERMELON SHERSHAH, 25,000 plants,
-- ₹68,750). On 10-Dec-2026 "KF Sargawa Office" (login 8871765654) entered a ₹80 UPI payment
-- (UTR 671050726730, plus ₹7 special discount) against this order by mistake.
-- Accounts (SANJANA DEWANGAN) already rejected it, but the order still shows
-- Received ₹10,080 (₹10,000 cash + ₹80).
--
-- Fix: cancel that one row exactly like the app's "Cancel" payment button does
-- (tedit = '1', teditremark = note, transaction_type = 'Cancel').
-- The ₹10,000 cash payment is not touched.
--
-- The row is picked by: order KF-PS-02487 + UTR 671050726730 + amount 80 + discount 7, not cancelled.
-- Safety:
--   * Result tab "Preview" shows the row first (expected: 1 row).
--   * Guard: the UPDATE runs only if exactly 1 row is found; otherwise it changes 0 rows.
--   * Backup in table bak_advpay_kfps02487_80 (for undo, see the end).
--   * Safe to run again: the second run finds 0 rows and changes nothing.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
SET @fx2_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- 1. Find the row ----------
DROP TEMPORARY TABLE IF EXISTS tmp_fx2_pay;
CREATE TEMPORARY TABLE tmp_fx2_pay AS
SELECT sno
FROM advance_payment_transactions
WHERE invoiceno = 'KF-PS-02487'
  AND utrnumber = '671050726730'
  AND advanceamount = 80.00
  AND otherdiscount = 7.00
  AND (tedit IS NULL OR tedit = '');

SELECT COUNT(*) INTO @found_rows FROM tmp_fx2_pay;

-- Preview (expected: 1 row). If rows_found is 0, the fix was already applied.
SELECT 'Preview' AS step, @found_rows AS rows_found,
       IF(@found_rows = 1, 'OK - this payment will be cancelled',
          IF(@found_rows = 0, 'Nothing to do (already fixed)', 'STOP - more than 1 row, nothing will change')) AS result;
SELECT a.sno, a.invoiceno, a.clientname, a.paymentdate, a.advanceamount, a.otherdiscount,
       a.utrnumber, a.sourceofpayment, a.verification, a.allocatedby, a.remarks
FROM advance_payment_transactions a JOIN tmp_fx2_pay t ON t.sno = a.sno;

-- ---------- 2. Backup (kept for undo) ----------
CREATE TABLE IF NOT EXISTS bak_advpay_kfps02487_80 LIKE advance_payment_transactions;
INSERT IGNORE INTO bak_advpay_kfps02487_80
SELECT a.* FROM advance_payment_transactions a
JOIN tmp_fx2_pay t ON t.sno = a.sno
WHERE @found_rows = 1;

-- ---------- 3. Cancel the payment (only when exactly 1 row) ----------
START TRANSACTION;

UPDATE advance_payment_transactions a
JOIN tmp_fx2_pay t ON t.sno = a.sno
SET a.tedit = '1',
    a.teditremark = CONCAT('Wrong payment (Rs 80, UTR 671050726730) entered against KF-PS-02487 by mistake - cancelled by data fix on ',
                           DATE_FORMAT(NOW(), '%d-%b-%Y %H:%i:%s')),
    a.transaction_type = 'Cancel'
WHERE @found_rows = 1;

SELECT ROW_COUNT() AS rows_changed_now;

COMMIT;

-- ---------- 4. Check: only the ₹10,000 cash payment should remain active ----------
SELECT sno, advanceamount, otherdiscount, sourceofpayment, verification, tedit, transaction_type
FROM advance_payment_transactions
WHERE invoiceno = 'KF-PS-02487'
ORDER BY sno;

DROP TEMPORARY TABLE IF EXISTS tmp_fx2_pay;
SET SQL_SAFE_UPDATES = @fx2_old_safe;

-- ---------- Undo (only if ever needed; run by hand) ----------
-- UPDATE advance_payment_transactions a JOIN bak_advpay_kfps02487_80 k ON k.sno = a.sno
--    SET a.tedit = k.tedit, a.teditremark = k.teditremark, a.transaction_type = k.transaction_type;
