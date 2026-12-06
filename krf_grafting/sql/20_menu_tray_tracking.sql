-- =====================================================================
-- 20_menu_tray_tracking.sql
-- Adds the page "Tray Tracking" (krf_grafting/tray_tracking.php) to the
-- existing sidebar group "Grafting Process", at the end of that group.
-- Run AFTER 19 and after the krf_grafting/ code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee,
--   see connection.php "db_auth"). The USE line below selects dbauthorization (live).
--
-- No fixed ids:
--   * one page for each project that has a "Grafting Process" group (its groupid is looked up);
--   * new moduleid = highest on this server + 1, + 2, ...;
--   * view order = highest in that group + 1;
--   * module settings (integration type, align, size) are copied from the Grafting Process page
--     "Grafting Demands" (krf_grafting/demand_list.php), else defaults;
--   * skipped when the page already exists for that project.
-- Admin (role 0) sees the page at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: the Grafting Process group(s) (must be at least 1 row)
SELECT sno, companyid, subcompanyid, projectid, groupid, groupname, status
FROM login_group_master_client WHERE groupname = 'Grafting Process';

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid,
       (SELECT IFNULL(MAX(m.vieworderby), 0) + 1 FROM login_modules_master_client m WHERE m.groupid = g.groupid),
       g.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Tray Tracking', 'krf_grafting/tray_tracking.php',
       'Finished and received grafted trays in the grafting unit: trays per rack and level, filter by rack, level and dispatch date', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'krf_grafting/demand_list.php' AND s.groupid = g.groupid)
WHERE g.groupname = 'Grafting Process'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Grafting Process' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'krf_grafting/tray_tracking.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new page
SELECT g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername = 'krf_grafting/tray_tracking.php';

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
