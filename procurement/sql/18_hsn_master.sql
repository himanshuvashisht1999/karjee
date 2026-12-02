-- =====================================================================
-- 18_hsn_master.sql
-- HSN Master (like a Tally stock group with GST details): one row per HSN code with its GST rate.
-- Items and seeds point at it (inventory_purchase_item_master.hsn_id; every seed has its own stock item there),
-- so changing the rate of an HSN changes it for every item / seed in it.
--   proc_hsn                                  hsn_code (4, 6 or 8 digits), description, gst_rate, status
--   inventory_purchase_item_master.hsn_id     link to proc_hsn (NULL = no HSN yet)
-- The old columns hsn_code / tax_percent / cgst / sgst / igst on the item are still filled (old modules read them).
-- Existing data: every valid HSN code already on items or categories is copied in (GST rate from the items, else 0),
-- and items are linked to it by their code. Invalid codes (like "0" or 7 / 9 digits) are left as they are.
-- Run BEFORE the new code is deployed. Safe to run more than once.
-- DATABASE: karjeefarm
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

CREATE TABLE IF NOT EXISTS proc_hsn (
    hsn_id      INT AUTO_INCREMENT PRIMARY KEY,
    hsn_code    VARCHAR(8)    NOT NULL,
    description VARCHAR(255)  NOT NULL DEFAULT '',
    gst_rate    DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    status      ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_by  VARCHAR(100)  NULL,
    created_at  DATETIME      NULL,
    updated_by  VARCHAR(100)  NULL,
    updated_at  DATETIME      NULL,
    UNIQUE KEY uq_hsn_code (hsn_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_purchase_item_master' AND COLUMN_NAME = 'hsn_id');
SET @s := IF(@c = 0, "ALTER TABLE inventory_purchase_item_master ADD COLUMN hsn_id INT NULL AFTER hsn_code, ADD INDEX idx_item_hsn (hsn_id)",
             "SELECT 'inventory_purchase_item_master.hsn_id already there' AS note");
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Copy in the HSN codes already used on items (valid 4 / 6 / 8 digit codes only)
INSERT IGNORE INTO proc_hsn (hsn_code, description, gst_rate, status, created_by, created_at)
SELECT x.code,
       CASE LEFT(x.code, 4)
           WHEN '0602' THEN 'Live plants, cuttings and saplings'
           WHEN '1207' THEN 'Oil seeds'
           WHEN '1209' THEN 'Seeds for sowing'
           WHEN '1211' THEN 'Medicinal plants'
           WHEN '3105' THEN 'Fertilizers (mixed)'
           WHEN '3919' THEN 'Plastic tape / self-adhesive film'
           WHEN '3920' THEN 'Plastic sheet and film'
           WHEN '3923' THEN 'Plastic containers, bags and lids'
           WHEN '4819' THEN 'Paper boxes and cartons'
           WHEN '4821' THEN 'Paper labels'
           WHEN '5305' THEN 'Coir and coconut fibre'
           WHEN '5608' THEN 'Nets and netting'
           WHEN '7216' THEN 'Iron / steel angles and sections'
           WHEN '7217' THEN 'Iron / steel wire'
           WHEN '9612' THEN 'Ribbons'
           ELSE 'Copied from items'
       END,
       x.rate, 'Active', 'setup', NOW()
FROM (SELECT TRIM(hsn_code) AS code, MAX(IFNULL(tax_percent, 0)) AS rate
      FROM inventory_purchase_item_master
      WHERE TRIM(IFNULL(hsn_code, '')) REGEXP '^([0-9]{4}|[0-9]{6}|[0-9]{8})$'
      GROUP BY TRIM(hsn_code)) x;

-- ... and the HSN codes on categories
INSERT IGNORE INTO proc_hsn (hsn_code, description, gst_rate, status, created_by, created_at)
SELECT x.code,
       CASE LEFT(x.code, 4) WHEN '0602' THEN 'Live plants, cuttings and saplings' WHEN '1211' THEN 'Medicinal plants' ELSE x.cats END,
       0, 'Active', 'setup', NOW()
FROM (SELECT TRIM(HSNCode) AS code, LEFT(GROUP_CONCAT(CategoryName ORDER BY CategoryName SEPARATOR ', '), 255) AS cats
      FROM plant_category_master
      WHERE TRIM(IFNULL(HSNCode, '')) REGEXP '^([0-9]{4}|[0-9]{6}|[0-9]{8})$'
      GROUP BY TRIM(HSNCode)) x;

-- Link items to their HSN by code (only items not linked yet)
UPDATE inventory_purchase_item_master i
JOIN proc_hsn h ON h.hsn_code = TRIM(i.hsn_code)
SET i.hsn_id = h.hsn_id
WHERE i.hsn_id IS NULL;

SELECT h.hsn_code, h.description, h.gst_rate, COUNT(i.item_id) AS items
FROM proc_hsn h LEFT JOIN inventory_purchase_item_master i ON i.hsn_id = h.hsn_id
GROUP BY h.hsn_id ORDER BY h.hsn_code;

SET SQL_SAFE_UPDATES = @old_safe_updates;
