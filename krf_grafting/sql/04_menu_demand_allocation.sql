-- =====================================================================
-- 04_menu_demand_allocation.sql
-- Adds the page "Grafting Demand Allocation" (krf_grafting/demand_allocation.php) to the
-- existing sidebar group "Dispatch Management", at the end of that group.
-- Run AFTER 01, 03 and 05 and after the krf_grafting/ code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee,
--   see connection.php "db_auth"). The USE line below selects dbauthorization (live).
--
-- No fixed ids:
--   * one page for each project that has a "Dispatch Management" group (its groupid is looked up);
--   * new moduleid = highest on this server + 1, + 2, ...;
--   * view order = highest in that group + 1;
--   * module settings (integration type, align, size) are copied from the Dispatch Management page
--     "Internal Dispatch" (dispatchmanagementsystem/internaldispatch.php), else defaults;
--   * skipped when the page already exists for that project.
-- Admin (role 0) sees the page at once; other users need it ticked in User Login Management.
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
       'Grafting Demand Allocation', 'krf_grafting/demand_allocation.php',
       'Take root and scion plants for grafting demands from polyhouse beds', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'dispatchmanagementsystem/internaldispatch.php' AND s.groupid = g.groupid)
WHERE g.groupname = 'Dispatch Management'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Dispatch Management' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'krf_grafting/demand_allocation.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new page
SELECT g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername = 'krf_grafting/demand_allocation.php';

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
