-- =====================================================================
-- 01_create_customer_opening_balance.sql
-- Customer Ledger (krf_customer_ledger/): one opening balance per customer.
--   Dr = the customer owed us money on the opening date, Cr = we held the customer's money (old advance).
--   It is shown only in the Customer Ledger. It is NOT money that can be used on a bill.
-- DATABASE: karjeefarm (live: the main data database). Safe to run more than once. No fixed ids.
-- =====================================================================

CREATE TABLE IF NOT EXISTS krf_customer_opening_balance (
  id            INT(11) NOT NULL AUTO_INCREMENT,
  companyid     INT(11) NOT NULL,
  subcompanyid  INT(11) NOT NULL,
  projectid     INT(11) NOT NULL,
  clientid      VARCHAR(155) NOT NULL,
  clientname    VARCHAR(255) DEFAULT NULL,
  amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  balance_type  ENUM('Dr','Cr') NOT NULL DEFAULT 'Dr',
  asof_date     DATE NOT NULL,
  remarks       VARCHAR(500) DEFAULT NULL,
  created_by    VARCHAR(100) DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by    VARCHAR(100) DEFAULT NULL,
  updated_at    DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cob_client (companyid, subcompanyid, projectid, clientid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Check
SHOW CREATE TABLE krf_customer_opening_balance;
