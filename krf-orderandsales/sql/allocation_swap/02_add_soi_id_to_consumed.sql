-- 02: krf_productionorder_consumed.soi_id = the order line (krf_sales_order_items.id) this allocation belongs to.
-- Needed because one order (psono) can have the same product on several lines with different delivery dates.
-- Safe to run twice (adds the column / index only if missing). Works on MySQL and MariaDB.
USE karjeefarm;

SET @col := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_productionorder_consumed' AND COLUMN_NAME = 'soi_id');
SET @sql := IF(@col = 0,
    'ALTER TABLE krf_productionorder_consumed ADD COLUMN soi_id INT NULL DEFAULT NULL COMMENT ''krf_sales_order_items.id of the order line'' AFTER sono',
    'SELECT ''soi_id already exists''');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_productionorder_consumed' AND INDEX_NAME = 'idx_poc_soi_id');
SET @sql := IF(@idx = 0,
    'ALTER TABLE krf_productionorder_consumed ADD INDEX idx_poc_soi_id (soi_id)',
    'SELECT ''idx_poc_soi_id already exists''');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;
