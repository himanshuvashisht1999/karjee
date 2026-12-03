-- =====================================================================
-- Unverify all trays of ONE stock order (krf_polyhouse_plant_details)
-- Clears bed_verify, bed_verifyby, bed_verifyat so the trays show as
-- "Unverified" again and can be verified fresh (Physical Tray Verification).
--
-- Only touches trays that are still in the polyhouse (not dispatched/removed).
-- A backup table keeps the old values, so it can be undone (STEP 5).
-- Safe to run again: the second run finds nothing left to clear.
-- No ids are hard-coded: the stock order is picked by number.
--
-- HOW TO RUN (MySQL Workbench, live):
--   1. Change @stk below if needed.
--   2. Run the whole file with Ctrl+Shift+Enter, nothing selected.
--   3. Check the preview and the counts. The file ends with ROLLBACK
--      (nothing is saved). When the numbers look right, change the last
--      ROLLBACK to COMMIT and run again.
-- =====================================================================

USE karjeefarm;
SET @old_safe = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Stock order to unverify. Kept in latin1 like the column, otherwise MySQL
-- stops with "Illegal mix of collations".
SET @stk = CONVERT('KFP9799' USING latin1) COLLATE latin1_swedish_ci;

-- STEP 1: Preview (what will be unverified)
SELECT polyhouseid, bed_no, status, COUNT(*) AS trays, SUM(qtypertray) AS plants,
       MIN(bed_verifyat) AS first_verified, MAX(bed_verifyat) AS last_verified,
       GROUP_CONCAT(DISTINCT bed_verifyby) AS verified_by
FROM krf_polyhouse_plant_details
WHERE stockorder_no = @stk
  AND (tedit IS NULL OR tedit = '')
  AND IFNULL(status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock')
  AND (NULLIF(TRIM(bed_verify),'') IS NOT NULL OR NULLIF(TRIM(bed_verifyby),'') IS NOT NULL OR bed_verifyat IS NOT NULL)
GROUP BY polyhouseid, bed_no, status
ORDER BY polyhouseid, bed_no;

-- STEP 2: Backup (old values, one row per tray; kept for undo)
-- CREATE TABLE is kept OUTSIDE the transaction: in MySQL it auto-commits,
-- which would otherwise end the transaction and make the final ROLLBACK useless.
CREATE TABLE IF NOT EXISTS bkp_unverify_trays (
    bkp_id           INT AUTO_INCREMENT PRIMARY KEY,
    polyhouseplantid BIGINT NOT NULL,
    stockorder_no    VARCHAR(100),
    barcode          VARCHAR(100),
    bed_verify       VARCHAR(205),
    bed_verifyby     VARCHAR(105),
    bed_verifyat     DATETIME,
    backup_at        DATETIME NOT NULL
);

START TRANSACTION;

INSERT INTO bkp_unverify_trays (polyhouseplantid, stockorder_no, barcode, bed_verify, bed_verifyby, bed_verifyat, backup_at)
SELECT polyhouseplantid, stockorder_no, barcode, bed_verify, bed_verifyby, bed_verifyat, NOW()
FROM krf_polyhouse_plant_details
WHERE stockorder_no = @stk
  AND (tedit IS NULL OR tedit = '')
  AND IFNULL(status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock')
  AND (NULLIF(TRIM(bed_verify),'') IS NOT NULL OR NULLIF(TRIM(bed_verifyby),'') IS NOT NULL OR bed_verifyat IS NOT NULL);

SELECT ROW_COUNT() AS trays_backed_up;

-- STEP 3: Unverify
UPDATE krf_polyhouse_plant_details
SET remarks      = CONCAT(IFNULL(remarks,''), ' [Unverified ', DATE_FORMAT(NOW(), '%d-%m-%Y %H:%i'),
                          ' by SQL; was verified ', IFNULL(DATE_FORMAT(bed_verifyat, '%d-%m-%Y %H:%i'), '-'),
                          ' by ', IFNULL(NULLIF(bed_verifyby,''), '-'), ']'),
    bed_verify   = NULL,
    bed_verifyby = NULL,
    bed_verifyat = NULL,
    updated_at   = NOW(),
    updated_by   = 'Unverify SQL'
WHERE stockorder_no = @stk
  AND (tedit IS NULL OR tedit = '')
  AND IFNULL(status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock')
  AND (NULLIF(TRIM(bed_verify),'') IS NOT NULL OR NULLIF(TRIM(bed_verifyby),'') IS NOT NULL OR bed_verifyat IS NOT NULL);

SELECT ROW_COUNT() AS trays_unverified;

-- STEP 4: Check (still_verified should be 0)
SELECT COUNT(*) AS active_trays,
       SUM(NULLIF(TRIM(bed_verify),'') IS NOT NULL OR NULLIF(TRIM(bed_verifyby),'') IS NOT NULL OR bed_verifyat IS NOT NULL) AS still_verified
FROM krf_polyhouse_plant_details
WHERE stockorder_no = @stk
  AND (tedit IS NULL OR tedit = '')
  AND IFNULL(status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock');

-- Change to COMMIT only after the numbers above look right.
ROLLBACK;

SET SQL_SAFE_UPDATES = @old_safe;

-- ---------------------------------------------------------------------
-- STEP 5 (only if you need to UNDO): put the old values back
-- from the latest backup of this stock order. Run separately.
-- ---------------------------------------------------------------------
-- USE karjeefarm;
-- SET SQL_SAFE_UPDATES = 0;
-- SET @stk = CONVERT('KFP9799' USING latin1) COLLATE latin1_swedish_ci;
-- UPDATE krf_polyhouse_plant_details p
-- JOIN bkp_unverify_trays b
--   ON b.polyhouseplantid = p.polyhouseplantid
--  AND b.bkp_id = (SELECT MAX(b2.bkp_id) FROM bkp_unverify_trays b2 WHERE b2.polyhouseplantid = p.polyhouseplantid)
-- SET p.bed_verify = b.bed_verify, p.bed_verifyby = b.bed_verifyby, p.bed_verifyat = b.bed_verifyat,
--     p.updated_at = NOW(), p.updated_by = 'Undo unverify SQL'
-- WHERE b.stockorder_no = @stk;
-- SET SQL_SAFE_UPDATES = 1;
