-- =====================================================================
-- 28_demand_bed_no.sql
-- New Grafting module (krf_grafting/): grafting demand beds now use bed_no, not bedrackname.
-- Grafting Demand Allocation groups the order's trays by krf_polyhouse_plant_details.bed_no,
-- and Grafting Demand Loading matches a scanned tray to its allocated bed by
-- polyhouseid + bed_no (+ root / scion and plants per tray). bedrackname is no longer used there.
--   * krf_graft_demand_allocation gets bed_no (the bed the plants are taken from)
--   * krf_graft_demand_loading gets bed_no (the bed each moved tray came from)
--   * rows made before this change get bed_no = their old bedrackname (only where bed_no is empty)
-- An allocation saved before this change and not loaded yet: if a scan says "is not in a bed
-- allocated", open the demand in Grafting Demand Allocation and save it again.
-- Run BEFORE the new krf_grafting/ code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

ALTER TABLE krf_graft_demand_allocation
    ADD COLUMN IF NOT EXISTS bed_no VARCHAR(250) NOT NULL DEFAULT '' AFTER bedrackname;   -- krf_polyhouse_plant_details.bed_no

ALTER TABLE krf_graft_demand_loading
    ADD COLUMN IF NOT EXISTS bed_no VARCHAR(250) NULL AFTER bedrackname;                  -- krf_polyhouse_plant_details.bed_no

UPDATE krf_graft_demand_allocation SET bed_no = bedrackname
WHERE bed_no = '' AND COALESCE(bedrackname, '') <> '';

UPDATE krf_graft_demand_loading SET bed_no = bedrackname
WHERE COALESCE(bed_no, '') = '' AND COALESCE(bedrackname, '') <> '';

-- Check
SELECT COUNT(*) AS allocation_rows, SUM(bed_no <> '') AS with_bed_no FROM krf_graft_demand_allocation;
SELECT COUNT(*) AS loading_rows, SUM(COALESCE(bed_no, '') <> '') AS with_bed_no FROM krf_graft_demand_loading;
