-- =====================================================================
-- 01_create_grafting_demand.sql
-- New Grafting module (krf_grafting/): creates the table for grafting demands.
-- A demand = "graft N plants of this production order on this date", with the
-- root and scion plants it needs. One order can have many demands.
-- Run BEFORE the krf_grafting/ code is deployed. Safe to run more than once.
-- No existing table is changed.
-- DATABASE: karjeefarm (connection.php: db_krf). The USE line below selects it.
-- =====================================================================

USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_graft_demand (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    demand_no      VARCHAR(30)  NULL,                 -- GD-00001 (made from id after insert)
    projectid      INT          NOT NULL,
    stockorder_no  VARCHAR(100) NOT NULL,             -- krf_production_stockorder.stockorder_no
    psono          VARCHAR(100) NULL,
    clientid       VARCHAR(45)  NULL,
    productid      VARCHAR(45)  NULL,
    product_name   VARCHAR(255) NULL,
    grafting_date  DATE         NOT NULL,             -- day the grafting is planned
    total_qty      INT          NOT NULL,             -- grafted plants wanted
    root_qty       INT          NOT NULL,             -- root plants needed
    scion_qty      INT          NOT NULL,             -- scion plants needed
    remark         VARCHAR(500) NULL,
    status         VARCHAR(30)  NOT NULL DEFAULT 'Open',   -- Open / Cancelled (later steps add more)
    created_by     VARCHAR(150) NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by   VARCHAR(150) NULL,
    cancelled_at   DATETIME     NULL,
    cancel_reason  VARCHAR(500) NULL,
    updated_at     DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tedit          VARCHAR(255) NULL,
    teditremark    VARCHAR(500) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_graft_demand_no (demand_no),
    KEY idx_graft_demand_order (stockorder_no, status),
    KEY idx_graft_demand_date (projectid, grafting_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;   -- same as krf_production_stockorder, so joins on stockorder_no work

-- Check
SELECT COUNT(*) AS demand_rows FROM krf_graft_demand;
