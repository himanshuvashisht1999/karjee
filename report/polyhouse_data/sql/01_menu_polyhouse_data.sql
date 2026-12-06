-- =====================================================================
-- 01_menu_polyhouse_data.sql
-- Adds "Polyhouse Data" (report/polyhouse_data/index.php) to the "Report" sidebar group:
-- every tray of the plant details by production order: total plants, dispatched and pending, with a tray status filter.
-- Run after the report/polyhouse_data/ and report/functions/ folders are deployed. Safe to run more than once.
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
       'Polyhouse Data', 'report/polyhouse_data/index.php',
       'All trays by production order: total plants, dispatched and pending, for the tray statuses you choose',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Report'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'report/polyhouse_data/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the Report group
SELECT g.groupname, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Report' ORDER BY m.modulename;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
