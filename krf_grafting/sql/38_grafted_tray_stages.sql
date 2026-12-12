-- =====================================================================
-- 38_grafted_tray_stages.sql
-- Grafted tray stages in the polyhouse (user, 2026-12-12).
--   * Receive from Grafting now puts grafted trays in 'Hardening' (not straight to Readytosale).
--   * Polyhouse > Grafted Tray Stages: scan one grafted tray -> its order's trays in that bed:
--       Hardening -> Clip Stick Removal -> Readytosale (only then a ready-to-sale stock row, so dispatch can take them)
--       Empty After Shifting: trays emptied when plants are put together (plants go into the gaps of the other trays).
--     Every step is one row in krf_graft_stage_move (+ its trays), so it can be undone.
--
-- DATABASE: karjeefarm. Run BEFORE the new code. Safe to run more than once (MySQL and MariaDB). No fixed ids.
-- Only new tables: no existing table or data is changed (all statuses used already exist).
-- =====================================================================

USE karjeefarm;

-- 1. one row per step done on a bed (or undone)
CREATE TABLE IF NOT EXISTS krf_graft_stage_move (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    projectid        INT          NOT NULL,
    stockorder_no    VARCHAR(100) NOT NULL,
    product_name     VARCHAR(255) NULL DEFAULT NULL,
    polyhouseid      VARCHAR(45)  NOT NULL,
    polyhouse_name   VARCHAR(150) NULL DEFAULT NULL,
    locationid       VARCHAR(64)  NULL DEFAULT NULL,
    bed_no           VARCHAR(250) NOT NULL DEFAULT '',
    action           VARCHAR(30)  NOT NULL COMMENT 'clip / ready / empty',
    from_status      VARCHAR(40)  NOT NULL,
    to_status        VARCHAR(40)  NOT NULL,
    trays            INT          NOT NULL DEFAULT 0,
    plants           INT          NOT NULL DEFAULT 0 COMMENT 'plants on the trays moved (empty: plants put into other trays)',
    plants_lost      INT          NOT NULL DEFAULT 0 COMMENT 'empty only: plants that found no gap in the other trays',
    scanned_barcode  VARCHAR(50)  NULL DEFAULT NULL,
    remark           VARCHAR(500) NULL DEFAULT NULL,
    status           VARCHAR(20)  NOT NULL DEFAULT 'Active' COMMENT 'Active / Undone',
    moved_by         VARCHAR(150) NULL DEFAULT NULL,
    moved_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    undone_trays     INT          NOT NULL DEFAULT 0,
    undone_by        VARCHAR(150) NULL DEFAULT NULL,
    undone_at        DATETIME     NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_gsm_date (projectid, moved_at),
    KEY idx_gsm_order (projectid, stockorder_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. trays of each step, with what they were before (Undo puts exactly this back)
--    role: moved = tray changed status; filled = tray that took plants of emptied trays (failurecount lowered)
CREATE TABLE IF NOT EXISTS krf_graft_stage_move_tray (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    move_id            INT UNSIGNED NOT NULL,
    polyhouseplantid   INT          NOT NULL,
    barcode            VARCHAR(50)  NULL DEFAULT NULL,
    role               VARCHAR(10)  NOT NULL DEFAULT 'moved',
    plants             INT          NOT NULL DEFAULT 0,
    prev_status        VARCHAR(40)  NULL DEFAULT NULL,
    prev_growth_stage  VARCHAR(100) NULL DEFAULT NULL,
    prev_workingstatus VARCHAR(100) NULL DEFAULT NULL,
    prev_failurecount  VARCHAR(20)  NULL DEFAULT NULL,
    new_failurecount   INT          NULL DEFAULT NULL,
    rts_id             INT          NULL DEFAULT NULL COMMENT 'krf_readytosale_stocks row made or changed',
    rts_created        TINYINT(1)   NOT NULL DEFAULT 0,
    rts_prev_status    VARCHAR(100) NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_gsmt_move (move_id),
    KEY idx_gsmt_tray (polyhouseplantid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check
SELECT TABLE_NAME, TABLE_ROWS FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('krf_graft_stage_move', 'krf_graft_stage_move_tray');
