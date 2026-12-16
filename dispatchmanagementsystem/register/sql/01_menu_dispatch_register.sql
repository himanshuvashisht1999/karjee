-- =====================================================================
-- 01_menu_dispatch_register.sql
-- Adds "Dispatch Register" (dispatchmanagementsystem/register/index.php) to the "Dispatch Management"
-- sidebar group: every order on one page with its step (to allocate, allocated not loaded,
-- in crop loading, loaded not gone, dispatched), by period (late, today, this week, this month ...); Excel and Print.
-- Run after the dispatchmanagementsystem/register/ folder is deployed. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- No table or data change in karjeefarm: the page only reads.
-- Admin sees the page at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: the Dispatch Management group(s) (must be at least 1 row)
SELECT sno, companyid, subcompanyid, projectid, groupid, groupname, status
FROM login_group_master_client WHERE groupname = 'Dispatch Management';

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid,
       (SELECT IFNULL(MAX(m.vieworderby), 0) + 1 FROM login_modules_master_client m WHERE m.groupid = g.groupid),
       g.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Dispatch Register', 'dispatchmanagementsystem/register/index.php',
       'Every order on one page: to allocate, allocated, in crop loading, loaded, dispatched - by week or month', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'krf_opensale_demand/demand_list.php' AND s.groupid = g.groupid)
WHERE g.groupname = 'Dispatch Management'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Dispatch Management' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'dispatchmanagementsystem/register/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new page
SELECT g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername = 'dispatchmanagementsystem/register/index.php';

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
