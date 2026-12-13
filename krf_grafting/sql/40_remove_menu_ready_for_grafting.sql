-- 40: hide "Mark Ready for Grafting" from the sidebar (live auth DB). Nothing is deleted.
-- Use the Ready for Grafting button on Verified Tray Movement instead. Safe to run twice.
USE dbauthorization;
SET SQL_SAFE_UPDATES = 0;
UPDATE login_modules_master_client SET status = 'deactive' WHERE modulefoldername = 'krf_grafting/ready_grafting.php';
SELECT modulename, status FROM login_modules_master_client WHERE modulefoldername = 'krf_grafting/ready_grafting.php';
