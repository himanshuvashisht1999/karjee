-- =====================================================================
-- 02_menu_grafting.sql
-- Adds the new sidebar group "Grafting Process" (new module krf_grafting/) with 2 pages:
--   1. Grafting Plan     (krf_grafting/index.php)        grafted orders due for grafting in the next 7 days + make demand
--   2. Grafting Demands  (krf_grafting/demand_list.php)  all demands, cancel
-- The old "Grafting Module" group is not touched.
-- Run AFTER 01 and after the krf_grafting/ code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee,
--   see connection.php "db_auth"). The USE line below selects dbauthorization (live).
--
-- No fixed ids:
--   * company / subcompany / project and the sidebar position are copied from the old
--     "Grafting Module" group (one new group for each project that has it);
--   * new groupid / moduleids = highest on this server + 1, + 2, ...;
--   * module settings (integration type, align, size) are copied from the old "grafting_module" page row;
--   * a group or page that already exists for that project is skipped.
-- Admin (role 0) sees the pages at once; other users need them ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: the group it copies from (must be at least 1 row)
SELECT sno, companyid, subcompanyid, projectid, vieworderby, groupid, groupname, status
FROM login_group_master_client WHERE groupname = 'Grafting Module';

-- 1. The group
SET @next_gid := (SELECT IFNULL(MAX(groupid), 10000000) FROM login_group_master_client);

INSERT INTO login_group_master_client (companyid, subcompanyid, projectid, vieworderby, groupid, groupname, status)
SELECT g.companyid, g.subcompanyid, g.projectid, g.vieworderby, (@next_gid := @next_gid + 1), 'Grafting Process', 'active'
FROM login_group_master_client g
WHERE g.groupname = 'Grafting Module'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Grafting Module' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_group_master_client p
                  WHERE p.groupname = 'Grafting Process'
                    AND p.companyid <=> g.companyid AND p.subcompanyid <=> g.subcompanyid AND p.projectid <=> g.projectid)
ORDER BY g.sno;

-- 2. The pages
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT p.companyid, p.subcompanyid, p.projectid, pg.ord, p.groupid, NULL,
       (@next_mid := @next_mid + 1),
       pg.modulename, pg.folder, pg.purpose, NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client p
JOIN (
    SELECT 1 AS ord, 'Grafting Plan' AS modulename, 'krf_grafting/index.php' AS folder,
           'Grafted orders due for grafting in the next 7 days; make demands' AS purpose
    UNION ALL SELECT 2, 'Grafting Demands', 'krf_grafting/demand_list.php', 'All grafting demands; cancel a demand'
) pg
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'grafting_module'
                       AND s.companyid <=> p.companyid AND s.subcompanyid <=> p.subcompanyid AND s.projectid <=> p.projectid)
WHERE p.groupname = 'Grafting Process'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = pg.folder
                    AND x.companyid <=> p.companyid AND x.subcompanyid <=> p.subcompanyid AND x.projectid <=> p.projectid)
ORDER BY p.sno, pg.ord;

-- Check: the group and its pages
SELECT g.groupid, g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_group_master_client g
JOIN login_modules_master_client m ON m.groupid = g.groupid
WHERE g.groupname = 'Grafting Process'
ORDER BY g.projectid, m.vieworderby;

-- Must both be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;
SELECT COUNT(*) AS duplicate_groupids FROM (
  SELECT groupid FROM login_group_master_client GROUP BY groupid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
