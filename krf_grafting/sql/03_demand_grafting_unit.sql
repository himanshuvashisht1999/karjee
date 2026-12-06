-- =====================================================================
-- 03_demand_grafting_unit.sql
-- New Grafting module (krf_grafting/): a demand now records the grafting unit
-- (krf_polyhouse_master row with structure_type = 'GraftingUnit') and the
-- root / scion tray sizes used to check full trays.
-- Run BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_demand
    ADD COLUMN IF NOT EXISTS grafting_unit_id   INT          NULL AFTER product_name,   -- krf_polyhouse_master.polyhouseid
    ADD COLUMN IF NOT EXISTS grafting_unit_name VARCHAR(100) NULL AFTER grafting_unit_id,
    ADD COLUMN IF NOT EXISTS root_tray_size     INT          NULL AFTER root_qty,       -- plants per root tray
    ADD COLUMN IF NOT EXISTS scion_tray_size    INT          NULL AFTER scion_qty;      -- plants per scion tray

-- Check
SELECT COUNT(*) AS demand_rows, SUM(grafting_unit_id IS NOT NULL) AS with_unit FROM krf_graft_demand;
