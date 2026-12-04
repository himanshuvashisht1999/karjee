# Ready to Load – SQL files for live

Database: **karjeefarm**. Run in MySQL Workbench with Ctrl+Shift+Enter (no text selected).
Each file ends with `ROLLBACK`: check the result grids, then change it to `COMMIT` and run again.

| File | What it does | Status |
|---|---|---|
| `01_fix_KF-PS-01454_extra_bed21_trays.sql` | Order KF-PS-01454: undo load of 5 extra Bed-21 trays (RSO-0848080480), close the stale Bed-21 allocation row, set the Bed-27 row (RSO-ph03-bed27) to 3,000 plants / 24 trays, shifting trays = 24. Fixes the "Tray Allocation Mismatch 24 vs 29" popup. | Tested on local (rolled back) 04-Dec-2026. **Not run on live yet.** |

| `02_fix_RSO-877949_rows_marked_dispatched_by_other_order.sql` | Batch RSO-877949: puts back the bed rows of KF-PS-00940 (readytoload, 500) and KF-PS-02249 (allocated, 3,000, wrong invoice 879 removed) that the dispatch of KF/26-27/879 (KF-PS-02162) wrongly set to dispatched with 0 plants. Fixes "Status Update Blocked: allocated 8 vs loaded 4" on KF-PS-00940. | Rows do not exist on local copy, not tested. **Not run on live yet.** |

## Why RSO-877949 broke (04-Dec-2026)

1. Mark Dispatched in Ready to Load (`readytoload/model/readytoload_model.php`, "6. Find related krf_readystock_allocation rows") joined bed rows to the order's allocation **by batch number only**, so every open row of the same batch was taken, also other orders' rows.
2. The batch split then gave all loaded plants to the dispatched order and 0 to the others, and set all of them to `dispatched`.
3. The tray check before Dispatched also counted old `dispatched` rows of the order (KF-PS-00940 Bed-3, 4 trays) as still allocated.

Code fixed: bed row must have the same psono (or no psono); tray check skips `dispatched` rows.

## Why KF-PS-01454 broke (04-Dec-2026)

1. On 21-Nov the order was swapped fully to RSO-ph03-bed27, but the old Bed-21 allocation row stayed with `tedit` empty and status `dispatched`.
2. Invoice save (`krf-orderandsales/modal/finaldispatch_modal.php`, "Update krf_readystock_allocation to 'readytoload'") sets **every non-cancelled** row of the order to `readytoload`, so the old Bed-21 row came back.
3. Auto-load right after (`autoLoadPickTraysByAllocatedBeds`) reads every non-cancelled row, so it also loaded the 5 trays left on Bed-21 → 29 trays loaded for a 24-tray order.

Backup tables made by file 01: `zbk_kfps01454_alloc`, `_ppd`, `_rts`, `_soi`, `_poc` (drop after a few days).
