-- =====================================================================
-- 01  Inventory: keep ITEM id and SEED id in separate columns + new columns
-- Database : karjeefarm
-- Safe to run more than once (every change checks first). Only structure is
-- changed, plus one harmless fill (stock rows get item_id = seed_id where it
-- was empty, because until now inventory_stock_location.seed_id held the
-- ITEM id).
--
-- Why    : one column (seed_id) held two kinds of number. Manual orders saved the
--          item master id in it, orders from "System Generated PO Demand" saved
--          the seed_master SeedID. The two number ranges overlap, so demand orders
--          showed and received the WRONG item (e.g. Cauliflower White Crystal was
--          received as "Conika 300g").
--          From now on:
--            item_id = inventory_purchase_item_master.item_id  (what we stock)
--            seed_id = seed_master.SeedID                       (only for seed items)
--
-- Changes:
--   inventory_purchase_order_items  + item_id, seed_id may be empty
--   inventory_purchase_receipt_items+ po_item_id (which order line was received)
--   inventory_purchase_orders       + completed_by, completed_at ("order complete" tick)
--   inventory_stock_location        primary key (seed_id, location) -> (item_id, location)
--   inventory_transactions_log      seed_id may be empty
--   inventory_transfer_items        + master_item_id (its own column item_id is the row id),
--                                   seed_id may be empty
--   inventory_purchase_demand_alerts+ need_packets, stock_qty, on_order_qty
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
--   Run 01 first, then 02 (data fix), together with the code deploy.
-- =====================================================================

USE karjeefarm;

DROP PROCEDURE IF EXISTS inv01_add_col;
DROP PROCEDURE IF EXISTS inv01_run;

DELIMITER $$

CREATE PROCEDURE inv01_add_col(IN p_table VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_col   VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_ddl   TEXT        CHARACTER SET utf8mb4)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col) THEN
        SET @inv01_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN ', p_ddl);
        PREPARE inv01_st FROM @inv01_sql;
        EXECUTE inv01_st;
        DEALLOCATE PREPARE inv01_st;
    END IF;
END$$

CREATE PROCEDURE inv01_run()
BEGIN
    -- order lines: real item id next to the seed id
    CALL inv01_add_col('inventory_purchase_order_items', 'item_id', '`item_id` INT(11) NULL DEFAULT NULL AFTER `po_id`');
    ALTER TABLE inventory_purchase_order_items MODIFY `seed_id` INT(11) NULL DEFAULT NULL;

    -- receipt lines: which order line they belong to
    CALL inv01_add_col('inventory_purchase_receipt_items', 'po_item_id', '`po_item_id` INT(11) NULL DEFAULT NULL AFTER `receipt_id`');

    -- order header: who ticked "order complete" and when
    CALL inv01_add_col('inventory_purchase_orders', 'completed_by', '`completed_by` VARCHAR(100) NULL DEFAULT NULL');
    CALL inv01_add_col('inventory_purchase_orders', 'completed_at', '`completed_at` DATETIME NULL DEFAULT NULL');

    -- stock per location: key on the item, not on the seed column
    IF EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_stock_location'
                 AND CONSTRAINT_NAME = 'PRIMARY' AND COLUMN_NAME = 'seed_id') THEN
        UPDATE inventory_stock_location SET item_id = seed_id WHERE item_id IS NULL OR item_id = 0;
        ALTER TABLE inventory_stock_location
            MODIFY `item_id` INT(11) NOT NULL,
            DROP PRIMARY KEY,
            ADD PRIMARY KEY (`item_id`, `location_id`),
            MODIFY `seed_id` INT(11) NULL DEFAULT NULL;
    END IF;

    -- stock log
    ALTER TABLE inventory_transactions_log MODIFY `seed_id` INT(11) NULL DEFAULT NULL;

    -- transfer lines (their own `item_id` column is the row id, so the item goes in master_item_id)
    CALL inv01_add_col('inventory_transfer_items', 'master_item_id', '`master_item_id` INT(11) NULL DEFAULT NULL AFTER `request_id`');
    ALTER TABLE inventory_transfer_items MODIFY `seed_id` INT(11) NULL DEFAULT NULL;

    -- demand rows: gross need, stock and already-ordered packets
    CALL inv01_add_col('inventory_purchase_demand_alerts', 'need_packets', '`need_packets` INT(11) NULL DEFAULT NULL AFTER `packets_needed`');
    CALL inv01_add_col('inventory_purchase_demand_alerts', 'stock_qty', '`stock_qty` DECIMAL(12,2) NULL DEFAULT NULL AFTER `need_packets`');
    CALL inv01_add_col('inventory_purchase_demand_alerts', 'on_order_qty', '`on_order_qty` DECIMAL(12,2) NULL DEFAULT NULL AFTER `stock_qty`');
END$$

DELIMITER ;

-- ---------- CHECK FIRST: stock rows that would clash on the new key (should be none) ----------
SELECT 'CLASH (must be empty)' AS step, COALESCE(NULLIF(item_id, 0), seed_id) AS item_id, location_id, COUNT(*) AS rows_found
FROM inventory_stock_location
GROUP BY COALESCE(NULLIF(item_id, 0), seed_id), location_id
HAVING COUNT(*) > 1;

CALL inv01_run();

DROP PROCEDURE IF EXISTS inv01_add_col;
DROP PROCEDURE IF EXISTS inv01_run;

-- ---------- CHECK ----------
SELECT 'DONE' AS step, TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'inventory_purchase_order_items'   AND COLUMN_NAME IN ('item_id', 'seed_id'))
    OR (TABLE_NAME = 'inventory_purchase_receipt_items' AND COLUMN_NAME = 'po_item_id')
    OR (TABLE_NAME = 'inventory_purchase_orders'        AND COLUMN_NAME IN ('completed_by', 'completed_at'))
    OR (TABLE_NAME = 'inventory_stock_location'         AND COLUMN_NAME IN ('item_id', 'seed_id'))
    OR (TABLE_NAME = 'inventory_transactions_log'       AND COLUMN_NAME = 'seed_id')
    OR (TABLE_NAME = 'inventory_transfer_items'         AND COLUMN_NAME IN ('master_item_id', 'seed_id'))
    OR (TABLE_NAME = 'inventory_purchase_demand_alerts' AND COLUMN_NAME IN ('need_packets', 'stock_qty', 'on_order_qty')))
ORDER BY TABLE_NAME, COLUMN_NAME;
