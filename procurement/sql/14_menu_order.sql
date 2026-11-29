-- =====================================================================
-- 14_menu_order.sql
-- Procurement sidebar order: "Stock Given to Staff" right after "Give Seeds for Sowing".
-- Run AFTER 12. Safe to run more than once. Rows are found by page path, no fixed ids.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

-- Stock, Seed Requirement, Give Seeds for Sowing, Stock Given to Staff, Purchase Orders, Goods Received,
-- Returns to Vendor, Vendors, Items, Categories, Units
UPDATE login_modules_master_client SET vieworderby = 0  WHERE modulefoldername = 'procurement/stock.php';
UPDATE login_modules_master_client SET vieworderby = 1  WHERE modulefoldername = 'procurement/seed_requirement.php';
UPDATE login_modules_master_client SET vieworderby = 2  WHERE modulefoldername = 'procurement/sowing_give.php';
UPDATE login_modules_master_client SET vieworderby = 3  WHERE modulefoldername = 'procurement/issue_list.php';
UPDATE login_modules_master_client SET vieworderby = 4  WHERE modulefoldername = 'procurement/po_list.php';
UPDATE login_modules_master_client SET vieworderby = 5  WHERE modulefoldername = 'procurement/grn_list.php';
UPDATE login_modules_master_client SET vieworderby = 6  WHERE modulefoldername = 'procurement/return_list.php';
UPDATE login_modules_master_client SET vieworderby = 7  WHERE modulefoldername = 'procurement/vendor_master.php';
UPDATE login_modules_master_client SET vieworderby = 8  WHERE modulefoldername = 'procurement/item_master.php';
UPDATE login_modules_master_client SET vieworderby = 9  WHERE modulefoldername = 'procurement/category_master.php';
UPDATE login_modules_master_client SET vieworderby = 10 WHERE modulefoldername = 'procurement/uom_master.php';

SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SET SQL_SAFE_UPDATES = @old_safe_updates;
