-- =====================================================================
-- 05  Inventory: category type (Seed / Item) + seed pack columns
-- Database : karjeefarm
-- Run AFTER 01-04. Safe to run more than once (every change checks first).
-- Structure only, plus the starting type of each category (set only the
-- first time the column is added; afterwards the Item Master decides).
--
-- Changes:
--   plant_category_master            + category_type  'SEED' or 'ITEM'
--        SEED = every item in it is a seed pack and must be linked to a seed in seed_master.
--        ITEM = never linked to a seed. Sub categories and items follow their main category.
--        Starting type: SEED when the category has seeds, plant products or seed-linked items,
--        is one of the plant groups, or has "seed" in its name; "other" is always ITEM;
--        everything else ITEM.
--   inventory_purchase_item_master   + is_main_pack   1 = the pack demand orders buy for this seed.
--                                                     Its seeds per packet (pack_qty) and weight
--                                                     go to seed_master.CountPerPackate /
--                                                     WeightPerPacket, which the demand uses.
--                                    + pack_weight_g  weight of one packet in grams (seed packs)
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
-- Then run 06_fix_seed_items.sql (dry run first).
-- =====================================================================

USE karjeefarm;

SET @OLD_SQL_SAFE_UPDATES = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

DROP PROCEDURE IF EXISTS inv05_add_col;
DROP PROCEDURE IF EXISTS inv05_run;

DELIMITER $$

CREATE PROCEDURE inv05_add_col(IN p_table VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_col   VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_ddl   TEXT        CHARACTER SET utf8mb4,
                               OUT p_added TINYINT)
BEGIN
    SET p_added = 0;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col) THEN
        SET @inv05_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN ', p_ddl);
        PREPARE inv05_st FROM @inv05_sql;
        EXECUTE inv05_st;
        DEALLOCATE PREPARE inv05_st;
        SET p_added = 1;
    END IF;
END$$

CREATE PROCEDURE inv05_run()
BEGIN
    DECLARE v_added TINYINT DEFAULT 0;

    CALL inv05_add_col('plant_category_master', 'category_type',
        '`category_type` VARCHAR(10) NOT NULL DEFAULT ''ITEM'' AFTER `CategoryName`', v_added);
    IF v_added = 1 THEN
        UPDATE plant_category_master c
        SET c.category_type = 'SEED'
        WHERE LOWER(TRIM(COALESCE(c.CategoryName, ''))) NOT IN ('other', 'others')
          AND (   EXISTS (SELECT 1 FROM seed_master s WHERE s.CategoryID = c.CategoryID)
               OR EXISTS (SELECT 1 FROM product_master p WHERE p.CategoryId = c.CategoryID)
               OR EXISTS (SELECT 1 FROM inventory_purchase_item_master i
                          WHERE i.category_id = c.CategoryID
                            AND i.seed_id REGEXP '^[0-9]+$' AND i.seed_id + 0 > 0)
               OR c.CategoryName IN ('Aquatic Plants', 'Climbers / Creepers', 'Indoor / Potted Plants',
                                     'Medicinal Plants', 'Seasonal / Annual', 'Seeds & Planting Material',
                                     'Timber Plants', 'Wild / Native Plants', 'Flowering Plants',
                                     'Fruit-bearing Plants', 'ROOTSTOCK')
               OR LOWER(c.CategoryName) LIKE '%seed%');
    END IF;

    CALL inv05_add_col('inventory_purchase_item_master', 'is_main_pack',
        '`is_main_pack` TINYINT(1) NOT NULL DEFAULT 0 AFTER `seed_id`', v_added);
    CALL inv05_add_col('inventory_purchase_item_master', 'pack_weight_g',
        '`pack_weight_g` DECIMAL(12,3) NULL DEFAULT NULL AFTER `pack_qty`', v_added);
END$$

DELIMITER ;

CALL inv05_run();

DROP PROCEDURE IF EXISTS inv05_add_col;
DROP PROCEDURE IF EXISTS inv05_run;

-- ---------- check ----------
SELECT c.CategoryID, c.CategoryName, c.category_type,
       (SELECT COUNT(*) FROM seed_master s WHERE s.CategoryID = c.CategoryID) AS seeds,
       (SELECT COUNT(*) FROM inventory_purchase_item_master i WHERE i.category_id = c.CategoryID) AS items,
       (SELECT COUNT(*) FROM inventory_purchase_item_master i
        WHERE i.category_id = c.CategoryID AND i.seed_id REGEXP '^[0-9]+$' AND i.seed_id + 0 > 0) AS seed_linked_items
FROM plant_category_master c
ORDER BY c.category_type, c.CategoryName;

SET SQL_SAFE_UPDATES = @OLD_SQL_SAFE_UPDATES;
