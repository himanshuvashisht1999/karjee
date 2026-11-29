-- =====================================================================
-- 10_stock_three_decimals.sql
-- Stock quantities were kept with 2 decimals (DECIMAL(15,2)) while units like KG / LTR allow 3 (0.333 KG).
-- The database rounded 0.333 to 0.33 without telling, so giving out or cancelling 0.333 later failed
-- with "Not enough stock". Widens both stock columns to 3 decimals. Existing values are kept as they are.
-- Shared with the old purchaseorder module, which only gets more precision. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

ALTER TABLE inventory_stock_location   MODIFY quantity   DECIMAL(15,3) DEFAULT 0.000;
ALTER TABLE inventory_transactions_log MODIFY qty_change DECIMAL(15,3) NOT NULL;

SELECT table_name, column_name, column_type FROM information_schema.COLUMNS
WHERE table_schema = DATABASE() AND table_name IN ('inventory_stock_location', 'inventory_transactions_log')
  AND column_name IN ('quantity', 'qty_change');

SET SQL_SAFE_UPDATES = @old_safe_updates;
