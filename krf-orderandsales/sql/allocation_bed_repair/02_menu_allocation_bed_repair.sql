-- =====================================================================
-- 02_menu_allocation_bed_repair.sql
-- Adds the page "Allocation Bed Repair" to the "Dispatch Management" group in the left sidebar.
-- Run AFTER the code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database that the app uses on that server
--   * live server and 192.168.1.65  -> dbauthorization
--   * localhost (this checkout)     -> dbauthorization_karjee
--   (see connection.php "db_auth"). Select it first, e.g.  USE dbauthorization;
--
-- No fixed ids:
--   * one page row for every "Dispatch Management" group (each project that has one);
--   * the new moduleid is the highest moduleid on this server + 1, + 2, ...;
--   * integration type / align / size are copied from that project's
--     "krf-orderandsales/timetable_finaldispatch.php" (Allocation & Dispatch Schedule) row;
--   * a project that already has the page is skipped.
-- Admin (role 0) sees the page at once; other users need it ticked in User Login Management.
-- =====================================================================

-- Preview: the groups it will add the page to (must be at least 1 row)
SELECT sno, companyid, subcompanyid, projectid, groupid, groupname
FROM login_group_master_client WHERE groupname = 'Dispatch Management';

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, src.vieworderby, g.groupid, NULL,
       (@next_mid := @next_mid + 1),
       'Allocation Bed Repair', 'krf-orderandsales/allocation_bed_repair.php',
       'Fix allocation rows where batch quantity or beds were saved wrong', NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client g
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'krf-orderandsales/timetable_finaldispatch.php'
                       AND s.companyid <=> g.companyid AND s.subcompanyid <=> g.subcompanyid AND s.projectid <=> g.projectid)
WHERE g.groupname = 'Dispatch Management'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Dispatch Management' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client m
                  WHERE m.modulefoldername = 'krf-orderandsales/allocation_bed_repair.php'
                    AND m.companyid <=> g.companyid AND m.subcompanyid <=> g.subcompanyid AND m.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new page row(s)
SELECT g.groupname, m.projectid, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername = 'krf-orderandsales/allocation_bed_repair.php';

-- Must be 0: duplicate module ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;
