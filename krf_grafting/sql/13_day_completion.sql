-- =====================================================================
-- 13_day_completion.sql
-- New Grafting module (krf_grafting/): evening Day Completion.
--   * krf_graft_labour_allocation gets the trays the labour finished:
--       completed_trays, completed_plants, bonus_trays (= finished - target, when more), short_trays
--       (= target - finished, when less), completion_remark, completed_by / completed_at.
--     Once finished trays are entered, the plants used = finished trays x plants per tray
--     (short trays go back to the free received plants; bonus trays use the free received plants).
--   * new table krf_graft_done_tray: one row per finished grafted tray with its new barcode, linked to
--     the labour allocation row and to the tray row created in krf_polyhouse_plant_details
--     (status 'Grafted', roottype 'Grafted', like the old grafting module, so "Grafting Tray Received
--     (Allocate Polyhouse)" keeps working).
-- Run AFTER 11 and BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_labour_allocation
    ADD COLUMN IF NOT EXISTS completed_trays   INT          NULL AFTER target_plants,
    ADD COLUMN IF NOT EXISTS completed_plants  INT          NULL AFTER completed_trays,
    ADD COLUMN IF NOT EXISTS bonus_trays       INT          NULL AFTER completed_plants,
    ADD COLUMN IF NOT EXISTS short_trays       INT          NULL AFTER bonus_trays,
    ADD COLUMN IF NOT EXISTS completion_remark VARCHAR(500) NULL AFTER short_trays,
    ADD COLUMN IF NOT EXISTS completed_by      VARCHAR(150) NULL AFTER completion_remark,
    ADD COLUMN IF NOT EXISTS completed_at      DATETIME     NULL AFTER completed_by;

CREATE TABLE IF NOT EXISTS krf_graft_done_tray (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    labour_allocation_id  INT UNSIGNED NOT NULL,             -- krf_graft_labour_allocation.id
    projectid             INT          NOT NULL,
    work_date             DATE         NOT NULL,
    demand_id             INT UNSIGNED NOT NULL,             -- krf_graft_demand.id
    demand_no             VARCHAR(30)  NULL,
    stockorder_no         VARCHAR(100) NOT NULL,
    labourid              VARCHAR(50)  NOT NULL,
    labourname            VARCHAR(200) NULL,
    tray_no               INT          NOT NULL,             -- 1, 2, 3 ... for the labour on that row
    is_bonus              TINYINT(1)   NOT NULL DEFAULT 0,   -- 1 = a tray above the target
    barcode               VARCHAR(20)  NOT NULL,
    plants                INT          NOT NULL,
    polyhouseplantid      INT          NULL,                 -- krf_polyhouse_plant_details row of this grafted tray
    print_count           INT          NOT NULL DEFAULT 0,
    last_printed_at       DATETIME     NULL,
    created_by            VARCHAR(150) NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gdt_barcode (barcode),
    KEY idx_gdt_alloc (labour_allocation_id),
    KEY idx_gdt_day (projectid, work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT COUNT(*) AS rows_completed FROM krf_graft_labour_allocation WHERE completed_at IS NOT NULL;
SELECT COUNT(*) AS grafted_trays FROM krf_graft_done_tray;
