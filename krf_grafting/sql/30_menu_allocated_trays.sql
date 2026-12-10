-- =====================================================================
-- 30_menu_allocated_trays.sql
-- Adds the page "Allocated Trays" (krf_grafting/allocated_trays.php) to the sidebar group "Grafting Process",
-- RIGHT AFTER "Labour Allocation" (user, 2026-12-10): pages below it move down one place (only on the first run).
-- The page lists every labour allocation (all orders) for the days picked, with View / Print stickers like the
-- Stickers page. No table is changed in karjeefarm. Run after the code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee, see connection.php "db_auth").
-- No fixed ids: groupid looked up per project, moduleid = highest + 1, settings copied from Labour Allocation.
-- Admin (role 0) sees the page at once; other users need it ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: Labour Allocation page(s) in the Grafting Process group (must be at least 1 row)
SELECT m.sno, m.projectid, m.groupid, m.vieworderby, m.modulename
FROM login_modules_master_client m WHERE m.modulefoldername = 'krf_grafting/labour_allocation.php';

-- 1. make room after Labour Allocation (only in groups that do not have the new page yet)
UPDATE login_modules_master_client m
JOIN login_modules_master_client la ON la.groupid = m.groupid AND la.modulefoldername = 'krf_grafting/labour_allocation.php'
SET m.vieworderby = m.vieworderby + 1
WHERE m.vieworderby > la.vieworderby
  AND NOT EXISTS (SELECT 1 FROM (SELECT groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/allocated_trays.php') x
                  WHERE x.groupid = m.groupid);

-- 2. the new page, view order = Labour Allocation + 1
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT la.companyid, la.subcompanyid, la.projectid, la.vieworderby + 1, la.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Allocated Trays', 'krf_grafting/allocated_trays.php',
       'Trays given to labours (all orders) for the days picked: view and print their tray stickers, remove trays not scanned', NULL, 'no',
       COALESCE(la.integrationtype, 'internal'), 'active', COALESCE(la.modulealign, 'left'), COALESCE(la.modulesize, 'full')
FROM login_modules_master_client la
WHERE la.modulefoldername = 'krf_grafting/labour_allocation.php'
  AND la.sno IN (SELECT MIN(y.sno) FROM (SELECT sno, groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/labour_allocation.php') y GROUP BY y.groupid)
  AND NOT EXISTS (SELECT 1 FROM (SELECT groupid FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/allocated_trays.php') x
                  WHERE x.groupid = la.groupid)
ORDER BY la.sno;

-- Check: Grafting Process pages in menu order (Allocated Trays right after Labour Allocation)
SELECT g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Grafting Process'
ORDER BY g.projectid, m.vieworderby;

-- Must be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
