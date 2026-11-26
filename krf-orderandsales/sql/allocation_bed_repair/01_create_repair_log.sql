-- =====================================================================
-- 01_create_repair_log.sql
-- Log table for the "Allocation Bed Repair" page (krf-orderandsales/allocation_bed_repair.php).
-- Every fix made on that page stores the row's old values here, so it can be undone.
--
-- DATABASE: karjeefarm   (USE karjeefarm;)
-- Safe to run more than once. The page also creates this table by itself if it is missing.
-- =====================================================================

CREATE TABLE IF NOT EXISTS krf_readystock_allocation_repair_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    repair_no VARCHAR(40) NOT NULL,
    rsa_id BIGINT NOT NULL,
    psono VARCHAR(100) NULL,
    productid VARCHAR(100) NULL,
    action VARCHAR(30) NOT NULL,
    old_values LONGTEXT NULL,
    new_values LONGTEXT NULL,
    basis VARCHAR(40) NULL,
    fixed_by VARCHAR(255) NULL,
    fixed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    undone_by VARCHAR(255) NULL,
    undone_at DATETIME NULL,
    KEY idx_repair_no (repair_no),
    KEY idx_rsa (rsa_id),
    KEY idx_psono (psono)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Check: table exists (1 row)
SHOW TABLES LIKE 'krf_readystock_allocation_repair_log';
