-- =====================================================================
-- 08_demand_receiving.sql
-- New Grafting module (krf_grafting/): sent / received for trays moved for grafting.
--   * krf_graft_demand_loading (one row per tray moved, with its barcode and demand id) gets
--       sent_by / sent_at      : polyhouse staff who moved the tray (Grafting Demand Loading)
--       receipt_id, received_by / received_at : grafting staff who confirmed receiving it
--   * new table krf_graft_demand_receipt: one row per receiving confirmation of a demand, with the
--     trays / plants sent and the total root and scion plants the grafting team says it received.
-- Run AFTER 06 and BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_demand_loading
    ADD COLUMN IF NOT EXISTS sent_by     VARCHAR(150) NULL AFTER scanned_barcode,
    ADD COLUMN IF NOT EXISTS sent_at     DATETIME     NULL AFTER sent_by,
    ADD COLUMN IF NOT EXISTS receipt_id  INT UNSIGNED NULL AFTER sent_at,     -- krf_graft_demand_receipt.id
    ADD COLUMN IF NOT EXISTS received_by VARCHAR(150) NULL AFTER receipt_id,
    ADD COLUMN IF NOT EXISTS received_at DATETIME     NULL AFTER received_by,
    ADD INDEX IF NOT EXISTS idx_gdl_receive (demand_id, received_at);

-- Rows moved before this file: sent = when they were moved
-- MySQL Workbench "safe update mode" blocks an UPDATE without a key in WHERE (Error 1175): switched off here, back on below
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
UPDATE krf_graft_demand_loading SET sent_by = created_by, sent_at = created_at WHERE sent_at IS NULL;
SET SQL_SAFE_UPDATES = @old_safe_updates;

CREATE TABLE IF NOT EXISTS krf_graft_demand_receipt (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_id             INT UNSIGNED NOT NULL,             -- krf_graft_demand.id
    demand_no             VARCHAR(30)  NULL,
    projectid             INT          NOT NULL,
    stockorder_no         VARCHAR(100) NOT NULL,
    sent_root_trays       INT          NOT NULL DEFAULT 0,   -- trays / plants sent (from krf_graft_demand_loading)
    sent_root_plants      INT          NOT NULL DEFAULT 0,
    sent_scion_trays      INT          NOT NULL DEFAULT 0,
    sent_scion_plants     INT          NOT NULL DEFAULT 0,
    received_root_plants  INT          NOT NULL DEFAULT 0,   -- confirmed by the grafting team
    received_scion_plants INT          NOT NULL DEFAULT 0,
    remark                VARCHAR(500) NULL,
    received_by           VARCHAR(150) NULL,
    received_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tedit                 VARCHAR(255) NULL,
    teditremark           VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_gdr_demand (demand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COUNT(*) AS tray_rows, SUM(received_at IS NULL) AS pending_receiving FROM krf_graft_demand_loading;
SELECT COUNT(*) AS receipts FROM krf_graft_demand_receipt;
