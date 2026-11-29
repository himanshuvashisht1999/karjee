-- =====================================================================
-- 07_create_settings.sql
-- Small key/value table for Procurement settings.
-- Database : karjeefarm. Safe to run more than once. No fixed ids.
--
-- Used for: seed_sync_on = '1' once the admin has checked the seed-to-item matches on the
-- "Match seeds to items" page. From then on Seed Master is the one place for seeds:
--   * every active seed gets its stock item automatically (unless it looks like an existing item,
--     then it waits on that page for the admin to confirm);
--   * the name, category and sub-category of seed items always follow Seed Master.
-- Do NOT copy the row from local to live: on live the admin turns it on from the page after checking live's matches.
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

CREATE TABLE IF NOT EXISTS proc_settings (
    name        VARCHAR(50)  NOT NULL,
    value       VARCHAR(500) NULL,
    updated_by  VARCHAR(100) NULL,
    updated_at  DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'proc_settings';

SET SQL_SAFE_UPDATES = @old_safe_updates;
