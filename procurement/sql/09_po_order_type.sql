-- =====================================================================
-- 09_po_order_type.sql
-- Purchase orders are now either a SEED order or an ITEM order (fertilizer, panni, pipes, trays...).
-- Adds proc_po.order_type and fills it for orders that already exist.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @have := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_po' AND COLUMN_NAME = 'order_type');
SET @sql := IF(@have = 0,
    "ALTER TABLE proc_po ADD COLUMN order_type ENUM('SEED','ITEM') NOT NULL DEFAULT 'ITEM' AFTER po_no, ADD INDEX idx_order_type (order_type)",
    "SELECT 'order_type already there' AS note");
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Existing orders: a SEED order when every line is a seed (item linked to Seed Master)
UPDATE proc_po p
SET p.order_type = 'SEED'
WHERE EXISTS (SELECT 1 FROM proc_po_items i WHERE i.po_id = p.po_id)
  AND NOT EXISTS (SELECT 1 FROM proc_po_items i
                  JOIN inventory_purchase_item_master m ON m.item_id = i.item_id
                  WHERE i.po_id = p.po_id AND IFNULL(m.seed_id, '') IN ('', '0'));

SELECT order_type, COUNT(*) AS orders FROM proc_po GROUP BY order_type;

SET SQL_SAFE_UPDATES = @old_safe_updates;
