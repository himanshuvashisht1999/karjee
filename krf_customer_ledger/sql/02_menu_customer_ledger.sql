-- =====================================================================
-- 02_menu_customer_ledger.sql
-- Adds "Customer Ledger" (krf_customer_ledger/index.php) to the "Orders & Advance Payment" sidebar group:
-- each customer's ledger (bills Dr, money received Cr, balance) and the customer advance (receive once, use on any order).
-- Run after the krf_customer_ledger/ folder is deployed and 01_create_customer_opening_balance.sql has run. Safe to run more than once.
-- DATABASE: the AUTH database (live: dbauthorization). The USE line below selects it.
--           On the local copy change it to: USE dbauthorization_karjee;
-- No fixed ids: the group is found by name, the moduleid is the highest on this server + 1.
-- No change in karjeefarm (the table is made by 01).
-- =====================================================================

USE dbauthorization;   -- live auth / menu database (connection.php: db_auth)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;

SET @next_mid := (SELECT IFNULL(MAX(moduleid), 10000000) FROM login_modules_master_client);

INSERT INTO login_modules_master_client
      (companyid, subcompanyid, projectid, vieworderby, groupid, subgroupid, moduleid, modulename, modulefoldername,
       purposetext, subaction, ispasswordprotected, integrationtype, status, modulealign, modulesize)
SELECT g.companyid, g.subcompanyid, g.projectid, NULL, g.groupid, NULL, (@next_mid := @next_mid + 1),
       'Customer Ledger', 'krf_customer_ledger/index.php',
       'Customer ledger (opening, bills Dr, received Cr, balance) and customer advance usable on any order',
       NULL, 'no', 'internal', 'active', 'left', 'full'
FROM login_group_master_client g
WHERE g.groupname = 'Orders & Advance Payment'
  AND NOT EXISTS (SELECT 1 FROM login_modules_master_client x
                  WHERE x.modulefoldername = 'krf_customer_ledger/index.php'
                    AND x.companyid <=> g.companyid AND x.subcompanyid <=> g.subcompanyid AND x.projectid <=> g.projectid)
ORDER BY g.sno;

-- Check: the Orders & Advance Payment group
SELECT g.groupname, m.moduleid, m.modulename, m.modulefoldername, m.status
FROM login_modules_master_client m JOIN login_group_master_client g ON g.groupid = m.groupid
WHERE g.groupname = 'Orders & Advance Payment' ORDER BY m.modulename;

SELECT COUNT(*) AS duplicate_moduleids FROM (
  SELECT moduleid FROM login_modules_master_client GROUP BY moduleid HAVING COUNT(*) > 1) d;

SET SQL_SAFE_UPDATES = @old_safe_updates;
