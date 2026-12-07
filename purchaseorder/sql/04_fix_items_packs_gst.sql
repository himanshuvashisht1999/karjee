-- =====================================================================
-- 04  Inventory: one pack size = one item, pack data and GST on the item
-- Database : karjeefarm
-- Run AFTER 03_schema_tally_units.sql. Safe to run more than once: every step
-- only touches rows that are still in the old shape. Rows are picked by
-- condition, never by fixed id.
--
-- What it does
--   A. Backup tables *_bak_04 (filled only once per row).
--   B. Items with more than one pack size (old "Packaging Variants" rows, e.g. 10g and 50g):
--      stock is kept per item, so two sizes could not be told apart. Each extra size becomes
--      its own item "<name> - <size>" (copy of the item: category, units, GST, seed link) and
--      its pack row moves to the new item. The size that orders / bills already use stays on
--      the old item. Rows without a size, or used by an order / bill, are NOT split
--      (shown at the end for a manual check).
--   C. Items with one pack row: pack size, contents per pack, purchase rate and MRP are copied
--      onto the item (only where the item still has none).
--   D. GST: one rate per item (tax_percent). Old CGST / SGST / IGST become that rate
--      (IGST, else CGST + SGST); CGST = SGST = half, IGST = rate. Items with a rate get
--      Taxability "Taxable"; items with rate 0 stay "not set" until someone chooses
--      Taxable / Exempt / Nil Rated in the Item Master.
--   E. Sale unit = base unit; empty purchase (alternate) unit = base unit.
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
--   1. Run the file as it is: it shows what it will change, does it, shows the result
--      and then ROLLS BACK (nothing saved).
--   2. If the output looks right, change the last line ROLLBACK; to COMMIT; and run again.
--   Undo: the old rows are in the *_bak_04 tables.
-- =====================================================================

USE karjeefarm;

SET @OLD_SQL_SAFE_UPDATES = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- A. Backup tables (CREATE commits, so they are made before the transaction) ----------
CREATE TABLE IF NOT EXISTS inventory_purchase_item_master_bak_04 LIKE inventory_purchase_item_master;
CREATE TABLE IF NOT EXISTS inventory_purchase_item_units_bak_04  LIKE inventory_purchase_item_units;

DROP PROCEDURE IF EXISTS inv04_split_packs;
DELIMITER $$
CREATE PROCEDURE inv04_split_packs()
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_unit_id INT;
    DECLARE v_item_id INT;
    DECLARE v_size VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
    DECLARE v_new_id INT;
    DECLARE v_name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
    DECLARE v_sku VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
    DECLARE cur CURSOR FOR
        SELECT u.item_unit_id, u.item_id, TRIM(u.unit_size)
        FROM inventory_purchase_item_units u
        JOIN tmp_inv04_keep k ON k.item_id = u.item_id
        WHERE u.item_unit_id <> k.keep_unit_id
          AND TRIM(COALESCE(u.unit_size, '')) <> ''
          AND NOT EXISTS (SELECT 1 FROM inventory_purchase_order_items p WHERE p.unit_id = u.item_unit_id)
          AND NOT EXISTS (SELECT 1 FROM inventory_purchase_receipt_items r WHERE r.unit_id = u.item_unit_id)
        ORDER BY u.item_id, u.item_unit_id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    OPEN cur;
    split_loop: LOOP
        FETCH cur INTO v_unit_id, v_item_id, v_size;
        IF v_done = 1 THEN
            LEAVE split_loop;
        END IF;

        SELECT CONCAT(TRIM(item_name), ' - ', v_size),
               CONCAT(COALESCE(NULLIF(TRIM(sku), ''), CONCAT('ITEM-', item_id)), '-', v_unit_id)
          INTO v_name, v_sku
          FROM inventory_purchase_item_master WHERE item_id = v_item_id;
        IF EXISTS (SELECT 1 FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER(v_name)) THEN
            SET v_name = CONCAT(v_name, ' (', v_unit_id, ')');
        END IF;
        IF EXISTS (SELECT 1 FROM inventory_purchase_item_master WHERE sku = v_sku) THEN
            SET v_sku = CONCAT(v_sku, '-B');
        END IF;

        INSERT INTO inventory_purchase_item_master
            (seed_id, item_name, sku, category_id, subcategory_id, base_uom, purchase_uom, sale_uom, conversion_factor,
             unit, unit_size, pack_qty, hsn_code, gst_taxability, cgst, sgst, igst, tax_percent, purchase_price, mrp,
             min_stock, batch_required, expiry_required, serial_required, description, photo_path, status)
        SELECT m.seed_id, v_name, v_sku, m.category_id, m.subcategory_id, m.base_uom, m.purchase_uom, m.sale_uom, m.conversion_factor,
               u.unit, u.unit_size, u.pack_qty, m.hsn_code, m.gst_taxability, m.cgst, m.sgst, m.igst, m.tax_percent, u.purchase_price, u.mrp,
               m.min_stock, m.batch_required, m.expiry_required, m.serial_required,
               CONCAT('Pack size ', v_size, ' (made from item #', m.item_id, ' "', TRIM(m.item_name), '": one pack size = one item).'),
               m.photo_path, m.status
        FROM inventory_purchase_item_master m
        JOIN inventory_purchase_item_units u ON u.item_unit_id = v_unit_id
        WHERE m.item_id = v_item_id;
        SET v_new_id = LAST_INSERT_ID();

        UPDATE inventory_purchase_item_units SET item_id = v_new_id WHERE item_unit_id = v_unit_id;
        INSERT INTO tmp_inv04_split (old_item_id, new_item_id, unit_id, size_text) VALUES (v_item_id, v_new_id, v_unit_id, v_size);
    END LOOP;
    CLOSE cur;
END$$
DELIMITER ;

START TRANSACTION;

-- backups (only rows not yet backed up)
INSERT IGNORE INTO inventory_purchase_item_master_bak_04 SELECT * FROM inventory_purchase_item_master;
INSERT IGNORE INTO inventory_purchase_item_units_bak_04  SELECT * FROM inventory_purchase_item_units;

-- ---------- B. One pack size = one item ----------
-- the pack row that stays on the old item: the one orders / bills use, else the first one
DROP TEMPORARY TABLE IF EXISTS tmp_inv04_keep;
CREATE TEMPORARY TABLE tmp_inv04_keep AS
SELECT u.item_id,
       COALESCE(MIN(CASE WHEN EXISTS (SELECT 1 FROM inventory_purchase_order_items p WHERE p.unit_id = u.item_unit_id)
                           OR EXISTS (SELECT 1 FROM inventory_purchase_receipt_items r WHERE r.unit_id = u.item_unit_id)
                         THEN u.item_unit_id END),
                MIN(u.item_unit_id)) AS keep_unit_id
FROM inventory_purchase_item_units u
JOIN inventory_purchase_item_master m ON m.item_id = u.item_id
GROUP BY u.item_id
HAVING COUNT(*) > 1;

DROP TEMPORARY TABLE IF EXISTS tmp_inv04_split;
CREATE TEMPORARY TABLE tmp_inv04_split (old_item_id INT, new_item_id INT, unit_id INT, size_text VARCHAR(100)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SELECT 'B BEFORE: items with more than one pack size' AS step, u.item_id, m.item_name, u.item_unit_id, u.unit_size,
       u.purchase_price, (u.item_unit_id = k.keep_unit_id) AS stays_on_item
FROM inventory_purchase_item_units u
JOIN tmp_inv04_keep k ON k.item_id = u.item_id
JOIN inventory_purchase_item_master m ON m.item_id = u.item_id
ORDER BY u.item_id, u.item_unit_id;

CALL inv04_split_packs();

-- old item: add its own size to the name when the name does not say it yet
UPDATE inventory_purchase_item_master m
JOIN (SELECT DISTINCT old_item_id FROM tmp_inv04_split) s ON s.old_item_id = m.item_id
JOIN tmp_inv04_keep k ON k.item_id = m.item_id
JOIN inventory_purchase_item_units u ON u.item_unit_id = k.keep_unit_id
SET m.item_name = CONCAT(TRIM(m.item_name), ' - ', TRIM(u.unit_size))
WHERE TRIM(COALESCE(u.unit_size, '')) <> ''
  AND REPLACE(LOWER(m.item_name), ' ', '') NOT LIKE CONCAT('%', REPLACE(LOWER(TRIM(u.unit_size)), ' ', ''), '%')
  AND NOT EXISTS (SELECT 1 FROM (SELECT item_name FROM inventory_purchase_item_master) x
                  WHERE LOWER(x.item_name) = LOWER(CONCAT(TRIM(m.item_name), ' - ', TRIM(u.unit_size))));

SELECT 'B new items (one per extra pack size)' AS step, s.old_item_id, o.item_name AS old_item_now, s.new_item_id, n.item_name AS new_item, n.sku, n.seed_id
FROM tmp_inv04_split s
JOIN inventory_purchase_item_master o ON o.item_id = s.old_item_id
JOIN inventory_purchase_item_master n ON n.item_id = s.new_item_id
ORDER BY s.old_item_id, s.new_item_id;

-- ---------- C. Pack data from the single pack row onto the item ----------
UPDATE inventory_purchase_item_master m
JOIN (SELECT item_id, MIN(item_unit_id) AS unit_id FROM inventory_purchase_item_units GROUP BY item_id HAVING COUNT(*) = 1) one
  ON one.item_id = m.item_id
JOIN inventory_purchase_item_units u ON u.item_unit_id = one.unit_id
SET m.unit_size      = IF(TRIM(COALESCE(m.unit_size, '')) = '', NULLIF(TRIM(COALESCE(u.unit_size, '')), ''), m.unit_size),
    m.pack_qty       = IF(COALESCE(m.pack_qty, 1) = 1 AND COALESCE(u.pack_qty, 1) <> 1, u.pack_qty, m.pack_qty),
    m.purchase_price = IF(COALESCE(m.purchase_price, 0) = 0, COALESCE(u.purchase_price, 0), m.purchase_price),
    m.mrp            = IF(COALESCE(m.mrp, 0) = 0, COALESCE(u.mrp, 0), m.mrp);

-- ---------- D. GST: one rate ----------
SELECT 'D BEFORE: CGST/SGST/IGST that do not agree' AS step, item_id, item_name, cgst, sgst, igst, tax_percent
FROM inventory_purchase_item_master
WHERE COALESCE(tax_percent, 0) = 0 AND (COALESCE(igst, 0) > 0 OR COALESCE(cgst, 0) + COALESCE(sgst, 0) > 0)
  AND NOT (COALESCE(igst, 0) = COALESCE(cgst, 0) + COALESCE(sgst, 0) AND COALESCE(cgst, 0) = COALESCE(sgst, 0));

UPDATE inventory_purchase_item_master
SET tax_percent = CASE WHEN COALESCE(tax_percent, 0) > 0 THEN tax_percent
                       WHEN COALESCE(igst, 0) > 0 THEN igst
                       WHEN COALESCE(cgst, 0) + COALESCE(sgst, 0) > 0 THEN COALESCE(cgst, 0) + COALESCE(sgst, 0)
                       ELSE 0 END;
UPDATE inventory_purchase_item_master
SET cgst = ROUND(tax_percent / 2, 2), sgst = ROUND(tax_percent / 2, 2), igst = tax_percent
WHERE NOT (cgst <=> ROUND(tax_percent / 2, 2) AND sgst <=> ROUND(tax_percent / 2, 2) AND igst <=> tax_percent);
UPDATE inventory_purchase_item_master SET gst_taxability = 'Taxable'
WHERE tax_percent > 0 AND (gst_taxability IS NULL OR gst_taxability = '');

-- ---------- E. Units ----------
UPDATE inventory_purchase_item_master SET purchase_uom = base_uom
WHERE (purchase_uom IS NULL OR purchase_uom = '') AND base_uom IS NOT NULL AND base_uom <> '';
UPDATE inventory_purchase_item_master SET sale_uom = base_uom
WHERE NOT (sale_uom <=> base_uom) AND base_uom IS NOT NULL AND base_uom <> '';

-- ---------- AFTER ----------
SELECT 'AFTER: still more than one pack row (check by hand)' AS step, u.item_id, m.item_name, u.item_unit_id, u.unit_size, u.pack_qty, u.purchase_price
FROM inventory_purchase_item_units u
JOIN inventory_purchase_item_master m ON m.item_id = u.item_id
WHERE u.item_id IN (SELECT item_id FROM inventory_purchase_item_units GROUP BY item_id HAVING COUNT(*) > 1)
ORDER BY u.item_id, u.item_unit_id;

SELECT 'AFTER: counts' AS step,
       COUNT(*) AS items,
       SUM(purchase_uom <> base_uom AND conversion_factor = 1) AS conversion_missing,
       SUM(gst_taxability IS NULL OR gst_taxability = '') AS gst_not_set,
       SUM(gst_taxability = 'Taxable') AS taxable,
       SUM(TRIM(COALESCE(unit_size, '')) <> '') AS with_pack_size,
       SUM(purchase_price > 0) AS with_rate
FROM inventory_purchase_item_master;

-- Change ROLLBACK to COMMIT after checking the output above.
ROLLBACK;

DROP PROCEDURE IF EXISTS inv04_split_packs;
SET SQL_SAFE_UPDATES = @OLD_SQL_SAFE_UPDATES;
