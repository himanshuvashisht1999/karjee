-- =====================================================================
-- 04_received_status_opensale.sql
-- Open Sale Demand: trays received at the open sale centre get status 'OpenSale' in krf_polyhouse_plant_details
-- (status, workingstatus, growth_stage) (user, 2026-12-07). Until now they kept 'Move for Opensale' after receiving.
--
-- 1. 'OpenSale' is added at the END of the value list of status / workingstatus / growth_stage, only where the column
--    is an ENUM and the value is not there yet. All other values stay the same and in the same order; the column keeps
--    its character set, collation, NULL / NOT NULL, default and comment. Appending a value at the end of an ENUM is an
--    instant change on MariaDB 10.3+ / MySQL 8 (no table copy); on older servers it rebuilds the table: run at a quiet time.
-- 2. Trays already received on Open Sale Demand (krf_opensale_demand_loading state 'Received') that still have status
--    'Move for Opensale' and are still in open sale stock (krf_opensale_stocks status 'OpenSale') get 'OpenSale' too.
--    Trays sold, returned or moved since then are not touched.
--
-- DATABASE: karjeefarm. Run AFTER 03 and BEFORE the new code. Safe to run more than once. No fixed ids.
-- MySQL Workbench: Execute all (Ctrl+Shift+Enter) with no text selected.
-- =====================================================================

USE karjeefarm;
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- 1. 'OpenSale' in the ENUM lists (only if missing). Same statement for each column; @c = column name.
SET @c := 'status';
SET @col := NULL, @dt := NULL, @cs := NULL, @co := NULL, @nul := NULL, @def := NULL, @cmt := NULL;
SELECT COLUMN_TYPE, DATA_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
  INTO @col, @dt, @cs, @co, @nul, @def, @cmt
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = @c;
SET @sql := IF(@col IS NULL OR @dt <> 'enum' OR @col LIKE '%''OpenSale''%',
    CONCAT('SELECT ''', @c, ': not an ENUM or already has OpenSale - nothing to do'' AS info'),
    CONCAT('ALTER TABLE krf_polyhouse_plant_details MODIFY COLUMN `', @c, '` ',
           LEFT(@col, CHAR_LENGTH(@col) - 1), ',''OpenSale'') CHARACTER SET ', @cs, ' COLLATE ', @co,
           IF(@nul = 'YES', ' NULL', ' NOT NULL'),
           IF(@def IS NULL OR @def = 'NULL', IF(@nul = 'YES', ' DEFAULT NULL', ''),
              CONCAT(' DEFAULT ', IF(LEFT(@def, 1) = '''', @def, QUOTE(@def)))),
           IF(IFNULL(@cmt, '') = '', '', CONCAT(' COMMENT ', QUOTE(@cmt)))));
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := 'workingstatus';
SET @col := NULL, @dt := NULL, @cs := NULL, @co := NULL, @nul := NULL, @def := NULL, @cmt := NULL;
SELECT COLUMN_TYPE, DATA_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
  INTO @col, @dt, @cs, @co, @nul, @def, @cmt
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = @c;
SET @sql := IF(@col IS NULL OR @dt <> 'enum' OR @col LIKE '%''OpenSale''%',
    CONCAT('SELECT ''', @c, ': not an ENUM or already has OpenSale - nothing to do'' AS info'),
    CONCAT('ALTER TABLE krf_polyhouse_plant_details MODIFY COLUMN `', @c, '` ',
           LEFT(@col, CHAR_LENGTH(@col) - 1), ',''OpenSale'') CHARACTER SET ', @cs, ' COLLATE ', @co,
           IF(@nul = 'YES', ' NULL', ' NOT NULL'),
           IF(@def IS NULL OR @def = 'NULL', IF(@nul = 'YES', ' DEFAULT NULL', ''),
              CONCAT(' DEFAULT ', IF(LEFT(@def, 1) = '''', @def, QUOTE(@def)))),
           IF(IFNULL(@cmt, '') = '', '', CONCAT(' COMMENT ', QUOTE(@cmt)))));
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @c := 'growth_stage';
SET @col := NULL, @dt := NULL, @cs := NULL, @co := NULL, @nul := NULL, @def := NULL, @cmt := NULL;
SELECT COLUMN_TYPE, DATA_TYPE, CHARACTER_SET_NAME, COLLATION_NAME, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT
  INTO @col, @dt, @cs, @co, @nul, @def, @cmt
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = @c;
SET @sql := IF(@col IS NULL OR @dt <> 'enum' OR @col LIKE '%''OpenSale''%',
    CONCAT('SELECT ''', @c, ': not an ENUM or already has OpenSale - nothing to do'' AS info'),
    CONCAT('ALTER TABLE krf_polyhouse_plant_details MODIFY COLUMN `', @c, '` ',
           LEFT(@col, CHAR_LENGTH(@col) - 1), ',''OpenSale'') CHARACTER SET ', @cs, ' COLLATE ', @co,
           IF(@nul = 'YES', ' NULL', ' NOT NULL'),
           IF(@def IS NULL OR @def = 'NULL', IF(@nul = 'YES', ' DEFAULT NULL', ''),
              CONCAT(' DEFAULT ', IF(LEFT(@def, 1) = '''', @def, QUOTE(@def)))),
           IF(IFNULL(@cmt, '') = '', '', CONCAT(' COMMENT ', QUOTE(@cmt)))));
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 2. trays already received: 'Move for Opensale' -> 'OpenSale' (only those still in open sale stock)
UPDATE krf_polyhouse_plant_details p
JOIN krf_opensale_demand_loading l ON l.polyhouseplantid = p.polyhouseplantid AND l.state = 'Received'
JOIN krf_opensale_stocks s ON s.polyhouseplantid = p.polyhouseplantid AND s.status = 'OpenSale'
SET p.status = 'OpenSale', p.workingstatus = 'OpenSale', p.growth_stage = 'OpenSale',
    p.movementremark = CONCAT(COALESCE(p.movementremark, ''), IF(COALESCE(p.movementremark, '') = '', '', '\n'),
        '[Moved to ''OpenSale'' | received earlier on open sale demand ', l.demand_no, ' | sql 04 on ', DATE_FORMAT(NOW(), '%d-%b-%Y %h:%i %p'), ']')
WHERE p.status = 'Move for Opensale';
SELECT ROW_COUNT() AS received_trays_set_to_opensale;

SET SQL_SAFE_UPDATES = @old_safe_updates;

-- Check: each must show 1 (or the column is not an ENUM)
SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE LIKE '%''OpenSale''%' AS has_opensale
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details'
  AND COLUMN_NAME IN ('status', 'workingstatus', 'growth_stage');
