-- =====================================================================
-- 01_excel_order_tables.sql
-- Tables for Report > Excel Order Check (report/excel_order_check/):
--   krf_excel_order_import = one row per uploaded Excel (file name, sheets read, who, when)
--   krf_excel_order_rows   = the order lines of the newest uploaded Excel (older uploads' lines are deleted)
-- The page fills them itself when someone uploads the client's order list ("Upload Excel" button).
-- DATABASE: karjeefarm (live and local). Safe to run more than once (CREATE TABLE IF NOT EXISTS).
-- No data and no fixed ids in this file.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_excel_order_import (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  file_name    VARCHAR(255)  NOT NULL DEFAULT '',
  sheets       VARCHAR(1000) NOT NULL DEFAULT '' COMMENT 'sheets read, with the lines of each',
  total_rows   INT           NOT NULL DEFAULT 0,
  first_date   DATE          NULL     COMMENT 'first booking date in the file',
  last_date    DATE          NULL     COMMENT 'last booking date in the file',
  imported_by  VARCHAR(100)  NOT NULL DEFAULT '',
  imported_at  DATETIME      NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Excel Order Check: uploaded client order lists';

CREATE TABLE IF NOT EXISTS krf_excel_order_rows (
  id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  import_id         INT UNSIGNED  NOT NULL COMMENT 'krf_excel_order_import.id',
  sheet_name        VARCHAR(100)  NOT NULL DEFAULT '',
  sheet_row         INT           NOT NULL DEFAULT 0 COMMENT 'row number in the sheet',
  bill_no           VARCHAR(50)   NOT NULL DEFAULT '',
  booking_date      DATE          NULL     COMMENT 'NULL when the Excel date could not be read',
  booking_date_text VARCHAR(50)   NOT NULL DEFAULT '' COMMENT 'booking date as written in the Excel',
  farmer_name       VARCHAR(200)  NOT NULL DEFAULT '',
  village           VARCHAR(150)  NOT NULL DEFAULT '',
  district          VARCHAR(100)  NOT NULL DEFAULT '',
  state             VARCHAR(100)  NOT NULL DEFAULT '',
  phone             VARCHAR(60)   NOT NULL DEFAULT '',
  phone2            VARCHAR(60)   NOT NULL DEFAULT '',
  crop              VARCHAR(100)  NOT NULL DEFAULT '',
  variety           VARCHAR(200)  NOT NULL DEFAULT '',
  grafted           TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = from a grafted order list sheet',
  qty               INT           NOT NULL DEFAULT 0 COMMENT 'plants ordered (Total order)',
  qty_text          VARCHAR(50)   NOT NULL DEFAULT '',
  rate              DECIMAL(12,2) NULL,
  amount            DECIMAL(14,2) NULL,
  delivery_date     DATE          NULL     COMMENT 'expected delivery date',
  delivery_ok       VARCHAR(100)  NOT NULL DEFAULT '' COMMENT 'Delivery OK column ("cancel" = cancelled)',
  sowing_ok         VARCHAR(100)  NOT NULL DEFAULT '',
  software_update   VARCHAR(100)  NOT NULL DEFAULT '',
  remark            VARCHAR(500)  NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY idx_eor_import_date (import_id, booking_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Excel Order Check: order lines of the newest client Excel';

-- Check
SELECT (SELECT COUNT(*) FROM krf_excel_order_import) AS imports, (SELECT COUNT(*) FROM krf_excel_order_rows) AS excel_lines;
