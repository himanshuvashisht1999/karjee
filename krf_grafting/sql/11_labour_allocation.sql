-- =====================================================================
-- 11_labour_allocation.sql
-- New Grafting module (krf_grafting/): morning labour allocation.
--   New table krf_graft_labour_allocation: trays given to a grafting labour on a day, from the
--   plants RECEIVED for a demand (krf_graft_demand_receipt; one root + one scion per grafted plant).
--   The trays given are that labour's target for the day (user, 2026-12-04).
--   One row per day + demand + labour; saving again updates it, 0 trays sets status 'Cancelled'.
-- No existing table is changed. Run BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_graft_labour_allocation (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    projectid          INT          NOT NULL,
    alloc_date         DATE         NOT NULL,              -- the working day
    demand_id          INT UNSIGNED NOT NULL,              -- krf_graft_demand.id
    demand_no          VARCHAR(30)  NULL,
    stockorder_no      VARCHAR(100) NOT NULL,
    product_name       VARCHAR(255) NULL,
    grafting_unit_id   INT          NULL,                  -- krf_polyhouse_master (structure type GraftingUnit)
    grafting_unit_name VARCHAR(100) NULL,
    locationid         VARCHAR(50)  NULL,                  -- location of the grafting unit
    labourid           VARCHAR(50)  NOT NULL,              -- hrmplus.hrm_LabourMaster.EmployeeID
    labourname         VARCHAR(200) NULL,
    tray_id            INT          NULL,                  -- krf_tray_master: grafted tray type
    tray_code          VARCHAR(50)  NULL,
    tray_name          VARCHAR(100) NULL,
    plants_per_tray    INT          NOT NULL,              -- cavity count of the grafted tray
    target_trays       INT          NOT NULL DEFAULT 0,    -- trays given = target for the day
    target_plants      INT          NOT NULL DEFAULT 0,    -- target_trays x plants_per_tray
    status             VARCHAR(20)  NOT NULL DEFAULT 'Active',   -- Active / Cancelled
    remark             VARCHAR(500) NULL,
    created_by         VARCHAR(150) NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by         VARCHAR(150) NULL,
    updated_at         DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tedit              VARCHAR(255) NULL,
    teditremark        VARCHAR(500) NULL,
    PRIMARY KEY (id),
    KEY idx_gla_day (projectid, alloc_date),
    KEY idx_gla_demand (demand_id, status),
    KEY idx_gla_labour (labourid, alloc_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COUNT(*) AS labour_allocation_rows FROM krf_graft_labour_allocation;
