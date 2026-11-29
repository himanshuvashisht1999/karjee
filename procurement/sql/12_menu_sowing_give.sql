-- =====================================================================
-- 12_menu_sowing_give.sql
-- Adds "Give Seeds for Sowing" (procurement/sowing_give.php) to the Procurement sidebar group, right after
-- Seed Requirement, and sets the order of all its pages.
-- Run AFTER 08 and after the code is deployed. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, 2, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Give Seeds for Sowing', 'procurement/sowing_give.php',
       'Sowings of the week: seeds needed, given, in store and on order; give seeds for many sowings to one person', NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Procurement'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'procurement/sowing_give.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Sidebar order: Stock, Seed Requirement, Give Seeds for Sowing, Purchase Orders, Goods Received, Returns to Vendor,
-- Stock Given to Staff, Vendors, Items, Categories, Units
UPDATE login_modules_master_client SET vieworderby = 0  WHERE modulefoldername = 'procurement/stock.php';
UPDATE login_modules_master_client SET vieworderby = 1  WHERE modulefoldername = 'procurement/seed_requirement.php';
UPDATE login_modules_master_client SET vieworderby = 2  WHERE modulefoldername = 'procurement/sowing_give.php';
UPDATE login_modules_master_client SET vieworderby = 3  WHERE modulefoldername = 'procurement/po_list.php';
UPDATE login_modules_master_client SET vieworderby = 4  WHERE modulefoldername = 'procurement/grn_list.php';
UPDATE login_modules_master_client SET vieworderby = 5  WHERE modulefoldername = 'procurement/return_list.php';
UPDATE login_modules_master_client SET vieworderby = 6  WHERE modulefoldername = 'procurement/issue_list.php';
UPDATE login_modules_master_client SET vieworderby = 7  WHERE modulefoldername = 'procurement/vendor_master.php';
UPDATE login_modules_master_client SET vieworderby = 8  WHERE modulefoldername = 'procurement/item_master.php';
UPDATE login_modules_master_client SET vieworderby = 9  WHERE modulefoldername = 'procurement/category_master.php';
UPDATE login_modules_master_client SET vieworderby = 10 WHERE modulefoldername = 'procurement/uom_master.php';

SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
