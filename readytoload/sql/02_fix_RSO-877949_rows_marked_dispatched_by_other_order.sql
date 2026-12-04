-- =====================================================================
-- 02_fix_RSO-877949_rows_marked_dispatched_by_other_order.sql
-- Database : karjeefarm   (live)
-- Batch    : RSO-877949  (Grafted-Brinjal, VNR 212 (SOLATO), PH NO 03 / Bed-15)
--
-- PROBLEM (checked on live 04-Dec-2026)
--   At 14:21:32 invoice KF/26-27/879 (order KF-PS-02162) was marked
--   Dispatched in Ready to Load. The code looked for bed rows by BATCH only,
--   so it also took the open bed rows of two OTHER orders on the same batch
--   and set them to status 'dispatched' with 0 plants:
--     - KF-PS-00940 (invoice KF/26-27/878, 500 plants, 4 trays loaded)
--         -> now "Status Update Blocked: allocated 8 vs loaded 4"
--     - KF-PS-02249 (3,000 plants, 24 trays, not loaded yet)
--         -> also got invoice number KF/26-27/879 written on it
--   Code fixed in readytoload/model/readytoload_model.php (bed row must
--   belong to the same order).
--
-- THIS SCRIPT puts the two rows back:
--   KF-PS-00940 row: status readytoload, 500 plants (invoice 878 = 500)
--   KF-PS-02249 row: status allocated, 3,000 plants, wrong invoice 879 removed
--   (plants = krf_productionorder_consumed open row of each order on this batch)
--
--   Rows are found by order + batch + damaged state (no ids), so it is
--   safe to run twice. Backup table: zbk_rso877949_alloc (drop after a few days).
--
-- HOW TO RUN (MySQL Workbench)
--   Run the whole file with Ctrl+Shift+Enter, no text selected.
--   It ends with ROLLBACK: look at the CHECK results first. If they are
--   right, change ROLLBACK at the bottom to COMMIT and run again.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS zbk_rso877949_alloc AS
SELECT NOW() AS backup_at, rsa.* FROM krf_readystock_allocation rsa WHERE 1 = 0;

INSERT INTO zbk_rso877949_alloc
SELECT NOW(), rsa.* FROM krf_readystock_allocation rsa
WHERE rsa.stockorder_no = 'RSO-877949'
  AND rsa.psono IN ('KF-PS-00940', 'KF-PS-02249')
  AND rsa.status = 'dispatched' AND IFNULL(rsa.allocate_ordqty, 0) = 0
  AND (rsa.tedit IS NULL OR rsa.tedit = '');

START TRANSACTION;

-- CHECK 1 (before): expect 2 rows, both dispatched with 0 plants
SELECT id, psono, stockorder_no, allocate_ordqty, healthyplant, dispatchqty, status, invoice_number, invoice_date, updated_by, updated_at
FROM krf_readystock_allocation
WHERE stockorder_no = 'RSO-877949' AND psono IN ('KF-PS-00940', 'KF-PS-02249', 'KF-PS-02162')
  AND (tedit IS NULL OR tedit = '');

-- 1. KF-PS-00940: back to Ready to Load, 500 plants (keeps its own invoice 878)
UPDATE krf_readystock_allocation
SET status = 'readytoload', allocate_ordqty = 500, healthyplant = 500, dispatchqty = 0,
    teditremark = 'Restored 04-Dec-2026: wrongly set dispatched by dispatch of KF/26-27/879 (KF-PS-02162)',
    updated_at = NOW()
WHERE stockorder_no = 'RSO-877949' AND psono = 'KF-PS-00940'
  AND status = 'dispatched' AND IFNULL(allocate_ordqty, 0) = 0
  AND invoice_number = 'KF/26-27/878'
  AND (tedit IS NULL OR tedit = '');

-- 2. KF-PS-02249: back to allocated, 3,000 plants, remove the other order's invoice number
UPDATE krf_readystock_allocation
SET status = 'allocated', allocate_ordqty = 3000, healthyplant = 3000, dispatchqty = 0,
    invoice_number = NULL, invoice_date = NULL,
    teditremark = 'Restored 04-Dec-2026: wrongly set dispatched by dispatch of KF/26-27/879 (KF-PS-02162)',
    updated_at = NOW()
WHERE stockorder_no = 'RSO-877949' AND psono = 'KF-PS-02249'
  AND status = 'dispatched' AND IFNULL(allocate_ordqty, 0) = 0
  AND invoice_number = 'KF/26-27/879'
  AND (tedit IS NULL OR tedit = '');

-- CHECK 2 (after): KF-PS-00940 readytoload 500, KF-PS-02249 allocated 3000, KF-PS-02162 dispatched 500 (unchanged)
SELECT id, psono, stockorder_no, allocate_ordqty, healthyplant, dispatchqty, status, invoice_number, invoice_date
FROM krf_readystock_allocation
WHERE stockorder_no = 'RSO-877949' AND psono IN ('KF-PS-00940', 'KF-PS-02249', 'KF-PS-02162')
  AND (tedit IS NULL OR tedit = '');

ROLLBACK;
-- COMMIT;
