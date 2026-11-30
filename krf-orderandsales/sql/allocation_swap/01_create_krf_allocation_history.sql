-- 01: history table for "Deallocate & Swap" (Allocate Stock Order screen)
-- DB: karjeefarm. Safe to run twice (CREATE TABLE IF NOT EXISTS). No data change.
-- MySQL Workbench: run with Ctrl+Shift+Enter, nothing selected.
USE karjeefarm;

CREATE TABLE IF NOT EXISTS krf_allocation_history (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    swap_no         VARCHAR(40)  NOT NULL,              -- groups all rows of one swap
    action          VARCHAR(30)  NOT NULL,              -- DEALLOCATE / REPLACE / KEEP / ALLOCATE
    psono           VARCHAR(100) NULL,                  -- order whose rows changed
    sono            VARCHAR(100) NULL,
    product_id      INT          NULL,
    from_stockorderno VARCHAR(100) NULL,                -- batch the plants were on
    to_stockorderno   VARCHAR(100) NULL,                -- batch the plants are on now
    qty             INT          NOT NULL DEFAULT 0,
    old_poc_id      INT          NULL,                  -- krf_productionorder_consumed row closed
    new_poc_id      INT          NULL,                  -- krf_productionorder_consumed row inserted
    for_psono       VARCHAR(100) NULL,                  -- order that got the freed plants
    reason          VARCHAR(500) NULL,
    created_by      VARCHAR(205) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_swap_no (swap_no),
    KEY idx_psono (psono),
    KEY idx_from_stk (from_stockorderno)
);

SELECT 'krf_allocation_history ready' AS result, COUNT(*) AS rows_now FROM krf_allocation_history;
