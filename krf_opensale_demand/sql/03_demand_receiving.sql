-- =====================================================================
-- 03_demand_receiving.sql
-- Open Sale Demand: receiving at the open sale centre (user, 2026-12-07).
--   Loading (Polyhouse) now only sends the trays: status 'Move for Opensale', not sellable yet.
--   On Dispatch Management > Open Sale Demand the centre person confirms the trays received per bed:
--     received trays -> krf_opensale_stocks (status OpenSale, sellable) at the centre's location;
--     trays not received -> lost (status 'Tray Dead').
--
-- krf_opensale_demand_loading + state ('Sent' / 'Received' / 'Lost'), receipt_id, received_by, received_at
-- krf_opensale_demand_receipt (new): one row per receiving (trays sent / received / lost, plants received, remark)
--
-- Trays loaded BEFORE this change were already put in open sale stock at loading: they are marked Received
-- (received_at = loaded_at, received_by = 'At loading'). Nothing else is changed.
--
-- DATABASE: karjeefarm. Run AFTER 01 and BEFORE the new code. Safe to run more than once.
-- MySQL Workbench: Execute all (Ctrl+Shift+Enter) with no text selected.
-- =====================================================================

USE karjeefarm;
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand_loading' AND COLUMN_NAME = 'state');
SET @sql := IF(@need = 1, 'ALTER TABLE krf_opensale_demand_loading
        ADD COLUMN state ENUM(''Sent'',''Received'',''Lost'') NOT NULL DEFAULT ''Sent'' AFTER new_status,
        ADD COLUMN receipt_id INT UNSIGNED NULL DEFAULT NULL AFTER loaded_at,
        ADD COLUMN received_by VARCHAR(150) NULL DEFAULT NULL AFTER receipt_id,
        ADD COLUMN received_at DATETIME NULL DEFAULT NULL AFTER received_by,
        ADD INDEX idx_osdl_state (demand_id, state)',
                          'SELECT ''loading.state already there'' AS info');
SET @first_time := @need;
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Trays loaded before receiving existed are already open sale stock: mark them Received (only the first time)
UPDATE krf_opensale_demand_loading SET state = 'Received', received_at = loaded_at, received_by = 'At loading'
WHERE @first_time = 1 AND state = 'Sent' AND received_at IS NULL;

CREATE TABLE IF NOT EXISTS krf_opensale_demand_receipt (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_id       INT UNSIGNED NOT NULL,
    demand_no       VARCHAR(20)  NULL DEFAULT NULL,
    projectid       INT          NOT NULL,
    centre_id       INT          NULL DEFAULT NULL,
    centre_name     VARCHAR(200) NULL DEFAULT NULL,
    trays_sent      INT          NOT NULL DEFAULT 0,
    trays_received  INT          NOT NULL DEFAULT 0,
    trays_lost      INT          NOT NULL DEFAULT 0,
    plants_sent     INT          NOT NULL DEFAULT 0,
    plants_received INT          NOT NULL DEFAULT 0,
    remark          VARCHAR(500) NULL DEFAULT NULL COMMENT 'needed when trays are lost',
    received_by     VARCHAR(150) NULL DEFAULT NULL,
    received_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_osdr_demand (demand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check (all 1)
SELECT
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand_loading'
      AND COLUMN_NAME IN ('state', 'receipt_id', 'received_by', 'received_at')) = 4 AS loading_has_receive_columns,
  (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'krf_opensale_demand_receipt') AS receipt_table;
SELECT state, COUNT(*) trays FROM krf_opensale_demand_loading GROUP BY state;

SET SQL_SAFE_UPDATES = @old_safe_updates;
