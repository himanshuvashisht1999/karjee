-- =====================================================================
-- 02_menu_hide_user_tracking.sql
-- Hides "Order User Tracking" and "Product User Tracking" from the Report menu (user's request,
-- 2026-11-27), so the Report group shows only "Product Wise Tracking".
-- They are set to status 'deactive', NOT deleted: to bring them back, set status = 'active'.
-- Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the rows are found by their page path.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- Before
SELECT moduleid, modulename, modulefoldername, status FROM login_modules_master_client
WHERE modulefoldername IN ('user_order_tracking/user_order_tracking.php', 'user_order_tracking/user_product_tracking.php');

UPDATE login_modules_master_client SET status = 'deactive'
WHERE modulefoldername IN ('user_order_tracking/user_order_tracking.php', 'user_order_tracking/user_product_tracking.php');

-- After: both should be 'deactive'
SELECT moduleid, modulename, modulefoldername, status FROM login_modules_master_client
WHERE modulefoldername IN ('user_order_tracking/user_order_tracking.php', 'user_order_tracking/user_product_tracking.php');

-- To undo:
-- UPDATE login_modules_master_client SET status = 'active'
-- WHERE modulefoldername IN ('user_order_tracking/user_order_tracking.php', 'user_order_tracking/user_product_tracking.php');

SET SQL_SAFE_UPDATES = @old_safe_updates;
