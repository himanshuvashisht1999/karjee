-- =====================================================================
-- 19_menu_hsn_master.sql
-- Adds "HSN Master" (procurement/hsn_master.php) to the Procurement sidebar group, right after Items,
-- and sets the order of all Procurement pages. Run AFTER 18 and after the code is deployed.
-- Safe to run more than once. No fixed ids: the group is found by name, the moduleid is the highest + 1,
-- other pages are found by page path.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- Admin (role 0) sees it at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, 9, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'HSN Master', 'procurement/hsn_master.php',
       'HSN codes with their GST rate; put many items and seeds in an HSN at once',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Procurement'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'procurement/hsn_master.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Order: ... Vendors, Items, HSN Master, Categories, Units
UPDATE login_modules_master_client SET vieworderby = 8  WHERE modulefoldername = 'procurement/item_master.php';
UPDATE login_modules_master_client SET vieworderby = 9  WHERE modulefoldername = 'procurement/hsn_master.php';
UPDATE login_modules_master_client SET vieworderby = 10 WHERE modulefoldername = 'procurement/category_master.php';
UPDATE login_modules_master_client SET vieworderby = 11 WHERE modulefoldername = 'procurement/uom_master.php';

SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
