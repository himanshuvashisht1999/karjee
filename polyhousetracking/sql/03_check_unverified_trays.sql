-- =====================================================================
-- CHECK ONLY (read-only, changes nothing)
-- Why do trays of one stock order still show "already verified" /
-- PH NO 07 on Physical Tray Verification after 02_unverify_stockorder_trays.sql?
--
-- Run on LIVE in MySQL Workbench, whole file (Ctrl+Shift+Enter).
-- Send back the result of each step.
-- =====================================================================

USE karjeefarm;
SET @stk = CONVERT('KFP9799' USING latin1) COLLATE latin1_swedish_ci;

-- STEP A: Was the unverify really saved?
-- 02_unverify ends with ROLLBACK. If it was never changed to COMMIT,
-- backup_rows = 0 and still_verified > 0 here.
SELECT
  (SELECT COUNT(*) FROM bkp_unverify_trays WHERE stockorder_no = @stk) AS backup_rows,
  COUNT(*) AS active_trays,
  SUM(NULLIF(TRIM(bed_verify),'') IS NOT NULL) AS still_verified,
  SUM(NULLIF(TRIM(bed_verify),'') IS NULL)     AS unverified
FROM krf_polyhouse_plant_details
WHERE stockorder_no = @stk
  AND (tedit IS NULL OR tedit = '')
  AND IFNULL(status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock');

-- STEP B: Where do this order's trays sit now (polyhouse / bed / verified)?
SELECT p.polyhouseid, ph.polyhousename, IFNULL(NULLIF(p.bed_no,''),'(empty)') AS bed_no,
       NULLIF(TRIM(p.bed_verify),'') IS NOT NULL AS is_verified,
       COUNT(*) AS trays, MAX(p.bed_verifyat) AS last_verified, MAX(p.updated_by) AS last_updated_by
FROM krf_polyhouse_plant_details p
LEFT JOIN krf_polyhouse_master ph ON ph.polyhouseid = p.polyhouseid
WHERE p.stockorder_no = @stk
  AND (p.tedit IS NULL OR p.tedit = '')
  AND IFNULL(p.status,'') IN ('Polyhouse','Readytosale','Ready to sale','ReadyToSale','OpenStock','Open Stock')
GROUP BY p.polyhouseid, ph.polyhousename, bed_no, is_verified
ORDER BY p.polyhouseid, bed_no;

-- STEP C: Same barcode used by MORE THAN ONE active row.
-- The scan screen picks ONE row per barcode with no order (LIMIT 1).
-- If a barcode of this order also has another active row (old order,
-- duplicate insert), the screen may show that other row: its PH / bed /
-- "already verified", even though this order's row is unverified.
SELECT p.barcode, p.polyhouseplantid, p.stockorder_no, p.projectid,
       p.polyhouseid, ph.polyhousename, p.bed_no, p.status,
       p.bed_verify, p.bed_verifyby, p.created_at, p.updated_by
FROM krf_polyhouse_plant_details p
LEFT JOIN krf_polyhouse_master ph ON ph.polyhouseid = p.polyhouseid
WHERE (p.tedit IS NULL OR p.tedit = '')
  AND LOWER(REPLACE(p.status,' ','')) IN ('polyhouse','readytosale')
  AND p.barcode IN (
        SELECT barcode FROM (
          SELECT d.barcode
          FROM krf_polyhouse_plant_details d
          WHERE (d.tedit IS NULL OR d.tedit = '')
            AND LOWER(REPLACE(d.status,' ','')) IN ('polyhouse','readytosale')
            AND d.barcode IN (SELECT barcode FROM krf_polyhouse_plant_details WHERE stockorder_no = @stk)
          GROUP BY d.projectid, d.barcode
          HAVING COUNT(*) > 1
        ) dup
      )
ORDER BY p.barcode, p.polyhouseplantid;

-- STEP D: The 10 trays in the screenshot, every row of them (any status).
SELECT p.barcode, p.polyhouseplantid, p.stockorder_no, p.polyhouseid, ph.polyhousename,
       p.bed_no, p.status, p.tedit, p.bed_verify, p.bed_verifyby, p.updated_at, p.updated_by,
       RIGHT(IFNULL(p.remarks,''), 120) AS remarks_end
FROM krf_polyhouse_plant_details p
LEFT JOIN krf_polyhouse_master ph ON ph.polyhouseid = p.polyhouseid
WHERE p.barcode IN ('ZER196','ZER708','ZER197','ZER715','ZER204','ZER716','ZER208','ZER976','ZER982')
ORDER BY p.barcode, p.polyhouseplantid;
