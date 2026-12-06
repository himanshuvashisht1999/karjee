-- 17: stickers at allocation + Day Completion by scanning (krf_grafting).
-- Each Allocate save is its own row in krf_graft_labour_allocation (no table change for that).
-- krf_graft_done_tray now holds one row per sticker, made when trays are allocated (or first printed);
-- a tray is finished when its sticker is scanned on Day Completion and put on a rack of its grafting unit.
-- Safe to run again.
USE karjeefarm;

ALTER TABLE krf_graft_done_tray
    ADD COLUMN IF NOT EXISTS grafting_unit_id   INT          NULL AFTER stockorder_no,
    ADD COLUMN IF NOT EXISTS grafting_unit_name VARCHAR(100) NULL AFTER grafting_unit_id,
    ADD COLUMN IF NOT EXISTS scanned_at         DATETIME     NULL AFTER polyhouseplantid,
    ADD COLUMN IF NOT EXISTS scanned_by         VARCHAR(150) NULL AFTER scanned_at,
    ADD COLUMN IF NOT EXISTS bedrackname        VARCHAR(100) NULL AFTER scanned_by,
    ADD COLUMN IF NOT EXISTS shelf_level        VARCHAR(20)  NULL AFTER bedrackname,
    ADD INDEX IF NOT EXISTS idx_gdt_scan (projectid, scanned_at);

-- unit of each sticker = unit of its allocation row
-- MySQL Workbench "safe update mode" blocks an UPDATE without a key in WHERE (Error 1175): switched off here, back on below
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;
UPDATE krf_graft_done_tray dt
JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
SET dt.grafting_unit_id = a.grafting_unit_id, dt.grafting_unit_name = a.grafting_unit_name
WHERE dt.grafting_unit_id IS NULL;

-- trays finished before scanning existed (already in krf_polyhouse_plant_details) count as scanned
UPDATE krf_graft_done_tray SET scanned_at = created_at, scanned_by = created_by
WHERE scanned_at IS NULL AND polyhouseplantid IS NOT NULL;
SET SQL_SAFE_UPDATES = @old_safe_updates;

SELECT COUNT(*) AS stickers, SUM(scanned_at IS NOT NULL) AS scanned FROM krf_graft_done_tray;
