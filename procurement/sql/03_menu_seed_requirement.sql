-- =====================================================================
-- 03_menu_seed_requirement.sql
-- Adds "Seed Requirement" (procurement/seed_requirement.php) as the first page of the
-- Procurement sidebar group. Run AFTER 02_menu_procurement.sql and after the code is deployed.
-- Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- Admin (role 0) sees it at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, 0, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Seed Requirement', 'procurement/seed_requirement.php',
       'Seeds needed by the sowing schedule (farmer orders + open stock) against stock and POs; make POs for the shortfall',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Procurement'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'procurement/seed_requirement.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check
SELECT g.groupname, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Procurement' ORDER BY g.projectid, m.vieworderby;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
