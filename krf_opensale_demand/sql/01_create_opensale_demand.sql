-- =====================================================================
-- 01_create_opensale_demand.sql
-- Open Sale Demand (new module krf_opensale_demand/).
--
--   Dispatch Management > Open Sale Demand: pick location -> polyhouse -> product -> variety; the Ready to sale
--   trays (krf_polyhouse_plant_details status 'Readytosale') of that variety are shown bed-wise; the user types
--   the plants to take from each bed (full trays), the open sale centre they go to and, if needed, a vehicle
--   (krf_vehicletrip row, status Planned, like Grafting Demand Allocation).
--   Polyhouse > Open Sale Demand Loading: scan ONE tray of a bed -> the trays given for that bed get status
--   'Move for Opensale' (same as the existing Move for Opensale: krf_readytosale_stocks + krf_opensale_stocks).
--
-- Creates 3 new tables. No existing table or data is changed.
--   krf_opensale_demand          one row per demand (OSD-00001)
--   krf_opensale_demand_bed      plants / trays taken from each bed (+ when it was loaded)
--   krf_opensale_demand_loading  one row per tray moved to open sale
--
-- DATABASE: karjeefarm (connection.php db_krf). Run BEFORE the new code. Safe to run more than once.
-- MySQL Workbench: Execute all (Ctrl+Shift+Enter) with no text selected.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_opensale_demand (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_no         VARCHAR(20)  NULL DEFAULT NULL COMMENT 'OSD-00001, set right after insert',
    projectid         INT          NOT NULL,
    demand_date       DATE         NOT NULL COMMENT 'day the demand is made (typed, today by default)',
    locationid        VARCHAR(100) NULL DEFAULT NULL COMMENT 'location of the polyhouse (hrm location master)',
    location_name     VARCHAR(200) NULL DEFAULT NULL,
    polyhouseid       INT          NOT NULL COMMENT 'krf_polyhouse_master: polyhouse the plants are taken from',
    polyhouse_name    VARCHAR(200) NULL DEFAULT NULL,
    crop_id           VARCHAR(45)  NULL DEFAULT NULL COMMENT 'product = product_master.ProductTypeID (plant_subcategory_master)',
    crop_name         VARCHAR(200) NULL DEFAULT NULL,
    productid         VARCHAR(20)  NOT NULL COMMENT 'variety = product_master.ProductID',
    product_name      VARCHAR(255) NULL DEFAULT NULL,
    centre_id         INT          NOT NULL COMMENT 'krf_polyhouse_master row of the open sale centre (structure type OpenSale)',
    centre_name       VARCHAR(200) NULL DEFAULT NULL,
    centre_locationid VARCHAR(100) NULL DEFAULT NULL,
    total_plants      INT          NOT NULL DEFAULT 0,
    total_trays       INT          NOT NULL DEFAULT 0,
    remark            VARCHAR(500) NULL DEFAULT NULL,
    status            ENUM('Open','Closed','Cancelled') NOT NULL DEFAULT 'Open' COMMENT 'Closed = part loaded, rest cancelled',
    vehicle_trip_id   BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'krf_vehicletrip.trip_id (Polyhouse to Open Sale)',
    trip_no           VARCHAR(50)  NULL DEFAULT NULL,
    vehicle_id        INT          NULL DEFAULT NULL,
    vehicle_name      VARCHAR(255) NULL DEFAULT NULL,
    freight_km        DECIMAL(10,2) NULL DEFAULT NULL,
    freight_amount    DECIMAL(12,2) NULL DEFAULT NULL,
    one_trip          TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = all plants in one trip even over the vehicle capacity',
    created_by        VARCHAR(150) NULL DEFAULT NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by      VARCHAR(150) NULL DEFAULT NULL,
    cancelled_at      DATETIME     NULL DEFAULT NULL,
    cancel_reason     VARCHAR(500) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_osd_no (demand_no),
    KEY idx_osd_proj_date (projectid, demand_date),
    KEY idx_osd_status (status),
    KEY idx_osd_trip (vehicle_trip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS krf_opensale_demand_bed (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_id       INT UNSIGNED NOT NULL,
    demand_no       VARCHAR(20)  NULL DEFAULT NULL,
    projectid       INT          NOT NULL,
    polyhouseid     INT          NOT NULL,
    polyhouse_name  VARCHAR(200) NULL DEFAULT NULL,
    productid       VARCHAR(20)  NOT NULL,
    bedrackname     VARCHAR(405) NOT NULL DEFAULT '' COMMENT 'krf_polyhouse_plant_details.bedrackname',
    tray_size       INT          NOT NULL DEFAULT 0 COMMENT 'plants per tray (qtypertray)',
    alloc_qty       INT          NOT NULL COMMENT 'plants taken from this bed',
    alloc_trays     INT          NOT NULL COMMENT 'trays that move when the bed is loaded',
    status          ENUM('Active','Cancelled') NOT NULL DEFAULT 'Active',
    loaded_trays    INT          NULL DEFAULT NULL,
    loaded_plants   INT          NULL DEFAULT NULL,
    scanned_barcode VARCHAR(120) NULL DEFAULT NULL,
    loaded_by       VARCHAR(150) NULL DEFAULT NULL,
    loaded_at       DATETIME     NULL DEFAULT NULL,
    created_by      VARCHAR(150) NULL DEFAULT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_osdb_demand (demand_id),
    KEY idx_osdb_bed (polyhouseid, productid, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS krf_opensale_demand_loading (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bed_id           INT UNSIGNED NOT NULL,
    demand_id        INT UNSIGNED NOT NULL,
    demand_no        VARCHAR(20)  NULL DEFAULT NULL,
    projectid        INT          NOT NULL,
    polyhouseplantid INT          NOT NULL,
    barcode          VARCHAR(120) NOT NULL,
    stockorder_no    VARCHAR(60)  NULL DEFAULT NULL,
    polyhouseid      INT          NULL DEFAULT NULL,
    bedrackname      VARCHAR(405) NULL DEFAULT NULL,
    plants           INT          NOT NULL DEFAULT 0,
    previous_status  VARCHAR(60)  NULL DEFAULT NULL,
    new_status       VARCHAR(60)  NULL DEFAULT NULL,
    centre_id        INT          NULL DEFAULT NULL,
    scanned_barcode  VARCHAR(120) NULL DEFAULT NULL,
    loaded_by        VARCHAR(150) NULL DEFAULT NULL,
    loaded_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_osdl_demand (demand_id),
    KEY idx_osdl_bed (bed_id),
    KEY idx_osdl_plant (polyhouseplantid),
    KEY idx_osdl_barcode (barcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check (all 1)
SELECT
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand') AS demand_table,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand_bed') AS bed_table,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand_loading') AS loading_table,
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_polyhouse_plant_details'
      AND COLUMN_NAME = 'status' AND COLUMN_TYPE LIKE '%''Move for Opensale''%') AS status_has_move_for_opensale;
