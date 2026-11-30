-- =====================================================================
-- 01_menu_open_stock_full.sql
-- Adds "Open Stock (Full)" (report/open_stock_full/index.php) to the "Report" sidebar group:
-- plants from production order to polyhouse (not sown, sowing, germination, polyhouse) - farmer orders = open stock.
-- Run after the report/open_stock_full/, report/open_stock/ (its CSS is shared) and report/functions/ folders are deployed. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- No table or data change in karjeefarm: the page only reads.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, NULL, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Open Stock (Full)', 'report/open_stock_full/index.php',
       'From production order to polyhouse: plants by stage, farmer orders and open stock',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Report'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'report/open_stock_full/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the Report group
SELECT g.groupname, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Report' ORDER BY m.modulename;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
