-- =====================================================================
-- 05_create_demand_allocation.sql
-- New Grafting module (krf_grafting/): creates the table for grafting demand allocation.
-- Dispatch Management > Grafting Demand Allocation: for a demand, the user enters how many
-- root / scion plants are taken from which polyhouse bed. The total may be more or less
-- than the demand. Saving again replaces the demand's earlier rows (old rows are kept
-- with status 'Replaced').
-- Run BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- No existing table is changed.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_graft_demand_allocation (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_id      INT UNSIGNED NOT NULL,             -- krf_graft_demand.id
    demand_no      VARCHAR(30)  NULL,
    projectid      INT          NOT NULL,
    stockorder_no  VARCHAR(100) NOT NULL,
    roottype       VARCHAR(10)  NOT NULL,             -- Root / Scion
    polyhouseid    VARCHAR(45)  NOT NULL,             -- krf_polyhouse_plant_details.polyhouseid
    polyhouse_name VARCHAR(100) NULL,
    bedrackname    VARCHAR(405) NOT NULL DEFAULT '',  -- krf_polyhouse_plant_details.bedrackname
    tray_size      INT          NOT NULL DEFAULT 0,   -- plants per tray (qtypertray)
    alloc_qty      INT          NOT NULL,             -- plants taken from this bed
    alloc_trays    DECIMAL(10,2) NULL,                -- alloc_qty / tray_size (for information)
    status         VARCHAR(20)  NOT NULL DEFAULT 'Active',   -- Active / Replaced / Cancelled
    created_by     VARCHAR(150) NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    replaced_by    VARCHAR(150) NULL,
    replaced_at    DATETIME     NULL,
    updated_at     DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tedit          VARCHAR(255) NULL,
    teditremark    VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_gda_demand (demand_id, status),
    KEY idx_gda_bed (stockorder_no, roottype, polyhouseid, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COUNT(*) AS allocation_rows FROM krf_graft_demand_allocation;
