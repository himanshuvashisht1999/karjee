-- =====================================================================
-- 21_send_to_polyhouse.sql
-- Grafted trays: grafting unit sends them to a polyhouse, the polyhouse receives them on beds.
--
-- DATABASE: karjeefarm. Run BEFORE the new code (send_polyhouse.php / receive_grafting.php).
-- Safe to run more than once. No fixed ids. No existing data is changed.
--
-- 1. krf_polyhouse_plant_details.status gets ONE new value at the END of its list:
--      'Move for Polyhouse' = grafted tray sent from the grafting unit, not received in the polyhouse yet.
--    All other values stay the same and in the same order (only added when it is not there yet).
--    Appending a value at the end of an ENUM is an instant change on MariaDB 10.3+ / MySQL 8 (no table copy);
--    on older servers it rebuilds the table: run it at a quiet time.
-- 2. krf_graft_poly_send       one row per Save on "Send to Polyhouse": order + rack + level -> location + polyhouse
-- 3. krf_graft_poly_send_tray  one row per tray sent (state: Sent / Received / Short / Back to rack / Lost)
-- 4. krf_graft_poly_receipt    one row per Save on "Receive from Grafting" (order + polyhouse, trays sent / received)
-- 5. krf_graft_poly_receipt_bed  trays put on each bed by that receipt
-- =====================================================================

USE karjeefarm;

-- 1. new status value 'Move for Polyhouse' (only if missing)
-- keeps the column's own character set / collation, NOT NULL and default 'Polyhouse'
SELECT COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME INTO @col, @cs, @co
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = 'status';
SET @sql := IF(@col IS NULL OR @col LIKE '%''Move for Polyhouse''%',
    'SELECT ''status already has Move for Polyhouse (or table missing): nothing to do'' AS info',
    CONCAT('ALTER TABLE krf_polyhouse_plant_details MODIFY COLUMN `status` ',
           LEFT(@col, CHAR_LENGTH(@col) - 1), ',''Move for Polyhouse'') CHARACTER SET ', @cs, ' COLLATE ', @co,
           ' NOT NULL DEFAULT ''Polyhouse'''));
PREPARE st FROM @sql;
EXECUTE st;
DEALLOCATE PREPARE st;

-- 2. sends
CREATE TABLE IF NOT EXISTS krf_graft_poly_send (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    send_no             VARCHAR(30)  NOT NULL,
    projectid           INT          NOT NULL,
    grafting_unit_id    INT          NOT NULL,
    grafting_unit_name  VARCHAR(150) DEFAULT NULL,
    from_locationid     VARCHAR(45)  DEFAULT NULL,
    bedrackname         VARCHAR(100) DEFAULT NULL,
    shelf_level         VARCHAR(20)  DEFAULT NULL,
    stockorder_no       VARCHAR(100) NOT NULL,
    productid           VARCHAR(45)  DEFAULT NULL,
    product_name        VARCHAR(255) DEFAULT NULL,
    to_locationid       VARCHAR(45)  NOT NULL,
    to_polyhouseid      INT          NOT NULL,
    to_polyhouse_name   VARCHAR(150) DEFAULT NULL,
    trays               INT          NOT NULL DEFAULT 0,
    plants              INT          NOT NULL DEFAULT 0,
    received_trays      INT          NOT NULL DEFAULT 0,
    received_plants     INT          NOT NULL DEFAULT 0,
    short_trays         INT          NOT NULL DEFAULT 0,
    status              VARCHAR(20)  NOT NULL DEFAULT 'Sent' COMMENT 'Sent / Received / Short / Closed / Cancelled',
    scanned_barcode     VARCHAR(50)  DEFAULT NULL,
    sent_by             VARCHAR(150) DEFAULT NULL,
    sent_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    received_at         DATETIME     DEFAULT NULL,
    short_action        VARCHAR(20)  DEFAULT NULL COMMENT 'Back to rack / Lost',
    short_by            VARCHAR(150) DEFAULT NULL,
    short_at            DATETIME     DEFAULT NULL,
    remark              VARCHAR(500) DEFAULT NULL,
    updated_by          VARCHAR(150) DEFAULT NULL,
    updated_at          DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gps_no (projectid, send_no),
    KEY idx_gps_to (projectid, to_polyhouseid, status),
    KEY idx_gps_order (projectid, stockorder_no),
    KEY idx_gps_sent (projectid, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. trays of each send
CREATE TABLE IF NOT EXISTS krf_graft_poly_send_tray (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    send_id           INT UNSIGNED NOT NULL,
    projectid         INT          NOT NULL,
    polyhouseplantid  INT          NOT NULL,
    barcode           VARCHAR(50)  DEFAULT NULL,
    plants            INT          NOT NULL DEFAULT 0,
    state             VARCHAR(20)  NOT NULL DEFAULT 'Sent' COMMENT 'Sent / Received / Short / Back to rack / Lost',
    receipt_id        INT UNSIGNED DEFAULT NULL,
    to_bed            VARCHAR(100) DEFAULT NULL,
    received_at       DATETIME     DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_gpst_send (send_id, state),
    KEY idx_gpst_tray (polyhouseplantid),
    KEY idx_gpst_barcode (projectid, barcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. receipts
CREATE TABLE IF NOT EXISTS krf_graft_poly_receipt (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    projectid        INT          NOT NULL,
    stockorder_no    VARCHAR(100) NOT NULL,
    polyhouseid      INT          NOT NULL,
    polyhouse_name   VARCHAR(150) DEFAULT NULL,
    locationid       VARCHAR(45)  DEFAULT NULL,
    sent_trays       INT          NOT NULL DEFAULT 0,
    received_trays   INT          NOT NULL DEFAULT 0,
    received_plants  INT          NOT NULL DEFAULT 0,
    short_trays      INT          NOT NULL DEFAULT 0,
    scanned_barcode  VARCHAR(50)  DEFAULT NULL,
    remark           VARCHAR(500) DEFAULT NULL,
    received_by      VARCHAR(150) DEFAULT NULL,
    received_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_gpr_ph (projectid, polyhouseid, received_at),
    KEY idx_gpr_order (projectid, stockorder_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. beds of each receipt
CREATE TABLE IF NOT EXISTS krf_graft_poly_receipt_bed (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_id  INT UNSIGNED NOT NULL,
    bed_no      VARCHAR(100) NOT NULL,
    trays       INT          NOT NULL DEFAULT 0,
    plants      INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_gprb_receipt (receipt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COLUMN_TYPE LIKE '%''Move for Polyhouse''%' AS status_has_move_for_polyhouse
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details' AND COLUMN_NAME = 'status';
SELECT TABLE_NAME FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'krf\_graft\_poly\_%';
