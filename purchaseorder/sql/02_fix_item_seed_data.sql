-- =====================================================================
-- 02  Inventory: fill the new item / seed columns and repair wrong stock
-- Database : karjeefarm
-- Run AFTER 01_schema_item_seed_split.sql. Safe to run more than once: every
-- step only touches rows that are still wrong. Rows are picked by condition,
-- never by fixed id.
--
-- What it does
--   A. Backup tables *_bak_02 (kept for undo, filled only once per row).
--   B. Order lines get item_id:
--        manual orders  : item_id = old seed_id (it held the item id), seed_id = the item's seed
--        demand orders  : (created_by = 'System') seed_id stays the SeedID,
--                         item_id = the item master row linked to that seed
--   C. Transfer lines get master_item_id, stock log rows get item_id.
--   D. Transfers: the old Dispatch / Receive picked stock rows "loosely" and could take
--      the stock of a related item (an item whose seed id equals this item's id, or the
--      other way round). Each transfer line is now linked to its log row (reference_id =
--      transfer request id; until now it was always 0) and, where the log took the wrong
--      item, the log and the stock are moved to the right item.
--   E. Receipts of demand orders that were booked on the wrong item are moved to the right
--      item: receipt line, IN log row and the stock at that location.
--   F. seed_id = the real seed id on stock rows, log rows, receipt lines, transfer lines.
--   G. Order lines with rate 0 take the rate from their receipt; order totals that are
--      0 are worked out again. Demand rows that are on an order but show "Pending"
--      again go back to "Ordered".
--
-- HOW TO RUN (MySQL Workbench / phpMyAdmin / mysql client):
--   Click in the editor WITHOUT selecting any text and press Ctrl+Shift+Enter.
--   1. Run the file as it is: it shows what it will change, does it, shows the
--      result and then ROLLS BACK (nothing saved).
--   2. If the AFTER output looks right, change the last line ROLLBACK; to COMMIT;
--      and run again.
--   Undo: the old rows are in the *_bak_02 tables.
-- =====================================================================

USE karjeefarm;

SET @old_safe_updates_02 = @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

-- ---------- A. Backup tables (CREATE commits, so they are made before the transaction) ----------
CREATE TABLE IF NOT EXISTS inventory_purchase_order_items_bak_02   LIKE inventory_purchase_order_items;
CREATE TABLE IF NOT EXISTS inventory_purchase_receipt_items_bak_02 LIKE inventory_purchase_receipt_items;
CREATE TABLE IF NOT EXISTS inventory_stock_location_bak_02         LIKE inventory_stock_location;
CREATE TABLE IF NOT EXISTS inventory_transactions_log_bak_02       LIKE inventory_transactions_log;
CREATE TABLE IF NOT EXISTS inventory_transfer_items_bak_02         LIKE inventory_transfer_items;
CREATE TABLE IF NOT EXISTS inventory_purchase_orders_bak_02        LIKE inventory_purchase_orders;
CREATE TABLE IF NOT EXISTS inventory_purchase_demand_alerts_bak_02 LIKE inventory_purchase_demand_alerts;

-- Transfer fix (step D) runs row by row, so it lives in a procedure (made before the transaction)
DROP PROCEDURE IF EXISTS inv02_fix_transfer_logs;
DELIMITER $$
CREATE PROCEDURE inv02_fix_transfer_logs()
BEGIN
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_row INT; DECLARE v_req INT; DECLARE v_from INT; DECLARE v_to INT; DECLARE v_item INT;
    DECLARE v_qty DECIMAL(15,2); DECLARE v_at DATETIME; DECLARE v_status VARCHAR(20); DECLARE v_reqno VARCHAR(50);
    DECLARE v_log INT; DECLARE v_wrong INT; DECLARE v_pass INT; DECLARE v_loc INT; DECLARE v_type VARCHAR(20); DECLARE v_sign INT;
    DECLARE cur CURSOR FOR
        SELECT ti.item_id, tr.request_id, tr.from_location_id, tr.to_location_id, ti.master_item_id,
               ti.quantity_approved, tr.created_at, tr.status, tr.request_number
        FROM inventory_transfer_items ti
        JOIN inventory_transfer_requests tr ON tr.request_id = ti.request_id
        WHERE tr.status IN ('Dispatched', 'Completed') AND ti.quantity_approved > 0 AND ti.master_item_id > 0
        ORDER BY tr.created_at, tr.request_id, ti.item_id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    OPEN cur;
    lines_loop: LOOP
        FETCH cur INTO v_row, v_req, v_from, v_to, v_item, v_qty, v_at, v_status, v_reqno;
        IF v_done = 1 THEN LEAVE lines_loop; END IF;

        SET v_pass = 1;
        WHILE v_pass <= 2 DO
            -- pass 1 = goods leaving (TRANSFER_OUT at the source), pass 2 = goods arriving (TRANSFER_IN, only when Completed)
            IF v_pass = 1 THEN SET v_loc = v_from; SET v_type = 'TRANSFER_OUT'; SET v_sign = -1;
            ELSE SET v_loc = v_to; SET v_type = 'TRANSFER_IN'; SET v_sign = 1; END IF;

            IF (v_pass = 1 OR v_status = 'Completed')
               AND NOT EXISTS (SELECT 1 FROM inventory_transactions_log
                               WHERE trans_type = v_type AND reference_type = 'TR_REQ' AND reference_id = v_req
                                 AND item_id = v_item AND location_id = v_loc) THEN
                -- the right item, not yet linked to a transfer
                SET v_log = (SELECT log_id FROM inventory_transactions_log
                             WHERE trans_type = v_type AND reference_type = 'TR_REQ' AND COALESCE(reference_id, 0) = 0
                               AND location_id = v_loc AND item_id = v_item AND qty_change = v_sign * v_qty AND created_at >= v_at
                             ORDER BY log_id LIMIT 1);
                IF v_log IS NOT NULL THEN
                    UPDATE inventory_transactions_log
                    SET reference_id = v_req, notes = CONCAT(COALESCE(notes, ''), ' (', v_reqno, ')')
                    WHERE log_id = v_log;
                ELSE
                    -- a related item took the movement instead
                    SET v_log = (SELECT l.log_id FROM inventory_transactions_log l
                                 WHERE l.trans_type = v_type AND l.reference_type = 'TR_REQ' AND COALESCE(l.reference_id, 0) = 0
                                   AND l.location_id = v_loc AND l.qty_change = v_sign * v_qty AND l.created_at >= v_at
                                   AND l.item_id <> v_item
                                   AND (l.item_id IN (SELECT im.seed_id + 0 FROM inventory_purchase_item_master im
                                                      WHERE im.item_id = v_item AND im.seed_id REGEXP '^[0-9]+$')
                                        OR l.item_id IN (SELECT im2.item_id FROM inventory_purchase_item_master im2
                                                         WHERE im2.seed_id REGEXP '^[0-9]+$' AND im2.seed_id + 0 = v_item))
                                 ORDER BY l.log_id LIMIT 1);
                    IF v_log IS NOT NULL THEN
                        SET v_wrong = (SELECT item_id FROM inventory_transactions_log WHERE log_id = v_log);
                        INSERT INTO tmp_inv02_transfer_fix (request_number, log_id, location_id, movement, wrong_item_id, right_item_id, qty)
                        VALUES (v_reqno, v_log, v_loc, v_type, v_wrong, v_item, v_qty);
                        UPDATE inventory_transactions_log
                        SET item_id = v_item, reference_id = v_req, notes = CONCAT(COALESCE(notes, ''), ' (', v_reqno, ')')
                        WHERE log_id = v_log;
                        -- undo the movement on the wrong item, put it on the right item
                        INSERT INTO inventory_stock_location (item_id, location_id, quantity) VALUES (v_wrong, v_loc, -v_sign * v_qty)
                            ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity);
                        INSERT INTO inventory_stock_location (item_id, location_id, quantity) VALUES (v_item, v_loc, v_sign * v_qty)
                            ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity);
                    END IF;
                END IF;
            END IF;
            SET v_pass = v_pass + 1;
        END WHILE;
    END LOOP;
    CLOSE cur;
END$$
DELIMITER ;

DROP TEMPORARY TABLE IF EXISTS tmp_inv02_transfer_fix;
CREATE TEMPORARY TABLE tmp_inv02_transfer_fix (
    request_number VARCHAR(50), log_id INT, location_id INT, movement VARCHAR(20),
    wrong_item_id INT, right_item_id INT, qty DECIMAL(15,2)
);

START TRANSACTION;

-- backups (only rows not yet backed up)
INSERT INTO inventory_purchase_order_items_bak_02 SELECT p.* FROM inventory_purchase_order_items p
    WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_order_items_bak_02 b WHERE b.po_item_id = p.po_item_id);
INSERT INTO inventory_purchase_receipt_items_bak_02 SELECT r.* FROM inventory_purchase_receipt_items r
    WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_receipt_items_bak_02 b WHERE b.receipt_item_id = r.receipt_item_id);
INSERT INTO inventory_stock_location_bak_02 SELECT s.* FROM inventory_stock_location s
    WHERE NOT EXISTS (SELECT 1 FROM inventory_stock_location_bak_02 b WHERE b.item_id = s.item_id AND b.location_id = s.location_id);
INSERT INTO inventory_transactions_log_bak_02 SELECT l.* FROM inventory_transactions_log l
    WHERE NOT EXISTS (SELECT 1 FROM inventory_transactions_log_bak_02 b WHERE b.log_id = l.log_id);
INSERT INTO inventory_transfer_items_bak_02 SELECT t.* FROM inventory_transfer_items t
    WHERE NOT EXISTS (SELECT 1 FROM inventory_transfer_items_bak_02 b WHERE b.item_id = t.item_id);
INSERT INTO inventory_purchase_orders_bak_02 SELECT o.* FROM inventory_purchase_orders o
    WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_orders_bak_02 b WHERE b.po_id = o.po_id);
INSERT INTO inventory_purchase_demand_alerts_bak_02 SELECT a.* FROM inventory_purchase_demand_alerts a
    WHERE NOT EXISTS (SELECT 1 FROM inventory_purchase_demand_alerts_bak_02 b WHERE b.id = a.id);

-- ---------- BEFORE: stock of the items this file may move ----------
SELECT 'BEFORE stock' AS step, s.item_id, im.item_name, s.location_id, s.quantity
FROM inventory_stock_location s
LEFT JOIN inventory_purchase_item_master im ON im.item_id = s.item_id
ORDER BY s.location_id, s.item_id;

-- ---------- B. Order lines ----------
-- manual orders: the old seed_id column held the item id
UPDATE inventory_purchase_order_items poi
JOIN inventory_purchase_orders po ON po.po_id = poi.po_id
SET poi.item_id = poi.seed_id
WHERE poi.item_id IS NULL AND poi.seed_id > 0 AND COALESCE(po.created_by, '') <> 'System';

UPDATE inventory_purchase_order_items poi
JOIN inventory_purchase_orders po ON po.po_id = poi.po_id
LEFT JOIN inventory_purchase_item_master im ON im.item_id = poi.item_id
SET poi.seed_id = IF(im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 > 0, im.seed_id + 0, NULL)
WHERE poi.item_id > 0 AND COALESCE(po.created_by, '') <> 'System';

-- demand orders: seed_id is the SeedID; item_id = the item linked to that seed
UPDATE inventory_purchase_order_items poi
JOIN inventory_purchase_orders po ON po.po_id = poi.po_id
JOIN inventory_purchase_item_master im ON im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 = poi.seed_id
SET poi.item_id = im.item_id
WHERE poi.item_id IS NULL AND poi.seed_id > 0 AND po.created_by = 'System';

SELECT 'B order lines' AS step, poi.po_id, po.po_number, po.created_by, poi.po_item_id, poi.item_id, im.item_name, poi.seed_id
FROM inventory_purchase_order_items poi
JOIN inventory_purchase_orders po ON po.po_id = poi.po_id
LEFT JOIN inventory_purchase_item_master im ON im.item_id = poi.item_id
WHERE po.created_by = 'System' OR poi.item_id IS NULL
ORDER BY poi.po_id;

-- ---------- C. Transfer lines and log rows: the item id ----------
UPDATE inventory_transfer_items SET master_item_id = seed_id WHERE master_item_id IS NULL AND seed_id > 0;
UPDATE inventory_transactions_log SET item_id = seed_id WHERE item_id IS NULL AND seed_id > 0;

-- ---------- D. Transfers: link log rows and repair the ones that took the wrong item ----------
CALL inv02_fix_transfer_logs();
SELECT 'D transfer moved to right item' AS step, f.*, iw.item_name AS wrong_item, ir.item_name AS right_item
FROM tmp_inv02_transfer_fix f
LEFT JOIN inventory_purchase_item_master iw ON iw.item_id = f.wrong_item_id
LEFT JOIN inventory_purchase_item_master ir ON ir.item_id = f.right_item_id;

-- ---------- E. Demand-order receipts booked on the wrong item ----------
DROP TEMPORARY TABLE IF EXISTS tmp_inv02_rcpt;
CREATE TEMPORARY TABLE tmp_inv02_rcpt AS
SELECT ri.receipt_item_id, ri.receipt_id, r.location_id, ri.item_id AS wrong_item_id,
       MIN(poi.item_id) AS right_item_id, MIN(poi.seed_id) AS seed_id, ri.quantity
FROM inventory_purchase_receipt_items ri
JOIN inventory_purchase_receipts r ON r.receipt_id = ri.receipt_id
JOIN inventory_purchase_orders po ON po.po_id = r.po_id AND po.created_by = 'System'
JOIN inventory_purchase_order_items poi ON poi.po_id = po.po_id AND poi.seed_id = ri.item_id
     AND poi.item_id > 0 AND poi.item_id <> ri.item_id
GROUP BY ri.receipt_item_id, ri.receipt_id, r.location_id, ri.item_id, ri.quantity;

SELECT 'E receipt moved to right item' AS step, t.*, iw.item_name AS wrong_item, ir.item_name AS right_item
FROM tmp_inv02_rcpt t
LEFT JOIN inventory_purchase_item_master iw ON iw.item_id = t.wrong_item_id
LEFT JOIN inventory_purchase_item_master ir ON ir.item_id = t.right_item_id;

UPDATE inventory_stock_location s
JOIN (SELECT wrong_item_id, location_id, SUM(quantity) AS qty FROM tmp_inv02_rcpt GROUP BY wrong_item_id, location_id) x
  ON x.wrong_item_id = s.item_id AND x.location_id = s.location_id
SET s.quantity = s.quantity - x.qty;

INSERT INTO inventory_stock_location (item_id, location_id, quantity)
SELECT right_item_id, location_id, SUM(quantity) FROM tmp_inv02_rcpt GROUP BY right_item_id, location_id
ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity);

UPDATE inventory_transactions_log l
JOIN tmp_inv02_rcpt t ON l.reference_type = 'RECEIPT' AND l.reference_id = t.receipt_id
     AND l.item_id = t.wrong_item_id AND l.location_id = t.location_id AND l.trans_type = 'IN'
SET l.item_id = t.right_item_id;

UPDATE inventory_purchase_receipt_items ri
JOIN tmp_inv02_rcpt t ON t.receipt_item_id = ri.receipt_item_id
SET ri.item_id = t.right_item_id, ri.seed_id = t.seed_id;

-- ---------- F. seed_id = the real seed id everywhere ----------
UPDATE inventory_stock_location s
LEFT JOIN inventory_purchase_item_master im ON im.item_id = s.item_id
SET s.seed_id = IF(im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 > 0, im.seed_id + 0, NULL);

UPDATE inventory_transactions_log l
LEFT JOIN inventory_purchase_item_master im ON im.item_id = l.item_id
SET l.seed_id = IF(im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 > 0, im.seed_id + 0, NULL)
WHERE l.item_id > 0;

UPDATE inventory_purchase_receipt_items ri
LEFT JOIN inventory_purchase_item_master im ON im.item_id = ri.item_id
SET ri.seed_id = IF(im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 > 0, im.seed_id + 0, NULL)
WHERE ri.item_id > 0;

UPDATE inventory_transfer_items ti
LEFT JOIN inventory_purchase_item_master im ON im.item_id = ti.master_item_id
SET ti.seed_id = IF(im.seed_id REGEXP '^[0-9]+$' AND im.seed_id + 0 > 0, im.seed_id + 0, NULL)
WHERE ti.master_item_id > 0;

-- link old receipt lines to their order line where the order has exactly one line for that item
UPDATE inventory_purchase_receipt_items ri
JOIN inventory_purchase_receipts r ON r.receipt_id = ri.receipt_id
JOIN (SELECT po_id, item_id, MIN(po_item_id) AS po_item_id, COUNT(*) AS n
      FROM inventory_purchase_order_items WHERE item_id > 0 GROUP BY po_id, item_id) one
  ON one.po_id = r.po_id AND one.item_id = ri.item_id AND one.n = 1
SET ri.po_item_id = one.po_item_id
WHERE ri.po_item_id IS NULL;

-- ---------- G. Rates / totals of orders that show 0, demand rows ----------
UPDATE inventory_purchase_order_items poi
JOIN (SELECT ri.po_item_id, MAX(ri.unit_price) AS rate, MAX(ri.gst_percent) AS gst
      FROM inventory_purchase_receipt_items ri WHERE ri.po_item_id > 0 AND ri.unit_price > 0 GROUP BY ri.po_item_id) x
  ON x.po_item_id = poi.po_item_id
SET poi.unit_price = x.rate,
    poi.gst_percent = IF(poi.gst_percent > 0, poi.gst_percent, x.gst),
    poi.taxable_amount = ROUND(poi.quantity * x.rate, 2),
    poi.gst_amount = ROUND(poi.quantity * x.rate * IF(poi.gst_percent > 0, poi.gst_percent, x.gst) / 100, 2),
    poi.total_price = ROUND(poi.quantity * x.rate * (1 + IF(poi.gst_percent > 0, poi.gst_percent, x.gst) / 100), 2)
WHERE COALESCE(poi.unit_price, 0) = 0;

UPDATE inventory_purchase_orders po
JOIN (SELECT po_id, SUM(taxable_amount) AS taxable, SUM(gst_amount) AS gst, SUM(total_price) AS total
      FROM inventory_purchase_order_items GROUP BY po_id) x ON x.po_id = po.po_id
SET po.taxable_amount = x.taxable, po.gst_amount = x.gst, po.total_amount = x.total
WHERE COALESCE(po.total_amount, 0) = 0 AND x.total > 0;

UPDATE inventory_purchase_demand_alerts a
JOIN inventory_purchase_orders po ON po.po_id = a.po_id AND po.status <> 'Cancelled'
SET a.status = 'Ordered'
WHERE a.status = 'Pending' AND a.po_id > 0;

-- ---------- AFTER ----------
SELECT 'AFTER stock' AS step, s.item_id, im.item_name, s.seed_id, s.location_id, s.quantity,
       IF(s.quantity < 0, 'CHECK: below zero', '') AS note
FROM inventory_stock_location s
LEFT JOIN inventory_purchase_item_master im ON im.item_id = s.item_id
ORDER BY s.location_id, s.item_id;

SELECT 'AFTER order totals' AS step, po.po_number, po.status, po.total_amount
FROM inventory_purchase_orders po
WHERE po.created_by = 'System'
ORDER BY po.po_id;

SELECT 'AFTER transfer logs still not linked (should be 0)' AS step, COUNT(*) AS log_rows
FROM inventory_transactions_log
WHERE reference_type = 'TR_REQ' AND COALESCE(reference_id, 0) = 0;

-- Change ROLLBACK to COMMIT after checking the output above.
ROLLBACK;

DROP PROCEDURE IF EXISTS inv02_fix_transfer_logs;
SET SQL_SAFE_UPDATES = @old_safe_updates_02;
