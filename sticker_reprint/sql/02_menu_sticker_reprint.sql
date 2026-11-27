-- =====================================================================
-- 02_menu_sticker_reprint.sql
-- Adds "Missing Sticker Reprint" (sticker_reprint/index.php) to the
-- "Sowing & Germination Modules" sidebar group (next to "Reprint QR Sticker").
-- Run after the sticker_reprint/ folder is deployed and 01 has been run. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, NULL, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Missing Sticker Reprint', 'sticker_reprint/index.php',
       'Reprint stickers of trays with a double or lost sticker: codes printed but never scanned, per production order', NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Sowing & Germination Modules'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'sticker_reprint/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the new row
SELECT g.groupname, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE m.modulefoldername = 'sticker_reprint/index.php';

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
