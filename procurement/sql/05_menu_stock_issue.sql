-- =====================================================================
-- 05_menu_stock_issue.sql
-- Adds "Stock Issue" (procurement/issue_list.php) to the Procurement sidebar group, after Purchase Returns.
-- Run AFTER 02_menu_procurement.sql and after the code is deployed. Safe to run more than once.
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
SELECT g.companyid, g.subcompanyid, g.projectid, 3, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Stock Issue', 'procurement/issue_list.php',
       'Give stock (seeds, inputs) from a location to a person; take back unused', NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Procurement'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'procurement/issue_list.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

SELECT g.groupname, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby, m.modulename;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
