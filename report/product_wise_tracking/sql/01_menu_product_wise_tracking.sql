-- =====================================================================
-- 01_menu_product_wise_tracking.sql
-- Adds "Product Wise Tracking" (report/product_wise_tracking/index.php) to the "Report" sidebar group.
-- The page shows plants available to sell (not booked for any farmer), crop / variety / batch / bed wise.
-- Run after the report/product_wise_tracking/ folder is deployed. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- An older test row of this page (open_stock/index.php, any group) is moved here instead of duplicated.
-- No table or data change in karjeefarm: the page only reads.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- 1. An earlier row of the same page (old path) becomes this one
UPDATE login_modules_master_client m
JOIN login_group_master_client g
  ON g.groupname = 'Report'
 AND g.companyid <=> m.companyid AND g.subcompanyid <=> m.subcompanyid AND g.projectid <=> m.projectid
SET m.groupid = g.groupid,
    m.modulename = 'Product Wise Tracking',
    m.modulefoldername = 'report/product_wise_tracking/index.php',
    m.purposetext = 'Plants available to sell (not booked for any farmer): crop, variety, batch and bed wise; grafted and non-grafted'
WHERE m.modulefoldername = 'open_stock/index.php';

-- 2. Add it where it is missing
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, NULL, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Product Wise Tracking', 'report/product_wise_tracking/index.php',
       'Plants available to sell (not booked for any farmer): crop, variety, batch and bed wise; grafted and non-grafted',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Report'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'report/product_wise_tracking/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: one row per Report group, name "Product Wise Tracking"
SELECT g.groupname, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername IN ('report/product_wise_tracking/index.php', 'open_stock/index.php');

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
