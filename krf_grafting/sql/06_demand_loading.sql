-- =====================================================================
-- 06_demand_loading.sql
-- New Grafting module (krf_grafting/): Polyhouse > Grafting Demand Loading.
-- Polyhouse staff scan ONE tray per allocated bed; all trays of that bed allocated to
-- the demand get status 'Move for Grafting' in krf_polyhouse_plant_details.
--   * krf_graft_demand_allocation gets 5 columns: what was loaded from the bed, by whom, when.
--   * new table krf_graft_demand_loading: one row per tray moved (for tracing / undo later).
-- Run BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_demand_allocation
    ADD COLUMN IF NOT EXISTS loaded_trays    INT          NULL AFTER alloc_trays,   -- trays moved for grafting
    ADD COLUMN IF NOT EXISTS loaded_plants   INT          NULL AFTER loaded_trays,  -- plants in those trays (sown - failure)
    ADD COLUMN IF NOT EXISTS scanned_barcode VARCHAR(50)  NULL AFTER loaded_plants, -- the tray that was scanned
    ADD COLUMN IF NOT EXISTS loaded_by       VARCHAR(150) NULL AFTER scanned_barcode,
    ADD COLUMN IF NOT EXISTS loaded_at       DATETIME     NULL AFTER loaded_by;

CREATE TABLE IF NOT EXISTS krf_graft_demand_loading (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    allocation_id    INT UNSIGNED NOT NULL,             -- krf_graft_demand_allocation.id
    demand_id        INT UNSIGNED NOT NULL,             -- krf_graft_demand.id
    demand_no        VARCHAR(30)  NULL,
    projectid        INT          NOT NULL,
    stockorder_no    VARCHAR(100) NOT NULL,
    roottype         VARCHAR(10)  NOT NULL,             -- Root / Scion
    polyhouseplantid INT          NOT NULL,             -- krf_polyhouse_plant_details.polyhouseplantid
    barcode          VARCHAR(50)  NULL,                 -- tray barcode
    polyhouseid      VARCHAR(45)  NULL,
    bedrackname      VARCHAR(405) NULL,
    plants           INT          NOT NULL DEFAULT 0,   -- qtypertray - failurecount
    previous_status  VARCHAR(50)  NULL,                 -- status before the move (Polyhouse)
    new_status       VARCHAR(50)  NULL,                 -- Move for Grafting
    scanned_barcode  VARCHAR(50)  NULL,                 -- the one tray scanned for this bed
    created_by       VARCHAR(150) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tedit            VARCHAR(255) NULL,
    teditremark      VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_gdl_alloc (allocation_id),
    KEY idx_gdl_demand (demand_id),
    KEY idx_gdl_tray (polyhouseplantid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COUNT(*) AS loading_rows FROM krf_graft_demand_loading;
SELECT COUNT(*) AS allocation_rows, SUM(loaded_at IS NOT NULL) AS loaded FROM krf_graft_demand_allocation;
