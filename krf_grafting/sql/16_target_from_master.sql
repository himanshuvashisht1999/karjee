-- =====================================================================
-- 16_target_from_master.sql
-- New Grafting module (krf_grafting/): the day target now comes from the master (user, 2026-12-04).
--   * Target per labour per day = krf_grafting_target_daily.target_traycount ("Set Grafting Target"
--     page of the old Grafting Module) for the grafting unit's location and the day. Not stored here.
--   * krf_graft_labour_allocation: target_trays / target_plants are renamed given_trays / given_plants
--     (the trays actually given to the labour; more can be given during the day). Data is kept.
--   * Finished trays can never be more than trays given. Bonus = labour's finished trays of the day
--     - master target, worked out per labour per day, so the row columns bonus_trays / short_trays are dropped.
-- Run AFTER 13 and BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_labour_allocation
    CHANGE COLUMN IF EXISTS target_trays  given_trays  INT NOT NULL DEFAULT 0,
    CHANGE COLUMN IF EXISTS target_plants given_plants INT NOT NULL DEFAULT 0,
    DROP COLUMN IF EXISTS bonus_trays,
    DROP COLUMN IF EXISTS short_trays;

-- Check
SELECT COUNT(*) AS labour_rows, SUM(given_trays) AS trays_given FROM krf_graft_labour_allocation WHERE status = 'Active';
