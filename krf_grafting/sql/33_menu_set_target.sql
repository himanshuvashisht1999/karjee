-- =====================================================================
-- 33_menu_set_target.sql
-- Adds the page "Set Target" (krf_grafting/target.php) to the sidebar group "Grafting Process", RIGHT BEFORE "Labour Allocation"
-- (user, 2026-12-10: copy of Grafting Module > Set Grafting Target in the new module; same table krf_grafting_target_daily,
-- so no karjeefarm change). Labour Allocation and the pages below it move down one place (first run only). Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee, see connection.php "db_auth").
-- No fixed ids. Admin (role 0) sees the page at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- 1. make room: Labour Allocation and below move down one (only in groups without the new page)
UPDATE login_modules_master_client m
JOIN login_modules_master_client la ON la.groupid = m.groupid AND la.modulefoldername = 'krf_grafting/labour_allocation.php'
SET m.vieworderby = m.vieworderby + 1
WHERE m.vieworderby >= la.vieworderby
  AND NOT EXISTS (SELECT 1 FROM (SELECT groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/target.php') x
                  WHERE x.groupid = m.groupid);

-- 2. the new page in the free place (Labour Allocation - 1)
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT la.companyid, la.subcompanyid, la.projectid, la.vieworderby - 1, la.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Set Target', 'krf_grafting/target.php',
       'Day target: trays one labour must finish, per grafting unit and date (used for Today''s target and the bonus)', NULL, 'no',
       COALESCE(la.integrationtype, 'internal'), 'active', COALESCE(la.modulealign, 'left'), COALESCE(la.modulesize, 'full')
FROM login_modules_master_client la
WHERE la.modulefoldername = 'krf_grafting/labour_allocation.php'
  AND la.sno IN (SELECT MIN(y.sno) FROM (SELECT sno, groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/labour_allocation.php') y GROUP BY y.groupid)
  AND NOT EXISTS (SELECT 1 FROM (SELECT groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/target.php') x
                  WHERE x.groupid = la.groupid)
ORDER BY la.sno;

-- Check: Grafting Process pages in menu order
SELECT g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Grafting Process'
ORDER BY g.projectid, m.vieworderby;

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
