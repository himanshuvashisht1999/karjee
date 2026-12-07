-- =====================================================================
-- 02_menu_opensale_demand.sql
-- Adds two pages to existing sidebar groups, at the end of each group:
--   * "Open Sale Demand"         (krf_opensale_demand/demand_list.php)    -> group "Dispatch Management"
--   * "Open Sale Demand Loading" (krf_opensale_demand/demand_loading.php) -> group "Polyhouse"
-- Run AFTER 01 and after the krf_opensale_demand/ code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee,
--   see connection.php "db_auth"). The USE line below selects dbauthorization (live).
--
-- No fixed ids:
--   * one page for each project that has the group (its groupid is looked up);
--   * new moduleid = highest on this server + 1, + 2, ...;
--   * view order = highest in that group + 1;
--   * module settings (integration type, align, size) are copied from "Internal Dispatch"
--     (dispatchmanagementsystem/internaldispatch.php) / "Germination Check" (germination_check/index.php), else defaults;
--   * skipped when the page already exists for that project.
-- Admin (role 0) sees the pages at once; other users need them ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: the groups (must be at least 1 row each)
SELECT sno, companyid, subcompanyid, projectid, groupid, groupname, status
FROM login_group_master_client WHERE groupname IN ('Dispatch Management', 'Polyhouse');

-- 1) Dispatch Management > Open Sale Demand
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid,
       (SELECT IFNULL(MAX(m.vieworderby), 0) + 1 FROM login_modules_master_client m WHERE m.groupid = g.groupid),
       g.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Open Sale Demand', 'krf_opensale_demand/demand_list.php',
       'Demand Ready to sale plants for an open sale centre, bed-wise, with vehicle', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'dispatchmanagementsystem/internaldispatch.php' AND s.groupid = g.groupid)
WHERE g.groupname = 'Dispatch Management'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Dispatch Management' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'krf_opensale_demand/demand_list.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- 2) Polyhouse > Open Sale Demand Loading
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid,
       (SELECT IFNULL(MAX(m.vieworderby), 0) + 1 FROM login_modules_master_client m WHERE m.groupid = g.groupid),
       g.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Open Sale Demand Loading', 'krf_opensale_demand/demand_loading.php',
       'Scan one tray per bed of an open sale demand; the trays move for open sale', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'germination_check/index.php' AND s.groupid = g.groupid)
WHERE g.groupname = 'Polyhouse'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Polyhouse' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'krf_opensale_demand/demand_loading.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new pages (2 rows per project)
SELECT g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername IN ('krf_opensale_demand/demand_list.php', 'krf_opensale_demand/demand_loading.php');

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
