-- =====================================================================
-- 13_issue_line_store.sql
-- One "give" makes ONE slip even when the items come from several stores, so each slip line keeps its own store.
-- proc_issue.location_id stays as the first store of the slip; old slip lines get their slip's store.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_issue_items' AND COLUMN_NAME = 'location_id');
SET @s := IF(@c = 0, "ALTER TABLE proc_issue_items ADD COLUMN location_id INT NULL AFTER item_id, ADD INDEX idx_iss_line_loc (location_id)",
             "SELECT 'location_id already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
SET ii.location_id = i.location_id
WHERE ii.location_id IS NULL;

SELECT COUNT(*) AS lines_without_store FROM proc_issue_items WHERE location_id IS NULL;

SET SQL_SAFE_UPDATES = @old_safe_updates;
