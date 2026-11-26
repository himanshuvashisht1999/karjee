-- =====================================================================
-- Procurement module: tables
-- Database : karjeefarm  (the "db_krf" database in connection.php)
-- Safe to run more than once: every table is CREATE TABLE IF NOT EXISTS
-- and the seed rows use INSERT IGNORE. No fixed row ids are used.
--
-- Masters are NOT created here, they are reused:
--   items     -> karjeefarm.inventory_purchase_item_master (+ inventory_purchase_item_units, inventory_uom_master)
--   vendors   -> krf_accounting.supplier_authorizedperson + tbl_payto_master (vendor id = paytoid)
--   locations -> hrmplus.hrm_AttendanceLocationMaster (location id = sno)
--   stock     -> karjeefarm.inventory_stock_location + inventory_transactions_log (shared with the old purchaseorder module)
-- =====================================================================

USE karjeefarm;   -- live data database (connection.php: db_krf)
SET @old_safe_updates := @@SQL_SAFE_UPDATES;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench safe update mode blocks updates found by conditions (no fixed ids); turned back on at the end

-- ---------------------------------------------------------------------
-- Extra vendor details kept by the procurement module.
-- One row per vendor (paytoid). The accounts tables are not altered.
-- mobile is VARCHAR here because supplier_authorizedperson.mobileno is INT(11)
-- and cannot hold a 10 digit mobile number.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_vendor_profile (
    paytoid          BIGINT       NOT NULL,
    vendor_code      VARCHAR(30)  NULL,
    vendor_type      VARCHAR(50)  NULL,               -- Seeds, Fertilizer, Packing, General ...
    contact_person   VARCHAR(150) NULL,
    mobile           VARCHAR(20)  NULL,
    alt_mobile       VARCHAR(20)  NULL,
    city             VARCHAR(100) NULL,
    state            VARCHAR(100) NULL,
    state_code       VARCHAR(5)   NULL,               -- GST state code, used for CGST/SGST vs IGST
    pincode          VARCHAR(15)  NULL,
    payment_terms    VARCHAR(200) NULL,
    credit_days      INT          NOT NULL DEFAULT 0,
    status           ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_by       VARCHAR(100) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by       VARCHAR(100) NULL,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (paytoid),
    UNIQUE KEY uq_vendor_code (vendor_code),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Document number series: PO/26-27/0001, GRN/26-27/0001, PRN/26-27/0001
-- One row per document type per financial year, created on first use.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_doc_series (
    doc_type   VARCHAR(10) NOT NULL,                  -- PO, GRN, PRN
    fin_year   VARCHAR(7)  NOT NULL,                  -- 26-27
    prefix     VARCHAR(10) NOT NULL,
    last_no    INT         NOT NULL DEFAULT 0,
    PRIMARY KEY (doc_type, fin_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Purchase order header
-- Status flow: Draft -> Approved -> Partial -> Received
--              Draft/Approved (nothing received) -> Cancelled
--              Partial -> Closed (short-closed, rest will not come)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_po (
    po_id            INT          NOT NULL AUTO_INCREMENT,
    po_no            VARCHAR(30)  NOT NULL,
    projectid        INT          NULL,
    vendor_paytoid   BIGINT       NOT NULL,
    vendor_name      VARCHAR(250) NULL,               -- copy at the time of the PO
    vendor_gstno     VARCHAR(30)  NULL,
    po_date          DATE         NOT NULL,
    expected_date    DATE         NULL,
    location_id      INT          NULL,               -- deliver to (hrm_AttendanceLocationMaster.sno)
    tax_type         ENUM('INTRA','INTER') NOT NULL DEFAULT 'INTRA',   -- INTRA = CGST+SGST, INTER = IGST
    status           ENUM('Draft','Approved','Partial','Received','Closed','Cancelled') NOT NULL DEFAULT 'Draft',
    subtotal         DECIMAL(15,2) NOT NULL DEFAULT 0, -- qty x rate, before discount
    discount_amount  DECIMAL(15,2) NOT NULL DEFAULT 0,
    taxable_amount   DECIMAL(15,2) NOT NULL DEFAULT 0,
    cgst_amount      DECIMAL(15,2) NOT NULL DEFAULT 0,
    sgst_amount      DECIMAL(15,2) NOT NULL DEFAULT 0,
    igst_amount      DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
    other_charges    DECIMAL(15,2) NOT NULL DEFAULT 0, -- freight, loading ...
    round_off        DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_amount     DECIMAL(15,2) NOT NULL DEFAULT 0,
    payment_terms    VARCHAR(200) NULL,
    terms            TEXT         NULL,
    remarks          TEXT         NULL,
    approved_by      VARCHAR(100) NULL,
    approved_at      DATETIME     NULL,
    closed_by        VARCHAR(100) NULL,
    closed_at        DATETIME     NULL,
    close_reason     VARCHAR(500) NULL,               -- reason for Cancelled or Closed
    created_by       VARCHAR(100) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by       VARCHAR(100) NULL,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (po_id),
    UNIQUE KEY uq_po_no (po_no),
    KEY idx_vendor (vendor_paytoid),
    KEY idx_status (status),
    KEY idx_po_date (po_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Purchase order lines
-- qty is in the unit chosen on the line (unit_id), base_qty = qty x conversion_factor
-- received_qty / returned_qty are kept in the line unit and updated by GRN / return.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_po_items (
    po_item_id        INT           NOT NULL AUTO_INCREMENT,
    po_id             INT           NOT NULL,
    line_no           INT           NOT NULL DEFAULT 1,
    item_id           INT           NOT NULL,          -- inventory_purchase_item_master.item_id
    seed_id           VARCHAR(95)   NULL,
    item_name         VARCHAR(255)  NULL,              -- copy at the time of the PO
    hsn_code          VARCHAR(20)   NULL,
    unit_id           INT           NULL,              -- inventory_purchase_item_units id, NULL = base unit
    unit_name         VARCHAR(50)   NULL,
    conversion_factor DECIMAL(15,4) NOT NULL DEFAULT 1,
    qty               DECIMAL(15,3) NOT NULL DEFAULT 0,
    base_qty          DECIMAL(15,3) NOT NULL DEFAULT 0,
    rate              DECIMAL(15,2) NOT NULL DEFAULT 0,
    discount_pct      DECIMAL(5,2)  NOT NULL DEFAULT 0,
    discount_amount   DECIMAL(15,2) NOT NULL DEFAULT 0,
    taxable_amount    DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_pct           DECIMAL(5,2)  NOT NULL DEFAULT 0,
    cgst_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
    sgst_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
    igst_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_amount        DECIMAL(15,2) NOT NULL DEFAULT 0,
    line_total        DECIMAL(15,2) NOT NULL DEFAULT 0,
    received_qty      DECIMAL(15,3) NOT NULL DEFAULT 0,
    returned_qty      DECIMAL(15,3) NOT NULL DEFAULT 0,
    remark            VARCHAR(500)  NULL,
    PRIMARY KEY (po_item_id),
    KEY idx_po (po_id),
    KEY idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Goods receipt (GRN) header. One PO can have many GRNs (part deliveries).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_grn (
    grn_id              INT          NOT NULL AUTO_INCREMENT,
    grn_no              VARCHAR(30)  NOT NULL,
    projectid           INT          NULL,
    po_id               INT          NOT NULL,
    vendor_paytoid      BIGINT       NOT NULL,
    location_id         INT          NOT NULL,         -- stock goes into this location
    grn_date            DATE         NOT NULL,
    vendor_invoice_no   VARCHAR(60)  NULL,
    vendor_invoice_date DATE         NULL,
    vehicle_no          VARCHAR(30)  NULL,
    transporter         VARCHAR(150) NULL,
    status              ENUM('Posted','Cancelled') NOT NULL DEFAULT 'Posted',
    taxable_amount      DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_amount          DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_amount        DECIMAL(15,2) NOT NULL DEFAULT 0,
    remarks             TEXT         NULL,
    cancelled_by        VARCHAR(100) NULL,
    cancelled_at        DATETIME     NULL,
    cancel_reason       VARCHAR(500) NULL,
    created_by          VARCHAR(100) NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (grn_id),
    UNIQUE KEY uq_grn_no (grn_no),
    KEY idx_po (po_id),
    KEY idx_vendor (vendor_paytoid),
    KEY idx_grn_date (grn_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- GRN lines. Only accepted_qty goes into stock (as accepted_base_qty).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_grn_items (
    grn_item_id       INT           NOT NULL AUTO_INCREMENT,
    grn_id            INT           NOT NULL,
    po_item_id        INT           NOT NULL,
    item_id           INT           NOT NULL,
    seed_id           VARCHAR(95)   NULL,
    unit_id           INT           NULL,
    conversion_factor DECIMAL(15,4) NOT NULL DEFAULT 1,
    received_qty      DECIMAL(15,3) NOT NULL DEFAULT 0, -- what arrived
    accepted_qty      DECIMAL(15,3) NOT NULL DEFAULT 0, -- what passed checking
    rejected_qty      DECIMAL(15,3) NOT NULL DEFAULT 0,
    accepted_base_qty DECIMAL(15,3) NOT NULL DEFAULT 0, -- accepted_qty x conversion_factor, added to stock
    rate              DECIMAL(15,2) NOT NULL DEFAULT 0,
    taxable_amount    DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_pct           DECIMAL(5,2)  NOT NULL DEFAULT 0,
    gst_amount        DECIMAL(15,2) NOT NULL DEFAULT 0,
    line_total        DECIMAL(15,2) NOT NULL DEFAULT 0,
    batch_no          VARCHAR(60)   NULL,
    expiry_date       DATE          NULL,
    returned_qty      DECIMAL(15,3) NOT NULL DEFAULT 0,
    reject_reason     VARCHAR(300)  NULL,
    PRIMARY KEY (grn_item_id),
    KEY idx_grn (grn_id),
    KEY idx_po_item (po_item_id),
    KEY idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Purchase return (goods sent back to the vendor), against a GRN.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_return (
    return_id        INT          NOT NULL AUTO_INCREMENT,
    return_no        VARCHAR(30)  NOT NULL,
    projectid        INT          NULL,
    grn_id           INT          NOT NULL,
    po_id            INT          NOT NULL,
    vendor_paytoid   BIGINT       NOT NULL,
    location_id      INT          NOT NULL,           -- stock leaves this location
    return_date      DATE         NOT NULL,
    reason           VARCHAR(500) NULL,
    debit_note_no    VARCHAR(60)  NULL,
    status           ENUM('Posted','Cancelled') NOT NULL DEFAULT 'Posted',
    taxable_amount   DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_amount       DECIMAL(15,2) NOT NULL DEFAULT 0,
    total_amount     DECIMAL(15,2) NOT NULL DEFAULT 0,
    remarks          TEXT         NULL,
    cancelled_by     VARCHAR(100) NULL,
    cancelled_at     DATETIME     NULL,
    cancel_reason    VARCHAR(500) NULL,
    created_by       VARCHAR(100) NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (return_id),
    UNIQUE KEY uq_return_no (return_no),
    KEY idx_grn (grn_id),
    KEY idx_po (po_id),
    KEY idx_vendor (vendor_paytoid),
    KEY idx_return_date (return_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS proc_return_items (
    return_item_id    INT           NOT NULL AUTO_INCREMENT,
    return_id         INT           NOT NULL,
    grn_item_id       INT           NOT NULL,
    po_item_id        INT           NOT NULL,
    item_id           INT           NOT NULL,
    seed_id           VARCHAR(95)   NULL,
    unit_id           INT           NULL,
    conversion_factor DECIMAL(15,4) NOT NULL DEFAULT 1,
    qty               DECIMAL(15,3) NOT NULL DEFAULT 0,
    base_qty          DECIMAL(15,3) NOT NULL DEFAULT 0, -- taken out of stock
    rate              DECIMAL(15,2) NOT NULL DEFAULT 0,
    taxable_amount    DECIMAL(15,2) NOT NULL DEFAULT 0,
    gst_pct           DECIMAL(5,2)  NOT NULL DEFAULT 0,
    gst_amount        DECIMAL(15,2) NOT NULL DEFAULT 0,
    line_total        DECIMAL(15,2) NOT NULL DEFAULT 0,
    reason            VARCHAR(300)  NULL,
    PRIMARY KEY (return_item_id),
    KEY idx_return (return_id),
    KEY idx_grn_item (grn_item_id),
    KEY idx_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- History: one row for every action on any procurement document or master.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS proc_history (
    hist_id     BIGINT       NOT NULL AUTO_INCREMENT,
    doc_type    VARCHAR(20)  NOT NULL,                -- VENDOR, PO, GRN, PRN
    doc_id      BIGINT       NOT NULL,
    doc_no      VARCHAR(60)  NULL,
    po_id       INT          NULL,                    -- set for PO, GRN and PRN rows, so a PO timeline is one query
    action      VARCHAR(30)  NOT NULL,                -- CREATED, EDITED, APPROVED, CANCELLED, CLOSED, RECEIVED, RETURNED, STATUS ...
    details     TEXT         NULL,
    done_by     VARCHAR(100) NULL,
    done_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (hist_id),
    KEY idx_doc (doc_type, doc_id),
    KEY idx_po (po_id),
    KEY idx_done_at (done_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Check: all 9 tables must be listed
SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name LIKE 'proc\_%'
ORDER BY table_name;

SET SQL_SAFE_UPDATES = @old_safe_updates;
