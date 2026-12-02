-- =====================================================================
-- 17_grn_remark_discount.sql
-- Goods Received: a remark on every item line, and a discount on the whole receipt (percent or amount).
--   proc_grn_items.remark          note for this item on this receipt
--   proc_grn_items.discount_amount this line's share of the receipt discount (returns take it off too)
--   proc_grn.subtotal              value of the lines before the receipt discount
--   proc_grn.discount_type         'PCT' or 'AMT' (NULL = no discount)
--   proc_grn.discount_value        what was typed: the percent, or the amount
--   proc_grn.discount_amount       the discount in rupees
-- After this, proc_grn.taxable_amount / total_amount = subtotal - discount_amount.
-- Old receipts: subtotal is filled from taxable_amount, no discount.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_grn_items' AND COLUMN_NAME = 'remark');
SET @s := IF(@c = 0, "ALTER TABLE proc_grn_items ADD COLUMN remark VARCHAR(300) NULL AFTER reject_reason",
             "SELECT 'proc_grn_items.remark already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_grn_items' AND COLUMN_NAME = 'discount_amount');
SET @s := IF(@c = 0, "ALTER TABLE proc_grn_items ADD COLUMN discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER taxable_amount",
             "SELECT 'proc_grn_items.discount_amount already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_grn' AND COLUMN_NAME = 'subtotal');
SET @s := IF(@c = 0, "ALTER TABLE proc_grn ADD COLUMN subtotal DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER status,
                        ADD COLUMN discount_type ENUM('PCT','AMT') NULL AFTER subtotal,
                        ADD COLUMN discount_value DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER discount_type,
                        ADD COLUMN discount_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER discount_value",
             "SELECT 'proc_grn.subtotal / discount columns already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Old receipts (no discount yet): subtotal = their value
UPDATE proc_grn SET subtotal = taxable_amount WHERE subtotal = 0 AND discount_amount = 0 AND taxable_amount <> 0;

SHOW COLUMNS FROM proc_grn LIKE 'subtotal';
SHOW COLUMNS FROM proc_grn LIKE 'discount%';
SHOW COLUMNS FROM proc_grn_items LIKE 'remark';
SHOW COLUMNS FROM proc_grn_items LIKE 'discount_amount';

SET SQL_SAFE_UPDATES = @old_safe_updates;
