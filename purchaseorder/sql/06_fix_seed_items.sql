-- =====================================================================
-- 06  Inventory: seed packs fit the category type (data)
-- Database : karjeefarm
-- Run AFTER 05_schema_category_type_seed_pack.sql. Safe to run more than once:
-- every step only touches rows that still need it. Rows are picked by
-- condition, never by fixed id.
--
-- What it does
--   A. Backup table inventory_purchase_item_master_bak_06 (every seed-linked item, once).
--   B. Items in an ITEM category lose their seed link (e.g. item "Other" in category "other").
--   C. Items of an Inactive seed become Inactive.
--   D. Every seed in a SEED category that has no item gets one: "<seed name>", SKU SEED-<id>,
--      same category / sub category, unit PKT, seeds per packet and weight from the seed,
--      GST Exempt (HSN 1209), batch + expiry kept, main pack.
--   E. Each seed gets one main pack (the pack demand orders buy) where it has none:
--      an Active pack whose size matches the seed's packet weight, else the oldest Active pack.
--   F. Main pack: seeds per packet (pack_qty) and weight (pack_weight_g) copied from the seed
--      where the pack has none and its pack size does not say something else.
--   Existing item names are kept.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
--   1. Run the file as it is: it shows what it will change, does it, shows the result
--      and then ROLLS BACK (nothing saved; only the backup table is filled).
--   2. If the output looks right, change the last ROLLBACK; to COMMIT; and run again.
--   Undo: README_LIVE.md, "Undo 06".
-- =====================================================================

USE karjeefarm;

SET @OLD_SQL_SAFE_UPDATES = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- A. Backup (CREATE commits, so it is made before the transaction) ----------
CREATE TABLE IF NOT EXISTS inventory_purchase_item_master_bak_06 LIKE inventory_purchase_item_master;
INSERT INTO inventory_purchase_item_master_bak_06
SELECT i.* FROM inventory_purchase_item_master i
WHERE i.seed_id IS NOT NULL AND TRIM(i.seed_id) <> ''
  AND NOT EXISTS (SELECT 1 FROM inventory_purchase_item_master_bak_06 b WHERE b.item_id = i.item_id);

START TRANSACTION;

-- ---------- BEFORE ----------
SELECT 'BEFORE B: item in an ITEM category linked to a seed (link removed)' AS step,
       i.item_id, i.item_name, i.category_id, c.CategoryName, i.seed_id
FROM inventory_purchase_item_master i
JOIN plant_category_master c ON c.CategoryID = i.category_id
WHERE c.category_type = 'ITEM' AND i.seed_id IS NOT NULL AND TRIM(i.seed_id) <> '';

SELECT 'BEFORE D: seed with no item' AS step, s.SeedID, s.SeedName, s.CategoryID, c.category_type,
       s.Status, s.WeightPerPacket, s.CountPerPackate,
       IF(c.category_type = 'SEED', 'item will be made', 'left alone (not a Seed category)') AS action
FROM seed_master s
LEFT JOIN plant_category_master c ON c.CategoryID = s.CategoryID
WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_item_master i WHERE i.seed_id = CONCAT('', s.SeedID));

-- ---------- B. ITEM categories: no seed link ----------
UPDATE inventory_purchase_item_master i
JOIN plant_category_master c ON c.CategoryID = i.category_id
SET i.seed_id = NULL, i.is_main_pack = 0
WHERE c.category_type = 'ITEM' AND i.seed_id IS NOT NULL AND TRIM(i.seed_id) <> '';

-- ---------- C. Inactive seed -> its packs Inactive ----------
UPDATE inventory_purchase_item_master i
JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
SET i.status = 'Inactive'
WHERE s.Status = 'Inactive' AND i.status = 'Active';

-- ---------- D. An item for every seed (Seed categories) that has none ----------
INSERT INTO inventory_purchase_item_master
    (seed_id, is_main_pack, item_name, sku, category_id, subcategory_id,
     base_uom, purchase_uom, sale_uom, conversion_factor, unit, unit_size, pack_qty, pack_weight_g,
     hsn_code, gst_taxability, cgst, sgst, igst, tax_percent,
     purchase_price, mrp, min_stock, batch_required, expiry_required, serial_required,
     description, status)
SELECT CONCAT('', s.SeedID), 1,
       CASE WHEN EXISTS (SELECT 1 FROM inventory_purchase_item_master x WHERE LOWER(x.item_name) = LOWER(TRIM(s.SeedName)))
              OR EXISTS (SELECT 1 FROM seed_master s2 WHERE TRIM(s2.SeedName) = TRIM(s.SeedName) AND s2.SeedID <> s.SeedID)
            THEN CONCAT(TRIM(s.SeedName), ' (seed ', s.SeedID, ')')
            ELSE TRIM(s.SeedName) END,
       CASE WHEN EXISTS (SELECT 1 FROM inventory_purchase_item_master x WHERE x.sku = CONCAT('SEED-', s.SeedID))
            THEN CONCAT('SEED-', s.SeedID, '-1')
            ELSE CONCAT('SEED-', s.SeedID) END,
       s.CategoryID,
       CASE WHEN TRIM(COALESCE(s.SubCategoryID, '')) REGEXP '^[0-9]+$' THEN CAST(TRIM(s.SubCategoryID) AS UNSIGNED) ELSE 0 END,
       'PKT', 'PKT', 'PKT', 1, 'PKT',
       CASE WHEN TRIM(COALESCE(s.WeightPerPacket, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
                 AND CAST(TRIM(s.WeightPerPacket) AS DECIMAL(12,3)) > 0
            THEN CONCAT(TRIM(s.WeightPerPacket), ' g') ELSE NULL END,
       CASE WHEN TRIM(COALESCE(s.CountPerPackate, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
                 AND CAST(TRIM(s.CountPerPackate) AS DECIMAL(15,2)) > 0
            THEN CAST(TRIM(s.CountPerPackate) AS DECIMAL(15,2)) ELSE 1 END,
       CASE WHEN TRIM(COALESCE(s.WeightPerPacket, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
                 AND CAST(TRIM(s.WeightPerPacket) AS DECIMAL(12,3)) > 0
            THEN CAST(TRIM(s.WeightPerPacket) AS DECIMAL(12,3)) ELSE NULL END,
       '1209', 'Exempt', 0, 0, 0, 0,
       COALESCE(s.Price, 0), 0, 0, 1, 1, 0,
       'Made from the seed master by sql/06 (seed pack).',
       IF(s.Status = 'Inactive', 'Inactive', 'Active')
FROM seed_master s
JOIN plant_category_master c ON c.CategoryID = s.CategoryID AND c.category_type = 'SEED'
WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_item_master i WHERE i.seed_id = CONCAT('', s.SeedID));

-- ---------- E. One main pack per seed ----------
DROP TEMPORARY TABLE IF EXISTS tmp_inv06_main;
CREATE TEMPORARY TABLE tmp_inv06_main AS
SELECT s.SeedID AS seed_id,
       (SELECT i.item_id FROM inventory_purchase_item_master i
        WHERE i.seed_id = CONCAT('', s.SeedID)
        ORDER BY (i.status = 'Active') DESC,
                 (TRIM(COALESCE(s.WeightPerPacket, '')) <> ''
                  AND TRIM(REGEXP_REPLACE(LOWER(COALESCE(i.unit_size, '')), '[[:space:]]*(g|gm|gms|gr|grm|grms|gram|grams)$', ''))
                      = TRIM(s.WeightPerPacket)) DESC,
                 i.item_id ASC
        LIMIT 1) AS item_id
FROM seed_master s
WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_item_master i
                  WHERE i.seed_id = CONCAT('', s.SeedID) AND i.is_main_pack = 1);

UPDATE inventory_purchase_item_master i
JOIN tmp_inv06_main t ON t.item_id = i.item_id
SET i.is_main_pack = 1
WHERE i.is_main_pack = 0;

-- ---------- F. Main pack: seeds per packet + weight from the seed, where missing ----------
-- only when the pack has no size text, or its size is the seed's packet weight in grams
UPDATE inventory_purchase_item_master i
JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
SET i.pack_qty = CAST(TRIM(s.CountPerPackate) AS DECIMAL(15,2))
WHERE i.is_main_pack = 1
  AND (i.pack_qty IS NULL OR i.pack_qty <= 1)
  AND TRIM(COALESCE(s.CountPerPackate, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
  AND CAST(TRIM(s.CountPerPackate) AS DECIMAL(15,2)) > 1
  AND (TRIM(COALESCE(i.unit_size, '')) = ''
       OR TRIM(REGEXP_REPLACE(LOWER(i.unit_size), '[[:space:]]*(g|gm|gms|gr|grm|grms|gram|grams)$', '')) = TRIM(s.WeightPerPacket));

UPDATE inventory_purchase_item_master i
JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
SET i.pack_weight_g = CAST(TRIM(s.WeightPerPacket) AS DECIMAL(12,3)),
    i.unit_size = IF(TRIM(COALESCE(i.unit_size, '')) = '', CONCAT(TRIM(s.WeightPerPacket), ' g'), i.unit_size)
WHERE i.is_main_pack = 1
  AND i.pack_weight_g IS NULL
  AND TRIM(COALESCE(s.WeightPerPacket, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
  AND CAST(TRIM(s.WeightPerPacket) AS DECIMAL(12,3)) > 0
  AND (TRIM(COALESCE(i.unit_size, '')) = ''
       OR TRIM(REGEXP_REPLACE(LOWER(i.unit_size), '[[:space:]]*(g|gm|gms|gr|grm|grms|gram|grams)$', '')) = TRIM(s.WeightPerPacket));

-- ---------- AFTER ----------
SELECT 'AFTER: counts' AS step,
       (SELECT COUNT(*) FROM seed_master) AS seeds,
       (SELECT COUNT(*) FROM seed_master s WHERE EXISTS (SELECT 1 FROM inventory_purchase_item_master i WHERE i.seed_id = CONCAT('', s.SeedID))) AS seeds_with_item,
       (SELECT COUNT(*) FROM seed_master s WHERE EXISTS (SELECT 1 FROM inventory_purchase_item_master i WHERE i.seed_id = CONCAT('', s.SeedID) AND i.is_main_pack = 1)) AS seeds_with_main_pack,
       (SELECT COUNT(*) FROM inventory_purchase_item_master WHERE description = 'Made from the seed master by sql/06 (seed pack).') AS items_made_by_06;

SELECT 'CHECK: item in a SEED category with no seed (link it: Item Master, filter "Seed not linked")' AS step,
       i.item_id, i.item_name, c.CategoryName, i.status
FROM inventory_purchase_item_master i
JOIN plant_category_master c ON c.CategoryID = i.category_id
WHERE c.category_type = 'SEED' AND NOT (COALESCE(i.seed_id, '') REGEXP '^[1-9][0-9]*$')
ORDER BY c.CategoryName, i.item_name;

SELECT 'CHECK: main pack differs from the seed (demand uses the seed values; fix in Item Master)' AS step,
       s.SeedID, s.SeedName, s.WeightPerPacket, s.CountPerPackate,
       i.item_id, i.item_name, i.unit_size, i.pack_weight_g, i.pack_qty
FROM inventory_purchase_item_master i
JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
WHERE i.is_main_pack = 1
  AND (   (i.pack_qty > 1 AND TRIM(COALESCE(s.CountPerPackate, '')) REGEXP '^[0-9]+([.][0-9]+)?$'
           AND i.pack_qty <> CAST(TRIM(s.CountPerPackate) AS DECIMAL(15,2)))
       OR (i.pack_weight_g IS NULL AND TRIM(COALESCE(s.WeightPerPacket, '')) NOT IN ('', '0')))
ORDER BY s.SeedName;

SELECT 'CHECK: seed with more than one main pack' AS step, i.seed_id, COUNT(*) AS main_packs
FROM inventory_purchase_item_master i
WHERE i.is_main_pack = 1
GROUP BY i.seed_id
HAVING COUNT(*) > 1;

-- Change ROLLBACK to COMMIT after checking the output above.
ROLLBACK;

DROP TEMPORARY TABLE IF EXISTS tmp_inv06_main;
SET SQL_SAFE_UPDATES = @OLD_SQL_SAFE_UPDATES;
