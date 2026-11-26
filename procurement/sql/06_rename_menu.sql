-- =====================================================================
-- 06_rename_menu.sql
-- Gives the Procurement sidebar pages the same plain names as the page titles.
-- Run AFTER 02, 03 and 05. Safe to run more than once. Rows are found by page path, no fixed ids.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

UPDATE login_modules_master_client SET modulename = 'Goods Received'       WHERE modulefoldername = 'procurement/grn_list.php';
UPDATE login_modules_master_client SET modulename = 'Returns to Vendor'    WHERE modulefoldername = 'procurement/return_list.php';
UPDATE login_modules_master_client SET modulename = 'Stock Given to Staff' WHERE modulefoldername = 'procurement/issue_list.php';
UPDATE login_modules_master_client SET modulename = 'Vendors'              WHERE modulefoldername = 'procurement/vendor_master.php';
UPDATE login_modules_master_client SET modulename = 'Items'                WHERE modulefoldername = 'procurement/item_master.php';
UPDATE login_modules_master_client SET modulename = 'Units'                WHERE modulefoldername = 'procurement/uom_master.php';

-- Sidebar order: Seed Requirement, Purchase Orders, Goods Received, Returns to Vendor, Stock Given to Staff,
-- then the lists you set up once: Vendors, Items, Categories, Units
UPDATE login_modules_master_client SET vieworderby = 4 WHERE modulefoldername = 'procurement/issue_list.php';
UPDATE login_modules_master_client SET vieworderby = 5 WHERE modulefoldername = 'procurement/vendor_master.php';
UPDATE login_modules_master_client SET vieworderby = 6 WHERE modulefoldername = 'procurement/item_master.php';
UPDATE login_modules_master_client SET vieworderby = 7 WHERE modulefoldername = 'procurement/category_master.php';
UPDATE login_modules_master_client SET vieworderby = 8 WHERE modulefoldername = 'procurement/uom_master.php';

-- Check
SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SET SQL_SAFE_UPDATES = @old_safe_updates;
