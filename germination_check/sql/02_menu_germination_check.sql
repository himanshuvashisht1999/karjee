-- =====================================================================
-- 02_menu_germination_check.sql
-- Adds "Germination Check" (germination_check/index.php) to the Polyhouse sidebar group.
-- Run AFTER 01 and after the code is deployed. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization, local: dbauthorization_karjee). USE it first.
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- Admin (role 0) sees it at once; other users need it ticked in User Login Management.
-- =====================================================================

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, 6, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Germination Check', 'germination_check/index.php',
       'Check at least 10% of the trays of a production order and get its germination % and failure %', NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Polyhouse'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'germination_check/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

SELECT m.vieworderby, m.modulename, m.modulefoldername
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Polyhouse' ORDER BY g.projectid, m.vieworderby;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;
