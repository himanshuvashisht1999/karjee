-- =====================================================================
-- 11_issue_line_sowing.sql
-- "Give Seeds for Sowing": one slip can give seeds for several sowings (batches), so each slip line
-- now remembers its own batch and sowing line. Old slips keep using the batch on the slip itself.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_issue_items' AND COLUMN_NAME = 'stockorder_no');
SET @s1 := IF(@c1 = 0, "ALTER TABLE proc_issue_items ADD COLUMN stockorder_no VARCHAR(50) NULL AFTER remark", "SELECT 'stockorder_no already there' AS note");
PREPARE st FROM @s1; EXECUTE st; DEALLOCATE PREPARE st;

SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'proc_issue_items' AND COLUMN_NAME = 'sowingschedulid');
SET @s2 := IF(@c2 = 0, "ALTER TABLE proc_issue_items ADD COLUMN sowingschedulid INT NULL AFTER stockorder_no, ADD INDEX idx_iss_line_sowing (sowingschedulid), ADD INDEX idx_iss_line_batch (stockorder_no)", "SELECT 'sowingschedulid already there' AS note");
PREPARE st FROM @s2; EXECUTE st; DEALLOCATE PREPARE st;

-- Lines of existing slips take the batch / sowing line of their slip
UPDATE proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
SET ii.stockorder_no = i.stockorder_no
WHERE ii.stockorder_no IS NULL AND IFNULL(i.stockorder_no, '') <> '';
UPDATE proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
SET ii.sowingschedulid = i.sowingschedulid
WHERE ii.sowingschedulid IS NULL AND i.sowingschedulid IS NOT NULL;

SHOW COLUMNS FROM proc_issue_items;

SET SQL_SAFE_UPDATES = @old_safe_updates;
