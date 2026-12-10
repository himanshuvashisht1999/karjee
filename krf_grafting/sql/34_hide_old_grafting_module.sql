-- =====================================================================
-- 34_hide_old_grafting_module.sql   (user, 2026-12-10: "comment grafting module from sidebar")
-- Hides the OLD sidebar group "Grafting Module" (old pages in krf-orderandsales / grafting_module); the new
-- "Grafting Process" group (krf_grafting/) replaces it. NOTHING IS DELETED, no file and no data changed:
--   * its pages get status 'hidden-oldgrafting' (the sidebar shows only status 'active')
--   (the sidebar builds its groups from active pages, so a group with no active page is not shown; the group row is not touched)
-- Old targets / data stay; the old Set Grafting Target table is the same one the new Set Target page uses.
-- Safe to run more than once. UNDO is at the bottom (commented).
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee, see connection.php "db_auth").
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Preview: the old group and its pages
SELECT g.projectid, g.groupid, g.groupname, m.modulename, m.modulefoldername, m.status
FROM login_group_master_client g LEFT JOIN login_modules_master_client m ON m.groupid = g.groupid
WHERE g.groupname = 'Grafting Module';

UPDATE login_modules_master_client m
JOIN login_group_master_client g ON g.groupid = m.groupid
SET m.status = 'hidden-oldgrafting'
WHERE g.groupname = 'Grafting Module' AND m.status = 'active';

-- Check: must show hidden-oldgrafting everywhere
SELECT g.projectid, g.groupname, m.modulename, m.status
FROM login_group_master_client g LEFT JOIN login_modules_master_client m ON m.groupid = g.groupid
WHERE g.groupname = 'Grafting Module';

SET SQL_SAFE_UPDATES = @old_safe_updates;

-- UNDO (show the old Grafting Module again): run this line
-- UPDATE login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid SET m.status = 'active' WHERE g.groupname = 'Grafting Module' AND m.status = 'hidden-oldgrafting';
