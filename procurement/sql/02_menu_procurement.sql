-- =====================================================================
-- 02_menu_procurement.sql
-- Adds the "Procurement" group and its 7 pages to the left sidebar.
-- Run AFTER the procurement/ code is deployed. Safe to run more than once.
--
-- DATABASE: the AUTH database that the app uses on that server
--   * live server and 192.168.1.65  -> dbauthorization
--   * localhost (this checkout)     -> dbauthorization_karjee
--   (see connection.php "db_auth"). The USE line below selects dbauthorization (live).
--
-- No fixed ids:
--   * company / subcompany / project and the sidebar position are copied from the existing
--     "Inventory Management System" group (one Procurement group for each project that has it);
--   * the new groupid is the highest groupid on this server + 1;
--   * each new moduleid is the highest moduleid on this server + 1, + 2, ...;
--   * module settings (integration type, align, size) are copied from the old
--     "purchaseorder/index.php" module row;
--   * a group or page that already exists for that project is skipped.
-- Admin (role 0) sees the pages at once; other users need them ticked in User Login Management.
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

-- Preview: the group it copies from (must be at least 1 row)
SELECT sno, companyid, subcompanyid, projectid, vieworderby, groupid, groupname, status
FROM login_group_master_client WHERE groupname = 'Inventory Management System';

-- 1. The Procurement group
SET @next_gid := (SELECT IFNULL(MAX(groupid), 10000000) FROM login_group_master_client);

INSERT INTO login_group_master_client (companyid, subcompanyid, projectid, vieworderby, groupid, groupname, status)
SELECT g.companyid, g.subcompanyid, g.projectid, g.vieworderby, (@next_gid := @next_gid + 1), 'Procurement', 'active'
FROM login_group_master_client g
WHERE g.groupname = 'Inventory Management System'
  AND g.sno IN (SELECT MIN(x.sno) FROM login_group_master_client x
                WHERE x.groupname = 'Inventory Management System' GROUP BY x.companyid, x.subcompanyid, x.projectid)
  AND NOT EXISTS (SELECT 1 FROM login_group_master_client p
                  WHERE p.groupname = 'Procurement'
                    AND p.companyid <=> g.companyid AND p.subcompanyid <=> g.subcompanyid AND p.projectid <=> g.projectid)
ORDER BY g.sno;

-- 2. The pages, in sidebar order
SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT p.companyid, p.subcompanyid, p.projectid, pg.ord, p.groupid, NULL,
       (@next_mid := @next_mid + 1),
       pg.modulename, pg.folder, pg.purpose, NULL, 'no',
       COALESCE(src.integrationtype, 'internal'), 'active', COALESCE(src.modulealign, 'left'), COALESCE(src.modulesize, 'full')
FROM login_group_master_client p
JOIN (
    SELECT 1 AS ord, 'Purchase Orders' AS modulename, 'procurement/po_list.php' AS folder,
           'Create, approve and print purchase orders' AS purpose
    UNION ALL SELECT 2, 'Goods Receipt (GRN)', 'procurement/grn_list.php', 'Receive goods against a PO; adds stock'
    UNION ALL SELECT 3, 'Purchase Returns', 'procurement/return_list.php', 'Return goods to the vendor; debit note'
    UNION ALL SELECT 4, 'Vendor Master', 'procurement/vendor_master.php', 'Vendors (shared with Accounts payee master)'
    UNION ALL SELECT 5, 'Item Master', 'procurement/item_master.php', 'Items, pack sizes, GST, minimum stock'
    UNION ALL SELECT 6, 'Categories', 'procurement/category_master.php', 'Item categories and sub-categories'
    UNION ALL SELECT 7, 'Units (UOM)', 'procurement/uom_master.php', 'Units of measure'
) pg
LEFT JOIN login_modules_master_client src
       ON src.sno = (SELECT MIN(s.sno) FROM login_modules_master_client s
                     WHERE s.modulefoldername = 'purchaseorder/index.php'
                       AND s.companyid <=> p.companyid AND s.subcompanyid <=> p.subcompanyid AND s.projectid <=> p.projectid)
WHERE p.groupname = 'Procurement'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = pg.folder
                    AND x.companyid <=> p.companyid AND x.subcompanyid <=> p.subcompanyid AND x.projectid <=> p.projectid)
ORDER BY p.sno, pg.ord;

-- Check: the group and its 7 pages
SELECT g.groupid, g.groupname, g.projectid, m.vieworderby, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_group_master_client g
JOIN login_modules_master_client m ON m.groupid = g.groupid
WHERE g.groupname = 'Procurement'
ORDER BY g.projectid, m.vieworderby;

-- Must both be 0: duplicate ids
SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;
SELECT COUNT(*) AS duplicate_groupids FROM (
  SELECT groupid FROM login_group_master_client GROUP BY groupid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
