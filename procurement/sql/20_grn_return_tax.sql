-- =====================================================================
-- 20_grn_return_tax.sql
-- GST on Goods Received and Returns to Vendor (prices are entered without GST; GST is added on top).
--   proc_grn          tax_type (INTRA = CGST + SGST, INTER = IGST), cgst_amount, sgst_amount, igst_amount, round_off
--   proc_grn_items    hsn_code, cgst_amount, sgst_amount, igst_amount
--   proc_return       cgst_amount, sgst_amount, igst_amount
--   proc_return_items hsn_code, cgst_amount, sgst_amount, igst_amount
-- Purchase orders already have these columns (proc_po / proc_po_items).
-- Old receipts get the tax type of their order; their GST stays 0 (it was not used before).
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_grn' AND COLUMN_NAME = 'tax_type');
SET @s := IF(@c = 0, "ALTER TABLE proc_grn ADD COLUMN tax_type ENUM('INTRA','INTER') NULL AFTER discount_amount,
                        ADD COLUMN cgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER gst_amount,
                        ADD COLUMN sgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER cgst_amount,
                        ADD COLUMN igst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER sgst_amount,
                        ADD COLUMN round_off DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER igst_amount",
             "SELECT 'proc_grn tax columns already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_grn_items' AND COLUMN_NAME = 'hsn_code');
SET @s := IF(@c = 0, "ALTER TABLE proc_grn_items ADD COLUMN hsn_code VARCHAR(8) NULL AFTER item_id,
                        ADD COLUMN cgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER gst_pct,
                        ADD COLUMN sgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER cgst_amount,
                        ADD COLUMN igst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER sgst_amount",
             "SELECT 'proc_grn_items tax columns already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_return' AND COLUMN_NAME = 'cgst_amount');
SET @s := IF(@c = 0, "ALTER TABLE proc_return ADD COLUMN cgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER gst_amount,
                        ADD COLUMN sgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER cgst_amount,
                        ADD COLUMN igst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER sgst_amount",
             "SELECT 'proc_return tax columns already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_return_items' AND COLUMN_NAME = 'hsn_code');
SET @s := IF(@c = 0, "ALTER TABLE proc_return_items ADD COLUMN hsn_code VARCHAR(8) NULL AFTER item_id,
                        ADD COLUMN cgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER gst_pct,
                        ADD COLUMN sgst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER cgst_amount,
                        ADD COLUMN igst_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER sgst_amount",
             "SELECT 'proc_return_items tax columns already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Old receipts: tax type of their order
UPDATE proc_grn g JOIN proc_po p ON p.po_id = g.po_id SET g.tax_type = p.tax_type WHERE g.tax_type IS NULL;

SHOW COLUMNS FROM proc_grn LIKE '%gst_amount';
SHOW COLUMNS FROM proc_grn_items LIKE 'hsn_code';
SHOW COLUMNS FROM proc_return LIKE '%gst_amount';
SHOW COLUMNS FROM proc_return_items LIKE 'hsn_code';

SET SQL_SAFE_UPDATES = @old_safe_updates;
