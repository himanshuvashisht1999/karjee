-- =====================================================================
-- 01  Payments saved under the wrong client: give them the client of their order
-- DB: karjeefarm      (checked on live 11-Dec-2026)
--
-- Problem: the Provisional Orders card counts a payment only when BOTH the order no
-- (advance_payment_transactions.invoiceno = psono) AND the client id match the order.
-- Some payments have the right order no but a wrong client id, so the card shows
-- "Received ₹0" although the money was paid (the Sales Order PDF, which looks at the
-- order no only, shows it correctly). Example: KF-PS-02478 THAKUR RAM NISHAD, ₹10,000.
--
-- What this file changes (ONLY the clientid / clientname of these payments, nothing else):
--   Group A: 233 payments with clientid = '0' (entered 27-Aug to 16-Oct-2026).
--            clientid  ->  the order's client id.  clientname is NOT changed
--            (it already equals the order's client name, except 1 spelling: SURYA PRATAP / PRAKASH).
--   Group B: 1 payment saved under a duplicate client (same person, mobile typed wrong):
--            KF-PS-02478  ₹10,000  C03223 THAKUR RAM NISAD (9691084550)  ->  C03229 THAKUR RAM NISHAD (9691684550)
--            clientid and clientname  ->  the order's.
--
-- NOT changed on purpose (need a person to decide, see README_LIVE.md):
--   KF-PS-00206 / 00207 / 00229 / 00276 (internal Karjee Farm ₹1 entries),
--   KF-PS-01620 RAIN FARM FARMER (payment client is SAMEER TIRKEY, other mobile),
--   KF-PS-02207 MANOJ KUMAR SAHU (two different clients, completely different mobiles),
--   KF-PS-02255 MUKESH GUPTA (C03090, 9753993008) vs MUKESH KUMAR GUPTA (C00143, 9153993008):
--               user (11-Dec-2026): name and mobile differ, may be different people.
--
-- Safety:
--   * Result tab "Preview" shows the count per group first (expected: A = 233, B = 1, total 234).
--   * Guard: the UPDATE runs only if exactly 234 rows are found; otherwise it changes 0 rows.
--   * Amounts, dates, verification, discount: not touched.
--   * Backup of the 234 rows in table bak_advpay_clientfix_20261211 (undo at the end).
--   * Safe to run again: the second run finds 0 rows and changes nothing.
-- Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
-- =====================================================================

USE karjeefarm;
SET NAMES utf8mb4;
SET @cf1_old_safe := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- 1. Find the rows ----------
DROP TEMPORARY TABLE IF EXISTS tmp_cf1_pay;
CREATE TEMPORARY TABLE tmp_cf1_pay (
    sno INT NOT NULL PRIMARY KEY,
    grp CHAR(1) NOT NULL,
    new_clientid VARCHAR(45) NOT NULL,
    new_clientname VARCHAR(255) NULL
);

-- Group A: client id '0', order has a real client id
INSERT INTO tmp_cf1_pay (sno, grp, new_clientid, new_clientname)
SELECT a.sno, 'A', o.clientid, NULL
FROM advance_payment_transactions a
JOIN krf_provisional_sales_order o ON o.psono = a.invoiceno
WHERE (a.tedit IS NULL OR a.tedit = '')
  AND a.clientid = '0'
  AND o.clientid IS NOT NULL AND o.clientid NOT IN ('', '0');

-- Group B: the 1 duplicate-client payment (picked by order + old client + new client + amount)
INSERT INTO tmp_cf1_pay (sno, grp, new_clientid, new_clientname)
SELECT a.sno, 'B', o.clientid, o.clientname
FROM advance_payment_transactions a
JOIN krf_provisional_sales_order o ON o.psono = a.invoiceno
WHERE (a.tedit IS NULL OR a.tedit = '')
  AND a.invoiceno = 'KF-PS-02478' AND a.clientid = 'C03223' AND o.clientid = 'C03229' AND a.advanceamount = 10000.00;

SELECT COUNT(*) INTO @found_rows FROM tmp_cf1_pay;
SELECT COUNT(*) INTO @found_a FROM tmp_cf1_pay WHERE grp = 'A';
SELECT COUNT(*) INTO @found_b FROM tmp_cf1_pay WHERE grp = 'B';
SET @expected_rows := 234;

-- Preview (expected: A = 233, B = 1, total 234). If total is 0, the fix was already applied.
SELECT 'Preview' AS step, @found_a AS group_a_rows, @found_b AS group_b_rows, @found_rows AS rows_found,
       IF(@found_rows = @expected_rows, 'OK - these 234 payments will get the client of their order',
          IF(@found_rows = 0, 'Nothing to do (already fixed)', 'STOP - count is not 234, nothing will change')) AS result;

SELECT t.grp, a.sno, a.invoiceno, a.paymentdate, a.advanceamount,
       a.clientid AS old_clientid, a.clientname AS old_clientname,
       t.new_clientid, COALESCE(t.new_clientname, a.clientname) AS new_clientname
FROM tmp_cf1_pay t JOIN advance_payment_transactions a ON a.sno = t.sno
ORDER BY t.grp DESC, a.sno;

-- ---------- 2. Backup (kept for undo) ----------
CREATE TABLE IF NOT EXISTS bak_advpay_clientfix_20261211 LIKE advance_payment_transactions;
INSERT IGNORE INTO bak_advpay_clientfix_20261211
SELECT a.* FROM advance_payment_transactions a
JOIN tmp_cf1_pay t ON t.sno = a.sno
WHERE @found_rows = @expected_rows;

-- ---------- 3. Fix (only when exactly 234 rows) ----------
START TRANSACTION;

UPDATE advance_payment_transactions a
JOIN tmp_cf1_pay t ON t.sno = a.sno
SET a.clientid   = t.new_clientid,
    a.clientname = COALESCE(t.new_clientname, a.clientname)
WHERE @found_rows = @expected_rows;

SELECT ROW_COUNT() AS rows_changed_now;

COMMIT;

-- ---------- 4. Check ----------
-- 4a. KF-PS-02478 payment now carries the order's client
SELECT a.invoiceno, a.sno, a.advanceamount, a.clientid, a.clientname, o.clientid AS order_clientid
FROM advance_payment_transactions a
JOIN krf_provisional_sales_order o ON o.psono = a.invoiceno
WHERE a.invoiceno = 'KF-PS-02478' AND (a.tedit IS NULL OR a.tedit = '');

-- 4b. What is still different (expected after the fix: only the 7 rows left on purpose)
SELECT a.sno, a.invoiceno, a.advanceamount, a.clientid AS pay_clientid, a.clientname AS pay_clientname,
       o.clientid AS order_clientid, o.clientname AS order_clientname
FROM advance_payment_transactions a
JOIN krf_provisional_sales_order o ON o.psono = a.invoiceno
WHERE (a.tedit IS NULL OR a.tedit = '') AND a.clientid <> o.clientid
ORDER BY a.sno;

DROP TEMPORARY TABLE IF EXISTS tmp_cf1_pay;
SET SQL_SAFE_UPDATES = @cf1_old_safe;

-- ---------- Undo (only if ever needed; run by hand) ----------
-- UPDATE advance_payment_transactions a JOIN bak_advpay_clientfix_20261211 k ON k.sno = a.sno
--    SET a.clientid = k.clientid, a.clientname = k.clientname;
