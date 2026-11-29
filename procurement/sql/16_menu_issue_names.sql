-- =====================================================================
-- 16_menu_issue_names.sql
-- Clearer sidebar names: "Give Seeds for Sowing" -> "Issue Seeds for Sowing",
-- "Stock Given to Staff" -> "Stock Issued to Staff".
-- Safe to run more than once. Rows are found by page path, no fixed ids.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

UPDATE login_modules_master_client SET modulename = 'Issue Seeds for Sowing' WHERE modulefoldername = 'procurement/sowing_give.php';
UPDATE login_modules_master_client SET modulename = 'Stock Issued to Staff'  WHERE modulefoldername = 'procurement/issue_list.php';

SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SET SQL_SAFE_UPDATES = @old_safe_updates;
