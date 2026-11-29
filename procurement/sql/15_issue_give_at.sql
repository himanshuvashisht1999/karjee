-- =====================================================================
-- 15_issue_give_at.sql
-- "Give at": the location where given seeds / items are taken to and used (can differ from the store they come from).
-- Kept on every slip line (one seed slip can cover sowings at different places) and on the slip when all lines agree.
-- Values are hrmplus.hrm_AttendanceLocationMaster.sno, like the store columns. Old slips stay empty.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_issue' AND COLUMN_NAME = 'to_location_id');
SET @s1 := IF(@c1 = 0, "ALTER TABLE proc_issue ADD COLUMN to_location_id INT NULL AFTER location_id, ADD INDEX idx_iss_to_loc (to_location_id)",
              "SELECT 'proc_issue.to_location_id already there' AS note");
PREPARE st FROM @s1; EXECUTE st; DEALLOCATE PREPARE st;

SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_issue_items' AND COLUMN_NAME = 'to_location_id');
SET @s2 := IF(@c2 = 0, "ALTER TABLE proc_issue_items ADD COLUMN to_location_id INT NULL AFTER location_id",
              "SELECT 'proc_issue_items.to_location_id already there' AS note");
PREPARE st FROM @s2; EXECUTE st; DEALLOCATE PREPARE st;

SHOW COLUMNS FROM proc_issue LIKE '%location%';
SHOW COLUMNS FROM proc_issue_items LIKE '%location%';

SET SQL_SAFE_UPDATES = @old_safe_updates;
