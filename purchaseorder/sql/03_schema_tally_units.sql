-- =====================================================================
-- 03  Inventory: Tally-style item master (units, GST, batches, opening stock)
-- Database : karjeefarm
-- Run AFTER 01 and 02. Safe to run more than once (every change checks first).
-- Structure only, plus reference data for the units (GST unit code, which units
-- can be used for stock items).
--
-- Changes:
--   inventory_uom_master             + uqc       (GST unit code that Tally / GST returns use, e.g. PAC, KGS)
--                                    + for_items (1 = can be chosen as an item's unit; hours / days /
--                                                 acres / trips are not stock units -> 0)
--   inventory_purchase_item_master   + gst_taxability (Taxable / Exempt / Nil Rated). The one GST
--                                                 rate is the existing column tax_percent.
--   inventory_purchase_receipt_items + uom_mode, conversion_factor, base_quantity
--                                                 (bill qty may be in the alternate unit, e.g. Box;
--                                                 stock gets base_quantity = qty x conversion)
--                                    + batch_no, expiry_date (asked on receive when the item keeps them)
--   order + receipt line quantities  DECIMAL(15,2) -> (15,3): MT and CBM allow 3 decimals
--   NEW inventory_opening_stock      opening stock of an item per location (qty in base unit, rate)
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
-- =====================================================================

USE karjeefarm;

DROP PROCEDURE IF EXISTS inv03_add_col;
DROP PROCEDURE IF EXISTS inv03_widen;
DROP PROCEDURE IF EXISTS inv03_run;

DELIMITER $$

CREATE PROCEDURE inv03_add_col(IN p_table VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_col   VARCHAR(64) CHARACTER SET utf8mb4,
                               IN p_ddl   TEXT        CHARACTER SET utf8mb4,
                               OUT p_added TINYINT)
BEGIN
    SET p_added = 0;
    IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col) THEN
        SET @inv03_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN ', p_ddl);
        PREPARE inv03_st FROM @inv03_sql;
        EXECUTE inv03_st;
        DEALLOCATE PREPARE inv03_st;
        SET p_added = 1;
    END IF;
END$$

-- MODIFY a decimal column only while it still has fewer than 3 decimals
CREATE PROCEDURE inv03_widen(IN p_table VARCHAR(64) CHARACTER SET utf8mb4,
                             IN p_col   VARCHAR(64) CHARACTER SET utf8mb4,
                             IN p_ddl   TEXT        CHARACTER SET utf8mb4)
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table AND COLUMN_NAME = p_col
                 AND DATA_TYPE = 'decimal' AND NUMERIC_SCALE < 3) THEN
        SET @inv03_sql = CONCAT('ALTER TABLE `', p_table, '` MODIFY COLUMN ', p_ddl);
        PREPARE inv03_st FROM @inv03_sql;
        EXECUTE inv03_st;
        DEALLOCATE PREPARE inv03_st;
    END IF;
END$$

CREATE PROCEDURE inv03_run()
BEGIN
    DECLARE v_added TINYINT DEFAULT 0;

    -- units: GST unit code + "can be an item unit"
    CALL inv03_add_col('inventory_uom_master', 'uqc', '`uqc` VARCHAR(10) NULL DEFAULT NULL AFTER `uom_symbol`', v_added);
    CALL inv03_add_col('inventory_uom_master', 'for_items', '`for_items` TINYINT(1) NOT NULL DEFAULT 1 AFTER `decimal_places`', v_added);
    IF v_added = 1 THEN
        -- only the first time (afterwards the UOM Master screen decides)
        UPDATE inventory_uom_master SET for_items = 0
        WHERE uom_type = 'TIME' OR uom_code IN ('ACRE', 'HA', 'GUNTHA', 'TRIP');
    END IF;

    -- item: GST taxability (rate stays in tax_percent)
    CALL inv03_add_col('inventory_purchase_item_master', 'gst_taxability', '`gst_taxability` VARCHAR(20) NULL DEFAULT NULL AFTER `hsn_code`', v_added);

    -- receipt lines: unit of the bill line, base quantity, batch, expiry
    CALL inv03_add_col('inventory_purchase_receipt_items', 'uom_mode', '`uom_mode` VARCHAR(10) NULL DEFAULT NULL AFTER `unit_id`', v_added);
    CALL inv03_add_col('inventory_purchase_receipt_items', 'conversion_factor', '`conversion_factor` DECIMAL(15,4) NOT NULL DEFAULT 1.0000 AFTER `uom_mode`', v_added);
    CALL inv03_add_col('inventory_purchase_receipt_items', 'base_quantity', '`base_quantity` DECIMAL(15,3) NULL DEFAULT NULL AFTER `quantity`', v_added);
    CALL inv03_add_col('inventory_purchase_receipt_items', 'batch_no', '`batch_no` VARCHAR(60) NULL DEFAULT NULL AFTER `base_quantity`', v_added);
    CALL inv03_add_col('inventory_purchase_receipt_items', 'expiry_date', '`expiry_date` DATE NULL DEFAULT NULL AFTER `batch_no`', v_added);

    -- quantities with 3 decimals (MT, CBM)
    CALL inv03_widen('inventory_purchase_order_items', 'quantity', '`quantity` DECIMAL(15,3) NOT NULL');
    CALL inv03_widen('inventory_purchase_order_items', 'base_quantity', '`base_quantity` DECIMAL(15,3) NULL DEFAULT 0.000');
    CALL inv03_widen('inventory_purchase_order_items', 'received_qty', '`received_qty` DECIMAL(15,3) NULL DEFAULT 0.000');
    CALL inv03_widen('inventory_purchase_receipt_items', 'quantity', '`quantity` DECIMAL(15,3) NOT NULL');
END$$

DELIMITER ;

CALL inv03_run();

DROP PROCEDURE IF EXISTS inv03_add_col;
DROP PROCEDURE IF EXISTS inv03_widen;
DROP PROCEDURE IF EXISTS inv03_run;

-- opening stock per item and location (qty in the item's base unit)
CREATE TABLE IF NOT EXISTS inventory_opening_stock (
    opening_id  INT(11) NOT NULL AUTO_INCREMENT,
    item_id     INT(11) NOT NULL,
    location_id INT(11) NOT NULL,
    quantity    DECIMAL(15,3) NOT NULL DEFAULT 0.000,
    rate        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    created_by  VARCHAR(100) NULL DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by  VARCHAR(100) NULL DEFAULT NULL,
    updated_at  DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (opening_id),
    UNIQUE KEY uq_opening_item_location (item_id, location_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- GST unit codes (only where still empty)
SET @OLD_SQL_SAFE_UPDATES = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
UPDATE inventory_uom_master
SET uqc = CASE uom_code
        WHEN 'NOS' THEN 'NOS'   WHEN 'PCS' THEN 'PCS'   WHEN 'PKT' THEN 'PAC'   WHEN 'BAG' THEN 'BAG'
        WHEN 'BOX' THEN 'BOX'   WHEN 'BDL' THEN 'BDL'   WHEN 'BTL' THEN 'BTL'   WHEN 'CAN' THEN 'CAN'
        WHEN 'DRUM' THEN 'DRM'  WHEN 'ROLL' THEN 'ROL'  WHEN 'SET' THEN 'SET'   WHEN 'PAIR' THEN 'PRS'
        WHEN 'DOZEN' THEN 'DOZ' WHEN 'KG' THEN 'KGS'    WHEN 'GM' THEN 'GMS'    WHEN 'MT' THEN 'MTS'
        WHEN 'QTL' THEN 'QTL'   WHEN 'LTR' THEN 'LTR'   WHEN 'ML' THEN 'MLT'    WHEN 'CBM' THEN 'CBM'
        WHEN 'MTR' THEN 'MTR'   WHEN 'CM' THEN 'CMS'    WHEN 'SQM' THEN 'SQM'   WHEN 'SQFT' THEN 'SQF'
        WHEN 'UNIT' THEN 'UNT'  ELSE 'OTH' END
WHERE uqc IS NULL OR uqc = '';
SET SQL_SAFE_UPDATES = @OLD_SQL_SAFE_UPDATES;

-- ---------- CHECK ----------
SELECT 'DONE' AS step, TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND ((TABLE_NAME = 'inventory_uom_master'             AND COLUMN_NAME IN ('uqc', 'for_items'))
    OR (TABLE_NAME = 'inventory_purchase_item_master'   AND COLUMN_NAME = 'gst_taxability')
    OR (TABLE_NAME = 'inventory_purchase_receipt_items' AND COLUMN_NAME IN ('uom_mode', 'conversion_factor', 'base_quantity', 'batch_no', 'expiry_date'))
    OR (TABLE_NAME = 'inventory_opening_stock'))
ORDER BY TABLE_NAME, COLUMN_NAME;

SELECT 'UNITS' AS step, uom_code, uom_name, uom_type, uqc, decimal_places, for_items
FROM inventory_uom_master ORDER BY for_items DESC, uom_type, uom_code;
