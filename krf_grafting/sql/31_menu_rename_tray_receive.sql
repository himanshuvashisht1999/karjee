-- =====================================================================
-- 31_menu_rename_tray_receive.sql
-- Renames the Grafting Process page "Day Completion" (krf_grafting/day_completion.php) to "Tray Receive" (user, 2026-12-10).
-- Same page and file, only the menu name changes. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization; localhost: dbauthorization_karjee, see connection.php "db_auth").
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

UPDATE login_modules_master_client
SET modulename = 'Tray Receive'
WHERE modulefoldername = 'krf_grafting/day_completion.php' AND modulename <> 'Tray Receive';

-- Check: must show "Tray Receive"
SELECT projectid, vieworderby, moduleid, modulename, modulefoldername, status
FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/day_completion.php';

SET SQL_SAFE_UPDATES = @old_safe_updates;
